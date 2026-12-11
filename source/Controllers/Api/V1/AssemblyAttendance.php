<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use DomainException;
use InvalidArgumentException;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\Erp\AssemblyAttendance as Service;
use Source\Services\Erp\ListDocument;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\ReportExportLimit;
use Source\Support\Access;
use Source\Support\Audit;

/**
 * Lista de presença da assembleia (ADR 0826):
 *  GET  /api/v1/assemblies/{id}/attendance-sheet/pdf      lista para assinar, em papel timbrado
 *  GET  /api/v1/assemblies/{id}/online[?format=csv|pdf|xlsx] lista online: participantes, unidade, tempo e votação
 *  GET  /api/v1/assemblies/{id}/online/pdf                 lista de presença online no modelo da ata
 *  POST /api/v1/assemblies/{id}/online {resident_id|unit_id+name, document?, date?, time?, duration?, voted?}  adiciona à mão
 *  POST /api/v1/assemblies/{id}/online/import {content}    relatório de presença do Meet em CSV, opcional (troca só as linhas do Meet)
 *  POST /api/v1/assemblies/{id}/online/check-in            presença da assembleia aberta para as unidades da lista
 *  POST /api/v1/assemblies/{id}/online/{row} {resident_id?, unit_id?}  liga a linha ao morador ou à unidade (vazio desliga)
 *  POST /api/v1/assemblies/{id}/online/{row}/vote {voted}  votação Sim (1), Não (0) ou em branco
 *  POST /api/v1/assemblies/{id}/online/{row}/delete        tira a linha
 * Ver exige erp.assemblies.view; mudar, erp.assemblies.manage. CSRF e sessão no middleware ApiAuthenticated.
 */
final class AssemblyAttendance
{
    /** @param array{id?:string} $data */
    public function sheetPdf(array $data): void
    {
        $user = $this->authorize(false);
        if ($user !== null) {
            $this->pdf(fn (): array => (new Service())->signaturePdf($user, $this->id($data)));
        }
    }

    /** @param array{id?:string} $data */
    public function meetPdf(array $data): void
    {
        $user = $this->authorize(false);
        if ($user !== null) {
            $this->pdf(fn (): array => (new Service())->onlinePdf($user, $this->id($data)));
        }
    }

    /** @param array{id?:string} $data */
    public function meet(array $data): void
    {
        $user = $this->authorize(false);
        if ($user === null) {
            return;
        }
        $id = $this->id($data);
        try {
            $report = (new Service())->onlineReport($user, $id);
            header('Cache-Control: no-store, private');
            if (($format = ListDocument::format($_GET['format'] ?? null)) !== null) {
                try {
                    (new ReportExportLimit())->assertAllowed($user);   // ADR 0087 (B5)
                } catch (DomainException $exception) {
                    JsonResponse::send(429, ['error' => ['code' => 'too_many_exports', 'message' => $exception->getMessage()]]);
                    return;
                }
                $condominium = (int)(new \Source\Services\Erp\Assemblies())->find($user, $id)['condominium_id'];
                $content = ListDocument::render($format, Service::csvTable($report), ListDocument::meta($_GET['title'] ?? null, 'Lista de presença online', $condominium));
                Audit::record('export', 'erp_reports', 0, null, ['report' => 'assembly_online', 'assembly_id' => $id, 'format' => $format, 'bytes' => strlen($content)]);
                ListDocument::send($format, $content, ListDocument::rename('assembleia-' . $id . '-online.csv', $format));
                return;
            }
            JsonResponse::send(200, ['data' => $report]);
        } catch (RegistryNotFound | CondominiumAccessDenied) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Assembleia não encontrada no seu escopo.']]);
        }
    }

    /** @param array{id?:string} $data */
    public function import(array $data): void
    {
        [$user, $body] = $this->write();
        if ($user !== null) {
            $this->run(fn (): array => (new Service())->import($user, $this->id($data), $body['content'] ?? null));
        }
    }

    /** @param array{id?:string} $data */
    public function add(array $data): void
    {
        [$user, $body] = $this->write();
        if ($user !== null) {
            $this->run(fn (): array => (new Service())->add($user, $this->id($data), $body));
        }
    }

    /** @param array{id?:string, row?:string} $data */
    public function vote(array $data): void
    {
        [$user, $body] = $this->write();
        if ($user !== null) {
            $this->run(fn (): array => (new Service())->setVote($user, $this->id($data), $this->id($data, 'row'), $body['voted'] ?? null));
        }
    }

    /** @param array{id?:string, row?:string} $data */
    public function remove(array $data): void
    {
        [$user] = $this->write();
        if ($user !== null) {
            $this->run(fn (): array => (new Service())->remove($user, $this->id($data), $this->id($data, 'row')));
        }
    }

    /** @param array{id?:string} $data */
    public function checkIn(array $data): void
    {
        [$user] = $this->write();
        if ($user !== null) {
            $this->run(fn (): array => (new Service())->checkInLinked($user, $this->id($data)));
        }
    }

    /** @param array{id?:string, row?:string} $data */
    public function link(array $data): void
    {
        [$user, $body] = $this->write();
        if ($user !== null) {
            $this->run(fn (): array => (new Service())->link($user, $this->id($data), $this->id($data, 'row'), $body));
        }
    }

    private function pdf(callable $build): void
    {
        try {
            $pdf = $build();
        } catch (RegistryNotFound | CondominiumAccessDenied) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Assembleia não encontrada no seu escopo.']]);
            return;
        } catch (DomainException $exception) {
            JsonResponse::send(409, ['error' => ['code' => 'assembly_conflict', 'message' => $exception->getMessage()]]);
            return;
        }
        ListDocument::send('pdf', $pdf['content'], $pdf['filename']);
    }

    private function run(callable $action): void
    {
        try {
            $result = $action();
            header('Cache-Control: no-store, private');
            JsonResponse::send(200, ['data' => $result]);
        } catch (RegistryNotFound | CondominiumAccessDenied) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Assembleia não encontrada no seu escopo.']]);
        } catch (InvalidArgumentException $exception) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => $exception->getMessage()]]);
        } catch (DomainException $exception) {
            JsonResponse::send(409, ['error' => ['code' => 'assembly_conflict', 'message' => $exception->getMessage()]]);
        }
    }

    /** @return array{0: ?User, 1: array} */
    private function write(): array
    {
        $user = $this->authorize(true);
        if ($user === null) {
            return [null, []];
        }
        $raw = (string)file_get_contents('php://input');
        $body = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($body)) {
            JsonResponse::send(400, ['error' => ['code' => 'invalid_json', 'message' => 'Corpo JSON inválido.']]);
            return [null, []];
        }
        return [$user, $body];
    }

    private function authorize(bool $manage): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return null;
        }
        if (!Access::can('erp.access', $user) || !Access::can('erp.assemblies.view', $user) || ($manage && !Access::can('erp.assemblies.manage', $user))) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sem permissão.']]);
            return null;
        }
        return $user;
    }

    private function id(array $data, string $key = 'id'): int
    {
        $int = filter_var($data[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $int === false ? 0 : (int)$int;
    }
}
