<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Controllers\Erp\Connect\CompanyFinanceScreens;
use Source\Controllers\Erp\Connect\Panel;
use Source\Services\Erp\ErpNav;

/** Minha empresa (CN-016 a CN-018, ADR 0703): menu próprio, rotas, permissões só do Administrador global (o Gerente ficou de fora, ADR 0709), CSRF e API. */
final class ErpCompanyFinanceScreensTest extends TestCase
{
    private function file(string $path): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function testMenuCatalogAndRoutes(): void
    {
        $catalog = require dirname(__DIR__, 3) . '/container/erp/connect/v1/components/layout/catalog.php';
        self::assertSame('Minha empresa', $catalog['groups']['minha-empresa']['label']);
        self::assertSame([CompanyFinanceScreens::ROUTE, CompanyFinanceScreens::ENTRIES_ROUTE, CompanyFinanceScreens::BILLS_ROUTE], [
            $catalog['pages'][CompanyFinanceScreens::DASHBOARD_ID]['route'], $catalog['pages'][CompanyFinanceScreens::ENTRIES_ID]['route'], $catalog['pages'][CompanyFinanceScreens::BILLS_ID]['route']]);
        $nav = ErpNav::build($catalog, 'novo');
        // ADR 0811: a nota fiscal da Connect entra em Minha empresa em quatro páginas.
        self::assertSame(['CN-016', 'CN-017', 'CN-018', 'CN-028', 'CN-029', 'CN-030', 'CN-031'], array_column($nav['minha-empresa']['items'], 0));
        self::assertSame('configuracoes', array_keys($nav)[array_search('minha-empresa', array_keys($nav), true) + 1], 'Minha empresa logo antes de Configurações.');
        foreach (['CN-016', 'CN-017', 'CN-018', 'CN-028', 'CN-029', 'CN-030', 'CN-031'] as $id) {
            self::assertSame('erp.company_finance.view', Panel::pagePermissions()[$id], "{$id}: o menu esconde de quem não tem a permissão");
        }
        $routes = $this->file('container/erp/connect/v1/routes.php');
        foreach (['CompanyFinanceScreens::ROUTE, "CompanyFinanceScreens:dashboard"', 'CompanyFinanceScreens::ENTRIES_ROUTE, "CompanyFinanceScreens:create"',
            'CompanyFinanceScreens::ENTRIES_ROUTE . "/{id}/pagar", "CompanyFinanceScreens:pay"', 'CompanyFinanceScreens::BILLS_ROUTE . "/{id}", "CompanyFinanceScreens:saveBill"',
            "\$page['group'] === 'minha-empresa'"] as $needle) {
            self::assertStringContainsString($needle, $routes);
        }
        $api = $this->file('index.php');
        foreach (['"/company-finance/summary", "CompanyFinance:summary"', '"/company-finance/entries/{id}/pay", "CompanyFinance:pay"', '"/company-finance/bills/{id}", "CompanyFinance:updateBill"'] as $needle) {
            self::assertStringContainsString($needle, $api);
        }
        self::assertLessThan(strpos($api, '"/company-finance/entries/{id}", "CompanyFinance:update"'), strpos($api, '"/company-finance/entries/{id}/pay"'));
    }

    public function testPermissionsCsrfAndGlobalAccess(): void
    {
        $controller = $this->file('source/Controllers/Erp/Connect/CompanyFinanceScreens.php');
        self::assertStringContainsString('csrf_verify($data)', $controller);
        self::assertStringContainsString('hasGlobalAccess($user)', $controller, 'O painel soma os honorários de todos os condomínios: só quem acessa todos.');
        self::assertStringNotContainsString('manager', $this->file('database/migrations/20261129_1500_company_entries_adjusted.sql'), 'ADR 0709: o Gerente não abre Minha empresa (pedido do Djalma).');
        self::assertStringContainsString('CompanyFinanceScreens::allowed($user, $level)', $this->file('source/Controllers/Api/V1/CompanyFinance.php'));
        foreach (['dashboard', 'entries', 'bills'] as $view) {
            $html = $this->file("container/erp/connect/v1/pages/company/{$view}.php");
            self::assertSame(substr_count($html, '<form method="post"'), substr_count($html, 'csrf_input()'), "{$view}: CSRF em todo POST");
        }
        $migration = $this->file('database/migrations/20261129_1300_company_finance.sql');
        self::assertStringContainsString("WHERE r.slug IN ('developer','super_admin') AND p.slug IN ('erp.company_finance.view','erp.company_finance.manage')", $migration);
        self::assertStringNotContainsString('`condominium_id`', $migration, 'O caixa da Connect não é de nenhum condomínio (ADR-002, sem tenant_id).');
        self::assertStringContainsString('uq_company_entries_source', $migration);
    }

    public function testParamsAndLabels(): void
    {
        self::assertSame('2026-11', CompanyFinanceScreens::competenceParam('2026-11'));
        self::assertSame(date('Y-m'), CompanyFinanceScreens::competenceParam('2026-13'));
        self::assertSame(date('Y-m'), CompanyFinanceScreens::competenceParam(['x']));
        self::assertSame(['nov/2026', 'jan/2027'], [CompanyFinanceScreens::monthLabel('2026-11'), CompanyFinanceScreens::monthLabel('2027-01')]);
    }
}
