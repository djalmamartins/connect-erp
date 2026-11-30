<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * ADR 0732: site, Central de Ajuda e e-mails sem Google Fonts. A página não pode chamar fonts.googleapis.com nem
 * fonts.gstatic.com, porque isso manda o IP do visitante ao Google antes do aceite dos cookies (LGPD, ADR 0604).
 */
final class NoGoogleFontsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testNoPageOrStylesheetLoadsGoogleFonts(): void
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT . '/container', RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!in_array($file->getExtension(), ['php', 'css', 'js', 'html'], true)) {
                continue;
            }
            $text = (string)file_get_contents($file->getPathname());
            if (str_contains($text, 'fonts.googleapis.com') || str_contains($text, 'fonts.gstatic.com')) {
                $found[] = substr($file->getPathname(), strlen(self::ROOT) + 1);
            }
        }
        self::assertSame([], $found, 'Use container/shared/assets/fonts/fonts.css.');
    }

    public function testLocalFontsExistWithTheirLicenses(): void
    {
        $dir = self::ROOT . '/container/shared/assets/fonts/';
        $css = (string)file_get_contents($dir . 'fonts.css');
        preg_match_all('/url\(([^)]+)\)/', $css, $m);
        self::assertNotEmpty($m[1]);
        foreach ($m[1] as $font) {
            self::assertFileExists($dir . $font);
        }
        foreach (["'DM Sans'", "'Montserrat'", "'Inter'", "'Material Symbols Outlined'", '.material-symbols-outlined'] as $needle) {
            self::assertStringContainsString($needle, $css);
        }
        foreach (['DMSans-OFL.txt', 'Inter-OFL.txt', 'Montserrat-OFL.txt', 'MaterialSymbols-LICENSE-Apache-2.0.txt'] as $license) {
            self::assertFileExists($dir . $license);
        }
        foreach (['web/default/v1/layouts/theme.php', 'web/default/v1/layouts/sales.php', 'web/default/v1/layouts/error.php', 'web/support/v1/layouts/theme.php'] as $layout) {
            self::assertStringContainsString('/container/shared/assets/fonts/fonts.css', (string)file_get_contents(self::ROOT . '/container/' . $layout), $layout);
        }
    }
}
