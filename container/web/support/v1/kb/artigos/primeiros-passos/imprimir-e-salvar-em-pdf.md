---
codigo:
titulo: Imprimir e salvar em PDF
resumo: Todo botão Imprimir do sistema abre a tela como um relatório em folha A4, no papel timbrado da Connect, o condomínio, os filtros usados e quem emitiu, pronto para imprimir ou salvar em PDF.
categoria: primeiros-passos
rota: /relatorios/consumo-unidade
menu:
icone: document-text-outline
situacao: guia
relacionados: como-o-sistema-funciona, encontrar-uma-tela, enviar-arquivos-e-escolher-datas, grafico-de-consumo-unidade
palavras: imprimir, impressão, pdf, salvar em pdf, relatório, folha, a4, cabeçalho, papel, papel timbrado, rodapé, telefone, e-mail
rascunho: nao
manual: sim
---

Em todas as telas do ERP que têm o botão {{Imprimir}} (relatórios, gráficos, balancete, extrato, prestação de contas, assembleias, documentos da unidade e outras), a impressão sai no mesmo modelo de relatório. Aprendeu numa tela, sabe usar em todas.

```tela erp-imprimir-folha
rota: /relatorios/inadimplentes-geral?imprimir=1
legenda: O relatório como folha A4, pronto para imprimir
1: :is(a,button):has-text("Imprimir ou salvar em PDF") | Botão {{Imprimir ou salvar em PDF}}
2: :is(a,button):has-text("Voltar") >> nth=0 | Botão {{Voltar}}
```

## Como imprimir

1. Na tela, escolha os filtros de sempre (por exemplo **De**, **Até** e **Unidade**) e clique em {{Gerar}}, se a tela tiver esse botão.
2. Clique em {{Imprimir}}. O relatório abre numa aba nova, como uma folha A4 sobre o fundo cinza: é assim que ele vai sair no papel ou no PDF.
3. Confira e clique em {{Imprimir ou salvar em PDF}}, no alto da folha.
4. Na janela de impressão do navegador, escolha a impressora ou, em **Destino**, **Salvar como PDF**.
5. Para voltar, clique em {{Voltar}} (a aba do relatório fecha e a tela original continua aberta).

> A barra de cima, com os botões, não sai na impressão. O número da página sai no canto de baixo de cada folha, nos navegadores que permitem.

## O que sai no relatório

- **Papel timbrado da Connect**: fundo branco, logo dourada à esquerda, razão social e CNPJ à direita e um fio dourado fino embaixo. Logo depois, o grupo do menu e o nome da tela.
- **Condomínio, Emitido em e Emitido por**: o condomínio escolhido na barra superior (ou "Todos os condomínios do seu acesso"), a data e a hora da emissão e o seu nome.
- **Parâmetros**: os filtros que estavam na tela, como o período e a unidade. Os campos de filtro em si não aparecem.
- **O conteúdo da tela**: gráficos, tabelas e totais, com os mesmos números que você estava vendo.
- **Rodapé**: fio dourado fino, razão social e CNPJ, endereço, telefone, e-mail e site da Connect, e o aviso de que o relatório mostra os dados do momento da emissão.

Botões, abas, paginação e o quadro "Sobre esta tela" ficam de fora, porque são da tela e não do relatório.

## Alinhamento das colunas

No relatório impresso e em todo PDF do sistema, as colunas seguem uma regra só:

- **Tudo à esquerda**: textos, datas, unidades, quantidades, dias de atraso, percentuais, fração ideal, consumo e leituras.
- **Dinheiro à direita**, sempre com **R$** no formato brasileiro, por exemplo **R$ 1.234,56** (valor negativo sai como **−R$ 10,50**).
- O **título da coluna** segue a coluna: à direita em cima dos valores em dinheiro, à esquerda no resto.

Nos PDFs com muitas colunas, a letra fica um pouco menor para a tabela inteira caber na folha deitada. Na tela do sistema nada muda, e o Excel e o CSV continuam com o número puro (1234,56), para somar na planilha.

>! O relatório usa as mesmas permissões da tela. Se você não pode ver um condomínio ou uma unidade na tela, também não pode imprimi-los.

## Documentos com modelo próprio

Alguns documentos já saem num arquivo próprio, no mesmo papel timbrado (cabeçalho com logo, razão social e CNPJ, rodapé com endereço e contatos): as **listas em PDF** (botão PDF das tabelas), o **Livro caixa**, o **PDF da prestação de contas**, o **relatório de vistoria**, o **comunicado**, o **edital** e a **ata**, a **certidão de débitos** e, no aplicativo do morador, o **recibo** e o **edital de convocação**. Neles, o botão de imprimir fica no próprio documento.

> A carta de cobrança enviada pelo Correio continua no modelo próprio dela, com o fundo floral e a janela do envelope.

>> Veja também [Encontrar uma tela](artigo:encontrar-uma-tela)
