<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Support\Audit;

/**
 * Matriz do portal do morador por condomínio (AP-153, ADR 0090). Desde o ADR 0768 (Djalma, 06/12/2026) tudo começa
 * LIGADO: função que ninguém mexeu ainda (linha ausente) = true, até a equipe desligar. Condomínio inválido, função
 * desconhecida ou erro de leitura continuam false (fail-closed). Aqui só fica a configuração; o portal do morador
 * consulta enabled() antes de mostrar cada função. Toda mudança vai para a auditoria com o antes e o depois.
 */
final class ResidentPortalPermissions
{
    // ADR 0302: o aplicativo do morador ganhou prestação de contas, encomendas, visitantes e assembleias.
    public const FEATURES = ['boletos' => 'Boletos e segunda via', 'reservations' => 'Reservas de áreas comuns', 'occurrences' => 'Ocorrências',
        'announcements' => 'Comunicados', 'documents' => 'Documentos do condomínio', 'accountability' => 'Prestação de contas',
        'deliveries' => 'Encomendas', 'visitors' => 'Visitantes', 'assemblies' => 'Assembleias',
        // Etapa 4 da revisão de 15/11: o proprietário cadastra inquilino e morador e bloqueia inquilino.
        'household' => 'Moradores da unidade'];

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /** Função ainda não configurada no condomínio (ADR 0768): começa ligada. */
    public const DEFAULT_ENABLED = true;

    /** Valor do pedido (regra pura): só true/false, 1/0 ou "true"/"false". Outro valor = erro, nunca ligado por engano. */
    public static function flag(mixed $value): bool
    {
        $flag = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($flag === null || $value === null || $value === '') {
            throw new InvalidArgumentException('Informe true ou false.');
        }
        return $flag;
    }

    /** @var array<string, array<string, bool>> funções ligadas por condomínio, só durante uma requisição web (ADR 0611) */
    private static array $loaded = [];

    /**
     * Para o portal: a função está ligada neste condomínio? Qualquer dúvida = false (fail-closed).
     * Uma tela do app pergunta por várias funções; na web, a primeira pergunta lê as 10 de uma vez e as outras usam
     * a mesma leitura (eram ~20 consultas por pedido, ADR 0611). No terminal e nos testes sempre lê do banco.
     */
    public static function enabled(PDO $pdo, int $condominiumId, string $feature): bool
    {
        if (!isset(self::FEATURES[$feature]) || $condominiumId < 1) {
            return false;
        }
        try {
            if (PHP_SAPI === 'cli') {
                $stmt = $pdo->prepare('SELECT enabled FROM erp_resident_portal_permissions WHERE condominium_id = :c AND feature = :f');
                $stmt->execute(['c' => $condominiumId, 'f' => $feature]);
                $value = $stmt->fetchColumn();
                return $value === false ? self::DEFAULT_ENABLED : (int)$value === 1;
            }
            $key = spl_object_id($pdo) . ':' . $condominiumId;
            if (!isset(self::$loaded[$key])) {
                $stmt = $pdo->prepare('SELECT feature, enabled FROM erp_resident_portal_permissions WHERE condominium_id = :c');
                $stmt->execute(['c' => $condominiumId]);
                $map = [];
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $map[(string)$row['feature']] = (int)$row['enabled'] === 1;
                }
                self::$loaded[$key] = $map;
            }
            return self::$loaded[$key][$feature] ?? self::DEFAULT_ENABLED;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return list<array{feature:string, label:string, enabled:bool, updated_at:?string}> */
    public function matrix(User $user, int $condominiumId): array
    {
        $this->scope->assertAccess($user, $condominiumId);
        $stmt = $this->pdo->prepare('SELECT feature, enabled, updated_at FROM erp_resident_portal_permissions WHERE condominium_id = :c');
        $stmt->execute(['c' => $condominiumId]);
        $saved = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $saved[(string)$row['feature']] = $row;
        }
        $out = [];
        foreach (self::FEATURES as $feature => $label) {
            $out[] = ['feature' => $feature, 'label' => $label, 'enabled' => isset($saved[$feature]) ? (int)$saved[$feature]['enabled'] === 1 : self::DEFAULT_ENABLED, 'updated_at' => $saved[$feature]['updated_at'] ?? null];
        }
        return $out;
    }

    public function set(User $admin, int $condominiumId, mixed $feature, mixed $value): array
    {
        $this->scope->assertAccess($admin, $condominiumId);
        if (!is_string($feature) || !isset(self::FEATURES[$feature])) {
            throw new InvalidArgumentException('Função do portal desconhecida.');
        }
        $enabled = self::flag($value);
        $before = self::enabled($this->pdo, $condominiumId, $feature);
        $this->pdo->prepare('INSERT INTO erp_resident_portal_permissions (condominium_id, feature, enabled, updated_by) VALUES (:c, :f, :e, :u)
            ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_by = VALUES(updated_by)')->execute(['c' => $condominiumId, 'f' => $feature, 'e' => $enabled ? 1 : 0, 'u' => (int)$admin->id]);
        self::$loaded = [];
        if ($before !== $enabled) {
            Audit::record('update', 'erp_resident_portal_permissions', $condominiumId, ['feature' => $feature, 'enabled' => $before], ['feature' => $feature, 'enabled' => $enabled]);
        }
        return $this->matrix($admin, $condominiumId);
    }

    /**
     * Liga ou desliga todas as funções do condomínio de uma vez (ADR 0768, botões Ligar todas / Desligar todas).
     * Uma transação; cada função que muda vai para a auditoria como na caixa de uma por uma.
     */
    public function setAll(User $admin, int $condominiumId, mixed $value): array
    {
        $this->scope->assertAccess($admin, $condominiumId);
        $enabled = self::flag($value);
        $before = [];
        foreach ($this->matrix($admin, $condominiumId) as $row) {
            $before[$row['feature']] = $row['enabled'];
        }
        $stmt = $this->pdo->prepare('INSERT INTO erp_resident_portal_permissions (condominium_id, feature, enabled, updated_by) VALUES (:c, :f, :e, :u)
            ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_by = VALUES(updated_by)');
        $this->pdo->beginTransaction();
        try {
            foreach (array_keys(self::FEATURES) as $feature) {
                $stmt->execute(['c' => $condominiumId, 'f' => $feature, 'e' => $enabled ? 1 : 0, 'u' => (int)$admin->id]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        self::$loaded = [];
        foreach ($before as $feature => $was) {
            if ($was !== $enabled) {
                Audit::record('update', 'erp_resident_portal_permissions', $condominiumId, ['feature' => $feature, 'enabled' => $was], ['feature' => $feature, 'enabled' => $enabled]);
            }
        }
        return $this->matrix($admin, $condominiumId);
    }
}
