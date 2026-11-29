# AP-041 — Relógios

- **Domínio:** leituras
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/leitura/relogio/list`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0045, 0299, 0695 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: cadastrar os relógios (medidores) de água, gás e energia de cada unidade, base das leituras (AP-042).

## Campos, controles, filtros, colunas e links
FEITO (lista e formulário do motor de cadastros, condomínio da barra superior):
- Campos: unidade, tipo (água, gás ou energia), número (único por tipo no condomínio), data de instalação e leitura
  inicial.
- Inativar em lote os relógios parados (sem leitura no período e sem leitura por cobrar), com prévia e motivo
  (ADR 0299).

## Modelo de dados e dependências
FEITO: cadastro `meters` em `Definitions.php` (permissão `erp.meters`). Unidade com relógio não pode ser excluída.
A leitura inicial é a "anterior" da primeira leitura; troca de relógio = relógio novo.
- API: `GET/POST /api/v1/meters`, `GET/PUT/DELETE /api/v1/meters/{id}` (motor de cadastros, ADR 0014) e
  `POST /api/v1/meters/deactivate-idle` (ADR 0299).

## Permissões e segurança
FEITO: `erp.meters.view` para ver e `erp.meters.manage` para cadastrar, alterar e inativar; escopo por condomínio (404 fora dele); tudo auditado; CSRF nas gravações. A tela some do menu
de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos (leituras de água e gás nos condomínios de teste, ADR 0640)
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/MeterReadingsTest.php`, `MeterDeactivationTest.php` e `tests/legacy/Integration/MeterReadingsIntegrationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.
