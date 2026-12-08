<?php

declare(strict_types=1);

namespace Source\Services\Erp\Nfse;

/**
 * Cliente da API da Sefin Nacional da NFS-e (ADR 0764).
 *
 * - Produção restrita (teste, tpAmb 2): https://sefin.producaorestrita.nfse.gov.br/SefinNacional
 * - Produção (tpAmb 1): https://sefin.nfse.gov.br/SefinNacional
 * POST /nfse com {"dpsXmlGZipB64": DPS assinada, gzip e base64}. Autorizada: 201 com chaveAcesso e nfseXmlGZipB64.
 * Recusada: 4xx com a lista de erros (código e descrição). 409 = DPS já enviada (consultar por GET /dps/{id}).
 */
final class NationalNfseClient
{
    public const BASES = ['restricted' => 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional', 'production' => 'https://sefin.nfse.gov.br/SefinNacional'];
    /** Consulta pública da nota pela chave de acesso, para o e-mail do pagador. */
    public const PUBLIC_QUERY = 'https://www.nfse.gov.br/consultapublica';

    public function __construct(private NfseHttp $http = new CurlNfseHttp())
    {
    }

    /**
     * Envia a DPS assinada.
     *
     * @param array{certificate:string, private_key:string} $tls
     * @return array{outcome:'issued'|'rejected'|'duplicate'|'failed', access_key:?string, nfse_number:?string, nfse_xml:?string, message:?string, http:int}
     */
    public function send(string $environment, string $signedDps, array $tls): array
    {
        $gzip = gzencode($signedDps, 9);
        $response = $this->http->request('POST', self::base($environment) . '/nfse', json_encode(['dpsXmlGZipB64' => base64_encode((string)$gzip)], JSON_THROW_ON_ERROR), $tls);
        return self::interpret($response['status'], $response['body']);
    }

    public static function base(string $environment): string
    {
        return self::BASES[$environment] ?? self::BASES['restricted'];
    }

    /**
     * Lê a resposta (regra pura).
     *
     * @return array{outcome:'issued'|'rejected'|'duplicate'|'failed', access_key:?string, nfse_number:?string, nfse_xml:?string, message:?string, http:int}
     */
    public static function interpret(int $status, string $body): array
    {
        $data = json_decode($body, true);
        $data = is_array($data) ? array_change_key_case($data, CASE_LOWER) : [];
        $out = ['outcome' => 'failed', 'access_key' => null, 'nfse_number' => null, 'nfse_xml' => null, 'message' => null, 'http' => $status];
        if ($status >= 200 && $status < 300 && !empty($data['chaveacesso'])) {
            $xml = null;
            if (!empty($data['nfsexmlgzipb64'])) {
                $raw = base64_decode((string)$data['nfsexmlgzipb64'], true);
                $xml = $raw !== false ? (@gzdecode($raw) ?: null) : null;
            }
            $number = null;
            if (is_string($xml) && preg_match('/<nNFSe>(\d+)<\/nNFSe>/', $xml, $m)) {
                $number = $m[1];
            }
            $alerts = self::errors($data['alertas'] ?? []);
            return ['outcome' => 'issued', 'access_key' => (string)$data['chaveacesso'], 'nfse_number' => $number, 'nfse_xml' => $xml,
                'message' => $alerts !== '' ? 'Alertas da Receita: ' . $alerts : null, 'http' => $status];
        }
        $errors = self::errors($data['erros'] ?? $data['erro'] ?? []);
        if ($status === 409) {
            $out['outcome'] = 'duplicate';
            $out['message'] = 'A Receita já recebeu esta DPS. ' . $errors;
        } elseif ($status >= 400 && $status < 500 && $status !== 401 && $status !== 403 && $status !== 429) {
            $out['outcome'] = 'rejected';
            $out['message'] = $errors !== '' ? $errors : "A Receita recusou a nota (HTTP {$status}).";
        } else {
            $out['message'] = match (true) {
                $status === 401 || $status === 403 => 'A Receita não aceitou o certificado do condomínio (HTTP ' . $status . '). Confira se é o e-CNPJ do condomínio e se está válido.',
                $status === 429 => 'A Receita pediu para esperar (muitas chamadas). A nota vai de novo na próxima rodada.',
                default => 'A Receita não respondeu direito (HTTP ' . $status . '). A nota vai de novo na próxima rodada.',
            };
        }
        $out['message'] = mb_substr(trim((string)$out['message']), 0, 500);
        return $out;
    }

    /** Lista de erros/alertas em texto (regra pura). */
    public static function errors(mixed $list): string
    {
        if (!is_array($list)) {
            return is_string($list) ? $list : '';
        }
        if (isset($list['codigo']) || isset($list['Codigo']) || isset($list['descricao']) || isset($list['Descricao'])) {
            $list = [$list];
        }
        $out = [];
        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }
            $item = array_change_key_case($item, CASE_LOWER);
            $text = trim(($item['codigo'] ?? '') . ' ' . ($item['descricao'] ?? $item['mensagem'] ?? ''));
            if (!empty($item['complemento'])) {
                $text .= ' (' . $item['complemento'] . ')';
            }
            if ($text !== '') {
                $out[] = $text;
            }
        }
        return implode('; ', $out);
    }
}
