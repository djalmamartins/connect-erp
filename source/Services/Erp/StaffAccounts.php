<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DomainException;
use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryForbidden;
use Source\Services\PasswordResetService;
use Source\Services\SessionRevocation;
use Source\Support\Access;
use Source\Support\Audit;
use Source\Support\Email;
use Source\Support\MailTemplate;

/**
 * Contas da equipe geridas pelo ERP, sem precisar do Studio (ADR 0691, sobre a ADR 0168):
 *
 * - Criar a conta (nome, e-mail, CPF, celular opcional, papel e condomínios). A senha não é digitada por ninguém: a pessoa
 *   recebe por e-mail um link para criar a própria senha (vale 72 horas; dá para mandar outro).
 * - Mudar dados, papel e condomínios; bloquear e desbloquear tudo de uma vez (encerra as sessões abertas).
 * - Acessos por pessoa, acima do papel: entrar no ERP, no SAC (Help Desk e app Connect SAC), no Talk e em cada parte
 *   do Studio (Visão geral, Conteúdo e Gestão). "Segue o papel", "Liberar" ou "Bloquear"; bloquear sempre vence.
 *   Liberar uma parte do Studio libera também a entrada no Studio.
 *
 * As regras de quem mexe em quem são as do ErpAccess (fail-closed): só em papel de nível menor que o seu, nunca em si
 * mesmo nem em papel protegido (o desenvolvedor mexe em todos); só se libera o que se tem; condomínios só do próprio
 * escopo. Tudo é auditado e limpa o cache de permissões. Morador e imobiliária continuam nos convites e nas
 * imobiliárias (ADR 0090): aqui só os papéis da equipe.
 */
final class StaffAccounts
{
    /** Papéis da equipe que se criam aqui, do maior para o menor. */
    public const ROLES = ['super_admin', 'manager', 'admin_assistant', 'financial', 'operator', 'attendant'];

    /** Acessos por pessoa: permissão => [rótulo, grupo, explicação]. */
    public const SYSTEMS = [
        'erp.access' => ['ERP', 'Sistemas', 'Entrar no ERP. As telas seguem as permissões do ERP.'],
        'support.manage' => ['SAC', 'Sistemas', 'Fila de chamados no Help Desk e no app Connect SAC.'],
        'talk.access' => ['Talk', 'Sistemas', 'Atendimento por WhatsApp no Connect Talk.'],
        'studio.access' => ['Entrar no Studio', 'Studio', 'Abre o Studio. Sozinho não mostra nada: libere as partes abaixo.'],
        'dashboard.view' => ['Dashboard', 'Studio · Visão geral', 'Painel inicial do Studio, com os números do site.'],
        'reports.view' => ['Relatórios', 'Studio · Visão geral', 'Acessos ao site.'],
        'notifications.manage' => ['Notificações', 'Studio · Visão geral', 'Mensagens para a equipe e fila de e-mails.'],
        'pages.manage' => ['Páginas', 'Studio · Conteúdo', 'Páginas do site.'],
        'articles.manage' => ['Artigos', 'Studio · Conteúdo', 'Blog e categorias.'],
        'media.manage' => ['Mídia', 'Studio · Conteúdo', 'Biblioteca de imagens.'],
        'slides.manage' => ['Destaques', 'Studio · Conteúdo', 'Banners da página inicial.'],
        'testimonials.manage' => ['Depoimentos', 'Studio · Conteúdo', 'Depoimentos do site.'],
        'faqs.manage' => ['FAQ', 'Studio · Conteúdo', 'Perguntas frequentes do site.'],
        'proposals.manage' => ['Propostas', 'Studio · Gestão', 'Pedidos de proposta que chegam pelo site.'],
        'users.manage' => ['Usuários do Studio', 'Studio · Gestão', 'A lista antiga de usuários do Studio.'],
        'settings.manage' => ['Configurações', 'Studio · Gestão', 'Site, e-mail, aparência e integrações.'],
    ];

    /** O que o "Bloquear conta" fecha de uma vez (app.access é o app do morador). */
    public const GATES = ['erp.access', 'support.manage', 'talk.access', 'studio.access', 'app.access'];

    public const LINK_TTL = 259200;   // 72 horas para o link de criar a senha da conta nova
    public const MAX_CONDOMINIUMS = 200;

    private PDO $pdo;
    private CondominiumScope $scope;
    private ErpAccess $access;
    private ?bool $phoneColumn = null;
    private ?bool $whatsappColumn = null;
    /** @var ?list<string> */
    private ?array $personal = null;
    /** @var \Closure(int, string, string, string, string): bool */
    private \Closure $sendLink;

    /**
     * @param (callable(int $userId, string $email, string $firstName, string $lastName, string $roleName): bool)|null $sendLink
     *        envio do link de criar senha (substituído nos testes)
     * @param (callable(string, User): bool)|null $can substitui Access::can (testes)
     */
    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null, ?callable $can = null, ?callable $sendLink = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
        $this->access = new ErpAccess($this->pdo, $this->scope, $can);
        $this->sendLink = $sendLink !== null ? \Closure::fromCallable($sendLink) : \Closure::fromCallable([$this, 'mailLink']);
    }

    /** Permissões que a tela de usuários pode liberar ou bloquear por pessoa, além das erp.*. */
    public static function delegable(string $permission): bool
    {
        return isset(self::SYSTEMS[$permission]) || in_array($permission, self::GATES, true);
    }

    /** Parte do Studio (regra pura): liberar ela exige liberar também a entrada no Studio. */
    public static function isStudioPart(string $permission): bool
    {
        return isset(self::SYSTEMS[$permission]) && str_starts_with(self::SYSTEMS[$permission][1], 'Studio ·');
    }

    /** CPF válido (regra pura): 11 dígitos, não repetidos, com os dois dígitos verificadores certos. */
    public static function validCpf(string $cpf): bool
    {
        if (preg_match('/^\d{11}$/', $cpf) !== 1 || preg_match('/^(\d)\1{10}$/', $cpf) === 1) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($i = 0; $i < $t; $i++) {
                $sum += (int)$cpf[$i] * (($t + 1) - $i);
            }
            if ((int)$cpf[$t] !== ((10 * $sum) % 11) % 10) {
                return false;
            }
        }
        return true;
    }

    /**
     * Dados da conta conferidos (regra pura). Nome, sobrenome, e-mail e CPF obrigatórios (CPF com dígito verificador,
     * porque users.document é único); celular opcional, com DDD.
     *
     * "O celular é WhatsApp" (ADR 0710) só vale com celular informado.
     *
     * @return array{first_name:string, last_name:string, email:string, document:string, phone_cell:?string, phone_cell_whatsapp:int}
     */
    public static function profile(array $input): array
    {
        $text = static fn (mixed $v): string => is_string($v) ? trim(strip_tags($v)) : '';
        $first = $text($input['first_name'] ?? null);
        $last = $text($input['last_name'] ?? null);
        if ($first === '' || $last === '' || mb_strlen($first) > 100 || mb_strlen($last) > 100) {
            throw new InvalidArgumentException('Informe o nome e o sobrenome (até 100 letras cada).');
        }
        $email = mb_strtolower($text($input['email'] ?? null));
        if (mb_strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Informe um e-mail válido.');
        }
        // CPF obrigatório: users.document é chave única no banco e o login por CPF também usa ele.
        $document = preg_replace('/\D/', '', $text($input['document'] ?? null)) ?? '';
        if (!self::validCpf($document)) {
            throw new InvalidArgumentException($document === '' ? 'Informe o CPF da pessoa.' : 'O CPF informado não é válido.');
        }
        $phone = preg_replace('/\D/', '', $text($input['phone_cell'] ?? null)) ?? '';
        if ($phone !== '' && preg_match('/^\d{10,11}$/', $phone) !== 1) {
            throw new InvalidArgumentException('Informe o celular com DDD (10 ou 11 dígitos).');
        }
        $whatsapp = filter_var($input['phone_cell_whatsapp'] ?? false, FILTER_VALIDATE_BOOL);
        if ($whatsapp && $phone === '') {
            throw new InvalidArgumentException('Informe o celular que é WhatsApp.');
        }
        return ['first_name' => $first, 'last_name' => $last, 'email' => $email, 'document' => $document, 'phone_cell' => $phone !== '' ? $phone : null,
            'phone_cell_whatsapp' => $whatsapp ? 1 : 0];
    }

    /** Gêneros aceitos no cadastro (os mesmos do Studio). */
    public const GENRES = ['uninformed' => 'Não informado', 'female' => 'Feminino', 'male' => 'Masculino', 'other' => 'Outro'];

    /**
     * Nascimento e gênero (ADR 0730, regra pura), opcionais como no Studio. Data em AAAA-MM-DD, entre 1900 e hoje.
     *
     * @return array{datebirth:?string, genre:string}
     */
    public static function personal(array $input, ?string $today = null): array
    {
        $date = is_string($input['datebirth'] ?? null) ? trim($input['datebirth']) : '';
        if ($date !== '') {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                throw new InvalidArgumentException('Informe a data de nascimento no formato dd/mm/aaaa.');
            }
            if ($date < '1900-01-01' || $date > ($today ?? date('Y-m-d'))) {
                throw new InvalidArgumentException('A data de nascimento precisa estar entre 1900 e hoje.');
            }
        }
        $genre = is_string($input['genre'] ?? null) ? $input['genre'] : 'uninformed';
        return ['datebirth' => $date !== '' ? $date : null, 'genre' => isset(self::GENRES[$genre]) ? $genre : 'uninformed'];
    }

    /**
     * Endereço principal (ADR 0730, regra pura): as mesmas regras do Studio. CEP com 8 dígitos, UF com 2 letras, rua,
     * número, bairro e cidade obrigatórios.
     *
     * @return array{description:string, code:string, street:string, number:string, complement:string, district:string, city:string, state:string}
     */
    public static function address(array $input): array
    {
        $text = static fn (string $k, int $max): string => mb_substr(is_string($input[$k] ?? null) ? trim(strip_tags($input[$k])) : '', 0, $max);
        $row = [
            'description' => $text('description', 255) !== '' ? $text('description', 255) : 'Endereço principal',
            'code' => preg_replace('/\D/', '', $text('code', 20)) ?? '',
            'street' => $text('street', 255), 'number' => $text('number', 255), 'complement' => $text('complement', 255),
            'district' => $text('district', 255), 'city' => $text('city', 255), 'state' => mb_strtoupper($text('state', 2)),
        ];
        if (strlen($row['code']) !== 8) {
            throw new InvalidArgumentException('Informe o CEP com 8 números.');
        }
        if (preg_match('/^[A-Z]{2}$/', $row['state']) !== 1) {
            throw new InvalidArgumentException('Informe a UF com 2 letras (ex.: MG).');
        }
        foreach (['street' => 'a rua', 'number' => 'o número', 'district' => 'o bairro', 'city' => 'a cidade'] as $k => $label) {
            if ($row[$k] === '') {
                throw new InvalidArgumentException('Informe ' . $label . '.');
            }
        }
        return $row;
    }

    /** Nível legado de users.level para o papel (o mesmo do Studio e da migration 20261127_2030). */
    public static function legacyLevel(string $role): int
    {
        return in_array($role, ['developer', 'super_admin'], true) ? 10 : (in_array($role, ['manager', 'admin_assistant', 'financial', 'operator', 'attendant'], true) ? 2 : 1);
    }

    /** Papéis da equipe que quem administra pode dar (a lista do formulário). @return list<array{slug:string, name:string, description:string}> */
    public function roles(User $admin): array
    {
        $actor = $this->roleOf((int)$admin->id);
        $in = "'" . implode("','", self::ROLES) . "'";
        $rows = $this->pdo->query("SELECT slug, name, level, description FROM access_roles WHERE slug IN ({$in}) ORDER BY level DESC")->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            if (ErpAccess::canManage($actor, ['slug' => (string)$r['slug'], 'level' => (int)$r['level']], false)) {
                $out[] = ['slug' => (string)$r['slug'], 'name' => (string)$r['name'], 'description' => (string)($r['description'] ?? '')];
            }
        }
        return $out;
    }

    /**
     * Cria a conta da equipe com papel e condomínios e manda o link para a pessoa criar a senha.
     *
     * @return array{user_id:int, role:string, condominiums:list<int>, link_sent:bool}
     */
    public function create(User $admin, array $input): array
    {
        $profile = self::profile($input);
        $role = $this->assignableRole($admin, $input['role'] ?? null);
        $ids = $this->condominiumIds($admin, $input['condominium_ids'] ?? []);
        // Instalação nova, ainda sem condomínio: o Admin global cria a equipe e marca os condomínios depois (ADR 0817).
        $noCondominiumYet = $this->scope->hasGlobalAccess($admin) && array_filter(array_map('intval', $this->scope->allowedIds($admin))) === [];
        if ($ids === [] && $role['slug'] !== 'super_admin' && !$noCondominiumYet) {
            throw new InvalidArgumentException('Marque pelo menos um condomínio. Só o Administrador global vê todos sem marcar.');
        }
        $this->assertUnique($profile, null);
        // A conta nasce inativa e fica ativa quando a pessoa cria a senha pelo link de boas-vindas (ADR 0824).
        $this->pdo->beginTransaction();
        try {
            $phone = $this->hasPhone();
            $whatsapp = $this->hasWhatsapp();
            $this->pdo->prepare("INSERT INTO users (first_name, last_name, email, document, password, level, status" . ($phone ? ', phone_cell' : '') . ($whatsapp ? ', phone_cell_whatsapp' : '') . ")
                VALUES (:f, :l, :e, :d, :p, :lv, 'registered'" . ($phone ? ', :ph' : '') . ($whatsapp ? ', :wa' : '') . ")")->execute(['f' => $profile['first_name'], 'l' => $profile['last_name'],
                'e' => $profile['email'], 'd' => $profile['document'], 'p' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
                'lv' => self::legacyLevel($role['slug'])] + ($phone ? ['ph' => $profile['phone_cell']] : []) + ($whatsapp ? ['wa' => $profile['phone_cell_whatsapp']] : []));
            $userId = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id, assigned_by) VALUES (:u, :r, :by)')
                ->execute(['u' => $userId, 'r' => $role['id'], 'by' => (int)$admin->id]);
            $insert = $this->pdo->prepare('INSERT INTO user_condominium_access (user_id, condominium_id, granted_by) VALUES (:u, :c, :by)');
            foreach ($ids as $id) {
                $insert->execute(['u' => $userId, 'c' => $id, 'by' => (int)$admin->id]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        Audit::record('create', 'users', $userId, null, ['origin' => 'erp_users', 'role' => $role['slug'], 'condominiums' => implode(',', $ids)]);
        Access::clear($userId);
        $sent = ($this->sendLink)($userId, $profile['email'], $profile['first_name'], $profile['last_name'], $role['name']);
        return ['user_id' => $userId, 'role' => $role['slug'], 'condominiums' => $ids, 'link_sent' => $sent];
    }

    /** Ficha da conta para a tela: dados, papel, condomínios do escopo, acessos por pessoa e se está bloqueada. */
    public function detail(User $admin, int $userId): array
    {
        $this->assertVisible($admin, $userId);
        $stmt = $this->pdo->prepare('SELECT id, first_name, last_name, email, document' . ($this->hasPhone() ? ', phone_cell' : '') . ($this->hasWhatsapp() ? ', phone_cell_whatsapp' : '') . ' FROM users WHERE id = :u');
        $stmt->execute(['u' => $userId]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);
        $role = $this->roleOf($userId);
        $condos = $this->pdo->prepare('SELECT condominium_id FROM user_condominium_access WHERE user_id = :u ORDER BY condominium_id');
        $condos->execute(['u' => $userId]);
        $extra = $this->personalColumns();
        $more = [];
        if ($extra !== []) {
            $stmt = $this->pdo->prepare('SELECT ' . implode(', ', $extra) . ' FROM users WHERE id = :u');
            $stmt->execute(['u' => $userId]);
            $more = (array)$stmt->fetch(PDO::FETCH_ASSOC);
        }
        return [
            'id' => $userId, 'first_name' => (string)$u['first_name'], 'last_name' => (string)$u['last_name'], 'email' => (string)$u['email'],
            'datebirth' => isset($more['datebirth']) && $more['datebirth'] !== null ? substr((string)$more['datebirth'], 0, 10) : '',
            'genre' => isset(self::GENRES[(string)($more['genre'] ?? '')]) ? (string)$more['genre'] : 'uninformed',
            'since' => isset($more['created_at']) ? substr((string)$more['created_at'], 0, 10) : '',
            'photo' => \Source\Support\Avatar::url($userId),
            'address' => $this->addressOf($userId),
            'document' => (string)$u['document'], 'phone_cell' => (string)($u['phone_cell'] ?? ''), 'phone_cell_whatsapp' => (bool)($u['phone_cell_whatsapp'] ?? false),
            'role' => $role['slug'], 'role_name' => $this->roleName($role['slug']),
            // Quem acessa todos os condomínios (Admin global) vê os dados de quem não pode editar, sem editar (ADR 0818).
            'show_personal' => $this->scope->hasGlobalAccess($admin),
            'welcome' => ErpAccess::canWelcome($this->roleOf((int)$admin->id), $role, $userId === (int)$admin->id, $this->scope->hasGlobalAccess($admin)),
            'manageable' => ErpAccess::canManage($this->roleOf((int)$admin->id), $role, $userId === (int)$admin->id),
            'condominiums' => array_map('intval', $condos->fetchAll(PDO::FETCH_COLUMN)),
            'access' => $this->accessRows($userId, $role['slug']),
            'blocked' => $this->blocked($userId),
        ];
    }

    /** Muda nome, e-mail, CPF, celular e papel. @return array{user_id:int, changed:bool} */
    public function update(User $admin, int $userId, array $input): array
    {
        $this->assertManageable($admin, $userId);
        $profile = self::profile($input);
        $sentPersonal = array_key_exists('datebirth', $input) || array_key_exists('genre', $input);
        $personal = $sentPersonal ? self::personal($input) : null;   // confere antes de gravar qualquer coisa
        $this->assertUnique($profile, $userId);
        $role = $this->assignableRole($admin, $input['role'] ?? null);
        $phone = $this->hasPhone();
        $whatsapp = $this->hasWhatsapp();
        if (!$phone) {
            $profile['phone_cell'] = null;   // banco sem a coluna do celular: o campo é ignorado
        }
        if (!$whatsapp) {
            $profile['phone_cell_whatsapp'] = 0;
        }
        $stmt = $this->pdo->prepare('SELECT first_name, last_name, email, document' . ($phone ? ', phone_cell' : '') . ($whatsapp ? ', phone_cell_whatsapp' : '') . ' FROM users WHERE id = :u');
        $stmt->execute(['u' => $userId]);
        $before = $stmt->fetch(PDO::FETCH_ASSOC) + ['phone_cell' => null, 'phone_cell_whatsapp' => 0];
        $oldRole = $this->roleOf($userId)['slug'];
        $this->pdo->prepare('UPDATE users SET first_name = :f, last_name = :l, email = :e, document = :d, level = :lv' . ($phone ? ', phone_cell = :ph' : '') . ($whatsapp ? ', phone_cell_whatsapp = :wa' : '') . ' WHERE id = :u')
            ->execute(['f' => $profile['first_name'], 'l' => $profile['last_name'], 'e' => $profile['email'], 'd' => $profile['document'],
                'lv' => self::legacyLevel($role['slug']), 'u' => $userId] + ($phone ? ['ph' => $profile['phone_cell']] : []) + ($whatsapp ? ['wa' => $profile['phone_cell_whatsapp']] : []));
        if ($oldRole !== $role['slug']) {
            $this->pdo->prepare('DELETE FROM access_user_roles WHERE user_id = :u')->execute(['u' => $userId]);
            $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id, assigned_by) VALUES (:u, :r, :by)')
                ->execute(['u' => $userId, 'r' => $role['id'], 'by' => (int)$admin->id]);
        }
        // ADR 0730: nascimento e gênero só mudam quando vêm no pedido (clientes antigos da API não mandam).
        $personalCols = array_values(array_intersect($this->personalColumns(), ['datebirth', 'genre']));
        if ($personalCols !== [] && $personal !== null) {
            $prev = $this->pdo->prepare('SELECT ' . implode(', ', $personalCols) . ' FROM users WHERE id = :u');
            $prev->execute(['u' => $userId]);
            $before += (array)$prev->fetch(PDO::FETCH_ASSOC);
            $sets = [];
            $params = ['u' => $userId];
            foreach ($personalCols as $col) {
                $sets[] = $col . ' = :' . $col;
                $params[$col] = $personal[$col];
                $profile[$col] = $personal[$col];
            }
            $this->pdo->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = :u')->execute($params);
        }
        $after = $profile + ['role' => $role['slug']];
        $old = array_map(static fn (mixed $v): string => (string)$v, (array)$before) + ['role' => (string)$oldRole];
        $changed = array_filter($after, static fn (mixed $v, string $k): bool => (string)$v !== ($old[$k] ?? ''), ARRAY_FILTER_USE_BOTH);
        if ($changed !== []) {
            Audit::record('update', 'users', $userId, array_intersect_key($old, $changed), array_map('strval', $changed) + ['origin' => 'erp_users']);
        }
        Access::clear($userId);
        return ['user_id' => $userId, 'changed' => $changed !== []];
    }

    /**
     * Condomínios da pessoa dentro do escopo de quem administra: marcados entram, desmarcados saem. Condomínio fora do
     * escopo de quem administra não é tocado.
     *
     * @return array{user_id:int, granted:list<int>, revoked:list<int>}
     */
    public function setCondominiums(User $admin, int $userId, mixed $condominiumIds): array
    {
        $this->assertManageable($admin, $userId);
        $wanted = $this->condominiumIds($admin, $condominiumIds);
        $scope = array_values(array_filter(array_map('intval', $this->scope->allowedIds($admin)), static fn (int $id): bool => $id > 0));
        $stmt = $this->pdo->prepare('SELECT condominium_id FROM user_condominium_access WHERE user_id = :u');
        $stmt->execute(['u' => $userId]);
        $current = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $grant = array_values(array_diff($wanted, $current));
        $revoke = array_values(array_intersect(array_diff($current, $wanted), $scope));
        $insert = $this->pdo->prepare('INSERT INTO user_condominium_access (user_id, condominium_id, granted_by) VALUES (:u, :c, :by)');
        $delete = $this->pdo->prepare('DELETE FROM user_condominium_access WHERE user_id = :u AND condominium_id = :c');
        foreach ($grant as $id) {
            $insert->execute(['u' => $userId, 'c' => $id, 'by' => (int)$admin->id]);
            Audit::record('create', 'user_condominium_access', $userId, null, ['condominium_id' => $id, 'origin' => 'erp_users']);
        }
        foreach ($revoke as $id) {
            $delete->execute(['u' => $userId, 'c' => $id]);
            Audit::record('delete', 'user_condominium_access', $userId, ['condominium_id' => $id, 'origin' => 'erp_users'], null);
        }
        Access::clear($userId);
        sort($grant);
        sort($revoke);
        return ['user_id' => $userId, 'granted' => $grant, 'revoked' => $revoke];
    }

    /**
     * Acesso por pessoa a um sistema ou parte do Studio (allow, deny ou inherit). Liberar uma parte do Studio libera
     * também a entrada no Studio, se ela ainda não valia.
     *
     * @return array{user_id:int, permission:string, effect:string, changed:bool, also:list<string>}
     */
    public function setAccess(User $admin, int $userId, mixed $permission, mixed $effect): array
    {
        if (!is_string($permission) || !isset(self::SYSTEMS[$permission])) {
            throw new InvalidArgumentException('Escolha um dos acessos da lista.');
        }
        $result = $this->access->setUserPermission($admin, $userId, $permission, $effect);
        $also = [];
        if ($effect === 'allow' && self::isStudioPart($permission) && !$this->effective($userId, 'studio.access')) {
            $this->access->setUserPermission($admin, $userId, 'studio.access', 'allow');
            $also[] = 'studio.access';
        }
        return $result + ['also' => $also];
    }

    /** Bloqueia a conta inteira: fecha ERP, SAC, Talk, Studio e app e encerra as sessões abertas. */
    /**
     * Endereço principal da pessoa (ADR 0730, o mesmo app_address do Studio): cria ou troca.
     *
     * @return array{user_id:int, changed:bool}
     */
    public function setAddress(User $admin, int $userId, array $input): array
    {
        $this->assertManageable($admin, $userId);
        $row = self::address($input);
        $before = $this->addressOf($userId);
        if ($before === null) {
            $this->pdo->prepare('INSERT INTO app_address (users_id, description, code, street, number, complement, district, city, state, status)
                VALUES (:u, :description, :code, :street, :number, :complement, :district, :city, :state, \'main\')')->execute(['u' => $userId] + $row);
        } else {
            $this->pdo->prepare('UPDATE app_address SET description = :description, code = :code, street = :street, number = :number,
                complement = :complement, district = :district, city = :city, state = :state WHERE id = :id')->execute(['id' => $before['id']] + $row);
        }
        $old = $before === null ? [] : array_diff_key($before, ['id' => true]);
        $changed = array_filter($row, static fn (string $v, string $k): bool => $v !== (string)($old[$k] ?? ''), ARRAY_FILTER_USE_BOTH);
        if ($changed !== []) {
            Audit::record('update', 'app_address', $userId, array_intersect_key($old, $changed), $changed + ['origin' => 'erp_users']);
        }
        return ['user_id' => $userId, 'changed' => $changed !== []];
    }

    /**
     * Foto da pessoa pela ficha do ERP (ADR 0730): troca (com arquivo) ou remove (sem arquivo), pelo ProfilePhoto.
     *
     * @param ?array<string, mixed> $file item de $_FILES; null remove a foto
     * @return array{user_id:int, photo:?string}
     */
    public function setPhoto(User $admin, int $userId, ?array $file): array
    {
        $this->assertManageable($admin, $userId);
        $target = (new User())->findById($userId);
        if (!$target instanceof User) {
            throw new CondominiumAccessDenied(0);
        }
        if ($file === null) {
            \Source\Services\ProfilePhoto::remove($target, 'erp_users');
        } else {
            \Source\Services\ProfilePhoto::replace($target, $file, 'erp_users');
        }
        return ['user_id' => $userId, 'photo' => \Source\Support\Avatar::url($userId)];
    }

    public function block(User $admin, int $userId): array
    {
        $this->assertManageable($admin, $userId);
        foreach (self::GATES as $gate) {
            $this->access->setUserPermission($admin, $userId, $gate, 'deny');
        }
        (new SessionRevocation($this->pdo))->revokeAll($userId);
        Audit::record('update', 'users', $userId, ['blocked' => '0'], ['blocked' => '1', 'origin' => 'erp_users']);
        return ['user_id' => $userId, 'blocked' => true];
    }

    /** Desbloqueia: tira os bloqueios das entradas; tudo volta a seguir o papel e as outras exceções (e o Studio, se havia partes liberadas). */
    public function unblock(User $admin, int $userId): array
    {
        $this->assertManageable($admin, $userId);
        $overrides = $this->overrides($userId);
        // Quem tinha partes do Studio liberadas volta a entrar no Studio; o resto volta a seguir o papel.
        $studioParts = array_filter(array_keys(self::SYSTEMS), static fn (string $slug): bool => self::isStudioPart($slug) && ($overrides[$slug] ?? null) === 'allow');
        foreach (self::GATES as $gate) {
            $this->access->setUserPermission($admin, $userId, $gate, $gate === 'studio.access' && $studioParts !== [] ? 'allow' : 'inherit');
        }
        Audit::record('update', 'users', $userId, ['blocked' => '1'], ['blocked' => '0', 'origin' => 'erp_users']);
        return ['user_id' => $userId, 'blocked' => false];
    }

    /** Manda de novo o link para a pessoa criar ou trocar a senha. */
    public function passwordLink(User $admin, int $userId): array
    {
        $this->assertWelcome($admin, $userId);
        $stmt = $this->pdo->prepare('SELECT u.email, u.first_name, u.last_name, r.name FROM users u LEFT JOIN access_user_roles ur ON ur.user_id = u.id
            LEFT JOIN access_roles r ON r.id = ur.role_id WHERE u.id = :u');
        $stmt->execute(['u' => $userId]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);
        $sent = ($this->sendLink)($userId, (string)$u['email'], (string)$u['first_name'], (string)$u['last_name'], (string)($u['name'] ?? ''));
        Audit::record('update', 'user_password_resets', $userId, null, ['origin' => 'erp_users', 'sent' => $sent ? '1' : '0']);
        if (!$sent) {
            throw new DomainException('O e-mail não saiu. Confira o envio de e-mail em Studio › Configurações › E-mail e tente de novo.');
        }
        return ['user_id' => $userId, 'link_sent' => $sent];
    }

    /**
     * Boas-vindas da equipe pelo WhatsApp (ADR 0710): gera o link de criar a senha (72 horas, o mesmo do e-mail) e devolve
     * o endereço wa.me com o texto pronto. Nada é enviado pelo servidor: abre o WhatsApp de quem clicou, que aperta enviar.
     * Precisa do celular marcado como WhatsApp. O link não vai para a auditoria.
     *
     * @return array{user_id:int, whatsapp_url:string, phone:string}
     */
    public function whatsappLink(User $admin, int $userId): array
    {
        $this->assertWelcome($admin, $userId);
        if (!$this->hasWhatsapp()) {
            throw new DomainException('Atualize o banco (migration 20261129_1600) para marcar o celular como WhatsApp.');
        }
        $stmt = $this->pdo->prepare('SELECT u.first_name, u.phone_cell, u.phone_cell_whatsapp, r.name FROM users u LEFT JOIN access_user_roles ur ON ur.user_id = u.id
            LEFT JOIN access_roles r ON r.id = ur.role_id WHERE u.id = :u');
        $stmt->execute(['u' => $userId]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);
        $number = WhatsappLink::number((string)($u['phone_cell'] ?? ''));
        if ((int)($u['phone_cell_whatsapp'] ?? 0) !== 1 || $number === null) {
            throw new InvalidArgumentException('Cadastre o celular da pessoa e marque "É WhatsApp" nos dados da ficha.');
        }
        $token = (new PasswordResetService($this->pdo))->issue($userId, $_SERVER['REMOTE_ADDR'] ?? null, null, self::LINK_TTL, true);
        $text = WhatsappLink::staffText((string)$u['first_name'], (string)($u['name'] ?? ''), url("/forget/{$token}"), intdiv(self::LINK_TTL, 3600));
        Audit::record('update', 'user_password_resets', $userId, null, ['origin' => 'erp_users', 'channel' => 'whatsapp']);
        return ['user_id' => $userId, 'whatsapp_url' => WhatsappLink::url($number, $text), 'phone' => WhatsappLink::mask($number)];
    }

    /** Colunas de nascimento, gênero e data de criação que o banco tem (o esquema do lab tem as três). @return list<string> */
    private function personalColumns(): array
    {
        if ($this->personal === null) {
            $stmt = $this->pdo->query('SELECT * FROM users LIMIT 0');
            $names = [];
            for ($i = 0; $i < $stmt->columnCount(); $i++) {
                $names[] = (string)($stmt->getColumnMeta($i)['name'] ?? '');
            }
            $this->personal = array_values(array_intersect(['datebirth', 'genre', 'created_at'], $names));
        }
        return $this->personal;
    }

    /** Endereço principal da pessoa no app_address, ou null. @return ?array<string, string> */
    private function addressOf(int $userId): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT id, description, code, street, number, complement, district, city, state FROM app_address
                WHERE users_id = :u ORDER BY (status = \'main\') DESC, id LIMIT 1');
            $stmt->execute(['u' => $userId]);
        } catch (\PDOException) {
            return null;   // banco sem a tabela de endereços
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : array_map(static fn (mixed $v): string => (string)$v, $row);
    }

    /** O banco tem users.phone_cell? (o esquema do lab tem; instalações mais novas, não). */
    private function hasPhone(): bool
    {
        if ($this->phoneColumn === null) {
            $stmt = $this->pdo->query('SELECT * FROM users LIMIT 0');
            $names = [];
            for ($i = 0; $i < $stmt->columnCount(); $i++) {
                $names[] = (string)($stmt->getColumnMeta($i)['name'] ?? '');
            }
            $this->phoneColumn = in_array('phone_cell', $names, true);
            $this->whatsappColumn = $this->phoneColumn && in_array('phone_cell_whatsapp', $names, true);
        }
        return $this->phoneColumn;
    }

    /** O banco tem users.phone_cell_whatsapp (migration 20261129_1600, ADR 0710)? */
    private function hasWhatsapp(): bool
    {
        $this->hasPhone();
        return (bool)$this->whatsappColumn;
    }

    /** @return list<array{slug:string, name:string, group:string, description:string, role:bool, override:?string, effective:bool}> */
    private function accessRows(int $userId, ?string $roleSlug): array
    {
        $slugs = array_keys(self::SYSTEMS);
        $in = "'" . implode("','", $slugs) . "'";
        $role = [];
        $stmt = $this->pdo->prepare("SELECT p.slug FROM access_user_roles ur JOIN access_role_permissions rp ON rp.role_id = ur.role_id
            JOIN access_permissions p ON p.id = rp.permission_id WHERE ur.user_id = :u AND p.slug IN ({$in})");
        $stmt->execute(['u' => $userId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $slug) {
            $role[(string)$slug] = true;
        }
        $overrides = $this->overrides($userId);
        $registered = $this->pdo->query("SELECT slug FROM access_permissions WHERE slug IN ({$in})")->fetchAll(PDO::FETCH_COLUMN);
        $rows = [];
        foreach (self::SYSTEMS as $slug => [$name, $group, $description]) {
            if (!in_array($slug, $registered, true)) {
                continue;
            }
            $override = $overrides[$slug] ?? null;
            $rows[] = ['slug' => $slug, 'name' => $name, 'group' => $group, 'description' => $description, 'role' => isset($role[$slug]),
                'override' => $override, 'effective' => $roleSlug === 'developer' || ErpAccess::effective($roleSlug !== null, isset($role[$slug]), $override)];
        }
        return $rows;
    }

    /** @return array<string, string> */
    private function overrides(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT p.slug, o.effect FROM access_user_overrides o JOIN access_permissions p ON p.id = o.permission_id WHERE o.user_id = :u');
        $stmt->execute(['u' => $userId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $out[(string)$o['slug']] = (string)$o['effect'];
        }
        return $out;
    }

    private function effective(int $userId, string $permission): bool
    {
        $role = $this->roleOf($userId)['slug'];
        $stmt = $this->pdo->prepare('SELECT 1 FROM access_user_roles ur JOIN access_role_permissions rp ON rp.role_id = ur.role_id
            JOIN access_permissions p ON p.id = rp.permission_id WHERE ur.user_id = :u AND p.slug = :p');
        $stmt->execute(['u' => $userId, 'p' => $permission]);
        return $role === 'developer' || ErpAccess::effective($role !== null, $stmt->fetchColumn() !== false, $this->overrides($userId)[$permission] ?? null);
    }

    /** Bloqueada = as entradas da equipe (ERP, SAC, Talk e Studio) todas com exceção "Bloquear". */
    private function blocked(int $userId): bool
    {
        $overrides = $this->overrides($userId);
        foreach (['erp.access', 'support.manage', 'talk.access', 'studio.access'] as $gate) {
            if (($overrides[$gate] ?? null) !== 'deny') {
                return false;
            }
        }
        return true;
    }

    /** @return array{id:int, slug:string, name:string} */
    private function assignableRole(User $admin, mixed $slug): array
    {
        if (!is_string($slug) || !in_array($slug, self::ROLES, true)) {
            throw new InvalidArgumentException('Escolha o papel da pessoa.');
        }
        $stmt = $this->pdo->prepare('SELECT id, slug, name, level FROM access_roles WHERE slug = :s');
        $stmt->execute(['s' => $slug]);
        $role = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($role === false) {
            throw new InvalidArgumentException('Papel não cadastrado. Aplique as migrations.');
        }
        if (!ErpAccess::canManage($this->roleOf((int)$admin->id), ['slug' => (string)$role['slug'], 'level' => (int)$role['level']], false)) {
            throw new RegistryForbidden();   // não se dá papel igual ou acima do seu
        }
        return ['id' => (int)$role['id'], 'slug' => (string)$role['slug'], 'name' => (string)$role['name']];
    }

    /** @return list<int> condomínios pedidos, todos do escopo de quem administra (fora = 404 antes de gravar) */
    private function condominiumIds(User $admin, mixed $values): array
    {
        if (!is_array($values)) {
            throw new InvalidArgumentException('Lista de condomínios inválida.');
        }
        $ids = array_values(array_unique(array_filter(array_map(static fn (mixed $v): int => (int)filter_var($v, FILTER_VALIDATE_INT), $values), static fn (int $v): bool => $v > 0)));
        if (count($ids) > self::MAX_CONDOMINIUMS) {
            throw new InvalidArgumentException('Escolha até ' . self::MAX_CONDOMINIUMS . ' condomínios.');
        }
        foreach ($ids as $id) {
            $this->scope->assertAccess($admin, $id);
        }
        sort($ids);
        return $ids;
    }

    /** @param array{email:string, document:string} $profile */
    private function assertUnique(array $profile, ?int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE LOWER(email) = :e AND id <> :u');
        $stmt->execute(['e' => $profile['email'], 'u' => $userId ?? 0]);
        if ($stmt->fetchColumn() !== false) {
            throw new InvalidArgumentException('Já existe uma conta com este e-mail. Procure a pessoa na lista.');
        }
        $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE document = :d AND id <> :u');
        $stmt->execute(['d' => $profile['document'], 'u' => $userId ?? 0]);
        if ($stmt->fetchColumn() !== false) {
            throw new InvalidArgumentException('Já existe uma conta com este CPF.');
        }
    }

    /**
     * Quem administra enxerga a pessoa? Quem acessa todos os condomínios vê toda a equipe (inclusive sem condomínio);
     * os demais, só quem tem condomínio do escopo. Fora = 404.
     */
    private function assertVisible(User $admin, int $userId): void
    {
        $exists = $this->pdo->prepare('SELECT 1 FROM users WHERE id = :u');
        $exists->execute(['u' => $userId]);
        if ($exists->fetchColumn() === false) {
            throw new CondominiumAccessDenied(0);
        }
        if ($this->scope->hasGlobalAccess($admin)) {
            return;
        }
        $ids = array_map('intval', $this->scope->allowedIds($admin));
        if ($ids !== []) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM user_condominium_access WHERE user_id = :u AND condominium_id IN (' . implode(',', $ids) . ')');
            $stmt->execute(['u' => $userId]);
            if ($stmt->fetchColumn() !== false) {
                return;
            }
        }
        throw new CondominiumAccessDenied(0);
    }

    private function assertWelcome(User $admin, int $userId): void
    {
        $this->assertVisible($admin, $userId);
        if (!ErpAccess::canWelcome($this->roleOf((int)$admin->id), $this->roleOf($userId), $userId === (int)$admin->id, $this->scope->hasGlobalAccess($admin))) {
            throw new RegistryForbidden();
        }
    }

    private function assertManageable(User $admin, int $userId): void
    {
        $this->assertVisible($admin, $userId);
        if (!ErpAccess::canManage($this->roleOf((int)$admin->id), $this->roleOf($userId), $userId === (int)$admin->id)) {
            throw new RegistryForbidden();
        }
    }

    private function roleName(?string $slug): string
    {
        if ($slug === null) {
            return '';
        }
        $stmt = $this->pdo->prepare('SELECT name FROM access_roles WHERE slug = :s');
        $stmt->execute(['s' => $slug]);
        return (string)($stmt->fetchColumn() ?: '');
    }

    /** @return array{slug:?string, level:int} */
    private function roleOf(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT r.slug, r.level FROM access_user_roles ur JOIN access_roles r ON r.id = ur.role_id WHERE ur.user_id = :u');
        $stmt->execute(['u' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? ['slug' => null, 'level' => 0] : ['slug' => (string)$row['slug'], 'level' => (int)$row['level']];
    }

    /** Envio padrão: link de criar senha (72 horas) no e-mail "Sua conta na equipe". */
    private function mailLink(int $userId, string $email, string $firstName, string $lastName, string $roleName): bool
    {
        try {
            $token = (new PasswordResetService($this->pdo))->issue($userId, $_SERVER['REMOTE_ADDR'] ?? null, null, self::LINK_TTL, true);
            $html = (new MailTemplate())->render('staff-welcome', ['first_name' => $firstName, 'role_name' => $roleName !== '' ? $roleName : 'equipe',
                'forget_link' => url("/forget/{$token}"), 'valid_hours' => intdiv(self::LINK_TTL, 3600)]);
            return (bool)(new Email())->bootstrap('Crie a sua senha no ' . CONF_SITE_NAME, $html, $email, trim("{$firstName} {$lastName}"))->send();
        } catch (\Throwable $error) {
            \Source\Support\AppLogger::exception($error, 'erp', ['event_type' => 'staff_link_failed', 'users_id' => $userId]);
            return false;
        }
    }
}
