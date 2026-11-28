<?php

declare(strict_types=1);

namespace Source\Services;

use DomainException;
use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\Erp\Antivirus\ScanStatus;
use Source\Services\Erp\VirtualDisk;
use Source\Support\Audit;

/**
 * Anexos dos itens do checklist de chegada (ADR 0691).
 *
 * O arquivo vai para o Disco Virtual do condomínio (VirtualDisk: tipo conferido pelo conteúdo, 20 MB,
 * antivírus, pasta privada) e esta classe só faz o vínculo item <-> documento. Por isso o mesmo arquivo
 * aparece em Documentos e, quando marcado, no app do morador (shared_with_residents, ADR 0302).
 *
 * - Pasta padrão pela categoria do item (atas vão para "Atas"); quem anexa pode trocar.
 * - "Mostrar no app do morador" vem ligado em Documentação, Segurança e Seguros e desligado no resto
 *   (contratos, financeiro e funcionários costumam ser internos). Nenhum e-mail é enviado ao morador.
 * - Arquivo igual (sha256) já guardado na mesma pasta do condomínio não é duplicado: o item passa a apontar
 *   para ele.
 * - Tirar o anexo só desfaz o vínculo (exclusão lógica, auditada); o arquivo continua no Disco Virtual.
 */
final class OnboardingAttachments
{
    /** Pasta do Disco Virtual por categoria do item. */
    public const FOLDER_BY_CATEGORY = [
        'documentacao' => 'documentos', 'seguranca' => 'documentos', 'manutencao' => 'contratos',
        'seguros' => 'contratos', 'financeiro' => 'comprovantes', 'pessoas' => 'outros',
    ];
    /** Categorias cujo anexo já vem marcado para o app do morador. */
    public const SHARED_BY_DEFAULT = ['documentacao', 'seguranca', 'seguros'];

    private PDO $pdo;
    private ?VirtualDisk $disk;

    public function __construct(?PDO $pdo = null, ?VirtualDisk $disk = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->disk = $disk;
    }

    /** Pasta sugerida para o item (regra pura). */
    public static function folderFor(string $category, ?string $code = null): string
    {
        if ($code !== null && str_starts_with($code, 'ata')) {
            return 'atas';
        }
        return self::FOLDER_BY_CATEGORY[$category] ?? 'outros';
    }

    /** O anexo já vem marcado para o app do morador? (regra pura) */
    public static function sharedByDefault(string $category): bool
    {
        return in_array($category, self::SHARED_BY_DEFAULT, true);
    }

    /**
     * Anexos ativos do condomínio, agrupados por item.
     *
     * @return array<int, list<array<string, mixed>>>
     */
    public function byItem(int $condominiumId): array
    {
        $stmt = $this->pdo->prepare("SELECT a.id, a.item_id, a.document_id, a.created_at, d.title, d.original_name, d.mime, d.size_bytes,
                d.folder, d.shared_with_residents, d.scan_status, CONCAT_WS(' ', u.first_name, u.last_name) AS created_by_name
            FROM condominium_onboarding_attachments a
            JOIN erp_documents d ON d.id = a.document_id AND d.deleted_at IS NULL
            LEFT JOIN users u ON u.id = a.created_by
            WHERE a.condominium_id = :condo AND a.deleted_at IS NULL
            ORDER BY a.item_id, a.created_at, a.id");
        $stmt->execute(['condo' => $condominiumId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(int)$row['item_id']][] = [
                'id' => (int)$row['id'], 'document_id' => (int)$row['document_id'], 'title' => (string)$row['title'],
                'original_name' => (string)$row['original_name'], 'mime' => (string)$row['mime'], 'size_bytes' => (int)$row['size_bytes'],
                'folder' => (string)$row['folder'], 'folder_label' => VirtualDisk::FOLDERS[$row['folder']] ?? (string)$row['folder'],
                'shared_with_residents' => (int)$row['shared_with_residents'] === 1,
                'downloadable' => VirtualDisk::downloadable((string)($row['scan_status'] ?? ScanStatus::UNSCANNED)),
                'created_at' => (string)$row['created_at'], 'created_by' => trim((string)$row['created_by_name']) ?: null,
            ];
        }
        return $out;
    }

    /**
     * Envia o arquivo para o Disco Virtual e liga ao item.
     *
     * @param array{name?:string, tmp_name?:string, error?:int, size?:int} $upload item de $_FILES
     * @param array{title?:mixed, folder?:mixed, shared?:mixed} $input
     * @return array<string, mixed> o anexo criado
     * @throws OnboardingItemNotFound|OnboardingValidationError
     */
    public function attach(User $user, int $condominiumId, int $itemId, array $upload, array $input): array
    {
        $item = $this->item($condominiumId, $itemId);
        $folder = is_string($input['folder'] ?? null) && isset(VirtualDisk::FOLDERS[$input['folder']])
            ? (string)$input['folder'] : self::folderFor((string)$item['category'], $item['code'] !== null ? (string)$item['code'] : null);
        $shared = array_key_exists('shared', $input) ? filter_var($input['shared'], FILTER_VALIDATE_BOOL) : self::sharedByDefault((string)$item['category']);
        $title = is_string($input['title'] ?? null) && trim($input['title']) !== '' ? trim($input['title']) : (string)$item['title'];
        $disk = $this->disk ?? new VirtualDisk($this->pdo);

        $documentId = $this->existing($condominiumId, $folder, (string)($upload['tmp_name'] ?? ''));
        if ($documentId === null) {
            try {
                $document = $disk->upload($user, $upload, ['condominium_id' => $condominiumId, 'folder' => $folder, 'title' => $title]);
            } catch (InvalidArgumentException | DomainException $error) {
                throw new OnboardingValidationError(['file' => $error->getMessage()]);
            }
            $documentId = (int)$document['id'];
        }
        $disk->share($user, $documentId, $shared);

        $link = $this->pdo->prepare('SELECT id FROM condominium_onboarding_attachments WHERE item_id = ? AND document_id = ? AND deleted_at IS NULL LIMIT 1');
        $link->execute([$itemId, $documentId]);
        $attachmentId = (int)($link->fetchColumn() ?: 0);
        if ($attachmentId === 0) {
            $this->pdo->prepare('INSERT INTO condominium_onboarding_attachments (condominium_id, item_id, document_id, created_by) VALUES (?, ?, ?, ?)')
                ->execute([$condominiumId, $itemId, $documentId, (int)$user->id]);
            $attachmentId = (int)$this->pdo->lastInsertId();
            Audit::record('create', 'condominium_onboarding_attachments', $attachmentId, null,
                ['condominium_id' => $condominiumId, 'item_id' => $itemId, 'document_id' => $documentId, 'folder' => $folder, 'shared_with_residents' => $shared]);
        }
        foreach ($this->byItem($condominiumId)[$itemId] ?? [] as $attachment) {
            if ($attachment['id'] === $attachmentId) {
                return $attachment;
            }
        }
        throw new OnboardingItemNotFound($itemId);
    }

    /** Mostra ou esconde o arquivo do anexo no app do morador. */
    public function share(User $user, int $condominiumId, int $itemId, int $attachmentId, bool $shared): void
    {
        $documentId = $this->documentOf($condominiumId, $itemId, $attachmentId);
        ($this->disk ?? new VirtualDisk($this->pdo))->share($user, $documentId, $shared);
    }

    /** Tira o anexo do item; o arquivo continua no Disco Virtual. */
    public function detach(User $user, int $condominiumId, int $itemId, int $attachmentId): void
    {
        $documentId = $this->documentOf($condominiumId, $itemId, $attachmentId);
        $this->pdo->prepare('UPDATE condominium_onboarding_attachments SET deleted_at = NOW(), deleted_by = ? WHERE id = ? AND deleted_at IS NULL')
            ->execute([(int)$user->id, $attachmentId]);
        Audit::record('delete', 'condominium_onboarding_attachments', $attachmentId,
            ['condominium_id' => $condominiumId, 'item_id' => $itemId, 'document_id' => $documentId], null);
    }

    /** @return array{id:int, category:string, code:?string, title:string} */
    private function item(int $condominiumId, int $itemId): array
    {
        $stmt = $this->pdo->prepare('SELECT i.id, i.category, i.title, t.code FROM condominium_onboarding_items i
            LEFT JOIN onboarding_item_templates t ON t.id = i.template_id WHERE i.id = ? AND i.condominium_id = ?');
        $stmt->execute([$itemId, $condominiumId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new OnboardingItemNotFound($itemId);
        }
        return $row;
    }

    private function documentOf(int $condominiumId, int $itemId, int $attachmentId): int
    {
        $stmt = $this->pdo->prepare('SELECT document_id FROM condominium_onboarding_attachments WHERE id = ? AND item_id = ? AND condominium_id = ? AND deleted_at IS NULL');
        $stmt->execute([$attachmentId, $itemId, $condominiumId]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            throw new OnboardingItemNotFound($itemId);
        }
        return (int)$id;
    }

    /** Mesmo arquivo já guardado na pasta do condomínio? Devolve o id para reaproveitar. */
    private function existing(int $condominiumId, string $folder, string $temporary): ?int
    {
        if ($temporary === '' || !is_file($temporary)) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id FROM erp_documents WHERE condominium_id = ? AND folder = ? AND sha256 = ? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$condominiumId, $folder, (string)hash_file('sha256', $temporary)]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    }
}
