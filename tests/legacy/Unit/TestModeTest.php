<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\TestModeSettings;
use Source\Support\TestMode;

/** ADR 0727: chaves do Modo de teste no Studio, com o .env como trava. */
final class TestModeTest extends TestCase
{
    private const BOX = 'caixa@connectcondominios.com.br';

    public function testLabNeverSendsToRealAddressWhateverTheSwitch(): void
    {
        foreach ([null, true, false] as $studio) {
            foreach (['sandbox', 'production', 'log', ''] as $delivery) {
                $state = TestMode::mailState('local', $delivery, self::BOX, $studio, null);
                self::assertNotSame('production', $state['mode'], "lab, {$delivery}, chave " . var_export($studio, true));
                self::assertSame(self::BOX, $state['target'], 'Todo envio direto do lab vai à caixa de teste.');
                self::assertFalse($state['real_allowed']);
            }
        }
    }

    public function testProductionNeedsEnvAndSwitchOff(): void
    {
        $real = TestMode::mailState('production', 'production', self::BOX, false, null);
        self::assertSame('production', $real['mode']);
        self::assertNull($real['target']);
        self::assertTrue($real['real_allowed']);

        $test = TestMode::mailState('production', 'production', self::BOX, true, null);
        self::assertSame('sandbox', $test['mode'], 'Chave ligada na produção: tudo para a caixa de teste.');
        self::assertSame(self::BOX, $test['target']);

        $env = TestMode::mailState('production', 'sandbox', self::BOX, false, null);
        self::assertSame('sandbox', $env['mode'], 'Sem ERP_MAIL_DELIVERY=production, desligar a chave não manda para o real.');
        self::assertFalse($env['real_allowed']);

        self::assertSame('production', TestMode::mailState('production', 'production', null, null, null)['mode'], 'Sem chave gravada: como antes.');
    }

    public function testStudioBoxWinsAndEmptyBoxBlocksDirectSend(): void
    {
        self::assertSame('outra@connectcondominios.com.br', TestMode::mailState('local', 'sandbox', self::BOX, true, ' outra@connectcondominios.com.br ')['target']);
        self::assertSame(self::BOX, TestMode::mailState('local', 'sandbox', self::BOX, true, 'não é e-mail')['target']);
        $blocked = TestMode::mailState('production', 'production', null, true, null);
        self::assertTrue($blocked['blocked'], 'Modo de teste sem caixa: recusa o envio direto em vez de mandar ao real.');
        self::assertSame('log', $blocked['mode']);
        self::assertFalse(TestMode::mailState('production', 'production', null, false, null)['blocked']);
    }

    public function testPushSwitchOnlyTurnsOff(): void
    {
        self::assertSame('expo', TestMode::pushMode('expo', null));
        self::assertSame('expo', TestMode::pushMode('EXPO', true));
        self::assertSame('log', TestMode::pushMode('expo', false));
        self::assertSame('log', TestMode::pushMode('log', true), 'A chave não liga o que o servidor não tem.');
        self::assertSame('log', TestMode::pushMode('', null));
    }

    public function testNormalizeAndWhatGoesReal(): void
    {
        self::assertFalse(TestMode::normalize(TestMode::MAIL_TEST, '0'));
        self::assertTrue(TestMode::normalize(TestMode::MAIL_QUEUE, '1'));
        self::assertSame('caixa@connect.lab', TestMode::normalize(TestMode::MAIL_TO, ' Caixa@Connect.lab '));
        self::assertTrue(TestMode::goesReal(TestMode::MAIL_TEST, false));
        self::assertFalse(TestMode::goesReal(TestMode::MAIL_TEST, true));
        self::assertTrue(TestMode::goesReal(TestMode::RESIDENT_PUSH, true));
        self::assertFalse(TestMode::goesReal(TestMode::MAIL_QUEUE, false));
        $this->expectException(\InvalidArgumentException::class);
        TestMode::normalize(TestMode::MAIL_TO, 'sem-arroba');
    }

    public function testConfirmWord(): void
    {
        self::assertTrue(TestModeSettings::confirmed('PRODUÇÃO'));
        self::assertTrue(TestModeSettings::confirmed(' produção '));
        self::assertTrue(TestModeSettings::confirmed('producao'));
        self::assertFalse(TestModeSettings::confirmed('sim'));
        self::assertFalse(TestModeSettings::confirmed(''));
    }

    public function testEveryMailPathUsesTheSwitch(): void
    {
        $root = dirname(__DIR__, 3);
        $email = (string)file_get_contents($root . '/source/Support/Email.php');
        self::assertStringContainsString('TestMode::queueSends()', $email, 'A fila respeita a pausa.');
        self::assertMatchesRegularExpression('/recordDirect\(true/', $email, 'Envio direto entra no histórico.');
        self::assertStringContainsString('TestMode::mail()', (string)file_get_contents($root . '/source/Services/Erp/NotificationDispatcher.php'));
        self::assertStringContainsString("TestMode::push('team')", (string)file_get_contents($root . '/source/Services/Team/TeamPush.php'));
        self::assertStringContainsString("TestMode::push('resident')", (string)file_get_contents($root . '/source/Services/Resident/ResidentPush.php'));
        self::assertDoesNotMatchRegularExpression('/file_put_contents\([^)]*\.env/', (string)file_get_contents($root . '/source/Services/TestModeSettings.php'), 'A tela nunca grava o .env.');
    }
}
