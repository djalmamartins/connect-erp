<?php

declare(strict_types=1);

/*
 * Base do passeio de ponta a ponta (tools/e2e/passeio.mjs): monta a base de demonstração da Central de
 * Ajuda (tools/help/demo-seed.php, só dados fictícios), devolve os papéis da equipe que o seed apagou
 * (reaplicando as migrations, que são idempotentes) e cria uma conta para cada papel:
 *
 *   admin@connect.demo       Administrador global (todos os condomínios)
 *   gerente@connect.demo     Gerente     (condomínios 1 e 2)
 *   financeiro@connect.demo  Financeiro  (condomínios 1 e 2)
 *   operador@connect.demo    Operador    (condomínios 1 e 2)
 *   atendente@connect.demo   Atendente   (condomínios 1 e 2)
 *   morador@connect.demo     Morador     (1ª unidade do condomínio 1, já vem do demo-seed)
 *   imobiliaria@connect.demo Imobiliária (condomínio 1, três unidades administradas)
 *
 * O condomínio 3 fica fora das contas da equipe de propósito: o passeio confere que ninguém o vê.
 * Os exemplos seguem a regra de Minas Gerais (Belo Horizonte e Contagem, DDD 31).
 *
 * Uso: MOVESOS_ENV=testing MOVESOS_TEST_DB=connect_e2e_test ... php tools/e2e/seed.php
 * Recusa banco que não termine em _test.
 */

$database = getenv('MOVESOS_TEST_DB') ?: '';
if ((getenv('MOVESOS_ENV') ?: '') !== 'testing' || !preg_match('/_test$/', $database)) {
    fwrite(STDERR, "Recusado: rode com MOVESOS_ENV=testing e um banco terminado em _test.\n");
    exit(1);
}

$root = dirname(__DIR__, 2);
// Começa sempre de um banco vazio: as migrations não são todas reaplicáveis sobre dados já semeados.
$server = new PDO(
    sprintf('mysql:host=%s;port=%s;charset=utf8mb4', getenv('MOVESOS_TEST_DB_HOST') ?: '127.0.0.1', getenv('MOVESOS_TEST_DB_PORT') ?: '3306'),
    getenv('MOVESOS_TEST_DB_USER') ?: 'root',
    getenv('MOVESOS_TEST_DB_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$server->exec('DROP DATABASE IF EXISTS `' . str_replace('`', '``', $database) . '`');
$server = null;
ob_start();
require $root . '/tools/help/demo-seed.php';
ob_end_clean();

/** @var PDO $pdo */
// O esquema da suíte de testes não tem todas as tabelas do núcleo antigo (relatórios de acesso do Studio,
// por exemplo); as que faltam vêm da estrutura do lab (database/base/schema.sql, ADR 0379), sem dados.
$existing = array_flip($pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN));
preg_match_all('/CREATE TABLE `([^`]+)` \((.*?)\) ENGINE=[^;]*;/s', (string)file_get_contents($root . '/database/base/schema.sql'), $tables, PREG_SET_ORDER);
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($tables as [$create, $table, $body]) {
    if (!isset($existing[$table])) {
        $pdo->exec($create);
        continue;
    }
    // Tabela que já existe com menos colunas que a do lab (users.phone_cell, por exemplo): acrescenta as que faltam.
    $columns = array_flip($pdo->query('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ' . $pdo->quote($table))->fetchAll(PDO::FETCH_COLUMN));
    foreach (preg_split('/,\n/', $body) as $line) {
        if (preg_match('/^\s*`([^`]+)`\s+(.+)$/s', trim($line), $column) && !isset($columns[$column[1]])) {
            try {
                $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column[1] . '` ' . rtrim($column[2], ','));
            } catch (PDOException $error) {
                fwrite(STDERR, "Coluna {$table}.{$column[1]} não acrescentada: {$error->getMessage()}\n");
            }
        }
    }
}
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');

// O demo-seed esvazia access_roles e cria só o Desenvolvedor; os papéis da base antiga (migration de
// 15/08/2026) voltam aqui e as migrations do ERP devolvem as permissões de verdade de cada um.
$pdo->exec("INSERT INTO access_roles (name, slug, level) VALUES ('Super administrador','super_admin',90),('Gerente','manager',50),('Operador','operator',30),('Usuário','user',10)
    ON DUPLICATE KEY UPDATE name = VALUES(name)");
foreach (array_filter(glob($root . '/database/migrations/*.sql') ?: [], static fn(string $f): bool => !str_ends_with($f, '.down.sql')) as $migration) {
    $sql = trim((string)file_get_contents($migration));
    if ($sql !== '' && stripos($sql, 'access_role') !== false) {
        $pdo->exec($sql);
    }
}

// Morador: só o app (como na migration de 15/08/2026).
$pdo->exec("INSERT IGNORE INTO access_role_permissions (role_id, permission_id) SELECT r.id, p.id FROM access_roles r JOIN access_permissions p ON p.slug = 'app.access' WHERE r.slug = 'user'");

// Exemplos de Minas Gerais (regra de 29/11).
$pdo->exec("UPDATE condominiums SET city = 'Belo Horizonte', state = 'MG' WHERE id IN (1, 2)");
$pdo->exec("UPDATE condominiums SET city = 'Contagem', state = 'MG' WHERE id = 3");

$password = getenv('HELP_DEMO_PASSWORD') ?: 'Ajuda@' . date('Y');
$hash = password_hash($password, PASSWORD_DEFAULT);
$condos = array_map('intval', $pdo->query('SELECT id FROM condominiums ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
$linked = array_slice($condos, 0, 2);

$accounts = [
    ['admin', 'Alice', 'Administradora', 'super_admin', 10, $condos],
    ['gerente', 'Gustavo', 'Gerente', 'manager', 2, $linked],
    ['auxiliar', 'Augusto', 'Auxiliar', 'admin_assistant', 2, $linked],
    ['financeiro', 'Fernanda', 'Financeiro', 'financial', 2, $linked],
    ['operador', 'Otávio', 'Operador', 'operator', 2, $linked],
    ['atendente', 'Amanda', 'Atendente', 'attendant', 2, $linked],
    ['imobiliaria', 'Igor', 'Imobiliária', 'erp_partner', 1, [$condos[0]]],
];
$seed = 900;
foreach ($accounts as [$login, $first, $last, $role, $level, $access]) {
    $pdo->prepare("INSERT INTO users (first_name, last_name, email, document, password, level, status) VALUES (?, ?, ?, ?, ?, ?, 'confirmed')")
        ->execute([$first, $last, $login . '@connect.demo', cpf($seed++), $hash, $level]);
    $userId = (int)$pdo->lastInsertId();
    $roleId = (int)$pdo->query('SELECT id FROM access_roles WHERE slug = ' . $pdo->quote($role))->fetchColumn();
    if ($roleId === 0) {
        fwrite(STDERR, "Papel {$role} não existe depois das migrations.\n");
        exit(1);
    }
    $pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, $roleId]);
    foreach ($access as $condo) {
        $pdo->prepare('INSERT IGNORE INTO user_condominium_access (user_id, condominium_id) VALUES (?, ?)')->execute([$userId, $condo]);
    }
    if ($role === 'erp_partner') {
        $pdo->prepare("INSERT INTO erp_partner_agencies (name, document, email, phone) VALUES ('Imobiliária Savassi Imóveis', '11222333000181', 'contato@savassi-imoveis.exemplo', '(31) 3222-4400')")->execute();
        $agency = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO erp_partner_agency_users (user_id, agency_id) VALUES (?, ?)')->execute([$userId, $agency]);
        $pdo->prepare('UPDATE erp_units SET partner_agency_id = ? WHERE condominium_id = ? ORDER BY id DESC LIMIT 3')->execute([$agency, $condos[0]]);
    }
}
// Conta do morador: só o condomínio 1 (ligação do próprio demo-seed pelo cadastro do morador).
$pdo->exec("UPDATE users SET level = 1 WHERE email = 'morador@connect.demo'");
\Source\Support\Access::clear();

echo "Base do passeio pronta em {$database}: " . count($accounts) . " contas da equipe e imobiliária + morador@connect.demo.\n";
echo "E2E_PASSWORD={$password}\n";
