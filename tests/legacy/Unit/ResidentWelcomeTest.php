<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\Erp\ResidentWelcome;
use Source\Services\Erp\WhatsappLink;

/** ADR 0710: boas-vindas do proprietário e do inquilino por e-mail ou pelo WhatsApp (regras puras). */
final class ResidentWelcomeTest extends TestCase
{
    private const CPF = '52998224725';
    private const NOW = '2026-11-29 10:00:00';

    public function testWhatsappNumberAddsBrazilCodeAndRefusesBadNumbers(): void
    {
        self::assertSame('5531987654321', WhatsappLink::number('(31) 98765-4321'));
        self::assertSame('5531987654321', WhatsappLink::number('5531987654321'));
        self::assertSame('5531987654321', WhatsappLink::number('+55 31 98765-4321'));
        self::assertSame('553133334444', WhatsappLink::number('3133334444'), 'Fixo com WhatsApp Business também vale.');
        foreach ([null, '', '98765-4321', '0198765432', '123', '553198'] as $bad) {
            self::assertNull(WhatsappLink::number($bad), 'Aceitou: ' . var_export($bad, true));
        }
        self::assertSame('(31) *****-4321', WhatsappLink::mask('5531987654321'));
    }

    public function testChatOpensABlankConversationWithTheNumberOnly(): void
    {
        self::assertSame('https://wa.me/5531987654321', WhatsappLink::chat('(31) 98765-4321'));
        self::assertNull(WhatsappLink::chat(''));
        self::assertNull(WhatsappLink::chat(null));
        self::assertNull(WhatsappLink::chat('123'));
    }

    public function testUrlCarriesTheReadyTextEncoded(): void
    {
        $text = WhatsappLink::residentText('Eva Maria Souza', 'Edifício Ipê', 'https://www.connect.lab/convite#abc', 7);
        self::assertStringStartsWith('Olá, Eva!', $text);
        self::assertStringContainsString('administradora do Edifício Ipê', $text);
        self::assertStringContainsString('vale 7 dias e só funciona uma vez', $text);
        self::assertStringNotContainsString('Souza', $text, 'Só o primeiro nome.');
        $url = WhatsappLink::url('5531987654321', $text);
        self::assertStringStartsWith('https://wa.me/5531987654321?text=', $url);
        self::assertSame($text, rawurldecode(substr($url, strlen('https://wa.me/5531987654321?text='))));
        self::assertStringNotContainsString(' ', $url);

        $staff = WhatsappLink::staffText('Carla', 'Atendente', 'https://www.connect.lab/forget/xyz', 72);
        self::assertStringContainsString('Sua conta (Atendente) está pronta.', $staff);
        self::assertStringContainsString('vale 72 horas', $staff);
    }

    public function testStateFromTheRecordAndTheLatestInvitation(): void
    {
        $row = ['user_id' => null, 'email' => 'eva@morador.test', 'document' => self::CPF, 'phone' => '31987654321', 'phone_whatsapp' => 1];
        $none = ResidentWelcome::state($row, self::NOW);
        self::assertSame(['none', 'Sem acesso', true, true], [$none['state'], $none['label'], $none['email'], $none['whatsapp']]);

        $pending = ResidentWelcome::state($row + ['invitation_status' => 'pending', 'invitation_expires_at' => '2026-12-06 10:00:00'], self::NOW);
        self::assertSame(['pending', 'Convite enviado', '2026-12-06 10:00:00', true], [$pending['state'], $pending['label'], $pending['expires_at'], $pending['email']]);

        $expired = ResidentWelcome::state($row + ['invitation_status' => 'pending', 'invitation_expires_at' => '2026-11-20 10:00:00'], self::NOW);
        self::assertSame(['expired', null], [$expired['state'], $expired['expires_at']]);

        self::assertSame('none', ResidentWelcome::state($row + ['invitation_status' => 'revoked'], self::NOW)['state'], 'Revogado volta a "Sem acesso".');

        $active = ResidentWelcome::state(['user_id' => 9] + $row, self::NOW);
        self::assertSame(['active', 'Já entrou', false, false], [$active['state'], $active['label'], $active['email'], $active['whatsapp']]);
        self::assertStringContainsString('Esqueci a senha', (string)$active['missing']);
        self::assertSame('active', ResidentWelcome::state($row + ['invitation_status' => 'accepted'], self::NOW)['state']);
    }

    public function testWhatMissingBlocksEachChannel(): void
    {
        $base = ['user_id' => null, 'email' => 'eva@morador.test', 'document' => self::CPF, 'phone' => '31987654321', 'phone_whatsapp' => 1];
        $noEmail = ResidentWelcome::state(['email' => ''] + $base, self::NOW);
        self::assertSame([false, false], [$noEmail['email'], $noEmail['whatsapp']], 'Sem e-mail não há login: nem pelo WhatsApp.');
        self::assertStringContainsString('e-mail', (string)$noEmail['missing']);

        $noDocument = ResidentWelcome::state(['document' => '12345678900'] + $base, self::NOW);
        self::assertFalse($noDocument['email']);
        self::assertStringContainsString('CPF/CNPJ', (string)$noDocument['missing']);

        $notWhatsapp = ResidentWelcome::state(['phone_whatsapp' => 0] + $base, self::NOW);
        self::assertSame([true, false, null], [$notWhatsapp['email'], $notWhatsapp['whatsapp'], $notWhatsapp['missing']]);
        self::assertStringContainsString('É WhatsApp', (string)$notWhatsapp['whatsapp_missing']);

        $badPhone = ResidentWelcome::state(['phone' => '98765'] + $base, self::NOW);
        self::assertFalse($badPhone['whatsapp']);
    }
}
