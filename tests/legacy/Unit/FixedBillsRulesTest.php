<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Controllers\Erp\Connect\Registry;
use Source\Services\Erp\FixedBills;

/** Contas fixas no checklist de chegada (ADR 0724): o que falta, o rótulo do dia e a volta para a ficha. */
final class FixedBillsRulesTest extends TestCase
{
    public function testMissingSkipsWhatIsAlreadyRegistered(): void
    {
        $keys = array_column(FixedBills::missing(['Água e esgoto · Copasa', 'Energia das áreas comuns · CEMIG', 'Salário do zelador']), 'key');
        self::assertSame(['gas', 'telefone', 'fgts', 'inss'], $keys);
        self::assertCount(count(FixedBills::SUGGESTIONS), FixedBills::missing([]));
        self::assertSame([], FixedBills::missing(['Copasa', 'Cemig', 'Gasmig', 'Internet', 'Folha', 'FGTS', 'INSS']));
    }

    public function testSuggestionsAreFromMinasGerais(): void
    {
        $labels = implode(' ', array_column(FixedBills::SUGGESTIONS, 'label'));
        foreach (['Copasa', 'Cemig', 'Gasmig'] as $company) {
            self::assertStringContainsString($company, $labels);
        }
        self::assertSame('business_day', FixedBills::SUGGESTIONS['salarios']['due_rule']);
        self::assertSame('guia', FixedBills::SUGGESTIONS['fgts']['payment_method']);
    }

    public function testDueLabel(): void
    {
        self::assertSame('Dia 10', FixedBills::dueLabel(10, null));
        self::assertSame('Dia 10', FixedBills::dueLabel(10, 'day'));
        self::assertSame('5º dia útil', FixedBills::dueLabel(5, 'business_day'));
    }

    public function testChecklistReturnOnlyAcceptsTheItemOfTheChecklist(): void
    {
        self::assertSame('/condominios/7/checklist?item=42#ficha', Registry::checklistReturn(7, '42'));
        self::assertNull(Registry::checklistReturn(7, 'https://evil.example'));
        self::assertNull(Registry::checklistReturn(7, '0'));
        self::assertNull(Registry::checklistReturn(0, '42'));
        self::assertNull(Registry::checklistReturn(7, null));
    }
}
