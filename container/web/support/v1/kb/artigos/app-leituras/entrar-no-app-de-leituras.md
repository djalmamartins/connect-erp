---
codigo:
titulo: Entrar no app de leituras e escolher o prédio
resumo: Como a equipe da Connect entra no app Connect Leituras com o mesmo login do ERP, como o app acha o prédio pela localização e como trocar de prédio quando precisar.
categoria: app-leituras
rota:
menu: App de leituras > Entrar
icone: speedometer-outline
situacao: guia
relacionados: fazer-as-leituras-do-mes-no-celular, relogios-do-predio-no-app, app-leituras
palavras: leituras, entrar, login, senha, código, dois fatores, prédio, localização, trocar prédio, hidrômetro
rascunho: nao
---

O **Connect Leituras** é o app da equipe da Connect para fazer as leituras de água, gás e energia dos condomínios. O login é o **mesmo do ERP**.

```tela app-leituras-login
app: leituras
rota: /login
sessao: nenhuma
legenda: Entrar no Connect Leituras
1: input >> nth=0 | E-mail ou CPF do ERP
2: input >> nth=1 | Senha do ERP
3: text="Entrar" >> nth=-1 | Botão {{Entrar}}
```

## Passo a passo

1. Abra o app e digite o **e-mail ou CPF** e a **senha** que você usa no ERP.
2. Toque em {{Entrar}}.
3. Se a sua conta usa o código de dois fatores, digite o código do app autenticador e toque em {{Confirmar}}.

>! Só entra quem tem permissão para lançar leituras no ERP. Sem essa permissão, peça ao administrador.

## O app acha o prédio sozinho

Com a localização do celular ligada, o app abre no prédio onde você está. Para escolher outro, toque em {{Trocar}} no cartão do prédio.

```tela app-leituras-escolher
app: leituras
rota: /escolher
legenda: Escolher o prédio
1: input >> nth=0 | Busca pelo nome ou endereço
2: text=Residencial Serra do Curral >> nth=0 | Prédio atual, com quantos relógios já foram lidos
3: text=Residencial Vale do Sereno | Prédio ainda sem localização guardada
```

Os prédios aparecem do mais perto para o mais longe, com quantos relógios já foram lidos no mês. Prédio sem localização aparece no fim da lista.

> Chegou num prédio que ainda não tem localização? No Início, toque em {{Estou aqui: guardar a localização}}. Da próxima vez, o app abre esse prédio sozinho.
