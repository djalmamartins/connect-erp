---
codigo:
titulo: Mês, comprovantes e pedido de ajuste do ponto
resumo: Como o funcionário confere as horas do mês e os dias sem saída, abre os comprovantes de cada marcação e pede ajuste quando esqueceu de bater ou bateu errado, no app Connect Ponto.
categoria: app-ponto
rota:
menu: App de ponto > Mês
icone: calendar-outline
situacao: guia
relacionados: bater-o-ponto-pelo-celular, ativar-o-app-de-ponto
palavras: horas trabalhadas, mês, comprovante, NSR, ajuste, esqueci de bater, desconsiderar, banco de horas, sair
rascunho: nao
---

## Mês

```tela app-ponto-mes
app: ponto
rota: /mes
legenda: Horas do mês
1: text=trabalhadas | Total de horas trabalhadas no mês
2: text=dia(s) sem saída | Dias com marcação faltando
3: text=Pedir ajuste | Pedir para incluir ou desconsiderar
```

A aba **Mês** mostra as marcações de cada dia (E de entrada, S de saída), as horas trabalhadas e os **dias sem saída**. Use as setas para ver outros meses. O turno da noite (das 19h às 7h) conta no dia em que começou.

## Comprovantes

```tela app-ponto-comprovantes
app: ponto
rota: /comprovantes
legenda: Comprovantes das marcações
1: text=29/11/2026 às 06:01 | Toque para abrir o comprovante
```

Cada marcação tem um comprovante com o **NSR** (número da marcação) e um **código de conferência**, que mostra que a marcação não foi mudada depois.

## Pedir ajuste

```tela app-ponto-ajuste
app: ponto
rota: /ajuste
legenda: Pedir ajuste
1: text=Esqueci de bater | O que aconteceu
2: input >> nth=0 | Dia da marcação que faltou
3: input >> nth=1 | Hora
4: textarea >> nth=0 | Motivo
5: text=Enviar pedido | Envia ao gestor
```

1. Na aba **Mês**, toque em {{Pedir ajuste}}.
2. Escolha **Esqueci de bater** (informe o dia e a hora) ou **desconsiderar** uma marcação errada.
3. Escreva o **motivo** ("o celular estava sem bateria na saída") e toque em {{Enviar pedido}}.

O gestor aprova ou recusa no ERP. Dá para pedir ajuste de até 2 meses atrás. A marcação original **nunca é apagada**.

## Sair

Em **Conta**, toque em {{Sair e desligar este celular}}. Para voltar, peça um código novo ao gestor.
