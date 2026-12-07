---
codigo:
titulo: App Meu Dia no celular (iPhone e Android)
resumo: A sua agenda de trabalho no celular, com lembrete antes de cada compromisso, resumo das 7h, as tarefas atrasadas em vermelho e tarefa marcada por outra pessoa da equipe.
categoria: operacional
rota: /meu-dia
menu:
icone: phone-portrait-outline
situacao: guia
relacionados: meu-dia, chamados
palavras: app, aplicativo, sem internet, offline, sem conexão, adiar, remarcar, mudar horário, face id, digital, biometria, touch id, vistoria pelo celular, fazer vistoria no app, check-in, painel da visita, checklist de chegada, visita ao condomínio, celular, iphone, android, meu dia, lembrete, notificação, push, tarefa atrasada, atrasada, agenda no celular, marcar tarefa para outra pessoa, repetir, tarefa que se repete, recorrente, todo mês, todo dia 28, visitas da quinzena, 15 dias, todos os prédios
manual: sim
rascunho: nao
---

O app **Meu Dia** é a mesma agenda da tela [[Meu Dia]] do ERP, no celular. Ele mostra o que você tem para fazer, avisa antes de cada compromisso e deixa em vermelho o que ficou para trás.

```tela app-meu-dia-erp
app: meu-dia
rota: /semana
legenda: A semana no app Meu Dia
```

## Como entrar

1. Abra o app **Meu Dia Connect** no celular.
2. Entre com o **mesmo e-mail e senha do ERP**. Se a sua conta usa verificação em duas etapas, digite o código do aplicativo autenticador.
3. Na primeira vez, o celular pergunta se pode mostrar notificações. Toque em **Permitir**: é assim que chegam os lembretes.

Quer abrir sem digitar a senha? Em **Conta**, ligue **Abrir com Face ID** (ou digital, no Android). A partir daí o app pede o Face ID ou a digital ao abrir e ao voltar depois de 5 minutos fora. A trava mostra "Olá de novo" com o seu nome e o botão {{Abrir com Face ID}}; se não der certo, toque em {{Entrar com e-mail e senha}}.

Esqueceu a senha? Troque pela tela de login do ERP no computador. Só entra quem tem acesso ao ERP.

## As quatro abas

- **Hoje:** "Bom dia" com o seu nome e a sua foto (que abre a Conta), a faixa dos 7 dias (toque num dia para ver), o cartão azul do andamento (o anel com quantos compromissos já foram feitos e o próximo, com quanto falta), as atrasadas em vermelho, a agenda por horário com a linha dourada do agora e, embaixo, os blocos de **Também hoje** (contas, rotinas, vistorias, manutenções, chamados, equipe, vencimentos e Visitas): toque num bloco para abrir a lista.
- **Semana:** de segunda a domingo. As setas ao lado do título mudam a semana; as barras mostram de longe os dias cheios e os livres, e tocar numa barra abre o dia em Hoje. Cada dia tem o número grande à esquerda e os compromissos com um ponto na cor do tipo; dias livres seguidos ficam numa linha só. Tocar num compromisso abre as mesmas ações de Hoje.
- **Nova tarefa:** marca uma tarefa ou compromisso na agenda.
- **Conta:** o cartão azul com foto, e-mail e papel, **Ver o dia de** com as fotos da equipe, os lembretes, o Face ID ou a digital, **Abrir o SAC**, a versão do app e o botão {{Sair deste aparelho}}.

## Tarefas atrasadas ficam em vermelho

O que ficou para trás (um compromisso de ontem que não foi concluído, um chamado com o prazo vencido, uma vistoria vencida) aparece num quadro **vermelho** no alto da aba **Hoje**, com há quantos dias está atrasado. Ele continua aparecendo todos os dias, até ser fechado. Na faixa dos dias, o dia em que a tarefa ficou para trás também fica vermelho. O número no ícone do app é a quantidade de tarefas atrasadas.

Para fechar: toque na tarefa e escolha **Concluir**. Chamado fecha no SAC: toque nele e escolha **Abrir no app do SAC** para responder, ou **Marcar horário para atender**. Quando fecha, sai do vermelho e tudo volta ao normal.

## Contas a pagar

Quem cuida do financeiro de um condomínio vê, em **Hoje**, as contas a pagar que vencem no dia, com o resumo da semana, e em **Semana** cada conta no seu dia. Toque na conta:

- **Paguei hoje** dá a baixa no ERP com a data de hoje e a conta bancária sugerida.
- No **débito automático**, a partir do dia do vencimento: **Caiu, conferido** (baixa na data do vencimento) ou **Não caiu** (avisa os gerentes e a conta fica em vermelho até ser paga).
- Conta vencida e não paga aparece em vermelho no topo de Hoje até ser paga.

## Painel da visita

Na aba **Hoje**, abra o bloco **vistorias** e toque na vistoria para abrir o **Painel da visita** do prédio, para ver antes de entrar:

- **O que acompanhar:** quantos chamados estão abertos (em vermelho quando há urgente), os documentos e vencimentos do prédio (em vermelho quando algum já venceu) e as pendências da última vistoria, com a data dela. Toque em **Ver** na linha da última vistoria para abrir o que foi respondido, com as fotos e o resumo; em {{Só os problemas}} ficam só os itens com problema.
- **Como chegar:** abre o endereço do prédio no Mapas do iPhone (ou no app de mapas do Android), no Google Maps ou no Waze. O app só passa o nome e o endereço do prédio para o mapa escolhido.
- **Checklist de chegada:** portaria e livro de ocorrências, zelador ou síndico, pendências da última vistoria, áreas comuns e fotos. Marque cada item ao fazer. O checklist fica só no seu celular e recomeça na visita seguinte.
- **Iniciar vistoria:** faz o check-in com a localização do celular e abre a vistoria (veja abaixo). Se já tem uma vistoria em andamento no prédio, o botão vira **Continuar vistoria**.
- **Abrir chamado com foto no SAC:** abre o **Novo chamado** no app do SAC.
- **Chamados abertos** e **documentos e vencimentos** do prédio: toque num chamado para abrir no app do SAC.

O painel mostra só os prédios que você atende, com as mesmas regras de acesso do ERP.

## Fazer a vistoria pelo celular

1. No **Painel da visita**, toque em {{Iniciar vistoria}}. Na primeira vez, o celular pergunta se pode usar a localização: toque em **Permitir**. Ela serve só para o check-in e para marcar onde cada foto foi tirada.
2. Se você estiver longe do condomínio, ou o celular estiver sem sinal de localização, o app pede o **Motivo do check-in** (por exemplo, "estou na portaria dos fundos"). Escreva e toque em {{Iniciar com o motivo}}.
3. Em cada item, toque em **Conforme**, **Com problema** ou **Não se aplica**. Em **Com problema**, descreva o que está errado e toque em {{Salvar problema}}. Cada resposta é salva na hora.
4. Toque em **Foto** para tirar ou escolher a foto do item. Os itens com **Foto obrigatória** em vermelho ainda precisam de foto. As fotos já enviadas aparecem em miniatura embaixo do item: toque numa delas para ver na tela inteira e no **X** para fechar. Se mandou a foto errada, abra a foto e toque em {{Remover foto}}: ela sai do item e o arquivo é apagado. Depois de concluída, a vistoria não muda mais.
5. No fim, escreva o resumo se quiser e toque em {{Concluir vistoria}}. Se faltar algum item, o app mostra qual.

Se a vistoria não puder ser feita (por exemplo, a portaria não liberou a entrada), toque em {{Não dá para fazer a vistoria}}, escreva o motivo e toque em {{Cancelar vistoria}}. As respostas e as fotos ficam guardadas, mas a vistoria não pode mais ser concluída; para visitar de novo, comece outra.

Ao concluir, o chamado da vistoria é resolvido e os itens **Com problema** viram um chamado de pendências, igual à vistoria feita no ERP. Só quem tem a permissão de fazer vistorias vê o botão.

## As cores da agenda

Cada compromisso tem uma faixa colorida à esquerda: **verde** quando já foi feito, **vermelho** quando ficou para trás, **azul** para reunião, **verde-claro** para tarefa, **amarelo** para prazo e **dourado** para atendimento do SAC. A hora fica à esquerda, e o que já foi feito aparece riscado.

## Concluir, cancelar ou reabrir

Toque no compromisso na aba **Hoje** e escolha **Concluir** ou **Cancelar**. Se concluiu sem querer, toque de novo e escolha **Reabrir**.

## Adiar um compromisso

Toque no compromisso e escolha **Adiar ou mudar o horário**. Os atalhos são **+1 hora**, **Amanhã** e **Segunda**, no mesmo horário. Um compromisso que ficou para trás ganha também o atalho **Hoje**. Para outro dia, toque em **Outro dia e hora**, escolha o dia e a hora e toque em {{Adiar}}. Se você não informar a hora de fim, o compromisso mantém a mesma duração. Só dá para adiar um compromisso em aberto: um concluído precisa ser reaberto antes. A mudança entra no histórico e o lembrete do celular muda junto.

## Repetir em outro dia

Para fazer de novo a mesma tarefa (por exemplo, a ronda da semana que vem), toque no compromisso e escolha **Repetir em outro dia**. A aba **Nova** abre já preenchida com o título, o tipo, a descrição e o horário, no dia seguinte. Mude o dia se precisar e toque no botão **Salvar** de baixo. O compromisso original não muda, e a cópia não fica ligada a chamado.

## Marcar uma tarefa

1. Abra a aba **Nova tarefa**.
2. Escreva **O que fazer**, toque no ícone do **Tipo** e, em **Quando**, escolha Hoje, Amanhã, o dia da semana que vem ou **Outro dia**, e a hora em que **Começa**.
3. Se tiver a permissão para a equipe, toque na foto de quem vai fazer em **Para quem**.
4. Toque no botão de baixo, que diz para quando vai (por exemplo, {{Salvar para amanhã, 09:00}}).

Num chamado de **Para agendar**, toque nele para marcar o horário de atender: a tarefa já vem com o assunto do chamado.

## Tarefa que se repete

Na aba **Nova tarefa**, escolha em **Repetir**: **Não** (o normal), **Todo dia**, **15 em 15** ou **30 em 30** dias. O campo **Dia** passa a se chamar **A partir do dia**: é dali que a conta começa, e o app mostra as próximas datas. Exemplo: a partir do dia 20, de 15 em 15 dias, a tarefa cai nos dias 20, 5, 20... Se tiver fim, preencha **Repetir até**. As próximas datas entram sozinhas na agenda, no app e no ERP, com o lembrete de 15 minutos antes.

As tarefas que já se repetiam do jeito antigo (de segunda a sexta, toda semana, todo dia 28) continuam como estavam. Para trocar, pare de repetir e marque de novo com a nova opção.

Embaixo da aba **Nova tarefa** fica a lista **Suas tarefas que se repetem**. Toque numa delas, ou no compromisso, e escolha **Parar de repetir**: as datas de amanhã em diante saem da agenda e o que já passou fica.

## Visitas da quinzena

Em **Hoje**, toque no bloco **Visitas** para ver todos os prédios do seu acesso: quais já foram visitados na quinzena (dia 1 ao 15 e 16 ao fim do mês), quais estão agendados, atrasados ou faltam. Toque em {{Agendar}}, na barra de baixo, para marcar uma visita em cada prédio que falta, nos dias úteis que restam, com quantas visitas por dia você quiser. Cada prédio abre o Painel da visita; ao concluir a vistoria, o prédio fica como feito. As setas mostram as quinzenas que passaram, com o fechamento.

## Marcar uma tarefa para outra pessoa

Quem tem a permissão **Ver o Meu Dia da equipe** escolhe em **Para quem** qualquer pessoa da equipe. A tarefa entra no Meu Dia dela (no ERP e no app) e ela recebe um aviso no celular: "Fulano marcou uma tarefa para você", com o que é, o dia e a hora. Na aba **Conta**, em **Ver o dia de**, dá para acompanhar o dia de outra pessoa nas abas Hoje e Semana.

## Lembretes

- **15 minutos antes** de cada compromisso marcado na semana.
- **Às 7h**, um resumo do dia: quantos compromissos, quantos chamados para agendar e quantas tarefas estão atrasadas.
- **Na hora**, quando alguém marca uma tarefa para você.

Os lembretes podem ser desligados em **Conta > Lembretes neste celular**. Ao sair do app, o celular para de receber os avisos da sua conta.

## Sem internet

Se o celular ficar sem internet, as abas **Hoje** e **Semana** continuam mostrando o último dia e a última semana que você abriu, com um aviso amarelo: "Sem conexão. Mostrando os dados de hoje às 14:32". Quando a internet voltar, puxe a tela para baixo para atualizar. Sem internet não dá para concluir, adiar nem marcar tarefas: faça isso quando a conexão voltar. Os lembretes de 15 minutos continuam funcionando, porque ficam no próprio celular.

## O que acontece por trás

- O app usa a mesma API do ERP. As regras são as mesmas da tela: cada pessoa vê o próprio dia, e só quem tem a permissão da equipe vê o dia de outra pessoa ou marca tarefa para ela. Toda marcação, conclusão e cancelamento entra no histórico.
- O login fica guardado no cofre do celular (Keychain no iPhone, Keystore no Android). A senha nunca é guardada. A sessão termina sozinha depois de 30 dias sem uso, e o **Sair de todos os aparelhos** do ERP também desconecta o app.
- Os lembretes de 15 minutos ficam no próprio celular e funcionam mesmo sem internet; são refeitos toda vez que a aba Hoje carrega. O aviso de tarefa nova e o resumo das 7h vêm do servidor.
- A cópia para usar sem internet fica dentro do app, só com os últimos 7 dias abertos pela pessoa conectada, e é apagada ao tocar em **Sair deste aparelho**.
- As fotos da vistoria são mostradas pela API, com o login do app, e só para quem tem o condomínio no escopo, como na tela do ERP. O app não guarda as fotos fora da vistoria.
- O texto dos avisos traz só o título da tarefa, o condomínio e o horário: nada de dado de morador nem valor.

>> Veja também: [Meu Dia: a sua agenda e as suas tarefas](artigo:meu-dia) e [Abrir e acompanhar chamados](artigo:chamados).
