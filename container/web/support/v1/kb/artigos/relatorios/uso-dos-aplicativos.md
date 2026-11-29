---
codigo: CN-019
titulo: Uso dos aplicativos
resumo: Quem já entrou e quem nunca entrou nos aplicativos e no sistema, por condomínio e unidade, com o último acesso e por onde: app no iPhone, app no Android ou navegador.
categoria: relatorios
rota: /relatorios/uso-dos-aplicativos
menu: Relatórios > Gerais > Uso dos aplicativos
icone: phone-portrait-outline
situacao: funciona
relacionados: listagem-de-pessoas, criacao-de-usuarios-para-moradores, app-da-portaria
palavras: uso do app, aplicativo, quem entrou, quem nunca entrou, login, iPhone, Android, navegador, baixou, instalou, ativo, morador, equipe, CN-019
manual: sim
rascunho: nao
---

Este relatório mostra **quem está usando** os aplicativos da Connect e o sistema: quantos moradores já entraram, quem **nunca entrou**, o **último acesso** de cada um e **por onde** entrou, se pelo app no **iPhone**, no **Android** ou pelo **navegador**.

## Onde fica

No menu lateral, abra [[Relatórios > Gerais > Uso dos aplicativos]]. Com um condomínio na barra superior, a tela mostra só os moradores dele. Sem condomínio, mostra todos os condomínios do seu escopo e uma tabela **Por condomínio**.

```tela uso-dos-aplicativos
rota: /relatorios/uso-dos-aplicativos
condominio: residencial-jardim-das-acacias
legenda: Uso dos aplicativos no Residencial Jardim das Acácias, em Belo Horizonte
1: menu | Uso dos aplicativos no menu lateral
2: main .erp-page-head__actions :is(a,button):has-text("Imprimir") | Botão {{Imprimir}}
3: main .erp-grid--kpi | Os números do topo
4: main form[method=get] | Filtros: Situação e Por onde
```

## Os números do topo

- **Moradores**: pessoas ativas nas unidades do condomínio (ou de todos os condomínios do seu escopo).
- **Já entraram**: abriram o app ou o sistema pelo menos uma vez. Logo abaixo, quantos estão **ativos**, com acesso nos últimos 30 dias.
- **Nunca entraram**: já têm conta (aceitaram o convite), mas nunca abriram.
- **Sem conta**: o convite ainda não foi enviado ou não foi aceito. Mande o convite em [Criação de usuários para moradores](artigo:criacao-de-usuarios-para-moradores).
- **iPhone**, **Android** e **Navegador**: quantos moradores já usaram cada um.

## Aparelhos por aplicativo

A tabela conta os aparelhos de cada app (App do morador, SAC, Meu Dia, Leituras, Ponto e Portaria): quantos são **iPhone**, quantos são **Android** e quantos estão **ativos** agora, sem ter saído e com uso nos últimos 30 dias. Um aparelho conta quando a pessoa instalou o app e fez o login.

> A **Portaria** é o tablet ou celular do prédio, não uma pessoa. Os apps da equipe (SAC, Meu Dia e Leituras) só aparecem para quem vê os usuários do sistema.

## Usando agora

Quem usou o app ou o sistema nos últimos 15 minutos, com por onde (por exemplo, "App do morador · iPhone" ou "ERP no navegador · computador"). A mesma informação aparece no Studio, em **Relatórios de acesso › Visitantes online**.

## A lista de moradores

Cada linha é um morador numa unidade: **Unidade**, **Nome**, **Vínculo**, **Situação**, **Primeiro acesso**, **Último acesso** e **Por onde**. Passe o mouse sobre cada etiqueta de "Por onde" para ver a data do último acesso por ali.

Use os filtros e clique em {{Filtrar}}:

- **Situação**: Ativo, Sem acesso há mais de 30 dias, Nunca entrou ou Sem conta. Exemplo: escolha **Nunca entrou** para ligar ou mandar uma mensagem para quem ainda não abriu o app no Edifício Mirante do Lago, na Pampulha.
- **Por onde**: iPhone, Android ou Navegador.

## Equipe da Connect

Para quem vê os usuários do sistema, aparece também a equipe: o papel, o último acesso e por onde (ERP no navegador, SAC, Meu Dia ou Leituras).

## Imprimir

Clique em {{Imprimir}}. O relatório sai como folha A4, igual à tela, com os filtros escolhidos, para imprimir ou salvar em PDF.

## Dados pessoais (LGPD)

O relatório mostra só o nome, a unidade, as datas e o tipo de aparelho. Não guardamos IP, localização, o navegador completo nem as páginas visitadas. O acesso pelo navegador passou a ser registrado em 29/11/2026; antes disso, só aparecem os acessos pelos apps de celular.

## Quem pode ver

Quem tem a permissão de ver moradores. A parte da equipe e os apps da equipe pedem também a permissão de ver os usuários do sistema. Cada pessoa vê só os condomínios do próprio escopo.
