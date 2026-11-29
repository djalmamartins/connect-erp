# AP-157 — Financeiro

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/conta-`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0085, 0144, 0317, 0319, 0402 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: guardar os parâmetros financeiros: chave das notas fiscais, textos da carta de cobrança e dia de vencimento padrão.

## Campos, controles, filtros, colunas e links
FEITO (`ErpSettings::CATALOG`, chaves da página AP-157):
- Notas fiscais (NFS-e) ligadas (global, padrão desligado, ADR 0402): desligada, nenhum pedido de nota é aceito e nada
  é emitido.
- Carta de cobrança (ADR 0319): títulos e textos das abas externas (globais) e título e texto do aviso da parte interna
  (por condomínio), com marcação simples nas linhas ("# " subtítulo, "! " destaque, "- " item, "~ " letra miúda).
- Dia de vencimento padrão das faturas (por condomínio, 1 a 28, padrão 10).

## Modelo de dados e dependências
FEITO: tabela `erp_settings` (migration `20261108_0540_settings.sql`, ADR 0085). O valor efetivo vem em camadas: padrão
do código, depois o padrão da Connect (sem condomínio), depois o valor do condomínio. Chave de escopo "global" só tem o
valor da Connect. Nenhuma chave guarda credencial (`ErpSettings::safeKey` recusa senha, token, SMTP e conta bancária).
- API: `GET /api/v1/settings`, `POST /api/v1/settings` e `POST /api/v1/settings/reset`, pelo erp.js
  (`data-erp-settings`).
- Quem lê: a chave das notas, nos honorários (`ManagementFees`, CN-008); os textos, na carta de cobrança impressa
  (`BillingLetter`, `GET /api/v1/bank-charges/{id}/letter`, ADR 0317).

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
- CONFIRMADO (ADR 0715): a fatura nova vem com o vencimento no dia padrão da competência (`Invoices::defaultDueOn`, dia 1 a 28) e muda quando a competência muda; vencimento em branco ao gravar usa o mesmo dia.
- Verificação manual no Mac.
