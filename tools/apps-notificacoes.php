<?php
/**
 * Confere que nenhum app de celular importa 'expo-notifications' direto (ADR 0762).
 * No Expo Go do Android o pacote não tem o módulo nativo (ExpoApplication) e o app abre com a tela vermelha
 * "Cannot find native module 'ExpoApplication'". Todo uso passa por src/lib/notificationsModule.ts, igual ao
 * do apps/sac, que só carrega o pacote onde ele existe. `import type` é permitido (some no build).
 * Uso: php tools/apps-notificacoes.php   (sai com 1 se algo não bater)
 */
declare(strict_types=1);

$root = dirname(__DIR__) . '/apps';
$helper = 'src/lib/notificationsModule.ts';
$reference = @file_get_contents("$root/sac/$helper");
$errors = $reference === false ? ["sac: falta $helper (a referência)"] : [];
$apps = [];

foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $app) {
    $name = basename($app);
    $package = (string) @file_get_contents("$app/package.json");
    if (!str_contains($package, '"expo-notifications"')) {
        continue;
    }
    $apps[] = $name;
    $mine = @file_get_contents("$app/$helper");
    if ($mine === false) {
        $errors[] = "$name: usa expo-notifications e falta $helper (copie o do apps/sac)";
    } elseif ($reference !== false && $mine !== $reference) {
        $errors[] = "$name: $helper diferente do apps/sac (mude nos apps juntos)";
    }
}

foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $app) {
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS),
        static fn (SplFileInfo $f): bool => !in_array($f->getFilename(), ['node_modules', '.expo', 'dist', 'ios', 'android', '__tests__'], true)
    ));
    foreach ($it as $file) {
        $path = $file->getPathname();
        if (!preg_match('/\.(tsx?|jsx?)$/', $path) || str_ends_with($path, $helper)) {
            continue;
        }
        $src = (string) file_get_contents($path);
        $direct = preg_match('/^\s*import\s+(?!type\b)[^;]*?from\s+[\'"]expo-notifications[\'"]/m', $src)
            || preg_match('/^\s*import\s+[\'"]expo-notifications[\'"]/m', $src)
            || preg_match('/require\(\s*[\'"]expo-notifications[\'"]\s*\)/', $src);
        if ($direct) {
            $errors[] = substr($path, strlen(dirname($root)) + 1) . ": importa 'expo-notifications' direto; use loadNotifications() de $helper";
        }
    }
}

if ($errors) {
    fwrite(STDERR, "Notificações dos apps (Expo Go do Android):\n  - " . implode("\n  - ", $errors) . "\n");
    exit(1);
}
echo 'OK: expo-notifications só pelo notificationsModule.ts em ' . count($apps) . ' apps (' . implode(', ', $apps) . ").\n";
