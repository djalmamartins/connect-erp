<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use InvalidArgumentException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Assemblies;
use Source\Services\Erp\AssemblyAttendance;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryService;

/** Lista de presença (ADR 0826): para assinar, relatório do Google Meet ligado aos moradores, correção à mão e presença. */
final class AssemblyAttendanceIntegrationTest extends TestCase
{
    private int $alpha;
    private User $admin;
    /** @var array<string, int> */
    private array $units = [];
    /** @var array<string, int> */
    private array $residents = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO condominiums (name, status, document) VALUES (?, ?, ?)')->execute(['Residencial Belas Artes', 'active', '12345678000190']);
        $this->alpha = (int)$this->pdo->lastInsertId();
        $this->admin = $this->user([$this->alpha]);
        $registry = new RegistryService($this->pdo);
        foreach (['101', '102', '103'] as $number) {
            $this->units[$number] = (int)$registry->save($this->admin, 'units', ['condominium_id' => $this->alpha, 'number' => $number, 'type' => 'apartamento'])['id'];
        }
        foreach ([['101', 'owner', 'Ana Lúcia Ferreira', 'ana@exemplo.com.br'], ['101', 'tenant', 'Bruno Alves', null], ['102', 'owner', 'José Carlos Pereira', null]] as [$unit, $rel, $name, $email]) {
            $this->pdo->prepare('INSERT INTO erp_residents (condominium_id, unit_id, unit_label, relationship, name, email, document) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$this->alpha, $this->units[$unit], $unit, $rel, $name, $email, '12345678909']);
            $this->residents[$name] = (int)$this->pdo->lastInsertId();
        }
    }

    public function testMeetReportLinksFixesAndChecksIn(): void
    {
        $assemblies = new Assemblies($this->pdo);
        $first = new \DateTimeImmutable('+10 days 19:00');
        $id = $assemblies->create($this->admin, ['condominium_id' => $this->alpha, 'kind' => 'ordinaria', 'mode' => 'virtual', 'title' => 'AGO online',
            'location' => 'https://meet.google.com/abc-defg-hij', 'first_call_at' => $first->format('Y-m-d H:i'),
            'items' => [['title' => 'Contas', 'vote_basis' => 'unit', 'quorum' => 'simple']]])['id'];
        $service = new AssemblyAttendance($this->pdo);

        $sheet = $service->signaturePdf($this->admin, $id);
        self::assertStringStartsWith('%PDF', $sheet['content'], 'A lista para assinar sai já no rascunho.');

        $csv = "Nome,Sobrenome,E-mail,Duração,Horário de entrada,Horário de saída\nCelular,da Ana,ana@exemplo.com.br,1 h 28 min,19:00,20:28\n"
            . "José,Pereira,,1 h,19:05,20:05\nVisitante,Qualquer,,5 min,19:10,19:15\n";
        $this->expectConflict(fn () => $service->add($this->admin, $id, ['resident_id' => $this->residents['Bruno Alves']]), 'lista online no rascunho');

        // Convocada: a equipe já monta a lista à mão, sem abrir a assembleia no sistema.
        $assemblies->convene($this->admin, $id);
        $manual = $service->add($this->admin, $id, ['resident_id' => $this->residents['Bruno Alves'], 'time' => '19:03', 'duration' => '01:10:00', 'voted' => 'sim']);
        self::assertSame($this->units['101'], $manual['unit_id']);
        $this->expectConflict(fn () => $service->add($this->admin, $id, ['resident_id' => $this->residents['Bruno Alves']]), 'morador repetido');
        $proxy = $service->add($this->admin, $id, ['unit_id' => $this->units['103'], 'name' => 'Marta Procuradora', 'document' => '123.456.789-09', 'duration' => '30']);
        $this->expectValidation(fn () => $service->add($this->admin, $id, ['unit_id' => $this->units['103']]));
        $service->setVote($this->admin, $id, $proxy['id'], 'nao');
        self::assertSame(['12345678909', 0, 1800], array_values($this->pdo->query('SELECT document, voted, duration_seconds FROM erp_assembly_online_attendance WHERE id = ' . $proxy['id'])->fetch(\PDO::FETCH_NUM)));
        $service->remove($this->admin, $id, $proxy['id']);
        $proxy = $service->add($this->admin, $id, ['unit_id' => $this->units['103'], 'name' => 'Marta Procuradora', 'duration' => '30']);

        $assemblies->open($this->admin, $id, $first->modify('+5 minutes'));
        self::assertSame(['participants' => 3, 'linked' => 2, 'unlinked' => 1], $service->import($this->admin, $id, $csv));
        self::assertSame(5, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_assembly_online_attendance WHERE assembly_id = ' . $id)->fetchColumn(), 'As linhas à mão ficam.');
        $report = $service->onlineReport($this->admin, $id);
        $byName = array_column($report['rows'], null, 'participant_name');
        self::assertSame([$this->residents['Ana Lúcia Ferreira'], 'email', 5280], [$byName['Celular da Ana']['resident_id'], $byName['Celular da Ana']['match_reason'], $byName['Celular da Ana']['duration_seconds']]);
        self::assertSame($this->units['102'], $byName['José Pereira']['unit_id'], 'Primeiro e último nome.');
        self::assertNull($byName['Visitante Qualquer']['unit_id']);

        // A equipe liga o visitante à 103 como procurador e depois tira; morador de outro condomínio é recusado.
        $service->link($this->admin, $id, $byName['Visitante Qualquer']['id'], ['unit_id' => $this->units['103']]);
        self::assertSame('manual', $this->pdo->query('SELECT match_reason FROM erp_assembly_online_attendance WHERE id = ' . $byName['Visitante Qualquer']['id'])->fetchColumn());
        $this->expectValidation(fn () => $service->link($this->admin, $id, $byName['Visitante Qualquer']['id'], ['resident_id' => 999999]));

        $checked = $service->checkInLinked($this->admin, $id);
        self::assertSame(['registered' => 3, 'already' => 0], $checked);
        self::assertSame(['registered' => 0, 'already' => 3], $service->checkInLinked($this->admin, $id), 'Não duplica a presença.');
        self::assertSame('Ana Lúcia Ferreira', $this->pdo->query('SELECT attendee_name FROM erp_assembly_attendance WHERE unit_id = ' . $this->units['101'])->fetchColumn(),
            'A presença leva o nome do morador, não o do aparelho.');

        $item = $assemblies->find($this->admin, $id)['items'][0]['id'];
        $assemblies->startVoting($this->admin, $id, $item);
        $assemblies->vote($this->admin, $id, $item, $this->units['101'], 'yes');
        $report = $service->onlineReport($this->admin, $id);
        $byName = array_column($report['rows'], null, 'participant_name');
        self::assertSame([1, 0, 1], [$byName['Celular da Ana']['votes'], $byName['José Pereira']['votes'], $report['items_voted']]);
        self::assertTrue($byName['José Pereira']['checked_in']);

        $pdf = $service->onlinePdf($this->admin, $id);
        self::assertStringStartsWith('%PDF', $pdf['content']);

        // Importar de novo troca só as linhas do Meet; as à mão ficam. Tudo auditado.
        self::assertSame(1, $service->import($this->admin, $id, "Participant name,Duration\nOutra Pessoa,10 min\n")['participants']);
        self::assertSame(3, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_assembly_online_attendance WHERE assembly_id = ' . $id)->fetchColumn());
        self::assertGreaterThan(0, (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity = 'erp_assembly_online_attendance'")->fetchColumn());

        // Outro condomínio não vê nem envia.
        $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute(['Beta', 'active']);
        $other = $this->user([(int)$this->pdo->lastInsertId()]);
        foreach ([fn () => $service->onlineReport($other, $id), fn () => $service->import($other, $id, $csv), fn () => $service->signaturePdf($other, $id)] as $call) {
            try {
                $call();
                self::fail('Acesso cruzado entre condomínios.');
            } catch (RegistryNotFound) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testPresentialAssemblyRefusesMeet(): void
    {
        $assemblies = new Assemblies($this->pdo);
        $first = new \DateTimeImmutable('+10 days 19:00');
        $id = $assemblies->create($this->admin, ['condominium_id' => $this->alpha, 'kind' => 'extraordinaria', 'mode' => 'presencial', 'title' => 'AGE portão',
            'location' => 'Salão de festas', 'first_call_at' => $first->format('Y-m-d H:i'), 'items' => [['title' => 'Portão', 'vote_basis' => 'unit', 'quorum' => 'simple']]])['id'];
        $assemblies->convene($this->admin, $id);
        $assemblies->open($this->admin, $id, $first->modify('+1 minute'));
        $this->expectConflict(fn () => (new AssemblyAttendance($this->pdo))->import($this->admin, $id, "Nome\nAna\n"), 'Meet na presencial');
    }

    private function expectConflict(callable $action, string $what): void
    {
        try {
            $action();
            self::fail("Aceitou {$what}.");
        } catch (DomainException) {
            self::addToAssertionCount(1);
        }
    }

    private function expectValidation(callable $action): void
    {
        try {
            $action();
            self::fail('Aceitou ligação inválida.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
    }

    private function user(array $condominiums): User
    {
        $id = $this->createUser(['level' => 2]);
        $scope = new CondominiumScope($this->pdo);
        foreach ($condominiums as $condominium) {
            $scope->grant($id, $condominium);
        }
        return (new User())->findById($id);
    }
}
