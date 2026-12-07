<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DomainException;
use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Antivirus\ScanStatus;
use Source\Services\Erp\Antivirus\UploadScanPolicy;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Support\Audit;
use Source\Support\Storage\DocumentStore;
use Source\Support\Storage\DocumentStores;
use Source\Support\Storage\LocalDocumentStore;

/**
 * Disco Virtual (AP-122, ADR 0047): arquivos do condomínio por pasta.
 *
 * - Guardados fora da pasta pública (storage/private/documents/{condomínio}/{ano}/{aleatório}.{ext}),
 *   com nome gerado pelo sistema: o nome enviado só aparece na listagem e no download.
 * - Tipo conferido pelo conteúdo (finfo), numa lista fechada (PDF, imagens, planilhas e textos do
 *   Office/LibreOffice, CSV, texto e o XML da NF-e), com a extensão batendo com o tipo. No máximo 20 MB.
 * - O mesmo arquivo (sha256) já enviado na mesma pasta do condomínio é recusado.
 * - Download só com permissão e escopo (o controller manda como anexo, com nosniff).
 * - Exclusão lógica, auditada: o arquivo continua guardado.
 * - Quem vê no app do morador (ADR 0782): visible_to com 'all' (todos os moradores) ou a lista de públicos
 *   (sindico, conselho, owner, tenant). NULL = só a equipe. shared_with_residents acompanha (1 quando há público).
 * - Antivírus (ADR 0098): o arquivo passa pela UploadScanPolicy antes de ir para a pasta privada. Com
 *   ERP_AV_MODE=enforce, infectado é recusado (422) e antivírus fora do ar também (503); no modo off
 *   (padrão) entra com scan_status=unscanned.
 */
final class VirtualDisk
{
    public const MAX_BYTES = 20971520; // 20 MB
    public const FOLDERS = ['atas' => 'Atas', 'contratos' => 'Contratos', 'plantas' => 'Plantas', 'prestacao_contas' => 'Prestação de contas', 'notas_fiscais' => 'Notas fiscais', 'comprovantes' => 'Comprovantes', 'documentos' => 'Documentos do condomínio', 'comunicados' => 'Comunicados', 'outros' => 'Outros'];
    /**
     * Pastas da tela (ADR 0782): notas fiscais e comprovantes (anexos dos lançamentos) aparecem dentro de Prestação de
     * contas. As chaves antigas continuam válidas na API e nos anexos dos lançamentos.
     */
    public const SCREEN_FOLDERS = ['atas' => 'Atas', 'contratos' => 'Contratos', 'plantas' => 'Plantas', 'prestacao_contas' => 'Prestação de contas', 'documentos' => 'Documentos do condomínio', 'comunicados' => 'Comunicados', 'outros' => 'Outros'];
    /** Pasta da tela => pastas guardadas que ela reúne. */
    public const FOLDER_GROUPS = ['prestacao_contas' => ['prestacao_contas', 'notas_fiscais', 'comprovantes']];
    /** Quem vê no app do morador (ADR 0782). 'all' vale por todos; vazio = só a equipe. */
    public const AUDIENCES = ['all' => 'Todos os moradores', 'sindico' => 'Síndico', 'conselho' => 'Conselho', 'owner' => 'Proprietários', 'tenant' => 'Inquilinos'];
    /** Cargos do cadastro Síndico e conselho (erp_board_members.role) de cada público. */
    public const SINDICO_ROLES = ['sindico', 'subsindico'];
    public const CONSELHO_ROLES = ['fiscal', 'consultivo', 'suplente'];
    /** tipo (finfo) => extensões aceitas para ele */
    public const ALLOWED = [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
        'application/vnd.oasis.opendocument.text' => ['odt'],
        'application/vnd.oasis.opendocument.spreadsheet' => ['ods'],
        'text/plain' => ['txt', 'csv'],
        'text/csv' => ['csv'],
        // XML da NF-e (ADR 0174): só baixa como anexo (nosniff + CSP sandbox), nunca abre no navegador.
        'text/xml' => ['xml'],
        'application/xml' => ['xml'],
    ];

    private PDO $pdo;
    private CondominiumScope $scope;
    private DocumentStore $store;
    /** Testes e importações locais: aceita arquivo que não veio de upload HTTP. */
    private bool $acceptLocalFiles;
    private ?UploadScanPolicy $scan;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null, ?string $root = null, bool $acceptLocalFiles = false,
        ?UploadScanPolicy $scan = null, ?DocumentStore $store = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
        $this->store = $store ?? ($root !== null ? new LocalDocumentStore($root) : DocumentStores::make('documents', self::defaultRoot()));   // ADR 0370/0374
        $this->acceptLocalFiles = $acceptLocalFiles;
        $this->scan = $scan;
    }

    public static function defaultRoot(): string
    {
        return dirname(__DIR__, 3) . '/storage/private/documents';
    }

    /** Nome enviado, limpo para exibir e para o Content-Disposition (regra pura). */
    public static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = (string)preg_replace('/[\x00-\x1F\x7F"\/\\\\:*?<>|]+/u', '', $name);
        $name = trim((string)preg_replace('/\s+/u', ' ', $name), ' .');
        return mb_substr($name !== '' ? $name : 'arquivo', 0, 160);
    }

    /** Extensão do nome enviado em minúsculas, ou ''. */
    public static function extension(string $name): string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        return preg_match('/^[a-z0-9]{1,5}$/', $ext) ? $ext : '';
    }

    /** O par tipo/extensão é aceito? (regra pura) */
    public static function accepts(string $mime, string $extension): bool
    {
        return in_array($extension, self::ALLOWED[$mime] ?? [], true);
    }

    /** Pasta da tela de uma pasta guardada (regra pura): notas_fiscais e comprovantes => prestacao_contas. */
    public static function screenFolder(string $folder): string
    {
        foreach (self::FOLDER_GROUPS as $screen => $stored) {
            if (in_array($folder, $stored, true)) {
                return $screen;
            }
        }
        return $folder;
    }

    /**
     * Público escolhido (regra pura, ADR 0782): lista ou texto separado por vírgula com chaves de AUDIENCES.
     * 'all' vale por todos; nada escolhido = null (só a equipe). Chave desconhecida = erro.
     */
    public static function normalizeAudience(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        $list = is_string($value) ? explode(',', $value) : (is_array($value) ? $value : null);
        if ($list === null) {
            throw new InvalidArgumentException('Informe quem vê como lista: ' . implode(', ', array_keys(self::AUDIENCES)) . '.');
        }
        $picked = [];
        foreach ($list as $item) {
            $item = is_string($item) ? trim($item) : '';
            if ($item === '') {
                continue;
            }
            if (!isset(self::AUDIENCES[$item])) {
                throw new InvalidArgumentException('Quem vê aceita só: ' . implode(', ', array_keys(self::AUDIENCES)) . '.');
            }
            $picked[$item] = true;
        }
        if ($picked === []) {
            return null;
        }
        if (isset($picked['all'])) {
            return 'all';
        }
        $ordered = array_values(array_filter(array_keys(self::AUDIENCES), static fn (string $a): bool => isset($picked[$a])));
        return implode(',', $ordered);
    }

    /** Lista do público gravado (regra pura); [] = só a equipe. Marcado antes do ADR 0782 sem público = todos. @return list<string> */
    public static function audienceList(?string $visibleTo, bool $shared): array
    {
        if (!$shared) {
            return [];
        }
        return $visibleTo === null || $visibleTo === '' ? ['all'] : explode(',', $visibleTo);
    }

    /**
     * A pessoa vê o arquivo no app? (regra pura, ADR 0782). Vale o vínculo com a unidade (owner, tenant) ou o cargo
     * ativo no cadastro Síndico e conselho. "Todos os moradores" libera qualquer vínculo válido.
     *
     * @param list<string> $roles cargos ativos da pessoa no condomínio
     */
    public static function visibleTo(?string $visibleTo, bool $shared, string $relationship, array $roles): bool
    {
        $list = self::audienceList($visibleTo, $shared);
        if ($list === []) {
            return false;
        }
        if (in_array('all', $list, true) || in_array($relationship, $list, true)) {
            return true;
        }
        return (in_array('sindico', $list, true) && array_intersect($roles, self::SINDICO_ROLES) !== [])
            || (in_array('conselho', $list, true) && array_intersect($roles, self::CONSELHO_ROLES) !== []);
    }

    /**
     * @param array{name?:string, tmp_name?:string, error?:int} $upload item de $_FILES
     * @param array{condominium_id?:mixed, folder?:mixed, title?:mixed, visible_to?:mixed} $input
     */
    public function upload(User $user, array $upload, array $input): array
    {
        $condominium = (int)filter_var($input['condominium_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($condominium <= 0 || !$this->scope->canAccess($user, $condominium)) {
            throw new RegistryNotFound();
        }
        $folder = is_string($input['folder'] ?? null) && isset(self::FOLDERS[$input['folder']]) ? $input['folder'] : null;
        if ($folder === null) {
            throw new InvalidArgumentException('Escolha a pasta: ' . implode(', ', array_keys(self::FOLDERS)) . '.');
        }
        $error = (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new InvalidArgumentException('O arquivo passa do tamanho máximo de 20 MB.');
        }
        $temporary = (string)($upload['tmp_name'] ?? '');
        $fromHttp = $temporary !== '' && is_uploaded_file($temporary);
        if ($error !== UPLOAD_ERR_OK || $temporary === '' || !is_file($temporary) || (!$fromHttp && !$this->acceptLocalFiles)) {
            throw new InvalidArgumentException('Selecione um arquivo.');
        }
        $size = (int)filesize($temporary);
        if ($size < 1 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('O arquivo está vazio ou passa do tamanho máximo de 20 MB.');
        }
        $original = self::cleanName((string)($upload['name'] ?? 'arquivo'));
        $extension = self::extension($original);
        $mime = strtolower((string)(new \finfo(FILEINFO_MIME_TYPE))->file($temporary));
        if (!self::accepts($mime, $extension)) {
            throw new InvalidArgumentException('Tipo de arquivo não aceito. Envie PDF, imagem (JPG, PNG, WebP), DOCX, XLSX, ODT, ODS, CSV, TXT ou XML, com a extensão certa.');
        }
        $audience = self::normalizeAudience($input['visible_to'] ?? null);
        $title = is_string($input['title'] ?? null) ? trim((string)preg_replace('/\s+/u', ' ', $input['title'])) : '';
        $title = mb_substr($title !== '' ? $title : pathinfo($original, PATHINFO_FILENAME), 0, 160);
        $sha = hash_file('sha256', $temporary);
        $dup = $this->pdo->prepare('SELECT id FROM erp_documents WHERE condominium_id = :c AND folder = :f AND sha256 = :h AND deleted_at IS NULL LIMIT 1');
        $dup->execute(['c' => $condominium, 'f' => $folder, 'h' => $sha]);
        if ($dup->fetchColumn()) {
            throw new DomainException('Este arquivo já está nesta pasta do condomínio.');
        }
        // ADR 0098: verifica antes de guardar. Recusa lança exceção, e nada vai para a pasta privada.
        $scanStatus = ($this->scan ??= new UploadScanPolicy())->check($temporary, ['condominium_id' => $condominium, 'sha256' => $sha]);

        $relative = sprintf('%d/%s/%s.%s', $condominium, date('Y'), bin2hex(random_bytes(16)), $extension);
        if (!$this->store->put($relative, $temporary, $fromHttp)) {
            throw new \RuntimeException('Não foi possível guardar o arquivo.');
        }
        try {
            $this->pdo->prepare('INSERT INTO erp_documents (condominium_id, folder, title, original_name, path, mime, size_bytes, sha256, uploaded_by, scan_status, scanned_at, shared_with_residents, visible_to)
                VALUES (:c, :f, :t, :o, :p, :m, :s, :h, :u, :ss, :sa, :sh, :vt)')->execute([
                'c' => $condominium, 'f' => $folder, 't' => $title, 'o' => $original, 'p' => $relative, 'm' => $mime, 's' => $size, 'h' => $sha, 'u' => (int)$user->id,
                'sh' => $audience === null ? 0 : 1, 'vt' => $audience,
                'ss' => $scanStatus, 'sa' => $scanStatus === ScanStatus::UNSCANNED ? null : date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $error) {
            $this->store->delete($relative);   // sem registro, o arquivo recém-copiado não fica órfão
            throw $error;
        }
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_documents', $id, null, ['folder' => $folder, 'title' => $title, 'mime' => $mime, 'size_bytes' => $size, 'sha256' => $sha, 'scan_status' => $scanStatus, 'visible_to' => $audience]);
        return $this->find($user, $id);
    }

    /** @return array{data:list<array>, total:int, page:int, per_page:int, pages:int} */
    public function list(User $user, ?int $condominiumId = null, array $filters = []): array
    {
        $ids = array_map('intval', $this->scope->allowedIds($user));
        if ($condominiumId !== null) {
            $ids = in_array($condominiumId, $ids, true) ? [$condominiumId] : [];
        }
        $perPage = 50;
        $page = max(1, (int)(filter_var($filters['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1));
        if ($ids === []) {
            return ['data' => [], 'total' => 0, 'page' => $page, 'per_page' => $perPage, 'pages' => 0];
        }
        $where = 'd.deleted_at IS NULL AND d.condominium_id IN (' . implode(',', $ids) . ')';
        $params = [];
        if (is_string($filters['folder'] ?? null) && isset(self::FOLDERS[$filters['folder']])) {
            $stored = self::FOLDER_GROUPS[$filters['folder']] ?? [$filters['folder']];
            $marks = [];
            foreach ($stored as $i => $f) {
                $marks[] = ':f' . $i;
                $params['f' . $i] = $f;
            }
            $where .= ' AND d.folder IN (' . implode(', ', $marks) . ')';
        }
        $q = is_string($filters['q'] ?? null) ? trim(mb_substr($filters['q'], 0, 100)) : '';
        if ($q !== '') {
            $where .= ' AND (d.title LIKE :q OR d.original_name LIKE :q2)';
            $params['q'] = $params['q2'] = '%' . addcslashes($q, '%_\\') . '%';
        }
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM erp_documents d WHERE {$where}");
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $offset = ($page - 1) * $perPage;
        $stmt = $this->pdo->prepare("SELECT d.*, c.name AS condominium_name FROM erp_documents d JOIN condominiums c ON c.id = d.condominium_id
            WHERE {$where} ORDER BY d.created_at DESC, d.id DESC LIMIT {$perPage} OFFSET {$offset}");
        $stmt->execute($params);
        return ['data' => array_map(fn (array $r): array => $this->present($r), $stmt->fetchAll(PDO::FETCH_ASSOC)),
            'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => (int)ceil($total / $perPage)];
    }

    /**
     * Quantos arquivos e quantos bytes por pasta da tela (ADR 0782), no condomínio escolhido ou em todo o escopo.
     *
     * @return array{folders: array<string, array{label:string, count:int, bytes:int}>, count:int, bytes:int}
     */
    public function summary(User $user, ?int $condominiumId = null): array
    {
        $folders = [];
        foreach (self::SCREEN_FOLDERS as $key => $label) {
            $folders[$key] = ['label' => $label, 'count' => 0, 'bytes' => 0];
        }
        $out = ['folders' => $folders, 'count' => 0, 'bytes' => 0];
        $ids = array_map('intval', $this->scope->allowedIds($user));
        if ($condominiumId !== null) {
            $ids = in_array($condominiumId, $ids, true) ? [$condominiumId] : [];
        }
        if ($ids === []) {
            return $out;
        }
        $stmt = $this->pdo->query('SELECT folder, COUNT(*) AS n, COALESCE(SUM(size_bytes), 0) AS b FROM erp_documents
            WHERE deleted_at IS NULL AND condominium_id IN (' . implode(',', $ids) . ') GROUP BY folder');
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = self::screenFolder((string)$row['folder']);
            if (!isset($out['folders'][$key])) {
                $key = 'outros';
            }
            $out['folders'][$key]['count'] += (int)$row['n'];
            $out['folders'][$key]['bytes'] += (int)$row['b'];
            $out['count'] += (int)$row['n'];
            $out['bytes'] += (int)$row['b'];
        }
        return $out;
    }

    public function find(User $user, int $documentId): array
    {
        $row = $this->row($user, $documentId);
        $stmt = $this->pdo->prepare('SELECT name FROM condominiums WHERE id = :id');
        $stmt->execute(['id' => $row['condominium_id']]);
        return $this->present($row + ['condominium_name' => (string)$stmt->fetchColumn()]);
    }

    public const BLOCKED_MESSAGE = 'Este arquivo foi bloqueado pelo antivírus e não pode ser baixado.';

    /**
     * Pode baixar? (regra pura, ADR 0160). Arquivo marcado como infectado ou com erro de verificação fica
     * bloqueado. Hoje o modo enforce nem grava esses arquivos, mas uma verificação posterior ou uma marcação
     * manual pode chegar a esses status. clean e unscanned (modo off) seguem liberados.
     */
    public static function downloadable(string $scanStatus): bool
    {
        return !in_array($scanStatus, [ScanStatus::INFECTED, ScanStatus::ERROR], true);
    }

    /**
     * Arquivo para download, conferindo permissão do chamador, escopo e que o caminho não sai da pasta.
     *
     * @return array{path:string, mime:string, name:string, size:int, sha256:string}
     */
    public function file(User $user, int $documentId): array
    {
        $row = $this->row($user, $documentId);
        if (!self::downloadable((string)($row['scan_status'] ?? ScanStatus::UNSCANNED))) {
            throw new DomainException(self::BLOCKED_MESSAGE);   // ADR 0160: o controller responde 403
        }
        $path = $this->absolute((string)$row['path']);
        if ($path === null) {
            throw new RegistryNotFound();
        }
        return ['path' => $path, 'mime' => (string)$row['mime'], 'name' => (string)$row['original_name'], 'size' => (int)$row['size_bytes'], 'sha256' => (string)$row['sha256']];
    }

    /**
     * Liga ou desliga a visibilidade do documento no aplicativo do morador (ADR 0302): ligar = todos os moradores
     * (ADR 0782), desligar = só a equipe.
     */
    public function share(User $user, int $documentId, bool $shared): array
    {
        return $this->setAudience($user, $documentId, $shared ? 'all' : null);
    }

    /** Quem vê o arquivo no app do morador (ADR 0782), com auditoria. $audience: lista ou texto de AUDIENCES; vazio = só a equipe. */
    public function setAudience(User $user, int $documentId, mixed $audience): array
    {
        $row = $this->row($user, $documentId);
        $after = self::normalizeAudience($audience);
        $before = (int)($row['shared_with_residents'] ?? 0) === 1 ? ($row['visible_to'] ?? null ?: 'all') : null;
        if ($before !== $after) {
            $this->pdo->prepare('UPDATE erp_documents SET shared_with_residents = :s, visible_to = :v WHERE id = :id AND deleted_at IS NULL')
                ->execute(['s' => $after === null ? 0 : 1, 'v' => $after, 'id' => $documentId]);
            Audit::record('update', 'erp_documents', $documentId, ['visible_to' => $before], ['visible_to' => $after]);
        }
        return $this->find($user, $documentId);
    }

    /** Cargos ativos da pessoa no cadastro Síndico e conselho do condomínio (mandato em dia). @return list<string> */
    public function boardRoles(int $condominiumId, int $residentId): array
    {
        if ($residentId <= 0) {
            return [];
        }
        $stmt = $this->pdo->prepare("SELECT DISTINCT role FROM erp_board_members WHERE condominium_id = ? AND resident_id = ? AND status = 'active'
            AND deleted_at IS NULL AND (term_ends_on IS NULL OR term_ends_on >= CURDATE())");
        $stmt->execute([$condominiumId, $residentId]);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Documentos liberados para os moradores de um condomínio (ADR 0302): marcados, não excluídos e sem
     * vírus. Quem chama já conferiu o vínculo do morador e a matriz do portal. Com $viewer (vínculo e cargos,
     * ADR 0782), só os que essa pessoa pode ver; sem $viewer, só os de "Todos os moradores".
     *
     * @param array{relationship?:string, roles?:list<string>}|null $viewer
     * @return list<array{id:int, folder:string, folder_label:string, title:string, mime:string, size_bytes:int, uploaded_at:string}>
     */
    public function sharedWithResidents(int $condominiumId, ?array $viewer = null): array
    {
        $stmt = $this->pdo->prepare("SELECT id, folder, title, mime, size_bytes, created_at, scan_status, visible_to FROM erp_documents
            WHERE condominium_id = :c AND shared_with_residents = 1 AND deleted_at IS NULL ORDER BY folder, title, id LIMIT 200");
        $stmt->execute(['c' => $condominiumId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!self::downloadable((string)($row['scan_status'] ?? ScanStatus::UNSCANNED))
                || !self::visibleTo($row['visible_to'] ?? null, true, (string)($viewer['relationship'] ?? ''), $viewer['roles'] ?? [])) {
                continue;
            }
            $screen = self::screenFolder((string)$row['folder']);
            $out[] = ['id' => (int)$row['id'], 'folder' => $screen, 'folder_label' => self::FOLDERS[$screen] ?? (string)$row['folder'],
                'title' => (string)$row['title'], 'mime' => (string)$row['mime'], 'size_bytes' => (int)$row['size_bytes'], 'uploaded_at' => (string)$row['created_at']];
        }
        return $out;
    }

    /**
     * Arquivo liberado para o morador, ou null (não marcado, não liberado para essa pessoa (ADR 0782), de outro
     * condomínio, excluído, bloqueado pelo antivírus).
     *
     * @return array{path:string, mime:string, name:string, size:int}|null
     */
    public function sharedFile(int $documentId, int $condominiumId, ?array $viewer = null): ?array
    {
        $stmt = $this->pdo->prepare('SELECT path, mime, original_name, size_bytes, scan_status, visible_to FROM erp_documents
            WHERE id = :id AND condominium_id = :c AND shared_with_residents = 1 AND deleted_at IS NULL');
        $stmt->execute(['id' => $documentId, 'c' => $condominiumId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !self::downloadable((string)($row['scan_status'] ?? ScanStatus::UNSCANNED))
            || !self::visibleTo($row['visible_to'] ?? null, true, (string)($viewer['relationship'] ?? ''), $viewer['roles'] ?? [])) {
            return null;
        }
        $path = $this->absolute((string)$row['path']);
        return $path === null ? null : ['path' => $path, 'mime' => (string)$row['mime'], 'name' => (string)$row['original_name'], 'size' => (int)$row['size_bytes']];
    }

    public function delete(User $user, int $documentId): void
    {
        $row = $this->row($user, $documentId);
        $this->pdo->prepare('UPDATE erp_documents SET deleted_at = NOW(), deleted_by = :u WHERE id = :id AND deleted_at IS NULL')
            ->execute(['u' => (int)$user->id, 'id' => $documentId]);
        Audit::record('delete', 'erp_documents', $documentId, ['title' => $row['title'], 'folder' => $row['folder']], null);
    }

    /** Caminho absoluto de um arquivo guardado, sem permitir sair da pasta privada. */
    public function absolute(string $relative): ?string
    {
        if (!preg_match('~^\d+/\d{4}/[a-f0-9]{32}\.[a-z0-9]{1,5}$~', $relative)) {
            return null;
        }
        return $this->store->path($relative);
    }

    private function row(User $user, int $documentId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_documents WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute(['id' => $documentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !$this->scope->canAccess($user, (int)$row['condominium_id'])) {
            throw new RegistryNotFound();
        }
        return $row;
    }

    private function present(array $row): array
    {
        return [
            'id' => (int)$row['id'], 'condominium_id' => (int)$row['condominium_id'], 'condominium_name' => $row['condominium_name'] ?? null,
            'folder' => (string)$row['folder'], 'folder_label' => self::FOLDERS[$row['folder']] ?? (string)$row['folder'],
            'title' => (string)$row['title'], 'original_name' => (string)$row['original_name'], 'mime' => (string)$row['mime'],
            'size_bytes' => (int)$row['size_bytes'], 'sha256' => (string)$row['sha256'], 'uploaded_at' => $row['created_at'],
            'scan_status' => (string)($row['scan_status'] ?? ScanStatus::UNSCANNED), 'scanned_at' => $row['scanned_at'] ?? null,
            'shared_with_residents' => (int)($row['shared_with_residents'] ?? 0) === 1,
            'screen_folder' => self::screenFolder((string)$row['folder']),
            'visible_to' => $audience = self::audienceList($row['visible_to'] ?? null, (int)($row['shared_with_residents'] ?? 0) === 1),
            'visible_labels' => array_values(array_map(static fn (string $a): string => self::AUDIENCES[$a] ?? $a, $audience)),
        ];
    }
}
