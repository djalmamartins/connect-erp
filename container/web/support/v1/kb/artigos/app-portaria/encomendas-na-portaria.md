---
codigo:
titulo: Receber encomendas e registrar a retirada
resumo: Como o porteiro registra a encomenda que chegou para uma unidade, com o destinatário e a transportadora, avisa o morador pelo app e depois registra quem retirou.
categoria: app-portaria
rota:
menu: App da portaria > Encomendas
icone: albums-outline
situacao: guia
relacionados: inicio-do-app-da-portaria, visitantes-encomendas-veiculos-e-pets
palavras: encomenda, entrega, correspondência, Correios, Mercado Livre, Amazon, retirada, rastreio, pacote
rascunho: nao
---

## Chegou uma encomenda

1. Toque em {{Chegou encomenda}} no Início, ou em **Chegou** no alto da aba **Encomendas**.
2. Procure a unidade.
3. Em **Para quem?**, toque no morador (os nomes da unidade aparecem em botões) ou em **Outro nome** para escrever o nome da etiqueta. Escolha a **transportadora** nos quadrados (Correios, Mercado Livre, Amazon ou outra) e, se quiser, o **código de rastreio** e uma observação ("caixa grande", "geladeira").
4. Toque no botão do pé da tela, **Registrar encomenda para** (o nome).

O morador recebe o aviso no app, em **Unidade > Correspondências**.

## O morador veio buscar

```tela app-portaria-encomendas
app: portaria
rota: /encomendas
antes: clicar [aria-label="Bloco A · Apto 104, Lúcia Andrade"]
legenda: Retirada de uma encomenda
1: text=Quem está levando? | O próprio destinatário ou outra pessoa
2: text=Lúcia Andrade (destinatário) | Já vem marcado
3: text=Registrar retirada | Confirma a entrega
```

1. Na aba **Encomendas**, deixe **Esperando** marcado (o número ao lado diz quantas estão na portaria).
2. Toque na encomenda. Sobe uma folha com a unidade, a transportadora e há quantos dias ela chegou.
3. Em **Quem está levando?**, o destinatário já vem marcado. Se for outra pessoa, toque em **Outra pessoa** e escreva o nome.
4. Toque em {{Registrar retirada}}.

> Encomendas paradas há **5 dias ou mais** ficam num grupo amarelo no alto da lista, para lembrar o morador.
