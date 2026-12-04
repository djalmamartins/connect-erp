---
codigo: AP-086
titulo: Relatório de unidades
resumo: As unidades ativas com bloco, tipo, fração ideal, proprietário e inquilino, e quantas pessoas, medidores e contas vencidas cada uma tem. Mostra também só as salas vazias.
categoria: relatorios
rota: /relatorios/relatorio-de-unidades
menu: Relatórios > Gerais > Relatório de unidades
icone: document-text-outline
situacao: funciona
relacionados: relatorio-de-reservas, listagem-de-pessoas, listagem-de-presencas, relatorio-de-condominios
palavras: relatório de unidades, relatórios, fração ideal, proprietário, inquilino, salas vazias, lojas vazias, unidades simples, AP-086
rascunho: nao
---

As unidades ativas com bloco, tipo, andar, fração ideal, área privativa, proprietário e inquilino, e quantas pessoas, medidores e contas vencidas cada uma tem.

## Onde fica

No menu lateral, abra [[Relatórios > Gerais > Relatório de unidades]]. Confira o condomínio na barra superior: a tela mostra só os dados dele.

```tela relatorio-de-unidades
rota: /relatorios/relatorio-de-unidades
condominio: residencial-jardim-das-acacias
legenda: Tela Relatório de unidades
1: menu | Relatório de unidades no menu lateral
2: main .erp-page-head__actions :is(a,button,summary):has-text("Download") | Botão {{Download}}
3: main .erp-page-head__actions :is(a,button):has-text("Imprimir") | Botão {{Imprimir}}
4: main table thead | Colunas da lista
```

## O que o relatório mostra

Colunas: **Condomínio**, **Bloco**, **Unidade**, **Tipo**, **Andar**, **Fração ideal**, **Área privativa**, **Proprietário**, **Inquilino**, **Pessoas**, **Medidores** e **Contas vencidas**.

Os nomes do proprietário e do inquilino só aparecem para quem também vê o cadastro de moradores.

## Salas e lojas vazias

No filtro **Inquilino**, escolha **Sem inquilino (vazias)** e clique em {{Gerar}}: a lista mostra só as unidades sem inquilino, como as salas e lojas vazias de um prédio comercial no Centro de Belo Horizonte. **Com inquilino** mostra só as alugadas.
Os totais aparecem no rodapé da tabela.

## Imprimir ou exportar

- {{Imprimir}} abre a versão para impressão, com o cabeçalho do condomínio. Para guardar em PDF, escolha **Salvar como PDF** na janela de impressão.
- {{Download}} baixa os dados filtrados em PDF (com o cabeçalho da Connect, o condomínio, o título, a data e o número da página), em Excel ou em CSV.

## Quem pode usar

A tela aparece para quem tem acesso ao módulo **Relatórios**. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]]. Cada pessoa só vê os condomínios vinculados à própria conta, e toda gravação fica registrada no histórico (quem fez, quando e o que mudou).

>> Veja também: [Relatório de reservas](artigo:relatorio-de-reservas), [Listagem de pessoas](artigo:listagem-de-pessoas) e [Listagem de presenças](artigo:listagem-de-presencas).
