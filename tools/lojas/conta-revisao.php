<?php

declare(strict_types=1);

/**
 * Conta de demonstração para a revisão da App Store e do Google Play (ADR 0835).
 *
 *   php tools/lojas/conta-revisao.php            # mostra o que existe, não muda nada
 *   php tools/lojas/conta-revisao.php --criar    # cria o Residencial Belas Artes (se faltar) e dá senha nova ao revisor
 *   php tools/lojas/conta-revisao.php --recriar  # apaga a demonstração e cria de novo (antes de cada envio às lojas)
 *   php tools/lojas/conta-revisao.php --remover  # apaga a demonstração (a conta do revisor fica sem acesso)
 *   Opções: --email=revisao.lojas@connectcondominios.com.br  --usuario=ID (Admin global que assina a auditoria)
 *
 * Roda na produção de propósito: o revisor usa o app de verdade. Só mexe no condomínio "Residencial Belas Artes" com a
 * razão social de demonstração (StoreReviewDemo) e na conta do revisor. A senha aparece só aqui, para colar no App
 * Store Connect e no Play Console; nada é enviado por e-mail.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\StoreReviewDemo;

$action = 'ver';
$email = StoreReviewDemo::DEFAULT_EMAIL;
$adminId = 0;
foreach (array_slice($argv, 1) as $arg) {
    if (in_array($arg, ['--criar', '--recriar', '--remover'], true)) {
        $action = substr($arg, 2);
    } elseif (preg_match('/^--email=(.+)$/', $arg, $m)) {
        $email = trim($m[1]);
    } elseif (preg_match('/^--usuario=(\d+)$/', $arg, $m)) {
        $adminId = (int)$m[1];
    } else {
        fwrite(STDERR, "Opção desconhecida: {$arg}" . PHP_EOL);
        exit(1);
    }
}

$pdo = Connect::getInstance();
$scope = new CondominiumScope($pdo);
if ($adminId <= 0) {
    foreach ($pdo->query("SELECT id FROM users WHERE status = 'confirmed' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $candidate) {
        $found = (new User())->findById((int)$candidate);
        if ($found !== null && $scope->hasGlobalAccess($found)) {
            $adminId = (int)$candidate;
            break;
        }
    }
}
$admin = $adminId > 0 ? (new User())->findById($adminId) : null;
if ($admin === null || !$scope->hasGlobalAccess($admin)) {
    fwrite(STDERR, 'Informe --usuario=ID de um Admin global (ele assina a auditoria).' . PHP_EOL);
    exit(1);
}
$_SESSION['authUser'] = $admin->id;

$demo = new StoreReviewDemo($pdo, $admin);
try {
    if ($action === 'ver') {
        $id = $demo->condominiumId();
        fwrite(STDOUT, ($id === null ? 'A demonstração das lojas não existe. Rode com --criar.' : 'Demonstração das lojas: condomínio #' . $id . ' (' . StoreReviewDemo::NAME . ').'
            . ' Rode com --criar para dar uma senha nova ao revisor ou --recriar para começar do zero.') . PHP_EOL);
        exit(0);
    }
    if ($action === 'remover') {
        $removed = $demo->remove();
        fwrite(STDOUT, ($removed === [] ? 'Nada a apagar.' : 'Demonstração apagada (' . array_sum($removed) . ' linhas).') . PHP_EOL);
        exit(0);
    }
    $result = $action === 'recriar' ? $demo->reset($email) : $demo->create($email);
} catch (\Throwable $error) {
    fwrite(STDERR, 'Não foi possível: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, implode(PHP_EOL, [
    'Conta para a revisão das lojas pronta:',
    '  Usuário (e-mail): ' . $result['email'],
    '  Senha:            ' . $result['password'],
    '  Condomínio:       ' . StoreReviewDemo::NAME . ' (#' . $result['condominium_id'] . ', ' . ($result['created'] ? 'criado agora' : 'já existia') . '), apartamento ' . StoreReviewDemo::REVIEWER_UNIT,
    '',
    'Cole o usuário e a senha em:',
    '  App Store Connect > o app > Informações para a revisão do app > Login necessário',
    '  Play Console > o app > Conteúdo do app > Acesso ao app > Adicionar instruções',
    'Rodar de novo troca a senha: atualize nas duas lojas.',
]) . PHP_EOL);
foreach ($result['examples'] as $what => $done) {
    fwrite(STDOUT, '  Exemplo · ' . $what . ': ' . $done . PHP_EOL);
}
