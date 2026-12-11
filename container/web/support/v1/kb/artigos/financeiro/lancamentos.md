---
codigo: AP-020
titulo: Lançamentos: receitas e despesas
resumo: Todas as receitas e despesas do condomínio ficam aqui, com a conta do plano, o centro de custo, o vencimento e o pagamento. É a base dos demonstrativos, do balancete e da prestação de contas.
categoria: financeiro
rota: /financeiro/lancamentos
menu: Financeiro > Lançamentos > Lançamentos
icone: list-outline
situacao: funciona
relacionados: lancamentos-fixos, lancar-despesa, lancar-receita, lancar-desconto, livro-caixa
palavras: lançamentos, financeiro, AP-020, anexo, nota fiscal, comprovante, recibo, receita, despesa, baixa, pagamento, competência, mês, plano de contas, erro ao salvar
rascunho: nao
---

Todas as receitas e despesas do condomínio ficam aqui, com a conta do plano, o centro de custo, o vencimento e o pagamento. É a base dos demonstrativos, do balancete e da prestação de contas.

## Onde fica

No menu lateral, abra [[Financeiro > Lançamentos > Lançamentos]]. Confira o condomínio na barra superior: a tela mostra só os dados dele.

```tela lancamentos
rota: /financeiro/lancamentos
condominio: residencial-jardim-das-acacias
legenda: Tela Lançamentos
1: menu | Lançamentos no menu lateral
2: main .erp-page-head__actions :is(a,button):has-text("Novo lançamento") | Botão {{Novo lançamento}}
3: main :is(form[method=get], .erp-filters) | Filtros: Pesquisar, Condomínio, Natureza e Situação
4: main table thead | Colunas da lista
```

## Como cadastrar

1. Clique em {{Novo lançamento}}, no alto da lista.
2. Preencha os campos obrigatórios: **Condomínio**, **Natureza**, **Competência**, **Descrição**, **Valor**, **Conta do plano de contas**, **Vencimento** e **Situação**. Os outros podem ficar para depois.
3. Clique em {{Salvar}}.
4. O registro aparece na lista. Se faltar algo, o alto do formulário lista os campos com problema e cada um fica marcado em vermelho com a explicação.

```tela lancamentos-novo-lancamento
rota: /financeiro/lancamentos/novo
condominio: residencial-jardim-das-acacias
legenda: Formulário: novo lançamento
recorte: main form:not([method=get])
1: main form:not([method=get]) [name="condominium_id"] | Condomínio (obrigatório)
2: main form:not([method=get]) [name="nature"] | Natureza (obrigatório)
3: main form:not([method=get]) :is(.erp-month:has([name="competence"]), [name="competence"]:not([type=hidden])) | Competência (obrigatório)
4: main form:not([method=get]) [name="description"] | Descrição (obrigatório)
5: main form:not([method=get]) [name="amount_cents"] | Valor (obrigatório)
6: main form:not([method=get]) button:has-text("Salvar") | Botão {{Salvar}}
```

### O que preencher

- **Condomínio** (obrigatório).
- **Natureza** (obrigatório): Opções: Receita e Despesa.
- **Competência** (obrigatório): mês e ano de referência, ex.: nov/2026. Clique no calendário ao lado do campo e escolha o mês (use as setas para trocar o ano), ou digite 11/2026.
- **Descrição** (obrigatório).
- **Valor** (obrigatório).
- **Conta do plano de contas** (obrigatório): só aparecem as contas da natureza escolhida (receita ou despesa), por exemplo **2.04.01 Manutenção elétrica**. As contas do Balanço, como 8.1 Contas a pagar, não recebem lançamento.
- **Centro de custo**: opcional.
- **Vencimento** (obrigatório).
- **Pago em**: Vazio enquanto estiver em aberto.
- **Conta bancária**: só é obrigatória quando o lançamento está pago (com **Pago em** preenchido). Para lançar uma conta em aberto, deixe as duas em branco.
- **Fornecedor**.
- **Unidades**: clique no campo ou na casinha e escolha uma, várias ou todas na janela **Selecionar unidades**. Com várias, sai um lançamento para cada unidade.
- **Nº do documento**: Nota fiscal, recibo ou boleto.
- **Observações**.
- **Situação** (obrigatório): Opções: Válido e Cancelado.

## Lançar para várias unidades de uma vez

Quando a mesma conta vale para mais de uma unidade (ex.: controle do portão para as unidades 01 e 303), faça um cadastro só:

1. Escolha o **Condomínio** primeiro: a janela mostra só as unidades dele.
2. Clique no campo **Unidades** ou no botão da casinha ao lado. Abre a janela **Selecionar unidades**, com a unidade, o bloco e o proprietário (e o inquilino, quando houver).
3. Marque **Selecionar todas** ou só as unidades que quiser. A busca acha por unidade, bloco ou nome; com a busca preenchida, **Selecionar todas** marca só as encontradas.
4. Clique em {{Confirmar}}. O campo mostra as unidades escolhidas e quantas são. {{Cancelar}} (ou Esc) fecha sem mudar nada.
5. Com duas ou mais unidades aparece **Forma de divisão**: **Valor para cada unidade** (cada uma recebe o valor informado) ou **Dividir o valor entre as unidades** (o valor informado é o total; os centavos que sobram ficam com as primeiras).
6. Clique em {{Salvar}}. Sai um lançamento para cada unidade, com os mesmos dados, e cada um pode ser alterado depois sozinho.

> Se alguma unidade não puder receber o lançamento (de outro condomínio, inativa ou mês fechado), nada é gravado e o erro diz qual unidade conferir.

## Anexar nota fiscal e comprovante

Depois de salvar, o lançamento mostra o quadro **Notas e comprovantes**, ao lado do formulário.

1. Abra o lançamento (clique no nome dele na lista).
2. No quadro **Notas e comprovantes**, escolha o **Tipo**: Nota fiscal, Conta ou fatura (a conta de água, luz, internet), Comprovante de pagamento, Recibo ou Outro documento. Tudo o que for anexado às despesas aparece no [link da prestação de contas para os moradores](artigo:livro-caixa).
3. Escolha o **Arquivo** (PDF, foto JPG/PNG/WebP ou o XML da NF-e, até 20 MB) e clique em {{Anexar}}.
4. O anexo aparece na lista do quadro. Clique no nome para abrir ou no ícone de download para baixar.

Os anexos entram numerados no [Livro caixa mensal](artigo:livro-caixa). O arquivo fica guardado também no Disco Virtual, na pasta **Notas fiscais** ou **Comprovantes**. Se a mesma nota servir a duas parcelas, anexe o mesmo arquivo nas duas: o sistema guarda uma cópia só.

>! Dá para anexar mesmo com o mês fechado (o comprovante costuma chegar depois). Remover um anexo de mês fechado não: reabra o mês antes.

## Atalhos e ações com vários lançamentos

Acima da lista ficam os atalhos: {{Nova receita}}, {{Nova despesa}}, {{Desconto}}, {{Importar}} (planilha de lançamentos) e {{Histórico}} (os lançamentos cancelados).

Com um condomínio escolhido na barra superior, cada linha ganha uma caixa de marcação (e a do cabeçalho marca a página toda). Com lançamentos marcados:

- {{Copiar lançamento(s)}}: escolha a competência de destino. As cópias nascem em aberto, com os mesmos dados, e o vencimento anda os mesmos meses. Não levam baixa, boleto nem a origem (fatura, acordo).
- {{Excluir lançamentos}}: informe o motivo. Os lançamentos ficam como **Cancelado** (saem dos relatórios e da cobrança) e o histórico guarda quem fez e o motivo.

>! Se um dos lançamentos não puder ser copiado ou excluído (mês fechado, conta paga, boleto no banco), nada é gravado e a mensagem diz qual conferir.

## Pesquisar e filtrar

Use os filtros no alto da lista: **Pesquisar**, **Condomínio**, **Natureza**, **Pagamento**, **Vencimento de / até** e **Situação**.

Em **Pagamento**, escolha **Pagas** para ver só as contas que já tiveram baixa (pagas ou recebidas) ou **Em aberto** para as que faltam. Exemplo: Natureza **Despesa**, Pagamento **Pagas** e Vencimento de 01/11 até 30/11 mostram as despesas que venciam em novembro e já foram pagas.
Depois clique em {{Filtrar}}. Para voltar à lista completa, limpe os filtros.

## O que a lista mostra

Colunas: **Descrição**, **Condomínio**, **Natureza**, **Competência**, **Valor**, **Vencimento**, **Pago em** e **Situação**.

## Ações de cada linha

- Clique no nome (primeira coluna) para abrir o registro.
- **Editar** abre o cadastro para alterar. Salve para gravar a mudança, que fica no histórico.

> Para dar baixa, edite o lançamento e informe **Pago em** e a **Conta bancária**.

> Use a competência (mês de referência) certa: é ela que decide em que mês o valor aparece nos relatórios.

>! Se a lista de contas aparecer vazia, cadastre as contas de receita e despesa em [[Configurações > Financeiro e parâmetros > Plano de Contas]]. O plano padrão da Connect já traz as mais comuns.

>! Mês fechado no Fechamento Mensal não aceita lançamento novo nem alteração até ser reaberto.

## Quem pode usar

A tela aparece para quem tem acesso ao módulo **Financeiro**. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]]. Cada pessoa só vê os condomínios vinculados à própria conta, e toda gravação fica registrada no histórico (quem fez, quando e o que mudou).

>> Veja também: [Lançamentos fixos (recorrentes)](artigo:lancamentos-fixos), [Lançar uma despesa](artigo:lancar-despesa) e [Lançar uma receita](artigo:lancar-receita).
