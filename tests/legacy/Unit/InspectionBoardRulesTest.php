<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Source\Services\Inspections\InspectionBoard;
use Source\Services\Inspections\InspectionSchedule;

/** Regras puras da vistoria em quadro (ADR 0723). */
final class InspectionBoardRulesTest extends TestCase
{
    public function testSituationAndColumns(): void
    {
        self::assertSame('in_progress', InspectionBoard::situation('issue', 'in_progress'));
        self::assertSame('issue', InspectionBoard::situation('issue', null));
        self::assertSame('ok', InspectionBoard::situation('ok', 'resolved'), 'Andamento só vale para problema.');
        self::assertSame(['issue', 'resolved'], InspectionBoard::toColumns('resolved'));
        self::assertSame(['not_applicable', null], InspectionBoard::toColumns('not_applicable'));
        self::assertCount(6, InspectionBoard::SITUATIONS);
    }

    public function testWhoEditsTheItem(): void
    {
        $open = ['status' => 'in_progress', 'inspector_id' => 1];
        $item = ['result' => 'pending', 'responsible' => null, 'team' => [['id' => 7, 'name' => 'Rafael']]];
        self::assertTrue(InspectionBoard::itemEditable($open, $item, 1, true, false), 'Vistoriador');
        self::assertTrue(InspectionBoard::itemEditable($open, $item, 7, true, false), 'Equipe do item');
        self::assertFalse(InspectionBoard::itemEditable($open, $item, 9, true, false));
        self::assertTrue(InspectionBoard::itemEditable($open, $item, 9, true, true), 'Quem configura vistorias');
        self::assertFalse(InspectionBoard::itemEditable($open, $item, 1, false, false), 'Sem permissão de fazer vistoria');
        $done = ['status' => 'completed', 'inspector_id' => 1];
        self::assertTrue(InspectionBoard::itemEditable($done, ['result' => 'issue'] + $item, 9, true, false), 'Problema segue com a equipe');
        self::assertFalse(InspectionBoard::itemEditable($done, ['result' => 'ok'] + $item, 1, true, true));
        self::assertFalse(InspectionBoard::itemEditable(['status' => 'cancelled', 'inspector_id' => 1], $item, 1, true, true));
    }

    public function testScheduleRules(): void
    {
        $today = new DateTimeImmutable('2026-12-01');
        self::assertSame('2026-12-07', InspectionSchedule::suggest('2026-12-10', $today));
        self::assertSame('2026-12-01', InspectionSchedule::suggest('2026-12-02', $today));
        self::assertSame('2026-12-01', InspectionSchedule::suggest(null, $today));
        self::assertSame('open', InspectionSchedule::mode('in_progress', 'completed'));
        self::assertSame('done', InspectionSchedule::mode('resolved', 'completed'));
        self::assertSame('manual', InspectionSchedule::mode('pending', 'in_progress'));
        self::assertSame('cancel', InspectionSchedule::mode('issue', 'cancelled'));
        self::assertSame('Vistoria: Caixa d\'água', InspectionSchedule::title('Caixa d\'água'));
    }
}
