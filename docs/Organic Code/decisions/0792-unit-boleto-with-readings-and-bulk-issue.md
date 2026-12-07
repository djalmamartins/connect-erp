# 0792 — Um boleto só por unidade com a água e o gás já faturados, e emissão em lote na Prévia

Status: Aceito · Data: 07/12/2026 · ERP 1.9.54

## Contexto
Djalma (06/12/2026, print do "Emitir boleto" do Residencial Belas Artes): a unidade 101 aparecia com quatro contas
separadas (Taxa Condominial vence 10/12, duas águas e o gás vencendo 16/12): "aqui devia já estar tudo junto". A água e o
gás tinham sido faturados nas Leituras antes de a fatura do mês existir, então não receberam `bundle_invoice_type_id`
(ADR 0787) e cada conta saía no próprio boleto. Ele pediu também, na Prévia da cobrança do mês (CN-025), marcar as
unidades conferidas e emitir todos os boletos de uma vez.

## Decisão
1. **Leitura sem fatura escolhida entra na fatura principal**: no boleto da conta de fatura (ADR 0331), entram também as
   contas de leitura da mesma unidade e competência sem `bundle_invoice_type_id`, quando a fatura é a principal do mês
   (a mensal primeiro, depois a mais antiga não cancelada). "Boleto separado" passa a ser gravado na leitura
   (`erp_meter_readings.own_boleto = 1`, migration 20261207_0050) e fica de fora.
2. **Emitir boleto escolhendo a água ou o gás** emite o boleto único da fatura da unidade (`anchorFor`).
3. **Lista do "Emitir boleto"** (`GET /api/v1/bank-charges/issuable`): a conta da fatura com a soma do que vai junto e
   sem as acompanhantes; contas sem fatura aparecem sozinhas.
4. **Emissão em lote na Prévia** (`POST /api/v1/bank-charges/units`, `erp.bank_charges.manage`): marcar unidades
   (com "marcar todas") e emitir; cada unidade recebe um boleto com o valor final e o vencimento da fatura, em lotes de
   20. Só dá para marcar unidade com tudo emitido (sem fatura em preparação nem leitura por faturar). Unidade que já tem
   boleto não ganha outro; conta com boleto recusado fica de fora e é contada.

5. **Nunca cobrar duas vezes** (Djalma: "não pode cobrar dobrado"; a 101 tinha duas águas de 0,272 e 0,277 m³ no
   mesmo mês): um relógio ativo por unidade e tipo no cadastro (regra `unique` com `where` fixo `status = 'active'`);
   o Faturar recusa unidade com duas leituras do mesmo tipo em relógios ativos e diz qual é; relógio excluído não é
   cobrado (nem entra na Prévia). Troca de relógio continua valendo (o antigo fica inativo). A Prévia marca "Em dobro?"
   com duas contas de água, gás ou energia na unidade.

## Consequências
- O vencimento do boleto é o da fatura; o vencimento próprio da conta de água/gás fica só no lançamento.
- Unidade com "Bloquear unificação de boletos" continua com um boleto por conta.
- Boleto já emitido não muda: a água faturada depois de emitir o boleto da fatura sai em boleto próprio.
