---
codigo:
titulo: Boletos: 2ª via, código de barras e Pix
resumo: Como ver o que está em aberto, abrir a 2ª via do boleto em PDF, copiar a linha digitável, pagar com Pix copia e cola e conferir o histórico do que já foi pago, no app do morador.
categoria: app-morador
rota:
menu: App do morador > Resolva fácil > Boletos
icone: receipt-outline
situacao: guia
relacionados: inicio-do-app-do-morador, pedir-a-cnd-pelo-app, prestacao-de-contas-no-app
palavras: boleto, segunda via, 2ª via, pix, copia e cola, código de barras, linha digitável, pagar, taxa condominial, histórico, atraso, aviso, notificação, push, vence hoje
rascunho: nao
---

Em **Resolva fácil > Boletos** fica tudo o que a sua unidade tem a pagar e o que já pagou.

```tela app-morador-boletos
app: morador
rota: /financeiro
legenda: Boletos da unidade
1: text=R$ 487,50 >> nth=0 | Total em aberto
2: text=2ª via (PDF) | Abre o boleto para ler, salvar ou imprimir
3: text=Copiar código | Copia a linha digitável
4: text=Pix >> nth=-1 | Pix copia e cola
5: text=Histórico | O que já foi pago, mês a mês
```

## Pagar um boleto

1. Em **A pagar**, ache a conta (por exemplo, a taxa condominial de dezembro).
2. Escolha como pagar:
   - {{Copiar código}}: copia a linha digitável. Cole no app do seu banco, em "Pagar boleto".
   - {{Pix}}: copia o Pix copia e cola. Cole no app do banco, em "Pix > Copia e cola".
   - {{2ª via (PDF)}}: abre o boleto. No iPhone, o botão de compartilhar salva em Arquivos, imprime ou envia.
3. Pague no seu banco. A baixa aparece no app quando o banco confirma o pagamento.

>! Boleto vencido continua valendo até a data limite do banco, com multa de 2% e juros de 1% ao mês, proporcionais aos dias. Depois disso, use a 2ª via, que já vem com os valores do dia.

## Avisos do boleto no celular

O app avisa sobre o boleto no sininho e, se você tem o app no celular, também com uma notificação:

- **Boleto disponível**: quando a Connect envia os boletos do mês (chega junto o e-mail "boleto disponível");
- **Seu boleto vence hoje**: no dia do vencimento;
- **Boleto em atraso**: com **5, 15, 30, 45 e 60 dias** de atraso, se ainda não foi pago.

Antes do vencimento não chega lembrete. Tocar na notificação abre os **Boletos**. Por segurança, a notificação não mostra
o valor nem o código de barras, porque aparece na tela bloqueada. Recebe quem paga a unidade: o proprietário e o
responsável financeiro e, quando a unidade marca o inquilino como responsável pelo pagamento, o inquilino.

>! As notificações precisam estar permitidas para o app nos ajustes do celular. Boleto pago deixa de ser avisado.

## Histórico

Abaixo de **A pagar** fica o **Histórico**, com o que foi pago e a data. O app mostra os meses mais recentes e busca os anteriores conforme você rola. No fim, {{Ver meses anteriores}} busca mais.

> Precisa de uma declaração de quitação para o imposto de renda ou para vender o imóvel? Peça pelo [Chamado](artigo:abrir-chamado-ou-ocorrencia-no-app) ou veja a [CND](artigo:pedir-a-cnd-pelo-app).
