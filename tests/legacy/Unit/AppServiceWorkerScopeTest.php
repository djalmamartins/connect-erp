<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * ADR 0717: o escopo do service worker do app do morador termina em "/" (o servidor permite "/app/"). Com "/app" o
 * navegador recusava o registro em todas as telas e o modo sem internet nunca ligava.
 */
final class AppServiceWorkerScopeTest extends TestCase
{
    public function testScopeEndsWithSlash(): void
    {
        $root = dirname(__DIR__, 3) . '/container/app/connect/v1/';
        foreach (['default.php', 'partials/bare.php'] as $file) {
            $html = (string)file_get_contents($root . $file);
            self::assertStringContainsString("data-scope=\"<?= \$this->e(rtrim(app_url('/'), '/') . '/') ?>\"", $html, $file);
        }
    }
}
