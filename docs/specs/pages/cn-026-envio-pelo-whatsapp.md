# CN-026 — Envio pelo WhatsApp

- Rota: `/erp/cobranca/envio-pelo-whatsapp` (Panel + `BillingDispatchScreens`, template `pages/collections/whatsapp-dispatch`)
- API da equipe: `GET|POST /api/v1/billing-dispatches`, `GET /api/v1/billing-dispatches/preview`, `GET /api/v1/billing-dispatches/{id}`,
  `POST /api/v1/billing-dispatches/{id}/cancel` (`BillingDispatches`)
- API do Talk: `POST /api/v1/talk/billing-dispatches/claim`, `POST /api/v1/talk/billing-dispatches/{id}/results`,
  `GET /api/v1/talk/billing-dispatches/{id}/items/{item}/pdf` (escopo `billing.dispatch`)
- Situação: CONFIRMADA (pedido do Djalma em 07/12/2026; ADR 0800)
- Permissões: ver `erp.access` + `erp.bank_charges.view`; agendar e cancelar `erp.bank_charges.manage`.

## Conteúdo

Exige um condomínio na barra superior. Filtro: competência da prévia (padrão: o mês de hoje).

- Prévia: boletos em aberto, quantos vão pelo WhatsApp, unidades sem autorização (com a lista) e já enviados.
- Agendar envio: competência e dia e hora (até 90 dias).
- Envios do condomínio: competência, hora, situação, boletos, enviados, entregues, lidos, falhas, quem agendou e Cancelar
  (só agendado).
- Detalhe (`?envio=ID`): cada boleto com unidade, destinatário, telefone mascarado, vencimento, valor, situação e motivo.

## Regras

- Destinatário: responsável financeiro e, sem ele, proprietário, ativo, no período, com "Recebe boleto pelo WhatsApp"
  e telefone com DDD. Um por boleto.
- Boletos: registrados no banco e em aberto da competência, na hora em que o Talk pega. Já enviados num envio anterior do
  mesmo mês não repetem.
- Um envio agendado ou enviando por condomínio e mês. Cancelar só antes de o Talk pegar.
- Situação de cada boleto só avança; fim do envio marca "não enviado" no que ficou na fila.
- Só condomínios do escopo (ADR-002); fora = 404.

## Testes

- `tests/legacy/Integration/BillingDispatchesTest.php`, `tests/legacy/Unit/BillingDispatchRoutesTest.php`, `tests/erp/render-smoke.php`.
