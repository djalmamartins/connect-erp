---
codigo:
titulo: Escrever com o editor de texto
resumo: Como formatar respostas de chamados, notas internas, respostas rápidas, comunicados e artigos com o editor de texto do sistema (negrito, listas, links e imagens).
categoria: primeiros-passos
rota: /chamados
menu:
icone: create-outline
situacao: guia
relacionados: pedir-ajuda, comunicados-gerais, encontrar-uma-tela
palavras: editor, editor de texto, moves editor, negrito, itálico, lista, link, formatação, resposta rápida, colar texto, imagem no artigo
manual: sim
rascunho: nao
---

Os campos onde você escreve um texto mais longo usam o mesmo **editor de texto**: a resposta e a nota interna dos chamados, a abertura de chamado, as respostas rápidas do SAC e o texto dos comunicados. No Studio, o editor completo aparece nos artigos do blog, nas páginas do site, nos destaques e nas matérias da Central de Ajuda.

Campos curtos, como nome, CPF, assunto ou pesquisa, continuam simples.

```tela erp-editor-de-texto
rota: /operacional/chamados
condominio: residencial-jardim-das-acacias
legenda: O editor de texto na abertura de chamado
antes: clicar main .erp-page-head__actions :is(a,button):has-text("Abrir chamado")
antes: esperar 800
recorte: dialog[open]
1: dialog[open] .me-chrome-top | Barra de ferramentas: negrito, itálico, cor, listas, link
2: dialog[open] [contenteditable=true] >> nth=0 | Onde você escreve
```

## A barra de ferramentas

Selecione o trecho e clique no botão da barra:

- **B**, *I*, U e S: negrito, itálico, sublinhado e tachado.
- Cor do texto, para destacar uma palavra.
- Lista com marcadores e lista numerada.
- Link: cole o endereço (começando com https://). Marque "Abrir em nova aba" se for um site de fora. Atalho: Ctrl + K.
- Desfazer e refazer.
- Limpar formatação, para voltar o trecho ao texto normal.

> Nas mensagens e nos comunicados a barra é mais curta. Imagens, tamanho de letra, alinhamento e o modo HTML ficam só no editor do Studio.

## Colar um texto de outro lugar

Pode colar de um e-mail, do Word ou de um site. O editor tira o que não serve (cores de fundo, fontes estranhas, scripts) e guarda só a formatação permitida.

>! O sistema limpa o texto de novo quando você salva. Algo que não for permitido some, mas o texto continua.

## O que quem recebe vê

- No ERP e no SAC, a conversa mostra o texto com a formatação.
- No aplicativo do morador, no WhatsApp e nas notificações do celular, o texto chega sem formatação: as listas viram linhas com •, e os links aparecem com o endereço entre parênteses.
- No e-mail do comunicado, a formatação vai junto.

## Imagens nos artigos do Studio

No blog, nas páginas, nos destaques e nas matérias da Central de Ajuda, o botão de imagem envia uma foto do computador ou usa um endereço. Clique na imagem para alinhar, mudar a largura, pôr legenda ou excluir. O botão **Inserir imagem da biblioteca**, embaixo do editor, usa uma imagem que já está na biblioteca de mídia.

## Tamanho do texto

O limite de caracteres do campo conta só o texto, sem a formatação. Se passar do limite, o editor avisa e nada é enviado.
