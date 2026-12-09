<?php
/**
 * Aviso de férias para imprimir e o funcionário assinar (CN-027, ADR 0809; CLT art. 135: por escrito, com 30 dias de
 * antecedência, e o funcionário dá ciência). Papel timbrado padrão (ADR 0754). O empregador é o condomínio.
 * @var array<string, mixed> $vacation EmployeeVacations::find()
 */
$v = $vacation;
$br = static fn (?string $d): string => $d ? date('d/m/Y', (int)strtotime($d)) : '—';
$c = $v['condominium'];
$place = trim(implode(' - ', array_filter([(string)($c['city'] ?? ''), (string)($c['state'] ?? '')])));
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Aviso de férias · <?= $this->e($v['employee']['name']) ?></title>
    <style>
        @page { size: A4 portrait; margin: 16mm 16mm <?= \Source\Support\Letterhead::BOTTOM_MARGIN_PX ?>px; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "DejaVu Sans", Arial, sans-serif; color: #1f2a28; font-size: 11pt; line-height: 1.6; background: #fff; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 24px 16px; }
        <?= \Source\Support\Letterhead::css() ?>
        h1 { font-size: 15pt; margin: 22px 0 16px; text-align: left; color: #0b3d2e; letter-spacing: .5px; }
        .meta { width: 100%; border-collapse: collapse; margin: 0 0 18px; }
        .meta td { padding: 6px 8px; border: 1px solid #e2e8e5; vertical-align: top; text-align: left; }
        .meta small { display: block; color: #6b7a75; font-size: 8pt; text-transform: uppercase; }
        p { margin: 0 0 12px; text-align: left; }
        .sign { width: 100%; margin-top: 48px; border-collapse: collapse; }
        .sign td { width: 50%; padding: 0 12px; text-align: left; vertical-align: top; }
        .sign .line { border-top: 1px solid #1f2a28; padding-top: 6px; font-size: 9.5pt; }
        .hint { margin: 0 0 16px; padding: 8px 10px; border-left: 4px solid #c99a22; background: #fbf6e9; font-size: 10pt; }
        @media print { .hint { display: none; } .wrap { padding: 0; } }
    </style>
</head>
<body>
<div class="wrap">
    <p class="hint">Para imprimir, use o Imprimir do navegador (Ctrl+P no Windows, ⌘P no Mac). Entregue ao funcionário até <?= $this->e($br($v['notice_deadline'])) ?>, peça a assinatura e registre o aviso na tela de Férias.</p>
    <?= \Source\Support\Letterhead::head() ?>
    <h1>Aviso de férias</h1>
    <table class="meta" role="presentation">
        <tr><td><small>Empregador</small><?= $this->e((string)$c['legal_name']) ?><?= !empty($c['document']) ? ' · CNPJ ' . $this->e((string)$c['document']) : '' ?></td>
            <td><small>Funcionário</small><?= $this->e($v['employee']['name']) ?> · <?= $this->e($v['employee']['job']) ?><br>CPF <?= $this->e((string)$v['employee']['document_masked']) ?> · admissão <?= $this->e($br($v['employee']['hired_on'])) ?></td></tr>
    </table>
    <p>Comunicamos, nos termos do art. 135 da Consolidação das Leis do Trabalho, que as suas férias referentes ao período aquisitivo de
        <strong><?= $this->e($br($v['accrual_start'])) ?> a <?= $this->e($br($v['accrual_end'])) ?></strong> serão concedidas de
        <strong><?= $this->e($br($v['starts_on'])) ?> a <?= $this->e($br($v['ends_on'])) ?></strong>, <?= (int)$v['days'] ?> dias corridos, com retorno ao trabalho em
        <strong><?= $this->e($br($v['returns_on'])) ?></strong>.</p>
    <?php if ((int)$v['sold_days'] > 0): ?>
        <p>Conforme o seu pedido, <?= (int)$v['sold_days'] ?> dias deste período serão convertidos em abono pecuniário (art. 143 da CLT).</p>
    <?php endif; ?>
    <p>A remuneração das férias, acrescida de um terço, será paga até <strong><?= $this->e($br($v['payment_deadline'])) ?></strong> (art. 145 da CLT).</p>
    <p><?= $this->e($place !== '' ? $place . ', ' : '') ?>_____ de ____________________ de ________.</p>
    <table class="sign" role="presentation">
        <tr><td><div class="line"><?= $this->e((string)$c['legal_name']) ?><br>Empregador (síndico ou representante)</div></td>
            <td><div class="line">Ciente: <?= $this->e($v['employee']['name']) ?><br>Data: ____/____/________</div></td></tr>
    </table>
</div>
</body>
</html>
