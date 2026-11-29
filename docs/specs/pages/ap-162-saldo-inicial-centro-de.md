# AP-162 — Saldo Inicial (Centro de

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/financ`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0085, 0144 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: lançar o saldo inicial de cada centro de custo do condomínio, para os relatórios por centro começarem do valor
certo.

## Campos, controles, filtros, colunas e links
FEITO (tela `pages/settings/openings`, ADR 0144): pede um condomínio na barra superior; por centro de custo, o valor
com sinal e a data (até hoje).

## Modelo de dados e dependências
FEITO: tabela `erp_cost_center_openings` (migration `20261108_0540_settings.sql`, ADR 0085). API:
`GET /api/v1/cost-center-openings` e `POST /api/v1/cost-center-openings`. Depende dos centros de custo (AP-061).

## Permissões e segurança
FEITO: `erp.settings.view` para ver e `erp.settings.manage` para gravar; escopo por condomínio; cada gravação auditada,
com CSRF no cabeçalho (erp.js, `data-erp-settings`). A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: sem condomínio na barra, a tela pede para escolher um; sem permissão ou sem banco mostra a demonstração.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/ErpSettingsScreensTest.php`, `ErpSettingsTest.php` e
  `tests/legacy/Integration/SettingsScreensIntegrationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.
