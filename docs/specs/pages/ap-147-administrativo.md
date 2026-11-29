# AP-147 — Administrativo

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/admini`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0085, 0144, 0309 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: guardar os dados de atendimento da administradora e ligar ou desligar o quadro "Sobre esta tela".

## Campos, controles, filtros, colunas e links
FEITO (`ErpSettings::CATALOG`, chaves da página AP-147):
- E-mail de atendimento da administradora (global).
- Telefone de atendimento (global, até 20).
- Mostrar o quadro "Sobre esta tela" no topo das telas do ERP (global, padrão ligado, ADR 0309).

## Modelo de dados e dependências
FEITO: tabela `erp_settings` (migration `20261108_0540_settings.sql`, ADR 0085). O valor efetivo vem em camadas: padrão
do código, depois o padrão da Connect (sem condomínio), depois o valor do condomínio. Chave de escopo "global" só tem o
valor da Connect. Nenhuma chave guarda credencial (`ErpSettings::safeKey` recusa senha, token, SMTP e conta bancária).
- API: `GET /api/v1/settings`, `POST /api/v1/settings` e `POST /api/v1/settings/reset`, pelo erp.js
  (`data-erp-settings`).
- Quem lê: o e-mail e o telefone aparecem no relatório Administração (AP-091, `AdminReports::overview`); o quadro
  "Sobre esta tela" (`components/layout/page-intro.php`) some para todos quando desligado.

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
- Nenhuma pendência conhecida além da verificação manual.
