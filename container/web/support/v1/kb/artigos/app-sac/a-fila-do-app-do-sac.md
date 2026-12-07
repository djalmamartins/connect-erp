---
codigo:
titulo: Entrar no app do SAC e usar a fila
resumo: Como a equipe da Connect entra no app Connect SAC com o login do ERP, lê a fila de chamados (meus, sem responsável, atrasados e todos), filtra por condomínio e aparece online no balão de atendimento do site.
categoria: app-sac
rota:
menu: App do SAC > Fila
icone: headset-outline
situacao: guia
relacionados: atender-um-chamado-pelo-celular, abrir-um-chamado-pelo-app-do-sac, buscar-chamados-e-perfil-no-sac, app-do-sac-no-celular
palavras: SAC, fila, chamados, meus, sem responsável, atrasados, balão do site, online, atendimento, protocolo
rascunho: nao
---

O **Connect SAC** é o app da equipe da Connect para atender os chamados pelo celular. São os mesmos chamados do Help Desk do ERP: o que você faz no app aparece lá na hora, e o contrário também. O login é o **mesmo do ERP**.

```tela app-sac-login
app: sac
rota: /login
sessao: nenhuma
legenda: Entrar no SAC
1: input >> nth=0 | E-mail ou CPF do ERP
2: input >> nth=1 | Senha do ERP
3: text="Entrar" >> nth=-1 | Botão {{Entrar}}
```

## A fila

```tela app-sac-fila
app: sac
rota: /
legenda: Fila de atendimento
1: text=no site >> nth=0 | Online no balão do site
2: [aria-label^="Meus"] | Meus, Sem resp., Atrasados e Todos
3: text=Todos os condomínios | Filtro por condomínio
4: [aria-label^="Abrir o Meu Dia"] | Atalho do Meu Dia
5: text=SAC202611290001 | Cada chamado, com o prazo
```

1. Entre com o **e-mail ou CPF** e a **senha** do ERP.
2. Na **Fila**, toque num dos quatro números grandes para escolher a lista:
   - **Meus**: os chamados que estão com você;
   - **Sem resp.**: os que ainda não têm responsável;
   - **Atrasados** (em vermelho quando tem algum): os que passaram do prazo;
   - **Todos**: todos os abertos do seu acesso.
3. Para ver só um condomínio, toque em **Todos os condomínios** e escolha.
4. Toque num chamado para atender.

Cada linha mostra o **assunto**, o condomínio e a **unidade**, por onde chegou (WhatsApp, App, Telefone...), quem pediu e o **prazo** num selo: vermelho com o tempo de atraso ("Atrasado 1h30") ou a hora em que vence. A faixa colorida à esquerda é a **prioridade** (vermelho urgente, laranja alta, dourado média, cinza baixa). Embaixo ficam o protocolo (SAC ou OCO) e há quanto tempo chegou; à direita, a foto de quem está com ele.

## Online no balão do site

O selo **Online no site**, ao lado do seu nome, mostra se o **seu primeiro nome** está aparecendo no balão de atendimento do site para quem visita, no horário de atendimento. Para ligar ou desligar, toque no selo ou vá em **Perfil** > **Aparecer no balão do site**.

> O botão **Meu Dia** abre o app Meu Dia com a sua agenda. O pontinho vermelho avisa que há algo atrasado lá.
