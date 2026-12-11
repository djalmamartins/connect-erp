---
codigo: AP-022
titulo: Contas a pagar
resumo: Despesas em aberto do condomínio, por vencimento. Use para saber o que pagar na semana e para dar baixa depois do pagamento.
categoria: financeiro
rota: /financeiro/contas-a-pagar
menu: Financeiro > Contas e pagamentos > Contas a Pagar
icone: list-outline
situacao: funciona
relacionados: lancar-despesa, pagamentos-pendentes, contas-a-receber, pagamentos-bancos
palavras: recibo do prestador, recibo sem nota fiscal, prestador de serviço, autônomo, contas a pagar, selecionar unidades, várias unidades, dividir valor, todas as unidades, financeiro, AP-022, despesa, pagar, vencimento, baixa, competência, erro ao salvar, anexar conta, comprovante de pagamento, boleto, nota fiscal, Copasa
rascunho: nao
---

Despesas em aberto do condomínio, por vencimento. Use para saber o que pagar na semana e para dar baixa depois do pagamento.

## Onde fica

No menu lateral, abra [[Financeiro > Contas e pagamentos > Contas a Pagar]]. Confira o condomínio na barra superior: a tela mostra só os dados dele.

```tela contas-a-pagar
rota: /financeiro/contas-a-pagar
condominio: residencial-jardim-das-acacias
legenda: Tela Contas a Pagar
1: menu | Contas a Pagar no menu lateral
2: main .erp-page-head__actions :is(a,button):has-text("Nova conta a pagar") | Botão {{Nova conta a pagar}}
3: main :is(form[method=get], .erp-filters) | Filtros: Pesquisar, Condomínio e Situação
4: main table thead | Colunas da lista
```

## Como cadastrar

1. Clique em {{Nova conta a pagar}}, no alto da lista.
2. Preencha os campos obrigatórios: **Condomínio**, **Competência**, **Descrição**, **Valor**, **Conta do plano de contas**, **Vencimento** e **Situação**. Os outros podem ficar para depois.
3. Em **Conta e comprovante**, anexe o documento (boleto, conta ou nota fiscal) e, se já pagou, o comprovante do banco. Os dois são opcionais.
4. Clique em {{Salvar}}.
5. O registro aparece na lista. Se faltar algo, o alto do formulário lista os campos com problema e cada um fica marcado em vermelho com a explicação.

```tela contas-a-pagar-nova-conta-a-pagar
rota: /financeiro/contas-a-pagar/novo
condominio: residencial-jardim-das-acacias
legenda: Formulário: nova conta a pagar
recorte: main form:not([method=get])
1: main form:not([method=get]) [name="condominium_id"] | Condomínio (obrigatório)
2: main form:not([method=get]) :is(.erp-month:has([name="competence"]), [name="competence"]:not([type=hidden])) | Competência (obrigatório)
3: main form:not([method=get]) [name="description"] | Descrição (obrigatório)
4: main form:not([method=get]) [name="amount_cents"] | Valor (obrigatório)
5: main form:not([method=get]) [name="chart_account_id"] | Conta do plano de contas (obrigatório)
6: main form:not([method=get]) button:has-text("Salvar") | Botão {{Salvar}}
```

### O que preencher

- **Condomínio** (obrigatório).
- **Competência** (obrigatório): mês e ano de referência, ex.: nov/2026. Clique no calendário ao lado do campo e escolha o mês (use as setas para trocar o ano), ou digite 11/2026.
- **Descrição** (obrigatório).
- **Valor** (obrigatório).
- **Conta do plano de contas** (obrigatório): só aparecem contas de despesa, por exemplo **2.04.01 Manutenção elétrica**. Não confunda com a conta 8.1 Contas a pagar do Balanço: ela é calculada sozinha a partir das despesas em aberto.
- **Centro de custo**: opcional.
- **Vencimento** (obrigatório).
- **Pago em**: Preencha para dar baixa.
- **Conta bancária**: só é obrigatória ao dar baixa (com **Pago em** preenchido). Para registrar a conta a pagar, deixe as duas em branco.
- **Fornecedor**.
- **Unidades**: clique no campo ou na casinha e escolha uma, várias ou todas na janela **Selecionar unidades**. Com várias, sai um lançamento para cada unidade.
- **Nº do documento**: Nota fiscal, recibo ou boleto.
- **Observações**.
- **Situação** (obrigatório): Opções: Válido e Cancelado.
- **Documento**: boleto, conta ou nota fiscal, em PDF ou foto, até 20 MB. Ex.: a conta da Copasa de novembro. Ao lado do nome, escolha o tipo: Conta ou fatura, Nota fiscal, Recibo ou Outro documento.
- **Comprovante de pagamento**: PDF ou foto do comprovante do banco (Pix, TED ou boleto pago), até 20 MB.

## Conta e comprovante na prestação de contas

Na prestação de contas, cada despesa paga sai com o **documento e logo em seguida o comprovante**. Exemplo: Copasa › conta da Copasa de novembro › comprovante do Pix no Banco Inter.

```tela contas-a-pagar-conta-e-comprovante
rota: /financeiro/contas-a-pagar/novo
condominio: residencial-jardim-das-acacias
legenda: Conta e comprovante na nova conta a pagar
recorte: #f-entry-files
1: #f-entry-files label[for="f-attach_doc"] | Documento: boleto, conta ou nota fiscal
2: #f-entry-files [name="attach_doc_kind"] | Tipo do documento
3: #f-entry-files label[for="f-attach_proof"] | Comprovante de pagamento
```

- Ainda não pagou? Salve só com a conta e anexe o comprovante depois: no **Dar baixa** da lista ou na ficha, em **Notas e comprovantes**.
- Se o formulário voltar com erro, escolha os arquivos de novo: o navegador não guarda o arquivo.
- Os arquivos ficam no Disco Virtual do condomínio (nota fiscal em Notas fiscais; conta e comprovante em Comprovantes). O mesmo arquivo enviado de novo não ocupa espaço duas vezes.
- Com várias unidades no mesmo cadastro, os anexos vão para todos os lançamentos criados.

## Recibo do prestador (sem nota fiscal)

Quando quem prestou o serviço não emite nota fiscal (o jardineiro, o eletricista autônomo, o pedreiro), o sistema gera o **recibo para ele assinar**, com o valor da despesa.

1. Lance a despesa (com o fornecedor, se ele estiver cadastrado) e salve.
2. Abra a despesa salva. No cartão **Recibo do prestador**, confira o nome e o CPF ou CNPJ de quem prestou o serviço (vêm do fornecedor e podem ser trocados), o serviço prestado, a data e a forma de pagamento e a cidade.
3. Clique em {{Gerar recibo}} e depois em {{Imprimir}}. O recibo sai no papel timbrado, com o valor por extenso, a linha de assinatura e o código de verificação.
4. Peça a assinatura do prestador e anexe a foto ou o PDF assinado em **Notas e comprovantes**, no tipo **Recibo**. É a cópia assinada que entra no livro caixa e na prestação de contas.

- O valor do recibo é sempre o da despesa. Para mudar o valor, altere a despesa antes de gerar.
- Cada despesa tem um recibo válido. Errou algum dado? Clique em **Cancelar recibo**, informe o motivo e gere outro.
- Quem recebe o recibo pode conferir a autenticidade pelo código na página de verificação do site.
- Pessoa física sem nota pode exigir retenção de INSS e de impostos e envio no eSocial e na EFD-Reinf. Confirme com o contador antes de pagar.

## Lançar para várias unidades de uma vez

Quando a mesma conta vale para mais de uma unidade (ex.: controle do portão para as unidades 01 e 303), faça um cadastro só:

1. Escolha o **Condomínio** primeiro: a janela mostra só as unidades dele.
2. Clique no campo **Unidades** ou no botão da casinha ao lado. Abre a janela **Selecionar unidades**, com a unidade, o bloco e o proprietário (e o inquilino, quando houver).
3. Marque **Selecionar todas** ou só as unidades que quiser. A busca acha por unidade, bloco ou nome; com a busca preenchida, **Selecionar todas** marca só as encontradas.
4. Clique em {{Confirmar}}. O campo mostra as unidades escolhidas e quantas são. {{Cancelar}} (ou Esc) fecha sem mudar nada.
5. Com duas ou mais unidades aparece **Forma de divisão**: **Valor para cada unidade** (cada uma recebe o valor informado) ou **Dividir o valor entre as unidades** (o valor informado é o total; os centavos que sobram ficam com as primeiras).
6. Clique em {{Salvar}}. Sai um lançamento para cada unidade, com os mesmos dados, e cada um pode ser alterado depois sozinho.

```tela contas-a-pagar-selecionar-unidades
rota: /financeiro/contas-a-pagar/novo
condominio: residencial-jardim-das-acacias
legenda: Janela Selecionar unidades
antes: clicar .erp-unit-picker__button
recorte: #entry-units-dialog
1: #entry-units-dialog .erp-units-dialog__all | Selecionar todas (ou só as encontradas pela busca)
2: #entry-units-dialog [data-entry-units-search] | Busca por unidade, bloco ou nome
3: #entry-units-dialog [data-entry-units-confirm] | Botão {{Confirmar}}
```


> Se alguma unidade não puder receber o lançamento (de outro condomínio, inativa ou mês fechado), nada é gravado e o erro diz qual unidade conferir.

## Pesquisar e filtrar

Use os filtros no alto da lista: **Pesquisar**, **Condomínio** e **Situação**.
Depois clique em {{Filtrar}}. Para voltar à lista completa, limpe os filtros.

## O que a lista mostra

Colunas: **Descrição**, **Condomínio**, **Competência**, **Valor**, **Vencimento**, **Pago em** e **Situação**.

## Ações de cada linha

- Clique no nome (primeira coluna) para abrir o registro.
- **Editar** abre o cadastro para alterar. Salve para gravar a mudança, que fica no histórico.

- **Dar baixa** (ícone de visto) aparece nas contas em aberto: escolha a data do pagamento, anexe o **comprovante de pagamento** se quiser (PDF ou foto) e confirme. A baixa vai para a conta bancária do lançamento. Se a conta não tiver conta bancária, o sistema abre a ficha para você escolher.

Use **Vencimento de** e **até** nos filtros para ver só as contas de um período (ex.: as que vencem nesta semana).

> Lançou a baixa errada (data, conta ou valor)? Abra a conta paga e clique em **Estornar a baixa**. Informe o motivo: a conta volta para em aberto e o motivo fica no histórico. O estorno é recusado se o mês já foi fechado, se há recibo emitido, se a baixa foi conciliada com o extrato ou se o boleto foi pago pelo banco.

## Quem pode usar

A tela aparece para quem tem acesso ao módulo **Financeiro**. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]]. Cada pessoa só vê os condomínios vinculados à própria conta, e toda gravação fica registrada no histórico (quem fez, quando e o que mudou).

>> Veja também: [Lançar uma despesa](artigo:lancar-despesa), [Pagamentos pendentes](artigo:pagamentos-pendentes) e [Contas a receber](artigo:contas-a-receber).
