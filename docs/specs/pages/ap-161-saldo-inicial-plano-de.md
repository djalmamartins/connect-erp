# AP-161 — Saldo Inicial (Plano de

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/financ`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0085, 0144, 0146, 0148, 0166, 0167, 0176 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Informar o saldo de cada conta do plano de contas na data em que o condomínio passa a ser controlado no Connect ERP,
para que o Livro Razão, os saldos de contas e o Balanço Patrimonial comecem do valor certo.

## Campos, controles, filtros, colunas e links
- Formulário: conta (só analítica e ativa, do plano padrão ou do próprio condomínio), data do saldo (até hoje), valor com sinal e observação (até 255 caracteres).
- Tabela em árvore com as contas que têm saldo e as sintéticas acima delas, pelo código, em ordem natural (`1.2` antes de `1.10`), separada por natureza: receita, despesa, ativo, passivo e patrimônio líquido.
- A conta sintética aparece em negrito com a soma das analíticas abaixo dela.
- Cabeçalho com os totais de receita e despesa e o total de cada natureza patrimonial que tiver saldo (ADR 0148).
- API REST: `GET /api/v1/chart-account-openings?condominium_id=` (árvore e totais) e `POST /api/v1/chart-account-openings` com `condominium_id`, `chart_account_id`, `opened_on`, `amount_cents` e `notes` (grava ou troca o saldo da conta).

## Modelo de dados e dependências
- Tabela `erp_chart_account_openings` (migration `20261109_0703`, com down): um saldo por condomínio e conta (chave única), com data, valor em centavos com sinal, observação e quem alterou.
- Gravar de novo a mesma conta troca o saldo anterior; para zerar, grave 0.
- Quem usa:
  - Livro Razão: o saldo com data dentro do período vira a linha "Saldo inicial" com o ajuste até o valor informado, a débito ou a crédito pelo lado em que a conta cresce (ADR 0176);
  - Balanço Patrimonial: abertura das contas patrimoniais (ADR 0167);
  - Prestação de contas e conferências contábeis.
- Depende do Plano de contas (AP-160).

## Permissões e segurança
- `erp.settings.view` para ver e `erp.settings.manage` para gravar, além de `erp.access`; o menu esconde a tela de quem não tem a permissão (ADR 0685).
- O condomínio é conferido no servidor (`CondominiumScope`); conta de outro condomínio é recusada.
- Conta sintética, inativa ou de outro condomínio, data inválida ou futura respondem 422 com a mensagem do serviço.
- Toda gravação vai para a auditoria com o valor e a data anteriores.

## UI e estados
- Pede um condomínio na barra superior; sem ele, a tela explica como escolher.
- Sem saldos, a tabela fica vazia e o formulário continua disponível para começar.
- Erro de validação aparece com a mensagem do serviço.

## Critérios de aceite
- [x] Regras de conta analítica, data e soma das sintéticas cobertas por `AccountabilityDeliveriesOpeningsTest`
- [x] Tela e gravação pela API cobertas por `Cycle55ScreensIntegrationTest` e pelo `tests/erp/render-smoke.php`
- [x] Coerência com Razão, Balanço e fechamento coberta por `AccountingCoherenceTest` e `ClosingReadinessTest`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- Não há exclusão do saldo: para tirar, grava-se 0. Avaliar se precisa de exclusão com auditoria.
- Na implantação de cada condomínio na produção, os saldos precisam vir do balancete do contador anterior.
