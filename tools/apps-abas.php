<?php
/**
 * Confere a barra de abas flutuante dos apps de celular (ADR 0722):
 *  - apps/<app>/src/ui/FloatingTabBar.tsx e tabBarMotion.ts são iguais aos do SAC (a referência) em todo app;
 *  - cada app tem src/ui/tabBarConfig.ts com um ícone para cada aba do app/(tabs)/_layout.tsx;
 *  - o _layout.tsx usa a FloatingTabBar e o Screen do kit.tsx conta a rolagem (reportTabScroll).
 * Uso: php tools/apps-abas.php   (sai com 1 se algo não bater)
 */
declare(strict_types=1);

$root = dirname(__DIR__) . '/apps';
$apps = ['sac', 'morador', 'meu-dia', 'ponto', 'portaria', 'leituras'];
$shared = ['FloatingTabBar.tsx', 'tabBarMotion.ts'];
$errors = [];

foreach ($apps as $app) {
    $ui = "$root/$app/src/ui";
    foreach ($shared as $file) {
        $reference = @file_get_contents("$root/sac/src/ui/$file");
        $mine = @file_get_contents("$ui/$file");
        if ($mine === false || $reference === false) {
            $errors[] = "$app: falta src/ui/$file";
        } elseif ($mine !== $reference) {
            $errors[] = "$app: src/ui/$file diferente do apps/sac (mude nos seis ou só o tabBarConfig.ts)";
        }
    }
    $config = @file_get_contents("$ui/tabBarConfig.ts");
    if ($config === false) {
        $errors[] = "$app: falta src/ui/tabBarConfig.ts";
        continue;
    }
    $layout = (string) @file_get_contents("$root/$app/app/(tabs)/_layout.tsx");
    if (!str_contains($layout, '<FloatingTabBar')) {
        $errors[] = "$app: app/(tabs)/_layout.tsx não usa a FloatingTabBar";
    }
    preg_match_all('/<Tabs\.Screen\s+name="([^"]+)"/', $layout, $tabs);
    foreach ($tabs[1] as $tab) {
        if (!preg_match('/^\s*(\'' . preg_quote($tab, '/') . '\'|' . preg_quote($tab, '/') . '):\s*\[/m', $config)) {
            $errors[] = "$app: aba \"$tab\" sem ícone no tabBarConfig.ts";
        }
    }
    $kit = (string) @file_get_contents("$ui/kit.tsx");
    if (!str_contains($kit, 'reportTabScroll(')) {
        $errors[] = "$app: o Screen do kit.tsx não conta a rolagem para a barra (reportTabScroll)";
    }
}

if ($errors) {
    fwrite(STDERR, "Barra de abas dos apps:\n  - " . implode("\n  - ", $errors) . "\n");
    exit(1);
}
echo 'OK: barra de abas igual em ' . count($apps) . ' apps (' . implode(', ', $apps) . ").\n";
