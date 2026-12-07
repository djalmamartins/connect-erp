---
codigo:
titulo: Ativar o app de ponto no seu celular
resumo: Como o funcionário do condomínio ou da Connect ativa o app Connect Ponto com o CPF e o código de 6 números que o gestor gera, e por que cada pessoa bate ponto em um celular só.
categoria: app-ponto
rota:
menu: App de ponto > Ativar
icone: finger-print-outline
situacao: guia
relacionados: bater-o-ponto-pelo-celular, mes-comprovantes-e-ajustes-do-ponto
palavras: ponto, ativar, código, CPF, celular novo, porteiro, zelador, faxineiro, funcionário
rascunho: nao
---

O **Connect Ponto** é o app para bater o ponto pelo celular. Ele serve para quem trabalha nos condomínios (porteiro, zelador, faxineiro: o empregador é o condomínio) e para a equipe da Connect.

```tela app-ponto-ativar
app: ponto
rota: /
etapa: ativar
legenda: Ativar este celular
1: input >> nth=0 | O seu CPF
2: [aria-label="Código de ativação, 6 números"] | Código de 6 números que o gestor gerou, um em cada quadrinho
3: role=button[name="Ativar este celular"] | Botão {{Ativar este celular}}
```

## Passo a passo

1. Peça ao gestor (o síndico ou a Connect) o **código de ativação**. Ele é gerado no ERP, tem 6 números e não vai por e-mail: o gestor passa para você.
2. Instale e abra o app **Connect Ponto**.
3. Digite o seu **CPF** e o **código** (cada número vai para um quadrinho; no iPhone o código pode aparecer em cima do teclado para colar) e toque em {{Ativar este celular}}.

>! O código vale **24 horas** e **uma vez só**. Errar o código muitas vezes trava novas tentativas por alguns minutos.

## Um celular por pessoa

Cada pessoa bate ponto em **um celular só**. Ativar em outro celular desliga o anterior. Trocou de celular? Peça um código novo e ative no aparelho novo.
