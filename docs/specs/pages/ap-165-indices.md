# AP-165 — Índices

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/financ`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0040, 0043, 0600, 0640, 0642 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: definir a regra de cobrança do condomínio (multa, juros, correção, quebra de acordo e boleto único por responsável) e lançar o IPCA mensal usado na correção.

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/finance/billing-rules.php`, ADR 0043):
- Regra que vale para o condomínio da barra superior, com a origem (própria, padrão da Connect ou padrão do sistema);
  em "Todos" edita o padrão da Connect.
- Campos: multa e juros em %, correção (IPCA ou nenhuma), critérios de quebra de acordo (dias de atraso e parcelas em
  aberto) e "Juntar num boleto só as unidades do mesmo responsável" (`merge_owner_units`, desligado por padrão,
  ADR 0600). Salvar pede
  confirmação.
- IPCA mensal: lançar um mês ou importar texto `AAAA-MM;variação` (lido no navegador); lista dos meses e acumulado de
  12 meses.

## Modelo de dados e dependências
FEITO: `erp_billing_rules` (sem condomínio = padrão da Connect; valores em pontos-base) e `erp_price_indexes`.
Padrão: multa 2%, juros 1% a.m. pro rata die, correção pelo IPCA e quebra com parcela mais de 30 dias atrasada ou 2
parcelas vencidas em aberto.
- Cálculo `LateCharges::compute` (centavos): mês sem índice entra como zero e é avisado. Aparece na inadimplência, na
  sugestão do acordo (com a opção sem IPCA, ADR 0642) e no boleto atrasado, que só cobra multa e juros (ADR 0640).
- API: `GET/PUT /api/v1/billing-rules`, `GET/POST /api/v1/price-indexes` e `POST /api/v1/price-indexes/import`.

## Permissões e segurança
FEITO: `erp.billing_rules.view` para ler e `erp.billing_rules.manage` para gravar; o padrão da Connect e o IPCA exigem acesso a todos os condomínios (403 com mensagem); escopo por condomínio (404 fora dele); tudo auditado; CSRF nas gravações. A tela some do menu
de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; quem só vê tem os campos desabilitados e sem botões; sem permissão ou
sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/LateChargesTest.php` e `tests/legacy/Integration/LateChargesIntegrationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual. O IPCA é lançado à mão ou importado; não há busca automática na rede.
