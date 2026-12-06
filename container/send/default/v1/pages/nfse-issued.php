<?php
/**
 * Nota fiscal (NFS-e) da taxa do condomínio para quem pagou (ADR 0764). Sai uma vez, quando a Receita autoriza a nota.
 * Variáveis: $first_name, $condominium, $unit_label, $nfse_number, $access_code, $amount, $paid_on, $test, $query_url.
 */
$isTest = ($test ?? '') === '1';
$this->layout('default', ['subject' => 'Nota fiscal da taxa do condomínio', 'preheader' => 'A nota fiscal do pagamento da unidade ' . ($unit_label ?? '') . ' foi emitida.']);
?>
<p style="margin:0 0 16px;">Olá, <?= $this->e($first_name) ?>.</p>
<p style="margin:0 0 16px;">O <?= $this->e($condominium) ?> emitiu a nota fiscal de serviço (NFS-e) do pagamento da unidade <?= $this->e($unit_label ?? '') ?>.</p>
<?php if ($isTest): ?>
<p style="margin:0 0 16px;"><strong>Nota de teste:</strong> emitida no ambiente de teste da Receita, sem valor fiscal.</p>
<?php endif; ?>
<?php $this->insert('partials/box', ['rows' => array_values(array_filter([
    ($nfse_number ?? '') !== '' ? ['Número da nota', $nfse_number] : null,
    ['Valor pago', $amount ?? ''],
    ['Pago em', $paid_on ?? ''],
]))]); ?>
<p style="margin:0 0 8px;">Chave de acesso, para consultar a nota no Portal Nacional da NFS-e:</p>
<?php $this->insert('partials/box', ['rows' => [['Chave de acesso', $access_code ?? '']], 'mono' => true]); ?>
<?php if (($query_url ?? '') !== ''): ?>
<?php $this->insert('partials/button', ['label' => 'Consultar a nota no portal', 'href' => $query_url]); ?>
<?php endif; ?>
<?php $this->insert('partials/note', ['text' => 'Você recebe este e-mail porque pagou a taxa desta unidade. A nota fica guardada pela administração; se precisar de uma cópia, fale com a administração.']); ?>
