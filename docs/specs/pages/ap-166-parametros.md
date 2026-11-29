# AP-166 — Parâmetros

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/divers`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0085, 0140, 0144, 0185 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: guardar os parâmetros gerais: a tolerância das frações ideais e o limite de linhas dos relatórios.

## Campos, controles, filtros, colunas e links
FEITO (`ErpSettings::CATALOG`, chaves da página AP-166):
- Tolerância da soma das frações ideais (global, 0 a 0,01, padrão 0,0001).
- Máximo de linhas por relatório (global, 100 a 20.000, padrão 5.000).

## Modelo de dados e dependências
FEITO: tabela `erp_settings` (migration `20261108_0540_settings.sql`, ADR 0085). O valor efetivo vem em camadas: padrão
do código, depois o padrão da Connect (sem condomínio), depois o valor do condomínio. Chave de escopo "global" só tem o
valor da Connect. Nenhuma chave guarda credencial (`ErpSettings::safeKey` recusa senha, token, SMTP e conta bancária).
- API: `GET /api/v1/settings`, `POST /api/v1/settings` e `POST /api/v1/settings/reset`, pelo erp.js
  (`data-erp-settings`).
- Quem lê: a tolerância, na grade de frações (AP-167, `UnitBatch`, ADR 0140), no `POST /api/v1/unit-fractions` e na
  saúde dos cadastros (`RegistryHealth`, ADR 0185).

## Permissões e segurança
FEITO: `erp.settings.view` para ver e `erp.settings.manage` para gravar; sem condomínio na barra a tela edita o padrão
da Connect, que só muda com acesso a todos os condomínios (sem ele, fica só leitura); chave global não se edita com um
condomínio escolhido. Toda alteração e cada volta ao padrão vão para a auditoria, com o valor de antes e o de depois; CSRF
no cabeçalho. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela `pages/settings/parameters` (ADR 0144): cada chave num formulário com o valor efetivo, a origem (padrão do
sistema, padrão da Connect ou próprio do condomínio), Salvar e Voltar ao padrão. Sem permissão ou sem banco a tela mostra
a demonstração.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/ErpSettingsTest.php`,
  `ErpSettingsScreensTest.php` e `tests/legacy/Integration/SettingsScreensIntegrationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- PENDENTE: O máximo de linhas por relatório é gravado e mostrado aqui, mas nenhum módulo lê o valor ainda (conferido
  no código em 29/11; ADR 0085: "passar a ler é uma mudança por vez, com teste"). Os relatórios usam limites próprios
  do código.
- Verificação manual no Mac.
