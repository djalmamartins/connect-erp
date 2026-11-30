# AP-079 — Balancete Verificação

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/app/financeiro/lista`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 12
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0030, 0037, 0143 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Mostrar, por conta do plano e num intervalo de competências, quanto estava previsto, quanto foi realizado (pago)
e quanto está em aberto, com as contas sintéticas somando as analíticas.

## Campos, controles, filtros, colunas e links
- Filtro de competências De e Até (`?de=AAAA-MM&ate=AAAA-MM`, padrão o mês atual), até 24 competências.
- Condomínio da barra superior; sem condomínio, soma todos os do escopo (as contas com o mesmo código se somam).
- Colunas por conta: código, nome, previsto, realizado e em aberto; sintéticas em negrito com a soma das analíticas.
- Botão "Imprimir" (folha A4).
- API REST: `GET /api/v1/reports/trial-balance?condominium_id=&from=AAAA-MM&to=AAAA-MM`.

## Modelo de dados e dependências
- Sem tabela nova: calculado a cada pedido a partir dos lançamentos válidos (ativos e não excluídos), em `FinancialReports::trialBalance`.
- Previsto = soma pela competência; realizado = lançamentos com data de pagamento; em aberto = sem pagamento.
- A soma nas sintéticas é pelo código, em ordem numérica por nível (`1.10` depois de `1.9`), e o nome da sintética vem da conta do condomínio ou do padrão da Connect.
- Depende do Plano de contas (AP-160) e dos Lançamentos.

## Permissões e segurança
- `erp.entries.view` e `erp.chart.view`, além de `erp.access`; o menu usa `erp.entries.view` e esconde a tela de quem não tem a permissão (ADR 0685).
- Condomínio fora do escopo responde 404; intervalo inválido ou maior que 24 competências, 422.
- Somente leitura.

## UI e estados
- Intervalo inválido mostra a mensagem do serviço na tela.
- Sem lançamentos no período, a tela mostra "Nenhum lançamento no período".

## Critérios de aceite
- [x] Previsto, realizado, aberto e soma nas sintéticas cobertos por `FinancialReportsTest` e `FinancialReportsIntegrationTest`
- [x] Tela coberta por `ErpFinancialReportsScreensTest` e pelo `tests/erp/render-smoke.php`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- ~~Não há exportação CSV deste relatório~~ FEITO em 30/11 (ADR 0734): botão Download (PDF, Excel e CSV) pela API com `format=`.
