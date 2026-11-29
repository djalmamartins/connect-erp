<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Services\Privacy\LegalDocuments;
use Source\Services\Privacy\LegalPages;
use Source\Support\CleanInstall;

/**
 * ADR 0712: a migration troca o texto genérico do Studio pelo de 20/11/2026 (guardando o antigo em rascunho), o site
 * passa a ler a página do Studio e cada texto novo fica no histórico com a versão aceita.
 */
final class LegalPagesStudioIntegrationTest extends TestCase
{
    private function migrate(): void
    {
        $sql = (string)file_get_contents(dirname(__DIR__, 3) . '/database/migrations/20261129_1700_legal_pages_studio.sql');
        foreach (CleanInstall::statements($sql) as $statement) {
            $this->pdo->exec($statement);
        }
        LegalPages::forget();
    }

    protected function tearDown(): void
    {
        LegalPages::forget();
        parent::tearDown();
    }

    public function testMigrationKeepsOldStudioTextAndPublishesTheCompleteOne(): void
    {
        $this->pdo->exec("INSERT INTO pages (author, title, uri, content, status, post_at) VALUES
            (NULL, 'Política de privacidade', 'politica-de-privacidade', '<p>Texto antigo genérico do site anterior.</p>', 'post', NOW())");
        $this->migrate();

        $backup = $this->pdo->query("SELECT title, content, status FROM pages WHERE uri = 'politica-de-privacidade-texto-antigo'")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('draft', $backup['status']);
        self::assertStringContainsString('Texto antigo genérico', $backup['content']);
        self::assertStringContainsString('(texto antigo do Studio)', $backup['title']);

        $privacy = $this->pdo->query("SELECT content, legal_version, status FROM pages WHERE uri = 'politica-de-privacidade'")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(LegalPages::defaultContent(LegalPages::PRIVACY_URI), $privacy['content']);
        self::assertSame([LegalDocuments::PRIVACY, 'post'], [$privacy['legal_version'], $privacy['status']]);
        $terms = $this->pdo->query("SELECT content, legal_version FROM pages WHERE uri = 'termos-de-uso'")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(LegalPages::defaultContent(LegalPages::TERMS_URI), $terms['content'], 'sem página de termos, a migration cria');
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM pages WHERE uri = 'termos-de-uso-texto-antigo'")->fetchColumn());
        self::assertSame(2, (int)$this->pdo->query('SELECT COUNT(*) FROM legal_document_versions')->fetchColumn());
        self::assertSame(2, (int)$this->pdo->query("SELECT COUNT(*) FROM legal_document_versions WHERE content_sha256 = SHA2(content, 256)")->fetchColumn());

        $this->migrate();
        self::assertSame(3, (int)$this->pdo->query("SELECT COUNT(*) FROM pages")->fetchColumn(), 'reaplicar não duplica');
        self::assertSame(2, (int)$this->pdo->query('SELECT COUNT(*) FROM legal_document_versions')->fetchColumn());
    }

    public function testSiteReadsStudioTextAndVersionAndKeepsHistory(): void
    {
        $this->migrate();
        $pages = new LegalPages($this->pdo);
        $document = $pages->document(LegalPages::PRIVACY_URI);
        self::assertTrue($document['from_studio']);
        self::assertSame(LegalDocuments::PRIVACY, LegalDocuments::privacyVersion(), 'mesmo texto de 20/11: ninguém aceita de novo');

        $id = (int)$document['page_id'];
        $this->pdo->prepare("UPDATE pages SET content = :c, legal_version = '2026-11-29' WHERE id = :id")
            ->execute(['c' => '<p>Novo texto da {{empresa}}.</p>', 'id' => $id]);
        self::assertTrue($pages->snapshot(LegalPages::PRIVACY_URI, $id, '2026-11-29', 'Política de Privacidade', '<p>Novo texto da {{empresa}}.</p>', null));
        self::assertFalse($pages->snapshot(LegalPages::PRIVACY_URI, $id, '2026-11-29', 'Política de Privacidade', '<p>Novo texto da {{empresa}}.</p>', null), 'mesmo texto não duplica');
        LegalPages::forget();
        self::assertSame('2026-11-29', LegalDocuments::privacyVersion());
        self::assertStringContainsString('Novo texto da ' . htmlspecialchars(CONF_SITE_NAME), LegalPages::render((new LegalPages($this->pdo))->document(LegalPages::PRIVACY_URI)['content']));
        self::assertSame(3, (int)$this->pdo->query('SELECT COUNT(*) FROM legal_document_versions')->fetchColumn());

        // Rascunho: o site volta ao texto padrão e à versão padrão.
        $this->pdo->exec("UPDATE pages SET status = 'draft' WHERE id = {$id}");
        LegalPages::forget();
        self::assertFalse((new LegalPages($this->pdo))->document(LegalPages::PRIVACY_URI)['from_studio']);
        self::assertSame(LegalDocuments::PRIVACY, LegalDocuments::privacyVersion());
    }
}
