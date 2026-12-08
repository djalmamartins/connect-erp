<?php

declare(strict_types=1);

namespace Source\Services\Erp\Nfse;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * Assinatura XMLDSig envelopada da DPS (ADR 0764), no padrão dos documentos fiscais brasileiros: C14N 1.0, transformação
 * enveloped-signature, RSA-SHA1 e o certificado A1 do condomínio no KeyInfo. A assinatura fica dentro de <DPS>, logo
 * depois de <infDPS>, com Reference URI="#Id". Regra pura: recebe o par em PEM, devolve o XML assinado.
 */
final class XmlSignature
{
    public const DSIG = 'http://www.w3.org/2000/09/xmldsig#';
    public const C14N = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';

    public static function sign(string $xml, string $certificatePem, string $privateKeyPem, string $element = 'infDPS'): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = false;
        if (!@$doc->loadXML($xml)) {
            throw new RuntimeException('XML da DPS inválido para assinar.');
        }
        $xpath = new DOMXPath($doc);
        $target = $xpath->query("//*[local-name()='{$element}']")->item(0);
        if (!$target instanceof DOMElement || $target->getAttribute('Id') === '') {
            throw new RuntimeException("Elemento {$element} sem Id.");
        }
        $id = $target->getAttribute('Id');
        $digest = base64_encode(sha1((string)$target->C14N(false, false), true));

        $signature = $doc->createElementNS(self::DSIG, 'Signature');
        $target->parentNode->insertBefore($signature, $target->nextSibling);
        $signedInfo = $doc->createElementNS(self::DSIG, 'SignedInfo');
        $signature->appendChild($signedInfo);
        $signedInfo->appendChild($doc->createElementNS(self::DSIG, 'CanonicalizationMethod'))->setAttribute('Algorithm', self::C14N);
        $signedInfo->appendChild($doc->createElementNS(self::DSIG, 'SignatureMethod'))->setAttribute('Algorithm', self::DSIG . 'rsa-sha1');
        $reference = $doc->createElementNS(self::DSIG, 'Reference');
        $reference->setAttribute('URI', '#' . $id);
        $signedInfo->appendChild($reference);
        $transforms = $doc->createElementNS(self::DSIG, 'Transforms');
        $reference->appendChild($transforms);
        $transforms->appendChild($doc->createElementNS(self::DSIG, 'Transform'))->setAttribute('Algorithm', self::DSIG . 'enveloped-signature');
        $transforms->appendChild($doc->createElementNS(self::DSIG, 'Transform'))->setAttribute('Algorithm', self::C14N);
        $reference->appendChild($doc->createElementNS(self::DSIG, 'DigestMethod'))->setAttribute('Algorithm', self::DSIG . 'sha1');
        $reference->appendChild($doc->createElementNS(self::DSIG, 'DigestValue', $digest));

        $key = openssl_pkey_get_private($privateKeyPem);
        if ($key === false || !openssl_sign((string)$signedInfo->C14N(false, false), $raw, $key, OPENSSL_ALGO_SHA1)) {
            throw new RuntimeException('Não foi possível assinar a DPS com o certificado do condomínio.');
        }
        $signature->appendChild($doc->createElementNS(self::DSIG, 'SignatureValue', base64_encode($raw)));
        $keyInfo = $doc->createElementNS(self::DSIG, 'KeyInfo');
        $signature->appendChild($keyInfo);
        $data = $doc->createElementNS(self::DSIG, 'X509Data');
        $keyInfo->appendChild($data);
        $data->appendChild($doc->createElementNS(self::DSIG, 'X509Certificate', (string)preg_replace('/-----[^-]+-----|\s+/', '', $certificatePem)));
        return (string)$doc->saveXML($doc->documentElement);
    }

    /** Confere a assinatura com o certificado do próprio XML (usado nos testes e antes de enviar). */
    public static function verify(string $signedXml, string $element = 'infDPS'): bool
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = false;
        if (!@$doc->loadXML($signedXml)) {
            return false;
        }
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('ds', self::DSIG);
        $target = $xpath->query("//*[local-name()='{$element}']")->item(0);
        $signedInfo = $xpath->query('//ds:Signature/ds:SignedInfo')->item(0);
        $value = $xpath->query('//ds:Signature/ds:SignatureValue')->item(0);
        $digest = $xpath->query('//ds:Signature/ds:SignedInfo/ds:Reference/ds:DigestValue')->item(0);
        $cert = $xpath->query('//ds:Signature/ds:KeyInfo/ds:X509Data/ds:X509Certificate')->item(0);
        if ($target === null || $signedInfo === null || $value === null || $digest === null || $cert === null) {
            return false;
        }
        if (base64_encode(sha1((string)$target->C14N(false, false), true)) !== trim($digest->textContent)) {
            return false;
        }
        $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split(trim($cert->textContent), 64, "\n") . "-----END CERTIFICATE-----\n";
        return openssl_verify((string)$signedInfo->C14N(false, false), (string)base64_decode(trim($value->textContent)), $pem, OPENSSL_ALGO_SHA1) === 1;
    }
}
