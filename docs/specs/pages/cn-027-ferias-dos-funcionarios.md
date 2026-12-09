# CN-027 — Férias dos funcionários

Origem: pedido do proprietário em 09/12/2026 ("pode fazer, aí tem que entrar no Meu Dia e avisar quando estiver
chegando o período de férias com 45 dias antes para comunicar com 30 o funcionário"). Não existe no inventário
APControle; é página própria da Connect. Decisão: ADR 0809.
Rota: `/erp/operacional/ferias` (menu novo: SAC › Equipe, ao lado do Ponto). Aviso para imprimir:
`/erp/operacional/ferias/{id}/aviso`. API: `/api/v1/employee-vacations`.

## Regras implementadas

| Regra | Situação |
|---|---|
| Funcionários do condomínio (`erp_employees`), ativos ou desligados há menos de 1 ano; empregador = o condomínio | CONFIRMADO (reuso) |
| Período aquisitivo a cada 12 meses da admissão; concessivo nos 12 meses seguintes; vencimento = fim do concessivo (CLT arts. 130 e 134) | CONFIRMADO (lei) |
| Dias pelas faltas sem justificativa: até 5 = 30, 6–14 = 24, 15–23 = 18, 24–32 = 12, mais = 0 (art. 130) | CONFIRMADO (lei) |
| Até 3 partes; uma com 14 dias ou mais, as outras com 5 ou mais (art. 134 §1º) | CONFIRMADO (lei) |
| Abono até 1/3, só na primeira parte (art. 143) | CONFIRMADO (lei) / INFERIDO (só na primeira parte) |
| Começo na sexta, no sábado ou nos 2 dias antes de feriado = aviso, não bloqueio (art. 134 §3º; escala 12×36) | INFERIDO |
| Passar do concessivo = aviso de pagamento em dobro (art. 137) | CONFIRMADO (lei) |
| Aviso por escrito 30 dias antes (art. 135), aviso impresso em papel timbrado com a ciência do funcionário | CONFIRMADO (pedido e lei) |
| Pagamento até 2 dias antes (art. 145) | CONFIRMADO (lei) |
| Meu Dia do Financeiro: avisar 45 dias antes do início (prazo 30), pagar 7 dias antes (prazo 2), marcar 45 dias antes do último início possível | CONFIRMADO (pedido) / INFERIDO (área Financeiro, pagamento e marcar) |
| Período antigo lançado como "Já tirou" (antes do sistema) | INFERIDO |
| Dias de férias no espelho do Ponto | CONFIRMADO (sugestão do pedido) |
| Permissões `erp.vacations.view` e `.manage` (developer, super_admin, manager, financial, admin_assistant); fora do escopo = 404 | INFERIDO |
| Auditoria em marcar, anteriores, aviso, pagamento e cancelar; cancelar não apaga | CONFIRMADO |

## PENDENTE

- Valor das férias, 1/3 e abono (folha fora do ERP); férias coletivas; proporcionais na rescisão.
- Escala de descanso de cada funcionário (para o §3º barrar em vez de avisar).
- Prazo de guarda definitivo (advogado/DPO).

## Estados

- Sem banco: tela sem dados com aviso.
- Sem condomínio na barra: todos os funcionários do escopo, com o condomínio na linha.
- Sem funcionários: vazio com o caminho para Cadastros › Funcionários.
- Sem `.manage`: só consulta (sem Marcar, Registrar, Cancelar).
- Regra da CLT recusada: aviso amarelo com o motivo e o formulário aberto de novo.
