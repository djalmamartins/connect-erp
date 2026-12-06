# 0778 — Certidão de débitos com o proprietário e declaração de quitação do inquilino

- Status: Aceito
- Data: 06/12/2026
- Pedido: Djalma, 06/12/2026 15:39 (Brasília): com só o proprietário, a certidão sai com a unidade, o nome e o CPF
  do proprietário dizendo que está tudo em dia; e a imobiliária pede a do inquilino: "o inquilino tal cumpriu com
  todas as cotas condominiais referente até aquela data", mesmo que o proprietário esteja em débito. Ele mandou o
  modelo que a Connect usa hoje (Termo de nada consta) e aprovou a prévia com o CPF inteiro no papel.

## Contexto

- A certidão negativa (ADR 0044, 0638) só dizia "nada consta" da unidade, sem o dono nem o CNPJ e o endereço do
  condomínio, que o modelo da Connect traz.
- Regra de 22/11 (ADR 0638): a CND da unidade nunca sai com débito. O débito do condomínio acompanha a unidade
  (Código Civil, art. 1.345), então uma CND "do inquilino" com débito do proprietário contrariaria a regra.
- Lei 8.245/91: o inquilino paga as despesas ordinárias (art. 23, XII e § 1º); o proprietário, as extraordinárias
  (art. 22, X). O sistema já sabe quais contas são do inquilino (ADR 0683, `ResidentPortal::payerFilter`).

## Decisão

- Certidão de débitos: grava os proprietários da unidade na data (vínculo ativo, dentro do início e do fim) com o
  CPF/CNPJ formatado e o condomínio (CNPJ e endereço). Com isso, a tela e a impressão saem no modelo "Termo de nada
  consta" (Lei 4.591/64, art. 4º, parágrafo único; CC art. 1.345; válida só até a data). Certidões antigas, sem os
  proprietários gravados, continuam com o texto antigo. O PDF do app também cita os proprietários.
- Novo tipo `tenant_quittance`, "Declaração de Quitação do Inquilino", emitido pela equipe na tela Comprovante de
  quitação (escolha Unidade ou Inquilino), sem página nova e sem permissão nova (erp.unit_documents.*):
  - inquilino = vínculo "inquilino" da unidade (atual ou antigo); período do início da locação (ou um "desde" depois
    dele) até o fim da locação ou a data de referência;
  - contas = as do ADR 0683 com vencimento no período; com alguma vencida em aberto na data, recusa (auditada);
    sem nenhuma paga, recusa;
  - o texto diz em destaque que não é certidão negativa da unidade e não atesta as contas do proprietário. Assim a
    regra do ADR 0638 continua intacta.
- CPF/CNPJ inteiro no papel (quem recebe é o próprio interessado ou a imobiliária dele). A verificação pública
  continua sem nome, CPF, unidade ou valores (ADR 0098).
- Migration 20261206_1950 (enum e Studio > Versões), ERP 1.9.43.

## Consequências

- Inquilino sem início da locação no cadastro: a equipe informa o "Desde" na tela.
- Conta sem pagador numa unidade sem responsável definido não entra como do inquilino (mesma regra do app).
- Testes: `tests/legacy/Unit/TenantQuittanceTest.php` e `tests/legacy/Integration/TenantQuittanceIntegrationTest.php`.
