# AP-160 — Plano de Contas

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/financ`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0019, 0020, 0152, 0167, 0642 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Manter o plano de contas usado por lançamentos, tipos de faturas, relatórios contábeis e balanço: um plano padrão da
Connect, que vale para todos os condomínios, completado por contas próprias de cada condomínio.

## Campos, controles, filtros, colunas e links
- Campos: condomínio (vazio = plano padrão da Connect), código, natureza, nome da conta, tipo e observações.
- Código hierárquico com números separados por ponto (`1`, `1.01`, `1.01.002`), até 6 níveis.
- Natureza: Receita, Despesa, Ativo, Passivo ou Patrimônio líquido (ADR 0167). Só receita e despesa recebem lançamento.
- Tipo: Sintética (agrupa) ou Analítica (recebe lançamentos).
- Colunas: condomínio, código, natureza, nome e tipo; busca por código e nome; filtro por natureza.
- API REST pelo motor de cadastros: `GET/POST /api/v1/chart-accounts` e `GET/PUT/PATCH/DELETE /api/v1/chart-accounts/{id}`.

## Modelo de dados e dependências
- Tabela `erp_chart_accounts` (migration `20261108_0405`), com exclusão lógica; naturezas patrimoniais na `20261109_0704`.
- Plano padrão carregado por migrations idempotentes, que só criam código que ainda não existe:
  - `1 Receitas` e `2 Despesas` com as contas mais comuns de condomínio (migration `20261110_0709`, ADR 0152);
  - `7 Ativo`, `8 Passivo` (com fundo de reserva e outros fundos) e `9 Patrimônio líquido` (ADR 0167).
- Quem usa: lançamentos e lançamentos fixos (só contas da natureza do lançamento), tipos de faturas (conta analítica de receita, ADR 0020), saldo inicial (AP-161), Livro Razão, DRE e Balanço.

## Permissões e segurança
- `erp.chart.view` para ver e `erp.chart.manage` para alterar (migration `0406`); o menu esconde a tela de quem não tem a permissão (ADR 0685).
- Conta do plano padrão só é criada, alterada ou excluída por quem tem acesso a todos os condomínios (`erp.condominiums.all`).
- Conta de condomínio só é vista e alterada dentro do escopo do usuário.
- A conta-pai (código sem o último segmento) precisa existir ativa, ser sintética e ter a mesma natureza.
- O código não se repete no plano padrão nem no mesmo condomínio, e uma conta de condomínio não repete código do padrão.
- Não sai (409): conta com contas-filhas ativas, inclusive filhas de condomínio sob conta do padrão, e conta usada por lançamento ou tipo de fatura ativo.
- Exclusão lógica e auditada.

## UI e estados
- Listagem padrão do motor de cadastros, ordenada pelo código, com formulário no padrão de 40px.
- Vazio, erro de validação com link para cada campo e acesso negado no padrão do ERP.

## Critérios de aceite
- [x] Plano padrão, contas por condomínio, hierarquia e bloqueio de exclusão cobertos por `ChartOfAccountsTest` e `ChartOfAccountsDefinitionTest`
- [x] Carga do plano padrão de receitas e despesas coberta por `ChartDefaultEntriesTest`
- [x] Tela coberta por `ErpChartScreensTest`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- ~~A conta `2.92 Cotas renegociadas em acordo` ainda não está no plano padrão~~ FEITO em 29/11 (ADR 0727): a migration `20261129_2300` cria a conta no plano padrão.
- A ordem é por texto do código (`1.10` antes de `1.2`); use segmentos com o mesmo número de dígitos até haver ordem natural (ADR 0019).
- Conferir com o contador da Connect se o plano padrão atende os condomínios antes de abrir a produção.
