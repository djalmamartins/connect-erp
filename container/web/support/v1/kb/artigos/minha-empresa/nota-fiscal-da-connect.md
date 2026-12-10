---
codigo: CN-028
titulo: Acompanhar as notas fiscais da Connect para os condomínios
resumo: Veja todas as notas da Connect para os condomínios, pelos honorários, 50 por página. Filtre por mês, situação ou condomínio, emita de novo a que não saiu, cancele um pedido e baixe o XML.
categoria: minha-empresa
rota: /minha-empresa/notas-fiscais
menu: Minha empresa > Nota fiscal
icone: receipt-outline
situacao: funciona
relacionados: emitir-notas-do-mes, certificado-digital-da-connect, dados-fiscais-da-connect, honorarios
palavras: nota fiscal, NFS-e, Emissor Nacional, honorários, XML, cancelar nota, Conselheiro Lafaiete, minha empresa, CN-028
rascunho: nao
---

Veja todas as notas da Connect para os condomínios, pelos honorários, 50 por página. Filtre por mês, situação ou condomínio, emita de novo a que não saiu, cancele um pedido e baixe o XML.

## Onde fica

No menu lateral, abra [[Minha empresa > Nota fiscal]]. No alto aparecem quantas notas foram emitidas, quantas estão em andamento e o valor da lista. Logo abaixo, um aviso mostra se as notas estão ligadas, se estão em teste e o que ainda falta para emitir.

```tela minha-empresa-nota-fiscal
rota: /minha-empresa/notas-fiscais
legenda: Notas fiscais da Connect
1: menu | Minha empresa > Nota fiscal no menu lateral
2: main form.erp-filters | Competência, situação e busca
3: main section[aria-labelledby=notes-title] | A lista das notas, 50 por página
```

## Filtrar a lista

1. Escolha a **Competência** (o mês da nota). Deixe vazio para ver todos os meses.
2. Escolha a **Situação**: em andamento, emitidas ou canceladas.
3. Em **Condomínio ou número**, digite parte do nome do condomínio ou o número da nota.
4. Clique em {{Ver}}.

Com mais de 50 notas, use {{Próxima}} e {{Anterior}} no fim da lista. O endereço da página fica como /minha-empresa/notas-fiscais/p/2, e o filtro continua valendo.

## O que fazer com cada nota

- {{XML}} baixa a nota autorizada.
- {{Conferir}} baixa o XML que vai para a Receita, antes de enviar.
- {{Emitir}} envia agora uma nota pedida. {{Tentar de novo}} reenvia a nota recusada, sem resposta ou com dado faltando, depois de corrigir o que a mensagem aponta.
- Para cancelar um pedido que ainda não virou nota, escreva o motivo e clique em {{Cancelar}}. O mês fica livre para um novo pedido.

>! Nota já autorizada não se cancela por aqui: cancele no Emissor Nacional (gov.br/nfse).

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- A nota leva a Connect como prestadora e o condomínio como tomador, com o valor e a descrição do contrato no momento do pedido, e vai para o Emissor Nacional assinada com o certificado A1 da Connect.
- Sem resposta da Receita, a nota vai de novo sozinha até seis vezes; recusada, mostra o motivo.
- Cancelar aqui só desfaz o pedido ainda não emitido. Nota autorizada só se cancela no Emissor Nacional.
- Com as notas fiscais desligadas em Studio › Configurações › Modo de teste, nenhuma nota é pedida nem enviada. Em teste, as notas vão para a produção restrita da Receita e não têm valor fiscal.
- Só o Administrador global, com acesso a todos os condomínios, abre estas telas.

## Quem pode usar

Consultar exige **Visualizar Minha empresa**. Emitir e cancelar exige **Gerenciar Minha empresa**. As duas são só do Administrador global. Toda ação fica registrada na auditoria.
