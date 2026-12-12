<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DomainException;
use PDO;
use Source\Models\User;
use Source\Services\CondominiumRegistry;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryService;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Services\Resident\ResidentLabExamples;
use Source\Support\Audit;

/**
 * Condomínio de demonstração para a revisão da App Store e do Google Play (ADR 0835).
 *
 * A Apple e o Google entram no app do morador com um login nosso, informado no formulário de envio. Para isso a
 * produção ganha um condomínio fictício de Minas Gerais, "Residencial Belas Artes", com 6 apartamentos, e uma conta de
 * morador presa ao apartamento 101. Quem não é Admin global só enxerga os condomínios ligados a ele e o morador só vê a
 * própria unidade, por isso o revisor não alcança nenhum dado real.
 *
 * Tudo é inventado: nomes sem CPF, sem e-mail e sem telefone (nenhum aviso sai para ninguém), endereço fictício, sem
 * CNPJ, sem contrato de administração (a nota fiscal mensal da Connect não pega este condomínio) e sem banco ligado
 * (nenhum boleto é registrado de verdade). A conta bancária existe só no cadastro, para as baixas dos meses pagos.
 *
 * create() é idempotente na conta: se o condomínio já existe, avisa; reset() apaga e cria de novo (antes de cada envio
 * às lojas, para o revisor ver tudo limpo). remove() apaga o condomínio, mas só quando o nome E a razão social são os
 * daqui, para nunca apagar um condomínio real.
 */
final class StoreReviewDemo
{
    public const NAME = 'Residencial Belas Artes';
    public const LEGAL_NAME = 'Condomínio Residencial Belas Artes (demonstração para as lojas de aplicativos)';
    public const DEFAULT_EMAIL = 'revisao.lojas@connectcondominios.com.br';
    public const REVIEWER_UNIT = '101';
    /** Taxa condominial mensal do apartamento do revisor. */
    public const FEE_CENTS = 68_500;

    private PDO $pdo;
    private CondominiumScope $scope;
    private RegistryService $registry;

    public function __construct(PDO $pdo, private User $admin, private string $today = '')
    {
        $this->pdo = $pdo;
        $this->scope = new CondominiumScope($pdo);
        $this->registry = new RegistryService($pdo);
        $this->today = $today !== '' ? $today : date('Y-m-d');
    }

    /** Senha forte para o revisor digitar (regra pura): letras, números e símbolo, sem caracteres que confundem. */
    public static function password(): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyz';
        $out = 'Revisao@';
        for ($i = 0; $i < 4; $i++) {
            $out .= $letters[random_int(0, strlen($letters) - 1)];
        }
        return $out . random_int(1000, 9999);
    }

    /** Competências: dois meses pagos e o mês atual em aberto, com vencimento no dia 10 (regra pura). */
    public static function months(string $today): array
    {
        $first = (new \DateTimeImmutable($today))->modify('first day of this month');
        $out = [];
        foreach ([2, 1, 0] as $back) {
            $month = $first->modify("-{$back} month");
            $out[] = ['competence' => $month->format('Y-m'), 'due_on' => $month->format('Y-m-10'), 'paid' => $back > 0,
                'paid_on' => $month->format('Y-m-08')];
        }
        return $out;
    }

    public function condominiumId(): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM condominiums WHERE name = ? AND legal_name = ? ORDER BY id LIMIT 1');
        $stmt->execute([self::NAME, self::LEGAL_NAME]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    /**
     * Cria o condomínio (se ainda não existir) e liga a conta do revisor ao apartamento 101 com uma senha nova.
     *
     * @return array{condominium_id:int, email:string, password:string, created:bool, examples:array<string,string>}
     */
    public function create(string $email = self::DEFAULT_EMAIL): array
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('E-mail inválido.');
        }
        $created = false;
        $condo = $this->condominiumId();
        if ($condo === null) {
            try {
                $condo = $this->build();
            } catch (\Throwable $error) {
                $this->remove();
                throw $error;
            }
            $created = true;
        }
        $resident = $this->reviewerResident($condo);
        $password = self::password();
        $userId = $this->reviewerAccount($email, $password, (int)$resident['id']);
        $examples = (new ResidentLabExamples($this->pdo, $this->admin))->create(['condominium_id' => $condo, 'unit_id' => (int)$resident['unit_id'],
            'name' => (string)$resident['name']]);
        Audit::record('store_review.demo', 'condominiums', $condo, null, ['user_id' => $userId, 'created' => $created]);
        return ['condominium_id' => $condo, 'email' => $email, 'password' => $password, 'created' => $created, 'examples' => $examples];
    }

    /** Apaga e cria de novo. A conta do revisor continua a mesma, com senha nova. */
    public function reset(string $email = self::DEFAULT_EMAIL): array
    {
        $this->remove();
        return $this->create($email);
    }

    /** @return array<string,int> */
    public function remove(): array
    {
        $condo = $this->condominiumId();
        if ($condo === null) {
            return [];
        }
        $removed = CondominiumPurge::purge($this->pdo, $condo);
        Audit::record('delete', 'condominiums', $condo, ['name' => self::NAME], ['removed' => array_sum($removed), 'reason' => 'demonstração das lojas (ADR 0835)']);
        return $removed;
    }

    private function build(): int
    {
        $result = (new CondominiumRegistry($this->pdo, $this->scope))->create($this->admin, [
            'name' => self::NAME, 'legal_name' => self::LEGAL_NAME, 'document' => '', 'status' => 'active',
            'zip_code' => '30000-000', 'street' => 'Rua Fictícia das Artes', 'number' => '100', 'complement' => 'Demonstração',
            'district' => 'Centro', 'city' => 'Belo Horizonte', 'state' => 'MG', 'blocks_count' => '1', 'units_count' => '6', 'fee_due_day' => '10',
        ]);
        if (!$result['ok']) {
            throw new DomainException('Condomínio recusado: ' . json_encode($result['errors'], JSON_UNESCAPED_UNICODE));
        }
        $condo = (int)$result['id'];

        // 3 andares, 2 por andar: 101, 102, 201, 202, 301, 302.
        (new UnitBatch($this->pdo, $this->scope))->create($this->admin, ['condominium_id' => $condo, 'blocks' => '', 'floor_from' => 1, 'floor_to' => 3,
            'units_per_floor' => 2, 'digits' => 2, 'type' => 'apartamento', 'private_area' => '68,00']);
        $units = $this->pdo->prepare('SELECT id, number FROM erp_units WHERE condominium_id = ? AND deleted_at IS NULL ORDER BY number');
        $units->execute([$condo]);
        $names = ['101' => 'Ana Demonstração', '102' => 'Bruno Exemplo', '201' => 'Carla Fictícia', '202' => 'Diego Modelo',
            '301' => 'Elisa Amostra', '302' => 'Fábio Teste'];
        foreach ($units->fetchAll(PDO::FETCH_ASSOC) as $unit) {
            $number = (string)$unit['number'];
            $this->save('residents', ['condominium_id' => $condo, 'unit_id' => (int)$unit['id'], 'relationship' => 'owner',
                'name' => $names[$number] ?? ('Morador ' . $number), 'starts_on' => '2024-01-01']);
        }

        $portal = new ResidentPortalPermissions($this->pdo, $this->scope);
        foreach (array_keys(ResidentPortalPermissions::FEATURES) as $feature) {
            $portal->set($this->admin, $condo, $feature, true);
        }
        $this->save('common_areas', ['condominium_id' => $condo, 'name' => 'Salão de festas', 'booking_mode' => 'approval', 'capacity' => '40',
            'opening_time' => '10:00', 'closing_time' => '22:00']);
        $this->save('common_areas', ['condominium_id' => $condo, 'name' => 'Churrasqueira', 'booking_mode' => 'free', 'capacity' => '20',
            'opening_time' => '10:00', 'closing_time' => '22:00']);
        $this->charges($condo);
        return $condo;
    }

    /** Taxa condominial do 101: dois meses pagos e o atual em aberto (sem boleto registrado em banco). */
    private function charges(int $condo): void
    {
        // Mesmos códigos do plano padrão da Connect (migrations 0704/0709); sem o padrão, entram no plano próprio da demonstração.
        $this->account($condo, '1', 'sintetica', 'Receitas');
        $chart = $this->account($condo, '1.01', 'analitica', 'Taxa condominial');
        $bank = $this->save('bank_accounts', ['condominium_id' => $condo, 'name' => 'Conta movimento (demonstração)', 'bank_code' => '000', 'branch' => '0000',
            'account_number' => '00000-0', 'kind' => 'corrente', 'opening_balance_cents' => '0,00', 'opened_on' => substr($this->today, 0, 4) . '-01-01', 'is_main' => '1']);
        $unit = $this->pdo->prepare('SELECT id FROM erp_units WHERE condominium_id = ? AND number = ? AND deleted_at IS NULL');
        $unit->execute([$condo, self::REVIEWER_UNIT]);
        $unitId = (int)$unit->fetchColumn();
        foreach (self::months($this->today) as $month) {
            $this->save('entries', ['condominium_id' => $condo, 'nature' => 'receita', 'competence' => $month['competence'],
                'description' => 'Taxa condominial ' . substr($month['competence'], 5, 2) . '/' . substr($month['competence'], 0, 4),
                'amount_cents' => number_format(self::FEE_CENTS / 100, 2, ',', ''), 'chart_account_id' => $chart, 'due_on' => $month['due_on'],
                'paid_on' => $month['paid'] ? $month['paid_on'] : null, 'bank_account_id' => $month['paid'] ? $bank : null, 'unit_id' => $unitId]);
        }
    }

    private function account(int $condo, string $code, string $kind, string $name): int
    {
        $stmt = $this->pdo->prepare("SELECT id FROM erp_chart_accounts WHERE code = ? AND nature = 'receita' AND kind = ? AND (condominium_id IS NULL OR condominium_id = ?)
            AND status = 'active' AND deleted_at IS NULL ORDER BY condominium_id IS NULL, id LIMIT 1");
        $stmt->execute([$code, $kind, $condo]);
        $id = (int)$stmt->fetchColumn();
        return $id > 0 ? $id : $this->save('chart', ['condominium_id' => $condo, 'code' => $code, 'nature' => 'receita', 'kind' => $kind, 'name' => $name]);
    }

    /** @return array{id:int, unit_id:int, name:string} */
    private function reviewerResident(int $condo): array
    {
        $stmt = $this->pdo->prepare("SELECT r.id, r.unit_id, r.name FROM erp_residents r JOIN erp_units u ON u.id = r.unit_id
            WHERE r.condominium_id = ? AND u.number = ? AND r.relationship = 'owner' AND r.deleted_at IS NULL ORDER BY r.id LIMIT 1");
        $stmt->execute([$condo, self::REVIEWER_UNIT]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new DomainException('O apartamento ' . self::REVIEWER_UNIT . ' da demonstração não tem proprietário.');
        }
        return ['id' => (int)$row['id'], 'unit_id' => (int)$row['unit_id'], 'name' => (string)$row['name']];
    }

    /** Conta de morador do revisor: cria ou troca a senha. Recusa um e-mail que já é de outra pessoa (equipe ou morador real). */
    private function reviewerAccount(string $email, string $password, int $residentId): int
    {
        $find = $this->pdo->prepare('SELECT id FROM users WHERE email = ?');
        $find->execute([$email]);
        $userId = (int)$find->fetchColumn();
        if ($userId > 0) {
            $linked = $this->pdo->prepare('SELECT r.id FROM erp_residents r JOIN condominiums c ON c.id = r.condominium_id
                WHERE r.user_id = ? AND NOT (c.name = ? AND c.legal_name = ?) LIMIT 1');
            $linked->execute([$userId, self::NAME, self::LEGAL_NAME]);
            $staff = $this->pdo->prepare('SELECT 1 FROM users WHERE id = ? AND ' . \Source\Support\TeamMembers::sql('users'));
            $staff->execute([$userId]);
            if ($linked->fetchColumn() !== false || $staff->fetchColumn() !== false) {
                throw new DomainException("O e-mail {$email} já é de uma conta de verdade. Use outro com --email.");
            }
            $this->pdo->prepare("UPDATE users SET password = ?, status = 'confirmed' WHERE id = ?")->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
        } else {
            $this->pdo->prepare("INSERT INTO users (first_name, last_name, email, document, password, level, status) VALUES ('Ana', 'Demonstração', ?, '', ?, 1, 'confirmed')")
                ->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int)$this->pdo->lastInsertId();
        }
        $this->pdo->exec("INSERT IGNORE INTO access_roles (name, slug, level) VALUES ('Usuário', 'user', 1)");
        $this->pdo->prepare("INSERT IGNORE INTO access_user_roles (user_id, role_id) SELECT ?, id FROM access_roles WHERE slug = 'user'")->execute([$userId]);
        $this->pdo->prepare('UPDATE erp_residents SET user_id = NULL WHERE user_id = ? AND id <> ?')->execute([$userId, $residentId]);
        $this->pdo->prepare('UPDATE erp_residents SET user_id = ? WHERE id = ?')->execute([$userId, $residentId]);
        // Sai de todos os aparelhos: a senha nova vale só para o próximo revisor.
        $this->pdo->prepare("UPDATE erp_resident_app_tokens SET revoked_at = NOW(), revoke_reason = 'store_review_reset' WHERE user_id = ? AND revoked_at IS NULL")
            ->execute([$userId]);
        return $userId;
    }

    private function save(string $slug, array $data): int
    {
        try {
            return (int)$this->registry->save($this->admin, $slug, $data)['id'];
        } catch (RegistryValidationException $error) {
            throw new DomainException("Cadastro {$slug} recusado: " . json_encode($error->errors, JSON_UNESCAPED_UNICODE), 0, $error);
        }
    }
}
