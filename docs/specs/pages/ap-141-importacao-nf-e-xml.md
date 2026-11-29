# AP-141 — Importação NF-e (xml)

- **Domínio:** importacoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/importacoes/importac`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0058, 0074, 0079, 0086 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: importar a NF-e em XML de um fornecedor e gerar as contas a pagar depois da prévia, sem consultar a SEFAZ.

## Campos, controles, filtros, colunas e links
FEITO (tela única das importações, ADR 0079): arquivo XML, conta de despesa (analítica ativa) e vencimento opcional
(só vale para a nota sem duplicata). A prévia mostra a nota, o emitente e uma linha por duplicata.

## Modelo de dados e dependências
FEITO (ADR 0086): lê o XML com segurança, sem consulta externa; a assinatura digital não é conferida.
- O emitente precisa ser fornecedor já cadastrado (pelo CNPJ/CPF); não é criado sozinho.
- As duplicatas (até 120) precisam somar o líquido, ou o total quando não há líquido.
- Aplicar gera uma conta a pagar por duplicata ("NF-e 123 Fornecedor — 1/2", documento "NF 123/1"), com o fornecedor
  e o `import_id`. As retenções (ISS, IRRF, INSS) não são lançadas aqui; a alíquota de referência fica em Impostos
  (AP-164).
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
  `ImportsHardeningTest.php`, `ErpImportScreensTest.php` e `NfeParserTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Conferir a assinatura digital e consultar a nota na SEFAZ ficam para depois (ADR 0086).
- Verificação manual no Mac.
