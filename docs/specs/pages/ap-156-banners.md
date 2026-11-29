# AP-156 — Banners

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/banner`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0085, 0096, 0097, 0286, 0287 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO no ERP: cadastrar avisos curtos para o topo do aplicativo do morador, por período, para um condomínio ou para
todos. O banner é só texto, sem link nem imagem, para não abrir risco de golpe nem de HTML.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (vazio = todos os condomínios), Título (obrigatório, até 80), Texto (obrigatório, até 500), Início e Fim
  (obrigatórios, fim depois do início) e Ordem (menor aparece primeiro). Título e texto são texto simples.
- Lista: Condomínio, Título, Início e Fim; a busca procura o título.

## Modelo de dados e dependências
FEITO: tabela `erp_banners` (migration `20261108_0540_settings.sql`, ADR 0085), com API REST gerada pelo motor:
`GET/POST /api/v1/banners` e `GET/PUT/PATCH/DELETE /api/v1/banners/{id}`.
- Situação dos banners (ADR 0286): `GET /api/v1/reports/banners`, com o que está no ar, os agendados, os encerrados
  ainda ativos e os que acabam em breve.
- Inativação em lote dos encerrados (ADR 0287): `POST /api/v1/banners/deactivate-ended`, com motivo, tudo ou nada e
  prévia.

## Permissões e segurança
FEITO: `erp.settings.view` para ver e `erp.settings.manage` para gravar; banner de um condomínio segue o escopo do
usuário, e banner para todos exige acesso a todos os condomínios; gravações auditadas, com CSRF. A tela some do menu de
quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), com lista, busca, paginação e formulário. Sem permissão ou
sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/ErpSettingsScreensTest.php`, `BannerOverviewTest.php` e `BannerDeactivationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- CONFIRMADO (ADR 0717): os banners ativos do condomínio (ou de todos), dentro do período, aparecem no início do app do morador, web e celular, por ordem de posição, até 5 (`ResidentPortal::banners`, campo `banners` do resumo).
- A situação e a inativação em lote existem só na API; ainda não há botão na tela.
- Verificação manual no Mac.
