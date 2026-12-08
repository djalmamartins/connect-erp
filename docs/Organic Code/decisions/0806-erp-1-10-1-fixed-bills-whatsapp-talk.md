# ADR 0806 — ERP 1.10.1: contas fixas no Meu Dia e boletos agendados pelo WhatsApp do Talk

- Status: Aceito
- Data: 08/12/2026
- Relacionados: ADR 0804 (versão 1.10.0), ADR 0746 (contas fixas no Meu Dia), ADR 0805 (envio agendado, CN-026);
  Talk ADR 0010 (djalmamartins/talk, PR #18, Talk 1.10.0)

## Contexto

Em 08/12 à noite o Djalma pediu para "continuar versionando 1.10.1" com as contas fixas no Meu Dia e o agendamento dos
boletos pelo WhatsApp, e completou: "isso pode ser feito pelo talk". O código do ERP das duas já estava na main
(PRs #881 e #938, dentro das notas da 1.10.0). Faltava o lado do Talk do envio agendado.

## Decisão

- `VERSION_ERP = "1.10.1"`. Em Studio › Versões, as duas entregas saem das notas da 1.10.0 e viram a 1.10.1
  (migration `20261208_2100_versions_erp_1_10_1`, com down).
- O Talk 1.10.0 (PR #18 do Talk, mesclado em 08/12) faz o envio: o worker `BoletosDoErp` chama
  `POST /api/v1/talk/billing-dispatches/claim` na hora marcada, manda o modelo `boleto_mensal` pelo número da API
  oficial com o PDF e o botão Ver boleto, respeita o limite de 24 h da Meta e devolve o resultado em `.../results`.
- A produção sobe com a 1.10.1 (a 1.10.0 nunca foi ao servidor).

## Consequências

- Para o WhatsApp sair de verdade: aprovar o modelo `boleto_mensal` na Meta, dar o escopo `billing.dispatch` ao token
  do Talk no ERP e ligar `BOLETOS_ERP=on` no Talk do Raspberry Pi.
- O Enviar aos moradores da Prévia (ADR 0801, escopo `dispatches.write`) ainda não tem o lado do Talk; o prompt está em
  `/mnt/project-files/talk/prompt-envio-boletos-talk.md`.
