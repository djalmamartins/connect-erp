# AP-091 — Administração

- **Domínio:** relatorios
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/relatorios/relatorio`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 12
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0147, 0150, 0168 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Mostrar os dados da administradora (a Connect, única, ADR-002) e um resumo do que está no escopo de quem consulta:
condomínios, unidades, moradores, usuários, contas bancárias e o fechamento do mês anterior.

## Campos, controles, filtros, colunas e links
- Dados da administradora: nome exibido, e-mail e telefone de atendimento, vindos dos parâmetros AP-147 (`app.display_name`, `admin.support_email`, `admin.support_phone`); sem valor, o padrão do código.
- Resumo do escopo em cartões: condomínios, unidades, moradores, usuários com acesso, contas bancárias, condomínios com o mês anterior fechado e em aberto.
- Indica se quem consulta acessa todos os condomínios.
- Somente leitura; os dados da administradora mudam em Parâmetros (AP-147).
- API REST: `GET /api/v1/erp-admin/overview`.

## Modelo de dados e dependências
- Lê `erp_settings` (valores do padrão da Connect, sem condomínio) e conta os cadastros ativos dos condomínios do escopo (`CondominiumScope::allowedIds`).
- O fechamento vem de `erp_month_closings` (situação `closed`) do mês anterior ao de hoje.
- Serviço `AdminReports::overview`, o mesmo da tela e da API.

## Permissões e segurança
- `erp.settings.view`, além de `erp.access`; o menu esconde a tela de quem não tem a permissão (ADR 0685).
- As contagens só consideram os condomínios do escopo de quem consulta.
- Sem credencial nem dado pessoal na resposta.

## UI e estados
- Cartões com os números do resumo.
- Sem condomínio no escopo, os números aparecem zerados.

## Critérios de aceite
- [x] Dados da administradora e resumo do escopo cobertos por `ErpAccessAdminTest`
- [x] Tela coberta por `ErpAdminScreensTest` e pelo `tests/erp/render-smoke.php`
- [x] Coerência com o fechamento coberta por `AccountingCoherenceTest`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- Preencher o nome exibido, o e-mail e o telefone de atendimento da Connect em Parâmetros antes de abrir a produção.
