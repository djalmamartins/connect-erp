<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\Erp\Assemblies;
use Source\Services\Erp\AssemblyAttendance;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Support\Access;
use Source\Support\Erp\CondominiumContext;

/**
 * Telas de assembleia (ADR 0145, sobre o ADR 0088), lidas no servidor pelo mesmo serviço da API:
 *  - AP-018 Assembleia Virtual: lista, nova assembleia com a pauta e o detalhe (?assembleia=ID) com
 *    convocar, abrir, registrar presença, encerrar e cancelar;
 *  - AP-017 Votação: a assembleia aberta, cada item com abrir e apurar a votação e o voto por unidade presente;
 *  - AP-088 Listagem de presenças e AP-092 Parecer (resultados e ata), com CSV pela API;
 *  - lista de presença para assinar e pelo relatório do Google Meet (ADR 0826), na assembleia e na AP-088.
 * Ver exige erp.assemblies.view; mudar, erp.assemblies.manage (convocar também erp.announcements.manage), e a
 * API confere de novo. O valor vencido da unidade só aparece com erp.agreements.view (ADR 0094). Sem banco ou
 * sem permissão, assemblyReady false = a tela segue com a demonstração.
 */
final class AssemblyScreens
{
    /** Página => tipo da tela. */
    public const PAGES = ['AP-018' => 'manage', 'AP-017' => 'voting', 'AP-088' => 'attendance', 'AP-092' => 'results'];

    /** Situações que cada tela abre por padrão, na ordem de preferência. */
    public const DEFAULT_STATUS = ['voting' => ['open'], 'attendance' => ['open', 'closed', 'convened'], 'results' => ['closed', 'open']];

    public const STATUS = ['draft' => ['Rascunho', 'plain'], 'convened' => ['Convocada', 'info'], 'open' => ['Em andamento', 'warning'],
        'closed' => ['Encerrada', 'success'], 'cancelled' => ['Cancelada', 'danger']];
    public const ITEM_STATUS = ['pending' => ['Aguardando', 'plain'], 'voting' => ['Em votação', 'warning'], 'decided' => ['Apurado', 'success']];
    public const KINDS = ['ordinaria' => 'Ordinária (AGO)', 'extraordinaria' => 'Extraordinária (AGE)'];
    public const MODES = ['presencial' => 'Presencial', 'virtual' => 'Virtual', 'hibrida' => 'Híbrida'];
    public const BASES = ['fraction' => 'Fração ideal', 'unit' => 'Uma unidade, um voto'];
    public const CHOICES = ['yes' => 'Sim', 'no' => 'Não', 'abstain' => 'Abstenção'];

    /** @return array<string, string> */
    public static function pagePermissions(): array
    {
        return array_fill_keys(array_keys(self::PAGES), 'erp.assemblies.view');
    }

    /** @return array<string, mixed> */
    public function data(User $user, string $id): array
    {
        $kind = self::PAGES[$id] ?? null;
        if ($kind === null || Connect::databaseDisabled() || !Access::can('erp.assemblies.view', $user)) {
            return ['assemblyReady' => false];
        }
        $context = CondominiumContext::id();
        $canManage = Access::can('erp.assemblies.manage', $user);
        $data = ['assemblyReady' => false, 'assemblyKind' => $kind, 'assemblyContext' => $context, 'assemblyError' => null,
            'canManageAssembly' => $canManage, 'canConvene' => $canManage && Access::can('erp.announcements.manage', $user),
            'assemblyDetail' => null, 'assemblyReport' => null, 'assemblyUnits' => [], 'assemblyVoters' => [], 'assemblyDocuments' => [], 'assemblyNotice' => null, 'assemblyMeet' => null, 'assemblyPolls' => [],
            // Ata com assinatura do síndico e da Connect: só o Administrador global gera e imprime, já assinada (ADR 0828).
            'canSignDocuments' => (new \Source\Services\Erp\SignedDocuments())->allowed($user)];
        try {
            $service = new Assemblies();
            $list = $service->list($user, $context);
            // Prazos do edital do condomínio da barra (ADR 0780), para o texto da Nova assembleia.
            if ($context !== null) {
                $data['assemblyNoticeDays'] = ['normal' => $service->noticeDays($context, false), 'urgent' => $service->noticeDays($context, true)];
            }
            $data['assemblies'] = $list;
            $selected = self::selected($_GET['assembleia'] ?? null, $list['data'], self::DEFAULT_STATUS[$kind] ?? []);
            if ($selected !== null) {
                try {
                    $detail = $service->find($user, $selected);
                    $data['assemblyDetail'] = $detail;
                    $data['assemblyNoticeDays'] = ['normal' => $service->noticeDays((int)$detail['condominium_id'], false),
                        'urgent' => $service->noticeDays((int)$detail['condominium_id'], true)];
                    // Edital no editor enquanto é rascunho (ADR 0735).
                    if ($kind === 'manage' && $detail['status'] === 'draft') {
                        $data['assemblyNotice'] = $service->notice($user, $selected);
                    }
                    $pdo = Connect::getInstance();
                    $condominium = (int)$detail['condominium_id'];
                    // Enquetes dos grupos do WhatsApp ligadas à assembleia: prova, fora da apuração (ADR 0832).
                    if (in_array($kind, ['manage', 'results'], true)) {
                        $data['assemblyPolls'] = (new \Source\Services\Talk\TalkPolls($pdo))->forAssembly($selected);
                    }
                    if ($kind === 'manage' && $canManage && $detail['status'] === 'open') {
                        $data['assemblyUnits'] = (new Assemblies($pdo))->absentUnits($condominium, $selected);
                        $data['assemblyDocuments'] = (new Assemblies($pdo))->documents($condominium);
                    } elseif ($kind === 'voting' && $canManage && $detail['status'] === 'open') {
                        $data['assemblyVoters'] = (new Assemblies($pdo))->voters($selected, self::votingItem($detail['items']));
                    }
                    if ($kind === 'attendance') {
                        $data['assemblyReport'] = $service->attendanceReport($user, $selected, Access::can('erp.agreements.view', $user));
                    } elseif ($kind === 'results') {
                        $data['assemblyReport'] = $service->resultsReport($user, $selected);
                    }
                    // Lista de presença online (ADR 0826): montada à mão desde a convocação, na assembleia e na Listagem de presenças.
                    if (in_array($kind, ['manage', 'attendance'], true) && in_array($detail['mode'], ['virtual', 'hibrida'], true)
                        && in_array($detail['status'], ['convened', 'open', 'closed'], true)) {
                        try {
                            $data['assemblyMeet'] = (new AssemblyAttendance($pdo))->onlineReport($user, $selected);
                        } catch (\PDOException) {
                            $data['assemblyMeet'] = null;   // banco sem a migration 20261211_2140: a tela segue sem o Meet
                        }
                    }
                } catch (CondominiumAccessDenied | RegistryNotFound) {
                    $data['assemblyError'] = 'Assembleia não encontrada no seu escopo.';
                    $data['assemblyDetail'] = null;
                }
            }
        } catch (\Throwable $error) {
            \Source\Support\AppLogger::exception($error, 'erp', ['event_type' => 'assembly_screen_failed', 'page' => $id]);
            return ['assemblyReady' => false];
        }
        $data['assemblyReady'] = true;
        return $data;
    }

    /**
     * Assembleia aberta na tela (regra pura): a de ?assembleia=ID, senão a mais recente numa das situações
     * padrão da tela (a lista já vem da mais recente para a mais antiga), senão nenhuma.
     *
     * @param list<array{id:int, status:string}> $list
     * @param list<string> $statuses
     */
    public static function selected(mixed $value, array $list, array $statuses): ?int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id !== false && $id !== null) {
            return (int)$id;
        }
        foreach ($statuses as $status) {
            foreach ($list as $row) {
                if ($row['status'] === $status) {
                    return (int)$row['id'];
                }
            }
        }
        return null;
    }

    /** Ações da assembleia na situação atual (regra pura), na ordem dos botões. @return list<string> */
    public static function actions(string $status, bool $canManage, bool $canConvene): array
    {
        if (!$canManage) {
            return [];
        }
        return match ($status) {
            'draft' => array_values(array_filter([$canConvene ? 'convene' : null, 'cancel'])),
            'convened' => ['open', 'cancel'],
            'open' => ['close'],
            default => [],
        };
    }

    /** Id do item em votação, se houver (regra pura). @param list<array{id:int, status:string}> $items */
    public static function votingItem(array $items): ?int
    {
        foreach ($items as $item) {
            if ($item['status'] === 'voting') {
                return (int)$item['id'];
            }
        }
        return null;
    }

    /** Texto do resultado de um item apurado (regra pura). */
    public static function resultText(array $item): string
    {
        $result = $item['result'] ?? null;
        if (!is_array($result)) {
            return '—';
        }
        $basis = (string)$item['vote_basis'];
        return sprintf('Sim %s · Não %s · Abstenção %s de %s%s', Assemblies::share((int)$result['yes'], $basis), Assemblies::share((int)$result['no'], $basis),
            Assemblies::share((int)$result['abstain'], $basis), Assemblies::share((int)$result['total'], $basis), $basis === 'unit' ? ' unidades' : ' da fração ideal');
    }

    /** Data e hora para mostrar (regra pura). */
    public static function stamp(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        $time = strtotime($value);
        return $time === false ? '—' : date('d/m/Y H:i', $time);
    }



}
