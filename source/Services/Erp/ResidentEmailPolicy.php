<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;

/**
 * Quais e-mails o morador recebe (ADR 0601, pedido do Djalma em 20/11/2026). Só estes, mais nada:
 *  1. boleto no dia do vencimento (charge.due_today);
 *  2. prestação de contas do mês, que sai entre os dias 5 e 10 (accountability.published);
 *  3. aviso de atraso com 5, 15, 30, 45 e 60 dias (charge.overdue; o primeiro era com 10 dias até a ADR 0825, decisão do
 *     Djalma em 11/12/2026);
 *  4. convite de cadastro (resident.invitation);
 *  5. recuperação de senha, quando ele pede (fora da outbox: Auth::forget);
 *  6. comunicado que a equipe marcou "Também enviar por e-mail" (announcement.email, ADR 0736, decisão do Djalma em
 *     30/11/2026), só para quem não recusou comunicado por e-mail e com o link de descadastro no rodapé;
 *  7. nota fiscal (NFS-e) da taxa, para quem pagou, quando o condomínio emite nota (nfse.issued, ADR 0764; o envio da
 *     nota por e-mail ao pagador é a decisão do Djalma de 14/11/2026 no plano das notas). Só sai nos condomínios
 *     obrigados (regime regular), uma vez por nota.
 *  8. boleto do mês quando fica pronto (charge.ready, ADR 0801, decisão do Djalma em 07/12/2026: soma ao "vence hoje"),
 *     só pelo envio "Enviar aos moradores" da Prévia da cobrança, no ritmo do Connect Talk, para quem autorizou cobrança por e-mail.
 * Antes do vencimento não sai lembrete (decisão do Djalma em 11/12/2026, ADR 0825). O boleto disponível, o vence hoje e o
 * atraso também aparecem no aplicativo do morador, com push no celular (ResidentBillingNotices), que não é e-mail.
 * Os outros avisos para morador (boleto emitido, fatura, acordo, reserva, lista de espera, comunicado sem a marcação,
 * aviso de cobrança manual) não viram e-mail: entram na fila já cancelados e, se algum antigo estiver pendente, a fila cancela.
 * Regras puras, sem banco.
 */
final class ResidentEmailPolicy
{
    /** Eventos da outbox que viram e-mail para o morador. */
    public const ALLOWED = ['charge.due_today', 'charge.overdue', 'accountability.published', 'resident.invitation', 'announcement.email', 'nfse.issued', 'charge.ready'];

    /** Dias de atraso em que o morador recebe aviso. */
    public const MILESTONES = [5, 15, 30, 45, 60];

    /** Se o cron falhar alguns dias, o aviso do marco ainda sai até este número de dias depois dele. */
    public const CATCH_UP_DAYS = 3;

    /** Prestação de contas: não sai antes deste dia do mês. */
    public const ACCOUNTABILITY_FROM_DAY = 5;
    public const ACCOUNTABILITY_TO_DAY = 10;

    public const DISABLED_REASON = 'E-mail desligado para o morador (ADR 0601): ele só recebe boleto no vencimento, atraso com 5/15/30/45/60 dias, prestação de contas, convite, senha, o comunicado marcado para e-mail, a nota fiscal da taxa e o boleto do mês quando fica pronto (ADR 0801).';

    public static function allows(string $eventType): bool
    {
        return in_array($eventType, self::ALLOWED, true);
    }

    /**
     * Marco de atraso a avisar hoje (regra pura): o maior marco já alcançado, desde que tenha sido alcançado há no
     * máximo CATCH_UP_DAYS dias e antes do marco seguinte. Fora disso, null (nada a avisar hoje).
     * Ex.: 4 dias → null; 5 → 5; 8 → 5; 9 → null; 15 → 15; 31 → 30; 63 → 60; 64 → null.
     */
    public static function overdueMilestone(int $daysLate): ?int
    {
        $found = null;
        foreach (self::MILESTONES as $index => $milestone) {
            if ($daysLate < $milestone) {
                break;
            }
            $next = self::MILESTONES[$index + 1] ?? PHP_INT_MAX;
            if ($daysLate <= $milestone + self::CATCH_UP_DAYS && $daysLate < $next) {
                $found = $milestone;
            }
        }
        return $found;
    }

    /**
     * Quando o e-mail da prestação de contas pode sair (regra pura): antes do dia 5, fica agendado para o dia 5 às 8h;
     * do dia 5 em diante, sai na hora (depois do dia 10 sai atrasado, para o morador não ficar sem).
     * Devolve AAAA-MM-DD HH:MM:SS ou null (já).
     */
    public static function accountabilitySendAt(DateTimeImmutable $now): ?string
    {
        if ((int)$now->format('j') >= self::ACCOUNTABILITY_FROM_DAY) {
            return null;
        }
        return $now->format('Y-m-') . sprintf('%02d', self::ACCOUNTABILITY_FROM_DAY) . ' 08:00:00';
    }
}
