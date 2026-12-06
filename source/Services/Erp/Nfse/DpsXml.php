<?php

declare(strict_types=1);

namespace Source\Services\Erp\Nfse;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use InvalidArgumentException;

/**
 * Monta a DPS (Declaração de Prestação de Serviço) da NFS-e Nacional para as cobranças do condomínio (ADR 0764).
 * Regra pura, sem banco e sem rede.
 *
 * Leiaute seguido: NT SE/CGNFS-e 004 (grupo IBSCBS) e NT 009 v1.02 de 23/10/2026 (código 99.05.01, grupos imovel e
 * condominios, indDest na raiz da infDPS). O XSD oficial (pacote 2026-11-24) não estava ao alcance quando isto foi
 * feito: a ordem das tags vem do texto das notas técnicas e deve ser confirmada no primeiro envio à produção restrita,
 * que devolve o erro de esquema (E1235) com a tag que estiver fora do lugar. Por isso a versão do leiaute fica numa
 * constante e a tela mostra o XML antes de enviar.
 *
 * - Tomador: só CPF/CNPJ e nome (o mínimo; o endereço do tomador é opcional e o e-mail não vai na nota).
 * - Imóvel: código IBGE e a unidade com o CIB; sem CIB, o endereço do prédio com a unidade no complemento (a NT
 *   aceita um ou outro, nunca os dois). A inscrição do IPTU vai quando estiver cadastrada.
 * - Condomínio: vencimento original e as cobranças (taxa ordinária, fundo de reserva, multa...) que somam o vServ.
 */
final class DpsXml
{
    public const NS = 'http://www.sped.fazenda.gov.br/nfse';
    public const LAYOUT_VERSION = '1.01';
    public const SERVICE_CODE = '990501';
    /** tpCobranca da NT 009. */
    public const CHARGE_TYPES = ['01' => 'Taxa condominial ordinária', '02' => 'Taxa condominial privativa', '03' => 'Fundo de promoção e propaganda',
        '04' => 'Impostos e taxas', '05' => 'Fundo de reserva', '99' => 'Outra cobrança'];
    /** Alguns tpDetCobranca da NT 009 usados pelo ERP. */
    public const DETAIL_TYPES = ['003' => 'Condomínio comum fixo', '004' => 'Condomínio comum por fração', '007' => 'Energia elétrica', '008' => 'Água',
        '014' => 'Gás', '018' => 'Multa', '019' => 'Seguro', '030' => 'Fundo de reserva', '034' => 'Taxa extra', '999' => 'Outros'];

    /** Id da DPS (regra pura): "DPS" + município (7) + tipo de inscrição (2 = CNPJ) + CNPJ (14) + série (5) + número (15). */
    public static function id(string $cityCode, string $cnpj, string $series, int $number): string
    {
        if (!preg_match('/^\d{7}$/', $cityCode) || !preg_match('/^[0-9A-Z]{14}$/', $cnpj) || !preg_match('/^\d{1,5}$/', $series) || $number < 1) {
            throw new InvalidArgumentException('Dados da DPS incompletos para montar o Id.');
        }
        return 'DPS' . $cityCode . '2' . $cnpj . str_pad($series, 5, '0', STR_PAD_LEFT) . str_pad((string)$number, 15, '0', STR_PAD_LEFT);
    }

    /** Valor em reais com ponto e duas casas (regra pura). */
    public static function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * XML da DPS ainda sem assinatura.
     *
     * @param array{environment:string, emitted_at:DateTimeImmutable, app_version:string, series:string, number:int, competence_date:string,
     *     city_code:string, provider_cnpj:string, taker:array{document:string, name:string}, description:string, nbs_code?:?string,
     *     operation_code:string, cst:string, class_code:string, final_consumer:bool, due_on:string,
     *     property:array{city_code:string, cib?:?string, registration?:?string, address?:?array{zip:string, street:string, number:string, complement?:?string, district?:?string}},
     *     charges:list<array{type:string, label?:?string, cents:int, details?:list<array{type:string, label?:?string, cents:int}>}>} $dps
     */
    public static function build(array $dps): string
    {
        $total = 0;
        foreach ($dps['charges'] as $charge) {
            if (!isset(self::CHARGE_TYPES[$charge['type']]) || $charge['cents'] <= 0) {
                throw new InvalidArgumentException('Cobrança da nota com tipo ou valor inválido.');
            }
            $total += $charge['cents'];
        }
        if ($dps['charges'] === [] || count($dps['charges']) > 20) {
            throw new InvalidArgumentException('A nota precisa de 1 a 20 cobranças.');
        }
        $takerDoc = (string)preg_replace('/\D/', '', $dps['taker']['document']);
        if (!in_array(strlen($takerDoc), [11, 14], true)) {
            throw new InvalidArgumentException('Tomador sem CPF ou CNPJ válido.');
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = false;
        $root = $doc->createElementNS(self::NS, 'DPS');
        $root->setAttribute('versao', self::LAYOUT_VERSION);
        $doc->appendChild($root);
        $inf = self::add($doc, $root, 'infDPS');
        $inf->setAttribute('Id', self::id($dps['city_code'], $dps['provider_cnpj'], $dps['series'], $dps['number']));
        $inf->setIdAttribute('Id', true);
        self::add($doc, $inf, 'tpAmb', $dps['environment'] === 'production' ? '1' : '2');
        self::add($doc, $inf, 'dhEmi', $dps['emitted_at']->format('Y-m-d\TH:i:sP'));
        self::add($doc, $inf, 'verAplic', mb_substr($dps['app_version'], 0, 20));
        self::add($doc, $inf, 'serie', (string)(int)$dps['series']);
        self::add($doc, $inf, 'nDPS', (string)$dps['number']);
        self::add($doc, $inf, 'dCompet', $dps['competence_date']);
        self::add($doc, $inf, 'tpEmit', '1');
        self::add($doc, $inf, 'cLocEmi', $dps['city_code']);
        $prest = self::add($doc, $inf, 'prest');
        self::add($doc, $prest, 'CNPJ', $dps['provider_cnpj']);
        $reg = self::add($doc, $prest, 'regTrib');
        self::add($doc, $reg, 'opSimpNac', '1');      // condomínio: não optante do Simples
        self::add($doc, $reg, 'regEspTrib', '0');
        $toma = self::add($doc, $inf, 'toma');
        self::add($doc, $toma, strlen($takerDoc) === 11 ? 'CPF' : 'CNPJ', $takerDoc);
        self::add($doc, $toma, 'xNome', self::text($dps['taker']['name'], 150));
        self::add($doc, $inf, 'indDest', '0');        // o destinatário é o próprio tomador
        $serv = self::add($doc, $inf, 'serv');
        $loc = self::add($doc, $serv, 'locPrest');
        self::add($doc, $loc, 'cLocPrestacao', $dps['city_code']);
        $cServ = self::add($doc, $serv, 'cServ');
        self::add($doc, $cServ, 'cTribNac', self::SERVICE_CODE);
        self::add($doc, $cServ, 'xDescServ', self::text($dps['description'], 2000));
        if (!empty($dps['nbs_code'])) {
            self::add($doc, $cServ, 'cNBS', (string)$dps['nbs_code']);
        }
        $valores = self::add($doc, $inf, 'valores');
        $vServPrest = self::add($doc, $valores, 'vServPrest');
        self::add($doc, $vServPrest, 'vServ', self::money($total));
        $trib = self::add($doc, $valores, 'trib');
        $tribMun = self::add($doc, $trib, 'tribMun');
        self::add($doc, $tribMun, 'tribISSQN', '4');  // 99.05 não é fato gerador de ISS (NT 009): não incidência
        $tot = self::add($doc, $trib, 'totTrib');
        self::add($doc, $tot, 'indTotTrib', '0');

        $ibs = self::add($doc, $inf, 'IBSCBS');
        self::add($doc, $ibs, 'finNFSe', '0');
        self::add($doc, $ibs, 'indFinal', $dps['final_consumer'] ? '1' : '0');
        self::add($doc, $ibs, 'cIndOp', $dps['operation_code']);
        $imovel = self::add($doc, $ibs, 'imovel');
        self::add($doc, $imovel, 'cMun', $dps['property']['city_code']);
        $unit = self::add($doc, $imovel, 'gUnidImob');
        if (!empty($dps['property']['registration'])) {
            self::add($doc, $unit, 'inscImobFisc', self::text((string)$dps['property']['registration'], 30));
        }
        if (!empty($dps['property']['cib'])) {
            self::add($doc, $unit, 'cCIB', (string)$dps['property']['cib']);
        } else {
            $address = $dps['property']['address'] ?? throw new InvalidArgumentException('Imóvel sem CIB e sem endereço.');
            $end = self::add($doc, $unit, 'end');
            self::add($doc, $end, 'CEP', str_pad((string)preg_replace('/\D/', '', $address['zip']), 8, '0', STR_PAD_LEFT));
            self::add($doc, $end, 'xLgr', self::text($address['street'], 255));
            self::add($doc, $end, 'nro', self::text($address['number'] !== '' ? $address['number'] : 'S/N', 60));
            if (!empty($address['complement'])) {
                self::add($doc, $end, 'xCpl', self::text((string)$address['complement'], 156));
            }
            if (!empty($address['district'])) {
                self::add($doc, $end, 'xBairro', self::text((string)$address['district'], 60));
            }
        }
        $condo = self::add($doc, $ibs, 'condominios');
        self::add($doc, $condo, 'dVencOrig', $dps['due_on']);
        foreach ($dps['charges'] as $charge) {
            $g = self::add($doc, $condo, 'gCobranca');
            self::add($doc, $g, 'tpCobranca', $charge['type']);
            if (!empty($charge['label'])) {
                self::add($doc, $g, 'xTpCobranca', self::text((string)$charge['label'], 150));
            }
            self::add($doc, $g, 'vCobranca', self::money($charge['cents']));
            foreach (array_slice($charge['details'] ?? [], 0, 20) as $detail) {
                $d = self::add($doc, $g, 'gDetCobranca');
                self::add($doc, $d, 'tpDetCobranca', $detail['type']);
                if (!empty($detail['label'])) {
                    self::add($doc, $d, 'xTpDetCobranca', self::text((string)$detail['label'], 150));
                }
                self::add($doc, $d, 'vDetCobranca', self::money($detail['cents']));
            }
        }
        $v = self::add($doc, $ibs, 'valores');
        $t = self::add($doc, $v, 'trib');
        $g = self::add($doc, $t, 'gIBSCBS');
        self::add($doc, $g, 'CST', $dps['cst']);
        self::add($doc, $g, 'cClassTrib', $dps['class_code']);
        return (string)$doc->saveXML($doc->documentElement);
    }

    private static function add(DOMDocument $doc, DOMElement $parent, string $name, ?string $value = null): DOMElement
    {
        $element = $doc->createElementNS(self::NS, $name);
        if ($value !== null) {
            $element->appendChild($doc->createTextNode($value));
        }
        $parent->appendChild($element);
        return $element;
    }

    /** Texto numa linha, sem caracteres de controle e no tamanho do campo (regra pura). */
    public static function text(string $value, int $max): string
    {
        $clean = trim((string)preg_replace('/[\p{C}\s]+/u', ' ', $value));
        return mb_substr($clean !== '' ? $clean : '-', 0, $max);
    }
}
