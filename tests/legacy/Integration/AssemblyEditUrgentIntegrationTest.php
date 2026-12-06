<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Assemblies;
use Source\Services\Erp\Registry\RegistryService;

/**
 * ADR 0780: prazos do edital por condomínio, convocação de urgência e edição da assembleia (rascunho muda tudo;
 * convocada com mudança no edital publica o edital retificado e cancela o anterior; aberta não muda).
 */
final class AssemblyEditUrgentIntegrationTest extends TestCase
{
    private int $alpha;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute(['Alpha', 'active']);
        $this->alpha = (int)$this->pdo->lastInsertId();
        $this->admin = $this->user([$this->alpha]);
        $registry = new RegistryService($this->pdo);
        foreach (['101', '102'] as $number) {
            $id = $registry->save($this->admin, 'units', ['condominium_id' => $this->alpha, 'number' => $number, 'type' => 'apartamento'])['id'];
            $this->pdo->prepare('UPDATE erp_units SET ideal_fraction = ? WHERE id = ?')->execute(['0.500000', $id]);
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

    private function input(\DateTimeImmutable $first, array $override = []): array
    {
        return $override + ['condominium_id' => $this->alpha, 'kind' => 'extraordinaria', 'mode' => 'presencial', 'title' => 'AGE da prumada',
            'location' => 'Salão de festas', 'first_call_at' => $first->format('Y-m-d H:i'),
            'items' => [['title' => 'Aprovar a obra da prumada', 'vote_basis' => 'fraction', 'quorum' => 'simple']]];
    }

    public function testUrgentConveneUsesTheShortDeadlineOfTheCondominium(): void
    {
        $service = new Assemblies($this->pdo);
        self::assertSame([8, 1], [$service->noticeDays($this->alpha, false), $service->noticeDays($this->alpha, true)], 'Padrões da migration.');
        $first = new \DateTimeImmutable('+2 days 19:00');
        $normal = $service->create($this->admin, $this->input($first));
        try {
            $service->convene($this->admin, $normal['id']);
            self::fail('Convocou com 2 dias sem urgência.');
        } catch (DomainException $error) {
            self::assertStringContainsString('8 dias', $error->getMessage());
        }
        $urgent = $service->create($this->admin, $this->input($first, ['urgent' => true, 'urgent_reason' => 'Rompimento da prumada do bloco B']));
        self::assertTrue($urgent['urgent']);
        $convened = $service->convene($this->admin, $urgent['id']);
        self::assertSame('convened', $convened['status']);
        $body = (string)$this->pdo->query('SELECT body FROM erp_announcements WHERE id = ' . (int)$convened['announcement_id'])->fetchColumn();
        self::assertStringContainsString('Rompimento da prumada do bloco B', $body, 'O motivo da urgência sai no edital.');

        // A convenção diz 3 dias na urgência: 2 dias já não bastam.
        $this->pdo->prepare('UPDATE condominiums SET assembly_notice_days = 10, assembly_urgent_notice_days = 3 WHERE id = ?')->execute([$this->alpha]);
        self::assertSame([10, 3], [$service->noticeDays($this->alpha, false), $service->noticeDays($this->alpha, true)]);
        $late = $service->create($this->admin, $this->input($first, ['urgent' => true, 'urgent_reason' => 'Rompimento da prumada do bloco B']));
        try {
            $service->convene($this->admin, $late['id']);
            self::fail('Convocou a urgência antes do prazo da convenção.');
        } catch (DomainException $error) {
            self::assertStringContainsString('de urgência', $error->getMessage());
            self::assertStringContainsString('3 dias', $error->getMessage());
        }
    }

    public function testEditDraftThenConvenedPublishesRectifiedNotice(): void
    {
        $service = new Assemblies($this->pdo);
        $first = new \DateTimeImmutable('+3 days 19:00');
        $draft = $service->create($this->admin, $this->input($first));
        // O convocar dá erro (3 dias < 8): corrige a data pelo Editar e convoca.
        $later = new \DateTimeImmutable('+12 days 19:00');
        $edited = $service->update($this->admin, $draft['id'], $this->input($later, ['mode' => 'virtual', 'location' => 'https://sala.exemplo/age',
            'second_call_at' => $later->modify('+15 minutes')->format('Y-m-d H:i')]));
        self::assertSame(['o formato', 'o local', 'a data ou o horário'], $edited['changes']);
        self::assertFalse($edited['rectified'], 'Rascunho não publica nada.');
        self::assertSame('draft', $edited['status']);
        $convened = $service->convene($this->admin, $draft['id']);
        $old = (int)$convened['announcement_id'];

        // Só o título: sem novo edital.
        $title = $service->update($this->admin, $draft['id'], $this->input($later, ['title' => 'AGE da prumada do bloco B', 'mode' => 'virtual', 'location' => 'https://sala.exemplo/age',
            'second_call_at' => $later->modify('+15 minutes')->format('Y-m-d H:i')]));
        self::assertSame([], $title['changes']);
        self::assertSame($old, $title['announcement_id']);

        // Pauta nova na convocada com data curta: recusa e manda pôr a data no prazo.
        $items = [['title' => 'Aprovar a obra da prumada', 'vote_basis' => 'fraction', 'quorum' => 'simple'], ['title' => 'Rateio extra', 'vote_basis' => 'fraction', 'quorum' => 'absolute']];
        $short = new \DateTimeImmutable('+4 days 19:00');
        try {
            $service->update($this->admin, $draft['id'], $this->input($short, ['mode' => 'virtual', 'location' => 'https://sala.exemplo/age', 'items' => $items]));
            self::fail('Mudou a convocada sem o prazo.');
        } catch (DomainException $error) {
            self::assertStringContainsString('convocados de novo', $error->getMessage());
        }
        try {
            $service->update($this->admin, $draft['id'], $this->input($later, ['mode' => 'virtual', 'location' => 'https://sala.exemplo/age', 'items' => $items]), false);
            self::fail('Publicou edital sem a permissão de comunicados.');
        } catch (DomainException $error) {
            self::assertStringContainsString('permissão de enviar comunicados', $error->getMessage());
        }
        $rectified = $service->update($this->admin, $draft['id'], $this->input($later, ['mode' => 'virtual', 'location' => 'https://sala.exemplo/age', 'items' => $items,
            'second_call_at' => $later->modify('+15 minutes')->format('Y-m-d H:i')]));
        self::assertTrue($rectified['rectified']);
        self::assertSame(['a pauta'], $rectified['changes']);
        self::assertSame('convened', $rectified['status']);
        self::assertCount(2, $rectified['items']);
        self::assertNotSame($old, $rectified['announcement_id']);
        self::assertSame('cancelled', $this->pdo->query('SELECT status FROM erp_announcements WHERE id = ' . $old)->fetchColumn(), 'O edital anterior sai.');
        $new = $this->pdo->query('SELECT subject, body FROM erp_announcements WHERE id = ' . (int)$rectified['announcement_id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertStringContainsString('(retificado)', (string)$new['subject']);
        self::assertStringContainsString('Mudou a pauta', (string)$new['body']);
        self::assertStringContainsString('Rateio extra', (string)$new['body']);

        // Aberta não muda.
        $service->open($this->admin, $draft['id'], $later->modify('+1 minute'));
        try {
            $service->update($this->admin, $draft['id'], $this->input($later, ['mode' => 'virtual', 'location' => 'https://sala.exemplo/age', 'items' => $items]));
            self::fail('Editou a assembleia aberta.');
        } catch (DomainException) {
            self::addToAssertionCount(1);
        }
    }
}
