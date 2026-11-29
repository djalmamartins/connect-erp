# 0731 — Tempo de atendimento dos chamados fora do alcance da imobiliária parceira

- Status: Aceito
- Data: 29/11/2026
- Origem: lista de melhorias do lançamento (29/11/2026) e pendência aberta desde o ADR 0343, que ficou nas fichas
  AP-148 e no ROADMAP: `GET /api/v1/reports/ticket-service-times` exigia só `erp.access`.

## Contexto

A imobiliária parceira tem `erp.access` e acesso aos condomínios das unidades dela, mas vê só os chamados que ela
mesma abriu (ADR 0343). O relatório de tempo de atendimento resume todos os chamados do condomínio por área e
prioridade. Não traz nome nem texto do chamado, mas mostra quantos chamados existem e quanto a Connect demora,
o que a imobiliária não vê em nenhuma outra tela.

## Decisão

`Erp\TicketServiceTimes::build` usa a mesma regra do Help Desk (`TicketService::seesCondominium`): para a
imobiliária parceira responde como condomínio fora do escopo (404), antes de consultar os chamados. A equipe segue
igual: `erp.access` e o condomínio no escopo.

## Testes

`tests/legacy/Integration/TicketServiceTimesTest.php::testPartnerAgencyGetsNoSummaryEvenInGrantedCondominium`.
