<?php

declare(strict_types=1);

namespace Source\Services\Privacy;

use PDO;
use Source\Core\Connect;

/**
 * Política de Privacidade e Termos de Uso editados no Studio (ADR 0712).
 *
 * O texto do site vem da página do Studio com o mesmo endereço (politica-de-privacidade, termos-de-uso) quando ela
 * está publicada. Sem a página (instalação nova, rascunho ou banco fora do ar), vale o texto padrão de
 * source/Services/Privacy/legal/*.html, que é o mesmo da versão de 20/11/2026 (ADR 0604).
 *
 * A versão aceita pelos moradores e pelos pedidos de proposta fica em pages.legal_version. Ela só muda quando quem
 * edita marca "mudança importante" no Studio; aí todos aceitam de novo na próxima entrada. Toda gravação com texto
 * diferente guarda uma cópia em legal_document_versions, para provar qual texto estava no ar em cada data.
 *
 * Marcações que o texto pode usar (trocadas na hora de mostrar, com os dados de Configurações do Studio):
 * {{empresa}}, {{identificacao}} e {{cookies-opcionais}}. Um link para "#cookies" reabre o banner de cookies.
 */
final class LegalPages
{
    public const PRIVACY_URI = 'politica-de-privacidade';
    public const TERMS_URI = 'termos-de-uso';

    /** Endereço => [documento, título, versão padrão, descrição para o Google]. */
    public const DOCUMENTS = [
        self::PRIVACY_URI => ['privacy', 'Política de Privacidade', LegalDocuments::PRIVACY,
            'Como tratamos dados pessoais: quais dados, para quê, por quanto tempo e como exercer seus direitos.'],
        self::TERMS_URI => ['terms', 'Termos de Uso', LegalDocuments::TERMS,
            'Regras de uso do site, do ERP, do portal e do aplicativo do morador.'],
    ];

    public const PLACEHOLDERS = [
        '{{empresa}}' => 'nome da administradora',
        '{{identificacao}}' => 'razão social, CNPJ, endereço e encarregado de dados',
        '{{cookies-opcionais}}' => 'lista dos cookies opcionais ligados no site',
    ];

    /** @var array<string, array{title:string, content:string, version:string, page_id:?int, from_studio:bool}> */
    private static array $cache = [];

    public function __construct(private ?PDO $pdo = null)
    {
    }

    public static function isLegal(?string $uri): bool
    {
        return isset(self::DOCUMENTS[(string)$uri]);
    }

    /** Limpa o que foi lido nesta requisição (depois de gravar no Studio e nos testes). */
    public static function forget(): void
    {
        self::$cache = [];
    }

    /**
     * Texto em vigor: página publicada do Studio ou o texto padrão.
     *
     * @return array{title:string, content:string, version:string, page_id:?int, from_studio:bool}
     */
    public function document(string $uri): array
    {
        if (!self::isLegal($uri)) {
            throw new \InvalidArgumentException('Documento legal desconhecido.');
        }
        if (isset(self::$cache[$uri])) {
            return self::$cache[$uri];
        }
        [, $title, $defaultVersion] = self::DOCUMENTS[$uri];
        $document = ['title' => $title, 'content' => self::defaultContent($uri), 'version' => $defaultVersion, 'page_id' => null, 'from_studio' => false];
        try {
            $statement = $this->pdo()->prepare("SELECT id, title, content, legal_version FROM pages
                WHERE uri = :uri AND status = 'post' AND (post_at IS NULL OR post_at <= NOW()) ORDER BY id LIMIT 1");
            $statement->execute(['uri' => $uri]);
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if ($row && trim(strip_tags((string)$row['content'])) !== '') {
                $version = (string)($row['legal_version'] ?? '');
                $document = [
                    'title' => trim((string)$row['title']) !== '' ? (string)$row['title'] : $title,
                    'content' => (string)$row['content'],
                    'version' => self::validVersion($version) ? $version : $defaultVersion,
                    'page_id' => (int)$row['id'],
                    'from_studio' => true,
                ];
            }
        } catch (\Throwable) {
            // Sem banco ou sem a coluna (migration ainda não aplicada): o site mostra o texto padrão.
        }
        return self::$cache[$uri] = $document;
    }

    public function version(string $uri): string
    {
        return $this->document($uri)['version'];
    }

    /** Texto padrão (o mesmo que a migration 20261129_1700 grava no Studio). */
    public static function defaultContent(string $uri): string
    {
        if (!self::isLegal($uri)) {
            return '';
        }
        return (string)file_get_contents(__DIR__ . '/legal/' . $uri . '.html');
    }

    /** Troca as marcações pelos dados da empresa. O texto já passou pelo RichHtml::clean ao ser gravado. */
    public static function render(string $html): string
    {
        $company = htmlspecialchars(self::constant('CONF_SITE_NAME'), ENT_QUOTES, 'UTF-8');
        $identity = self::identityHtml();
        $html = (string)preg_replace('~<p>\s*\{\{identificacao\}\}\s*</p>~u', $identity, $html);
        $html = strtr($html, [
            '{{empresa}}' => $company,
            '{{identificacao}}' => $identity,
            '{{cookies-opcionais}}' => htmlspecialchars(self::optionalCookies(), ENT_QUOTES, 'UTF-8'),
        ]);
        // O link "Cookies" do texto reabre o banner (cookie-consent.js procura [data-cookie-open]).
        return (string)preg_replace('~<a href="(?:/politica-de-privacidade)?#cookies"(?![^>]*data-cookie-open)~', '<a href="#cookies" data-cookie-open', $html);
    }

    /** Razão social, CNPJ, endereço e encarregado de dados (Configurações do Studio, ADR 0604). Campo vazio não aparece. */
    public static function identityHtml(): string
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $company = self::constant('CONF_SITE_COMPANY_NAME') ?: self::constant('CONF_SITE_NAME');
        $complement = self::constant('CONF_SITE_ADDR_COMPLEMENT');
        $address = trim(self::constant('CONF_SITE_ADDR_STREET') . ', ' . self::constant('CONF_SITE_ADDR_NUMBER')
            . ($complement !== '' ? ' - ' . $complement : '') . ' - ' . self::constant('CONF_SITE_ADDR_DISTRICT') . ', '
            . self::constant('CONF_SITE_ADDR_CITY') . ' - ' . self::constant('CONF_SITE_ADDR_STATE') . ', ' . self::constant('CONF_SITE_ADDR_ZIPCODE'), ' ,-');
        $email = self::constant('CONF_PRIVACY_EMAIL') ?: self::constant('CONF_MAIL_SUPPORT');
        $officer = self::constant('CONF_PRIVACY_OFFICER');
        $phone = self::constant('CONF_SITE_PHONE');
        $cnpj = self::constant('CONF_SITE_CNPJ');

        $first = '<p><strong>' . $e($company) . '</strong>' . ($cnpj !== '' ? ', CNPJ ' . $e($cnpj) : '') . ($address !== '' ? ', ' . $e($address) : '') . '.</p>';
        $second = '<p>Encarregado pelo tratamento de dados pessoais' . ($officer !== '' ? ': <strong>' . $e($officer) . '</strong>' : '')
            . ($email !== '' ? ', pelo e-mail <a href="mailto:' . $e($email) . '">' . $e($email) . '</a>' : '')
            . ($phone !== '' ? ' ou pelo telefone ' . $e($phone) : '') . '.</p>';
        return $first . "\n" . $second;
    }

    /** "o mapa do Google na página de contato e a estatística de visitas (...)": só o que está ligado no .env. */
    public static function optionalCookies(): string
    {
        $parts = ['o mapa do Google na página de contato'];
        if (LegalDocuments::analyticsId() !== '') {
            $parts[] = 'a estatística de visitas (Google Analytics, com IP anonimizado)';
        }
        $categories = LegalDocuments::cookieCategories();
        if (isset($categories['ads'])) {
            $parts[] = 'os cookies de anúncios e medição de campanhas (' . substr($categories['ads'], strlen('Anúncios e medição de campanhas ('), -1)
                . '), que ajudam a saber se uma campanha trouxe visitas';
        }
        return implode(' e ', $parts);
    }

    /**
     * Guarda uma cópia do texto gravado no Studio quando ele mudou desde a última cópia.
     * Devolve true quando gravou uma cópia nova.
     */
    public function snapshot(string $uri, int $pageId, string $version, string $title, string $content, ?int $userId): bool
    {
        if (!self::isLegal($uri) || !self::validVersion($version)) {
            return false;
        }
        $document = self::DOCUMENTS[$uri][0];
        $hash = hash('sha256', $content);
        $last = $this->pdo()->prepare('SELECT content_sha256, version FROM legal_document_versions WHERE document_key = :d ORDER BY id DESC LIMIT 1');
        $last->execute(['d' => $document]);
        $row = $last->fetch(PDO::FETCH_ASSOC);
        if ($row && $row['content_sha256'] === $hash && $row['version'] === $version) {
            return false;
        }
        $insert = $this->pdo()->prepare('INSERT INTO legal_document_versions (document_key, page_id, version, title, content, content_sha256, created_by)
            VALUES (:document, :page, :version, :title, :content, :hash, :user)');
        $insert->execute(['document' => $document, 'page' => $pageId, 'version' => $version, 'title' => $title,
            'content' => $content, 'hash' => $hash, 'user' => $userId ?: null]);
        self::forget();
        return true;
    }

    public static function validVersion(string $version): bool
    {
        return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $version) && \DateTimeImmutable::createFromFormat('!Y-m-d', $version) !== false;
    }

    private static function constant(string $name): string
    {
        return defined($name) ? trim((string)constant($name)) : '';
    }

    private function pdo(): PDO
    {
        return $this->pdo ??= Connect::getInstance();
    }
}
