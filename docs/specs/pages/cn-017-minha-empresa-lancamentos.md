# CN-017 — Minha empresa › Entradas e saídas

Origem: pedido do proprietário em 29/11/2026 (ver CN-016). Rota: `/erp/minha-empresa/lancamentos`. Decisão: ADR 0703.
API: `GET|POST /api/v1/company-finance/entries`, `POST /api/v1/company-finance/entries/{id}` e `/{id}/pay`, `/{id}/reopen`, `/{id}/cancel`.

## Regras implementadas

| Regra | Situação |
|---|---|
| Honorários ativos de Condomínios › Honorários viram uma entrada por mês, com o valor e o dia do contrato | CONFIRMADO |
| Honorário em aberto acompanha o contrato; contrato não ativo no mês cancela o em aberto | CONFIRMADO |
| Contas fixas ativas viram a conta do mês; a de valor que varia nasce sem valor ("a confirmar") | CONFIRMADO |
| Competência = mês do vencimento (visão de caixa); mudar o vencimento muda o mês | CONFIRMADO |
| Lançamento à mão: outra receita (entrada) ou despesa avulsa; honorários não entram à mão | CONFIRMADO |
| Pagar/receber com data (não no futuro) e valor efetivo; pagar sem valor é recusado | CONFIRMADO |
| Pago não muda (desfazer antes); cancelar pede motivo; cancelado gerado não volta no mês | CONFIRMADO |
| Filtro Tudo / Entradas / Saídas e mês; `?editar=ID` e `?novo=entrada|saida` | CONFIRMADO |
| "+ Entrada" em verde e "+ Saída" em vermelho claro; saída com "Repetir todo mês" vira conta fixa; lançamento de conta fixa mudado à mão vale só para aquele mês (`adjusted`), ADR 0709 | CONFIRMADO |
| Consultar: `erp.company_finance.view`; gravar: `erp.company_finance.manage` (Administrador global e Gerente, ADR 0709) | CONFIRMADO |
| Auditoria em toda gravação feita por pessoa | CONFIRMADO |

## PENDENTE

- Aviso da conta no Meu Dia (tipo "conta" combinado com a thread das contas recorrentes dos condomínios).
- Baixa automática do honorário pelo retorno do banco (Inter) quando o boleto dos honorários existir.
- Anexo do comprovante.
