<?php

$environmentFile = dirname(__DIR__, 2) . "/.env";
if (is_file($environmentFile)) {
    // Comentários com # (padrão do .env do Docker) são removidos antes: o parse_ini só aceita ';' e
    // quebrava com '(' num comentário '#' (testar-main.sh, 10/11).
    $environment = parse_ini_string((string)preg_replace('/^\s*#.*$/m', '', (string)file_get_contents($environmentFile)), false, INI_SCANNER_RAW) ?: [];
    $allowedEnvironmentKeys = [
        "APP_ENV", "APP_DEBUG", "APP_URL", "CONNECT_FORCE_HTTPS", "ALERT_EMAIL", "HOSTING_DISK_LIMIT_GB",
        // Central de Ajuda e rotinas (ADR 0357): sem elas aqui, a hospedagem (que só tem o .env) nunca as recebia.
        "CONNECT_ERP_URL", "CONNECT_SUPPORT_HOURS", "CONNECT_SAC_HOURS", "CONNECT_JOB_HOST",
        // CNPJ da Connect no rodapé dos e-mails (ADR 0397).
        "CONNECT_CNPJ",
        // Push do app do morador (ADR 0642): log (padrão, não envia) ou expo; token de acesso do Expo opcional.
        "CONNECT_RESIDENT_PUSH", "EXPO_ACCESS_TOKEN",
        // Push dos apps da equipe, SAC e Meu Dia (ADR 0660): log (padrão, não envia) ou expo.
        "TEAM_PUSH_DELIVERY",
        "DB_HOST", "DB_PORT", "DB_USER", "DB_PASS", "DB_NAME",
        "MOVESOS_ENV", "MOVESOS_DB_HOST", "MOVESOS_DB_PORT",
        "MOVESOS_DB_USER", "MOVESOS_DB_PASS", "MOVESOS_DB_NAME",
        "MOVESOS_TEST_DB_HOST", "MOVESOS_TEST_DB_PORT", "MOVESOS_TEST_DB",
        "MOVESOS_TEST_DB_USER", "MOVESOS_TEST_DB_PASS", "MOVESOS_TEST_DB_SOCKET",
        "INTER_API_URL", "INTER_CLIENT_ID", "INTER_CLIENT_SECRET",
        "INTER_SCOPE", "INTER_CERT_PATH", "INTER_KEY_PATH",
        // SMTP (ADR 0060): credenciais fora do banco e fora do Git.
        "MOVESOS_SMTP_HOST", "MOVESOS_SMTP_PORT", "MOVESOS_SMTP_USER", "MOVESOS_SMTP_PASS",
        "MOVESOS_SMTP_SECURE", "MOVESOS_SMTP_AUTH", "MOVESOS_SMTP_FROM_ADDRESS", "MOVESOS_SMTP_FROM_NAME",
        // Seletor DKIM do domínio do remetente (ADR 0382), conferido no deploy-check e no tools/hosting/email-teste.php.
        "MAIL_DKIM_SELECTOR",
        // 2FA (ADR 0023/0028): chave do cofre TOTP e data a partir da qual o 2FA é obrigatório.
        // Sem estas chaves aqui, o Apache do lab (xampp) nunca as recebia e o login entrava sem 2FA.
        "CONNECT_2FA_KEY", "CONNECT_2FA_ENFORCE_FROM", "CONNECT_TRUSTED_PROXIES",
        // ERP: dados de exemplo, entrega de avisos (log/sandbox/production) e antivírus do Disco Virtual.
        "ERP_DEMO_DATA", "ERP_DEMO_DB", "ERP_MAIL_DELIVERY", "ERP_MAIL_SANDBOX_TO", "ERP_AV_MODE", "ERP_AV_ENDPOINT",
        // Cobrança bancária (ADR 0156): chave do cofre das credenciais e base pública do endereço do webhook.
        // Sem elas aqui, o Apache do lab não recebe a chave e o Inter não abre a credencial.
        "CONNECT_BANK_VAULT_KEY", "BANK_WEBHOOK_BASE_URL", "BANK_WEBHOOK_ALLOWED_IPS",
        // Arquivos no OneDrive da Connect (ADR 0373/0374); padrão: disco local.
        "DOCUMENT_STORAGE", "ONEDRIVE_TENANT_ID", "ONEDRIVE_CLIENT_ID", "ONEDRIVE_CLIENT_SECRET", "ONEDRIVE_DRIVE_ID", "ONEDRIVE_FOLDER",
        // Connect Talk dentro do ERP (ADR 0308/0324): cofre dos canais, endereço público, arquivos, Jack e WhatsApp.
        "TALK_ALLOWED_IPS", "TALK_KEY", "TALK_ENV", "TALK_URL", "TALK_STORAGE", "TALK_RATING", "TALK_HTTP_TIMEOUT",
        "TALK_JACK_MODE", "TALK_JACK_WAIT_SECONDS", "TALK_JACK_MAX_WAIT_SECONDS", "TALK_JACK_TYPING_SECONDS",
        "TALK_QUEUE_WARN_MINUTES", "TALK_QUEUE_LATE_MINUTES", "EVOLUTION_URL", "EVOLUTION_API_KEY", "EVOLUTION_WEBHOOK_URL",
        // Site (ADR 0604): GA4 só depois do aceite no banner de cookies (vazio = nenhum rastreador) e links reais das lojas.
        // Webmail da Connect (ADR 0720): endereço do Roundcube no item E-mail do ERP e no alternador.
        "WEBMAIL_URL",
        "SITE_GA4_ID", "SITE_GOOGLE_ADS_ID", "SITE_META_PIXEL_ID", "APP_PLAY_STORE_URL", "APP_APPLE_STORE_URL",
        // Proteção contra robôs (ADR 0799): desafio Cloudflare Turnstile (vazio = só armadilha e tempo mínimo) e
        // a trava geral de robôs, scanners e excesso de pedidos (on, padrão; off só para teste de carga).
        "TURNSTILE_SITE_KEY", "TURNSTILE_SECRET_KEY", "CONNECT_BOT_GUARD",
    ];
    foreach ($allowedEnvironmentKeys as $key) {
        if (getenv($key) === false && array_key_exists($key, $environment)) {
            putenv($key . "=" . (string)$environment[$key]);
        }
    }

    $environmentKeys = [
        "APP_ENV" => "MOVESOS_ENV",
        "DB_HOST" => "MOVESOS_DB_HOST",
        "DB_PORT" => "MOVESOS_DB_PORT",
        "DB_USER" => "MOVESOS_DB_USER",
        "DB_PASS" => "MOVESOS_DB_PASS",
        "DB_NAME" => "MOVESOS_DB_NAME"
    ];
    foreach ($environmentKeys as $source => $target) {
        if (getenv($target) === false && array_key_exists($source, $environment)) {
            putenv($target . "=" . (string)$environment[$source]);
        }
    }
}

/** MovesOS: configuração de infraestrutura e ambiente. */
$movesEnvironment = getenv("MOVESOS_ENV") ?: "production";

if ($movesEnvironment === "testing") {
    $testDatabase = getenv("MOVESOS_TEST_DB") ?: "movesos_test";
    if (!preg_match("~_test$~", $testDatabase)) throw new RuntimeException("O banco de testes deve terminar com _test.");
    define("CONF_DB_HOST", getenv("MOVESOS_TEST_DB_HOST") ?: "127.0.0.1");
    define("CONF_DB_PORT", (int)(getenv("MOVESOS_TEST_DB_PORT") ?: 3306));
    define("CONF_DB_USER", getenv("MOVESOS_TEST_DB_USER") ?: "root");
    define("CONF_DB_PASS", getenv("MOVESOS_TEST_DB_PASS") ?: "");
    define("CONF_DB_NAME", $testDatabase);
} elseif ($movesEnvironment === "local" || strpos($_SERVER["HTTP_HOST"] ?? "", "localhost") !== false || preg_match("/\.lab(?::\d+)?$/i", $_SERVER["HTTP_HOST"] ?? "")) {
    define("CONF_DB_HOST", getenv("MOVESOS_DB_HOST") ?: "127.0.0.1");
    define("CONF_DB_PORT", (int)(getenv("MOVESOS_DB_PORT") ?: 3306));
    define("CONF_DB_USER", getenv("MOVESOS_DB_USER") ?: "root");
    define("CONF_DB_PASS", getenv("MOVESOS_DB_PASS") ?: "");
    define("CONF_DB_NAME", getenv("MOVESOS_DB_NAME") ?: "moves_db");
} else {
    $productionDatabase = ["host" => getenv("MOVESOS_DB_HOST") ?: "", "user" => getenv("MOVESOS_DB_USER") ?: "", "pass" => getenv("MOVESOS_DB_PASS") ?: "", "name" => getenv("MOVESOS_DB_NAME") ?: ""];
    if (in_array("", $productionDatabase, true)) throw new RuntimeException("Configure MOVESOS_DB_HOST, MOVESOS_DB_USER, MOVESOS_DB_PASS e MOVESOS_DB_NAME no ambiente de produção.");
    define("CONF_DB_HOST", $productionDatabase["host"]);
    define("CONF_DB_PORT", (int)(getenv("MOVESOS_DB_PORT") ?: 3306));
    define("CONF_DB_USER", $productionDatabase["user"]);
    define("CONF_DB_PASS", $productionDatabase["pass"]);
    define("CONF_DB_NAME", $productionDatabase["name"]);
}

define("CONF_APP_ENV", $movesEnvironment);
define("CONF_APP_DEBUG", filter_var(getenv("APP_DEBUG") ?: false, FILTER_VALIDATE_BOOL));
define("CONF_APP_URL", rtrim(getenv("APP_URL") ?: "", "/"));

const CONF_DATE = "d/m/Y";
const CONF_DATE_BR = "d/m/Y H:i:s";
const CONF_DATE_APP = "Y-m-d H:i:s";
const CONF_UPLOAD_DIR = "storage";
const CONF_UPLOAD_IMAGE_DIR = "images";
const CONF_UPLOAD_FILE_DIR = "files";
const CONF_UPLOAD_MEDIA_DIR = "medias";
const CONF_IMAGE_CACHE = CONF_UPLOAD_DIR . "/" . CONF_UPLOAD_IMAGE_DIR . "/cache";
const CONF_IMAGE_SIZE = 2000;
const CONF_IMAGE_QUALITY = ["jpg" => 75, "png" => 5];
const CONF_PASSWD_MIN_LEN = 8;
const CONF_PASSWD_MAX_LEN = 40;
const CONF_PASSWD_ALGO = PASSWORD_DEFAULT;
const CONF_PASSWD_OPTION = ["cost" => 10];
