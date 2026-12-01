---
codigo: CN-001
titulo: Vistorias nos condomínios
resumo: Registra as visitas presenciais aos condomínios, com check-in pelo GPS do celular, checklist do que foi verificado, fotos e o relatório final.
categoria: operacional
rota: /operacional/vistorias
menu: Agenda > Atendimento > Vistorias
icone: list-outline
situacao: funciona
relacionados: meu-dia, checklist-de-chegada, chamados, manutencoes, ocorrencias, reservas-areas-comuns
palavras: vistorias, operacional, CN-001, quadro, equipe, problema, resolvido
rascunho: nao
---

Registra as visitas presenciais aos condomínios, com check-in pelo GPS do celular, checklist do que foi verificado, fotos e o relatório final.

## Onde fica

No menu lateral, abra [[Agenda > Atendimento > Vistorias]]. Confira o condomínio na barra superior: a tela mostra só os dados dele.

```tela vistorias
rota: /operacional/vistorias
condominio: residencial-jardim-das-acacias
legenda: Tela Vistorias
1: menu | Vistorias no menu lateral
2: main .erp-page-head__actions :is(a,button):has-text("Nova vistoria") | Botão {{Nova vistoria}}
3: main .erp-page-head__actions :is(a,button):has-text("Configurar") | Botão {{Configurar}}
4: main :is(form[method=get], .erp-filters) | Filtros: Condomínio e Situação
```

## Outros botões da tela

- {{Configurar}}: define a programação das vistorias e os itens do checklist.
- {{Nova vistoria}}: começa uma vistoria: escolha o condomínio, faça o check-in no local e siga o checklist.

## Responsável e chamado automático

No {{Configurar}}, cada plano por condomínio tem um **Responsável** (sem escolher, fica quem criou o plano). Quando a vistoria está para vencer (na quinzenal, 2 dias antes), a rotina das 7h abre um chamado "Vistoria quinzenal" para o responsável, com prazo no dia da vistoria. Ele aparece no [[Meu Dia]] da pessoa. Ao concluir a vistoria, o chamado é resolvido sozinho, e os itens marcados **Com problema** viram um chamado "Pendências da vistoria" do condomínio.

## A vistoria em quadro, igual ao checklist de chegada

Ao abrir uma vistoria, os itens aparecem em quadro, separados pelas seções do modelo (Fachada, Hidráulica, Elétrica...), do mesmo jeito do [[Checklist de chegada]] do condomínio.

1. No alto, o anel mostra quanto da vistoria já foi verificado, quantos problemas estão em aberto e quem está na equipe.
2. Use os filtros pequenos para ver só **A verificar**, **Com problema**, **Conforme**, **Falta foto** ou o que está **Comigo**.
3. Clique na cor da coluna **Situação** para trocar: *A verificar*, *Conforme*, *Com problema*, *Em andamento*, *Resolvido* ou *Não se aplica*. A lista abre por cima da tabela.
4. Clique no nome do item para abrir a **ficha ao lado**: situação, observação, foto, **Responsável**, **Equipe do item**, **Resolver até** e **Fazer em (Meu Dia)**. Clique em {{Salvar}}.
5. Na mesma ficha ficam as fotos do item e a **Conversa da equipe**, para combinar quem faz o quê.

> Quem abre a vistoria já fica como **Responsável** de todos os itens. Para passar um item para outra pessoa, abra a ficha dele, troque o **Responsável** (ou deixe em branco) e clique em {{Salvar}}.

> Com responsável ou equipe, o problema entra sozinho no [[Meu Dia]] de cada pessoa: no dia escolhido em **Fazer em** ou 3 dias antes do **Resolver até**. Se o dia passar sem resolver, volta em vermelho para hoje.

> **Com problema** pede a descrição do que foi encontrado. Escolhido pelo menu sem descrição, a ficha abre para você escrever.

## Depois de concluir: problemas até Resolvido

A vistoria concluída não muda mais o que foi visto na visita: o relatório e o PDF mostram o resultado do dia. Mas os itens **Com problema** continuam no quadro com a equipe: troque para *Em andamento* quando alguém estiver cuidando e para *Resolvido* quando terminar. Quando o último problema fica *Resolvido*, o chamado "Pendências da vistoria" é resolvido sozinho.

>! Quem está na equipe de um item pode mexer nele mesmo sem ter feito o check-in. Os outros itens da vistoria em andamento continuam com o vistoriador.

## Pesquisar e filtrar

Use os filtros no alto da lista: **Condomínio** e **Situação**.
Depois clique em {{Filtrar}}. Para voltar à lista completa, limpe os filtros.

## O que a tela mostra

- **Programação**
- **Vistorias recentes**

> Faça a vistoria pelo celular, no próprio condomínio: o check-in usa a localização para comprovar a visita.

> Na tela: *Em Configurar, escolha os modelos de checklist que cada condomínio segue e a periodicidade.*

## Quem pode usar

A tela aparece para quem tem acesso ao módulo **Operacional**. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]]. Cada pessoa só vê os condomínios vinculados à própria conta, e toda gravação fica registrada no histórico (quem fez, quando e o que mudou).

>> Veja também: [Abrir e acompanhar chamados](artigo:chamados), [Manutenções preventivas e corretivas](artigo:manutencoes) e [Registrar ocorrências](artigo:ocorrencias).
