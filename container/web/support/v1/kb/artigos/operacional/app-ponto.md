---
codigo:
titulo: App Ponto no celular (iPhone e Android)
resumo: O app Connect Ponto é o relógio de ponto dos funcionários dos condomínios e da equipe da Connect. A marcação só vale no local de trabalho, conferido pelo GPS do celular ou pelo QR code da portaria.
categoria: operacional
rota: /operacional/ponto
menu: SAC > Equipe > Ponto dos funcionários
icone: finger-print-outline
situacao: guia
relacionados: ponto-dos-funcionarios, funcionarios, app-meu-dia
palavras: app, aplicativo, celular, iphone, android, ponto, bater ponto, relógio de ponto, entrada, saída, comprovante, espelho, GPS, QR code, Face ID, digital
manual: sim
rascunho: nao
---

O **Connect Ponto** é o aplicativo para bater o ponto pelo celular. Servem os funcionários dos condomínios (porteiro, zelador, faxineiro) e a equipe da Connect. A marcação aparece na hora na tela [[SAC > Equipe > Ponto dos funcionários]] do ERP.

```tela app-ponto-erp
app: ponto
rota: /
legenda: O app Connect Ponto no celular
```

## Ao abrir o app

O app abre com uma animação curta, igual à dos outros apps da Connect: no dourado, com o floral da Connect, a marca da Connect gira e some, entra o **digital branca** do ícone e aparece **Ponto**. Leva cerca de 2 segundos e some sozinha. Com **Reduzir movimento** ligado no celular, aparece só o símbolo, sem movimento.

## Ativar o celular

1. O gestor gera um **código de ativação** de 6 números na tela do ponto no ERP. O código vale por 24 horas e uma vez só.
2. No app, digite o seu **CPF** e o código (um número em cada quadrinho) e toque em **Ativar este celular**.

Cada pessoa bate ponto em **um celular só**. Ativar outro celular desliga o anterior. Errar o código muitas vezes trava novas tentativas por alguns minutos.

## Bater o ponto

1. Na tela **Ponto**, o cartão roxo mostra o local de trabalho (selo verde no prédio, vermelho fora), a hora e o botão; embaixo, o dia em linha do tempo com as horas trabalhadas.
2. Toque no botão grande. Ele já mostra se a próxima marcação é **Entrada** ou **Saída**.
3. O celular pede o **Face ID**, a digital ou a senha do aparelho. Isso confere que é você segurando o celular. A digital e o rosto **não saem do celular** e não vão para a Connect.
4. Aparece o **comprovante**, com o número da marcação, a data, a hora e o local.

O ponto **só vale no local de trabalho**. O app recusa a marcação quando:

- você está a mais de 30 metros do prédio ou do escritório (há uma folga pela precisão do GPS);
- o GPS está fraco (o app pede para chegar perto de uma janela ou usar o QR code);
- o celular usa um aplicativo de **local falso**.

Toda tentativa recusada fica registrada.

## QR code da portaria

Em lugar com GPS fraco (garagem, subsolo), toque em **Ler o QR da portaria** e aponte para o QR colado na portaria. O QR só vale perto do prédio: foto do QR usada de longe é recusada.

## Sem internet

Sem internet, o app guarda a marcação no celular com a hora certa e envia sozinho quando a internet voltar. A marcação guardada precisa chegar em até 7 dias.

## Mês e comprovantes

- **Mês**: as marcações de cada dia, as horas trabalhadas e os dias sem saída. O turno da noite (19h às 7h) conta no dia em que começou.
- **Comprovantes**: todas as marcações com o número e a assinatura.

## Pedir ajuste

Esqueceu de bater ou bateu errado? No **Mês**, toque em **Pedir ajuste**, escolha **Incluir marcação** (com o horário) ou **Desconsiderar marcação**, e escreva o motivo. O gestor aprova ou recusa no ERP. A marcação original nunca é apagada.

## Sair

Em **Conta**, toque em **Sair e desligar este celular**. Para voltar, peça um código novo ao gestor.
