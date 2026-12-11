<?php

declare(strict_types=1);

namespace Source\Controllers\App\Resident;

use DomainException;
use InvalidArgumentException;
use Source\Core\Controller;
use Source\Services\Erp\ListDocument;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\SignedDocuments;
use Source\Support\AppLogger;

/**
 * GET/POST /assinar/{token} e GET /assinar/{token}/pdf (ADR 0828): o link que a Connect manda para quem assina a ata ou
 * o edital (presidente e secretário da mesa, síndico em nome próprio). Sem login. A pessoa baixa o PDF já assinado pela
 * Connect e pelo condomínio, assina pelo gov.br ou com o próprio certificado e envia o arquivo de volta (POST com CSRF).
 * A chave pessoal nunca passa pelo sistema. Link inválido, vencido ou cancelado = 404.
 */
final class AppSignature extends Controller
{
    public function __construct()
    {
        parent::__construct(moves_container_path('residents', CONF_VIEW_APP) . '/');
    }

    public function show(array $data): void
    {
        self::headers();
        $token = (string)($data['token'] ?? '');
        $service = new SignedDocuments();
        $result = null;
        $error = null;
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST' && $service->bySigner($token) !== null) {
            if (!csrf_verify($data)) {
                http_response_code(400);
                $error = 'Sua sessão expirou. Envie o arquivo de novo.';
            } else {
                try {
                    $file = $_FILES['pdf'] ?? null;
                    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
                        throw new InvalidArgumentException('Escolha o PDF assinado para enviar (até 20 MB).');
                    }
                    if ((int)$file['size'] > SignedDocuments::MAX_UPLOAD) {
                        throw new InvalidArgumentException('O arquivo passa de 20 MB.');
                    }
                    $result = $service->receive($token, (string)file_get_contents((string)$file['tmp_name']), (string)($_SERVER['REMOTE_ADDR'] ?? ''));
                } catch (InvalidArgumentException | DomainException $exception) {
                    http_response_code(422);
                    $error = $exception->getMessage();
                } catch (RegistryNotFound) {
                    $error = null;
                } catch (\Throwable $exception) {
                    AppLogger::exception($exception, 'app', ['event_type' => 'signature_upload_failed']);
                    http_response_code(500);
                    $error = 'Não consegui receber o arquivo agora. Tente de novo em instantes.';
                }
            }
        }
        $view = $service->bySigner($token);
        if ($view === null && $result === null) {
            http_response_code(404);
        }
        echo $this->view->render('pages/signature', [
            'head' => $this->seo->render('Assinatura digital · Connect Condomínios', '', app_url('/'), themeApp('/assets/images/icon-512.png'), false),
            'view' => $view, 'token' => $token, 'result' => $result, 'error' => $error,
        ]);
    }

    public function pdf(array $data): void
    {
        self::headers();
        try {
            $pdf = (new SignedDocuments())->pdfForSigner((string)($data['token'] ?? ''));
        } catch (RegistryNotFound | DomainException) {
            http_response_code(404);
            echo 'Link inválido ou vencido.';
            return;
        }
        ListDocument::send('pdf', $pdf['content'], $pdf['filename']);
    }

    private static function headers(): void
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store, private');
            header('X-Robots-Tag: noindex');
            header('Referrer-Policy: no-referrer');
            header('X-Frame-Options: DENY');
        }
    }
}
