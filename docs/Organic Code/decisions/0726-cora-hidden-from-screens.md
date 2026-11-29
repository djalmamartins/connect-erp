# 0726 — Cora fora das telas (código inativo)

- Status: Aceito
- Data: 29/11/2026
- Origem: lista de melhorias do lançamento (29/11/2026) e pendência da ficha AP-171. O Djalma cancelou a Cora em
  21/11/2026 (Cora Pro pago); o código ficou inativo (ADR 0322) e a cobrança da v1.0 é só pelo Banco Inter.

## Decisão

1. `BankCredentials::OFFERED_IN_SCREEN` lista os bancos que a tela de Integrações oferece: Inter e Sicoob. A tela
   (`OperationScreens`) filtra as contas por essa lista; contas com código 403 não aparecem mais para ligar.
2. O quadro de bancos de `IntegrationStatus` (tela e `GET /api/v1/integrations`) deixa de listar a Cora; a nota fala
   só de Inter e Sicoob.
3. Os textos das telas de Integrações e de Boletos não citam mais a Cora; o artigo "Ligar a cobrança pela Cora" da
   Central de Ajuda volta a rascunho (não aparece no site) e o artigo do Sicoob cita o card novo.
4. O código da Cora fica (adaptador, cofre, terminal `tools/bank-credentials.php` e testes), como decidido no ADR 0322.
   Voltar a oferecer a Cora é só pôr o nome de volta em `OFFERED_IN_SCREEN`, desfazer o rascunho do artigo e
   devolver a linha do quadro.

## Testes

`tests/legacy/Unit/CoraHiddenFromScreensTest.php`: a lista da tela não tem a Cora, o adaptador continua no código, o
quadro e os textos visíveis não citam a Cora e o artigo está em rascunho.
