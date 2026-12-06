<?php

declare(strict_types=1);

namespace Source\Services\Resident;

use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryService;
use Source\Support\Audit;

/**
 * Veículos e pets da unidade no aplicativo do morador (ADR 0777, Djalma 06/12/2026), iguais no web e no celular.
 *
 * Usa os mesmos cadastros do ERP (erp_vehicles "Veículos" e erp_pets "Animais de estimação"), sem tabela paralela:
 * - ver: qualquer vínculo válido da unidade;
 * - cadastrar e tirar: proprietário, inquilino e morador (quem usa a garagem ou cuida do animal). O responsável
 *   financeiro só vê. A vaga continua com a administração (o morador não escolhe vaga).
 * O cadastro passa pelo RegistryService (mesma validação do ERP: placa, placa repetida no condomínio, espécie) e grava
 * auditoria; a retirada é exclusão lógica com auditoria aqui. Condomínio e unidade vêm sempre do vínculo.
 */
final class ResidentPetsVehicles
{
    /** Vínculos que cadastram e tiram veículo e pet. */
    public const CAN_MANAGE = ['owner', 'tenant', 'resident'];
    public const KINDS = ['carro' => 'Carro', 'moto' => 'Moto', 'utilitario' => 'Utilitário', 'outro' => 'Outro'];
    public const SPECIES = ['cao' => 'Cão', 'gato' => 'Gato', 'ave' => 'Ave', 'outro' => 'Outro'];
    public const SIZES = ['pequeno' => 'Pequeno', 'medio' => 'Médio', 'grande' => 'Grande'];
    /** Tipo pedido → cadastro do ERP. */
    private const SLUGS = ['vehicle' => ['vehicles', 'erp_vehicles'], 'pet' => ['pets', 'erp_pets']];

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    /** Este vínculo cadastra e tira veículo e pet? (regra pura) */
    public static function canManage(string $relationship): bool
    {
        return in_array($relationship, self::CAN_MANAGE, true);
    }

    /** @return array{pets: list<array<string, mixed>>, vehicles: list<array<string, mixed>>, can_manage: bool} */
    public function list(array $link): array
    {
        $pets = $this->pdo->prepare("SELECT id, name, species, size, breed, vaccinated FROM erp_pets
            WHERE unit_id = :u AND condominium_id = :c AND status = 'active' AND deleted_at IS NULL ORDER BY name, id");
        $pets->execute(['u' => (int)$link['unit_id'], 'c' => (int)$link['condominium_id']]);
        $cars = $this->pdo->prepare("SELECT id, plate, kind, model, color, parking_spot FROM erp_vehicles
            WHERE unit_id = :u AND condominium_id = :c AND status = 'active' AND deleted_at IS NULL ORDER BY plate, id");
        $cars->execute(['u' => (int)$link['unit_id'], 'c' => (int)$link['condominium_id']]);
        return [
            'pets' => array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'species' => (string)$r['species'],
                'species_label' => self::SPECIES[(string)$r['species']] ?? (string)$r['species'],
                'size' => $r['size'] !== null ? (string)$r['size'] : null, 'breed' => $r['breed'] !== null ? (string)$r['breed'] : null,
                'vaccinated' => (int)$r['vaccinated'] === 1], $pets->fetchAll(PDO::FETCH_ASSOC)),
            'vehicles' => array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'plate' => (string)$r['plate'], 'kind' => (string)$r['kind'],
                'kind_label' => self::KINDS[(string)$r['kind']] ?? (string)$r['kind'],
                'model' => $r['model'] !== null ? (string)$r['model'] : null, 'color' => $r['color'] !== null ? (string)$r['color'] : null,
                'parking_spot' => $r['parking_spot'] !== null ? (string)$r['parking_spot'] : null], $cars->fetchAll(PDO::FETCH_ASSOC)),
            'can_manage' => self::canManage((string)$link['relationship']),
        ];
    }

    /** @return array<string, mixed> o veículo cadastrado */
    public function addVehicle(User $user, array $link, array $input, ?RegistryService $registry = null): array
    {
        $this->assertManage($link);
        $values = array_intersect_key($input, array_flip(['plate', 'kind', 'model', 'color', 'owner_name']));
        $values['owner_name'] = trim((string)($values['owner_name'] ?? '')) !== '' ? $values['owner_name'] : (string)$link['name'];
        $id = $this->create($user, $link, 'vehicles', $values, $registry);
        return $this->find($link, 'vehicle', $id);
    }

    /** @return array<string, mixed> o pet cadastrado */
    public function addPet(User $user, array $link, array $input, ?RegistryService $registry = null): array
    {
        $this->assertManage($link);
        $values = array_intersect_key($input, array_flip(['name', 'species', 'size', 'breed', 'tutor_name', 'vaccinated']));
        $values['tutor_name'] = trim((string)($values['tutor_name'] ?? '')) !== '' ? $values['tutor_name'] : (string)$link['name'];
        $id = $this->create($user, $link, 'pets', $values, $registry);
        return $this->find($link, 'pet', $id);
    }

    /** Tira o veículo ou o pet da unidade (exclusão lógica, com auditoria). @return array<string, mixed> o que saiu */
    public function remove(User $user, array $link, string $type, int $id): array
    {
        $this->assertManage($link);
        [, $table] = self::SLUGS[$type] ?? throw new \InvalidArgumentException('Tipo inválido.');
        $item = $this->find($link, $type, $id);
        $stmt = $this->pdo->prepare("UPDATE `{$table}` SET deleted_at = CURRENT_TIMESTAMP, updated_by = :by
            WHERE id = :id AND unit_id = :u AND condominium_id = :c AND deleted_at IS NULL");
        $stmt->execute(['by' => (int)$user->id, 'id' => $id, 'u' => (int)$link['unit_id'], 'c' => (int)$link['condominium_id']]);
        if ($stmt->rowCount() !== 1) {
            throw new RegistryNotFound();
        }
        Audit::record('delete', $table, $id, ['status' => 'active'],
            ['status' => 'deleted', 'channel' => 'resident_app', 'by_resident' => (int)$link['resident_id']]);
        return $item;
    }

    private function create(User $user, array $link, string $slug, array $values, ?RegistryService $registry): int
    {
        $values['unit_label'] = (string)$link['unit_label'];
        $values['notes'] = 'Cadastrado pelo aplicativo do morador por ' . (string)$link['name'] . '.';
        $saved = ($registry ?? new RegistryService($this->pdo))->createForResident($user, $slug, $values, (int)$link['condominium_id'], (int)$link['unit_id']);
        return (int)$saved['id'];
    }

    private function assertManage(array $link): void
    {
        if (!self::canManage((string)$link['relationship'])) {
            throw new ResidentNotAllowed('Só o proprietário, o inquilino ou o morador cadastram veículos e pets. Fale com a administração.');
        }
    }

    /** @return array<string, mixed> */
    private function find(array $link, string $type, int $id): array
    {
        foreach ($this->list($link)[$type === 'vehicle' ? 'vehicles' : 'pets'] as $item) {
            if ($item['id'] === $id) {
                return $item;
            }
        }
        throw new RegistryNotFound();
    }
}
