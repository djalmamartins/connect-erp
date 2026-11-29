---
codigo: CN-011
titulo: Propostas: criar, anexar e enviar (ERP)
resumo: Cadastre a proposta, anexe os PDFs prontos (administradora e síndico profissional) e envie por e-mail, tudo no ERP. Os pedidos do site chegam aqui com aviso no sino.
categoria: comunicacao
rota: /comunicacao/propostas
menu: Comunicação > Comercial > Propostas
icone: document-text-outline
situacao: funciona
relacionados: propostas-do-site, comunicados-gerais
palavras: proposta, pedido de proposta, orçamento, site, comercial, funil, alerta, aviso, sino, novo cliente, PDF, anexar, Canva, enviar proposta, síndico profissional, administradora, nova proposta, CN-011
rascunho: nao
---

Cadastre a proposta, anexe os PDFs prontos (administradora e síndico profissional) e envie por e-mail, tudo no ERP. Os pedidos do site chegam aqui com aviso no sino.

```tela erp-propostas-lista
rota: /comunicacao/propostas
legenda: Propostas que chegaram pelo site
1: menu | Comunicação > Comercial > Propostas no menu lateral
2: main :is(a,button):has-text("Nova proposta") | Botão {{Nova proposta}}
```

## Onde fica

No menu lateral, abra [[Comunicação > Comercial > Propostas]]. Só aparece para a administração e o desenvolvimento (quem tem a permissão de **gerenciar propostas**).

Desde 26/11/2026, criar, anexar e enviar propostas é feito **só no ERP**. O Studio (Gestão > Propostas) ficou apenas para consulta.

## Como saber que chegou uma proposta do site

Quando alguém preenche **Solicite uma proposta** no site:

1. o **sino** ganha um aviso com o nome do condomínio e o número de unidades. Clique no aviso para abrir o pedido aqui no ERP;
2. aparece um **número** ao lado de **Propostas** no menu (e ao lado de **Comunicação**, com o grupo fechado);
3. no alto da tela aparece o aviso **propostas novas aguardando contato**.

O número e o aviso ficam enquanto houver pedidos com a situação **Nova**. Eles somem sozinhos quando você muda a situação, por exemplo para **Contatada**.

## Cadastrar uma proposta pedida por telefone ou WhatsApp

1. Clique em {{Nova proposta}}.
2. Preencha nome, perfil, e-mail, telefone, condomínio, unidades e **como o pedido chegou** (telefone, WhatsApp, e-mail, indicação, visita ou outro).
3. Marque que **a pessoa pediu a proposta e aceitou receber o contato**. Sem esse pedido, não cadastre.
4. Clique em {{Gravar e preparar a proposta}}. A proposta abre pronta para anexar o PDF.

A proposta cadastrada entra como **Contatada**, com você como responsável. Nenhum e-mail é enviado só por cadastrar.

>! Não marcamos aceite de novidades para quem foi cadastrado pela equipe. Só mande divulgação para quem aparece com **Aceita novidades: Sim**.

## Anexar e enviar a proposta

O PDF da proposta é feito fora do sistema (no Canva, por exemplo) e anexado aqui. Dá para anexar **até dois**: o da **administradora** e o do **síndico profissional**.

1. Abra a proposta e desça até **Anexar e enviar a proposta** (ou clique em {{Anexar proposta}}).
2. Em **PDF da proposta: Administradora** e/ou **PDF da proposta: Síndico profissional**, escolha o arquivo (só PDF, até 20 MB cada). Pode anexar um ou os dois.
3. Confira o **assunto do e-mail** e a **validade**. Se quiser, escreva uma **mensagem**: ela entra no e-mail junto do texto padrão.
4. Clique em {{Anexar e enviar por e-mail}} e confirme. Os PDFs vão juntos, no mesmo e-mail, e a situação passa para **Proposta enviada**.

Se ainda não quiser mandar, use {{Só anexar (enviar depois)}}. Depois, em **PDFs da proposta**, abra cada arquivo com {{Abrir PDF}} e use {{Enviar de novo}} para mandar aquele PDF.

>! Depois de enviado, o e-mail não volta. Abra o PDF e confira antes.

## Fazer a conta da proposta

Em **Conta da proposta**, ao lado do acompanhamento, digite o preço **por unidade** da administradora e/ou do síndico profissional e, se quiser, o **mínimo que compensa** por mês. A conta aparece na hora: o total de cada serviço no mês (preço × unidades do pedido), o total do mês, o do ano e se **compensa**. Clique em {{Gravar conta}} para guardar.

> A conta é só para a equipe conferir. Ela não vai no e-mail nem muda o PDF.

## Acompanhar

Em **Acompanhamento**, escolha a **Situação** (Nova, Contatada, Qualificada, Proposta enviada, Fechada, Perdida ou Arquivada) e o **Responsável**, e clique em {{Salvar acompanhamento}}. Na primeira vez que a proposta fica **Contatada**, o sistema grava a data do primeiro contato.

>> Veja também: [Propostas no Studio (consulta)](artigo:propostas-do-site).

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- Os pedidos do site e as propostas cadastradas aqui ficam na mesma lista; a coluna do condomínio mostra a origem.
- Cada PDF anexado (só PDF, até 20 MB) fica guardado e aparece na lista; os PDFs feitos antes no Studio também continuam lá.
- Enviar põe um e-mail com os PDFs anexados na fila de avisos e muda a situação para Proposta enviada (a não ser que já esteja Fechada, Perdida ou Arquivada).
- A conta da proposta (preço por unidade e mínimo que compensa) fica guardada só para a equipe e não vai no e-mail.
- Cadastrar, fazer a conta, anexar, enviar e mudar a situação entram no histórico do sistema.
- As propostas não são de um condomínio cadastrado, então a escolha do condomínio na barra superior não muda esta lista.
