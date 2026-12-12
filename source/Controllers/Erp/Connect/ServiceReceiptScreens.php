<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use DomainException;
use InvalidArgumentException;
use Source\Core\Connect;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\ListDocument;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\ServiceReceipts;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Message;

/**
 * Recibo de prestação de serviço na ficha da despesa (ADR 0827), no cartão "Notas e comprovantes".
 * Mesmo serviço da API /api/v1/entries/{id}/service-receipts.
 *
 *  POST /financeiro/lancamentos/{id}/recibo-prestador                       emite (CSRF)
 *  GET  /financeiro/lancamentos/{id}/recibo-prestador/{receipt}             PDF em papel timbrado para imprimir e assinar
 *  POST /financeiro/lancamentos/{id}/recibo-prestador/{receipt}/cancelar    cancela com motivo (CSRF)
 *
 * Permissões: erp.access + erp.entries.view (abrir o PDF) e erp.entries.manage (emitir e cancelar). O retorno vai para a
 * tela de onde o usuário veio (EntryAttachmentScreens::back, lista fechada).
 */
final class ServiceReceiptScreens
{
    /** Dados do bloco do recibo no cartão de anexos (null = não é despesa, lançamento novo ou banco desligado). */
    public static function cardData(User $user, ?int $entryId): ?array
    {
        if ($entryId === null || Connect::databaseDisabled()) {
            return null;
        }
        try {
            $data = (new ServiceReceipts())->forEntry($user, $entryId);
        } catch (RegistryNotFound) {
            return null;
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'service_receipt_card_failed']);
            return null;
        }
        if ($data === null) {
            return null;
        }
        return $data + ['canManage' => Access::can('erp.entries.manage', $user), 'methods' => ServiceReceipts::PAYMENT_METHODS];
    }

    public function store(array $data): void
    {
        $id = $this->id($data, 'id');
        $back = erp_url(EntryAttachmentScreens::back($data['voltar'] ?? null, $id)) . '#recibo-prestador';
        $user = $this->guard('manage', $back);
        if ($user === null) {
            return;
        }
        if (!csrf_verify($data)) {
            (new Message())->error('Sua sessão expirou. Preencha o recibo de novo.')->flash();
            redirect($back);
            return;
        }
        try {
            $receipt = (new ServiceReceipts())->issue($user, $id, $data);
            (new Message())->success(sprintf('Recibo nº %d emitido. Clique em Imprimir, peça a assinatura do prestador e anexe a cópia assinada como Recibo.', $receipt['id']))->flash();
        } catch (InvalidArgumentException | DomainException $error) {
            (new Message())->error($error->getMessage())->flash();
        } catch (RegistryNotFound) {
            (new Message())->error('Lançamento não encontrado no seu escopo.')->flash();
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'service_receipt_issue_failed']);
            (new Message())->error('Não foi possível emitir o recibo agora. Tente de novo.')->flash();
        }
        redirect($back);
    }

    public function cancel(array $data): void
    {
        $id = $this->id($data, 'id');
        $back = erp_url(EntryAttachmentScreens::back($data['voltar'] ?? null, $id)) . '#recibo-prestador';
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
            $service = new ServiceReceipts();
            $receipt = $service->find($user, $this->id($data, 'receipt'));
            if ($receipt['entry_id'] !== $id) {
                throw new RegistryNotFound();
            }
            $service->cancel($user, $receipt['id'], $data['reason'] ?? null);
            (new Message())->success('Recibo cancelado. A despesa pode ter outro recibo.')->flash();
        } catch (InvalidArgumentException | DomainException $error) {
            (new Message())->error($error->getMessage())->flash();
        } catch (RegistryNotFound) {
            (new Message())->error('Recibo não encontrado.')->flash();
        }
        redirect($back);
    }

    public function pdf(array $data): void
    {
        $id = $this->id($data, 'id');
        $user = $this->guard('view', erp_url(EntryAttachmentScreens::ROUTE));
        if ($user === null) {
            return;
        }
        try {
            $service = new ServiceReceipts();
            $receipt = $service->find($user, $this->id($data, 'receipt'));
            if ($receipt['entry_id'] !== $id) {
                throw new RegistryNotFound();
            }
            $pdf = $service->pdf($user, $receipt['id']);
        } catch (RegistryNotFound) {
            http_response_code(404);
            echo 'Recibo não encontrado.';
            return;
        }
        ListDocument::send('pdf', $pdf['content'], $pdf['filename']);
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
            (new Message())->error($action === 'manage' ? 'Você pode consultar, mas não emitir nem cancelar recibos.' : 'Você não tem permissão para ver os lançamentos.')->flash();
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
