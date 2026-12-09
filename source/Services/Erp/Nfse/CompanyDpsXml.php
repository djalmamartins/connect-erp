<?php

declare(strict_types=1);

namespace Source\Services\Erp\Nfse;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use InvalidArgumentException;

/**
 * DPS da nota da administradora (Connect) para o condomínio: honorários de administração (ADR 0808). Regra pura,
 * sem banco e sem rede. Mesmo leiaute e mesmo envio da nota do condomínio (DpsXml, ADR 0764); muda quem presta e
 * quem toma:
 *
 * - Prestador: a Connect (CNPJ do Studio › Configurações), inscrição municipal de Conselheiro Lafaiete e o regime
 *   (opSimpNac 1 = não optante, 2 = MEI, 3 = ME/EPP do Simples; ME/EPP com regApTribSN 1, tudo pelo Simples).
 * - Tomador: o condomínio, pelo CNPJ e pelo nome.
 * - Serviço: cTribNac 17.12.01 (LC 116, administração de bens e negócios de terceiros), prestado no município da
 *   Connect, ISS tributável e não retido (17.12 não está nas exceções do art. 3º da LC 116: o ISS é do município do
 *   prestador).
 * - IBS/CBS: o grupo só vai quando o contador informar cIndOp, CST e cClassTrib (em 2026 é opcional; para o Simples
 *   o destaque começa em 2027).
 *
 * INFERIDO: a ordem das tags e os campos do Simples vêm das notas técnicas e do manual do emissor; a produção restrita
 * da Receita confirma no primeiro envio (devolve o erro de esquema com a tag fora do lugar). A tela mostra o XML antes.
 */
final class CompanyDpsXml
{
    public const REGIMES = ['simples' => 'Simples Nacional (ME ou EPP)', 'mei' => 'MEI', 'normal' => 'Lucro presumido ou real (fora do Simples)'];
    /** opSimpNac do leiaute nacional. */
    public const SIMPLES_OPTION = ['normal' => '1', 'mei' => '2', 'simples' => '3'];

    /**
     * XML da DPS ainda sem assinatura.
     *
     * @param array{environment:string, emitted_at:DateTimeImmutable, app_version:string, series:string, number:int, competence_date:string,
     *     city_code:string, provider_cnpj:string, municipal_registration:?string, regime:string, simples_rate?:?string, iss_rate?:?string,
     *     taker:array{document:string, name:string}, service_code:string, description:string, nbs_code?:?string, amount_cents:int,
     *     ibscbs?:?array{operation_code:string, cst:string, class_code:string}} $dps
     */
    public static function build(array $dps): string
    {
        if ($dps['amount_cents'] <= 0) {
            throw new InvalidArgumentException('Valor da nota precisa ser maior que zero.');
        }
        if (!isset(self::SIMPLES_OPTION[$dps['regime']])) {
            throw new InvalidArgumentException('Regime tributário da Connect não informado.');
        }
        $takerDoc = (string)preg_replace('/\D/', '', $dps['taker']['document']);
        if (strlen($takerDoc) !== 14) {
            throw new InvalidArgumentException('O condomínio precisa de CNPJ para receber a nota.');
        }
        if (!preg_match('/^\d{6}$/', $dps['service_code'])) {
            throw new InvalidArgumentException('Código de tributação nacional (cTribNac) com 6 números.');
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = false;
        $root = $doc->createElementNS(DpsXml::NS, 'DPS');
        $root->setAttribute('versao', DpsXml::LAYOUT_VERSION);
        $doc->appendChild($root);
        $inf = self::add($doc, $root, 'infDPS');
        $inf->setAttribute('Id', DpsXml::id($dps['city_code'], $dps['provider_cnpj'], $dps['series'], $dps['number']));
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
        if (!empty($dps['municipal_registration'])) {
            self::add($doc, $prest, 'IM', DpsXml::text((string)$dps['municipal_registration'], 15));
        }
        $reg = self::add($doc, $prest, 'regTrib');
        self::add($doc, $reg, 'opSimpNac', self::SIMPLES_OPTION[$dps['regime']]);
        if ($dps['regime'] === 'simples') {
            self::add($doc, $reg, 'regApTribSN', '1');   // tributos federais e municipal apurados pelo Simples
        }
        self::add($doc, $reg, 'regEspTrib', '0');

        $toma = self::add($doc, $inf, 'toma');
        self::add($doc, $toma, 'CNPJ', $takerDoc);
        self::add($doc, $toma, 'xNome', DpsXml::text($dps['taker']['name'], 150));
        $ibscbs = $dps['ibscbs'] ?? null;
        if ($ibscbs !== null) {
            self::add($doc, $inf, 'indDest', '0');
        }

        $serv = self::add($doc, $inf, 'serv');
        $loc = self::add($doc, $serv, 'locPrest');
        self::add($doc, $loc, 'cLocPrestacao', $dps['city_code']);
        $cServ = self::add($doc, $serv, 'cServ');
        self::add($doc, $cServ, 'cTribNac', $dps['service_code']);
        self::add($doc, $cServ, 'xDescServ', DpsXml::text($dps['description'], 2000));
        if (!empty($dps['nbs_code'])) {
            self::add($doc, $cServ, 'cNBS', (string)$dps['nbs_code']);
        }

        $valores = self::add($doc, $inf, 'valores');
        $vServPrest = self::add($doc, $valores, 'vServPrest');
        self::add($doc, $vServPrest, 'vServ', DpsXml::money($dps['amount_cents']));
        $trib = self::add($doc, $valores, 'trib');
        $tribMun = self::add($doc, $trib, 'tribMun');
        self::add($doc, $tribMun, 'tribISSQN', '1');      // operação tributável
        self::add($doc, $tribMun, 'tpRetISSQN', '1');     // não retido: o condomínio não é substituto
        if (!empty($dps['iss_rate']) && $dps['regime'] !== 'mei') {
            self::add($doc, $tribMun, 'pAliq', self::rate((string)$dps['iss_rate']));
        }
        $tot = self::add($doc, $trib, 'totTrib');
        if ($dps['regime'] === 'simples' && !empty($dps['simples_rate'])) {
            self::add($doc, $tot, 'pTotTribSN', self::rate((string)$dps['simples_rate']));
        } else {
            self::add($doc, $tot, 'indTotTrib', '0');
        }

        if ($ibscbs !== null) {
            $ibs = self::add($doc, $inf, 'IBSCBS');
            self::add($doc, $ibs, 'finNFSe', '0');
            self::add($doc, $ibs, 'indFinal', '0');
            self::add($doc, $ibs, 'cIndOp', $ibscbs['operation_code']);
            $v = self::add($doc, $ibs, 'valores');
            $t = self::add($doc, $v, 'trib');
            $g = self::add($doc, $t, 'gIBSCBS');
            self::add($doc, $g, 'CST', $ibscbs['cst']);
            self::add($doc, $g, 'cClassTrib', $ibscbs['class_code']);
        }
        return (string)$doc->saveXML($doc->documentElement);
    }

    /** Percentual com ponto e duas casas (regra pura): "6,00" ou "6" → "6.00". */
    public static function rate(string $value): string
    {
        return number_format((float)str_replace(',', '.', $value), 2, '.', '');
    }

    private static function add(DOMDocument $doc, DOMElement $parent, string $name, ?string $value = null): DOMElement
    {
        $element = $doc->createElementNS(DpsXml::NS, $name);
        if ($value !== null) {
            $element->appendChild($doc->createTextNode($value));
        }
        $parent->appendChild($element);
        return $element;
    }
}
