<?php
/**
 * Confere a abertura padrão dos apps de celular (ADR 0702):
 *  - apps/<app>/src/ui/IntroSplash.tsx é igual ao do SAC (a referência) em todo app da lista;
 *  - cada um tem src/ui/introConfig.ts, o _layout.tsx mostra a abertura e o app.json usa a marca na tela nativa
 *    com o mesmo backgroundColor e imageWidth do introConfig.ts (para a troca não pular).
 * Uso: php tools/apps-abertura.php   (sai com 1 se algo não bater)
 */
declare(strict_types=1);

$root = dirname(__DIR__) . '/apps';
$apps = ['sac', 'ponto', 'portaria', 'leituras'];
$reference = (string) @file_get_contents("$root/sac/src/ui/IntroSplash.tsx");
$errors = [];

foreach ($apps as $app) {
    $dir = "$root/$app";
    $intro = @file_get_contents("$dir/src/ui/IntroSplash.tsx");
    if ($intro === false || $reference === '') {
        $errors[] = "$app: falta src/ui/IntroSplash.tsx";
        continue;
    }
    if ($intro !== $reference) {
        $errors[] = "$app: src/ui/IntroSplash.tsx diferente do apps/sac (mude nos quatro ou só o introConfig.ts)";
    }
    $config = (string) @file_get_contents("$dir/src/ui/introConfig.ts");
    preg_match("/backgroundColor:\s*'(#[0-9a-f]{6})'/i", $config, $bg);
    preg_match('/markSize:\s*(\d+)/', $config, $size);
    if (!$bg || !$size) {
        $errors[] = "$app: src/ui/introConfig.ts sem backgroundColor ou markSize";
        continue;
    }
    $layout = (string) @file_get_contents("$dir/app/_layout.tsx");
    if (!str_contains($layout, '<IntroSplash') || !str_contains($layout, 'preventAutoHideAsync')) {
        $errors[] = "$app: app/_layout.tsx não mostra a abertura";
    }
    $json = json_decode((string) @file_get_contents("$dir/app.json"), true);
    $splash = null;
    foreach ($json['expo']['plugins'] ?? [] as $plugin) {
        if (is_array($plugin) && ($plugin[0] ?? '') === 'expo-splash-screen') {
            $splash = $plugin[1] ?? [];
        }
    }
    if ($splash === null) {
        $errors[] = "$app: app.json sem expo-splash-screen";
        continue;
    }
    if (strcasecmp((string) ($splash['backgroundColor'] ?? ''), $bg[1]) !== 0) {
        $errors[] = "$app: backgroundColor do app.json ({$splash['backgroundColor']}) diferente do introConfig.ts ({$bg[1]})";
    }
    if ((int) ($splash['imageWidth'] ?? 0) !== (int) $size[1]) {
        $errors[] = "$app: imageWidth do app.json diferente do markSize do introConfig.ts";
    }
    if (($splash['image'] ?? '') !== './assets/intro-mark.png') {
        $errors[] = "$app: a tela nativa do app.json precisa usar ./assets/intro-mark.png";
    }
}

if ($errors) {
    fwrite(STDERR, "Abertura dos apps:\n  - " . implode("\n  - ", $errors) . "\n");
    exit(1);
}
echo 'OK: abertura padrão igual em ' . count($apps) . " apps (" . implode(', ', $apps) . ").\n";
