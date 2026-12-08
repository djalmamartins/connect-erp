---
codigo:
titulo: Entrar no turno com o PIN e passar o turno
resumo: Como o porteiro entra no turno tocando no nome e digitando o PIN de 4 números, o que acontece quando erra o PIN e como passar o turno para o próximo porteiro.
categoria: app-portaria
rota:
menu: App da portaria > Quem está no turno?
icone: person-circle-outline
situacao: guia
relacionados: ativar-o-tablet-da-portaria, inicio-do-app-da-portaria, livro-ocorrencias-e-achados-e-perdidos
palavras: turno, PIN, senha, porteiro, entrar, passar o turno, troca de turno, travado
rascunho: nao
---

Cada porteiro entra no turno com o **seu nome** e o **seu PIN de 4 números**. O porteiro não tem e-mail nem senha do ERP: só o PIN, que a Connect cadastra.

## Entrar

```tela app-portaria-quem-esta-no-turno
app: portaria
rota: /
etapa: quem
legenda: Quem está no turno?
1: text=Geraldo >> nth=0 | Toque no seu nome (cada porteiro tem as iniciais numa cor)
2: text=Atualizar a lista | Porteiro novo não aparece? Atualize
```

```tela app-portaria-pin
app: portaria
rota: /
etapa: pin
legenda: PIN do porteiro
1: text=Digite o seu PIN de 4 números | Digite os 4 números
2: text=Não sou Geraldo | Volta para a lista de nomes
```

1. Toque no seu nome.
2. Digite o PIN no teclado redondo. Cada número acende um ponto dourado, e o app entra sozinho quando o quarto número é digitado.
3. Tocou no nome errado? Toque em **Não sou** e o seu nome aparece de novo na lista.

>! Errou o PIN **5 vezes**? O porteiro fica travado por **15 minutos**. Para destravar antes, peça à Connect para trocar o PIN.

## Passar o turno

No fim do turno, vá na aba **Turno** e toque em {{Passar o turno}}. O app volta para **Quem está no turno?** e o próximo porteiro entra com o PIN dele. Se ninguém passar o turno, ele fecha sozinho depois de **14 horas**.

> Tudo o que o porteiro registra fica com o nome dele, para a administração saber quem fez o quê.
