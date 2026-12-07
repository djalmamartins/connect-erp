<?php

declare(strict_types=1);

namespace Source\Services\Erp\Nfse;

/**
 * Transporte para a API da NFS-e Nacional (ADR 0764): uma chamada HTTPS com o certificado A1 do condomínio (mTLS).
 * Separado para os testes trocarem por um falso sem rede.
 */
interface NfseHttp
{
    /**
     * @param array{certificate:string, private_key:string} $tls par em PEM do condomínio
     * @return array{status:int, body:string}
     */
    public function request(string $method, string $url, ?string $jsonBody, array $tls): array;
}
