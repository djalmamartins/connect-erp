<?php

declare(strict_types=1);

namespace Source\Services\Erp\Signature;

use InvalidArgumentException;
use RuntimeException;

/**
 * Assinatura CMS destacada no perfil CAdES-BES, a que vai dentro do PDF no padrão PAdES (ETSI.CAdES.detached, ADR 0827):
 * atributos assinados contentType, messageDigest e signingCertificateV2 (o hash do certificado de quem assina, exigido
 * pelo PAdES), SHA-256, com o certificado A1 (ICP-Brasil) da Connect ou do condomínio.
 *
 * Feita em PHP puro (openssl_sign + DER) porque openssl_cms_sign não põe o signingCertificateV2 e a hospedagem não
 * deixa chamar o openssl da linha de comando.
 */
final class CadesSignature
{
    private const SHA256 = '2.16.840.1.101.3.4.2.1';
    private const RSA = '1.2.840.113549.1.1.1';
    private const ECDSA_SHA256 = '1.2.840.10045.4.3.2';
    private const DATA = '1.2.840.113549.1.7.1';
    private const SIGNED_DATA = '1.2.840.113549.1.7.2';
    private const CONTENT_TYPE = '1.2.840.113549.1.9.3';
    private const MESSAGE_DIGEST = '1.2.840.113549.1.9.4';
    private const SIGNING_CERTIFICATE_V2 = '1.2.840.113549.1.9.16.2.47';

    /**
     * @param string $digest SHA-256 (32 bytes, binário) do conteúdo assinado
     * @param list<string> $chain certificados intermediários em PEM (opcional)
     */
    public static function detached(string $digest, string $certificatePem, string $privateKeyPem, array $chain = []): string
    {
        if (strlen($digest) !== 32) {
            throw new InvalidArgumentException('O resumo precisa ser SHA-256.');
        }
        $certificate = self::pemToDer($certificatePem);
        [$issuer, $serial] = self::issuerAndSerial($certificate);
        $key = openssl_pkey_get_private($privateKeyPem);
        if ($key === false) {
            throw new InvalidArgumentException('Chave privada do certificado inválida.');
        }
        if (!openssl_x509_check_private_key($certificatePem, $key)) {
            throw new InvalidArgumentException('A chave privada não é a do certificado.');
        }
        $details = openssl_pkey_get_details($key);
        $signatureAlgorithm = match ($details['type'] ?? null) {
            OPENSSL_KEYTYPE_RSA => Der::algorithm(self::RSA),
            OPENSSL_KEYTYPE_EC => Der::sequence(Der::oid(self::ECDSA_SHA256)),
            default => throw new InvalidArgumentException('Tipo de chave do certificado não suportado (use RSA ou EC).'),
        };

        $essCertId = Der::sequence(Der::octets(hash('sha256', $certificate, true)),
            Der::sequence(Der::sequence(Der::tlv(0xA4, $issuer)), $serial));
        $attributes = [
            Der::sequence(Der::oid(self::CONTENT_TYPE), Der::set(Der::oid(self::DATA))),
            Der::sequence(Der::oid(self::MESSAGE_DIGEST), Der::set(Der::octets($digest))),
            Der::sequence(Der::oid(self::SIGNING_CERTIFICATE_V2), Der::set(Der::sequence(Der::sequence($essCertId)))),
        ];
        $signedAttributes = Der::set(...$attributes);
        if (!openssl_sign($signedAttributes, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Não consegui assinar com o certificado.');
        }
        // Dentro do SignerInfo o SET vira [0] IMPLICIT: troca só a etiqueta 0x31 por 0xA0.
        $implicitAttributes = "\xA0" . substr($signedAttributes, 1);
        $signerInfo = Der::sequence(Der::integer(1), Der::sequence($issuer, $serial), Der::algorithm(self::SHA256),
            $implicitAttributes, $signatureAlgorithm, Der::octets((string)$signature));

        $certificates = $certificate;
        foreach ($chain as $pem) {
            $certificates .= self::pemToDer($pem);
        }
        $signedData = Der::sequence(Der::integer(1), Der::set(Der::algorithm(self::SHA256)), Der::sequence(Der::oid(self::DATA)),
            Der::context(0, $certificates), Der::set($signerInfo));
        return Der::sequence(Der::oid(self::SIGNED_DATA), Der::context(0, $signedData));
    }

    public static function pemToDer(string $pem): string
    {
        if (!str_contains($pem, '-----BEGIN')) {
            return $pem;
        }
        $body = preg_replace('/-----[^-]+-----|\s+/', '', $pem);
        $der = base64_decode((string)$body, true);
        if ($der === false || $der === '') {
            throw new InvalidArgumentException('Certificado inválido.');
        }
        return $der;
    }

    public static function derToPem(string $der): string
    {
        return "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END CERTIFICATE-----\n";
    }

    /** @return array{0:string, 1:string} o Name do emissor e o INTEGER do número de série, em DER, do tbsCertificate. */
    private static function issuerAndSerial(string $certificate): array
    {
        $tbs = Der::children($certificate)[0] ?? throw new InvalidArgumentException('Certificado inválido.');
        $fields = Der::children($tbs);
        if ($fields !== [] && ord($fields[0][0]) === 0xA0) {
            array_shift($fields);   // [0] version
        }
        if (count($fields) < 3) {
            throw new InvalidArgumentException('Certificado inválido.');
        }
        return [$fields[2], $fields[0]];
    }
}
