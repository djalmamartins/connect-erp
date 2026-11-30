<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\Settings\Settings;

final class SettingsAndVersionsTest extends TestCase
{
    public function testUpdatesSettingsWithoutCreatingAnotherConfigurationRow(): void
    {
        $settings = Settings::dados();
        $settings->site_title = 'Título alterado no teste';

        self::assertTrue($settings->save());
        self::assertSame('Título alterado no teste', Settings::dados()?->site_title);
        self::assertSame(1, (int)$this->pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn());
    }

    public function testRequiredThemeEntrypointsExist(): void
    {
        $root = dirname(__DIR__, 3);
        self::assertFileExists($root . '/container/web/default/v1/default.php');
        self::assertFileExists($root . '/container/web/default/v1/routes.php');
        self::assertFileExists($root . '/container/cms/studio/v1/default.php');
        self::assertFileExists($root . '/container/cms/studio/v1/routes.php');
        self::assertFileExists($root . '/container/cms/studio/v1/layouts/error.php');
        self::assertDirectoryExists($root . '/container/cms/studio/v1/components');
        self::assertDirectoryExists($root . '/container/web/default/v1/pages');
        self::assertFileExists($root . '/container/erp/connect/v1/default.php');
        self::assertFileExists($root . '/container/erp/connect/v1/routes.php');
    }

    public function testCanonicalArchitectureHasNoLegacyParallelTrees(): void
    {
        $root = dirname(__DIR__, 3);

        foreach (['container/themes', 'container/studio', 'source/Public', 'source/Minify'] as $legacy) {
            self::assertDirectoryDoesNotExist($root . '/' . $legacy);
        }

        self::assertSame($root . '/container/web/default/v1', moves_container_path('web', 'connect_by_moves'));
        self::assertSame($root . '/container/cms/studio/v1', moves_container_path('studio', 'moves_studio'));
    }

    public function testVersionsAreIndependentByProduct(): void
    {
        $insert = $this->pdo->prepare("INSERT INTO movesos_versions (product,version,name,status,published_at) VALUES (?,?,?,'current',NOW())");
        $insert->execute(['web', '1.2.0', 'Web']);
        $insert->execute(['studio', '1.2.0', 'Studio']);
        $insert->execute(['support', '1.2.0', 'Suporte']);

        self::assertSame(3, (int)$this->pdo->query("SELECT COUNT(*) FROM movesos_versions WHERE version='1.2.0'")->fetchColumn());
        $this->pdo->exec("UPDATE movesos_versions SET status='archived' WHERE product='web'");
        self::assertSame('current', $this->pdo->query("SELECT status FROM movesos_versions WHERE product='studio'")->fetchColumn());
        self::assertSame('current', $this->pdo->query("SELECT status FROM movesos_versions WHERE product='support'")->fetchColumn());
    }
    /** ADR 0729: histórico de todos os sistemas, sem mexer no que foi publicado à mão. */
    public function testVersionsHistoryMigrationFillsEveryProductAndIsIdempotent(): void
    {
        // O histórico de 29/11 e as continuações (*_versions_history_*.sql), na ordem das migrations.
        $files = array_values(array_filter(glob(dirname(__DIR__, 3) . '/database/migrations/*_versions_history*.sql') ?: [], static fn(string $f): bool => !str_ends_with($f, '.down.sql')));
        sort($files, SORT_STRING);
        self::assertGreaterThanOrEqual(2, count($files));
        $this->pdo->exec("INSERT INTO movesos_versions (product,version,name,notes,status,published_at) VALUES ('app','ALFA','Fundação','Versão inicial deste produto no MovesOS.','current',NOW()),('web','1.0.0','Fundação','Versão inicial deste produto no MovesOS.','current',NOW())");
        $this->pdo->exec("INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES ('studio','3.0.0','Minha versão','Notas escritas à mão no Studio.','archived',1,'2026-11-10 10:00:00')");

        foreach ([1, 2] as $round) {
            foreach ($files as $file) $this->pdo->exec((string)file_get_contents($file));
        }

        $current = [];
        foreach ($this->pdo->query("SELECT product,version FROM movesos_versions WHERE status='current'")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            self::assertArrayNotHasKey($row['product'], $current, 'Mais de uma versão atual em ' . $row['product']);
            $current[$row['product']] = $row['version'];
        }
        self::assertTrue(version_compare($current['erp'], '1.6.0', '>='), 'ERP atual: ' . $current['erp']);
        foreach (\Source\Controllers\Studio\Studio::VERSION_PRODUCTS as $product) {
            self::assertArrayHasKey($product, $current, "Produto sem versão atual: {$product}");
        }
        $codes = ['web' => VERSION_SITE, 'app' => VERSION_APP, 'studio' => VERSION_STUDIO, 'erp' => VERSION_ERP, 'support' => VERSION_SUPPORT,
            'morador' => VERSION_MORADOR, 'meudia' => VERSION_MEUDIA, 'sac' => VERSION_SAC, 'leituras' => VERSION_LEITURAS,
            'portaria' => VERSION_PORTARIA, 'ponto' => VERSION_PONTO, 'webmail' => VERSION_WEBMAIL, 'talk' => VERSION_TALK];
        foreach ($codes as $product => $code) {
            // O código pode subir antes do histórico (outra entrega do dia), mas o histórico nunca passa do código.
            self::assertTrue(version_compare($code, $current[$product], '>='), "Studio > Versões tem {$product} {$current[$product]}, acima do código ({$code})");
            $max = $this->pdo->prepare("SELECT version FROM movesos_versions WHERE product=? AND created_by IS NULL");
            $max->execute([$product]);
            $versions = $max->fetchAll(\PDO::FETCH_COLUMN);
            usort($versions, 'version_compare');
            self::assertSame(end($versions), $current[$product], "A versão atual de {$product} precisa ser a mais nova do histórico");
        }
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM movesos_versions WHERE version='ALFA'")->fetchColumn());
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM movesos_versions WHERE product='web' AND version='1.0.0'")->fetchColumn());
        self::assertStringContainsString('Por que subiu:', (string)$this->pdo->query("SELECT notes FROM movesos_versions WHERE product='web' AND version='1.0.0'")->fetchColumn());
        self::assertSame('Notas escritas à mão no Studio.', $this->pdo->query("SELECT notes FROM movesos_versions WHERE product='studio' AND version='3.0.0'")->fetchColumn());
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM movesos_versions WHERE notes NOT LIKE 'Por que subiu:%' AND created_by IS NULL")->fetchColumn());
        self::assertGreaterThanOrEqual(7, (int)$this->pdo->query("SELECT COUNT(*) FROM movesos_versions WHERE product='erp' AND version LIKE '1.%'")->fetchColumn());
    }
}
