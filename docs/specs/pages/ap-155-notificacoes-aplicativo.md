# AP-155 — Notificações aplicativo

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/config`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0059, 0085, 0144, 0601 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO (só a gravação): guardar as opções de aviso do aplicativo. As duas chaves ficaram superadas pela ADR 0601 (o morador só recebe cinco e-mails).

## Campos, controles, filtros, colunas e links
FEITO (`ErpSettings::CATALOG`, chaves da página AP-155):
- Enviar comunicados por e-mail (por condomínio, padrão ligado).
- Dias entre avisos de cobrança da mesma unidade (global, 1 a 90, padrão 7).

## Modelo de dados e dependências
FEITO: tabela `erp_settings` (migration `20261108_0540_settings.sql`, ADR 0085). O valor efetivo vem em camadas: padrão
do código, depois o padrão da Connect (sem condomínio), depois o valor do condomínio. Chave de escopo "global" só tem o
valor da Connect. Nenhuma chave guarda credencial (`ErpSettings::safeKey` recusa senha, token, SMTP e conta bancária).
- API: `GET /api/v1/settings`, `POST /api/v1/settings` e `POST /api/v1/settings/reset`, pelo erp.js
  (`data-erp-settings`).
- Pela ADR 0601 o comunicado não vai mais por e-mail ao morador e o aviso de cobrança manual foi desligado; a regra
  dos 7 dias é a constante `Announcements::COLLECTION_COOLDOWN_DAYS`, não esta chave.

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
- PENDENTE: decidir se as duas chaves saem da tela (nenhum módulo lê o valor; conferido em 29/11) ou passam a valer
  para outro canal, como o app.
- Verificação manual no Mac.
