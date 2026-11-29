# AP-033 — Acordos

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/acordo/li`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0039, 0040, 0041,
  0043, 0096, 0207, 0642 e 0685. O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: ver quem deve (inadimplência por unidade, com faixas de atraso 1-30, 31-60, 61-90 e 90+ dias) e renegociar as
contas vencidas de uma unidade em parcelas mensais, acompanhar o pagamento, marcar a quebra e cancelar quando cabe
(ADR 0039 e 0041).

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/finance/agreements.php`, condomínio da barra superior):
- Indicadores por faixa de atraso e inadimplência por unidade, com a coluna "Atualizado" (total corrigido e encargos) e
  aviso com link para AP-165 quando falta mês do IPCA (ADR 0043).
- "Fazer acordo" (só em unidade identificada): contas vencidas da unidade, conta de receita analítica, parcelas (1 a
  60, centavos que sobram na primeira), primeiro vencimento, encargos sugeridos pela regra do condomínio (editáveis,
  com aviso), desconto e a caixa "Sem correção pelo IPCA (só multa e juros)" (ADR 0642). Resumo antes de enviar.
- Lista de acordos com situação (ativo, quitado, quebrado, cancelado), detalhe com parcelas e contas renegociadas.
- "Marcar como quebrado" só quando a regra de quebra é atendida, com motivo de 5 a 255 caracteres (ADR 0043).
- Cancelar com motivo, só sem parcela paga, sem boleto ativo em parcela e sem acordo quebrado (ADR 0039 e 0040).

## Modelo de dados e dependências
FEITO: `erp_agreements` e `erp_agreement_originals`; as parcelas são contas a receber criadas pelo `RegistryService`
(`agreement_role 'installment'`) e as contas originais ficam com `agreement_role 'original'`.
- Conta de mês aberto: fica cancelada e ligada ao acordo.
- Conta de mês fechado: o mês nunca é reaberto. A conta é quitada por encontro de contas na data do acordo e entra uma
  despesa de compensação na conta 2.92 "Cotas renegociadas em acordo" no mês do acordo (ADR 0642).
- Depende de faturas (ADR 0033), boletos (ADR 0035), fechamento (ADR 0031) e regra de cobrança (AP-165, ADR 0040).
- API: `GET /api/v1/delinquency`, `GET/POST /api/v1/agreements`, `GET /api/v1/agreements/{id}`,
  `GET /api/v1/agreements/suggestion`, `POST /api/v1/agreements/{id}/cancel`, `POST /api/v1/agreements/{id}/breach` e
  `GET /api/v1/reports/agreement-watch` (acompanhamento, só leitura, ADR 0207).

## Permissões e segurança
FEITO: `erp.agreements.view` para ver e `erp.agreements.manage` para criar, quebrar e cancelar; escopo por condomínio
(404 fora dele, ADR 0096); tudo auditado. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos (condomínios de teste do rateio, ADR 0640/0642)
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/AgreementsTest.php`,
  `ErpAgreementsScreensTest.php`, `AgreementWatchTest.php` e `tests/legacy/Integration/AgreementsIntegrationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- PENDENTE: criar a conta 2.92 no plano de contas de produção antes do primeiro acordo de mês fechado (ADR 0642).
- PENDENTE: o que fazer depois da quebra (novo acordo, protesto) além da cobrança judicial (AP-039).
