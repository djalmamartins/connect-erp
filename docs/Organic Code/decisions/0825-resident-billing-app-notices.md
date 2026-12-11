# 0825 — Avisos do boleto no aplicativo do morador (push) e primeiro aviso de atraso com 5 dias (ERP 1.11.12)

Data: 11/12/2026 · Situação: Aceito

## Contexto
O Djalma perguntou o que o morador recebe entre o lançamento do boleto (ex.: dia 1º) e o vencimento (ex.: dia 10).
Na ERP 1.11.11: e-mail "boleto disponível" quando o "Enviar aos moradores" entrega (ADR 0801), nada do dia 2 ao 9,
e-mail "vence hoje" no dia e e-mails de atraso com 10, 15, 30, 45 e 60 dias (ADR 0601). O push do app do morador só
existia para chamados (ADR 0641/0642); boleto não gerava aviso no app.

Decisão do Djalma (11/12/2026, 18:20 BRT): "A gente vai mandar o boleto avisando que chegou, aí notifica no aplicativo
e chega no e-mail falando que o boleto está disponível. No dia do vencimento, ele avisa: olha, seu boleto venceu hoje.
Aí, já em sequência, com 5 dias ele avisa, depois com 15, 30, 45 e aí 60 dias." Sem lembrete antes do vencimento.
Exceção aprovada ao escopo congelado.

## Decisão
1. Marcos de atraso: `ResidentEmailPolicy::MILESTONES = [5, 15, 30, 45, 60]` (era 10 no primeiro). Mesma tolerância de
   3 dias se o cron falhar. As rotinas de inadimplência do Meu Dia usam os mesmos marcos
   (`MyDayRoutines::DELINQUENCY_MILESTONES = ResidentEmailPolicy::MILESTONES`).
2. Tabela `resident_billing_notices` (migration `20261211_2130`) e `Source\Services\Resident\ResidentBillingNotices`:
   aviso no app para `ready` (boleto disponível), `due_today` e `overdue`, com a mesma chave do e-mail (não repete).
   - Disponível: em `ChargeDispatches::claimOne` (Enviar aos moradores, junto do e-mail `charge.ready`) e em
     `BillingDispatches::build` (envio do mês pela API oficial da Meta, para toda unidade da lista, com ou sem WhatsApp).
     Chave `charge.ready:{bank_charge_id}`: os dois caminhos não duplicam.
   - Vence hoje e atraso: em `ResidentChargeNotices::run` (cron diário), depois de gravar o e-mail.
   - Falha no aviso do app é registrada no log e não desfaz o e-mail nem o envio.
3. Quem recebe: conta no app (`erp_residents.user_id`), vínculo ativo e em vigor, que vê os boletos: proprietário e
   responsável financeiro sempre; inquilino só com `erp_units.billing_responsible = 'inquilino'`. Com a função Boletos
   desligada no portal do condomínio, ninguém recebe.
4. Push: `ResidentPush::dispatch` (cron de minuto, `CONNECT_RESIDENT_PUSH=expo`) envia também os pendentes da tabela
   nova; `data.path` = `/boletos/{entry_id}` (no celular abre Financeiro). Texto sem valor nem linha digitável.
5. Sininho do app (`ResidentFeed`): "Boleto disponível" e "Seu boleto vence hoje" dos últimos 30 dias. O atraso já
   aparece como "Conta vencida".
6. E-mail: nenhum tipo novo (ADR 0601 continua); só o primeiro marco de atraso muda de 10 para 5 dias.

## Consequências
- Boleto que já tinha passado do marco de 10 dias na troca não recebe o aviso de 5 (só o de 15 em diante).
- Push só sai na produção com `CONNECT_RESIDENT_PUSH=expo` no `.env` e a chave do Modo de teste ligada (ADR 0728).
- O "boleto disponível" depende do envio (Enviar aos moradores ou envio agendado pela Meta); emitir o boleto sozinho
  não avisa ninguém.
- Lembrete antes do vencimento fica fora (decisão do Djalma); se voltar, entra como item da versão 2.
