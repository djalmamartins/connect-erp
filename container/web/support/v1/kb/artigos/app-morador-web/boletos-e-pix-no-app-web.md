---
codigo:
titulo: Boletos e Pix no app web
resumo: Como pagar pelo computador: copiar a linha digitável ou o Pix copia e cola, abrir a 2ª via em PDF e baixar o recibo do que já foi pago.
categoria: app-morador-web
rota:
menu: App do morador web > Boletos
icone: receipt-outline
situacao: guia
relacionados: app-do-morador-web, cnd-no-app-web, boletos-no-app-do-morador
palavras: boleto, 2ª via, segunda via, pix, copia e cola, linha digitável, código de barras, recibo, pagar, vencido, taxa condominial
rascunho: nao
---

Em **Boletos** ficam as contas da unidade: o que está vencido, o que vai vencer e o que já foi pago nos últimos 12 meses.

```tela app-web-boletos
rota: /!/app/boletos
sessao: morador
legenda: Boletos da unidade
1: text=Vencido >> nth=0 | Total vencido, a vencer e pago em 12 meses
2: text=Copiar linha digitável >> nth=0 | Copia o código do boleto
3: text=Copiar Pix >> nth=0 | Copia o Pix copia e cola
4: text=Recibo >> nth=0 | Recibo do que já foi pago
```

## Pagar

1. Clique em **Boletos** no menu.
2. Na conta em aberto, escolha:
   - {{Copiar linha digitável}}: cole no internet banking, em "Pagar boleto".
   - {{Copiar Pix}}: cole no app do banco, em "Pix > Copia e cola".
   - Clique na conta para abrir a **2ª via em PDF**, para imprimir ou salvar.
3. Pague no seu banco. A baixa aparece quando o banco confirma o pagamento.

>! Boleto vencido tem multa de 2% e juros de 1% ao mês, proporcionais aos dias. A 2ª via já vem com o valor do dia.

## Recibo

Conta paga mostra **Pago** e a data. Clique em {{Recibo}} para abrir o recibo em PDF, com o papel timbrado da Connect.

> Os avisos do boleto (boleto disponível, vence hoje e em atraso) chegam no sino do app e no e-mail. Veja mais em [Boletos no app do celular](artigo:boletos-no-app-do-morador).
