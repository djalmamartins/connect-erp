# CN-016 — Minha empresa › Painel do mês

Origem: pedido do proprietário em 29/11/2026 ("criar uma parte no ERP onde a gente consiga controlar isso, cadastrar
todos os impostos ... saber quanto a gente está ganhando, quanto a gente está gastando ... um balanço de empresa
mesmo"). Proposta aprovada no mesmo dia ("ok aprovado", "vamos construir"). Não existe no inventário APControle; é
página própria da Connect. Não é SaaS (ADR-002): é o caixa da administradora única, sem `condominium_id`.
Rota: `/erp/minha-empresa` (grupo Minha empresa, que só aparece para o Administrador global e o Gerente). Decisão: ADR 0703 e 0709.
API: `GET /api/v1/company-finance/summary?competence=AAAA-MM`.

## Regras implementadas

| Regra | Situação |
|---|---|
| Entrou (recebido), saiu (pago), sobrou e % do que entrou, no mês escolhido | CONFIRMADO |
| Previsto do mês e o que falta receber e pagar | CONFIRMADO |
| Totais por categoria (honorários, outras receitas, contas da casa, impostos, equipe, serviços, outras despesas) | CONFIRMADO |
| Precisa de atenção: atrasados, a vencer em 7 dias e contas sem valor | CONFIRMADO |
| Últimos 6 meses, só o realizado | CONFIRMADO |
| Abrir o mês gera as contas fixas e os honorários dele, sem duplicar, só até o mês seguinte ao atual | CONFIRMADO |
| Acesso: `erp.access` + `erp.company_finance.view` (Administrador global e Gerente, ADR 0709) | CONFIRMADO |

## PENDENTE (etapas 2 e 3 da proposta)

- Sócios (nome, participação, pró-labore, CRA-MG opcional; sócio administrador com CRA-MG obrigatório), regra do que
  sobra (sugestão 30% para a reserva até 3 meses de despesas) e capital de giro.
- Relatório do mês em A4 (`?imprimir=1`) e CSV para o contador; ano em 12 colunas.
- Regime tributário da Connect (o proprietário vai informar) para os impostos prontos.

## Estados

- Sem banco: "Painel indisponível". Mês sem lançamentos: estado vazio com o caminho para as contas fixas e os honorários.
