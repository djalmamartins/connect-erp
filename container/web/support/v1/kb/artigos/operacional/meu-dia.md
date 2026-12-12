---
codigo: CN-010
titulo: Meu Dia: a sua agenda e as suas tarefas
resumo: Veja num lugar só os compromissos do dia e da semana, os chamados que estão com você, as vistorias que vencem, as manutenções agendadas dos prédios, as tarefas que se repetem e as visitas da quinzena em todos os prédios.
categoria: operacional
rota: /meu-dia
menu: Meu Dia
icone: time-outline
situacao: funciona
relacionados: vistorias, chamados
palavras: meu dia, agenda, calendário, tarefas, compromisso, agendar, semana, hoje, atrasada, atrasado, ficou para trás, vermelho, SAC, sem responsável, repetir, recorrente, todo mês, todo dia 28, boletos, leitura de água, gás, rotinas, rotinas automáticas, papel, financeiro, operacional, atendente, gerente, auxiliar administrativo, administrador, salário, FGTS, INSS, adiantamento, prestação de contas, cobrança, seguro, mandato do síndico, acompanhar, ficou para trás na equipe, visitas, quinzena, 15 dias, de 15 em 15, de 30 em 30, a partir do dia, dia de início, fechamento, manutenção, manutenções, manutenção agendada, elevador, caixa d'água, bombas, extintores, para-raios, fim de semana, sábado, domingo, feriado, sexta-feira, segunda-feira, dia útil, passar para segunda, CN-010
rascunho: nao
---

Veja num lugar só os compromissos do dia e da semana, os chamados que estão com você, as vistorias que vencem e os documentos para vencer.

```tela erp-meu-dia
rota: /meu-dia
legenda: Meu Dia no ERP
1: menu | Meu Dia no menu lateral
2: main :is(a,button):has-text("Novo compromisso") | Botão {{Novo compromisso}}
3: main :text("Ficou para trás") | O que ficou para trás, em vermelho
```

## Onde fica

No menu lateral, clique em [[Meu Dia]], logo abaixo do Dashboard. A tela abre sempre no dia de hoje.

## O que a tela mostra

- **Cartões do topo:** quantos compromissos você tem no dia (e quanto tempo somam), quantos chamados esperam uma data, quantos aguardam o cliente, o que está atrasado e quantas vistorias caem na semana.
- **Faixa dos dias:** o dia que você está vendo fica sempre no meio, em verde e maior, com 3 dias antes e 3 depois (no celular, 2 e 2). Abrindo a tela, o do meio é hoje; os dias que já passaram ficam mais claros. O número dourado em cada dia diz quantos itens ele tem. Dia com algo que ficou para trás fica com a borda e o número em **vermelho**. Clique num dia para ele ir para o meio, ou use as setas das pontas para andar um dia de cada vez (para frente, ver o que vem; para trás, ver se ficou algo pendente).
- **Agenda:** na aba **Dia**, os compromissos por horário e, no alto, o que vale para o dia todo (vistoria marcada, manutenção agendada, prazo de chamado). Na aba **Semana**, a lista de cada dia.
- **Para agendar:** os chamados atribuídos a você que ainda não têm horário, com a etiqueta Urgente, Importante ou Rotina e o prazo.
- **Sem responsável no SAC:** para quem atende chamados, os chamados abertos que ainda não têm ninguém, com o botão {{Atender}}.
- **Aguardando cliente**, **Próximas vistorias** e **Documentos e vencimentos**.
- **Painel da visita:** ao escolher uma vistoria, mostra o que acompanhar no condomínio (chamados abertos, documentos que vencem, pendências da última vistoria e a última visita) e o botão {{Iniciar visita}}. Em monitor grande ele fica na terceira coluna; no notebook, a tela divide em duas (Agenda e Para agendar) e o painel ocupa a largura toda, em cima quando há uma visita escolhida e embaixo enquanto não há.

## Como marcar um compromisso

1. Clique em {{Novo compromisso}}.
2. Preencha **O que é**, o **Dia**, o **Início** e, se quiser, o **Fim**.
3. Escolha o **Tipo** e, se for num condomínio, o **Condomínio**.
4. Se a tarefa se repete, escolha em **Repetir** (veja abaixo).
5. Clique em {{Marcar}}.

## Sábado, domingo e feriado

Nada do Meu Dia fica para o fim de semana ou para um feriado:

- **Tarefas, compromissos, visitas e manutenções** que cairiam no sábado, no domingo ou num feriado aparecem no **dia útil anterior** (sábado e domingo vão para a sexta). No compromisso aparece a data original, por exemplo **Era sáb 12/12**.
- Se precisar, quem está com a tarefa clica em {{Passar para seg 14/12}} (no app, em **Adiar ou mudar o horário**, o primeiro atalho) e ela vai para o próximo dia útil depois da data original.
- A tarefa que se repete **Todo dia** não aparece no sábado, no domingo e nos feriados.
- **Contas a pagar** que vencem no sábado, no domingo ou num feriado aparecem no **próximo dia útil** (a segunda), com a etiqueta **Vence sáb 12/12**, e só ficam atrasadas depois desse dia. A **guia de imposto** (FGTS, INSS, DARF) continua no dia útil anterior, como manda a lei. O vencimento gravado na conta não muda.
- Contam como feriado os nacionais, os dias sem banco (Carnaval, Sexta-feira Santa e Corpus Christi) e os feriados do estado e da cidade do condomínio cadastrados no Livro-caixa.
- Se você marcar no sábado uma tarefa para o próprio sábado, ela fica no sábado (a sexta já passou).

## Tarefa que se repete

Para o que acontece sempre, como a conferência dos boletos ou a leitura de água e gás, marque uma vez só:

1. Clique em {{Novo compromisso}} e escolha no **Dia** o dia de início, de onde a conta começa (por exemplo, 20).
2. Em **Repetir**, escolha **Todo dia**, **De 15 em 15 dias** ou **De 30 em 30 dias**. O normal é **Não repetir**. A partir do dia 20, de 15 em 15 dias, a tarefa cai nos dias 20, 5, 20...
3. Se tiver fim, preencha **Repetir até**. Vazio, repete até você parar.
4. Clique em {{Marcar}}.

As próximas datas entram sozinhas na agenda (sempre dois meses à frente), no ERP e no app Meu Dia, com o lembrete de 15 minutos antes. No compromisso aparece a regra, como **De 15 em 15 dias**. As tarefas que já se repetiam do jeito antigo (de segunda a sexta, toda semana, todo dia 28 do mês) continuam como estavam; para trocar, pare de repetir e marque de novo. Cada data é um compromisso normal: dá para concluir, cancelar ou adiar só aquela. Se passar sem ser feita, fica em vermelho só até chegar a próxima, para não acumular.

A lista **Tarefas que se repetem**, na coluna Para agendar, mostra as suas regras e a próxima data. Para parar, clique em {{Parar de repetir}}: as datas de amanhã em diante saem da agenda e o que já passou fica.

Quem tem a permissão **Ver o Meu Dia da equipe** pode marcar a tarefa que se repete para outra pessoa, em **Para quem**. O horário de um chamado não se repete.

## Visitas da quinzena

De 15 em 15 dias é preciso passar em todos os prédios. No alto do Meu Dia, clique em {{Visitas da quinzena}}. A quinzena vai do dia 1 ao 15 e do 16 ao fim do mês.

A tela mostra quantos prédios já foram visitados, quantos estão agendados, quantos estão atrasados e quantos faltam, e a lista de todos os condomínios do seu acesso com a situação de cada um:

- **Feita:** teve vistoria concluída no condomínio na quinzena, ou a visita marcada foi concluída.
- **Em andamento:** a vistoria foi começada e ainda não terminou.
- **Agendada:** tem visita marcada, com dia, hora e quem vai. Se o dia passou, fica **Agendada, atrasada**.
- **Falta:** ainda sem visita.

Para agendar todos de uma vez:

1. Clique em {{Agendar os que faltam}}.
2. Escolha **Quem vai** (se você vê a equipe), o horário da primeira visita, quantas visitas por dia e quantos minutos em cada.
3. Clique em {{Agendar}}.

O sistema marca uma **Visita** para cada prédio que falta, nos dias úteis que restam da quinzena (sem sábado, domingo e feriado nacional), uma depois da outra, com 30 minutos entre elas para o deslocamento. Se não couber, põe mais visitas por dia. Elas entram no Meu Dia de quem vai, que recebe um aviso no celular. Dá para adiar cada uma depois. Ao concluir a vistoria do prédio, a visita marcada é concluída sozinha.

Use as setas para ver as quinzenas anteriores: é o **fechamento**, com quais prédios foram visitados e quais **Ficaram sem visita**.

## Como agendar um chamado

1. Em **Para agendar**, clique em {{Agendar}} no chamado.
2. O formulário já vem com o assunto e o condomínio do chamado. Escolha o dia e o horário.
3. Clique em {{Marcar}}. O chamado sai da lista e entra na agenda.

Quando terminar, use o botão de concluir (✓) no compromisso. Para desmarcar, use o de cancelar (×).

## Manutenções agendadas

Toda manutenção cadastrada em [[SAC > Atendimento > Manutenções]] aparece no Meu Dia de **toda a equipe**, no dia da data prevista, para ninguém esquecer: revisão do elevador, limpeza da caixa d'água, bombas, extintores, para-raios.

- Cada pessoa vê as manutenções dos condomínios do seu acesso. Quem acessa todos os condomínios vê todas.
- No alto do dia aparece **Manutenção:** com o serviço e o condomínio, a periodicidade e o fornecedor. Clique para abrir a manutenção.
- Na visão **Semana**, cada manutenção aparece no seu dia. A concluída aparece como **Feita**.
- Manutenção que passou da data sem ser concluída entra em **Ficou para trás**, em vermelho, para todo mundo, até alguém concluir na tela de Manutenções. Se ela não vai mais acontecer, cancele a manutenção, e ela sai do Meu Dia.

Exemplo: a revisão mensal do elevador do Edifício Serra do Curral, em Belo Horizonte, marcada para sexta, aparece na sexta no Meu Dia do operador, do financeiro e do gerente que atendem o prédio. Se ninguém concluir, na segunda ela está em vermelho para todos.

## Contas a pagar da semana

Quem cuida do financeiro de um condomínio vê as contas a pagar do prédio no Meu Dia, no dia do vencimento: água, luz, telefone, salários, guias de impostos e qualquer outra conta lançada em [[Financeiro > Contas a pagar]].

- **De quem é a conta**: aparece para o **Responsável financeiro** escolhido no cadastro do condomínio ([[Condomínios > Editar]], em Contrato de administração), para quem está marcado como responsável ou na equipe do item **Contas fixas do condomínio** do [[Checklist de chegada]] e para todos do **Financeiro** e do **Auxiliar administrativo** que atendem o prédio.
- **Meses à frente**: ao andar para frente na faixa dos dias, as contas fixas de um mês que ainda não foi gerado aparecem no dia certo com a etiqueta **Conta fixa prevista**. Elas não têm baixa ainda; o botão **Ver conta fixa** abre o lançamento fixo. Quando o mês chega, a conta é gerada sozinha e ganha os botões de baixa.
- **Ao meio-dia**: conta que vence hoje (ou já venceu) e continua sem baixa às 12h gera um aviso no sininho da administração (Gerente e Administrador global), **Contas sem baixa ao meio-dia**, com as contas e o total, para cobrar ou corrigir.
- **Na segunda-feira às 7h**, o sininho avisa "Contas da semana" com quantas vencem de segunda a domingo, o total e quantas são débito automático. A visão **Semana** mostra cada conta no seu dia.
- **Paguei hoje** dá a baixa na hora, com a data de hoje e a conta bancária sugerida da conta. É a mesma baixa de Contas a pagar. Sem conta bancária sugerida, use **Dar baixa**, que abre a conta.
- **Débito automático**: no dia do vencimento aparece **Caiu, conferido** (confira no extrato; a conta é baixada na data do vencimento) e **Não caiu** (os gerentes recebem um aviso e a conta continua em vermelho até ser paga).
- Conta vencida e não paga entra em **Ficou para trás**, em vermelho, até ser paga.
- Conta de valor que muda todo mês (água, por exemplo) ganha o aviso **% acima da média** quando passa 30% da média dos 3 últimos pagamentos. Pode ser vazamento: vale conferir antes de pagar.
- **Contas da Connect**: quem cuida de [[Minha empresa > Painel do mês]] também vê, no mesmo lugar, as contas da própria Connect (aluguel, Cemig, Copasa, CRA-MG, impostos), com o nome **Connect (Minha empresa)**. A baixa dessas é em Minha empresa: o botão **Dar baixa** abre os lançamentos do mês. Conta de luz ou água ainda sem o valor do mês aparece com **Falta o valor do mês**.

## Rotinas automáticas de cada papel

O Meu Dia mostra sozinho o que cada pessoa tem de fazer no mês, conforme o seu papel, sem ninguém precisar cadastrar tarefa. Cada rotina aparece por condomínio, no quadro **Rotinas de hoje**, desde o dia em que começa até o prazo.

| Papel | O que é dele |
| --- | --- |
| Financeiro | Salário no 5º dia útil (aparece 3 dias úteis antes), FGTS e INSS até o dia 20, adiantamento (se o condomínio tiver), prestação de contas do 1º ao 5º dia útil, boletos do mês seguinte a partir do dia 28, conferir as baixas no dia seguinte ao vencimento, cobrança das unidades com 5, 15, 30, 45 e 60 dias de atraso, [férias dos funcionários](artigo:ferias-dos-funcionarios) a avisar e a marcar (45 dias antes) |
| Operador | Leitura de água e gás a partir do dia 28, reservas e entregas do dia, visitantes |
| Atendente | Convites de moradores que não foram aceitos |
| Gerente | Seguro e contrato a vencer, mandato do síndico a vencer, e acompanha tudo do financeiro |
| Auxiliar administrativo | Tudo do financeiro, do operador e do atendente, como dele |
| Administrador global | Tudo do sistema: o administrativo, os avisos do sistema (certificado do banco, índice de correção, avisos que não saíram) e acompanha todos os papéis |

- **Feito**: a rotina que só a pessoa sabe se fez (salário, guias, baixas, cobrança, boletos, leituras) tem o botão {{Feito}}. Ao marcar, ela sai do Meu Dia de quem faz e de quem acompanha. Para desfazer, peça ao administrador.
- **Fecha sozinha**: a prestação de contas sai quando é enviada, os boletos quando são gerados e a leitura quando todos os relógios do condomínio foram lidos. O quadro mostra quanto falta, por exemplo "3 de 6 relógios lidos".
- **Acompanhar**: o que é de outro papel aparece com a etiqueta **Acompanhar**, sem o botão. Quando quem faz fecha, sai de quem acompanha também.
- Os dias da leitura, dos boletos e do adiantamento mudam por condomínio em [[Configurações > Aplicativo e notificações > Alertas]]. O feriado do condomínio conta para o dia útil.
- Rotina que passou do prazo sem ser feita entra em **Ficou para trás**, em vermelho, para quem faz. Para o gerente e o administrador, a do operador e do atendente só aparece quando atrasa.

Exemplo: no Edifício Serra do Curral, em Belo Horizonte, o salário vence no 5º dia útil de dezembro. A partir de três dias úteis antes, o financeiro vê **Pagar o salário dos funcionários** com {{Feito}}, e o gerente vê a mesma linha com **Acompanhar**. Quando o financeiro marca Feito, sai dos dois.

## Ficou para trás na equipe

O gerente, o auxiliar administrativo e o administrador global veem no fim do dia de hoje o quadro **Ficou para trás na equipe**: cada pessoa da equipe com tarefa, chamado, conta ou rotina atrasada, quantas são, desde quando, e as cinco mais antigas. Só entram os condomínios do seu acesso.

## Tarefa que ficou para trás

O que não foi feito no dia marcado não some. No dia original ele fica em vermelho com a etiqueta **Atrasada, levada para hoje**, e no dia de hoje aparece no alto da agenda, no quadro vermelho **Ficou para trás**, com a data de origem e há quantos dias está atrasado. Ele continua sendo levado para o dia seguinte até ser fechado.

Entram no quadro:

- compromisso ou tarefa de um dia anterior que não foi concluído nem cancelado (até 30 dias para trás);
- chamado do SAC atribuído a você com o prazo vencido (o que está aguardando o cliente não entra);
- vistoria atrasada;
- item do checklist de chegada vencido;
- manutenção agendada que passou da data sem ser concluída (para toda a equipe);
- rotina automática do seu papel que passou do prazo.

Para fechar, use {{Concluir}} na tarefa, ou resolva o chamado, faça a vistoria ou regularize o item. Aí ele sai do quadro e o dia volta ao normal.

O item **Meu Dia** do menu lateral mostra em vermelho quantas tarefas estão atrasadas, e todo dia às 7h o sininho avisa "Tarefas atrasadas no Meu Dia" para quem tem alguma.

## Vistoria que vira chamado

Em [[SAC > Atendimento > Vistorias]], no {{Configurar}}, cada plano de vistoria tem um **Responsável**. Quando a vistoria está para vencer, o sistema abre um chamado de vistoria para essa pessoa, que aparece no Meu Dia dela. Ao concluir a vistoria, o chamado é resolvido sozinho, e o que teve problema vira um chamado de pendências do condomínio.

## Aparecer no balão do SAC

Quem atende chamados vê, no fim da tela, o quadro **Balão do SAC no site**. Clique em {{Autorizar aparecer}} para o site mostrar seu primeiro nome e sua foto como **online** enquanto você está no sistema, em dia útil e no horário de atendimento. Para sair, clique em {{Não aparecer mais}}. Sem autorizar, você atende normalmente, só não aparece no site. E-mail, sobrenome e telefone nunca aparecem.

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- A tela só junta o que já existe no sistema: a agenda, os chamados atribuídos a você, os planos de vistoria em que você é o responsável e os itens do checklist de chegada sob sua responsabilidade. Nada muda quando você só abre a tela.
- "Agendar" um chamado cria um compromisso ligado a ele; o chamado sai da lista "Para agendar" enquanto o compromisso estiver marcado.
- Quando uma vistoria vence em breve, a rotina das 7h abre um chamado de vistoria para o responsável do plano. Ao concluir a vistoria, esse chamado é resolvido sozinho e os itens com problema viram um chamado de pendências.
- No balão do SAC, conta como online quem atende chamados, autorizou aparecer e abriu uma tela do ERP ou do SAC nos últimos 5 minutos. A autorização e a retirada entram no histórico.
- Atrasado é o que tinha data antes de hoje e ainda está aberto. Nada é mudado de data: o item continua no dia original (em vermelho) e só é mostrado de novo em hoje. Um chamado agendado num compromisso atrasado aparece uma vez só.
- A rotina das 7h manda um aviso por dia no sininho para quem tem atraso e marca como lido o aviso do dia anterior, para o sininho não acumular. Nenhum e-mail vai para morador.
- Os chamados sem responsável aparecem só para quem tem a permissão de atender chamados e só dos condomínios do seu acesso.
- Tarefa que se repete: a regra fica guardada e cada data vira um compromisso comum, criado dois meses à frente ao salvar, ao abrir o Meu Dia e pela rotina de todo dia. A mesma data nunca entra duas vezes, e uma data adiada não volta para o dia original. Parar de repetir entra no histórico.
- Visitas da quinzena: a tela só lê as vistorias e as visitas marcadas dos condomínios do seu acesso. "Agendar os que faltam" cria as visitas de uma vez e entra no histórico.
- Manutenções agendadas: a tela só lê o cadastro de Manutenções dos condomínios do seu acesso. Nada muda na manutenção quando ela aparece no Meu Dia; a conclusão é feita na tela de Manutenções.
- Rotinas automáticas: a tela calcula as rotinas a partir do que já existe (funcionários, faturas, relógios, prestação, seguros, contratos, síndico, convites). Só o {{Feito}} grava, uma marca por rotina, condomínio e mês, que entra no histórico. A API é `POST /api/v1/my-day/routines/check`.
- Cada pessoa vê o próprio dia. Ver o dia de outra pessoa ou marcar compromisso para ela exige a permissão "Ver o Meu Dia da equipe". Toda marcação, conclusão e cancelamento entra no histórico.

Um exemplo: a gerente abre o chamado "Portão quebrado" e atribui a você. Ele aparece em **Para agendar** com a etiqueta Urgente. Clique em {{Agendar}}, escolha o horário, e ele entra na sua agenda do dia.

## Quem pode usar

Todo mundo da equipe com acesso ao ERP vê o próprio dia. Quem tem a permissão **Ver o Meu Dia da equipe** escolhe, no alto da tela, de quem quer ver o dia e pode marcar compromissos para outras pessoas. O administrador libera em [[Studio > Usuários]].

>> Veja também: [Vistorias nos condomínios](artigo:vistorias) e [Abrir e acompanhar chamados](artigo:chamados).
