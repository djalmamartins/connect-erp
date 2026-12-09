---
codigo: CN-008
titulo: Controlar os honorários e emitir a nota fiscal da Connect para cada condomínio
resumo: Cadastre o valor mensal que cada condomínio paga à Connect pela administração, acompanhe o total do mês e emita a nota fiscal (NFS-e Nacional) de cada um, na hora ou sozinha todo mês.
categoria: condominios
rota: /condominios/honorarios
menu: Condomínios > Honorários
icone: wallet-outline
situacao: funciona
relacionados: condominios
palavras: honorários, taxa de administração, mensalidade, nota fiscal, NFS-e, Emissor Nacional, certificado A1, Conselheiro Lafaiete, CN-008
rascunho: nao
---

Cadastre o valor mensal que cada condomínio paga à Connect pela administração, acompanhe o total do mês e emita a nota fiscal (NFS-e Nacional) de cada um, na hora ou sozinha todo mês.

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

## Por que a nota sai pelo Emissor Nacional

A Connect fica em Conselheiro Lafaiete (MG). Desde 1º de novembro de 2026, a empresa do Simples Nacional emite a nota de serviço só pelo padrão nacional (Emissor Nacional, na web ou por sistema), e não mais pelo site da prefeitura. O sistema envia a nota direto para esse emissor, com o certificado digital A1 da Connect.

## Ligar e desligar as notas fiscais

As notas fiscais vêm **desligadas**. Enquanto estiverem desligadas, nenhum pedido de nota é aceito e os botões {{Solicitar nota}} e {{Emitir agora}} não aparecem.

Quem liga é o Administrador global, em [[Studio > Configurações > Modo de teste]]. Primeiro as notas vão para o ambiente de teste da Receita (sem valor fiscal); só no servidor de produção, e com a chave de produção ligada, elas valem de verdade.

## Dados da Connect e certificado (Administrador global)

No fim da tela fica o quadro **Nota fiscal da Connect**. Só o Administrador global vê.

1. Preencha a **Inscrição municipal** e o **Regime tributário**. A alíquota do Simples e a do ISS são opcionais; pergunte ao contador.
2. O **Código IBGE** já vem com 3118304 (Conselheiro Lafaiete) e o **Código do serviço** com 171201 (administração de bens de terceiros). Só mude se o contador pedir.
3. Os códigos do IBS/CBS (cIndOp, CST e cClassTrib) são opcionais: preencha os três juntos ou deixe os três vazios.
4. Para a nota sair sozinha todo mês, marque **Emitir sozinha todo mês** e escolha o **Dia de emitir**. Clique em {{Salvar dados da nota}}.
5. Em **Certificado digital A1 da Connect**, escolha o arquivo .pfx ou .p12, digite a senha e clique em {{Enviar certificado}}. O CNPJ do certificado precisa ser o da Connect.

O quadro mostra o que ainda falta para emitir. O CNPJ e a razão social vêm de [[Studio > Configurações]].

## Como emitir a nota do mês

1. Escolha a **Competência** no alto da lista e clique em {{Ver}}.
2. Na linha do condomínio, clique em {{Solicitar nota}} e confirme.
3. Clique em {{Emitir agora}}. A nota vai para a Receita e volta com o número. Se faltar algum dado, a situação fica **Falta dado** com o que falta.

Com **Emitir sozinha todo mês** ligado, você não precisa clicar: no dia escolhido o sistema pede e envia a nota de cada condomínio com contrato ativo.

O condomínio precisa ter CNPJ cadastrado. Cada condomínio tem um pedido por competência.

## Conferir, baixar e tentar de novo

Abra o condomínio e vá em **Pedidos de nota**:

- {{Conferir}} baixa o XML que vai para a Receita, antes de enviar.
- {{XML}} baixa a nota autorizada.
- {{Tentar de novo}} reenvia uma nota recusada ou sem resposta, depois de corrigir o que a Receita apontou.

## Cancelar um pedido

Abra o condomínio, vá em **Pedidos de nota**, escreva o motivo e clique em {{Cancelar}}. A competência fica livre para um novo pedido. Uma nota já emitida não é cancelada por aqui: cancele no Emissor Nacional (gov.br/nfse).

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- Cada condomínio tem no máximo um contrato de administração; salvar de novo atualiza o mesmo contrato.
- A nota leva a Connect como prestadora e o condomínio como tomador, com o valor e a descrição do contrato no momento do pedido, e vai para o Emissor Nacional assinada com o certificado A1 da Connect.
- Com "Emitir sozinha todo mês" ligado, no dia escolhido o sistema pede e envia a nota de cada condomínio com contrato ativo. Só pode haver um pedido aberto por contrato e mês.
- O certificado fica cifrado no cofre do sistema e nunca volta para a tela. Sem resposta da Receita, a nota vai de novo sozinha até seis vezes; recusada, mostra o motivo.
- Os honorários não geram lançamento no financeiro do condomínio por esta tela.
- Toda gravação entra no histórico.

## Quem pode usar

Consultar exige a permissão **Visualizar honorários**. Cadastrar, pedir, emitir e cancelar notas exige **Gerenciar honorários**. Os dados fiscais e o certificado da Connect são só do Administrador global. Toda alteração fica registrada na auditoria.
