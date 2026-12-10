---
codigo: CN-008
titulo: Controlar os honorários de cada condomínio
resumo: Cadastre o valor mensal que cada condomínio paga à Connect pela administração, acompanhe o total do mês e veja a situação da nota fiscal de cada um. As notas são emitidas em Minha empresa > Nota fiscal.
categoria: condominios
rota: /condominios/honorarios
menu: Condomínios > Honorários
icone: wallet-outline
situacao: funciona
relacionados: condominios, nota-fiscal-da-connect, emitir-notas-do-mes
palavras: honorários, taxa de administração, mensalidade, contrato de administração, nota fiscal, CN-008
rascunho: nao
---

Cadastre o valor mensal que cada condomínio paga à Connect pela administração, acompanhe o total do mês e veja a situação da nota fiscal de cada um. As notas são emitidas em Minha empresa > Nota fiscal.

```tela erp-honorarios
rota: /condominios/honorarios
legenda: Honorários dos condomínios
1: menu | Condomínios > Honorários no menu lateral
2: main table thead | Valor, situação e nota de cada condomínio
```

## Onde fica

No menu lateral, abra [[Condomínios > Honorários]]. A tela lista todos os condomínios que você administra, com o valor mensal, a situação do contrato e a nota da competência escolhida. No alto aparecem o total mensal dos contratos ativos, quantos contratos estão ativos e quantas notas já foram pedidas no mês.

## Como cadastrar os honorários

1. Na linha do condomínio, clique em {{Cadastrar}} (ou {{Abrir}}, se ele já tiver contrato).
2. Preencha **Valor mensal**, **Dia de vencimento** (1 a 28) e **Início do contrato**. O **Fim** é opcional.
3. Confira a **Descrição do serviço na nota**. Ela vem como "Honorários de administração condominial" e vai na nota fiscal.
4. Escolha a **Situação**: Ativo, Suspenso ou Encerrado. Só os contratos ativos entram no total mensal.
5. Clique em {{Salvar honorários}}.

## A nota fiscal da Connect

A coluna da nota mostra a situação da nota de cada condomínio no mês escolhido, e o contrato aberto mostra o histórico de notas. Para pedir, emitir, conferir, baixar ou cancelar, o Administrador global usa as telas de Minha empresa:

- [[Minha empresa > Nota fiscal]]: a lista de todas as notas, com filtros e páginas.
- [[Minha empresa > Emitir notas do mês]]: pede e envia as notas do mês de uma vez.
- [[Minha empresa > Certificado digital]]: o e-CNPJ A1 da Connect.
- [[Minha empresa > Dados fiscais]]: inscrição municipal, regime, códigos e a emissão sozinha todo mês.

A Connect fica em Conselheiro Lafaiete (MG). Desde 1º de novembro de 2026, a empresa do Simples Nacional emite a nota de serviço só pelo padrão nacional (Emissor Nacional), e não mais pelo site da prefeitura.

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- Cada condomínio tem no máximo um contrato de administração; salvar de novo atualiza o mesmo contrato.
- O valor e a descrição do serviço do contrato vão na nota fiscal da Connect. A nota é pedida, emitida e cancelada em Minha empresa › Nota fiscal, só pelo Administrador global.
- Os honorários não geram lançamento no financeiro do condomínio por esta tela.
- Toda gravação entra no histórico.

## Quem pode usar

Consultar exige a permissão **Visualizar honorários**. Cadastrar e alterar exige **Gerenciar honorários**. As notas fiscais da Connect são só do Administrador global. Toda alteração fica registrada na auditoria.
