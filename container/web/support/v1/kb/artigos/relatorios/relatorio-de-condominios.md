---
codigo: AP-089
titulo: Relatório de condomínios
resumo: Os condomínios do seu escopo com CNPJ, cidade, situação e quantas unidades, pessoas e contas bancárias têm.
categoria: relatorios
rota: /relatorios/relatorio-de-condominios
menu: Relatórios > Gerais > Relatório de condomínios
icone: document-text-outline
situacao: funciona
relacionados: listagem-de-presencas, relatorio-de-ocorrencias, listagem-de-pessoas, administracao
palavras: relatório de condomínios, relatórios, AP-089
rascunho: nao
---

Os condomínios do seu escopo com CNPJ, cidade, situação e quantas unidades, pessoas e contas bancárias têm.

## Onde fica

No menu lateral, abra [[Relatórios > Gerais > Relatório de condomínios]]. Confira o condomínio na barra superior: a tela mostra só os dados dele.

```tela relatorio-de-condominios
rota: /relatorios/relatorio-de-condominios
condominio: residencial-jardim-das-acacias
legenda: Tela Relatório de condomínios
1: menu | Relatório de condomínios no menu lateral
2: main .erp-page-head__actions :is(a,button,summary):has-text("Download") | Botão {{Download}}
3: main .erp-page-head__actions :is(a,button):has-text("Imprimir") | Botão {{Imprimir}}
4: main table thead | Colunas da lista
```

## O que o relatório mostra

Colunas: **Condomínio**, **CNPJ**, **Endereço**, **Bairro**, **Cidade**, **UF**, **Síndico**, **Telefone do síndico** (só os 4 últimos números), **Mandato até**, **Situação**, **Unidades**, **Pessoas** e **Contas bancárias**.

O síndico vem de [[Cadastros > Síndico e conselho]]: o síndico ativo com o mandato mais recente. Para a regra de cobrança de cada condomínio (vencimento, multa e juros), veja [Configurações de cobrança](artigo:configuracoes-de-cobranca).
Os totais aparecem no rodapé da tabela.

## Imprimir ou exportar

- {{Imprimir}} abre a versão para impressão, com o cabeçalho do condomínio. Para guardar em PDF, escolha **Salvar como PDF** na janela de impressão.
- {{Download}} baixa os dados filtrados em PDF (com o cabeçalho da Connect, o condomínio, o título, a data e o número da página), em Excel ou em CSV.

## Quem pode usar

A tela aparece para quem tem acesso ao módulo **Relatórios**. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]]. Cada pessoa só vê os condomínios vinculados à própria conta, e toda gravação fica registrada no histórico (quem fez, quando e o que mudou).

>> Veja também: [Listagem de presenças](artigo:listagem-de-presencas), [Relatório de ocorrências](artigo:relatorio-de-ocorrencias) e [Listagem de pessoas](artigo:listagem-de-pessoas).
