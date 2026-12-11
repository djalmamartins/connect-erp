<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Controllers\Api\V1\Talk;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Talk\TalkPolls;
use Source\Services\Talk\TalkTokens;
use Source\Support\Access;

/**
 * Enquetes dos grupos do WhatsApp guardadas como prova da assembleia (ADR 0825): escopo polls.write, condomínio do
 * escopo, assembleia e item do condomínio, idempotência por id do Talk, pessoa achada pelo telefone, troca de voto
 * vira linha nova e o placar conta o último voto de cada pessoa. Nada vai para erp_assembly_votes.
 */
final class TalkPollsTest extends TestCase
{
    private int $alpha;
    private int $beta;
    private int $assembly;
    private int $item;
    private int $otherAssembly;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES (?, ?, ?)')->execute(['Help Desk', 'support.manage', 'Teste']);
        $insert = $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)');
        $insert->execute(['Alpha', 'active']);
        $this->alpha = (int)$this->pdo->lastInsertId();
        $insert->execute(['Beta', 'active']);
        $this->beta = (int)$this->pdo->lastInsertId();
        $agent = $this->createUser(['level' => 5, 'first_name' => 'Connect Talk']);
        (new CondominiumScope($this->pdo))->grant($agent, $this->alpha);
        Access::clear();

        $a = $this->pdo->prepare("INSERT INTO erp_assemblies (condominium_id, kind, mode, title, location, first_call_at, status) VALUES (?, 'ordinaria', 'hibrida', ?, 'Salão', '2026-12-20 19:00:00', ?)");
        $a->execute([$this->alpha, 'AGO 2026', 'convened']);
        $this->assembly = (int)$this->pdo->lastInsertId();
        $a->execute([$this->alpha, 'AGE antiga', 'closed']);
        $a->execute([$this->beta, 'AGO Beta', 'convened']);
        $this->otherAssembly = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO erp_assembly_items (assembly_id, position, title, vote_basis, quorum) VALUES (?, 1, 'Pintura da fachada', 'unit', 'simple')")->execute([$this->assembly]);
        $this->item = (int)$this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO erp_residents (condominium_id, unit_label, relationship, name, phone, status) VALUES (?, 'A-101', 'owner', 'Eva Lima', '31988887777', 'active')")->execute([$this->alpha]);

        $user = (new User())->findById($agent);
        Auth::actingAs($user);
        TalkTokens::setCurrent(['id' => 1, 'user' => $user, 'scopes' => ['polls.write']]);
    }

    protected function tearDown(): void
    {
        Auth::actingAs(null);
        TalkTokens::setCurrent(null);
        parent::tearDown();
    }

    private function poll(array $extra = []): array
    {
        return (new TalkPolls($this->pdo))->register(Auth::user(), $extra + ['talk_poll_id' => 7, 'condominium_id' => $this->alpha, 'assembly_id' => $this->assembly,
            'item_id' => $this->item, 'group_name' => 'Moradores Alpha', 'question' => 'Aprova a pintura?', 'options' => ['Sim', 'Não', 'Sim'],
            'multiple' => false, 'created_by_name' => 'Ana', 'sent_at' => '2026-12-11T18:00:00-03:00']);
    }

    public function testAssembliesListsOnlyNotClosedOfTheCondominiumWithAgenda(): void
    {
        $list = (new TalkPolls($this->pdo))->assemblies(Auth::user(), $this->alpha);
        self::assertSame(['AGO 2026'], array_column($list, 'title'));
        self::assertSame('Pintura da fachada', $list[0]['items'][0]['title']);
        $this->expectExceptionCode(404);
        (new TalkPolls($this->pdo))->assemblies(Auth::user(), $this->beta);
    }

    public function testRegisterIsIdempotentAndValidatesTheLink(): void
    {
        $first = $this->poll();
        self::assertTrue($first['created']);
        self::assertFalse($this->poll()['created']);
        $row = $this->pdo->query('SELECT * FROM erp_talk_polls')->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('["Sim","Não"]', $row['options_json']);
        self::assertSame('2026-12-11 18:00:00', $row['sent_at']);

        foreach ([
            ['talk_poll_id' => 8, 'assembly_id' => $this->otherAssembly, 'item_id' => null],
            ['talk_poll_id' => 9, 'condominium_id' => $this->beta, 'assembly_id' => $this->otherAssembly, 'item_id' => null],
            ['talk_poll_id' => 10, 'assembly_id' => null, 'item_id' => null],
            ['talk_poll_id' => 11, 'options' => ['Só uma']],
            ['talk_poll_id' => 12, 'question' => '  '],
        ] as $bad) {
            try {
                $this->poll($bad);
                self::fail('deveria recusar ' . json_encode($bad));
            } catch (\Source\Services\Support\TicketError) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame(1, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_talk_polls')->fetchColumn());
    }

    public function testVotesAreEvidenceWithResidentAndLastVoteCounts(): void
    {
        $this->poll();
        $svc = new TalkPolls($this->pdo);
        $r = $svc->votes(Auth::user(), 7, [
            ['talk_vote_id' => 1, 'voter_jid' => '5531988887777@s.whatsapp.net', 'voter_phone' => '5531988887777', 'voter_name' => 'Eva', 'options' => ['Sim'], 'voted_at' => '2026-12-11T18:05:00-03:00'],
            ['talk_vote_id' => 2, 'voter_jid' => '998877@lid', 'voter_name' => 'Zé', 'options' => ['Não'], 'voted_at' => '2026-12-11T18:06:00-03:00'],
            ['talk_vote_id' => 3, 'voter_jid' => '5531988887777@s.whatsapp.net', 'voter_phone' => '5531988887777', 'voter_name' => 'Eva', 'options' => ['Não'], 'voted_at' => '2026-12-11T18:07:00-03:00'],
            ['talk_vote_id' => 4, 'voter_jid' => '998877@lid', 'voter_name' => 'Zé', 'options' => [], 'voted_at' => '2026-12-11T18:08:00-03:00'],
        ]);
        self::assertSame(['received' => 4, 'duplicates' => 0], $r);
        self::assertSame(['received' => 0, 'duplicates' => 1], $svc->votes(Auth::user(), 7, [['talk_vote_id' => 1, 'voter_jid' => 'x@lid', 'options' => ['Sim']]]));

        $polls = $svc->forAssembly($this->assembly);
        self::assertCount(1, $polls);
        self::assertSame(['voters' => 1, 'options' => ['Sim' => 0, 'Não' => 1]], $polls[0]['tally']);
        self::assertSame('A-101', $polls[0]['history'][0]['unit']);
        self::assertNull($polls[0]['history'][1]['unit']);
        self::assertSame(64, strlen($polls[0]['history'][0]['hash']));
        self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_assembly_votes')->fetchColumn(), 'prova não entra na apuração');

        foreach ([[['talk_vote_id' => 5, 'voter_jid' => 'a@lid', 'options' => ['Talvez']]], [['talk_vote_id' => 6, 'voter_jid' => 'a@lid', 'options' => ['Sim', 'Não']]], []] as $bad) {
            try {
                $svc->votes(Auth::user(), 7, $bad);
                self::fail('deveria recusar');
            } catch (\Source\Services\Support\TicketError) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testApiNeedsScopeAndAnswersTheContract(): void
    {
        $call = static function (callable $action): array {
            ob_start();
            $action();
            return (array)json_decode((string)ob_get_clean(), true);
        };
        $data = $call(fn () => (new Talk())->pollAssemblies(['id' => $this->alpha]));
        self::assertSame('AGO 2026', $data['data'][0]['title']);
        self::assertSame('not_found', $call(fn () => (new Talk())->pollAssemblies(['id' => $this->beta]))['error']['code']);

        TalkTokens::setCurrent(['id' => 1, 'user' => Auth::user(), 'scopes' => ['condominiums.read']]);
        self::assertSame('insufficient_scope', $call(fn () => (new Talk())->pollAssemblies(['id' => $this->alpha]))['error']['code']);
        self::assertSame('insufficient_scope', $call(fn () => (new Talk())->pollVotes(['id' => 7]))['error']['code']);
    }

    public function testTallyRule(): void
    {
        $h = [['jid' => 'a', 'options' => ['X']], ['jid' => 'b', 'options' => ['X', 'Y']], ['jid' => 'a', 'options' => ['Y']], ['jid' => 'c', 'options' => []]];
        self::assertSame(['voters' => 2, 'options' => ['X' => 1, 'Y' => 2]], TalkPolls::tally(['X', 'Y'], $h));
    }
}
