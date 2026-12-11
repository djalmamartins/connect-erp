<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\AssemblyAttendance;
use Source\Services\Erp\AssemblyAttendanceSheet;
use Source\Services\Erp\MeetAttendanceFile;

/** Lista de presença da assembleia (ADR 0826): para assinar e pelo relatório do Google Meet. Dados fictícios de MG. */
final class AssemblyAttendanceListTest extends TestCase
{
    private const DAY = '2026-12-09';

    public function testParsesPortugueseMeetReportAndMergesRejoins(): void
    {
        $csv = "\xEF\xBB\xBFNome,Sobrenome,E-mail,Duração,Horário de entrada,Horário de saída\n"
            . "Ana,Lúcia Ferreira,Ana.Ferreira@exemplo.com.br,1 h 5 min,19:00,20:05\n"
            . "José,Carlos Pereira,,45 min,19:02,19:47\n"
            . "Ana,Lúcia Ferreira,ana.ferreira@exemplo.com.br,10 min,20:10,20:20\n";
        $rows = MeetAttendanceFile::parse($csv, self::DAY);
        self::assertCount(2, $rows, 'Quem entrou duas vezes vira uma linha.');
        self::assertSame('Ana Lúcia Ferreira', $rows[0]['name']);
        self::assertSame('ana.ferreira@exemplo.com.br', $rows[0]['email']);
        self::assertSame(75 * 60, $rows[0]['duration_seconds'], 'O tempo é somado.');
        self::assertSame(2, $rows[0]['sessions']);
        self::assertSame('2026-12-09 19:00:00', $rows[0]['joined_at'], 'Vale a primeira entrada...');
        self::assertSame('2026-12-09 20:20:00', $rows[0]['left_at'], '...e a última saída.');
        self::assertNull($rows[1]['email']);
    }

    public function testParsesEnglishReportWithPreambleAndSemicolons(): void
    {
        $csv = "Meeting code;abc-defg-hij\n\nFull name;Email;Time joined;Time exited;Duration\n"
            . "Maria Aparecida Souza;maria@exemplo.com.br;12/9/2026, 6:59:00 PM;12/9/2026, 8:27:27 PM;01:28:27\n";
        $rows = MeetAttendanceFile::parse($csv, self::DAY);
        self::assertCount(1, $rows);
        self::assertSame('2026-12-09 18:59:00', $rows[0]['joined_at'], 'Com AM/PM, mês antes do dia.');
        self::assertSame(5307, $rows[0]['duration_seconds']);
    }

    public function testDurationFromTimesWhenColumnIsMissing(): void
    {
        $rows = MeetAttendanceFile::parse("Participante\tEntrada\tSaída\nJoão da Silva\t09/12/2026 19:00\t09/12/2026 19:30\n", self::DAY);
        self::assertSame(1800, $rows[0]['duration_seconds']);
    }

    public function testRejectsFileWithoutNameColumn(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MeetAttendanceFile::parse("Código,Valor\n1,2\n", self::DAY);
    }

    public function testDurationFormats(): void
    {
        foreach (['01:28:27' => 5307, '45:10' => 2710, '1 hr 5 mins' => 3900, '65 min' => 3900, '1 hora e 5 minutos' => 3900, '30' => 1800, '' => 0, '2 h 3 min 10 s' => 7390] as $in => $out) {
            self::assertSame($out, MeetAttendanceFile::seconds((string)$in), (string)$in);
        }
        self::assertSame('01:28:27', MeetAttendanceFile::clock(5307));
    }

    public function testMatchesByEmailThenNameAndLeavesDoubtsOpen(): void
    {
        $residents = [
            ['id' => 1, 'unit_id' => 101, 'name' => 'Ana Lúcia Ferreira', 'email' => 'ANA.FERREIRA@exemplo.com.br'],
            ['id' => 2, 'unit_id' => 102, 'name' => 'José Carlos Pereira', 'email' => null],
            ['id' => 3, 'unit_id' => 103, 'name' => 'Paulo Henrique Lima', 'email' => null],
            ['id' => 4, 'unit_id' => 104, 'name' => 'Paulo Roberto Lima', 'email' => null],
        ];
        self::assertSame(['resident_id' => 1, 'unit_id' => 101, 'reason' => 'email'], MeetAttendanceFile::match(['name' => 'Celular da Ana', 'email' => 'ana.ferreira@exemplo.com.br'], $residents));
        self::assertSame(['resident_id' => 2, 'unit_id' => 102, 'reason' => 'name'], MeetAttendanceFile::match(['name' => 'jose carlos pereira', 'email' => null], $residents), 'Sem acento e em minúsculas.');
        self::assertSame(2, MeetAttendanceFile::match(['name' => 'José Pereira', 'email' => null], $residents)['resident_id'] ?? null, 'Primeiro e último nome, único.');
        self::assertNull(MeetAttendanceFile::match(['name' => 'Paulo Lima', 'email' => null], $residents), 'Dois Paulo Lima: a equipe escolhe.');
        self::assertNull(MeetAttendanceFile::match(['name' => 'iPhone', 'email' => null], $residents));
    }

    public function testDateTimeParsing(): void
    {
        self::assertSame('2026-12-09 19:02:00', MeetAttendanceFile::dateTime('19:02', self::DAY));
        self::assertSame('2026-12-09 07:02:10', MeetAttendanceFile::dateTime('7:02:10 AM', self::DAY));
        self::assertSame('2026-12-10 00:15:00', MeetAttendanceFile::dateTime('10/12/2026 00:15', self::DAY));
        self::assertSame('2026-12-09 19:00:00', MeetAttendanceFile::dateTime('2026-12-09T19:00:00', self::DAY));
        self::assertNull(MeetAttendanceFile::dateTime('amanhã', self::DAY));
        self::assertNull(MeetAttendanceFile::dateTime('25:00', self::DAY));
    }

    public function testTitleAndDateInWords(): void
    {
        self::assertSame('AOS NOVE DIAS DO MÊS DE DEZEMBRO DE DOIS MIL E VINTE E SEIS', AssemblyAttendanceSheet::dateWords('2026-12-09 19:00:00'));
        self::assertSame('AO PRIMEIRO DIA DO MÊS DE MARÇO DE DOIS MIL E VINTE E SETE', AssemblyAttendanceSheet::dateWords('2027-03-01'));
        self::assertSame('AOS VINTE E UM DIAS DO MÊS DE JUNHO DE DOIS MIL E TRINTA', AssemblyAttendanceSheet::dateWords('2030-06-21'));
        $title = AssemblyAttendanceSheet::title(['kind' => 'ordinaria', 'mode' => 'virtual', 'condominium_name' => 'Residencial Belas Artes'], 'online', '12.345.678/0001-90', '2026-12-09');
        self::assertSame('LISTA DE PRESENÇA - ATA DE ASSEMBLEIA GERAL ORDINÁRIA ONLINE DO CONDOMÍNIO RESIDENCIAL BELAS ARTES CNPJ: 12.345.678/0001-90, REALIZADA AOS NOVE DIAS DO MÊS DE DEZEMBRO DE DOIS MIL E VINTE E SEIS', $title);
        self::assertStringContainsString('EXTRAORDINÁRIA PRESENCIAL', AssemblyAttendanceSheet::title(['kind' => 'extraordinaria', 'mode' => 'presencial', 'condominium_name' => 'X'], 'sign', null, '2026-12-09'));
        self::assertSame('Apto 101', AssemblyAttendanceSheet::unitLabel('apartamento', '101'));
        self::assertSame('Loja 2', AssemblyAttendanceSheet::unitLabel('loja', 'Loja 2'));
    }

    public function testGroupsKeepEmptyUnitsTagPeopleAndShowVotes(): void
    {
        $units = [
            ['id' => 1, 'block' => '', 'number' => '101', 'type' => 'apartamento', 'label' => '101'],
            ['id' => 2, 'block' => '', 'number' => '102', 'type' => 'apartamento', 'label' => '102'],
            ['id' => 3, 'block' => 'B', 'number' => '201', 'type' => 'apartamento', 'label' => 'B - 201'],
        ];
        $people = [
            1 => [['id' => 10, 'name' => 'Ana Lúcia Ferreira', 'document' => '12345678909', 'relationship' => 'owner'],
                ['id' => 11, 'name' => 'Bruno Alves', 'document' => null, 'relationship' => 'tenant']],
            3 => [['id' => 30, 'name' => 'Carla Mendes', 'document' => null, 'relationship' => 'owner']],
        ];
        $online = [
            ['id' => 1, 'participant_name' => 'Ana', 'resident_id' => 10, 'unit_id' => 1, 'joined_at' => '2026-12-09 19:00:00', 'duration_seconds' => 5307],
            ['id' => 2, 'participant_name' => 'Procurador do 102', 'resident_id' => null, 'unit_id' => 2, 'joined_at' => '2026-12-09 19:05:00', 'duration_seconds' => 600],
            ['id' => 3, 'participant_name' => 'Síndico profissional', 'resident_id' => null, 'unit_id' => null, 'joined_at' => null, 'duration_seconds' => 0],
        ];
        $groups = AssemblyAttendance::groups($units, $people, $online, true, [1 => 2], true);
        self::assertSame(['Único', 'Bloco B', 'Outros participantes (sem unidade)'], array_column($groups, 'block'));
        $first = $groups[0]['rows'];
        self::assertSame(['Apto 101', 'Ana Lúcia Ferreira', 'Proprietário', '123.456.789-09', '09/12/2026', '19:00', '01:28:27', 'Sim'],
            [$first[0]['unit'], $first[0]['name'], $first[0]['tag'], $first[0]['document'], $first[0]['date'], $first[0]['time'], $first[0]['duration'], $first[0]['vote']]);
        self::assertSame(['Bruno Alves', 'Inquilino', ''], [$first[1]['name'], $first[1]['tag'], $first[1]['date']], 'Inquilino que não entrou fica em branco.');
        self::assertSame(['Apto 102', 'Procurador do 102', 'Procurador(a)', 'Não'], [$first[2]['unit'], $first[2]['name'], $first[2]['tag'], $first[2]['vote']], 'Ligado só à unidade, sem voto.');
        self::assertSame('', $groups[1]['rows'][0]['tag'], 'Uma pessoa só na unidade: sem a marca.');
        self::assertSame('', $groups[1]['rows'][0]['date'], 'Unidade sem ninguém no Meet continua na lista.');

        $sign = AssemblyAttendance::groups($units, $people, [], false);
        self::assertSame('', $sign[0]['rows'][2]['name'], 'Unidade sem morador: linha em branco para assinar.');
        self::assertCount(2, $sign);
    }

    public function testSheetHtmlEscapesAndHasColumns(): void
    {
        $doc = ['title' => 'LISTA <b>', 'facts' => [['Local', 'Salão & festas']], 'signatures' => ['Presidente da mesa'],
            'groups' => [['block' => 'Único', 'rows' => [['unit' => 'Apto 101', 'name' => '<script>x</script>', 'tag' => 'Proprietário']]]]];
        $sign = AssemblyAttendanceSheet::html($doc, 'sign');
        self::assertStringContainsString('Assinatura', $sign);
        self::assertStringContainsString('Procuradores e outros presentes', $sign);
        self::assertStringNotContainsString('<script>', $sign);
        self::assertStringContainsString('Salão &amp; festas', $sign);
        $online = AssemblyAttendanceSheet::html($doc, 'online');
        foreach (['Documento', 'Data', 'Hora', 'Tempo de chamada', 'Votação'] as $column) {
            self::assertStringContainsString('>' . $column . '</th>', $online);
        }
        self::assertStringContainsString('.list th,.list td{border:.6pt solid #888;padding:3px 4px;text-align:left', $online, 'ADR 0768: sem dinheiro, tudo à esquerda.');
    }

    public function testManualFields(): void
    {
        self::assertSame(['joined_at' => '2026-12-09 19:02:00', 'duration_seconds' => 5307, 'voted' => 1, 'document' => '12345678909'],
            AssemblyAttendance::manualFields(['date' => '2026-12-09', 'time' => '19:02', 'duration' => '01:28:27', 'voted' => 'sim', 'document' => '123.456.789-09'], self::DAY));
        self::assertSame(['joined_at' => '2026-12-09 19:00:00', 'duration_seconds' => 5400, 'voted' => 0, 'document' => null],
            AssemblyAttendance::manualFields(['time' => '19:00', 'duration' => '90', 'voted' => 'nao'], self::DAY), 'Sem data, vale o dia da assembleia.');
        self::assertSame(['joined_at' => null, 'duration_seconds' => 0, 'voted' => null, 'document' => null], AssemblyAttendance::manualFields([], self::DAY));
        foreach ([['time' => '25:00'], ['date' => '2026-12-09'], ['duration' => 'muito'], ['voted' => 'talvez'], ['document' => '123'], ['duration' => '30:00:00']] as $bad) {
            try {
                AssemblyAttendance::manualFields($bad, self::DAY);
                self::fail('Aceitou ' . json_encode($bad));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testManualVoteWinsOverSystemVotes(): void
    {
        $units = [['id' => 1, 'block' => '', 'number' => '101', 'type' => 'apartamento', 'label' => '101']];
        $people = [1 => [['id' => 10, 'name' => 'Ana', 'document' => null, 'relationship' => 'owner']]];
        $row = ['id' => 1, 'participant_name' => 'Ana', 'resident_id' => 10, 'unit_id' => 1, 'joined_at' => '2026-12-09 19:00:00', 'duration_seconds' => 60];
        self::assertSame('Sim', AssemblyAttendance::groups($units, $people, [$row + ['voted' => 1]], true)[0]['rows'][0]['vote'], 'Sem votação no sistema, vale o que a equipe marcou.');
        self::assertSame('Não', AssemblyAttendance::groups($units, $people, [$row + ['voted' => 0]], true, [1 => 2], true)[0]['rows'][0]['vote']);
        self::assertSame('Sim', AssemblyAttendance::groups($units, $people, [$row + ['voted' => null]], true, [1 => 2], true)[0]['rows'][0]['vote']);
        $proxy = ['id' => 2, 'participant_name' => 'Procuradora', 'resident_id' => null, 'unit_id' => 1, 'joined_at' => null, 'duration_seconds' => 0, 'document' => '12345678909', 'voted' => null];
        $line = AssemblyAttendance::groups($units, $people, [$proxy], true)[0]['rows'][1];
        self::assertSame(['Procuradora', 'Procurador(a)', '123.456.789-09'], [$line['name'], $line['tag'], $line['document']]);
    }

    public function testAcceptsOnlineListOnlyOnlineAndConvened(): void
    {
        self::assertTrue(AssemblyAttendance::acceptsMeet(['mode' => 'virtual', 'status' => 'open']));
        self::assertTrue(AssemblyAttendance::acceptsMeet(['mode' => 'hibrida', 'status' => 'closed']));
        self::assertTrue(AssemblyAttendance::acceptsMeet(['mode' => 'virtual', 'status' => 'convened']), 'A equipe monta a lista sem abrir a assembleia no sistema.');
        self::assertFalse(AssemblyAttendance::acceptsMeet(['mode' => 'presencial', 'status' => 'open']));
        self::assertFalse(AssemblyAttendance::acceptsMeet(['mode' => 'virtual', 'status' => 'draft']));
        self::assertFalse(AssemblyAttendance::hasSignatureSheet(['status' => 'cancelled']));
    }
}
