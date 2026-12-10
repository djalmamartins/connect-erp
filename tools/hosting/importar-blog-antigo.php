<?php

declare(strict_types=1);

/**
 * Traz as matérias do blog do site antigo para o banco novo (ADR 0814, 10/12/2026), sem mexer em mais nada.
 *
 *   php tools/hosting/importar-blog-antigo.php --antigo=/caminho/do/site-antigo            (só mostra)
 *   php tools/hosting/importar-blog-antigo.php --antigo=/caminho/do/site-antigo --aplicar  (importa)
 *
 * - Lê o banco antigo pelo .env da pasta antiga (só leitura) e grava no banco do .env deste sistema.
 * - Categorias: a do mesmo endereço (uri) é reaproveitada; as que faltam são criadas.
 * - Matérias: a que já existe com o mesmo endereço fica como está (pode rodar de novo). Autor = primeiro administrador.
 *   Título e resumo sem entidade HTML ("d&#39;água" vira "d'água"); o texto fica igual.
 * - Depoimentos (tabela brief): entram SEMPRE como rascunho (CDC, ADR 0604: nada de avaliação inventada). O Djalma confere e
 *   publica em Studio › Depoimentos só os reais. O mesmo nome com o mesmo texto não entra duas vezes.
 * - Imagens: copia storage/images da pasta antiga para storage/images daqui, sem sobrescrever arquivo que já existe.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
$options = getopt('', ['antigo:', 'aplicar']);
$old = rtrim((string)($options['antigo'] ?? ''), '/');
$apply = isset($options['aplicar']);
if ($old === '' || !is_file($old . '/.env')) {
    fwrite(STDERR, "Informe --antigo=<pasta do site antigo com o .env>.\n");
    exit(2);
}
if (realpath($old) === realpath($root)) {
    fwrite(STDERR, "A pasta antiga é a mesma deste sistema.\n");
    exit(2);
}

/** @return array<string,string> */
function blog_env(string $file): array
{
    $raw = (string)preg_replace('/^\s*#.*$/m', '', (string)file_get_contents($file));
    $values = @parse_ini_string($raw, false, INI_SCANNER_RAW) ?: [];
    return array_map(static fn ($v): string => trim((string)$v, "\"'"), $values);
}

function blog_pdo(array $env): PDO
{
    $pick = static function (array $keys) use ($env): string {
        foreach ($keys as $key) {
            if (($env[$key] ?? '') !== '') return $env[$key];
        }
        return '';
    };
    $name = $pick(['DB_NAME', 'MOVESOS_DB_NAME']);
    if ($name === '') {
        throw new RuntimeException('DB_NAME ausente no .env.');
    }
    $dsn = 'mysql:host=' . ($pick(['DB_HOST', 'MOVESOS_DB_HOST']) ?: 'localhost') . ';port=' . ((int)($pick(['DB_PORT', 'MOVESOS_DB_PORT']) ?: 3306))
        . ';dbname=' . $name . ';charset=utf8mb4';
    return new PDO($dsn, $pick(['DB_USER', 'MOVESOS_DB_USER']), $pick(['DB_PASS', 'MOVESOS_DB_PASS']),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}

/** @return list<string> */
function blog_columns(PDO $pdo, string $table): array
{
    return array_map(static fn (array $r): string => (string)$r['Field'], $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll());
}

function blog_text(?string $value): string
{
    return trim(html_entity_decode(html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

try {
    $source = blog_pdo(blog_env($old . '/.env'));
    $target = blog_pdo(blog_env($root . '/.env'));
    $sourceDb = (string)$source->query('SELECT DATABASE()')->fetchColumn();
    if ($sourceDb === (string)$target->query('SELECT DATABASE()')->fetchColumn()) {
        throw new RuntimeException('O banco antigo é o mesmo banco deste sistema.');
    }
    $author = $target->query("SELECT ur.user_id FROM access_user_roles ur JOIN access_roles r ON r.id = ur.role_id
        WHERE r.slug IN ('super_admin','developer') ORDER BY ur.user_id LIMIT 1")->fetchColumn();
    $author = $author === false ? null : (int)$author;

    // Categorias
    $catColumns = array_values(array_intersect(['title', 'uri', 'description', 'cover', 'type'], blog_columns($source, 'categories'), blog_columns($target, 'categories')));
    $catMap = [];
    $newCats = 0;
    $findCat = $target->prepare('SELECT id FROM categories WHERE uri = ?');
    foreach ($source->query('SELECT * FROM categories') as $cat) {
        $findCat->execute([(string)$cat['uri']]);
        $id = $findCat->fetchColumn();
        if ($id === false) {
            $newCats++;
            echo "categoria nova: " . blog_text($cat['title']) . " ({$cat['uri']})\n";
            if ($apply) {
                $row = [];
                foreach ($catColumns as $col) {
                    $row[$col] = $col === 'title' ? blog_text($cat['title']) : ($col === 'description' ? (string)($cat['description'] ?? '') : $cat[$col]);
                }
                $target->prepare('INSERT INTO categories (`' . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')
                    ->execute(array_values($row));
                $id = $target->lastInsertId();
            }
        }
        $catMap[(int)$cat['id']] = $id === false ? null : (int)$id;
    }

    // Matérias
    $postColumns = array_values(array_intersect(['category', 'title', 'uri', 'subtitle', 'content', 'cover', 'video', 'views', 'status', 'post_at', 'created_at'],
        blog_columns($source, 'posts'), blog_columns($target, 'posts')));
    $exists = $target->prepare('SELECT id FROM posts WHERE uri = ?');
    $added = $skipped = 0;
    foreach ($source->query("SELECT * FROM posts WHERE status = 'post' AND deleted_at IS NULL ORDER BY post_at, id") as $post) {
        $exists->execute([(string)$post['uri']]);
        if ($exists->fetchColumn() !== false) {
            $skipped++;
            continue;
        }
        $added++;
        echo "matéria: " . blog_text($post['title']) . "\n";
        if ($apply) {
            $row = ['author' => $author];
            foreach ($postColumns as $col) {
                $row[$col] = match ($col) {
                    'title', 'subtitle' => blog_text($post[$col]),
                    'category' => $catMap[(int)$post['category']] ?? null,
                    'content' => (string)$post['content'],
                    default => $post[$col],
                };
            }
            $target->prepare('INSERT INTO posts (`' . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')
                ->execute(array_values($row));
        }
    }

    // Depoimentos: só como rascunho
    $briefs = 0;
    $hasBrief = (bool)$source->query("SHOW TABLES LIKE 'brief'")->fetchColumn() && (bool)$target->query("SHOW TABLES LIKE 'brief'")->fetchColumn();
    if ($hasBrief) {
        $briefColumns = array_values(array_intersect(['title', 'cover', 'content', 'townhouse', 'rating', 'created_at'], blog_columns($source, 'brief'), blog_columns($target, 'brief')));
        $sameBrief = $target->prepare('SELECT id FROM brief WHERE title = ? AND content = ?');
        foreach ($source->query('SELECT * FROM brief ORDER BY id') as $brief) {
            $title = blog_text($brief['title']);
            $content = blog_text($brief['content']);
            $sameBrief->execute([$title, $content]);
            if ($sameBrief->fetchColumn() !== false) continue;
            $briefs++;
            echo "depoimento (rascunho): {$title}" . (($brief['townhouse'] ?? '') !== '' ? ' — ' . blog_text($brief['townhouse']) : '')
                . ' (estava ' . ($brief['status'] ?? '?') . '): "' . mb_substr($content, 0, 70) . "...\"\n";
            if ($apply) {
                $row = ['status' => 'draft'];
                foreach ($briefColumns as $col) {
                    $row[$col] = match ($col) { 'title' => $title, 'content' => $content, 'townhouse' => blog_text($brief[$col]), default => $brief[$col] };
                }
                $target->prepare('INSERT INTO brief (`' . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')
                    ->execute(array_values($row));
            }
        }
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Parado: {$error->getMessage()}\n");
    exit(1);
}

// Imagens
$from = $old . '/storage/images';
$to = $root . '/storage/images';
$copied = $kept = 0;
if (is_dir($from)) {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($items as $item) {
        if ($item->isLink()) continue;
        $dest = $to . '/' . substr($item->getPathname(), strlen($from) + 1);
        if ($item->isDir()) {
            if ($apply && !is_dir($dest)) mkdir($dest, 0755, true);
            continue;
        }
        if (is_file($dest)) { $kept++; continue; }
        $copied++;
        if ($apply) {
            if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0755, true);
            copy($item->getPathname(), $dest);
            chmod($dest, 0644);
        }
    }
}

$verb = $apply ? '' : ' (só mostrando; rode com --aplicar para importar)';
echo "\nBanco antigo {$sourceDb}: {$newCats} categoria(s) nova(s), {$added} matéria(s) nova(s), {$skipped} já existia(m), {$briefs} depoimento(s) como rascunho.\n";
echo "Imagens: {$copied} para copiar, {$kept} já existiam.{$verb}\n";
