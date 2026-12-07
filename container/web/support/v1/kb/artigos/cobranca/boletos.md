---
codigo: AP-035
titulo: Boletos
resumo: Boletos das contas a receber das unidades: registro no banco, consulta, cancelamento e baixa pelo arquivo de retorno.
categoria: cobranca
rota: /cobranca/boletos
menu: Cobrança > Boletos
icone: list-outline
relacionados: faturas, arquivo-de-retorno, retornos, acordos, remessas, banco-inter
situacao: funciona
palavras: boletos, cobrança, AP-035, inter, pix, qr code, pagar no balcão, copia e cola, pdf, boleto híbrido, carta de cobrança, correio, envelope
manual: sim
rascunho: nao
---

## Onde fica

No menu lateral, abra [[Cobrança > Boletos]].

```tela boletos
rota: /cobranca/boletos
condominio: residencial-jardim-das-acacias
legenda: Tela Boletos
1: menu | Boletos no menu lateral
2: main :is(a,button):has-text("Emitir boleto") | Botão {{Emitir boleto}}
3: main form[method=get] | Filtros: Buscar e Situação
4: main table thead | Lista com Quem paga, Nosso número, Vencimento, Valor, Linha digitável e Situação
```

Cada linha mostra primeiro **quem paga** (nome em negrito e a unidade embaixo), o banco e o número do boleto, o vencimento, o valor e o **fim da linha digitável** (passe o mouse para ver a linha inteira). As ações ficam em ícones, com o nome ao passar o mouse:

- **Copiar** a linha digitável inteira.
- **Pix** abre a janela **Pagar com Pix**, com o QR Code grande e o código copia e cola (veja abaixo).
- **PDF** abre o boleto do banco (só nos bancos de verdade, como o Banco Inter; o "Teste interno" não gera PDF).
- **Carta de cobrança** (ícone de código de barras) abre a carta para o Correio.
- **Consultar** pergunta ao banco a situação do boleto. No Inter, o pagamento também chega sozinho pelo aviso do banco e pela conferência de hora em hora, e a conta recebe a baixa automática.
- **Cancelar** cancela o boleto no banco.
- **Emitir de novo** aparece no boleto cancelado ou recusado e emite outro boleto só para aquela conta.

## Receber pelo Pix no escritório

Quando a pessoa está no balcão e quer pagar na hora:

1. Ache o boleto na lista (use **Buscar** com o nome, a unidade ou o número do boleto).
2. Clique em {{Pix}} na linha do boleto.
3. A janela **Pagar com Pix** mostra quem paga, o valor, o vencimento e o **QR Code**. Peça para a pessoa abrir o app do banco, escolher Pix e ler o QR Code na tela.
4. Se ela preferir, clique em {{Copiar o código Pix}} e envie o código por mensagem: ela cola no app do banco em "Pix copia e cola".

O botão {{Pix}} aparece só em boleto **Registrado** que tem Pix. Quando o banco confirma o pagamento, a baixa é a mesma do boleto: automática no Inter, ou pelo arquivo de retorno.

```tela boletos-pix
rota: /cobranca/boletos
condominio: residencial-jardim-das-acacias
legenda: Pagar com Pix no balcão
antes: clicar main [data-charge-pix]
antes: esperar 800
recorte: dialog[open]
1: [data-pix-qr] | QR Code para ler com o app do banco
2: [data-pix-code] | Pix copia e cola
3: dialog[open] [data-pix-copy] | Botão {{Copiar o código Pix}}
```

>! No banco **Teste interno** o Pix é de teste: a janela avisa e nenhum banco aceita aquele código. Ele serve só para conferir o caminho no laboratório.

## Emitir um boleto

O boleto sai de uma **conta a receber em aberto** (gerada pela fatura) e de uma **conta bancária de cobrança**. O valor e o vencimento vêm do lançamento.

1. Clique em {{Emitir boleto}}.
2. Escolha a **Conta bancária** de cobrança.
3. Em **Buscar conta a receber**, digite a descrição ou a competência (ex.: `2026-11`) e escolha o lançamento.
4. Clique em {{Emitir}}.

```tela boletos-emitir
rota: /cobranca/boletos
condominio: residencial-jardim-das-acacias
legenda: Emitir o boleto de uma conta a receber
antes: clicar main :is(a,button):has-text("Emitir boleto")
antes: esperar 500
recorte: dialog[open]
1: #chg-account | Conta bancária de cobrança
2: #chg-search | Buscar pela descrição ou competência
3: #chg-entry | Conta a receber em aberto
4: dialog[open] button[type=submit] | Botão {{Emitir}}
```

> Pedir o boleto de novo para o mesmo lançamento devolve o mesmo boleto, sem duplicar a cobrança.

A lista mostra **uma linha por unidade**: a conta da fatura já com a água, o gás e o rateio somados (por exemplo, "Taxa Condominial 2026-12 — 101 + Água + Gás"), com o vencimento da fatura. A água e o gás não aparecem sozinhos porque vão no mesmo boleto, mesmo quando foram faturados nas Leituras antes de a fatura existir. Para emitir os boletos de várias unidades de uma vez, use a [Prévia da cobrança do mês](artigo:previa-da-cobranca-do-mes).

## Rateio no mesmo boleto da fatura

Uma receita rateada pela [Nova Receita](artigo:lancar-receita) com um **Tipo da fatura** entra no boleto da fatura daquele tipo da unidade, no mês de "Incluir na fatura de". Ao emitir o boleto da fatura (um a um ou pelo **Gerar boletos**), o sistema soma a taxa, o rateio e o fundo de reserva dessa unidade num boleto só, com o vencimento da fatura. Na lista, o valor mostra "com N cobrança(s) junto".

Quando o banco confirma o pagamento, todas as contas do boleto são baixadas juntas. Enquanto o boleto estiver ativo, as contas que entraram nele não podem ser canceladas nem renegociadas sozinhas: cancele o boleto antes.

> Se o boleto da fatura já tinha sido emitido quando o rateio foi lançado, o rateio sai com boleto próprio. O mesmo vale para a unidade marcada com **Bloquear unificação de boletos** no cadastro.

Quem tem várias unidades no condomínio pode receber um boleto só: marque **Juntar num boleto só as unidades do mesmo responsável** na [regra de cobrança](artigo:indices). Aí o boleto da fatura de uma unidade soma as contas da mesma fatura das outras unidades do mesmo CPF ou CNPJ, e o **Gerar boletos** emite um boleto por responsável.

>! Enquanto o banco estiver em modo de teste, os boletos são de homologação e não valem para pagamento.

O pagamento é baixado automaticamente quando o [arquivo de retorno](artigo:arquivo-de-retorno) do banco é importado.

## Carta de cobrança para o Correio

Em um boleto **registrado** ou **pago**, o botão {{Carta}} abre a carta de cobrança em PDF, pronta para imprimir em A4 e dobrar em três:

- **Parte externa**: fundo floral da Connect, canais de atendimento e aplicativo (na aba de cima), destinatário, quadro "Para uso do Correio" e remetente.
- **Parte interna**: vencimento e valor, composição do boleto, resumo do mês anterior (receitas em cotas, despesas e saldo), contas bancárias, fundos, inadimplência, área de avisos e a ficha do boleto com linha digitável, código de barras e o **QR Code do Pix** ao lado ("Pague com Pix"), sempre que o boleto tem Pix.

O destinatário é o mesmo pagador do boleto no banco, com o endereço do condomínio, o bloco e o apartamento. A carta tem sempre duas folhas: quando o mês tem muitos lançamentos, o resumo mostra só as contas, os grupos ou os totais.

### Mudar os textos da carta

Em [[Configurações > Financeiro e parâmetros > Financeiro]] ficam os parâmetros **Carta de cobrança**:

- **Aba externa (esquerda e direita)**: título e texto da aba que fica de cabeça para baixo na parte de fora. Vale para todos os condomínios.
- **Avisos da parte interna**: título e texto do quadro acima do boleto. Escolha o condomínio na barra superior para ter um aviso só dele. Deixe vazio para não imprimir o quadro.

No texto, cada linha pode começar com `# ` (subtítulo), `! ` (destaque, como um telefone), `- ` (item de lista) ou `~ ` (letra miúda).

> A carta só lê os dados: gerar de novo não muda o boleto nem a conta a receber.

## Boletos pelo Banco Inter

Quando a conta bancária de cobrança é do Banco Inter e a integração está ligada (veja [Ligar a cobrança pelo Banco Inter](artigo:banco-inter)), o boleto é registrado direto no Inter:

- O boleto já sai **com Pix** (boleto híbrido). Na linha do boleto, {{Pix}} abre o QR Code e o copia e cola, e {{PDF}} abre o boleto do banco.
- O **pagador** é o responsável financeiro da unidade ou, se não houver, o proprietário. Ele precisa ter **CPF ou CNPJ** no cadastro, e o condomínio precisa ter o endereço completo (CEP, rua, cidade e UF). Sem isso, o boleto fica **Recusado** com o motivo, sem ir ao banco.
- Multa e juros vêm da régua de cobrança do condomínio.
- O registro no Inter leva alguns segundos. Se o boleto ficar **Aguardando banco**, clique em {{Consultar}}.
- A **baixa é automática**: quando o banco avisa um pagamento, o sistema consulta o boleto no Inter e dá baixa na conta a receber. Pagamento com valor diferente, ou de boleto já pago ou cancelado, vai para a fila de divergências em [Retornos](artigo:retornos), nunca é baixado sozinho.
- Boleto cancelado ou vencido sem pagamento no Inter aparece como **Cancelado** e libera um boleto novo para a mesma conta a receber.

>! Por enquanto o Inter está ligado só no **ambiente de testes do banco** (sandbox). Esses boletos não podem ser pagos.

O sistema consulta no Inter, **de hora em hora**, os boletos em aberto: o que foi pago é baixado sozinho na conta a receber, e o que expirou ou foi cancelado no banco aparece como cancelado. Para ver na hora, use **Consultar**.

No ambiente de testes do Inter, o boleto registrado tem o botão **Simular pagamento**. Ele pede ao Inter que simule o pagamento e consulta o boleto em seguida: a conta a receber é baixada pela mesma conciliação de um pagamento de verdade. Esse botão não existe em produção.


## Como usar

Os botões no alto da tela são {{Emitir boleto}}.

1. Ajuste os filtros (Buscar e Situação). A busca acha o boleto pelo número dele (o "boleto nº" embaixo do nosso número), pelo nosso número do ERP ou do banco, pela linha digitável, pelo número do lançamento, pela descrição da conta ou pela unidade.
2. Clique em {{Filtrar}}.
3. Confira a lista. Use as ações da linha para abrir, alterar ou cancelar um item. Com mais de 25 boletos, use **Anterior** e **Próxima**: o endereço fica assim, `/cobranca/boletos/p/2`.

### O que cada coluna mostra

- **Nosso número**
- **Vencimento**
- **Valor**
- **Linha digitável**
- **Situação**

## Quem pode usar

A tela aparece para quem tem acesso ao módulo **Cobrança**. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]]. Cada pessoa só vê os condomínios vinculados à própria conta, e toda gravação fica registrada no histórico (quem fez, quando e o que mudou).

