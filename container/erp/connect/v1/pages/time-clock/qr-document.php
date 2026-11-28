<?php
/**
 * QR code do ponto para imprimir e colar na portaria (CN-015, ADR 0697). Só vale perto do prédio (até 300 m), como
 * reserva quando o GPS está fraco dentro do prédio. Trocar o QR na tela do ponto invalida o impresso antes.
 * @var ?string $qrSvg @var string $qrCondo @var array{token:string, content:string, has_point:bool, radius_m:?int} $qr
 */
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>QR code do ponto · <?= $this->e($qrCondo) ?></title>
    <style>
        @page { size: A4 portrait; margin: 18mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Inter, Arial, sans-serif; color: #1f1a29; background: #fff; }
        .sheet { max-width: 640px; margin: 24px auto; padding: 36px; border: 3px solid #b8901f; border-radius: 24px; text-align: center; }
        h1 { font-size: 30px; margin: 0 0 6px; }
        h2 { font-size: 20px; margin: 0 0 24px; color: #5a3aa6; font-weight: 600; }
        .qr svg { width: 320px; height: 320px; }
        p { font-size: 16px; line-height: 1.5; margin: 18px 0 0; }
        small { display: block; margin-top: 24px; color: #6d6577; font-size: 12px; }
        .actions { text-align: center; margin: 16px; font-size: 14px; color: #6d6577; }
        @media print { .actions { display: none; } .sheet { margin: 0 auto; } }
    </style>
</head>
<body>
<div class="actions">Para imprimir, use o Imprimir do navegador (Ctrl+P no Windows, ⌘P no Mac). Cole na portaria, perto da entrada.</div>
<div class="sheet">
    <h1>Ponto dos funcionários</h1>
    <h2><?= $this->e($qrCondo) ?></h2>
    <div class="qr"><?= $qrSvg ?? '' ?></div>
    <p>Abra o app <strong>Connect Ponto</strong> e toque em <strong>Ler QR code da portaria</strong> quando o GPS estiver fraco dentro do prédio.</p>
    <small>Este QR só vale a até 300 metros do prédio. Não serve de longe nem por foto enviada a outra pessoa: o app confere a localização.</small>
</div>
</body>
</html>
