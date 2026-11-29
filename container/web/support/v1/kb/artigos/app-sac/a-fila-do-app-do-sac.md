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
1: text=Você está online no balão do site | Aparece no balão de atendimento do site
2: text=chamados atrasados | Aviso dos atrasados
3: text=Todos os condomínios | Filtro por condomínio
4: text=Meus >> nth=0 | Meus, Sem responsável, Atrasados e Todos
5: text=SAC202611290001 | Cada chamado, com o prazo
```

1. Entre com o **e-mail ou CPF** e a **senha** do ERP.
2. Na **Fila**, escolha a lista:
   - **Meus**: os chamados que estão com você;
   - **Sem resp.**: os que ainda não têm responsável;
   - **Atrasados**: os que passaram do prazo;
   - **Todos**: todos os abertos do seu acesso.
3. Filtre por condomínio na faixa de cima, se quiser.
4. Toque num chamado para atender.

O chamado em vermelho está **atrasado**. Cada linha mostra o protocolo (SAC ou OCO), o assunto, por onde chegou, o condomínio e a unidade, e quem está com ele.

## Online no balão do site

Com o app aberto e o botão ligado, o **seu primeiro nome** aparece no balão de atendimento do site para quem visita, no horário de atendimento. Desligue o botão para não aparecer.

> O cartão **Meu Dia de hoje** abre o app Meu Dia com a sua agenda.
