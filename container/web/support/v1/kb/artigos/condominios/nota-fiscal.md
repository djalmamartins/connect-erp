---
codigo: CN-024
titulo: Nota fiscal do condomínio e certificado digital A1
resumo: Envie e troque o certificado digital A1 de cada condomínio, informe a situação fiscal, acompanhe a parte das taxas na receita (regra dos 80%) e as notas fiscais emitidas para quem pagou.
categoria: condominios
rota: /condominios/nota-fiscal
menu: Condomínios > Nota fiscal
icone: document-text-outline
situacao: funciona
relacionados: honorarios, unidades, condominios
palavras: nota fiscal, NFS-e, nota para moradores, desligar nota, certificado digital, e-CNPJ, A1, pfx, 80%, IBS, CBS, CN-024
rascunho: nao
---

Envie e troque o certificado digital A1 de cada condomínio, informe a situação fiscal, acompanhe a parte das taxas na receita (regra dos 80%) e as notas fiscais emitidas para quem pagou.

```tela erp-nota-fiscal
rota: /condominios/nota-fiscal
legenda: Nota fiscal dos condomínios
1: menu | Condomínios > Nota fiscal no menu lateral
2: main table thead | Situação, taxas na receita e certificado de cada condomínio
```

## Onde fica

No menu lateral, abra [[Condomínios > Nota fiscal]]. Sem condomínio escolhido na barra de cima, a tela lista todos os condomínios que você administra. Clique em {{Abrir}} (ou escolha o condomínio na barra) para ver a situação fiscal, o certificado e as notas dele.

## Quem precisa emitir nota

Pela Reforma Tributária, o condomínio **não é contribuinte** do IBS e da CBS. Pelo esclarecimento da Receita e do Comitê Gestor de 27/11/2026, ele só emite nota fiscal em dois casos:

- **Regime regular**: o condomínio optou pelo regime regular. Aí toda cobrança vira nota, inclusive as taxas condominiais.
- **Taxas abaixo de 80%**: as taxas dos condôminos são menos de 80% de toda a receita. Aí só as outras receitas (aluguel de antena, de espaço, de vaga) precisam de nota.

>! O limite é **menos de 80%**. Um condomínio com exatamente 80% das receitas vindas das taxas não precisa emitir.

Os demais ficam como **Não obrigado**, que é o padrão. Confirme a situação de cada condomínio com o contador.

## Ligar ou desligar a nota para moradores

A nota do condomínio para proprietários e inquilinos vem **desligada**, para nenhuma nota sair sem ser devida. No alto da tela, o quadro **Nota para moradores** mostra se ela está ligada ou desligada.

1. Clique em {{Ligar}} ou {{Desligar}}.
2. Confirme na janela.

Desligada, nenhuma nota sai para proprietário ou inquilino, em nenhum condomínio, mesmo com a situação **Regime regular**. Ligada, ela só sai nos condomínios em **Regime regular**. Na situação **Taxas abaixo de 80%** a nota é de quem aluga a loja, a antena ou o espaço, e não do morador.

>! Ligue só depois de confirmar com o contador que algum condomínio optou pelo regime regular. A obrigação começa em 1º de janeiro de 2027.

## Taxas na receita

O quadro **Taxas na receita** mostra quanto das receitas pagas nos últimos 12 meses veio das unidades (taxas e demais valores dos condôminos), com uma marca nos 80%:

- **verde**: 85% ou mais;
- **amarelo**: entre 80% e 85%, perto do limite;
- **vermelho**: abaixo de 80%.

Quando um condomínio fica amarelo ou vermelho, o sininho avisa a equipe, no máximo uma vez a cada 30 dias.

## Situação fiscal

1. Abra o condomínio e vá em **Situação fiscal**.
2. Escolha **Não obrigado**, **Taxas abaixo de 80%** ou **Regime regular**.
3. Informe o **Início** (padrão 01/01/2027) e o **Momento**: no pagamento do boleto (sozinho) ou manual (a nota espera o botão {{Emitir}}).
4. Confira o **Município (IBGE)**. Belo Horizonte é 3106200; Contagem, Betim e Nova Lima já vêm preenchidos pelo endereço.
5. Preencha os códigos que o contador informar: **cIndOp**, **CST**, **cClassTrib** e, se houver, **NBS**.
6. Clique em {{Salvar situação fiscal}}.

> Sem os códigos do contador, a nota fica como **Falta dado** e não é enviada.

## Enviar ou trocar o certificado

O certificado é o e-CNPJ A1 do próprio condomínio (arquivo .pfx ou .p12).

1. Em **Certificado digital A1**, clique em {{Enviar certificado}} (ou {{Trocar certificado}}).
2. Escolha o arquivo e digite a **senha do certificado**.
3. Clique em {{Salvar}}.

O sistema confere a senha, a validade e se o CNPJ do certificado é o mesmo do condomínio. Depois mostra o cartão com **Certificado válido até**, o titular, o CNPJ e quem emitiu. O cartão fica amarelo a 30 dias do vencimento (o sininho também avisa) e vermelho depois que vence.

>! O certificado fica guardado cifrado e **não pode ser baixado** de volta. Guarde a cópia original do arquivo e a senha em lugar seguro.

## As notas

Com a situação **Regime regular**, cada boleto pago vira uma nota para **quem pagou**: o proprietário ou o inquilino, conforme o responsável pela cobrança da unidade. A nota leva o CIB da unidade (ou o endereço do condomínio) e as cobranças do boleto (taxa, fundo de reserva, água, gás, multa).

Na lista **Notas do condomínio**:

- {{Baixar XML}}: a nota autorizada.
- {{Ver DPS}}: o arquivo que vai (ou foi) para a Receita, para conferir.
- {{Emitir}} ou {{Tentar de novo}}: manda de novo a nota esperando, recusada ou com dado faltando.

Quando a nota é autorizada, quem pagou recebe um e-mail com o número, o valor e a chave para consultar no portal da NFS-e.

## Teste e produção

As notas vêm **desligadas** e, quando ligadas, vão para a **produção restrita** da Receita (ambiente de teste, sem valor fiscal). Para emitir de verdade, o Administrador global liga **Notas fiscais em produção** em [[Studio > Configurações > Modo de teste]], o que só é possível no servidor de produção.

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- A senha e o certificado ficam cifrados no cofre do sistema; ninguém consegue exportar.
- A cada hora, o sistema procura boletos pagos dos condomínios em regime regular, monta a declaração (DPS), assina com o certificado do condomínio e envia à API da NFS-e Nacional.
- Se a Receita não responder, tenta de novo até 6 vezes. Se recusar, a nota mostra o motivo.
- Todo dia o sistema confere a regra dos 80% e o vencimento dos certificados e avisa no sininho.
- Com a chave "Nota para moradores" desligada (o padrão), nenhuma nota sai para proprietários e inquilinos.
- Toda gravação entra no histórico.

## Quem pode usar

Consultar exige a permissão **Visualizar notas fiscais do condomínio** (Gerente, Financeiro, Auxiliar administrativo e Administrador global). Mudar a situação, enviar certificado e emitir exige **Gerenciar notas fiscais do condomínio** (Gerente e Administrador global).
