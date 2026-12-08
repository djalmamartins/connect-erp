<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use Source\Core\Connect;
use Source\Models\User;
use Source\Services\Erp\BillingDispatches;
use Source\Services\Support\TicketError;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Erp\CondominiumContext;

/**
 * Cobrança › Envio pelo WhatsApp (CN-026, ADR 0805): agendar o envio dos boletos do mês, que o Connect Talk faz pelo
 * número da API oficial na hora marcada, e acompanhar o resultado de cada boleto. Lê pelo mesmo serviço da API
 * /api/v1/billing-dispatches, no condomínio da barra superior (obrigatório). ?competencia=AAAA-MM muda a prévia e
 * ?envio=ID abre o detalhe. Ver exige erp.bank_charges.view; agendar e cancelar, erp.bank_charges.manage.
 */
final class BillingDispatchScreens
{
    public const PAGE_ID = 'CN-026';
    public const PAGES = [self::PAGE_ID => 'pages/collections/whatsapp-dispatch'];

    /** Competência da prévia (regra pura): a da URL, se válida, ou o mês de hoje. */
    public static function competence(mixed $value, ?string $today = null): string
    {
        return BillingDispatches::competence($value) ?? substr($today ?? date('Y-m-d'), 0, 7);
    }

    /** @return array<string, mixed> */
    public function data(User $user, string $id): array
    {
        if (!isset(self::PAGES[$id]) || Connect::databaseDisabled() || !Access::can('erp.bank_charges.view', $user)) {
            return ['dispatchReady' => false];
        }
        $context = CondominiumContext::id();
        $competence = self::competence($_GET['competencia'] ?? null);
        $open = filter_var($_GET['envio'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $base = ['dispatchReady' => true, 'dispatchContext' => $context, 'dispatchCompetence' => $competence, 'dispatchList' => [],
            'dispatchPreview' => null, 'dispatchDetail' => null, 'dispatchError' => null, 'dispatchCanManage' => Access::can('erp.bank_charges.manage', $user)];
        if ($context === null) {
            return $base;
        }
        try {
            $service = new BillingDispatches();
            $base['dispatchList'] = $service->list($user, $context);
            $base['dispatchPreview'] = $service->preview($user, $context, $competence);
            if ($open !== false && $open !== null) {
                $detail = $service->one($user, (int)$open);
                $base['dispatchDetail'] = $detail['condominium_id'] === $context ? $detail : null;
            }
            return $base;
        } catch (TicketError $error) {
            return ['dispatchError' => $error->status() === 404 ? 'Condomínio ou envio não encontrado no seu escopo.' : $error->getMessage()] + $base;
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'billing_dispatch_screen_failed']);
            return ['dispatchError' => 'Não foi possível carregar agora. Tente de novo em instantes.'] + $base;
        }
    }
}
