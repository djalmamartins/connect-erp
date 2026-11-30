# AP-051 — Demonstrativo

- **Domínio:** relatorios
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/relatorios/relatorio`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 11
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0030, 0037, 0143 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.
  A AP-077 (Demonstrativo) é a mesma página e foi fundida nesta (`tools/erp-catalog.py`, MERGED).

## Objetivo funcional
Prestar contas pelo caixa num período: o que foi recebido e pago por conta do plano, o movimento de cada conta
bancária e a conciliação entre os dois, com a diferença sempre à mostra.

## Campos, controles, filtros, colunas e links
- Filtro De e Até por data (`?de=AAAA-MM-DD&ate=AAAA-MM-DD`), até 366 dias.
- Condomínio da barra superior; sem condomínio, soma todos os do escopo.
- Quadro por conta do plano: recebido e pago pela data do pagamento.
- Quadro por conta bancária: saldo anterior (saldo inicial mais o movimento pago antes do período), entradas, saídas e saldo final.
- Selo de conciliado ou o aviso "Diferença de R$ … entre o plano de contas e os bancos".
- Botão "Imprimir" (folha A4).
- API REST: `GET /api/v1/reports/statement?condominium_id=&from=AAAA-MM-DD&to=AAAA-MM-DD`.

## Modelo de dados e dependências
- Sem tabela nova: calculado a cada pedido a partir dos lançamentos válidos e das contas bancárias, em `FinancialReports::statement`.
- Conciliação (`reconcile`, regra pura): o caixa pelo plano tem de ser igual ao caixa pelos bancos. Lançamento pago sem conta bancária, ou numa conta excluída, aparece em `difference_cents` com `reconciled = false`; nunca é escondido.
- Depende do Plano de contas (AP-160), das Contas bancárias e dos Lançamentos.

## Permissões e segurança
- `erp.entries.view` e `erp.chart.view`, além de `erp.access`; o menu usa `erp.entries.view` e esconde a tela de quem não tem a permissão (ADR 0685).
- Condomínio fora do escopo responde 404; período inválido ou maior que 366 dias, 422.
- Somente leitura.

## UI e estados
- Período inválido mostra a mensagem do serviço na tela.
- Sem movimento no período: "Nada recebido nem pago no período"; sem conta bancária: "Nenhuma conta bancária", com o caminho para cadastrar.

## Critérios de aceite
- [x] Recebido, pago, saldos bancários e conciliação cobertos por `FinancialReportsTest` e `FinancialReportsIntegrationTest`
- [x] Tela coberta por `ErpFinancialReportsScreensTest` e pelo `tests/erp/render-smoke.php`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- ~~Não há exportação CSV deste relatório~~ FEITO em 30/11 (ADR 0734): botão Download (PDF, Excel e CSV) pela API com `format=`.
- A prestação de contas mensal completa, com DRE e inadimplência, fica na AP-101.
