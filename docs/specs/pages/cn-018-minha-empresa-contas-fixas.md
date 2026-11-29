# CN-018 — Minha empresa › Contas fixas e impostos

Origem: pedido do proprietário em 29/11/2026 ("cadastrar água, luz, telefone", "cadastrar todos os impostos que a gente
tem que pagar"). Exemplos e sugestões de Minas Gerais (pedido do proprietário, 29/11/2026). Rota:
`/erp/minha-empresa/contas-fixas`. Decisão: ADR 0703. API: `GET|POST /api/v1/company-finance/bills`, `POST /api/v1/company-finance/bills/{id}`.

## Regras implementadas

| Regra | Situação |
|---|---|
| Conta: nome (sugestões de MG: Cemig, Copasa, DAS, ISS do município, INSS, FGTS, CRA-MG), categoria, valor, valor que varia, dia (1 a 31), forma de pagamento, primeiro e último mês, situação, observações | CONFIRMADO |
| Dia 29 a 31 cai no último dia dos meses mais curtos | CONFIRMADO |
| Mudar a conta atualiza as contas em aberto do mês atual em diante; pausar ou encerrar cancela as em aberto desses meses | CONFIRMADO |
| Formas de pagamento: boleto, débito automático, Pix, transferência, cartão, dinheiro | CONFIRMADO |
| Consultar: `erp.company_finance.view`; gravar: `erp.company_finance.manage` (Administrador global e Gerente, ADR 0709) | CONFIRMADO |

## PENDENTE

- Impostos prontos conforme o regime tributário da Connect (Simples Nacional/anexo ou Lucro Presumido), quando o
  proprietário informar; até lá cada guia é cadastrada como conta fixa da categoria Impostos.
