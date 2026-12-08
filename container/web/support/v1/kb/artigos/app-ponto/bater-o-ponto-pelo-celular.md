---
codigo:
titulo: Bater o ponto pelo celular
resumo: Como bater a entrada e a saída no app Connect Ponto, com Face ID ou digital e o GPS no local de trabalho, quando usar o QR code da portaria e o que acontece sem internet.
categoria: app-ponto
rota:
menu: App de ponto > Ponto
icone: finger-print-outline
situacao: guia
relacionados: ativar-o-app-de-ponto, mes-comprovantes-e-ajustes-do-ponto
palavras: bater ponto, entrada, saída, GPS, localização, Face ID, digital, QR code, sem internet, recusado, local falso
rascunho: nao
---

```tela app-ponto-inicio
app: ponto
rota: /
legenda: Tela Ponto
1: text=No Residencial Serra do Curral | Selo do local: verde no prédio, vermelho fora
2: text=Bater saída | O botão já diz se é Entrada ou Saída
3: text=Hoje >> nth=0 | O dia em linha do tempo, com as horas trabalhadas
4: text=GPS fraco dentro do prédio? Ler o QR da portaria | Para quando o GPS falha
```

## Passo a passo

1. Chegue no local de trabalho e abra o app. O cartão roxo mostra o local (selo verde quando você está no prédio), a hora e a distância.
2. Toque no botão grande com o aro dourado. Ele já mostra se a próxima marcação é **Entrada** ou **Saída**.
3. O celular pede o **Face ID**, a digital ou a senha do aparelho. Isso confere que é você segurando o celular.
4. Aparece **Saída registrada** (ou Entrada) com o **comprovante**: número da marcação (NSR), data, hora, local e o código de conferência. Toque em {{Compartilhar}} para mandar o comprovante por WhatsApp ou e-mail.

Embaixo do cartão, **Hoje** mostra o dia em linha do tempo: o que você já bateu, a próxima marcação e as horas trabalhadas até agora.

> O rosto e a digital **não saem do celular**. A Connect recebe só a resposta "é o dono do aparelho".

## Quando o app recusa

O ponto **só vale no local de trabalho: a até 30 metros do prédio** (mais uma folga pela precisão do GPS). Fora disso o selo fica vermelho, o botão fica cinza e aparece um quadro com {{Ler de novo}} e {{QR da portaria}}. O servidor recusa quando:

- você está a mais de 30 metros do prédio ou do escritório;
- o GPS está fraco (chegue perto de uma janela ou use o QR code);
- o celular usa um aplicativo de **local falso**.

Toda tentativa recusada fica registrada.

## QR code da portaria

Na garagem ou no subsolo, onde o GPS falha, toque em {{Ler o QR da portaria}} e aponte para o QR colado na portaria. O QR só vale **perto do prédio**: uma foto do QR usada de longe é recusada.

## Sem internet

Sem internet, o app guarda a marcação no celular com a hora certa e envia sozinho quando a conexão voltar. A marcação aparece em azul no **Hoje** e o cartão roxo mostra quantas estão guardadas, com o botão {{Enviar}}. A marcação guardada precisa chegar em até **7 dias**.
