<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Source\Services\OnboardingAttachments;
use Source\Services\OnboardingChecklist;
use Source\Services\OnboardingSchedule;

/** Regras puras do quadro do checklist (ADR 0691). */
final class OnboardingBoardRulesTest extends TestCase
{
    public function testSuggestedDayIsThreeDaysBeforeDueAndNeverInThePast(): void
    {
        $today = new DateTimeImmutable('2026-11-28 15:00');
        self::assertSame('2026-12-05', OnboardingSchedule::suggest('2026-12-08', $today));
        self::assertSame('2026-11-28', OnboardingSchedule::suggest('2026-11-29', $today), 'Prazo perto: hoje.');
        self::assertSame('2026-11-28', OnboardingSchedule::suggest('2026-11-01', $today), 'Prazo vencido: hoje.');
        self::assertSame('2026-11-28', OnboardingSchedule::suggest(null, $today));
        self::assertSame('Checklist: CNPJ do condomínio', OnboardingSchedule::title('CNPJ do condomínio'));
        self::assertSame(180, mb_strlen(OnboardingSchedule::title(str_repeat('á', 300))));
    }

    public function testFolderAndAppDefaultsByCategory(): void
    {
        self::assertSame('documentos', OnboardingAttachments::folderFor('documentacao', 'cnpj'));
        self::assertSame('atas', OnboardingAttachments::folderFor('documentacao', 'ata_sindico'));
        self::assertSame('contratos', OnboardingAttachments::folderFor('manutencao'));
        self::assertSame('outros', OnboardingAttachments::folderFor('desconhecida'));
        foreach (OnboardingChecklist::CATEGORIES as $category) {
            self::assertArrayHasKey(OnboardingAttachments::folderFor($category), \Source\Services\Erp\VirtualDisk::FOLDERS, 'Toda categoria cai numa pasta que existe.');
        }
        self::assertTrue(OnboardingAttachments::sharedByDefault('documentacao'));
        self::assertTrue(OnboardingAttachments::sharedByDefault('seguros'));
        self::assertFalse(OnboardingAttachments::sharedByDefault('pessoas'), 'Funcionários nunca vão ao app por padrão (LGPD).');
        self::assertFalse(OnboardingAttachments::sharedByDefault('financeiro'));
    }

    public function testMigrationAddsFolderAndTablesWithRollback(): void
    {
        $dir = dirname(__DIR__, 3) . '/database/migrations/';
        $up = (string)file_get_contents($dir . '20261128_1400_onboarding_board.sql');
        $down = (string)file_get_contents($dir . '20261128_1400_onboarding_board.down.sql');
        self::assertStringContainsString("'documentos'", $up);
        self::assertStringContainsString('condominium_onboarding_attachments', $up);
        self::assertStringContainsString('condominium_onboarding_comments', $up);
        self::assertStringContainsString('`work_date`', $up);
        self::assertStringContainsString("SET `folder` = 'outros' WHERE `folder` = 'documentos'", $down);
        self::assertContains('work_date', OnboardingChecklist::EDITABLE);
    }
}
