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
1: text=09:12 | Hora certa, do servidor
2: text=Bater saída | O botão já diz se é Entrada ou Saída
3: text=Você está no Residencial Serra do Curral. | Local de trabalho e precisão do GPS
4: text=Ler QR code da portaria | Para quando o GPS falha
5: text=Hoje >> nth=0 | As marcações do dia
```

## Passo a passo

1. Chegue no local de trabalho e abra o app. Ele mostra a hora, o local e se o GPS está bom.
2. Toque no botão grande. Ele já mostra se a próxima marcação é **Entrada** ou **Saída**.
3. O celular pede o **Face ID**, a digital ou a senha do aparelho. Isso confere que é você segurando o celular.
4. Aparece o **comprovante**, com o número da marcação (NSR), a data, a hora e o local.

> O rosto e a digital **não saem do celular**. A Connect recebe só a resposta "é o dono do aparelho".

## Quando o app recusa

O ponto **só vale no local de trabalho**. O app recusa quando:

- você está longe do prédio ou do escritório;
- o GPS está fraco (chegue perto de uma janela ou use o QR code);
- o celular usa um aplicativo de **local falso**.

Toda tentativa recusada fica registrada.

## QR code da portaria

Na garagem ou no subsolo, onde o GPS falha, toque em {{Ler QR code da portaria}} e aponte para o QR colado na portaria. O QR só vale **perto do prédio**: uma foto do QR usada de longe é recusada.

## Sem internet

Sem internet, o app guarda a marcação no celular com a hora certa e envia sozinho quando a conexão voltar. Aparece o aviso com o botão {{Enviar agora}}. A marcação guardada precisa chegar em até **7 dias**.
