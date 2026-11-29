<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;
use Source\Services\Content\SitePages;
use Source\Services\Privacy\LegalDocuments;
use Source\Services\Privacy\LegalPages;

/**
 * ADR 0712: páginas do Studio abrem no site, o botão de abrir leva ao site em nova aba e a política e os termos do
 * site são os do Studio, com a versão aceita guardada na página e cada texto copiado no histórico.
 */
final class StudioSitePagesTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private function file(string $path): string
    {
        return (string)file_get_contents(self::root() . '/' . $path);
    }

    protected function tearDown(): void
    {
        LegalPages::forget();
        unset($_SERVER['HTTP_HOST']);
        parent::tearDown();
    }

    public function testSiteUrlFromStudioHostPointsToSiteHost(): void
    {
        $_SERVER['HTTP_HOST'] = 'studio.connect.lab';
        self::assertSame('http://www.connect.lab/quem-somos', SitePages::url('quem-somos'));
        self::assertSame('http://www.connect.lab/artigos/um-post', site_url('/artigos/um-post'));
        self::assertStringNotContainsString('studio.', site_url('/politica-de-privacidade'));
    }

    public function testStudioListAndFormOpenTheSiteInNewTab(): void
    {
        $list = $this->file('container/cms/studio/v1/components/pages/home.php');
        self::assertStringNotContainsString("url('/'.\$item->uri)", $list, 'o link antigo abria o endereço dentro do Studio');
        self::assertStringContainsString('SitePages::url($item->uri)', $list);
        self::assertMatchesRegularExpression('~SitePages::url\(\$item->uri\)\) \?>" target="_blank" rel="noopener"~', $list);
        $form = $this->file('container/cms/studio/v1/components/pages/form.php');
        self::assertStringContainsString('Ver no site', $form);
        self::assertStringContainsString('legal_new_version', $form);
        foreach (['blog/post.php', 'faqs/studio.php', 'support/article.php'] as $view) {
            $html = $this->file('container/cms/studio/v1/components/' . $view);
            self::assertDoesNotMatchRegularExpression("~(?<!site_)url\('/(artigos|suporte)~", $html, $view . ' abre o site, não o Studio');
        }
    }

    public function testSiteServesStudioPagesAfterFixedRoutes(): void
    {
        $index = $this->file('index.php');
        self::assertStringContainsString('->page($sitePageMatch[1])', $index, 'o 404 do site procura a página do Studio');
        self::assertTrue(method_exists(\Source\Controllers\Web\Connect\Web::class, 'page'));
        self::assertFileExists(self::root() . '/container/web/default/v1/pages/page.php');
        foreach (['artigos', 'studio', 'erp', 'app', 'api', 'suporte', 'solicite-sua-proposta'] as $uri) {
            self::assertTrue(SitePages::reserved($uri), $uri);
        }
        self::assertFalse(SitePages::reserved('quem-somos'));
    }

    public function testLegalTextFallsBackToDefaultWithoutDatabase(): void
    {
        $document = (new LegalPages())->document(LegalPages::PRIVACY_URI);
        self::assertFalse($document['from_studio']);
        self::assertSame(LegalDocuments::PRIVACY, $document['version']);
        self::assertSame(LegalDocuments::PRIVACY, LegalDocuments::privacyVersion());
        self::assertSame(LegalDocuments::TERMS, LegalDocuments::termsVersion());
        self::assertStringContainsString('id="direitos"', $document['content']);
    }

    public function testRenderReplacesMarkersAndCookieLink(): void
    {
        $html = LegalPages::render('<p>{{identificacao}}</p><p>A {{empresa}} usa {{cookies-opcionais}}. <a href="#cookies">Cookies</a></p>');
        self::assertStringNotContainsString('{{', $html);
        self::assertStringContainsString('Encarregado pelo tratamento de dados pessoais', $html);
        self::assertStringNotContainsString('<p><p>', $html, 'a identificação não fica dentro de outro parágrafo');
        self::assertStringContainsString('o mapa do Google na página de contato', $html);
        self::assertStringContainsString('<a href="#cookies" data-cookie-open>', $html);
        self::assertStringContainsString(htmlspecialchars(CONF_SITE_NAME), $html);
    }

    public function testMigrationCarriesTheSameDefaultTexts(): void
    {
        $sql = $this->file('database/migrations/20261129_1700_legal_pages_studio.sql');
        foreach ([LegalPages::PRIVACY_URI, LegalPages::TERMS_URI] as $uri) {
            $quoted = "'" . str_replace(['\\', "'"], ['\\\\', "''"], LegalPages::defaultContent($uri)) . "'";
            self::assertStringContainsString($quoted, $sql, "migration com o texto padrão de {$uri}");
            self::assertStringContainsString("'{$uri}-texto-antigo'", $sql, 'o texto antigo do Studio fica guardado');
        }
        self::assertStringContainsString("`legal_version` = '" . LegalDocuments::PRIVACY . "'", $sql, 'mesma versão: ninguém aceita de novo');
        self::assertFileExists(self::root() . '/database/migrations/20261129_1700_legal_pages_studio.down.sql');
    }

    public function testStudioProtectsLegalPages(): void
    {
        $controller = $this->file('source/Controllers/Studio/Studio.php');
        self::assertStringContainsString('não podem ser excluídos', $controller);
        self::assertStringContainsString('->snapshot(', $controller);
        self::assertStringContainsString('SitePages::reserved($uri)', $controller);
    }
}
