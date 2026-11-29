# AP-159 — Alertas

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/config`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0053, 0085, 0144 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO (só a gravação): guardar os limites dos alertas do painel.

## Campos, controles, filtros, colunas e links
FEITO (`ErpSettings::CATALOG`, chaves da página AP-159):
- Alertar unidade em atraso há mais de N dias (por condomínio, 1 a 365, padrão 30).
- Alertar contrato e seguro que vencem em N dias (por condomínio, 1 a 365, padrão 30).
- Alertar conta bancária com saldo abaixo de um valor (por condomínio, padrão 0).

## Modelo de dados e dependências
FEITO: tabela `erp_settings` (migration `20261108_0540_settings.sql`, ADR 0085). O valor efetivo vem em camadas: padrão
do código, depois o padrão da Connect (sem condomínio), depois o valor do condomínio. Chave de escopo "global" só tem o
valor da Connect. Nenhuma chave guarda credencial (`ErpSettings::safeKey` recusa senha, token, SMTP e conta bancária).
- API: `GET /api/v1/settings`, `POST /api/v1/settings` e `POST /api/v1/settings/reset`, pelo erp.js
  (`data-erp-settings`).
- O painel operacional (ADR 0053) usa hoje prazos próprios do código (por exemplo, seguros e contratos em 30 dias).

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
- CONFIRMADO (ADR 0715): o painel usa os três limites de cada condomínio: unidades em atraso há mais de N dias, seguros e contratos a renovar em até N dias e contas bancárias abaixo do saldo mínimo (`OperationalDashboard::alertLimits`).
- Verificação manual no Mac.
