# AP-034 — Parcelas de Acordo

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/acordo-pa`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0039, 0041, 0207
  e 0685. O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: mostrar as parcelas dos acordos ativos (AP-033), das vencidas para as pagas, para a equipe saber o que cobrar.
Cada parcela é uma conta a receber: a baixa é feita nos lançamentos ou pelo boleto com retorno (ADR 0035 e 0039).

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/finance/agreement-parcels.php`, condomínio da barra superior ou todos do
escopo):
- Indicadores: Vencidas, A vencer e Pagas, com o valor e a quantidade de parcelas.
- Tabela: Acordo, Parcela, Unidade, Vencimento, Valor e Situação (A vencer, Vencida, Paga), na data de hoje; vence
  hoje ainda não conta como vencida.
- Botão "Acordos" volta para AP-033. Sem acordos ativos, a tela mostra o estado vazio.

## Modelo de dados e dependências
FEITO: lê os acordos ativos da página e o detalhe de cada um (`FinanceScreens::agreementData` e a regra pura
`Panel::flattenParcels`, ADR 0041). As parcelas são as contas a receber com `agreement_role 'installment'`.
- API usada: `GET /api/v1/agreements` e `GET /api/v1/agreements/{id}`. Para acompanhar atrasos e a quebra pela regra
  do condomínio há `GET /api/v1/reports/agreement-watch` (ADR 0207).

## Permissões e segurança
FEITO: `erp.agreements.view`; escopo por condomínio (404 fora dele); só leitura. A tela some do menu de quem não tem a
permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP (cartões de indicador, tabela, estado vazio); sem permissão ou sem banco a
tela mostra a demonstração.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado com dados sintéticos (condomínios de teste do rateio, ADR 0640/0642)
- [x] Isolamento e testes revisados (`tests/legacy/Unit/ErpAgreementsScreensTest.php`, `AgreementsTest.php` e
  `tests/legacy/Integration/AgreementsIntegrationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- PENDENTE (ADR 0041): a tela consulta o detalhe de cada acordo da página (até 25 consultas); uma listagem própria de
  parcelas na API evitaria isso se o volume crescer.
