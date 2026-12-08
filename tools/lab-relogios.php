<?php

declare(strict_types=1);

/**
 * Relógios de água fictícios para testar o app Leituras no laboratório (ADR 0783): um relógio de água por unidade nos
 * condomínios ativos que ainda não têm nenhum relógio. Sem relógio, o prédio aparece no app com "sem relógio
 * cadastrado" e não há o que ler.
 *
 *   php tools/lab-relogios.php                    todos os condomínios sem relógio
 *   php tools/lab-relogios.php --condominio=ID    só este condomínio (se ainda não tiver relógio)
 *   php tools/lab-relogios.php --usuario=ID       usuário que grava (padrão: o primeiro com acesso a todos)
 *
 * Grava pelo mesmo cadastro da tela Operacional > Relógios (RegistryService 'meters'), com auditoria. Rodar de novo
 * não duplica: condomínio que já tem relógio fica como está. Mesma trava dos dados de exemplo (ADR 0162):
 * ERP_DEMO_DATA=true, MOVESOS_ENV lab ou dev e banco de laboratório. No Mac:
 *   docker compose exec app sh -c 'ERP_DEMO_DATA=true ERP_DEMO_DB="$MOVESOS_DB_NAME" php tools/lab-relogios.php'
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';

use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\LabSampleData;
use Source\Services\Erp\Registry\RegistryService;

$environment = getenv('MOVESOS_ENV') ?: (getenv('APP_ENV') ?: (defined('MOVESOS_ENV') ? (string)constant('MOVESOS_ENV') : ''));
try {
    $pdo = Connect::getInstance();
    $database = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
} catch (\Throwable $error) {
    fwrite(STDERR, 'Recusado: não foi possível conferir o banco.' . PHP_EOL);
    exit(1);
}
$demoData = defined('ERP_DEMO_DATA') ? constant('ERP_DEMO_DATA') : getenv('ERP_DEMO_DATA');
$refusal = LabSampleData::guard($environment, $database, $demoData, getenv('ERP_DEMO_DB') ?: null);
if ($refusal !== null) {
    fwrite(STDERR, $refusal . PHP_EOL);
    exit(1);
}

$userId = 0;
$only = 0;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--usuario=')) {
        $userId = (int)substr($arg, 10);
    }
    if (str_starts_with($arg, '--condominio=')) {
        $only = (int)substr($arg, 13);
    }
}
$scope = new CondominiumScope($pdo);
if ($userId <= 0) {
    foreach ($pdo->query("SELECT id FROM users WHERE status = 'confirmed' ORDER BY level DESC, id")->fetchAll(PDO::FETCH_COLUMN) as $candidate) {
        $found = (new User())->findById((int)$candidate);
        if ($found !== null && $scope->hasGlobalAccess($found)) {
            $userId = (int)$candidate;
            break;
        }
    }
}
$user = $userId > 0 ? (new User())->findById($userId) : null;
if ($user === null || !$scope->hasGlobalAccess($user)) {
    fwrite(STDERR, 'Informe --usuario=ID de um usuário com acesso a todos os condomínios.' . PHP_EOL);
    exit(1);
}
$_SESSION['authUser'] = $user->id;   // a auditoria registra quem criou

$sql = "SELECT c.id, c.name FROM condominiums c WHERE c.status = 'active'
    AND NOT EXISTS (SELECT 1 FROM erp_meters m WHERE m.condominium_id = c.id AND m.status = 'active' AND m.deleted_at IS NULL)";
$condos = $pdo->prepare($sql . ($only > 0 ? ' AND c.id = ?' : '') . ' ORDER BY c.name');
$condos->execute($only > 0 ? [$only] : []);
$units = $pdo->prepare("SELECT id, label FROM erp_units WHERE condominium_id = ? AND deleted_at IS NULL ORDER BY label, id");
$registry = new RegistryService($pdo);

$created = 0;
$touched = 0;
foreach ($condos->fetchAll(PDO::FETCH_ASSOC) as $condo) {
    $units->execute([(int)$condo['id']]);
    $count = 0;
    foreach ($units->fetchAll(PDO::FETCH_ASSOC) as $unit) {
        $number = 'H-' . preg_replace('/[^A-Za-z0-9]+/', '', (string)$unit['label']) . '-' . (int)$unit['id'];
        try {
            $registry->save($user, 'meters', [
                'condominium_id' => (int)$condo['id'], 'unit_id' => (int)$unit['id'], 'kind' => 'agua',
                'number' => substr($number, 0, 40), 'initial_reading' => '0', 'notes' => 'Relógio fictício do laboratório (tools/lab-relogios.php)',
            ]);
            $count++;
        } catch (\Throwable $error) {
            fwrite(STDERR, "  {$condo['name']} / {$unit['label']}: {$error->getMessage()}" . PHP_EOL);
        }
    }
    echo sprintf('%s: %d relógio(s) de água%s', $condo['name'], $count, $count === 0 ? ' (sem unidades cadastradas)' : '') . PHP_EOL;
    $created += $count;
    $touched++;
}
echo $touched === 0
    ? 'Nenhum condomínio sem relógio: nada a fazer.' . PHP_EOL
    : "Pronto: {$created} relógio(s) em {$touched} condomínio(s). Puxe a tela do app Leituras para atualizar." . PHP_EOL;
