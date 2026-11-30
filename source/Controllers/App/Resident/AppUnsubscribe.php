<?php

declare(strict_types=1);

namespace Source\Controllers\App\Resident;

use Source\Core\Controller;
use Source\Services\Erp\NoticeUnsubscribe;

/**
 * GET/POST /descadastrar/{token} (ADR 0736): o link do rodapé do comunicado por e-mail. O GET mostra o botão; o POST
 * (com CSRF) marca a recusa. Sem login. Token inválido = 404.
 */
final class AppUnsubscribe extends Controller
{
    public function __construct()
    {
        parent::__construct(moves_container_path('residents', CONF_VIEW_APP) . '/');
    }

    public function show(array $data): void
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store, private');
            header('X-Robots-Tag: noindex');
            header('Referrer-Policy: no-referrer');
        }
        $token = (string)($data['token'] ?? '');
        $service = new NoticeUnsubscribe();
        $person = $service->find($token);
        if ($person === null) {
            http_response_code(404);
        }
        $done = false;
        if ($person !== null && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            if (!csrf_verify($data)) {
                http_response_code(400);
            } else {
                $done = $service->optOut($token);
                $person['opted_out'] = $done || $person['opted_out'];
            }
        }
        echo $this->view->render('pages/unsubscribe', [
            'head' => $this->seo->render('Comunicados por e-mail · ' . AppScreens::appName() . ' Morador', '', app_url('/'), themeApp('/assets/images/icon-512.png'), false),
            'person' => $person, 'token' => $token, 'done' => $done,
        ]);
    }
}
