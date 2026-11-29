# AP-143 — Frações Ideais (Planilha)

- **Domínio:** importacoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/importacoes/importac`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0058, 0074, 0140, 0285 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: carregar a fração ideal de todas as unidades de uma vez por planilha.

## Campos, controles, filtros, colunas e links
FEITO:
- Planilha CSV (separador `;` ou `,`, UTF-8 ou ISO-8859-1) ou XLSX (primeira aba, sem DOCTYPE), até 2 MB e 5.000
  linhas, com cabeçalho; valores em reais (1.234,56), datas DD/MM/AAAA ou AAAA-MM-DD, competência MM/AAAA.
- Colunas: unidade (pelo rótulo) e fração (0,0125 ou 1,25%). A planilha precisa trazer todas as unidades ativas, sem
  repetir, com soma 1 dentro da tolerância (AP-166, padrão 0,0001). A prévia mostra a soma.

## Modelo de dados e dependências
FEITO: grava a fração nas unidades (AP-003), cada uma auditada; tudo ou nada. Para ajustar à mão, a grade da AP-167
(ADR 0140).
- Duas etapas (ADR 0058): `POST /api/v1/imports/preview` (multipart) lê o arquivo inteiro e devolve o erro de cada
  linha sem gravar; `POST /api/v1/imports/{id}/apply` relê o arquivo guardado, confere o sha256, valida de novo e grava
  tudo numa transação (uma linha com erro desfaz tudo). Lista e detalhe: `GET /api/v1/imports` e `GET /api/v1/imports/{id}`.
- O mesmo arquivo não entra duas vezes (condomínio, tipo e sha256); já aplicado = 409. O arquivo fica em
  `storage/private/imports/`, fora da pasta pública.
- Resumo das importações (ADR 0284): `GET /api/v1/reports/imports`; prévias paradas são descartadas em lote por
  `POST /api/v1/imports/discard-stale` (ADR 0285).

## Permissões e segurança
FEITO: `erp.imports.view` para ver e `erp.imports.manage` para enviar e aplicar, mais `erp.units.manage`; escopo por condomínio;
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
