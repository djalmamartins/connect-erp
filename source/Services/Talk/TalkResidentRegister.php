<?php

declare(strict_types=1);

namespace Source\Services\Talk;

use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\Erp\Registry\RegistryForbidden;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryService;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Services\Support\TicketError;
use Source\Support\Access;

/**
 * Cadastro de proprietário ou inquilino pelo Talk (ADR 0746): quem escreveu no WhatsApp e ainda não está no ERP se
 * identifica, e o atendente o cadastra sem sair do Talk.
 *
 * O cadastro é feito em nome do atendente (a chave de sessão do login do Talk, ADR 0745, diz quem é), com as mesmas
 * permissões, escopo de condomínio, validações (CPF/CNPJ, duplicidade, unidade ativa) e auditoria da tela
 * Proprietários e inquilinos do ERP. O token de integração só abre a porta (escopo people.write); quem não pode
 * cadastrar pessoas no ERP também não cadastra pelo Talk. O telefone do WhatsApp entra marcado "É WhatsApp".
 */
final class TalkResidentRegister
{
    public const RELATIONSHIPS = ['owner', 'tenant', 'resident'];

    private PDO $pdo;

    public function __construct(?PDO $pdo = null, private ?RegistryService $registry = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    /** @return array{id:int, name:string, relationship:string, email:?string, condominium:array{id:int, name:string}, unit:?array{id:?int, label:string}} */
    public function register(User $attendant, array $input): array
    {
        if (!Access::can('erp.access', $attendant) || !Access::can('erp.residents.view', $attendant) || !Access::can('erp.residents.manage', $attendant)) {
            throw new TicketError('session_key', 'Seu usuário do ERP não pode cadastrar proprietários e inquilinos. Peça a liberação a um administrador.', 403);
        }
        $phone = preg_replace('/\D/', '', (string)($input['phone'] ?? '')) ?? '';
        if (strlen($phone) < 10 || strlen($phone) > 13) {
            throw new TicketError('phone', 'Telefone do WhatsApp inválido.');
        }
        $relationship = (string)($input['relationship'] ?? '');
        if (!in_array($relationship, self::RELATIONSHIPS, true)) {
            throw new TicketError('relationship', 'Escolha o vínculo: proprietário, inquilino ou morador.');
        }
        $data = [
            'condominium_id' => $input['condominium_id'] ?? null,
            'unit_id' => $input['unit_id'] ?? null,
            'relationship' => $relationship,
            'name' => trim(strip_tags((string)($input['name'] ?? ''))),
            'document' => $input['document'] ?? null,
            'email' => $input['email'] ?? null,
            'phone' => $phone,
            'phone_whatsapp' => '1',
        ];
        try {
            $saved = ($this->registry ?? new RegistryService($this->pdo))->save($attendant, 'residents', $data);
        } catch (RegistryValidationException $error) {
            $field = (string)array_key_first($error->errors);
            throw new TicketError($field !== '' ? $field : 'name', (string)($error->errors[$field] ?? 'Dados inválidos.'));
        } catch (RegistryNotFound|RegistryForbidden) {
            throw new TicketError('condominium_id', 'Condomínio ou unidade fora do seu acesso no ERP.', 403);
        }
        return $this->person((int)($saved['id'] ?? 0));
    }

    /** Mesmo formato de GET /talk/people, para o Talk ligar o contato à pessoa. */
    private function person(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT r.id, r.name, r.relationship, r.email, r.condominium_id, c.name AS condominium_name, r.unit_id, u.label AS unit_label, r.unit_label AS unit_text
            FROM erp_residents r JOIN condominiums c ON c.id = r.condominium_id LEFT JOIN erp_units u ON u.id = r.unit_id WHERE r.id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new \RuntimeException('Cadastro gravado e não encontrado.');
        }
        $unit = trim((string)($row['unit_label'] ?? $row['unit_text'] ?? ''));
        return [
            'id' => (int)$row['id'],
            'name' => (string)$row['name'],
            'relationship' => (string)$row['relationship'],
            'email' => $row['email'] !== null && $row['email'] !== '' ? (string)$row['email'] : null,
            'condominium' => ['id' => (int)$row['condominium_id'], 'name' => (string)$row['condominium_name']],
            'unit' => $unit !== '' ? ['id' => $row['unit_label'] !== null ? (int)$row['unit_id'] : null, 'label' => $unit] : null,
        ];
    }
}
