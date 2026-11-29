# AP-140 — Extrato Bancário (OFX)

- **Domínio:** importacoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/importacoes/importac`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0057, 0058, 0074, 0209, 0285, 0318 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: trazer o extrato da conta bancária do condomínio (arquivo OFX ou busca no banco) e conciliar cada linha com os
lançamentos pagos. O extrato não cria nem baixa lançamento.

## Campos, controles, filtros, colunas e links
FEITO:
- Envio do OFX (versão 1 SGML ou 2 XML) com a conta bancária escolhida; a conta do arquivo (ACCTID) precisa ser a
  escolhida, comparando só os dígitos.
- Buscar extrato do banco (ADR 0318, só no sandbox do Inter): período de até 90 dias e até hoje, para contas com
  adaptador; vira a mesma prévia do OFX.
- Fila das linhas pendentes do condomínio; "Resolver" (`?linha=ID#conciliar`) mostra até 20 lançamentos candidatos.

## Modelo de dados e dependências
FEITO: linhas do extrato com FITID; FITID repetido no arquivo recusa o arquivo, e linha já importada por outro extrato
da mesma conta não se repete.
- Conciliação (`ImportRules::match`): lançamento pago ou transferência (ADR 0057) da mesma conta, mesmo sentido, mesmo
  valor e até 3 dias de diferença. Um candidato só = conferida; nenhum ou mais de um = pendente. Nunca escolhe sozinha.
- Pendentes: `GET /api/v1/bank-statement-lines` e `POST /api/v1/bank-statement-lines/{id}/resolve` (ligar a um
  lançamento ou ignorar com nota); nova conferência em lote: `POST /api/v1/bank-statement-lines/rematch` (ADR 0209).
- Busca no banco: `POST /api/v1/imports/bank-statement` (`BankStatementFetch`, token só de leitura do extrato).
- A prévia avisa quando o saldo do OFX não confere com o do sistema.
- Duas etapas (ADR 0058): `POST /api/v1/imports/preview` (multipart) lê o arquivo inteiro e devolve o erro de cada
  linha sem gravar; `POST /api/v1/imports/{id}/apply` relê o arquivo guardado, confere o sha256, valida de novo e grava
  tudo numa transação (uma linha com erro desfaz tudo). Lista e detalhe: `GET /api/v1/imports` e `GET /api/v1/imports/{id}`.
- O mesmo arquivo não entra duas vezes (condomínio, tipo e sha256); já aplicado = 409. O arquivo fica em
  `storage/private/imports/`, fora da pasta pública.
- Resumo das importações (ADR 0284): `GET /api/v1/reports/imports`; prévias paradas são descartadas em lote por
  `POST /api/v1/imports/discard-stale` (ADR 0285).

## Permissões e segurança
FEITO: `erp.imports.view` para ver e `erp.imports.manage` para enviar e aplicar, mais a permissão do destino (`erp.entries.manage`); escopo por condomínio;
tudo auditado, com CSRF no cabeçalho. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela única das importações (`pages/imports/import`, ADR 0074), no condomínio da barra superior: envio com barra
de progresso e conferência de formato e tamanho, colunas obrigatórias e opcionais do tipo, modelo CSV com o cabeçalho,
prévia linha a linha (pronta, com erro, já importada) com o filtro "só as linhas com erro", Aplicar só sem erro e com
confirmação no modal do sistema, e o detalhe `?importacao=ID`. Sem permissão ou sem banco a tela mostra a demonstração.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/ImportsTest.php`,
  `ImportsHardeningTest.php`, `ErpImportScreensTest.php`, `StatementRematchTest.php` e `BankStatementFetchTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- A busca do extrato no banco só foi feita no sandbox do Inter; o contrato da API do banco é INFERIDO (ADR 0318) e
  precisa ser conferido na homologação com a conta real, com aprovação do Djalma.
- Verificação manual no Mac.
