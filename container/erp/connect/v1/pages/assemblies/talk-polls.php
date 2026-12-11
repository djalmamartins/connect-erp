<?php
/**
 * Enquetes dos grupos do WhatsApp ligadas à assembleia (ADR 0825): guardadas como prova, fora da apuração.
 * Placar com o último voto de cada pessoa e o histórico de todos os votos com o hash de cada um.
 * @var list<array> $polls @var callable $icon
 */
$stamp = static fn (string $d): string => date('d/m/Y H:i', strtotime($d) ?: time());
$phone = static function (?string $p): string {
    $d = preg_replace('/\D/', '', (string)$p) ?? '';
    return preg_match('/^(?:55)?(\d{2})(\d{4,5})(\d{4})$/', $d, $m) ? "({$m[1]}) {$m[2]}-{$m[3]}" : $d;
};
?>
<section class="erp-card" aria-labelledby="as-polls-title">
    <div class="erp-card__head"><div><h2 id="as-polls-title">Enquetes do WhatsApp</h2><p>Feitas nos grupos pelo Connect Talk e guardadas como prova. Não entram na apuração oficial da assembleia.</p></div></div>
    <div class="erp-alert" role="note"><?= $icon('info') ?><div><strong>Registro de prova, não voto oficial.</strong>O WhatsApp não confirma a unidade de quem votou, a presença nem a procuração. Cada voto e cada troca de voto ficam guardados com a hora e um código de conferência (hash).</div></div>
    <?php foreach ($polls as $p): ?>
        <article class="erp-stack" aria-label="<?= $this->e($p['question']) ?>">
            <h3><?= $this->e($p['question']) ?></h3>
            <p class="erp-muted"><?= $this->e(trim(($p['group_name'] ? 'Grupo ' . $p['group_name'] . ' · ' : '') . 'enviada em ' . $stamp($p['sent_at']) . ($p['created_by_name'] ? ' por ' . $p['created_by_name'] : '')
                . ($p['item'] !== null ? ' · item ' . $p['item']['position'] . ': ' . $p['item']['title'] : '') . ($p['multiple'] ? ' · várias escolhas' : ''))) ?></p>
            <div class="erp-table-wrap" role="region" tabindex="0" aria-label="Placar"><table class="erp-table">
                <thead><tr><th scope="col">Opção</th><th scope="col">Votos (último de cada pessoa)</th></tr></thead>
                <tbody><?php foreach ($p['tally']['options'] as $option => $n): ?><tr><td><?= $this->e((string)$option) ?></td><td><?= (int)$n ?></td></tr><?php endforeach; ?></tbody>
                <tfoot><tr><th scope="row">Pessoas que votaram</th><td><?= (int)$p['tally']['voters'] ?></td></tr></tfoot>
            </table></div>
            <?php if ($p['history'] !== []): ?>
                <details><summary>Histórico dos votos (<?= count($p['history']) ?>)</summary>
                    <div class="erp-table-wrap" role="region" tabindex="0" aria-label="Histórico dos votos"><table class="erp-table">
                        <thead><tr><th scope="col">Quando</th><th scope="col">Quem (WhatsApp)</th><th scope="col">Telefone</th><th scope="col">Unidade no ERP</th><th scope="col">Escolha</th><th scope="col">Conferência</th></tr></thead>
                        <tbody><?php foreach ($p['history'] as $v): ?><tr>
                            <td class="erp-nowrap"><?= $this->e($stamp($v['voted_at'])) ?></td>
                            <td><?= $this->e($v['voter'] !== '' ? $v['voter'] : '—') ?></td>
                            <td class="erp-nowrap"><?= $this->e($v['phone'] ? $phone($v['phone']) : 'não informado') ?></td>
                            <td><?= $this->e($v['unit'] ?? 'não identificada') ?></td>
                            <td><?= $this->e($v['options'] === [] ? 'tirou o voto' : implode(', ', $v['options'])) ?></td>
                            <td><code title="<?= $this->e($v['hash']) ?>"><?= $this->e(substr($v['hash'], 0, 12)) ?>…</code></td>
                        </tr><?php endforeach; ?></tbody>
                    </table></div>
                </details>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</section>
