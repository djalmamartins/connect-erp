<?php
/**
 * Confere se toda imagem/fonte/vídeo que os apps de celular pedem existe no repositório (ADR 0700).
 * O Expo só acusa arquivo faltando quando abre o app ("Unable to resolve module"), e o tsc não pega.
 * Uso: php tools/apps-arquivos.php   (sai com 1 se faltar algum arquivo)
 */
declare(strict_types=1);

$root = dirname(__DIR__) . '/apps';
$ext = 'png|jpe?g|gif|webp|svg|ttf|otf|mp4|mp3|wav|json';
$missing = [];
$checked = 0;

foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $app) {
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS),
        static fn (SplFileInfo $f): bool => !in_array($f->getFilename(), ['node_modules', '.expo', 'dist', 'ios', 'android'], true)
    ));
    foreach ($it as $file) {
        $path = $file->getPathname();
        $name = $file->getFilename();
        $refs = [];
        if (preg_match('/\.(tsx?|jsx?)$/', $name)) {
            $src = (string) file_get_contents($path);
            preg_match_all("/(?:require\(\s*|from\s+)['\"](\.{1,2}\/[^'\"]+\.(?:$ext))['\"]/i", $src, $m);
            $refs = $m[1];
            $base = dirname($path);
        } elseif ($name === 'app.json' && dirname($path) === $app) {
            preg_match_all('/"(\.\/[^"]+\.(?:' . $ext . '))"/i', (string) file_get_contents($path), $m);
            $refs = $m[1];
            $base = $app;
        }
        foreach ($refs as $ref) {
            $checked++;
            if (!is_file($base . '/' . $ref)) {
                $missing[] = substr($path, strlen(dirname($root)) + 1) . ' → ' . $ref;
            }
        }
    }
}

if ($missing) {
    fwrite(STDERR, "Arquivos que os apps pedem e não existem:\n  - " . implode("\n  - ", $missing) . "\n");
    exit(1);
}
echo "OK: {$checked} referências de arquivo nos apps, nenhuma faltando.\n";
