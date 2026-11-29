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

1. Toque em {{Chegou encomenda}} (no Início ou na aba **Encomendas**).
2. Procure a unidade.
3. Preencha **Para quem** (o nome na etiqueta), escolha a **transportadora** (Correios, Mercado Livre, Amazon ou outra) e, se quiser, o **código de rastreio** e uma observação ("caixa grande", "geladeira").
4. Toque em {{Registrar encomenda}}.

O morador recebe o aviso no app, em **Unidade > Correspondências**.

## O morador veio buscar

```tela app-portaria-encomendas
app: portaria
rota: /encomendas
antes: clicar text=Bloco A · Apto 104 · Lúcia Andrade
legenda: Encomendas esperando retirada
1: text=Chegou encomenda | Registrar uma nova
2: text=Esperando retirada | Filtro: as que ainda estão na portaria
3: input >> nth=0 | Quem está levando
4: text=Registrar retirada | Confirma a entrega
```

1. Na aba **Encomendas**, deixe **Esperando retirada** marcado.
2. Toque na encomenda, digite **quem está levando** e toque em {{Registrar retirada}}.

> Encomendas paradas há **5 dias ou mais** ficam em destaque, para lembrar o morador.
