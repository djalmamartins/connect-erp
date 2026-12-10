<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;

/** ADR 0816: imagem de depoimento fica protegida e aparece como "DP" na Biblioteca de mídia. */
final class MediaUsageTestimonialsTest extends TestCase
{
    public function testTestimonialCoversCountAsUsage(): void
    {
        $code = (string)file_get_contents(__DIR__ . '/../../../source/Controllers/Studio/Studio.php');
        self::assertStringContainsString('"brief" => ["cover", "depoimentos"]', $code);
        self::assertStringContainsString("'table' => \$table", $code, 'cada tabela conferida à parte');
        $view = (string)file_get_contents(__DIR__ . '/../../../container/cms/studio/v1/components/media/home.php');
        self::assertStringContainsString("'DP'", $view);
    }
}
