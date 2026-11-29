<?php

declare(strict_types=1);

namespace Source\Services\Erp;

/**
 * Boas-vindas pelo WhatsApp (ADR 0710), regras puras. O servidor não manda nada pelo WhatsApp: monta o endereço
 * https://wa.me/<número>?text=<texto> e a tela abre o WhatsApp de quem clicou, já na conversa com a pessoa e com o
 * texto pronto; quem clicou confere e aperta enviar. Sem API do WhatsApp, sem conta da Connect no WhatsApp Business
 * e sem custo por mensagem.
 *
 * O texto leva só o primeiro nome, o condomínio (ou o papel, para a equipe) e o link de uso único. Nenhum CPF,
 * e-mail, unidade ou valor.
 */
final class WhatsappLink
{
    /** Telefone do cadastro (com ou sem máscara) no formato do wa.me: 55 + DDD + número. Inválido = null. */
    public static function number(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string)$phone) ?? '';
        if (strlen($digits) >= 12 && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }
        if (preg_match('/^[1-9]{2}\d{8,9}$/', $digits) !== 1) {
            return null;
        }
        return '55' . $digits;
    }

    public static function url(string $number, string $text): string
    {
        return 'https://wa.me/' . rawurlencode($number) . '?text=' . rawurlencode($text);
    }

    /**
     * Conversa em branco com a pessoa (botão "Chamar no WhatsApp" das listas de usuários, pedido de 29/11/2026):
     * só o número, sem texto e sem link de senha. Telefone inválido = null.
     */
    public static function chat(?string $phone): ?string
    {
        $number = self::number($phone);
        return $number === null ? null : 'https://wa.me/' . rawurlencode($number);
    }

    /** "(31) *****-4321" para mostrar na tela sem expor o número inteiro. */
    public static function mask(string $number): string
    {
        $local = str_starts_with($number, '55') ? substr($number, 2) : $number;
        return '(' . substr($local, 0, 2) . ') ' . str_repeat('*', max(0, strlen($local) - 6)) . '-' . substr($local, -4);
    }

    public static function firstName(string $name): string
    {
        $first = strtok(trim($name), ' ');
        return $first === false ? '' : $first;
    }

    /** Texto das boas-vindas do proprietário ou inquilino, com o convite do app (7 dias, uso único). */
    public static function residentText(string $name, string $condominium, string $link, int $days): string
    {
        $first = self::firstName($name);
        return ($first !== '' ? "Olá, {$first}!" : 'Olá!') . ' Aqui é a Connect Condomínios'
            . ($condominium !== '' ? ", administradora do {$condominium}" : '') . ".\n\n"
            . "Seu acesso ao aplicativo do morador está pronto. Por ele você vê os boletos, a prestação de contas, os comunicados e abre chamados.\n\n"
            . "Crie a sua conta por este link (vale {$days} dias e só funciona uma vez):\n{$link}\n\n"
            . 'Qualquer dúvida, é só responder esta mensagem.';
    }

    /** Texto das boas-vindas da equipe da Connect, com o link de criar a senha. */
    public static function staffText(string $firstName, string $role, string $link, int $hours): string
    {
        $first = self::firstName($firstName);
        return ($first !== '' ? "Olá, {$first}!" : 'Olá!') . ' Bem-vindo(a) à equipe da Connect Condomínios.'
            . ($role !== '' ? " Sua conta ({$role}) está pronta." : ' Sua conta está pronta.') . "\n\n"
            . "Crie a sua senha por este link (vale {$hours} horas):\n{$link}\n\n"
            . 'Depois é só entrar com o seu e-mail e a senha nova.';
    }
}
