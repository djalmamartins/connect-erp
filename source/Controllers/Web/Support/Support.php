<?php

namespace Source\Controllers\Web\Support;

use Source\Core\Connect;
use Source\Core\Controller;
use Source\Models\Support\SupportArticle;
use Source\Models\Support\SupportCategory;
use Source\Services\Help\HelpAccess;
use Source\Services\Help\KnowledgeBase;
use Source\Support\Upload;

class Support extends Controller
{
    public function __construct()
    {
        parent::__construct(moves_container_path('web', 'support') . "/");
    }

    public function home(): void
    {
        $categories = $this->categories();
        $visible = $this->visibleIds($categories);
        $counts = [];
        foreach (Connect::getInstance()->query("SELECT category_id, COUNT(*) total FROM support_articles WHERE status = 'published' AND published_at <= NOW() GROUP BY category_id")->fetchAll() ?: [] as $row) {
            if (in_array((int)$row->category_id, $visible, true)) {
                $counts[(int)$row->category_id] = (int)$row->total;
            }
        }
        echo $this->view->render("pages/home", [
            "head" => $this->seo->render("Central de Ajuda - " . CONF_SITE_NAME, "Tutoriais com as telas do sistema, passo a passo, e atendimento da Connect.", url("/suporte"), theme("/assets/images/share.jpg")),
            "categories" => $categories,
            "counts" => $counts,
            "popular" => $visible ? ((new SupportArticle())->findPublished("category_id IN (" . implode(',', $visible) . ")")->order("views DESC, helpful_yes DESC, id")->limit(6)->fetch(true) ?: []) : [],
            "staff" => HelpAccess::staff(),
            "restricted" => isset($_GET["restrito"]) && !HelpAccess::staff(),
            "formToken" => $this->widgetToken(),
            "sent" => isset($_GET["enviado"]) ? preg_replace('/[^A-Z0-9]/', '', strtoupper((string)$_GET["enviado"])) : null,
            "showcase" => is_file(dirname(__DIR__, 4) . KnowledgeBase::shotUrl('dashboard')) ? url(KnowledgeBase::shotUrl('dashboard')) : null,
        ]);
    }

    /**
     * "Deixe a sua mensagem" (ADR 0141): abre o chamado no Help Desk pelo serviço único (ADR 0034),
     * origem site, com CSRF ou o token assinado do formulário, armadilha para robôs e limite por IP.
     * Responde JSON para o envio por fetch e redireciona com o protocolo sem JavaScript.
     */
    public function message(array $data): void
    {
        $wantsJson = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
        $reply = function (bool $ok, string $text, ?string $protocol = null, ?string $field = null) use ($wantsJson): void {
            if ($wantsJson) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => $ok, 'message' => $text, 'protocol' => $protocol, 'field' => $field]);
                return;
            }
            redirect('/suporte' . ($ok && $protocol ? '?enviado=' . $protocol : '') . '#mensagem');
        };
        if (!$this->validWidgetRequest($data)) { $reply(false, 'A página expirou. Atualize e envie de novo.'); return; }
        if (!empty($data['website'])) { $reply(true, 'Mensagem enviada.'); return; }
        if (($robot = human_check($data, 'support')) !== null) { $reply(false, $robot); return; }
        if (request_limit('public_support_message', 5, 3600)) { $reply(false, 'Muitas mensagens em pouco tempo. Aguarde um pouco e tente de novo.'); return; }

        $name = mb_substr(trim(strip_tags((string)($data['name'] ?? ''))), 0, 160);
        $email = mb_strtolower(mb_substr(trim((string)($data['email'] ?? '')), 0, 190));
        $phone = mb_substr(preg_replace('/[^0-9+() -]/', '', (string)($data['phone'] ?? '')) ?? '', 0, 30);
        $message = trim(strip_tags((string)($data['message'] ?? '')));
        if (mb_strlen($name) < 2) { $reply(false, 'Informe o seu nome.', null, 'name'); return; }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $reply(false, 'Informe um e-mail válido para a resposta.', null, 'email'); return; }
        if (!empty($data['whatsapp']) && strlen(preg_replace('/\D+/', '', $phone) ?? '') < 10) { $reply(false, 'Para responder pelo WhatsApp, informe o telefone com DDD.', null, 'phone'); return; }
        if (!empty($data['whatsapp'])) {
            $message .= "\n\n[Aceita resposta por WhatsApp no telefone informado.]";
        }
        try {
            $opened = (new \Source\Services\Support\TicketService())->open([
                'subject' => (string)($data['subject'] ?? ''), 'message' => $message, 'category' => 'Central de Ajuda',
                'requester_name' => $name, 'requester_email' => $email, 'requester_phone' => $phone,
            ], 'site');
            \Source\Support\AppLogger::log('info', 'Mensagem da Central de Ajuda virou chamado', ['event_type' => 'support_message_ticket', 'ticket_id' => $opened['id'], 'protocol' => $opened['protocol']], 'support');
            $reply(true, 'Recebemos a sua mensagem. O protocolo é ' . $opened['protocol'] . ' e a resposta chega no seu e-mail.', $opened['protocol']);
        } catch (\Source\Services\Support\TicketError $exception) {
            $reply(false, $exception->getMessage(), null, $exception->field ?? null);
        } catch (\Throwable $exception) {
            \Source\Support\AppLogger::exception($exception, 'support', ['event_type' => 'support_message_failed']);
            $reply(false, 'Não foi possível enviar agora. Tente de novo em alguns minutos.');
        }
    }

    /**
     * "Ajuda desta página" no ERP: leva do código da ficha (AP-xxx) ao tutorial publicado.
     * O mapa vem dos arquivos da base (sem consulta); código sem artigo cai na página inicial.
     */
    public function screen(array $data): void
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string)($data['code'] ?? '')) ?? '');
        $article = $code !== '' ? ((new KnowledgeBase())->byCode()[$code] ?? null) : null;
        if (!$article || $article['draft']) {
            redirect('/suporte');
            return;
        }
        if (!HelpAccess::canSee((string)$article['folder'])) {
            redirect('/suporte?restrito=1');
            return;
        }
        redirect('/suporte/' . $article['folder'] . '/' . $article['slug']);
    }

    /**
     * GET /suporte/entrar/{código} (ADR 0834): quem abre a ajuda pelo ERP chega aqui pela troca de ambiente. O código
     * de uso único (60 s, emitido para "support") liga só o passe da ajuda neste host, sem login no site, e leva ao
     * caminho pedido em ?ir= (sempre dentro de /suporte).
     */
    public function enter(array $data): void
    {
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        $next = \Source\Services\Environments::safePath('support', isset($_GET['ir']) ? (string)$_GET['ir'] : null) ?? '/suporte';
        if (request_limit('support_staff_enter', 30, 60)) {
            redirect($next);
            return;
        }
        $userId = null;
        try {
            $userId = (new \Source\Services\Environments())->consume(strtolower((string)($data['token'] ?? '')), 'support');
        } catch (\Throwable $error) {
            \Source\Support\AppLogger::exception($error, 'authentication', ['event_type' => 'support_staff_enter_failed']);
        }
        $user = $userId !== null ? (new \Source\Models\User())->findById($userId) : null;
        if ($user !== null && HelpAccess::grant($user)) {
            \Source\Support\AppLogger::log('info', 'Equipe abriu a Central de Ajuda pelo ERP', ['event_type' => 'support_staff_enter', 'users_id' => (int)$user->id, 'status' => 'resolved'], 'authentication');
        }
        redirect($next);
    }

    public function search(): void
    {
        $search = mb_substr(trim(strip_tags((string)($_GET["q"] ?? ""))), 0, 120);
        $articles = [];
        $terms = array_slice(array_values(array_filter(preg_split('/\s+/u', $search) ?: [], static fn ($t) => mb_strlen($t) >= 2)), 0, 6);
        $visible = $this->visibleIds($this->categories());
        if ($terms && $visible) {
            // Cada palavra precisa aparecer no título, no resumo ou no texto; título vem primeiro.
            $where = [];
            $params = [];
            foreach ($terms as $i => $term) {
                $like = '%' . addcslashes($term, '%_\\') . '%';
                $where[] = "(title LIKE :t{$i} OR summary LIKE :s{$i} OR content LIKE :c{$i})";
                $params["t{$i}"] = $params["s{$i}"] = $params["c{$i}"] = $like;
            }
            $params['rank'] = '%' . addcslashes($terms[0], '%_\\') . '%';
            $statement = Connect::getInstance()->prepare("SELECT * FROM support_articles WHERE status = 'published' AND published_at <= NOW() AND category_id IN (" . implode(',', $visible) . ") AND " . implode(' AND ', $where) . " ORDER BY (title LIKE :rank) DESC, views DESC, title LIMIT 40");
            $statement->execute($params);
            $articles = $statement->fetchAll(\PDO::FETCH_CLASS, SupportArticle::class) ?: [];
        }
        echo $this->view->render("pages/search", ["head" => $this->seo->render("Busca na Central de Ajuda", "Resultados da busca na Central de Ajuda.", url("/suporte/buscar?q=" . urlencode($search)), theme("/assets/images/share.jpg")), "search" => $search, "articles" => $articles, "categories" => $this->categories()]);
    }

    public function widget(): void
    {
        header("Content-Security-Policy: frame-ancestors *");
        header_remove('X-Frame-Options'); // o widget é feito para outros sites (ADR 0355)
        echo $this->view->render('pages/widget', ['siteName' => CONF_SITE_NAME, 'widgetToken' => $this->widgetToken(), 'sac' => $this->sacStatus()]);
    }

    /**
     * GET /suporte/widget/equipe (ADR 0631): o que o botão do SAC mostra antes de abrir: no horário e quem está online.
     * Público e sem cookie: só primeiro nome e foto de quem autorizou. Cache curto para não pesar no banco.
     */
    public function widgetTeam(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        header('Cache-Control: public, max-age=60');
        echo json_encode($this->sacStatus(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array{open:bool, agents:list<array{name:string,initials:string,photo:?string}>, hours:string, whatsapp:?string} */
    private function sacStatus(): array
    {
        return (new \Source\Services\Support\SacDesk())->status(null, static function (string $photo): ?string {
            try {
                return image($photo, 160, 160);
            } catch (\Throwable) {
                return null;
            }
        });
    }

    public function widgetCreate(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->validWidgetRequest($data)) { echo json_encode(['success' => false, 'message' => 'Sessão expirada. Reabra o atendimento.']); return; }
        if (!empty($data['website'])) { echo json_encode(['success' => true]); return; }
        if (($robot = human_check($data, 'widget')) !== null) { echo json_encode(['success' => false, 'message' => $robot]); return; }
        if (request_limit('public_helpdesk_widget', 5, 3600)) { echo json_encode(['success' => false, 'message' => 'Limite de solicitações atingido. Aguarde antes de tentar novamente.']); return; }

        $name = mb_substr(trim(strip_tags((string)($data['name'] ?? ''))), 0, 160);
        $email = mb_strtolower(mb_substr(trim((string)($data['email'] ?? '')), 0, 190));
        $subject = mb_substr(trim(strip_tags((string)($data['subject'] ?? ''))), 0, 180);
        $message = trim(strip_tags((string)($data['message'] ?? '')));
        if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($subject) < 4 || mb_strlen($message) < 10) {
            echo json_encode(['success' => false, 'message' => 'Preencha nome, e-mail, assunto e uma mensagem com pelo menos 10 caracteres.']); return;
        }

        // Abertura pelo serviço único (ADR 0034): o chamado do site cai na fila do Help Desk.
        try {
            $opened = (new \Source\Services\Support\TicketService())->open(
                ['subject' => $subject, 'message' => $message, 'requester_name' => $name, 'requester_email' => $email],
                'site',
                null,
                fn (\PDO $pdo, int $ticketId) => $this->saveWidgetAttachments($pdo, $ticketId)
            );
            \Source\Support\AppLogger::log('info', 'Chamado aberto pelo widget', ['event_type' => 'public_ticket_created', 'ticket_id' => $opened['id'], 'protocol' => $opened['protocol']], 'support');
            echo json_encode(['success' => true, 'protocol' => $opened['protocol'], 'token' => $opened['access_token'], 'message' => 'Chamado enviado com sucesso.']);
        } catch (\Source\Services\Support\TicketError $exception) {
            echo json_encode(['success' => false, 'message' => $exception->getMessage()]);
        } catch (\InvalidArgumentException $exception) {
            echo json_encode(['success' => false, 'message' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            \Source\Support\AppLogger::exception($exception, 'support', ['event_type' => 'public_ticket_create_failed']);
            echo json_encode(['success' => false, 'message' => 'Não foi possível abrir o chamado agora. Tente novamente.']);
        }
    }

    /**
     * GET /suporte/chamado/{protocolo}?c={código} — quem escreveu pelo WhatsApp acompanha o chamado pelo link que a Jack
     * mandou (ADR 0690). Sem login; o código de acesso do chamado é a chave. Fora da busca e sem referer.
     */
    public function ticket(array $data): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: private, no-store');
        $limited = request_limit('public_ticket_track', 30, 900);
        $ticket = $limited ? null : (new \Source\Services\Support\TicketTracking())->find((string)($data['protocol'] ?? ''), (string)($_GET['c'] ?? ''));
        if ($ticket === null) {
            http_response_code($limited ? 429 : 404);
        }
        echo $this->view->render("pages/ticket", [
            "head" => $this->seo->render("Acompanhar chamado - " . CONF_SITE_NAME, "Situação do seu chamado com a Connect.", url("/suporte"), theme("/assets/images/share.jpg"), false),
            "ticket" => $ticket,
            "limited" => $limited,
            "categories" => $this->categories(),
        ]);
    }

    public function widgetLookup(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->validWidgetRequest($data)) { echo json_encode(['success' => false, 'message' => 'Sessão expirada. Reabra o atendimento.']); return; }
        if (request_limit('public_helpdesk_lookup', 20, 900)) { echo json_encode(['success' => false, 'message' => 'Muitas consultas. Aguarde alguns minutos.']); return; }
        // SAC/OCO + AAAAMMDD + sequência, ou os antigos CH/OC (ADR 0637).
        $protocol = \Source\Services\Support\TicketProtocol::normalize((string)($data['protocol'] ?? '')) ?? '';
        $email = mb_strtolower(trim((string)($data['email'] ?? '')));
        $token = preg_replace('/[^a-f0-9]/i', '', (string)($data['token'] ?? ''));
        if ($protocol === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { echo json_encode(['success' => false, 'message' => 'Informe o protocolo e o e-mail utilizados na abertura.']); return; }
        $pdo = Connect::getInstance();
        $sql = 'SELECT id,protocol,subject,status,created_at,updated_at FROM studio_support_tickets WHERE protocol=:protocol AND requester_email=:email';
        $params = ['protocol' => $protocol, 'email' => $email];
        if ($token !== '') { $sql .= ' AND access_token=:token'; $params['token'] = $token; }
        $find = $pdo->prepare($sql . ' LIMIT 1'); $find->execute($params); $ticket = $find->fetch();
        if (!$ticket) { echo json_encode(['success' => false, 'message' => 'Chamado não encontrado para esses dados.']); return; }
        $messages = $pdo->prepare("SELECT m.message,m.created_at,CONCAT(u.first_name,' ',u.last_name) author FROM studio_support_ticket_messages m LEFT JOIN users u ON u.id=m.user_id WHERE m.ticket_id=:ticket AND m.is_internal=0 ORDER BY m.created_at");
        $messages->execute(['ticket' => $ticket->id]);
        $list = $messages->fetchAll() ?: [];
        foreach ($list as $item) { $item->message = \Source\Support\RichText::plain((string)$item->message); } // texto puro no widget (ADR 0610)
        echo json_encode(['success' => true, 'ticket' => $ticket, 'messages' => $list]);
    }

    private function saveWidgetAttachments(\PDO $pdo, int $ticketId): void
    {
        $files = $_FILES['attachments'] ?? null;
        if (!$files || empty($files['tmp_name']) || !is_array($files['tmp_name'])) return;
        foreach (array_slice($files['tmp_name'], 0, 3, true) as $index => $temporary) {
            if (!$temporary) continue;
            $file = ['name' => $files['name'][$index] ?? 'arquivo', 'type' => $files['type'][$index] ?? '', 'tmp_name' => $temporary, 'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE, 'size' => $files['size'][$index] ?? 0];
            if ((int)$file['error'] !== UPLOAD_ERR_OK) throw new \InvalidArgumentException('Não foi possível receber um dos anexos. Selecione o arquivo novamente.');
            if ((int)$file['size'] > 5242880) throw new \InvalidArgumentException('Cada anexo deve ter no máximo 5 MB.');
            $detectedMime = is_file($temporary) ? strtolower((string)(new \finfo(FILEINFO_MIME_TYPE))->file($temporary)) : '';
            $upload = new Upload();
            $uploadName = 'public-ticket-' . $ticketId . '-' . bin2hex(random_bytes(4));
            $path = str_starts_with($detectedMime, 'image/')
                ? $upload->image($file, $uploadName)
                : $upload->file($file, $uploadName);
            if (!$path) throw new \InvalidArgumentException('Formato de anexo não permitido. Envie PDF, imagem, documento, planilha ou arquivo TXT.');
            $stmt = $pdo->prepare('INSERT INTO studio_support_ticket_attachments(ticket_id,message_id,user_id,file_path,original_name,mime_type,file_size) VALUES(?,NULL,NULL,?,?,?,?)');
            $stmt->execute([$ticketId, $path, mb_substr(basename((string)$file['name']), 0, 255), $detectedMime ?: null, (int)$file['size']]);
        }
    }

    private function widgetToken(): string
    {
        $timestamp = time();
        return $timestamp . '.' . hash_hmac('sha256', $timestamp . '|helpdesk-widget', $this->widgetSecret());
    }

    private function validWidgetRequest(array $data): bool
    {
        if (csrf_verify($data)) return true;
        $parts = explode('.', (string)($data['widget_token'] ?? ''), 2);
        if (count($parts) !== 2 || !ctype_digit($parts[0])) return false;
        $timestamp = (int)$parts[0];
        if ($timestamp > time() + 60 || $timestamp < time() - 7200) return false;
        $expected = hash_hmac('sha256', $timestamp . '|helpdesk-widget', $this->widgetSecret());
        return hash_equals($expected, $parts[1]);
    }

    private function widgetSecret(): string
    {
        return hash('sha256', CONF_DB_NAME . '|' . CONF_DB_PASS . '|' . CONF_APP_URL);
    }

    public function category(array $data): void
    {
        $section = str_slug($data["section"] ?? $data["category"] ?? "");
        $category = (new SupportCategory())->findByUri($section);
        if ($category && $category->status === "active" && !HelpAccess::canSee((string)$category->uri)) {
            redirect("/suporte?restrito=1");
            return;
        }
        if (!$category || $category->status !== "active") {
            \Source\Support\AppLogger::log('warning', 'Categoria pública de suporte não localizada', [
                'event_type' => 'support_category_not_found',
                'route_data' => $data,
                'normalized_category' => $section,
            ], 'support');
            redirect("/suporte");
            return;
        }
        echo $this->view->render("pages/category", ["head" => $this->seo->render($category->title . " - Suporte", $category->description, url("/suporte/{$category->uri}"), theme("/assets/images/share.jpg")), "category" => $category, "articles" => $category->articles(true)->order("title")->fetch(true) ?: [], "categories" => $this->categories()]);
    }

    public function article(array $data): void
    {
        $section = str_slug($data["section"] ?? $data["category"] ?? "");
        $category = (new SupportCategory())->findByUri($section);
        $article = (new SupportArticle())->findByUri(str_slug($data["article"] ?? ""), true);
        if (!$category || !$article || (int)$article->category_id !== (int)$category->id) { redirect("/suporte"); return; }
        if (!HelpAccess::canSee((string)$category->uri)) { redirect("/suporte?restrito=1"); return; }
        (new \Source\Services\Help\ArticleFeedback())->countView((int)$article->id);
        $meta = self::articleMeta($article);
        // Relacionado de uma área só da equipe não aparece para quem está de fora (ADR 0834).
        $related = array_values(array_filter($meta['related'], static fn (array $r): bool => HelpAccess::canSee((string)(explode('/', trim((string)$r['url'], '/'))[1] ?? ''))));
        if (!$related) {
            foreach ((new SupportArticle())->findPublished("category_id=:category AND id!=:id", "category={$category->id}&id={$article->id}")->order("views DESC,title")->limit(4)->fetch(true) ?: [] as $item) {
                $related[] = ['title' => $item->title, 'url' => '/suporte/' . $category->uri . '/' . $item->uri];
            }
        }
        $cover = $meta['cover'] ? url($meta['cover']) : ($article->cover ? image($article->cover, 1200, 628) : null);
        echo $this->view->render("pages/article", [
            "head" => $this->seo->render($article->title . " - Central de Ajuda", $article->summary, url("/suporte/{$category->uri}/{$article->uri}"), $cover ?: ($meta['image'] ? url($meta['image']) : theme("/assets/images/share.jpg"))),
            "article" => $article, "category" => $category, "related" => $related, "meta" => $meta, "cover" => $cover,
            "categories" => $this->categories(),
        ]);
    }

    /**
     * Metadados do artigo: os da base de conhecimento (kb_meta, ADR 0141) ou, numa matéria escrita
     * no Help Desk, o índice tirado dos títulos h2 do próprio texto.
     *
     * @return array{icon:string,route:string,menu:string,situation:string,toc:list<array{id:string,title:string}>,related:list<array{title:string,url:string}>,cover:?string,image:?string}
     */
    public static function articleMeta(object $article): array
    {
        $meta = json_decode((string)($article->kb_meta ?? ''), true);
        $meta = is_array($meta) ? $meta : [];
        $toc = $meta['toc'] ?? [];
        if (!$toc && preg_match_all('/<h2[^>]*id="([^"]+)"[^>]*>(.*?)<\/h2>/is', (string)$article->content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $toc[] = ['id' => $match[1], 'title' => html_entity_decode(strip_tags($match[2]), ENT_QUOTES, 'UTF-8')];
            }
        }
        return [
            'icon' => preg_match('/^[a-z0-9-]+$/', (string)($meta['icon'] ?? '')) ? $meta['icon'] : 'document-text-outline',
            'route' => (string)($meta['route'] ?? ''),
            'menu' => (string)($meta['menu'] ?? ''),
            'situation' => (string)($meta['situation'] ?? ''),
            'toc' => $toc,
            'related' => array_values(array_filter($meta['related'] ?? [], static fn ($r) => is_array($r) && isset($r['title'], $r['url']) && str_starts_with((string)$r['url'], '/suporte/'))),
            'cover' => isset($meta['cover']) && is_string($meta['cover']) && str_starts_with($meta['cover'], '/container/web/support/') ? $meta['cover'] : null,
            'image' => isset($meta['image']) && is_string($meta['image']) && str_starts_with($meta['image'], '/container/web/support/') ? $meta['image'] : null,
        ];
    }

    public function vote(array $data): void
    {
        header("Content-Type: application/json; charset=utf-8");
        if (!csrf_verify($data)) { echo json_encode(["message" => "Atualize a página e tente novamente."]); return; }
        $articleId = filter_var($data["id"] ?? null, FILTER_VALIDATE_INT);
        $vote = in_array($data["vote"] ?? "", ["yes", "no"], true) ? $data["vote"] : null;
        if (!$articleId || !$vote || !(new SupportArticle())->findById($articleId)) { echo json_encode(["message" => "Avaliação inválida."]); return; }
        $hash = \Source\Services\Help\ArticleFeedback::visitorHash($articleId, $_SERVER["REMOTE_ADDR"] ?? null, $_SERVER["HTTP_USER_AGENT"] ?? null);
        try {
            (new \Source\Services\Help\ArticleFeedback())->vote($articleId, $vote, $hash);
            echo json_encode(["success" => true, "message" => "Obrigado pela sua avaliação!"]);
        } catch (\Throwable $exception) {
            \Source\Support\AppLogger::exception($exception, 'support', ['event_type' => 'support_vote_failed', 'article_id' => $articleId]);
            echo json_encode(["message" => "Não foi possível registrar sua avaliação."]);
        }
    }

    /** Categorias ativas que a pessoa pode ver (ADR 0834): de fora, só as abertas ao público. */
    private function categories(): array
    {
        $all = (new SupportCategory())->find("status=:status", "status=active")->order("position,title")->fetch(true) ?: [];
        return array_values(array_filter($all, static fn ($category): bool => HelpAccess::canSee((string)$category->uri)));
    }

    /** @return list<int> */
    private function visibleIds(array $categories): array
    {
        return array_map(static fn ($category): int => (int)$category->id, $categories);
    }
}
