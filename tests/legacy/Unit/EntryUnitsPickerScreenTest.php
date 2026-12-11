<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;

/**
 * ADR 0826 (pedido do Djalma, 11/12/2026): na conta nova, as unidades saem da janela "Selecionar unidades" (casinha ao
 * lado do campo, "Selecionar todas", busca, unidade/bloco/proprietário) e "Conta e comprovante" fica lado a lado e compacto.
 */
final class EntryUnitsPickerScreenTest extends TestCase
{
    private function file(string $path): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function testUnitsComeFromThePickerWindow(): void
    {
        $component = $this->file('container/erp/connect/v1/components/forms/entry-units.php');
        foreach (['<dialog class="erp-modal', 'Selecionar unidades', 'data-entry-units-all', 'data-entry-units-search', 'data-entry-units-confirm',
            'data-entry-units-cancel', 'Proprietário / inquilino', 'Forma de divisão', "\$icon('home'", 'aria-haspopup="dialog"', 'name="unit_id"'] as $needle) {
            self::assertStringContainsString($needle, $component, $needle);
        }
        self::assertStringNotContainsString('type="checkbox" name="extra_unit_ids[]"', $component, 'A lista inteira não fica mais no formulário.');
        self::assertDoesNotMatchRegularExpression('/<input type="checkbox"[^>]*\bname=/', $component, 'As caixinhas da janela não têm nome: só o que for confirmado vai no envio.');

        $form = $this->file('container/erp/connect/v1/pages/registry/form.php');
        self::assertStringContainsString("\$name === 'unit_id' && (\$entryUnits ?? false) === true", $form, 'O campo Unidade vira o seletor no lançamento novo.');
        self::assertSame(1, substr_count($form, "components/forms/entry-units"));

        $js = $this->file('container/erp/connect/v1/assets/js/erp.js');
        foreach (["add('unit_id'", "add('extra_unit_ids[]'", "'Selecionar todas ('", "event.key === 'Enter'", 'if (!confirmed)'] as $needle) {
            self::assertStringContainsString($needle, $js, $needle);
        }
        self::assertStringContainsString('Selecionar todas (', $this->file('container/erp/connect/v1/assets/erp.min.js'), 'Bundle publicado com a mudança.');
        self::assertStringContainsString('pickerRows(', $this->file('source/Controllers/Erp/Connect/Registry.php'));
        self::assertStringContainsString("Access::can('erp.residents.view', \$user)", $this->file('source/Controllers/Erp/Connect/Registry.php'), 'Nomes só para quem vê moradores.');
    }

    public function testFilesSideBySideAndCompact(): void
    {
        $files = $this->file('container/erp/connect/v1/components/forms/entry-files.php');
        self::assertStringContainsString('erp-entry-files__pair', $files);
        self::assertSame(2, substr_count($files, 'data-cx-upload-size="compact"'));
        $css = $this->file('container/erp/connect/v1/assets/erp.min.css');
        self::assertStringContainsString('.erp-entry-files__pair{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr))', $css, 'Lado a lado e empilha em tela estreita.');
        self::assertStringContainsString('.erp-units-dialog__table', $css);
    }
}
