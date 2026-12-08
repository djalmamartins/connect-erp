<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\Erp\MonthlyBillingPreview;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Erp\CondominiumContext;

/**
 * Financeiro › Prévia da cobrança do mês (CN-025, ADR 0786): quanto cada unidade paga na competência, com cada fatura,
 * a água/gás/energia, as cobranças extras e o total, antes e depois de emitir. Lê pelo mesmo serviço da API
 * (GET /api/v1/reports/monthly-billing-preview), no condomínio da barra superior (obrigatório). ?competencia=AAAA-MM
 * (padrão: o mês de hoje) e ?unidade=ID abre o detalhe da unidade. Ver exige erp.entries.view. Imprimir pela base
 * única (?imprimir=1).
 */
final class BillingPreviewScreens
{
    public const PAGE_ID = 'CN-025';
    public const PAGES = [self::PAGE_ID => 'pages/finance/billing-preview'];

    /** Competência do filtro (regra pura): a da URL, se válida, ou o mês de hoje. */
    public static function competence(mixed $value, ?string $today = null): string
    {
        return MonthlyBillingPreview::competence($value) ?? substr($today ?? date('Y-m-d'), 0, 7);
    }

    /** @return array<string, mixed> */
    public function data(User $user, string $id): array
    {
        if (!isset(self::PAGES[$id]) || Connect::databaseDisabled() || !Access::can('erp.entries.view', $user)) {
            return ['previewReady' => false];
        }
        $context = CondominiumContext::id();
        $competence = self::competence($_GET['competencia'] ?? null);
        $unit = filter_var($_GET['unidade'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $base = ['previewReady' => true, 'preview' => null, 'previewCompetence' => $competence, 'previewUnit' => $unit === false ? null : $unit,
            'previewContext' => $context, 'previewError' => null, 'previewCanIssue' => Access::can('erp.bank_charges.manage', $user),
            'previewCanDispatch' => Access::can('erp.bank_charges.view', $user)];
        if ($context === null) {
            return $base;   // a tela pede o condomínio na barra superior
        }
        try {
            return ['preview' => (new MonthlyBillingPreview())->build($user, $context, $competence)] + $base;
        } catch (CondominiumAccessDenied) {
            return ['previewError' => 'Condomínio não encontrado no seu escopo.'] + $base;
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'billing_preview_screen_failed']);
            return ['previewError' => 'Não foi possível carregar agora. Tente de novo em instantes.'] + $base;
        }
    }
}
