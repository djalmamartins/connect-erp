<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\Environments;
use Source\Services\Support\TicketError;
use Source\Services\Support\TicketService;

/** Alternador de ambientes e regras de abertura de chamado sem banco (ADR 0034). */
final class EnvironmentsTest extends TestCase
{
    private array $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        parent::tearDown();
    }

    public function testHostRoles(): void
    {
        self::assertSame('erp', Environments::hostRole('erp.connect.lab'));
        self::assertSame('studio', Environments::hostRole('studio.connect.lab:8443'));
        self::assertSame('main', Environments::hostRole('connect.lab'));
        self::assertSame('main', Environments::hostRole('localhost'));
        self::assertSame('main', Environments::hostRole('www.connectcondominios.com.br'));
    }

    public function testTargetsWithDedicatedHosts(): void
    {
        self::assertSame(['host' => 'studio.connect.lab', 'path' => '/helpdesk/tickets'], Environments::target('helpdesk', 'erp.connect.lab'));
        self::assertSame(['host' => 'studio.connect.lab', 'path' => '/studio/dash'], Environments::target('studio', 'erp.connect.lab'));
        self::assertSame(['host' => 'erp.connect.lab', 'path' => '/dashboard'], Environments::target('erp', 'studio.connect.lab'));
        self::assertSame(['host' => 'erp.connect.lab', 'path' => '/dashboard'], Environments::target('erp', 'erp.connect.lab'));
        self::assertSame(['host' => 'www.connect.lab', 'path' => '/'], Environments::target('site', 'erp.connect.lab'));
        self::assertSame(['host' => 'studio.connect.lab:8443', 'path' => '/helpdesk/tickets'], Environments::target('helpdesk', 'erp.connect.lab:8443'), 'A porta do host acompanha.');
    }

    public function testTargetsOnSingleHost(): void
    {
        self::assertSame(['host' => 'localhost', 'path' => '/erp/dashboard'], Environments::target('erp', 'localhost'));
        self::assertSame(['host' => 'localhost', 'path' => '/helpdesk/tickets'], Environments::target('helpdesk', 'localhost'));
        self::assertSame(['host' => 'connect.lab', 'path' => '/studio/dash'], Environments::target('studio', 'connect.lab'));
    }

    public function testUnknownEnvironmentIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Environments::target('marketplace', 'erp.connect.lab');
    }

    public function testHrefUsesHandoffOnlyAcrossHosts(): void
    {
        $_SERVER['HTTP_HOST'] = 'erp.connect.lab';
        unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        self::assertStringEndsWith('erp.connect.lab/ambiente/helpdesk', Environments::href('helpdesk'));
        self::assertStringEndsWith('erp.connect.lab/ambiente/studio', Environments::href('studio'));
        self::assertStringEndsWith('erp.connect.lab/dashboard', Environments::href('erp'));
        self::assertSame('http://www.connect.lab/', Environments::href('site'), 'O site não precisa de sessão.');

        $_SERVER['HTTP_HOST'] = 'studio.connect.lab';
        self::assertStringEndsWith('studio.connect.lab/helpdesk/tickets', Environments::href('helpdesk'));
        self::assertStringEndsWith('studio.connect.lab/ambiente/erp', Environments::href('erp'));
        self::assertSame('http://studio.connect.lab/helpdesk/tickets?ticket=7', Environments::url('helpdesk', '/helpdesk/tickets?ticket=7', 'erp.connect.lab'));
    }

    public function testSafePathKeepsDeepLinksInsideTheEnvironment(): void
    {
        self::assertSame('/helpdesk/tickets?ticket=7', Environments::safePath('helpdesk', '/helpdesk/tickets?ticket=7'));
        self::assertSame('/operacional/chamados/7', Environments::safePath('erp', '/operacional/chamados/7'));
        self::assertSame('/studio/notifications', Environments::safePath('studio', '/studio/notifications'));
        self::assertNull(Environments::safePath('helpdesk', '/studio/users'), 'Help Desk só abre /helpdesk.');
        self::assertNull(Environments::safePath('helpdesk', '/helpdeskmalicioso'));
        self::assertNull(Environments::safePath('erp', '//evil.example/x'), 'Sem host externo.');
        self::assertNull(Environments::safePath('erp', 'https://evil.example/'));
        self::assertNull(Environments::safePath('erp', '/\\evil.example'));
        self::assertNull(Environments::safePath('erp', "/a\nLocation: x"));
        self::assertNull(Environments::safePath('erp', '/ambiente/helpdesk'), 'Sem laço pela troca.');
        self::assertNull(Environments::safePath('erp', ''));
        self::assertNull(Environments::safePath('nada', '/x'));
    }

    public function testLinkGoesStraightOnTheSameHostAndThroughHandoffAcrossHosts(): void
    {
        unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['HTTP_HOST'] = 'erp.connect.lab';
        self::assertStringEndsWith('erp.connect.lab/ambiente/helpdesk?ir=%2Fhelpdesk%2Ftickets%3Fticket%3D7', Environments::link('helpdesk', '/helpdesk/tickets?ticket=7'));
        self::assertStringEndsWith('erp.connect.lab/operacional/chamados/7', Environments::link('erp', '/operacional/chamados/7'));
        self::assertStringEndsWith('erp.connect.lab/ambiente/helpdesk', Environments::link('helpdesk', '/studio/users'), 'Caminho recusado cai na página inicial.');

        $_SERVER['HTTP_HOST'] = 'studio.connect.lab';
        self::assertStringEndsWith('studio.connect.lab/ambiente/erp?ir=%2Foperacional%2Fchamados%2F7', Environments::link('erp', '/operacional/chamados/7'));
        self::assertStringEndsWith('studio.connect.lab/helpdesk/tickets?ticket=7', Environments::link('helpdesk', '/helpdesk/tickets?ticket=7'));

        $_SERVER['HTTP_HOST'] = 'www.connect.lab';
        self::assertStringEndsWith('www.connect.lab/erp/operacional/chamados/7', Environments::link('erp', '/operacional/chamados/7'), 'Host único: ERP em /erp.');
        self::assertSame(['host' => 'www.connect.lab', 'path' => '/erp/operacional/chamados/7'], Environments::target('erp', 'www.connect.lab', '/operacional/chamados/7'));
    }

    public function testResolveLinkAcceptsOnlyOurHosts(): void
    {
        unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $host = 'erp.connect.lab';
        $_SERVER['HTTP_HOST'] = $host;
        self::assertSame('/operacional/chamados/7', Environments::resolveLink('/operacional/chamados/7', $host));
        self::assertSame('https://erp.connect.lab/x', Environments::resolveLink('https://erp.connect.lab/x', $host));
        self::assertStringEndsWith('/ambiente/helpdesk?ir=%2Fhelpdesk%2Ftickets%3Fticket%3D7', (string)Environments::resolveLink('https://studio.connect.lab/helpdesk/tickets?ticket=7', $host));
        self::assertStringEndsWith('/ambiente/studio?ir=%2Fstudio%2Fdash', (string)Environments::resolveLink('https://studio.connect.lab/studio/dash', $host));
        self::assertSame('https://www.connect.lab/suporte', Environments::resolveLink('https://www.connect.lab/suporte', $host));
        self::assertNull(Environments::resolveLink('https://evil.example/helpdesk', $host));
        self::assertNull(Environments::resolveLink('https://studio.connect.lab.evil.example/x', $host));
        self::assertNull(Environments::resolveLink('//evil.example/x', $host));
        self::assertNull(Environments::resolveLink('javascript:alert(1)', $host));
        self::assertNull(Environments::resolveLink('https://user@studio.connect.lab/helpdesk', $host));
        self::assertNull(Environments::resolveLink('', $host));
    }

    public function testHelpSuggestionTermsSkipShortWordsAndLimitToSix(): void
    {
        self::assertSame(['consigo', 'emitir', 'boleto', 'não'], \Source\Services\Support\HelpSuggestions::terms('Não consigo emitir o boleto!'));
        self::assertSame([], \Source\Services\Support\HelpSuggestions::terms(' a e o '));
        self::assertCount(6, \Source\Services\Support\HelpSuggestions::terms('um dois três quatro cinco seis sete oito'));
        self::assertSame(['boleto'], \Source\Services\Support\HelpSuggestions::terms('<b>Boleto</b> boleto'));
    }

    public function testWebmailOnlyWithAValidAddress(): void
    {
        $previous = getenv('WEBMAIL_URL');
        try {
            putenv('WEBMAIL_URL');
            self::assertNull(Environments::webmailUrl(), 'Sem WEBMAIL_URL o item E-mail não aparece (ADR 0720).');
            $user = new User();
            $user->id = 99;
            self::assertFalse(Environments::canAccess($user, 'email'));
            self::assertNotContains('email', array_column(Environments::menu($user, 'erp', 'erp.connect.lab'), 'key'));
            self::assertSame(['host' => 'email.connect.lab', 'path' => '/'], Environments::target('email', 'erp.connect.lab'));

            foreach (['ftp://email.connect.lab', 'https://user:senha@email.connect.lab', 'javascript:alert(1)', 'https://email.connect.lab/"><script>', 'email.connect.lab', 'https://'] as $bad) {
                putenv('WEBMAIL_URL=' . $bad);
                self::assertNull(Environments::webmailUrl(), $bad);
            }

            putenv('WEBMAIL_URL=https://email.connectcondominios.com.br');
            self::assertSame('https://email.connectcondominios.com.br/', Environments::webmailUrl());
            self::assertSame('https://email.connectcondominios.com.br/', Environments::href('email', 'erp.connectcondominios.com.br'), 'Link direto, sem a troca com código: o webmail tem login próprio.');
            self::assertSame(['host' => 'email.connectcondominios.com.br', 'path' => '/'], Environments::target('email', 'erp.connectcondominios.com.br'));
            putenv('WEBMAIL_URL=https://email.connect.lab:8444/');
            self::assertSame(['host' => 'email.connect.lab:8444', 'path' => '/'], Environments::target('email', 'erp.connect.lab'));
            self::assertFalse(Environments::canAccess(null, 'email'), 'Sem sessão, nada.');
            self::assertSame('erp.access', Environments::permission('email'));
        } finally {
            putenv($previous === false ? 'WEBMAIL_URL' : 'WEBMAIL_URL=' . $previous);
        }
    }

    public function testWithoutPermissionsOnlySiteAndSupportShow(): void
    {
        // ADR 0740: cada sistema só para quem tem a permissão dele; o Site e o Suporte, para todos.
        $_SERVER['HTTP_HOST'] = 'erp.connect.lab';
        self::assertSame([], Environments::menu(null, 'erp'), 'Sem sessão não há alternador.');
        $user = new User();
        $user->id = 99;
        $user->level = 1;
        // Sem banco a checagem falha e nega: sobram só os ambientes de todos.
        self::assertSame(['support', 'site'], array_column(Environments::menu($user, 'erp'), 'key'));
        foreach (['studio', 'erp', 'helpdesk', 'residents', 'talk', 'email'] as $key) {
            self::assertFalse(Environments::canAccess($user, $key), $key);
        }
        self::assertTrue(Environments::canAccess($user, 'site'));
        self::assertTrue(Environments::canAccess($user, 'support'));
        self::assertFalse(Environments::canAccess(null, 'site'));
        self::assertFalse(Environments::canAccess($user, 'marketplace'));
        self::assertSame('support.manage', Environments::permission('helpdesk'));
        self::assertSame('studio.access', Environments::permission('studio'));
        self::assertSame('app.access', Environments::permission('residents'));
    }

    public function testSupportGoesToTheHelpCenterOnTheSite(): void
    {
        self::assertSame(['host' => 'www.connect.lab', 'path' => '/suporte'], Environments::target('support', 'erp.connect.lab'));
        self::assertSame(['host' => 'www.connect.lab', 'path' => '/suporte'], Environments::target('support', 'studio.connect.lab'));
        self::assertSame(['host' => 'localhost', 'path' => '/suporte'], Environments::target('support', 'localhost'));
        // ADR 0834: do ERP a Central passa pela troca com código, que leva o passe da ajuda da equipe.
        self::assertStringEndsWith('/ambiente/support', Environments::href('support', 'erp.connect.lab'));
        self::assertStringEndsWith('/suporte', Environments::href('support', 'localhost'));
        self::assertSame('/suporte/tela/AP-004', Environments::safePath('support', '/suporte/tela/AP-004'));
        self::assertNull(Environments::safePath('support', '/erp/dashboard'), 'O destino da ajuda fica dentro de /suporte.');
        self::assertStringContainsString('/ambiente/support?ir=' . rawurlencode('/suporte/financeiro/lancamentos'), Environments::link('support', '/suporte/financeiro/lancamentos', 'erp.connect.lab'));
    }

    public function testHelpCenterPublicAreasAreOnlyResidentAppsGatehouseTimeClockAndSite(): void
    {
        foreach (['app-morador', 'app-morador-web', 'app-portaria', 'app-ponto', 'site-e-atendimento'] as $category) {
            self::assertTrue(\Source\Services\Help\HelpAccess::isPublicCategory($category), $category);
        }
        foreach (['financeiro', 'relatorios', 'primeiros-passos', 'talk', 'studio', 'app-sac', 'sac-por-dentro', 'app-leituras', 'app-meu-dia', 'email', 'categoria-nova'] as $category) {
            self::assertFalse(\Source\Services\Help\HelpAccess::isPublicCategory($category), $category);
        }
    }

    public function testTicketNormalizationRules(): void
    {
        $ok = TicketService::normalize(['subject' => ' Vazamento <b>na</b> garagem ', 'message' => 'Água descendo pela parede do bloco B.', 'priority' => 'urgent', 'condominium_id' => '3', 'unit_id' => '9', 'requester_phone' => '(11) 99999-0000<script>'], 'erp');
        self::assertSame('Vazamento na garagem', $ok['subject']);
        self::assertSame('urgent', $ok['priority']);
        self::assertSame(3, $ok['condominium_id']);
        self::assertSame(9, $ok['unit_id']);
        self::assertSame('erp', $ok['origin']);
        self::assertSame('(11) 99999-0000', $ok['requester_phone']);
        self::assertSame('medium', TicketService::normalize(['subject' => 'Assunto', 'message' => 'Mensagem longa o bastante', 'priority' => 'x'], 'api')['priority']);

        $cases = [
            [['subject' => 'Oi', 'message' => 'Mensagem longa o bastante'], 'erp', 'subject'],
            [['subject' => 'Assunto', 'message' => 'curta'], 'erp', 'message'],
            [['subject' => 'Assunto', 'message' => 'Mensagem longa o bastante', 'unit_id' => 4], 'erp', 'condominium_id'],
            [['subject' => 'Assunto', 'message' => 'Mensagem longa o bastante', 'requester_email' => 'não-é-email'], 'erp', 'requester_email'],
            [['subject' => 'Assunto', 'message' => 'Mensagem longa o bastante'], 'marketplace', 'origin'],
        ];
        foreach ($cases as [$input, $origin, $field]) {
            try {
                TicketService::normalize($input, $origin);
                self::fail("Deveria recusar {$field}.");
            } catch (TicketError $error) {
                self::assertSame($field, $error->field);
            }
        }
        self::assertSame(24, TicketService::slaHours('urgent'));
        self::assertSame(72, TicketService::slaHours('qualquer'));
    }
}
