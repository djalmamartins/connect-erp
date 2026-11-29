<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\Erp\AppUsage;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Erp\CondominiumContext;

/**
 * Relatórios › Uso dos aplicativos (CN-019, ADR 0730): quem já entrou e quem nunca entrou nos apps e no sistema,
 * por condomínio e unidade, com o último acesso e por onde (app no iPhone, no Android ou navegador). Lê pelo mesmo
 * serviço da API (GET /api/v1/reports/app-usage), no condomínio da barra superior (vazio = todos do escopo).
 * Ver exige erp.residents.view; a parte da equipe, também erp.users.view. Imprimir pela base única (?imprimir=1).
 */
final class AppUsageScreens
{
    public const PAGE_ID = 'CN-019';
    public const PAGES = [self::PAGE_ID => 'pages/reports/app-usage'];

    /** @return array<string, mixed> */
    public function data(User $user, string $id): array
    {
        if (!isset(self::PAGES[$id]) || Connect::databaseDisabled() || !Access::can('erp.residents.view', $user)) {
            return ['usageReady' => false];
        }
        $context = CondominiumContext::id();
        $filters = ['situacao' => is_string($_GET['situacao'] ?? null) ? $_GET['situacao'] : '', 'plataforma' => is_string($_GET['plataforma'] ?? null) ? $_GET['plataforma'] : ''];
        try {
            return ['usageReady' => true, 'usage' => (new AppUsage())->report($user, $context, $filters), 'usageContext' => $context, 'usageError' => null];
        } catch (CondominiumAccessDenied) {
            return ['usageReady' => true, 'usage' => null, 'usageContext' => $context, 'usageError' => 'Condomínio não encontrado no seu escopo.'];
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'app_usage_screen_failed']);
            return ['usageReady' => true, 'usage' => null, 'usageContext' => $context, 'usageError' => 'Não foi possível carregar agora. Tente de novo em instantes.'];
        }
    }
}
