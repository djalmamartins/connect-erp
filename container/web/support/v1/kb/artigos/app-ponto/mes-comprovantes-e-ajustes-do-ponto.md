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
1: text=/^trabalhadas/ | Total de horas do mês, com uma barrinha por dia
2: text=1 dia sem saída | Dias com marcação faltando
3: text=Pedir ajuste >> nth=0 | Pedir para incluir ou desconsiderar
```

A aba **Mês** mostra o total de horas com uma barrinha por dia (vermelha no dia sem saída) e, embaixo, cada dia numa linha com as marcações (E de entrada, S de saída) e as horas. No dia sem saída, {{Pedir ajuste}} aparece ali mesmo. Use as setas para ver outros meses. O turno da noite (das 19h às 7h) conta no dia em que começou.

## Comprovantes

```tela app-ponto-comprovantes
app: ponto
rota: /comprovantes
legenda: Comprovantes das marcações
1: [aria-label="Buscar comprovante por dia ou NSR"] | Busca por dia ou NSR
2: text=Entrada 06:01 >> nth=0 | Toque para abrir o comprovante
```

Os comprovantes ficam separados por dia. Cada marcação tem um comprovante com o **NSR** (número da marcação) e um **código de conferência**, que mostra que a marcação não foi mudada depois.

## Pedir ajuste

```tela app-ponto-ajuste
app: ponto
rota: /ajuste
legenda: Pedir ajuste
1: text=Esqueci de bater | O que aconteceu
2: text=Qual dia | Os últimos dias em botões (o calendário abre outro dia)
3: [aria-label="Hora da marcação que faltou"] | Hora
4: text=Celular sem bateria | Motivos prontos, ou escreva o seu
5: text=Enviar para o gestor | Envia ao gestor
```

1. Na aba **Mês**, toque em {{Pedir ajuste}}.
2. Em **Esqueci de bater**, toque no dia (o dia sem saída aparece marcado) e digite a hora. O app mostra se a marcação vai entrar como Entrada ou Saída.
3. Para tirar uma marcação errada, toque nela na lista do Mês: o pedido abre em **Bati errado**.
4. Toque num **motivo pronto** ou escreva o seu e toque em {{Enviar para o gestor}}.

O gestor aprova ou recusa no ERP. Dá para pedir ajuste de até 2 meses atrás. A marcação original **nunca é apagada**.

## Sair

Em **Conta**, toque em {{Sair e desligar este celular}}. Para voltar, peça um código novo ao gestor.
