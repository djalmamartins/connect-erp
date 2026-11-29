# AP-144 — Lançamentos (Planilha)

- **Domínio:** importacoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/importacoes/importac`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0031, 0058, 0074, 0285 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: lançar receitas e despesas em lote por planilha, com a prévia de cada linha antes de gravar.

## Campos, controles, filtros, colunas e links
FEITO:
- Planilha CSV (separador `;` ou `,`, UTF-8 ou ISO-8859-1) ou XLSX (primeira aba, sem DOCTYPE), até 2 MB e 5.000
  linhas, com cabeçalho; valores em reais (1.234,56), datas DD/MM/AAAA ou AAAA-MM-DD, competência MM/AAAA.
- Colunas obrigatórias: natureza, descrição, valor, competência, vencimento e conta (código de uma conta analítica ativa,
  da mesma natureza).
- Opcionais: pago_em, conta_bancaria (pelo nome; obrigatória se pago), unidade (pelo rótulo), documento e fornecedor
  (pelo CNPJ/CPF).

## Modelo de dados e dependências
FEITO: tipo da importação em `Imports::KINDS`; os lançamentos são gravados pelo `RegistryService` do cadastro de
lançamentos (mesmas regras e auditoria do formulário), com `import_id` para rastreio. A competência fechada (ADR 0031)
recusa a linha.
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
  `ImportsHardeningTest.php`, `ErpImportScreensTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.
