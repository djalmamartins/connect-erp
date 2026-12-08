<?php

declare(strict_types=1);

namespace Source\Controllers\Web\Connect;

use Source\Core\Connect;
use Source\Services\Talk\TalkChargeLink;
use Source\Support\AppLogger;

/**
 * Link do boleto que o Talk manda no WhatsApp (ADR 0757): GET /boleto/{token}, sem login, em qualquer host.
 * Abre o PDF da 2ª via (do banco ou a carta de cobrança do ERP). Link inválido, vencido, de token revogado ou de boleto
 * já pago dá a mesma página 404 (não diz se o link existiu). Sem cache, sem referrer, fora dos buscadores.
 */
final class TalkBoletoPublic
{
    public const LIMIT = 30;
    public const WINDOW = 600;

    /** @param array{token?:string} $data */
    public function pdf(array $data): void
    {
        foreach (['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache',
            'X-Robots-Tag' => 'noindex, nofollow', 'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY'] as $k => $v) {
            header($k . ': ' . $v);
        }
        if (request_limit_ip('talk_boleto_link', self::LIMIT, self::WINDOW)) {
            $this->text(429, 'Muitos downloads em pouco tempo. Aguarde alguns minutos.');
            return;
        }
        $token = mb_substr((string)($data['token'] ?? ''), 0, 120);
        $pdf = null;
        if (TalkChargeLink::parse($token) !== null && !Connect::databaseDisabled()) {
            try {
                $pdf = (new TalkChargeLink())->pdf($token);
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'integration', ['event_type' => 'talk_boleto_link_failed', 'origin' => 'talk']);
                $this->text(503, 'Não foi possível abrir o boleto agora. Tente de novo em alguns minutos.');
                return;
            }
        }
        if ($pdf === null) {
            $this->text(404, 'Boleto não encontrado ou link vencido. Peça a 2ª via de novo pelo WhatsApp da Connect.');
            return;
        }
        $id = (int)explode('.', $token)[0];
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="boleto-' . $id . '.pdf"');
        header('Cache-Control: no-store, private');
        header("Content-Security-Policy: sandbox; default-src 'none'");
        echo $pdf;
    }

    private function text(int $status, string $message): void
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
    }
}
