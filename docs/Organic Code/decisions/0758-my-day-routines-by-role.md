# 0758 — Meu Dia automático por papel: rotinas do mês e o que está parado (ERP 1.9.16)

- Status: Aceito
- Data: 04/12/2026
- Origem: pedido do Djalma (04/12/2026), depois da análise "Meu Dia: alertas automáticos por papel": "Automatiza todo o
  Meu Dia para aparecer tudo que tiver de aparecer para cada um. Para o administrador global deve aparecer tudo [...] de
  tudo que não foi feito. Sempre que ficar uma tarefa para trás, para o administrativo tem que mostrar. Para o gerente
  também. [...] No auxiliar administrativo deve aparecer tudo que o financeiro aparece e tudo que o operacional
  aparece." E antes: "Dia de pagamento dos funcionários devia aparecer para o financeiro e tudo para o administrativo, e
  quando o financeiro fechar, cai do administrativo."
- Relacionadas: ADR 0630 (Meu Dia), ADR 0658 (ficou para trás), ADR 0706 (contas da semana), ADR 0750 (manutenções),
  ADR 0301 (prazo da prestação de contas), ADR 0306 (feriados locais), ADR 0601 (marcos de atraso 10/15/30/45/60),
  ADR 0744 (Auxiliar administrativo), ADR 0682 (papéis), ADR 0085 (configurações por condomínio), ADR-002.

## Contexto

O Meu Dia já juntava a agenda, os chamados, as vistorias, o checklist de chegada, as contas fixas e as manutenções.
O resto do trabalho do mês dependia de alguém lembrar ou criar a tarefa à mão (o Repetir "todo dia 28"): a folha, a
prestação de contas, os boletos, as leituras, as baixas, a cobrança de quem chegou a um marco de atraso. Vários avisos
existiam só no sininho (prazo da prestação) ou só numa tela (seguro, contratos e mandato no calendário de vencimentos;
reservas, encomendas e visitantes no painel operacional), sem dono e sem cair em vermelho.

## Decisão

1. **Rotinas automáticas** (`MyDayRoutines`), calculadas na hora a partir do que o ERP já tem, uma por condomínio:
   - Financeiro: salário (5º dia útil), FGTS e INSS (dia 20, antecipa se não for útil) e adiantamento (dia do
     condomínio, desligado por padrão) só nos condomínios com funcionário próprio ativo, aparecendo 3 dias úteis antes;
     prestação de contas do mês anterior do 1º ao 5º dia útil (fecha sozinha quando o livro é enviado); boletos do mês
     seguinte a partir do dia 28 até o fim do mês (fecha sozinha com fatura emitida vencendo no mês seguinte, e mostra
     quantos relógios ainda faltam ler); conferir as baixas no dia útil seguinte ao vencimento padrão; unidades que
     chegaram a 10, 15, 30, 45 ou 60 dias de atraso (os marcos dos e-mails ao morador), uma por condomínio e dia.
   - Operacional: leituras de água e gás no dia 28, com 2 dias de prazo (fecha sozinha quando todos os relógios ativos
     têm leitura do mês); reservas esperando aprovação (prazo: a véspera da primeira); encomendas paradas há 7 dias;
     visitantes liberados com a autorização vencida.
   - Atendimento: convites do morador sem resposta há 7 dias.
   - Administrativo: seguro e contrato que terminam dentro de "Alertar contrato e seguro que vencem em (dias)" do
     condomínio (o seguro fecha quando a renovação é cadastrada); mandato do síndico ou do conselho em 90 dias.
   - Sistema: certificado do banco em 30 dias, índice de correção atrasado e avisos com falha na fila há mais de 1 hora.
   Os dias úteis contam os feriados nacionais, os dias sem expediente bancário e os feriados do estado e da cidade do
   condomínio. Dias por condomínio em Configurações › Alertas: `myday.readings_day` (28), `myday.invoices_day` (28) e
   `myday.payroll_advance_day` (0 = sem adiantamento); o vencimento padrão (`finance.default_due_day`) já existia.
2. **Quem vê** (pelo papel da pessoa):
   - Financeiro, Operador e Atendente: só a sua área, como dele (com o Feito). O Financeiro vê os condomínios de que é
     o responsável financeiro e, sem responsável, os do seu acesso (a regra das contas da semana).
   - Auxiliar administrativo: Financeiro, Operacional e Atendimento como dele.
   - Gerente: o Administrativo como dele; acompanha todo o Financeiro ("Acompanhar", sem o Feito; sai quando o
     financeiro fecha) e, do Operacional e do Atendimento, só o que ficou para trás.
   - Administrador global (e Desenvolvedor): Administrativo e Sistema como dele; acompanha todo o resto.
   - Morador e imobiliária: nada.
3. **Ficou para trás**: a rotina da própria pessoa que passou do prazo entra no quadro vermelho (tipo `routine`), conta
   no selo do menu e no aviso das 7h. As que ela só acompanha aparecem, atrasadas, na lista "Rotinas de hoje".
4. **Ficou para trás na equipe**: Gerente e Administrador global veem, no dia de hoje, cada pessoa da equipe com algo
   atrasado (tarefas, chamados, vistorias, contas, manutenções e rotinas), com a quantidade, a data da mais antiga e até
   5 itens, só dos condomínios do acesso de quem vê.
5. **Feito**: só nas rotinas que o sistema não vê sozinho (folha, baixas, marcos de atraso; boletos e leituras aceitam
   também), por quem tem a área como dele e o condomínio no acesso, com auditoria. Tabela `my_day_routine_checks`
   (rotina, condomínio, período), única; desfazer apaga a linha.
6. **Onde aparece**: ERP (seção "Rotinas de hoje" com o grupo "Acompanhar", "Ficou para trás na equipe", o vermelho e a
   visão Semana), app Meu Dia (Hoje) e API: `GET /api/v1/my-day` ganha `routines`, `day_routines`, `team_late`,
   `summary.routines` e `summary.week_routines`; `overdue` aceita `kind: routine`; `POST /api/v1/my-day/routines/check`
   (e `POST /erp/meu-dia/rotinas/feito`).

## Consequências

- Na primeira vez, o que ficou para trás dos últimos 30 dias aparece de uma vez em vermelho (por exemplo, a leitura do
  mês anterior). É o efeito pedido: some com o trabalho feito ou com o Feito.
- Boletos e leituras abrem uma rotina por condomínio com relógio ou com financeiro: prédio sem relógio não tem leitura.
- Fora do escopo desta entrega (proposta no documento da análise): acordos perto da quebra, processo judicial parado,
  boleto recusado pelo banco, previsão de caixa negativa, reajuste de contrato, dissídio (falta a data-base no
  cadastro), assembleia anual e prazos do edital, malote parado e push no celular para as rotinas.

## Testes

- `tests/legacy/Unit/MyDayRoutinesRulesTest.php`: calendário do mês (5º dia útil, dia 20 antecipado, feriado local,
  dias por condomínio), marcos de atraso, quem vê o quê, linha e quando aparece.
- `tests/legacy/Integration/MyDayRoutinesTest.php`: financeiro, operador, auxiliar, gerente e administrador global;
  fecho automático (fatura emitida), Feito e desfazer, 403/404/422, o que ficou para trás e a equipe.
- `tests/legacy/Integration/MyDayTest.php`: resumo com `routines` e `week_routines`.
