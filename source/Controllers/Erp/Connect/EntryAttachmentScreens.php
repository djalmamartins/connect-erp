<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use DomainException;
use InvalidArgumentException;
use Source\Core\Connect;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\Antivirus\UploadScanUnavailable;
use Source\Services\Erp\EntryAttachments;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Message;

/**
 * Anexos do lançamento na tela de edição (ADR 0174): nota fiscal, comprovante, recibo ou outro documento.
 * Mesmo serviço da API /api/v1/entries/{id}/attachments.
 *
 *  POST /financeiro/lancamentos/{id}/anexos                       envia (multipart: kind, file), CSRF
 *  GET  /financeiro/lancamentos/{id}/anexos/{attachment}          baixa (ou abre, com ?ver=1, se for PDF/imagem)
 *  POST /financeiro/lancamentos/{id}/anexos/{attachment}/excluir  remove o vínculo, CSRF
 *
 * Permissões: erp.access + erp.entries.view (baixar) e erp.entries.manage (enviar e remover). O retorno vai para
 * a tela de onde o usuário veio (lançamentos, contas a pagar ou a receber), conferida contra uma lista fechada.
 */
final class EntryAttachmentScreens
{
    public const ROUTE = '/financeiro/lancamentos';
    /** Telas que mostram o cartão de anexos (cadastros do motor sobre erp_entries). */
    public const SLUGS = ['entries' => '/financeiro/lancamentos', 'payables' => '/financeiro/contas-a-pagar', 'receivables' => '/financeiro/contas-a-receber'];
    /** Tipos que o navegador pode abrir direto (com CSP sandbox); o resto sempre baixa. */
    public const INLINE = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    /** Dados do cartão de anexos para a tela de edição (null = cadastro sem anexos ou lançamento novo). */
    public static function cardData(User $user, string $slug, ?int $entryId): ?array
    {
        if ($entryId === null || !isset(self::SLUGS[$slug]) || Connect::databaseDisabled()) {
            return null;
        }
        $data = ['entryId' => $entryId, 'back' => self::SLUGS[$slug], 'items' => [], 'canManage' => Access::can('erp.entries.manage', $user),
            'kinds' => EntryAttachments::KINDS, 'error' => null];
        try {
            $data['items'] = (new EntryAttachments())->list($user, $entryId);
        } catch (RegistryNotFound) {
            return null;
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'entry_attachments_card_failed']);
            $data['error'] = 'Não foi possível carregar os anexos agora.';
        }
        return $data;
    }

    /** Tipos do campo "Documento" no lançamento novo (ADR 0749): o comprovante tem campo próprio. */
    public const DOCUMENT_KINDS = ['conta', 'nota_fiscal', 'recibo', 'outro'];

    /**
     * Arquivos escolhidos no lançamento novo (regra pura, ADR 0749), na ordem em que entram: o documento (conta, nota
     * fiscal, recibo ou outro, como escolhido) e logo em seguida o comprovante de pagamento. Campo vazio é ignorado.
     * @param array<string, mixed> $files $_FILES
     * @param array<string, mixed> $data POST
     * @return list<array{kind:string, upload:array}>
     */
    public static function newEntryUploads(array $files, array $data): array
    {
        $kind = in_array($data['attach_doc_kind'] ?? null, self::DOCUMENT_KINDS, true) ? (string)$data['attach_doc_kind'] : 'conta';
        $out = [];
        foreach (['attach_doc' => $kind, 'attach_proof' => 'comprovante'] as $field => $fieldKind) {
            $upload = $files[$field] ?? null;
            if (is_array($upload) && !is_array($upload['error'] ?? null) && (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $out[] = ['kind' => $fieldKind, 'upload' => $upload];
            }
        }
        return $out;
    }

    /**
     * Anexa ao(s) lançamento(s) recém-gravado(s) o que veio no formulário (ADR 0749). O lançamento já está salvo: um
     * anexo que falhar não desfaz nada, só volta como aviso (o texto diz qual ficou de fora e o motivo).
     * @param list<int> $entryIds um lançamento, ou um por unidade (ADR 0313), que recebem o mesmo arquivo
     * @return array{attached:int, problems:list<string>}
     */
    public static function attachOnCreate(User $user, array $entryIds, array $files, array $data, ?EntryAttachments $service = null): array
    {
        $uploads = self::newEntryUploads($files, $data);
        $result = ['attached' => 0, 'problems' => []];
        if ($uploads === [] || $entryIds === []) {
            return $result;
        }
        $service ??= new EntryAttachments();
        foreach ($uploads as $item) {
            $label = EntryAttachments::KINDS[$item['kind']];
            try {
                if (count($entryIds) === 1) {
                    $service->attach($user, (int)$entryIds[0], $item['upload'], $item['kind']);
                } else {
                    $service->attachMany($user, $entryIds, $item['upload'], $item['kind']);
                }
                $result['attached']++;
            } catch (InvalidArgumentException | DomainException | UploadScanUnavailable $error) {
                $result['problems'][] = $label . ': ' . $error->getMessage();
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'entry_attachment_on_create_failed']);
                $result['problems'][] = $label . ': não foi possível guardar o arquivo.';
            }
        }
        return $result;
    }

    /** Tela de retorno (regra pura): uma das rotas de SLUGS, com o id; qualquer outra coisa volta para Lançamentos. */
    public static function back(mixed $value, int $entryId): string
    {
        $route = is_string($value) && in_array($value, self::SLUGS, true) ? $value : self::ROUTE;
        return $route . '/' . $entryId;
    }

    public function store(array $data): void
    {
        $id = $this->id($data, 'id');
        $back = erp_url(self::back($data['voltar'] ?? null, $id)) . '#anexos';
        $user = $this->guard('manage', $back);
        if ($user === null) {
            return;
        }
        if (!csrf_verify($data)) {
            (new Message())->error('Sua sessão expirou. Envie o arquivo de novo.')->flash();
            redirect($back);
            return;
        }
        if (request_limit('erp_entry_attachment_upload', 60, 600)) {
            (new Message())->error('Muitos envios em pouco tempo. Aguarde alguns minutos.')->flash();
            redirect($back);
            return;
        }
        try {
            $upload = is_array($_FILES['file'] ?? null) ? $_FILES['file'] : [];
            $item = (new EntryAttachments())->attach($user, $id, $upload, $data['kind'] ?? null);
            (new Message())->success($item['kind_label'] . ' anexad' . (in_array($item['kind'], ['nota_fiscal', 'conta'], true) ? 'a' : 'o') . ' ao lançamento.')->flash();
        } catch (InvalidArgumentException | DomainException $error) {
            (new Message())->error($error->getMessage())->flash();
        } catch (RegistryNotFound) {
            (new Message())->error('Lançamento não encontrado no seu escopo.')->flash();
        } catch (UploadScanUnavailable $error) {
            (new Message())->error($error->getMessage())->flash();
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'entry_attachment_upload_failed']);
            (new Message())->error('Não foi possível guardar o arquivo. Tente de novo.')->flash();
        }
        redirect($back);
    }

    public function remove(array $data): void
    {
        $id = $this->id($data, 'id');
        $back = erp_url(self::back($data['voltar'] ?? null, $id)) . '#anexos';
        $user = $this->guard('manage', $back);
        if ($user === null) {
            return;
        }
        if (!csrf_verify($data)) {
            (new Message())->error('Sua sessão expirou. Tente de novo.')->flash();
            redirect($back);
            return;
        }
        try {
            (new EntryAttachments())->remove($user, $id, $this->id($data, 'attachment'));
            (new Message())->success('Anexo removido do lançamento. O arquivo continua no Disco Virtual.')->flash();
        } catch (DomainException $error) {
            (new Message())->error($error->getMessage())->flash();
        } catch (RegistryNotFound) {
            (new Message())->error('Anexo não encontrado.')->flash();
        }
        redirect($back);
    }

    public function download(array $data): void
    {
        $id = $this->id($data, 'id');
        $user = $this->guard('view', erp_url(self::ROUTE));
        if ($user === null) {
            return;
        }
        try {
            $file = (new EntryAttachments())->file($user, $id, $this->id($data, 'attachment'));
        } catch (RegistryNotFound) {
            http_response_code(404);
            echo 'Anexo não encontrado.';
            return;
        } catch (DomainException $error) {   // ADR 0160: bloqueado pelo antivírus
            http_response_code(403);
            echo htmlspecialchars($error->getMessage(), ENT_QUOTES);
            return;
        }
        $inline = !empty($_GET['ver']) && in_array($file['mime'], self::INLINE, true);
        $ascii = (string)preg_replace('/[^A-Za-z0-9._ -]+/', '_', $file['name']);
        header('Content-Type: ' . $file['mime']);
        header('Content-Length: ' . $file['size']);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($file['name']));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; object-src 'self'; plugin-types application/pdf; sandbox");
        readfile($file['path']);
    }

    private function guard(string $action, string $back): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            redirect(erp_url('/login'));
            return null;
        }
        if (!Access::can('erp.access', $user) || !Access::can('erp.entries.view', $user) || ($action === 'manage' && !Access::can('erp.entries.manage', $user))) {
            http_response_code(403);
            (new Message())->error($action === 'manage' ? 'Você pode consultar, mas não alterar os anexos.' : 'Você não tem permissão para ver os lançamentos.')->flash();
            redirect($back);
            return null;
        }
        return $user;
    }

    private function id(array $data, string $key): int
    {
        return (int)(filter_var($data[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
    }
}
