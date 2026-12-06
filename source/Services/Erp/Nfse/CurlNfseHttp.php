<?php

declare(strict_types=1);

namespace Source\Services\Erp\Nfse;

use RuntimeException;

/**
 * HTTPS com o certificado do condomínio pelo cURL (ADR 0764). O par vai em memória (CURLOPT_SSLCERT_BLOB) quando o
 * PHP e o cURL permitem; senão, em arquivos temporários com permissão 0600, apagados ao fim da chamada.
 */
final class CurlNfseHttp implements NfseHttp
{
    public function __construct(private int $timeout = 40)
    {
    }

    public function request(string $method, string $url, ?string $jsonBody, array $tls): array
    {
        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('cURL indisponível.');
        }
        $temp = [];
        try {
            $options = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $this->timeout, CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json']];
            if ($jsonBody !== null) {
                $options[CURLOPT_POSTFIELDS] = $jsonBody;
            }
            if (defined('CURLOPT_SSLCERT_BLOB') && defined('CURLOPT_SSLKEY_BLOB')) {
                $options[CURLOPT_SSLCERT_BLOB] = $tls['certificate'];
                $options[CURLOPT_SSLCERTTYPE] = 'PEM';
                $options[CURLOPT_SSLKEY_BLOB] = $tls['private_key'];
                $options[CURLOPT_SSLKEYTYPE] = 'PEM';
            } else {
                foreach (['certificate' => CURLOPT_SSLCERT, 'private_key' => CURLOPT_SSLKEY] as $part => $option) {
                    $file = tempnam(sys_get_temp_dir(), 'nfse');
                    if ($file === false) {
                        throw new RuntimeException('Sem pasta temporária para o certificado.');
                    }
                    chmod($file, 0600);
                    file_put_contents($file, $tls[$part]);
                    $temp[] = $file;
                    $options[$option] = $file;
                }
            }
            curl_setopt_array($curl, $options);
            $body = curl_exec($curl);
            if ($body === false) {
                throw new RuntimeException('Sem resposta da Receita: ' . curl_error($curl));
            }
            return ['status' => (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'body' => (string)$body];
        } finally {
            curl_close($curl);
            foreach ($temp as $file) {
                @unlink($file);
            }
        }
    }
}
