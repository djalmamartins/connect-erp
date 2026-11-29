<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DomainException;
use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Support\Audit;

/**
 * "Enviar boas-vindas" do proprietário e do inquilino (ADR 0710, pedido do Djalma em 29/11/2026).
 *
 * As boas-vindas são o convite do app que já existia (AP-152, ADR 0090): não há e-mail novo, então a regra dos cinco
 * e-mails do morador (ADR 0601) continua igual. Dois caminhos, escolhidos na ficha ou na lista de Proprietários e
 * inquilinos:
 * - e-mail: ResidentInvitations::invite() com uma pessoa só (o e-mail sai pela fila em poucos minutos);
 * - WhatsApp: ResidentInvitations::inviteByLink() e o endereço wa.me com o texto pronto (WhatsappLink). Abre o
 *   WhatsApp de quem clicou; o servidor não manda nada. Precisa do telefone marcado como WhatsApp.
 * Os dois pedem e-mail (vira o login) e CPF/CNPJ válido no cadastro, como o convite de sempre.
 *
 * state() diz em que pé está o acesso de cada pessoa: já entrou, convite enviado (aguardando), convite vencido ou sem
 * acesso. Ninguém recebe nada sozinho: a pessoa só é convidada quando alguém da equipe clica.
 */
final class ResidentWelcome
{
    /** Situação do acesso => [texto, tom do selo]. */
    public const STATES = [
        'active' => ['Já entrou', 'success'],
        'pending' => ['Convite enviado', 'warning'],
        'expired' => ['Convite vencido', 'danger'],
        'none' => ['Sem acesso', 'plain'],
    ];

    private PDO $pdo;
    private CondominiumScope $scope;
    private ResidentInvitations $invitations;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null, ?ResidentInvitations $invitations = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
        $this->invitations = $invitations ?? new ResidentInvitations($this->pdo, $this->scope);
    }

    /**
     * Regra pura: situação e o que dá para mandar, a partir do cadastro e do convite mais recente.
     *
     * @param array{user_id?:mixed, email?:mixed, document?:mixed, phone?:mixed, phone_whatsapp?:mixed, invitation_status?:mixed, invitation_expires_at?:mixed} $row
     * @return array{state:string, label:string, tone:string, expires_at:?string, email:bool, whatsapp:bool, missing:?string, whatsapp_missing:?string}
     */
    public static function state(array $row, string $now): array
    {
        $status = (string)($row['invitation_status'] ?? '');
        $expires = isset($row['invitation_expires_at']) ? (string)$row['invitation_expires_at'] : null;
        $state = match (true) {
            ($row['user_id'] ?? null) !== null || $status === 'accepted' => 'active',
            $status === 'pending' && $expires !== null && $expires > $now => 'pending',
            $status === 'pending' => 'expired',
            default => 'none',
        };
        $missing = null;
        if ($state === 'active') {
            $missing = 'A pessoa já tem conta no app. Se esqueceu a senha, ela usa "Esqueci a senha" na entrada.';
        } elseif (filter_var((string)($row['email'] ?? ''), FILTER_VALIDATE_EMAIL) === false) {
            $missing = 'Cadastre o e-mail da pessoa: ele vira o login no app.';
        } elseif (!InvitationRules::validDocument(isset($row['document']) ? (string)$row['document'] : null)) {
            $missing = 'Cadastre o CPF/CNPJ da pessoa: ele é conferido quando ela cria a conta.';
        }
        $whatsappMissing = $missing;
        if ($whatsappMissing === null && ((int)($row['phone_whatsapp'] ?? 0) !== 1 || WhatsappLink::number(isset($row['phone']) ? (string)$row['phone'] : null) === null)) {
            $whatsappMissing = 'Cadastre o telefone com DDD e marque "É WhatsApp" na ficha.';
        }
        return ['state' => $state, 'label' => self::STATES[$state][0], 'tone' => self::STATES[$state][1],
            'expires_at' => $state === 'pending' ? $expires : null,
            'email' => $missing === null, 'whatsapp' => $whatsappMissing === null, 'missing' => $missing, 'whatsapp_missing' => $whatsappMissing];
    }

    /**
     * Situação de várias pessoas de uma vez (a página da lista). Quem está fora do escopo não aparece.
     *
     * @param list<mixed> $residentIds
     * @return array<int, array> por id do cadastro
     */
    public function states(User $user, array $residentIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn (mixed $v): int => (int)filter_var($v, FILTER_VALIDATE_INT), $residentIds), static fn (int $v): bool => $v > 0)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->rows($ids) as $row) {
            if ($this->scope->canAccess($user, (int)$row['condominium_id'])) {
                $out[(int)$row['id']] = self::state($row, date('Y-m-d H:i:s'));
            }
        }
        return $out;
    }

    /** Situação de uma pessoa (a ficha e a resposta da API). */
    public function one(User $user, int $residentId): array
    {
        return ['resident_id' => $residentId] + self::state($this->find($user, $residentId), date('Y-m-d H:i:s'));
    }

    /**
     * Boas-vindas por e-mail: o convite de sempre, para uma pessoa só.
     *
     * @return array{resident_id:int, channel:string, state:string, label:string}
     */
    public function email(User $admin, int $residentId): array
    {
        $row = $this->find($admin, $residentId);
        $this->assertSendable(self::state($row, date('Y-m-d H:i:s')), 'email');
        $result = $this->invitations->invite($admin, (int)$row['condominium_id'], [$residentId]);
        if ((int)$result['invited'] !== 1) {
            $reason = (string)($result['skipped'][0]['reason'] ?? '');
            throw new DomainException($reason === 'daily_limit'
                ? sprintf('O condomínio já mandou %d convites nas últimas 24 horas. Tente amanhã.', ResidentInvitations::MAX_PER_DAY)
                : 'Não deu para mandar as boas-vindas. Confira o e-mail do cadastro.');
        }
        Audit::record('create', 'erp_resident_welcome', $residentId, null, ['channel' => 'email', 'condominium_id' => (int)$row['condominium_id']]);
        return ['resident_id' => $residentId, 'channel' => 'email'] + array_intersect_key($this->one($admin, $residentId), ['state' => 1, 'label' => 1]);
    }

    /**
     * Boas-vindas pelo WhatsApp: convite de uso único sem e-mail e o endereço wa.me com o texto pronto.
     *
     * @return array{resident_id:int, channel:string, whatsapp_url:string, phone:string, state:string, label:string}
     */
    public function whatsapp(User $admin, int $residentId): array
    {
        $row = $this->find($admin, $residentId);
        $this->assertSendable(self::state($row, date('Y-m-d H:i:s')), 'whatsapp');
        $number = (string)WhatsappLink::number((string)$row['phone']);
        $invitation = $this->invitations->inviteByLink($admin, (int)$row['condominium_id'], $residentId);
        // Token depois do "#", como no e-mail: o navegador não o manda ao servidor nem ao log de acesso (ADR 0112).
        $link = url('/convite') . '#' . $invitation['token'];
        $text = WhatsappLink::residentText((string)$row['name'], (string)($row['condominium_name'] ?? ''), $link, ResidentInvitations::VALID_DAYS);
        Audit::record('create', 'erp_resident_welcome', $residentId, null, ['channel' => 'whatsapp', 'condominium_id' => (int)$row['condominium_id']]);
        return ['resident_id' => $residentId, 'channel' => 'whatsapp', 'whatsapp_url' => WhatsappLink::url($number, $text), 'phone' => WhatsappLink::mask($number)]
            + array_intersect_key($this->one($admin, $residentId), ['state' => 1, 'label' => 1]);
    }

    private function assertSendable(array $state, string $channel): void
    {
        $missing = $channel === 'whatsapp' ? $state['whatsapp_missing'] : $state['missing'];
        if ($missing !== null) {
            if ($state['state'] === 'active') {
                throw new DomainException($missing);
            }
            throw new InvalidArgumentException($missing);
        }
    }

    /** Cadastro ativo dentro do escopo, ou 404. */
    private function find(User $user, int $residentId): array
    {
        $rows = $residentId > 0 ? $this->rows([$residentId]) : [];
        $row = $rows[0] ?? null;
        if ($row === null || $row['status'] !== 'active' || !$this->scope->canAccess($user, (int)$row['condominium_id'])) {
            throw new RegistryNotFound();
        }
        return $row;
    }

    /** @param list<int> $ids @return list<array> cadastro, condomínio e o convite mais recente */
    private function rows(array $ids): array
    {
        $in = implode(',', array_map('intval', $ids));
        $stmt = $this->pdo->query("SELECT r.id, r.condominium_id, r.name, r.email, r.document, r.phone, r.phone_whatsapp, r.user_id, r.status, c.name AS condominium_name,
                i.status AS invitation_status, i.expires_at AS invitation_expires_at
            FROM erp_residents r
            JOIN condominiums c ON c.id = r.condominium_id
            LEFT JOIN erp_resident_invitations i ON i.id = (SELECT MAX(i2.id) FROM erp_resident_invitations i2 WHERE i2.resident_id = r.id)
            WHERE r.deleted_at IS NULL AND r.id IN ({$in})");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
