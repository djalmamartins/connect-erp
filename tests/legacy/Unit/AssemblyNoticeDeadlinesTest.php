<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Services\CondominiumValidator;
use Source\Services\Erp\Assemblies;
use Source\Services\Erp\AssemblyReadiness;

/**
 * ADR 0779: segunda chamada 15 minutos depois na virtual e 30 na presencial/híbrida; convocação de urgência com o
 * motivo no edital; prazos do edital por condomínio (a lei não fixa, vale a convenção); edição com edital retificado.
 */
final class AssemblyNoticeDeadlinesTest extends TestCase
{
    private function input(array $override = []): array
    {
        return $override + ['kind' => 'extraordinaria', 'mode' => 'presencial', 'title' => 'Obra da prumada', 'location' => 'Salão de festas',
            'first_call_at' => '2026-12-20 19:00', 'second_call_at' => '2026-12-20 19:30',
            'items' => [['title' => 'Aprovar a obra', 'vote_basis' => 'fraction', 'quorum' => 'simple']]];
    }

    private function rejects(array $input, string $message): void
    {
        try {
            Assemblies::fields($input);
            self::fail('Aceitou: ' . $message);
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString($message, $error->getMessage());
        }
    }

    public function testSecondCallWaitDependsOnTheMode(): void
    {
        self::assertSame(15, Assemblies::secondCallMinutes('virtual'));
        self::assertSame(30, Assemblies::secondCallMinutes('presencial'));
        self::assertSame(30, Assemblies::secondCallMinutes('hibrida'));
        self::assertSame('2026-12-20 19:15', Assemblies::fields($this->input(['mode' => 'virtual', 'second_call_at' => '2026-12-20 19:15']))['second']->format('Y-m-d H:i'));
        $this->rejects($this->input(['mode' => 'presencial', 'second_call_at' => '2026-12-20 19:15']), 'pelo menos 30 minutos');
        $this->rejects($this->input(['mode' => 'hibrida', 'second_call_at' => '2026-12-20 19:29']), 'pelo menos 30 minutos');
        $this->rejects($this->input(['mode' => 'virtual', 'second_call_at' => '2026-12-20 19:14']), 'pelo menos 15 minutos depois da primeira na assembleia virtual');
    }

    public function testUrgentNeedsReasonAndExtraordinaryKind(): void
    {
        $f = Assemblies::fields($this->input(['urgent' => true, 'urgent_reason' => 'Rompimento da prumada do bloco B']));
        self::assertTrue($f['urgent']);
        self::assertSame('Rompimento da prumada do bloco B', $f['reason']);
        $this->rejects($this->input(['urgent' => true]), 'o motivo da urgência');
        $this->rejects($this->input(['urgent' => true, 'urgent_reason' => 'curto']), 'o motivo da urgência');
        $this->rejects($this->input(['kind' => 'ordinaria', 'urgent' => '1', 'urgent_reason' => 'Rompimento da prumada do bloco B']), 'só para assembleia extraordinária');
        $plain = Assemblies::fields($this->input(['urgent_reason' => 'ignorado sem a marca']));
        self::assertFalse($plain['urgent']);
        self::assertNull($plain['reason']);
    }

    public function testNoticeShowsUrgencyAndRectification(): void
    {
        $assembly = ['kind' => 'extraordinaria', 'mode' => 'virtual', 'location' => 'https://meet.example/abc', 'first_call_at' => '2026-12-20 19:00:00',
            'second_call_at' => '2026-12-20 19:15:00', 'urgent' => 1, 'urgent_reason' => 'Rompimento da prumada do bloco B.'];
        $items = [['title' => 'Aprovar a obra', 'vote_basis' => 'fraction', 'quorum' => 'simple']];
        $html = Assemblies::noticeHtml($assembly, $items, 'Belo Horizonte');
        self::assertStringContainsString('Convocação de urgência, com prazo reduzido conforme a convenção do condomínio, pelo seguinte motivo: Rompimento da prumada do bloco B.', $html);
        self::assertStringNotContainsString('Edital retificado', $html);
        self::assertStringContainsString('Convocação de urgência', Assemblies::noticeText($assembly, $items));
        $html = Assemblies::noticeHtml(['urgent' => 0, 'rectified' => ['a data ou o horário', 'a pauta']] + $assembly, $items);
        self::assertStringNotContainsString('Convocação de urgência', $html);
        self::assertStringContainsString('Edital retificado:</strong> este edital substitui o anterior. Mudou a data ou o horário e a pauta.', $html);
    }

    public function testNoticeChangesListOnlyWhatIsInTheNotice(): void
    {
        $row = ['kind' => 'extraordinaria', 'mode' => 'presencial', 'location' => 'Salão de festas', 'first_call_at' => '2026-12-20 19:00:00',
            'second_call_at' => '2026-12-20 19:30:00', 'urgent' => 0, 'urgent_reason' => null, 'title' => 'Obra'];
        $items = [['title' => 'Aprovar a obra', 'description' => null, 'vote_basis' => 'fraction', 'quorum' => 'simple']];
        self::assertSame([], Assemblies::noticeChanges($row, $items, Assemblies::fields($this->input(['title' => 'Obra da prumada do bloco B']))), 'Só o título: sem novo edital.');
        self::assertSame(['o formato', 'a data ou o horário'], Assemblies::noticeChanges($row, $items, Assemblies::fields($this->input(['mode' => 'virtual', 'second_call_at' => '2026-12-20 19:15']))));
        self::assertSame(['a pauta'], Assemblies::noticeChanges($row, $items, Assemblies::fields($this->input(['items' => [['title' => 'Aprovar a obra', 'vote_basis' => 'fraction', 'quorum' => 'two_thirds']]]))));
        self::assertSame(['a urgência'], Assemblies::noticeChanges($row, $items, Assemblies::fields($this->input(['urgent' => true, 'urgent_reason' => 'Rompimento da prumada']))));
        self::assertSame('o local, a pauta e a urgência', Assemblies::listing(['o local', 'a pauta', 'a urgência']));
        self::assertSame('1 dia', Assemblies::days(1));
        self::assertSame('8 dias', Assemblies::days(8));
    }

    public function testCondominiumDeadlinesDefaultAndValidate(): void
    {
        $base = ['name' => 'Residencial Serra', 'legal_name' => 'Condomínio Residencial Serra', 'zip_code' => '30140-071', 'street' => 'Rua da Bahia',
            'number' => '100', 'district' => 'Centro', 'city' => 'Belo Horizonte', 'state' => 'MG'];
        $ok = (new CondominiumValidator())->validate($base);
        self::assertSame([], $ok['errors']);
        self::assertSame(8, $ok['data']['assembly_notice_days']);
        self::assertSame(1, $ok['data']['assembly_urgent_notice_days']);
        $custom = (new CondominiumValidator())->validate($base + ['assembly_notice_days' => '10', 'assembly_urgent_notice_days' => '2']);
        self::assertSame([10, 2], [$custom['data']['assembly_notice_days'], $custom['data']['assembly_urgent_notice_days']]);
        self::assertArrayHasKey('assembly_urgent_notice_days', (new CondominiumValidator())->validate($base + ['assembly_notice_days' => '3', 'assembly_urgent_notice_days' => '5'])['errors']);
        self::assertArrayHasKey('assembly_notice_days', (new CondominiumValidator())->validate($base + ['assembly_notice_days' => '0'])['errors']);
    }

    public function testReadinessUsesTheCondominiumDeadline(): void
    {
        $facts = ['status' => 'draft', 'first_call_at' => '2026-12-08 19:00:00', 'second_call_at' => '2026-12-08 19:30:00', 'now' => '2026-12-06 19:00:00',
            'units' => 4, 'debtors' => 0, 'missing_fraction' => 0, 'fraction_sum' => 1.0, 'fraction_complete' => true, 'items' => []];
        self::assertContains('notice_deadline', array_column(AssemblyReadiness::evaluate($facts)['checks'], 'code'), 'Padrão: 8 dias.');
        $urgent = AssemblyReadiness::evaluate($facts + ['notice_days' => 1, 'urgent' => true]);
        self::assertSame(['urgent'], array_column($urgent['checks'], 'code'), 'Urgência de 1 dia: 2 dias bastam.');
        self::assertTrue($urgent['ready']);
    }
}
