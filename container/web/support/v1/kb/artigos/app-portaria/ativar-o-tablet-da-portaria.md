---
codigo:
titulo: Ativar o tablet ou o celular da portaria
resumo: Como ligar o app Connect Portaria no tablet do balcão ou no celular de reserva com o código de ativação que a Connect gera no ERP, e o que fazer quando o código vence ou o aparelho é trocado.
categoria: app-portaria
rota:
menu: App da portaria > Ativar
icone: shield-checkmark-outline
situacao: guia
relacionados: entrar-no-turno-com-o-pin, inicio-do-app-da-portaria
palavras: ativar, código de ativação, tablet, celular, portaria, instalar, aparelho novo
rascunho: nao
---

O **Connect Portaria** é o app que fica no **tablet do balcão** (deitado ou em pé) ou num **celular de reserva** da portaria. Ele é ativado **uma vez** em cada aparelho e fica preso àquele condomínio.

```tela app-portaria-ativar
app: portaria
rota: /
etapa: ativar
legenda: Ativação do aparelho
1: input >> nth=0 | Código de ativação: 8 letras e números, um em cada quadrinho
2: text=Ativar este aparelho | Botão {{Ativar este aparelho}}
```

## Passo a passo

1. Peça à Connect o **código de ativação** do prédio. Ele é gerado no ERP, em [[Portaria > App da portaria]], e tem 8 letras e números, como **KQ7M-3RTA**.
2. Abra o app **Connect Portaria** no aparelho.
3. Digite o código: cada letra cai num quadrinho, e o traço do meio entra sozinho. Toque em {{Ativar este aparelho}}.
4. Pronto: o app mostra **Quem está no turno?**, com os porteiros do prédio.

>! O código vale **24 horas** e **uma vez só**. Venceu ou deu erro? Peça um novo.

## Trocar ou perder o aparelho

Tablet quebrado, roubado ou trocado? Avise a Connect. A equipe desliga o aparelho no ERP, e ele volta na hora para a tela de ativação. O aparelho novo é ativado com outro código.

> O app mostra só o que a portaria precisa: o primeiro nome dos moradores, as visitas autorizadas e as encomendas. Não aparece telefone, e-mail nem documento inteiro.
