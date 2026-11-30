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
use Source\Services\Erp\Antivirus\ScanStatus;

/**
 * Anexos do comunicado (ADR 0735, "Anexos" dos prints do Djalma).
 *
 * - O arquivo vai para o Disco Virtual do condomínio do comunicado (VirtualDisk: tipo conferido pelo conteúdo,
 *   antivírus, pasta privada), na pasta "Comunicados". O mesmo arquivo já guardado nessa pasta é reaproveitado.
 * - Até MAX_FILES arquivos de até MAX_BYTES cada (a tela sugere 10 MB, como nos prints).
 * - Comunicado cancelado não recebe nem perde anexo. Tirar o anexo é exclusão lógica: o arquivo fica no Disco Virtual.
 * - Quem baixa: a equipe com escopo no condomínio, ou o morador que vê o comunicado (ResidentPortal).
 * - Tudo auditado.
 */
final class AnnouncementAttachments
{
    public const FOLDER = 'comunicados';
    public const MAX_FILES = 5;
    public const MAX_BYTES = 10485760; // 10 MB

    private PDO $pdo;
    private ?VirtualDisk $disk;

    public function __construct(?PDO $pdo = null, ?VirtualDisk $disk = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->disk = $disk;
    }

    /**
     * Anexos ativos do comunicado, na ordem de envio. Arquivo bloqueado pelo antivírus aparece, mas sem download.
     *
     * @return list<array{id:int, document_id:int, name:string, mime:string, size_bytes:int, downloadable:bool}>
     */
    public function list(int $announcementId): array
    {
        $stmt = $this->pdo->prepare('SELECT a.id, a.document_id, d.original_name, d.mime, d.size_bytes, d.scan_status FROM erp_announcement_attachments a
            JOIN erp_documents d ON d.id = a.document_id
            WHERE a.announcement_id = ? AND a.deleted_at IS NULL AND d.deleted_at IS NULL ORDER BY a.position, a.id');
        $stmt->execute([$announcementId]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'document_id' => (int)$r['document_id'], 'name' => (string)$r['original_name'],
            'mime' => (string)$r['mime'], 'size_bytes' => (int)$r['size_bytes'],
            'downloadable' => VirtualDisk::downloadable((string)($r['scan_status'] ?? ScanStatus::UNSCANNED))], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @param array{name?:string, tmp_name?:string, error?:int, size?:int} $upload item de $_FILES
     * @return array<string, mixed> o anexo criado
     */
    public function attach(User $user, int $announcementId, array $upload, ?Announcements $announcements = null): array
    {
        $row = ($announcements ?? new Announcements($this->pdo))->row($user, $announcementId);
        if ($row['kind'] !== 'general' || $row['status'] !== 'active') {
            throw new DomainException('Só o comunicado ativo recebe anexo.');
        }
        if (count($this->list($announcementId)) >= self::MAX_FILES) {
            throw new InvalidArgumentException(sprintf('O comunicado aceita até %d anexos.', self::MAX_FILES));
        }
        $temporary = (string)($upload['tmp_name'] ?? '');
        $size = $temporary !== '' && is_file($temporary) ? (int)filesize($temporary) : (int)($upload['size'] ?? 0);
        if ((int)($upload['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('O anexo passa de 10 MB. Diminua o arquivo ou divida em partes.');
        }
        $condominium = (int)$row['condominium_id'];
        $documentId = $this->existing($condominium, $temporary);
        if ($documentId === null) {
            $document = ($this->disk ??= new VirtualDisk($this->pdo))->upload($user, $upload,
                ['condominium_id' => $condominium, 'folder' => self::FOLDER, 'title' => 'Comunicado nº ' . $announcementId . ': ' . mb_substr((string)$row['subject'], 0, 120)]);
            $documentId = (int)$document['id'];
        }
        $link = $this->pdo->prepare('SELECT id FROM erp_announcement_attachments WHERE announcement_id = ? AND document_id = ? AND deleted_at IS NULL LIMIT 1');
        $link->execute([$announcementId, $documentId]);
        $id = (int)($link->fetchColumn() ?: 0);
        if ($id === 0) {
            $position = $this->pdo->prepare('SELECT COALESCE(MAX(position), 0) + 1 FROM erp_announcement_attachments WHERE announcement_id = ?');
            $position->execute([$announcementId]);
            $this->pdo->prepare('INSERT INTO erp_announcement_attachments (condominium_id, announcement_id, document_id, position, created_by) VALUES (?, ?, ?, ?, ?)')
                ->execute([$condominium, $announcementId, $documentId, (int)$position->fetchColumn(), (int)$user->id]);
            $id = (int)$this->pdo->lastInsertId();
            Audit::record('create', 'erp_announcement_attachments', $id, null, ['announcement_id' => $announcementId, 'document_id' => $documentId]);
        }
        foreach ($this->list($announcementId) as $attachment) {
            if ($attachment['id'] === $id) {
                return $attachment;
            }
        }
        throw new RegistryNotFound();
    }

    /** Tira o anexo do comunicado; o arquivo continua no Disco Virtual. */
    public function detach(User $user, int $announcementId, int $attachmentId, ?Announcements $announcements = null): void
    {
        $row = ($announcements ?? new Announcements($this->pdo))->row($user, $announcementId);
        if ($row['status'] !== 'active') {
            throw new DomainException('Comunicado cancelado não muda.');
        }
        $documentId = $this->documentOf($announcementId, $attachmentId);
        $this->pdo->prepare('UPDATE erp_announcement_attachments SET deleted_at = NOW(), deleted_by = ? WHERE id = ? AND deleted_at IS NULL')
            ->execute([(int)$user->id, $attachmentId]);
        Audit::record('delete', 'erp_announcement_attachments', $attachmentId, ['announcement_id' => $announcementId, 'document_id' => $documentId], null);
    }

    /**
     * Arquivo do anexo para a equipe (escopo do condomínio conferido pelo comunicado).
     *
     * @return array{path:string, mime:string, name:string, size:int}
     */
    public function file(User $user, int $announcementId, int $attachmentId, ?Announcements $announcements = null): array
    {
        ($announcements ?? new Announcements($this->pdo))->row($user, $announcementId);
        return $this->fileOf($announcementId, $attachmentId);
    }

    /**
     * Arquivo do anexo sem conferir quem pede: quem chama já conferiu (equipe pelo escopo, morador pelo comunicado
     * que ele vê). Bloqueado pelo antivírus ou fora da pasta privada = 404.
     *
     * @return array{path:string, mime:string, name:string, size:int}
     */
    public function fileOf(int $announcementId, int $attachmentId): array
    {
        $stmt = $this->pdo->prepare('SELECT d.path, d.mime, d.original_name, d.size_bytes, d.scan_status FROM erp_announcement_attachments a
            JOIN erp_documents d ON d.id = a.document_id WHERE a.id = ? AND a.announcement_id = ? AND a.deleted_at IS NULL AND d.deleted_at IS NULL');
        $stmt->execute([$attachmentId, $announcementId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !VirtualDisk::downloadable((string)($row['scan_status'] ?? ScanStatus::UNSCANNED))) {
            throw new RegistryNotFound();
        }
        $path = ($this->disk ??= new VirtualDisk($this->pdo))->absolute((string)$row['path']);
        if ($path === null || !is_file($path)) {
            throw new RegistryNotFound();
        }
        return ['path' => $path, 'mime' => (string)$row['mime'], 'name' => (string)$row['original_name'], 'size' => (int)$row['size_bytes']];
    }

    /** Todos os arquivos que podem ser baixados, na ordem, para juntar no PDF. @return list<array{path:string, mime:string, name:string, size:int}> */
    public function files(int $announcementId): array
    {
        $out = [];
        foreach ($this->list($announcementId) as $attachment) {
            if (!$attachment['downloadable']) {
                continue;
            }
            try {
                $out[] = $this->fileOf($announcementId, $attachment['id']);
            } catch (RegistryNotFound) {
                continue;
            }
        }
        return $out;
    }

    private function documentOf(int $announcementId, int $attachmentId): int
    {
        $stmt = $this->pdo->prepare('SELECT document_id FROM erp_announcement_attachments WHERE id = ? AND announcement_id = ? AND deleted_at IS NULL');
        $stmt->execute([$attachmentId, $announcementId]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            throw new RegistryNotFound();
        }
        return (int)$id;
    }

    private function existing(int $condominiumId, string $temporary): ?int
    {
        if ($temporary === '' || !is_file($temporary)) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id FROM erp_documents WHERE condominium_id = ? AND folder = ? AND sha256 = ? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$condominiumId, self::FOLDER, (string)hash_file('sha256', $temporary)]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    }
}
