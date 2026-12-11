<?php
/**
 * ####################
 * ###   VALIDATE   ###
 * ####################
 */



/**
 * @param string $email
 * @return bool
 */
function is_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

/**
 * Formata CNPJ de 14 dígitos (00.000.000/0000-00); vazio vira "—" e outros valores
 * são devolvidos sem alteração (o escape fica na view).
 */
function format_cnpj(?string $document): string
{
    $digits = preg_replace('/\D/', '', (string)$document);
    if ($digits === '') {
        return '—';
    }
    if (strlen($digits) !== 14) {
        return (string)$document;
    }
    return substr($digits, 0, 2) . '.' . substr($digits, 2, 3) . '.' . substr($digits, 5, 3) . '/' . substr($digits, 8, 4) . '-' . substr($digits, 12, 2);
}

/**
 * @param string $document
 * @return bool
 */
function is_document(string $document): bool
{
    // Extrai somente os números
    $document = preg_replace('/[^0-9]/is', '', $document);

    // Verifica se é cpf ou cnpj
    if (strlen($document) <= 11){

        // Verifica se foi informado todos os digitos corretamente
        if (strlen($document) != 11) {
            return false;
        }
        // Verifica se foi informada uma sequência de digitos repetidos. Ex: 111.111.111-11
        if (preg_match('/(\d)\1{10}/', $document)) {
            return false;
        }

        // Faz o calculo para validar o CPF
        for ($t = 9; $t < 11; $t++) {
            for ($d = 0, $c = 0; $c < $t; $c++) {
                $d += $document[$c] * (($t + 1) - $c);
            }
            $d = ((10 * $d) % 11) % 10;
            if ($document[$c] != $d) {
                return false;
            }
        }
        return true;
    }else{

        // Verificar se o CNPJ possui 14 dígitos
        if (strlen($document) != 14) {
            return false;
        }

        // Verificar se todos os dígitos são iguais (CNPJ inválido)
        if (preg_match('/(\d)\1{13}/', $document)) {
            return false;
        }

        // Calcular os dígitos verificadores
        for ($i = 0, $j = 5, $soma = 0; $i < 12; $i++) {
            $soma += $document[$i] * $j;
            $j = ($j == 2) ? 9 : $j - 1;
        }

        $resto = $soma % 11;
        $digito1 = ($resto < 2) ? 0 : 11 - $resto;

        for ($i = 0, $j = 6, $soma = 0; $i < 13; $i++) {
            $soma += $document[$i] * $j;
            $j = ($j == 2) ? 9 : $j - 1;
        }

        $resto = $soma % 11;
        $digito2 = ($resto < 2) ? 0 : 11 - $resto;

        // Os DOIS dígitos verificadores precisam conferir. Antes era "&&", o que aceitava
        // CNPJ com um único dígito errado (ex.: 11222333000182).
        return (int)$document[12] === $digito1 && (int)$document[13] === $digito2;
    }


}

/**
 * @param string $password
 * @return bool
 */
function is_passwd(string $password): bool
{
    if (password_get_info($password)['algo'] || (mb_strlen($password) >= CONF_PASSWD_MIN_LEN && mb_strlen($password) <= CONF_PASSWD_MAX_LEN)) {
        return true;
    }
    return false;
}

/**
 * ##################
 * ###   STRING   ###
 * ##################
 */

if (!function_exists('esc')) {
    /**
     * Texto do banco na tela (ADR 0799): escapa < > " ' & sem escapar de novo o que já foi gravado como entidade
     * (TextEntities grava "&amp;" e "&lt;"; com double_encode o nome "A &amp; B" apareceria assim na tela).
     */
    function esc(mixed $value): string
    {
        if ($value === null || is_array($value) || is_object($value) && !method_exists($value, '__toString')) {
            return '';
        }
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false);
    }
}

/**
 * @param string $string
 * @return string
 */
function str_slug(string $string): string
{
    $string = filter_var(mb_strtolower($string), FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $formats = 'ÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖØÙÚÛÜüÝÞßàáâãäåæçèéêëìíîïðñòóôõöøùúûýýþÿRr"!@#$%&*()_-+={[}]/?;:.,\\\'<>°ºª';
    $replace = 'aaaaaaaceeeeiiiidnoooooouuuuuybsaaaaaaaceeeeiiiidnoooooouuuyybyrr                                 ';

    $slug = str_replace(["-----", "----", "---", "--"], "-",
        str_replace(" ", "-",
            trim(strtr(mb_convert_encoding($string, 'ISO-8859-1', 'UTF-8'), mb_convert_encoding($formats, 'ISO-8859-1', 'UTF-8'), $replace))
        )
    );
    return $slug;
}

/**
 * @param string $string
 * @return string
 */
function str_studly_case(string $string): string
{
    $string = str_slug($string);
    $studlyCase = str_replace(" ", "",
        mb_convert_case(str_replace("-", " ", $string), MB_CASE_TITLE)
    );

    return $studlyCase;
}

/**
 * @param string $string
 * @return string
 */
function str_camel_case(string $string): string
{
    return lcfirst(str_studly_case($string));
}

/**
 * @param string $string
 * @return string
 */
function str_title(string $string): string
{
    return mb_convert_case(filter_var($string, FILTER_SANITIZE_SPECIAL_CHARS), MB_CASE_TITLE);
}

/**
 * @param string $text
 * @return string
 */
function str_textarea(string $text): string
{
    $text = filter_var($text, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $arrayReplace = ["&#10;", "&#10;&#10;", "&#10;&#10;&#10;", "&#10;&#10;&#10;&#10;", "&#10;&#10;&#10;&#10;&#10;"];
    return "<p>" . str_replace($arrayReplace, "</p><p>", $text) . "</p>";
}

/**
 * @param string $string
 * @param int $limit
 * @param string $pointer
 * @return string
 */
function str_limit_words(string $string, int $limit, string $pointer = "..."): string
{
    $string = trim(filter_var($string, FILTER_SANITIZE_SPECIAL_CHARS));
    $arrWords = explode(" ", $string);
    $numWords = count($arrWords);

    if ($numWords < $limit) {
        return $string;
    }

    $words = implode(" ", array_slice($arrWords, 0, $limit));
    return "{$words}{$pointer}";
}

/**
 * @param string $string
 * @param int $limit
 * @param string $pointer
 * @return string
 */
function str_limit_chars(string $string, int $limit, string $pointer = "..."): string
{
    $string = trim(filter_var($string, FILTER_SANITIZE_SPECIAL_CHARS));
    if (mb_strlen($string) <= $limit) {
        return $string;
    }

    $chars = mb_substr($string, 0, mb_strrpos(mb_substr($string, 0, $limit), " "));
    return "{$chars}{$pointer}";
}

/**
 * Estimate reading time from HTML or plain text.
 *
 * @param string|null $content
 * @param int $wordsPerMinute
 * @return int Estimated minutes, always at least 1
 */
function reading_time(?string $content, int $wordsPerMinute = 200): int
{
    if ($wordsPerMinute < 1) {
        $wordsPerMinute = 200;
    }

    $plainText = trim(html_entity_decode(strip_tags($content ?? ""), ENT_QUOTES | ENT_HTML5, "UTF-8"));
    if ($plainText === "") {
        return 1;
    }

    $words = preg_split('/\s+/u', $plainText, -1, PREG_SPLIT_NO_EMPTY);
    return max(1, (int)ceil(count($words) / $wordsPerMinute));
}

/**
 * @param string $price
 * @return string
 */
function str_price(?string $price): string
{
    return "R$ " . number_format((!empty($price) ? $price : 0), 2, ",", ".");
}

/**
 * @param string|null $search
 * @return string
 */
function str_search(?string $search): string
{
    if (!$search) {
        return "all";
    }

    // Letras com acento ficam ("gestão" virava "gesto"; revisão de 23/11). Só letras, números, @ e espaço.
    $search = trim((string)preg_replace("/[^\p{L}\p{N}@ ]/u", "", rawurldecode($search)));
    return ($search !== "" ? mb_substr($search, 0, 80) : "all");
}

/**
 * ###############
 * ###   URL   ###
 * ###############
 */

/**
 * @param string $path
 * @return string
 */
/**
 * "erp.connectcondominios.com.br" → "https://erp.connectcondominios.com.br" quando é exatamente o erp. do domínio do site
 * ($siteBase, ex.: https://www.connectcondominios.com.br); outro host = null, para um Host forjado não virar link (regra pura).
 */
function erp_host_origin(string $host, string $siteBase): ?string
{
    $host = strtolower((string)preg_replace('/:\d+$/', '', trim($host)));
    $domain = (string)preg_replace('/^www\./', '', strtolower((string)parse_url($siteBase, PHP_URL_HOST)));
    return $domain !== '' && $host === 'erp.' . $domain ? 'https://' . $host : null;
}

function is_local_host(): bool
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    return strpos($host, 'localhost') !== false
        || (bool)preg_match('/\.lab(?::\d+)?$/i', $host);
}

/**
 * Keep local asset and route URLs on the host/path used by the request.
 * This supports both a dedicated *.lab virtual host and /_connect on localhost.
 */
function local_url(): string
{
    $host = $_SERVER['HTTP_HOST'] ?? parse_url(CONF_URL_LOCAL, PHP_URL_HOST);
    $forwardedProto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off')
        || $forwardedProto === 'https';
    $scheme = $https ? 'https' : 'http';
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $basePath = rtrim(str_replace('/index.php', '', $scriptName), '/');

    return "{$scheme}://{$host}{$basePath}";
}

function url(?string $path = null): string
{

    if (is_local_host()) {
        $baseUrl = local_url();
        if ($path) {
            return $baseUrl . "/" . ($path[0] == "/" ? mb_substr($path, 1) : $path);
        }
        return $baseUrl;
    }

    // ADR 0813: no host erp.<domínio> da produção os links ficam no próprio host, como no lab (erp.connect.lab).
    // Antes iam para o www. e o login dava CORS e o "/" caía em www./login (404).
    $base = erp_host_origin((string)($_SERVER['HTTP_HOST'] ?? ''), CONF_URL_SSL) ?? CONF_URL_SSL;
    if ($path) {
        return $base . "/" . ($path[0] == "/" ? mb_substr($path, 1) : $path);
    }

    return $base;
}

/**
 * @return string
 */
function url_back(): string
{
    if(!empty($_SERVER["HTTP_REFERER"]) && str_contains($_SERVER["HTTP_REFERER"], CONF_SITE_DOMAIN)){
        return $_SERVER["HTTP_REFERER"];
    }
    return url();
}

/**
 * @param string $url
 */
function redirect(string $url): void
{
    $location = filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    if ($location === null && filter_input(INPUT_GET, "route", FILTER_DEFAULT) != $url) {
        $location = url($url);
    }
    // Nos testes, exit encerraria o PHPUnit no meio da suíte sem relatório.
    if (getenv('MOVESOS_ENV') === 'testing') {
        throw new \Source\Support\RedirectIntercepted($location ?? $url);
    }
    header("HTTP/1.1 302 Redirect");
    if ($location !== null) {
        header("Location: {$location}");
        exit;
    }
}

/**
 * ##################
 * ###   ASSETS   ###
 * ##################
 */

/**
 * @return \Source\Models\User|null
 */
function user(): ?\Source\Models\User
{
    return \Source\Models\Auth::user();
}

/**
 * @return \Source\Core\Session
 */
function session(): \Source\Core\Session
{
    return new \Source\Core\Session();
}

function searchOwner($units_id, $owner): ?string
{
    if(!empty($units_id)){
        $ownerList = (new \Source\Models\Corporation\AppOwner())->find("units_id = :units_id AND owner = :owner AND status = 'confirmed'", "units_id={$units_id}&owner={$owner}")->fetch();
        if(!empty($ownerList)){
            $user = (new \Source\Models\User())->find("id = :id", "id={$ownerList->users_id}")->fetch();
            if(!empty($user)){
                return $user->first_name . " " . $user->last_name;
            }
        }
    }
    return "Adicionar";
}

/**
 * @param string|null $path
 * @param string $theme
 * @return string
 */
function moves_container_theme(string $area, string $theme): string
{
    $aliases = [
        'web' => ['connect_by_moves' => 'default', 'support_by_moves' => 'support'],
        'studio' => ['moves_studio' => 'studio', 'default' => 'studio'],
        // A1: o tema ERP real é container/erp/connect/v1; 'default' vem da migration
        // legada 20260829_canonical_container_paths.sql e continua aceito.
        'erp' => ['default' => 'connect'],
        // Aplicativo do morador (ADR 0302): container/app/connect/v1. 'default' e 'app_connect' vêm
        // das configurações antigas (settings.view_app) e continuam aceitos.
        'residents' => ['app_connect' => 'connect', 'default' => 'connect'],
        // A4: e-mails ficam no ambiente send (container/send/{tema}/v1); 'mail' é o nome legado.
        'send' => ['mail' => 'default', 'send' => 'default'],
    ];

    return $aliases[$area][$theme] ?? $theme;
}

function moves_container_path(string $area, string $theme): string
{
    if ($area === 'web') {
        return dirname(__DIR__, 2) . "/container/web/" . moves_container_theme($area, $theme) . "/v1";
    }
    if ($area === 'studio') {
        return dirname(__DIR__, 2) . "/container/cms/" . moves_container_theme($area, $theme) . "/v1";
    }
    if ($area === 'helpdesk') {
        return dirname(__DIR__, 2) . "/container/cms/helpdesk/v1";
    }
    if ($area === 'erp') {
        return dirname(__DIR__, 2) . "/container/erp/" . moves_erp_theme($theme) . "/v1";
    }
    if ($area === 'send' || $area === 'mail') {
        return dirname(__DIR__, 2) . "/container/send/" . moves_send_theme($theme) . "/v1";
    }
    if ($area === 'residents') {
        return dirname(__DIR__, 2) . "/container/app/" . moves_safe_theme('residents', $theme, 'connect') . "/v1";
    }
    $section = in_array($area, ['studio', 'helpdesk', 'residents'], true)
        ? "apps/{$area}"
        : $area;

    return dirname(__DIR__, 2) . "/container/{$section}/" . moves_container_theme($area, $theme);
}

function moves_container_url(string $area, string $theme, ?string $path = null): string
{
    if ($area === 'web') {
        return url("container/web/" . moves_container_theme($area, $theme) . "/v1" . ($path ? "/" . ltrim($path, "/") : ""));
    }
    if ($area === 'studio') {
        return url("container/cms/" . moves_container_theme($area, $theme) . "/v1" . ($path ? "/" . ltrim($path, "/") : ""));
    }
    if ($area === 'helpdesk') {
        return url("container/cms/helpdesk/v1" . ($path ? "/" . ltrim($path, "/") : ""));
    }
    if ($area === 'erp') {
        return url("container/erp/" . moves_erp_theme($theme) . "/v1" . ($path ? "/" . ltrim($path, "/") : ""));
    }
    if ($area === 'send' || $area === 'mail') {
        return url("container/send/" . moves_send_theme($theme) . "/v1" . ($path ? "/" . ltrim($path, "/") : ""));
    }
    if ($area === 'residents') {
        return url("container/app/" . moves_safe_theme('residents', $theme, 'connect') . "/v1" . ($path ? "/" . ltrim($path, "/") : ""));
    }
    $section = in_array($area, ['studio', 'helpdesk', 'residents'], true)
        ? "apps/{$area}"
        : $area;
    $theme = moves_container_theme($area, $theme);

    return url("container/{$section}/{$theme}" . ($path ? "/" . ltrim($path, "/") : ""));
}

/**
 * Nome do tema ERP vindo de settings.view_erp, resolvido por alias e restrito a
 * [a-z0-9_-] para que um valor inválido no banco não monte caminhos fora de container/erp.
 */
function moves_erp_theme(string $theme): string
{
    return moves_safe_theme('erp', $theme, 'connect');
}

/** Tema de e-mail vindo de settings.view_mail, com a mesma restrição do ERP (A4). */
function moves_send_theme(string $theme): string
{
    return moves_safe_theme('send', $theme, 'default');
}

function moves_safe_theme(string $area, string $theme, string $fallback): string
{
    $theme = moves_container_theme($area, strtolower(trim($theme)));
    return preg_match('~^[a-z0-9_-]+$~', $theme) ? $theme : $fallback;
}

function theme(?string $path = null, string $theme = CONF_VIEW_THEME): string
{
    return moves_container_url('web', $theme, $path);
}

/**
 * @param string|null $path
 * @param string $theme
 * @return string
 */
function themeApp(?string $path = null, string $theme = CONF_VIEW_APP): string
{
    return moves_container_url('residents', $theme, $path);
}

/**
 * @param string|null $path
 * @param string $theme
 * @return string
 */
function themeErp(?string $path = null, string $theme = CONF_VIEW_ERP): string
{
    return moves_container_url('erp', $theme, $path);
}


/**
 * @param string|null $path
 * @param string $theme
 * @return string
 */
function themeMail(?string $path = null, string $theme = CONF_VIEW_MAIL): string
{
    return moves_container_url('mail', $theme, $path);
}

/**
 * @param string|null $path
 * @param string $theme
 * @return string
 */
function themeStudio(?string $path = null, string $theme = 'moves_studio'): string
{
    return moves_container_url('studio', $theme, $path);
}
/**
 * @param string $image
 * @param int $width
 * @param int|null $height
 * @return string
 */
function image(?string $image, int $width, ?int $height = null): ?string
{
    if ($image) {
        // Imagem corrompida ou fora do formato não derruba a página (ADR 0399): o Cropper lança exceção.
        try {
            $generated = (new \Source\Support\Thumb())->make($image, $width, $height);
        } catch (\Throwable $exception) {
            \Source\Support\AppLogger::exception($exception, 'storage', ['event_type' => 'thumb_failed']);
            $generated = null;
        }
        if (!$generated) {
            return theme("/assets/images/avatar.jpg");
        }
        $thumb = str_replace("\\", "/", $generated);
        $root = str_replace("\\", "/", dirname(__DIR__, 2)) . "/";
        if (str_starts_with($thumb, $root)) {
            $thumb = substr($thumb, strlen($root));
        }
        return url("/" . ltrim($thumb, "/"));
    }

    return null;
}

/**
 * ################
 * ###   DATE   ###
 * ################
 */

/**
 * @param string $date
 * @param string $format
 * @return string
 * @throws Exception
 */
function date_fmt(?string $date, string $format = "d/m/Y H\hi"): string
{
    $date = (empty($date) ? "now" : $date);
    return (new DateTime($date))->format($format);
}

function date_br_fmt(?string $date, string $format = "d/m/Y"): string
{
    $date = (empty($date) ? "now" : $date);
    return (new DateTime($date))->format($format);
}

function hoje():string
{
    $data = date('D');
    $mes = date('M');
    $dia = date('d');
    $ano = date('Y');

    $semana = array(
        'Sun' => 'Domingo',
        'Mon' => 'Segunda-Feira',
        'Tue' => 'Terca-Feira',
        'Wed' => 'Quarta-Feira',
        'Thu' => 'Quinta-Feira',
        'Fri' => 'Sexta-Feira',
        'Sat' => 'Sábado'
    );

    $mes_extenso = array(
        'Jan' => 'Janeiro',
        'Feb' => 'Fevereiro',
        'Mar' => 'Março',
        'Apr' => 'Abril',
        'May' => 'Maio',
        'Jun' => 'Junho',
        'Jul' => 'Julho',
        'Aug' => 'Agosto',
        'Nov' => 'Novembro',
        'Sep' => 'Setembro',
        'Oct' => 'Outubro',
        'Dec' => 'Dezembro'
    );

    return $semana["$data"] . ", {$dia} de " . $mes_extenso["$mes"] . " de {$ano}";

}

/**
 * @param string $date
 * @return string
 * @throws Exception
 */
function date_fmt_br(?string $date): string
{
    $date = (empty($date) ? "now" : $date);
    return (new DateTime($date))->format(CONF_DATE_BR);
}

/**
 * @param string $date
 * @return string
 * @throws Exception
 */
function date_fmt_app(?string $date): string
{
    $date = (empty($date) ? "now" : $date);
    return (new DateTime($date))->format(CONF_DATE_APP);
}

/**
 * @param string|null $date
 * @return string|null
 */
function date_fmt_back(?string $date): ?string
{
    if (!$date) {
        return null;
    }

    if (strpos($date, " ")) {
        $date = explode(" ", $date);
        return implode("-", array_reverse(explode("/", $date[0]))) . " " . $date[1];
    }

    return implode("-", array_reverse(explode("/", $date)));
}

/**
 * ####################
 * ###   PASSWORD   ###
 * ####################
 */

/**
 * @param string $password
 * @return string
 */
function passwd(string $password): string
{
    if (!empty(password_get_info($password)['algo'])) {
        return $password;
    }

    return password_hash($password, CONF_PASSWD_ALGO, CONF_PASSWD_OPTION);
}

/**
 * @param string $password
 * @param string $hash
 * @return bool
 */
function passwd_verify(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}

/**
 * @param string $hash
 * @return bool
 */
function passwd_rehash(string $hash): bool
{
    return password_needs_rehash($hash, CONF_PASSWD_ALGO, CONF_PASSWD_OPTION);
}

/**
 * ###################
 * ###   REQUEST   ###
 * ###################
 */

/**
 * @return string
 */
/**
 * Campos da prova de pessoa (armadilha, tempo mínimo e Turnstile quando configurado; ADR 0799).
 * Vai dentro do <form>, ao lado do csrf_input().
 */
function human_check_fields(string $form): string
{
    return (new \Source\Support\HumanCheck())->fields($form);
}

/**
 * Confere a prova de pessoa do formulário. null = passou; texto = mensagem para mostrar (ADR 0799).
 * @param array<string, mixed>|null $data
 */
function human_check(?array $data, string $form): ?string
{
    if (PHP_SAPI === 'cli') {
        return null;
    }
    return (new \Source\Support\HumanCheck())->verify($data ?? [], $form, \Source\Support\ClientIp::resolve());
}

/**
 * Limpa os campos do formulário como antes (FILTER_SANITIZE_FULL_SPECIAL_CHARS), menos a senha: "a&b" virava
 * "a&amp;b" e a senha criada fora desse caminho (criar-admin, convite, app, API) não entrava no ERP/Studio
 * (revisão de 23/11, ADR 0648). Desde a ADR 0779 escapa só & < > " ': o acento fica letra ("Marília",
 * não "Mar&iacute;lia").
 */
function sanitize_keep_password(?array $data): array
{
    $data = $data ?? [];
    $clean = \Source\Support\TextEntities::cleanArray($data);
    foreach (['password', 'password_re'] as $field) {
        if (array_key_exists($field, $data)) {
            $clean[$field] = is_string($data[$field]) ? $data[$field] : '';
        }
    }
    return $clean;
}

function csrf_input(): string
{
    $session = new \Source\Core\Session();
    $session->csrf();
    return "<input type='hidden' name='csrf' value='" . ($session->csrf_token ?? "") . "'/>";
}

/**
 * @param $request
 * @return bool
 */
function csrf_verify($request): bool
{
    $session = new \Source\Core\Session();
    // Comparação em tempo constante e só com texto (um array no campo não passa).
    $token = $request['csrf'] ?? null;
    $expected = $session->csrf_token;
    return is_string($token) && $token !== '' && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
}

/**
 * @return null|string
 */
function flash(): ?string
{
    $session = new \Source\Core\Session();
    if ($flash = $session->flash()) {
        return $flash;
    }
    return null;
}

function salutation(string $user) {
    date_default_timezone_set('America/Sao_Paulo');
    $hora = date('H');
    $frase = rand(0,2);

    if( $hora >= 4 && $hora <= 11 ) {
        switch ($frase) {
            case 0:
                echo 'Olá' . (empty($user) ? '' : ', ' . $user) . '! <span>&#128521</span>';
                break;
            case 1:
                echo 'Bom dia' . (empty($user) ? '' : ', ' . $user) . '. <span>&#127774</span>';
                break;
            case 2:
                echo 'Um bom dia de trabalho' . (empty($user) ? '' : ', ' . $user) . '. <span>&#128512</span>';
                break;
        }

    } else if ( $hora >= 12 && $hora <=17  ) {
        switch ($frase) {
            case 0:
                echo 'Olá' . (empty($user) ? '' : ', ' . $user) . '! <span>&#128526</span>';
                break;
            case 1:
                echo 'Boa tarde' . (empty($user) ? '' : ', ' . $user) . '. <span>&#127861</span>';
                break;
            case 2:
                echo 'Bem-vindo de volta' . (empty($user) ? '' : ', ' . $user) . '. <span>&#129299</span>';
                break;
        }
    }else {
        switch ($frase) {
            case 0:
                echo 'Boa noite' . (empty($user) ? '' : ', ' . $user) . '. <span>&#127773</span>';
                break;
            case 1:
                echo 'Uma boa noite de trabalho' . (empty($user) ? '' : ', ' . $user) . '. <span>&#127772</span>';
                break;
            case 2:
                echo 'Olha a hora' . (empty($user) ? '' : ', ' . $user) . '! <span>&#128564</span>';
                break;
        }
    }

}

/**
 * @param string $key
 * @param int $limit
 * @param int $seconds
 * @return bool
 */
function request_limit(string $key, int $limit = 5, int $seconds = 60, bool $reset = false): bool
{
    $session = new \Source\Core\Session();

    if($reset && $session->has($key)) {
        $session->unset($key);
        return false;
    }

    if ($session->has($key) && $session->$key->time >= time() && $session->$key->requests < $limit) {
        $session->set($key, [
            "time" => time() + $seconds,
            "requests" => $session->$key->requests + 1
        ]);
        return request_limit_ip($key, $limit, $seconds);
    }

    if ($session->has($key) && $session->$key->time >= time() && $session->$key->requests >= $limit) {
        return true;
    }

    $session->set($key, [
        "time" => time() + $seconds,
        "requests" => 1
    ]);

    return request_limit_ip($key, $limit, $seconds);
}

/**
 * Segunda trava do request_limit(), por IP (ADR 0326): sem ela, quem não manda o cookie de sessão
 * ganha uma sessão nova a cada pedido e nunca chega ao limite. Fora de uma requisição HTTP (CLI, testes)
 * não há IP e não conta.
 */
function request_limit_ip(string $key, int $limit, int $seconds): bool
{
    $ip = \Source\Support\ClientIp::resolve();
    if ($ip === null || PHP_SAPI === 'cli') {
        return false;
    }
    return (new \Source\Support\IpRateLimit())->hit($key, $ip, \Source\Support\IpRateLimit::ipLimitFor($limit), $seconds);
}

/**
 * @param string $field
 * @param string $value
 * @return bool
 */
function request_repeat(string $field, string $value): bool
{
    $session = new \Source\Core\Session();
    if ($session->has($field) && $session->$field == $value) {
        return true;
    }

    $session->set($field, $value);
    return false;
}

/**
 * Return the logo selected in settings when it exists, with a theme fallback.
 */
/**
 * Site: há depoimento publicado? O menu e o rodapé só mostram "Histórias de sucesso" quando a seção existe
 * na home (sem depoimento ela some, ADR 0604; revisão de 23/11).
 */
function site_has_testimonials(): bool
{
    static $has = null;
    if ($has === null) {
        try {
            $has = (new \Source\Models\Brief\AppBrief())->find("status = :status", "status=published")->count() > 0;
        } catch (\Throwable) {
            $has = false;
        }
    }
    return $has;
}

function site_logo_url(): string
{
    $photo = trim((string)(defined('CONF_SITE_LOGO_SVG') && CONF_SITE_LOGO_SVG !== '' ? CONF_SITE_LOGO_SVG : (defined('CONF_SITE_PHOTO') ? CONF_SITE_PHOTO : '')));
    if ($photo !== '' && filter_var($photo, FILTER_VALIDATE_URL)) {
        return $photo;
    }
    if ($photo !== '') {
        $relative = ltrim($photo, '/');
        foreach ([$relative, CONF_UPLOAD_DIR . '/' . $relative] as $candidate) {
            if (is_file(dirname(__DIR__, 2) . '/' . $candidate)) {
                return url('/' . $candidate);
            }
        }
    }
    return theme('/assets/images/logo-connect-condominios.svg');
}

function site_favicon_url(): string
{
    $favicon = trim((string)(defined('CONF_SITE_FAVICON') ? CONF_SITE_FAVICON : ''));
    if ($favicon !== '') {
        $relative = ltrim($favicon, '/');
        foreach ([$relative, CONF_UPLOAD_DIR . '/' . $relative] as $candidate) {
            if (is_file(dirname(__DIR__, 2) . '/' . $candidate)) return url('/' . $candidate);
        }
    }
    return theme('/assets/images/favicon.png');
}

function movesos_version(): string
{
    static $version;
    if ($version) { return $version; }
    try {
        $current = \Source\Core\Connect::getInstance()->query("SELECT version FROM movesos_versions WHERE status='current' ORDER BY id DESC LIMIT 1")->fetch();
        return $version = ($current->version ?? "1.0.0");
    } catch (\Throwable $exception) {
        \Source\Support\AppLogger::exception($exception, 'versioning', ['event_type' => 'version_lookup_failed']);
        return $version = (defined("VERSION_STUDIO") ? VERSION_STUDIO : "1.0.0");
    }
}

/**
 * Versão do ERP mostrada no canto inferior direito (ADR 0715, pedido do Djalma em 29/11/2026).
 * Vale a maior entre a do código (VERSION_ERP) e a publicada em Studio > Versões (produto erp),
 * desde que esta siga o formato 1.2.3; "ALFA" e outros nomes antigos são ignorados.
 */
function erp_version_pick(?string $published, string $code): string
{
    $published = trim((string)$published);
    $valid = static fn (string $v): bool => (bool)preg_match('/^\d+\.\d+\.\d+$/', $v);
    if (!$valid($code)) {
        $code = '1.0.0';
    }
    return $valid($published) && version_compare($published, $code, '>') ? $published : $code;
}

function erp_version(): string
{
    static $version;
    if ($version !== null) { return $version; }
    $code = defined('VERSION_ERP') ? (string)VERSION_ERP : '1.0.0';
    $published = null;
    try {
        $published = \Source\Core\Connect::getInstance()->query("SELECT version FROM movesos_versions WHERE product='erp' AND status='current' ORDER BY id DESC LIMIT 1")->fetchColumn();
    } catch (\Throwable) {
        // Sem a tabela de versões (instalação nova): vale a versão do código.
    }
    return $version = erp_version_pick($published === false ? null : (string)$published, $code);
}

/**
 * ERP em host próprio (erp.connect.lab, erp.<domínio>): no host do ERP as rotas ficam na
 * raiz; nos demais hosts continuam em /erp. Use erp_url() em todo link do ERP.
 */
function erp_host(): bool
{
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    return (bool)preg_match('/^erp\.[a-z0-9.-]+(?::\d+)?$/', $host);
}

/**
 * Studio (CMS) em host próprio (studio.connect.lab, studio.<domínio>), como o ERP (ADR 0026).
 * As rotas continuam em /studio e /helpdesk; no host do Studio a raiz leva ao painel e o
 * site institucional não responde (isolamento por hostname).
 */
function studio_host(): bool
{
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    return (bool)preg_match('/^studio\.[a-z0-9.-]+(?::\d+)?$/', $host);
}

/**
 * Endereço do site institucional. No host do Studio aponta para o host do site
 * (www.<domínio>), porque a raiz do host do Studio é o próprio painel.
 */
function site_home_url(): string
{
    // ADR 0822: no host erp. o url() fica no próprio erp. (ADR 0813); o site e o app do morador moram no www.
    if (!studio_host() && !erp_host()) {
        return url('/');
    }
    $host = (string)preg_replace('/^(?:studio|erp)\./i', 'www.', (string)($_SERVER['HTTP_HOST'] ?? ''));
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off')
        || strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0])) === 'https';
    return ($https ? 'https' : 'http') . '://' . $host . '/';
}

/**
 * Link de uma página do site (www.<domínio>/caminho) a partir de qualquer host, inclusive o do Studio (ADR 0712).
 */
function site_url(string $path = '/'): string
{
    $path = ltrim($path, '/');
    return rtrim(site_home_url(), '/') . ($path === '' ? '/' : '/' . $path);
}

/**
 * Aplicativo do morador em host próprio (app.connect.lab, app.<domínio>, ADR 0302): no host do app
 * as rotas ficam na raiz; nos demais hosts, em /app. Use app_url() em todo link do app.
 */
function app_host(): bool
{
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    return (bool)preg_match('/^app\.[a-z0-9.-]+(?::\d+)?$/', $host);
}

/** Connect Talk em host próprio (talk.connect.lab, talk.<domínio>), ADR 0324: só o Talk e a troca de ambiente. */
function talk_host(?string $host = null): bool
{
    $host = strtolower($host ?? (string)($_SERVER['HTTP_HOST'] ?? ''));
    return (bool)preg_match('/^talk\.[a-z0-9.-]+(?::\d+)?$/', $host);
}

function app_base(): string
{
    return app_host() ? '' : '/app';
}

function app_url(string $path = '/'): string
{
    $path = '/' . ltrim($path, '/');
    $full = app_base() . ($path === '/' && app_base() !== '' ? '' : $path);
    if (erp_host()) {
        // ADR 0822: link do app feito numa tela do ERP (QR do boleto, convite, 2FA) vai para www.<domínio>/app;
        // erp.<domínio>/app caía no login da equipe.
        return rtrim(site_home_url(), '/') . $full;
    }
    return url($full === '' ? '/' : $full);
}

function erp_base(): string
{
    return erp_host() ? '' : '/erp';
}

/**
 * Link do ERP. Com um condomínio em contexto (barra superior, ADR 0030), o caminho ganha o
 * slug dele: erp_url('/cadastros') → /residencial-exemplo/cadastros. Login, sair e segurança
 * não levam slug (CondominiumContext::CONTEXT_FREE).
 */
function erp_url(string $path = '/'): string
{
    return erp_context_url($path, \Source\Support\Erp\CondominiumContext::current());
}

/**
 * Link do ERP para um condomínio específico (null = todos os condomínios).
 *
 * @param array{slug:string}|null $condominium
 */
function erp_context_url(string $path, ?array $condominium): string
{
    $path = \Source\Support\Erp\CondominiumContext::pathFor($path, $condominium);
    $full = erp_base() . ($path === '/' && erp_base() !== '' ? '' : $path);
    return url($full === '' ? '/' : $full);
}

/**
 * Envio de arquivos e seletor de datas padrão de todos os sistemas (ADR 0628).
 * connect_fields_assets('css') vai no <head>; connect_fields_assets('js') antes do </body>.
 * Os arquivos ficam em container/shared/assets/connect-fields e levam ?v= da data do arquivo.
 */
function connect_fields_assets(string $part): string
{
    $dir = dirname(__DIR__, 2) . '/container/shared/assets/connect-fields';
    $src = static function (string $file) use ($dir): string {
        $version = is_file($dir . '/' . $file) ? (string)filemtime($dir . '/' . $file) : '1';
        return htmlspecialchars(url('/container/shared/assets/connect-fields/' . $file) . '?v=' . $version, ENT_QUOTES);
    };
    if ($part === 'css') {
        return '<link rel="stylesheet" href="' . $src('connect-fields.css') . '">';
    }
    return '<script src="' . $src('connect-upload.js') . '" defer></script>'
        . '<script src="' . $src('connect-datepicker.js') . '" defer></script>'
        // Sugestão de pessoa e e-mail ao digitar (ADR 0687): o endereço da busca vem daqui, do host em que a tela está.
        . '<script src="' . $src('connect-suggest.js') . '" data-api="' . htmlspecialchars(url('/api/v1/suggest/people'), ENT_QUOTES) . '" defer></script>';
}
