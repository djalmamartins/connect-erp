<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Telas de notebook (1366 e 1280 px) com o menu de 270 px, ADR 0741. Pedido do Djalma em 01/12/2026: a Agenda do
 * Meu Dia ficava espremida em três colunas; o Painel da visita passa para largura total e a tela divide em duas.
 */
final class NotebookLayoutTest extends TestCase
{
    private const ERP = __DIR__ . '/../../../container/erp/connect/v1';

    private static function css(string $file): string
    {
        return (string)file_get_contents(self::ERP . '/assets/css/' . $file);
    }

    public function testMyDayColumnsFollowTheBoardWidthNotTheWindow(): void
    {
        $css = self::css('my-day.css');
        self::assertStringContainsString('.md-board { container-type: inline-size; container-name: md-board; }', $css);
        self::assertStringContainsString('.md-grid { display: grid; gap: var(--erp-space-4); grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);', $css);
        self::assertStringContainsString('.md-visit { grid-column: 1 / -1; order: -1; }', $css);
        self::assertStringContainsString('.md-visit--empty { order: 1; }', $css);
        self::assertStringContainsString('@container md-board (min-width: 1240px)', $css);
        self::assertStringNotContainsString('@media (max-width: 1180px)', $css, 'a janela não mede o espaço do quadro: o menu lateral ocupa 270 px');

        $page = (string)file_get_contents(self::ERP . '/pages/my-day/index.php');
        self::assertStringContainsString("<div class=\"md-board\">\n<div class=\"md-grid\">", $page);
        self::assertStringContainsString("md-visit<?= \$panel === null ? ' md-visit--empty' : '' ?>", $page);
    }

    public function testSharedErpRulesForNarrowContent(): void
    {
        $css = self::css('erp.css');
        self::assertStringContainsString('.erp-form { display: grid; gap: var(--erp-space-4); align-content: start; }', $css);
        self::assertStringContainsString('.erp-navbar .erp-breadcrumbs ol { flex-wrap: nowrap; min-width: 0; }', $css);
        self::assertStringContainsString('@media (max-width: 1440px) { .erp-condo-switch__label { position: absolute;', $css);
        self::assertMatchesRegularExpression('/@container \(max-width: 360px\) \{\s*\.erp-form__grid > \[class\*="erp-col-"\]/', $css);
        self::assertStringContainsString(':not(:has(> div:nth-of-type(3))) { display: flex; flex-wrap: wrap; }', $css);
        self::assertStringContainsString('.erp-board-picker__tabs { margin-bottom: 12px; flex-wrap: wrap;', $css);

        $bundle = (string)file_get_contents(self::ERP . '/assets/erp.min.css');
        self::assertStringContainsString('container-name:md-board', str_replace(' ', '', $bundle), 'erp.min.css regenerado');
    }

    public function testHelpDeskQueueFiltersBreakBeforeTheyGetCut(): void
    {
        $shell = (string)file_get_contents(__DIR__ . '/../../../container/cms/studio/v1/assets/css/connect-shell.css');
        self::assertMatchesRegularExpression('/@media \(max-width: 1600px\) \{\s*\.studio-helpdesk-toolbar \{ align-items: stretch; flex-direction: column; \}/', $shell);
        self::assertStringContainsString('.studio-helpdesk-filters > select { flex: 1 1 150px; width: auto; min-width: 0; }', $shell);
    }
}
