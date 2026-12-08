---
codigo:
titulo: Leituras sem internet e a aba Enviar
resumo: O que acontece quando o celular fica sem internet no subsolo ou na casa de máquinas, o prédio que abre sem sinal, o envio sozinho quando o sinal volta, como enviar ao ERP as leituras guardadas na aba Enviar e como sair do app.
categoria: app-leituras
rota:
menu: App de leituras > Enviar
icone: cloud-upload-outline
situacao: guia
relacionados: fazer-as-leituras-do-mes-no-celular, relogios-do-predio-no-app
palavras: sem internet, sem sinal, modo avião, cópia, envio automático, guardada, enviar, subsolo, fila, erro, ERP não aceitou, sair, conta
rascunho: nao
---

## Sem internet

No subsolo ou na casa de máquinas o sinal costuma falhar. O app **guarda a leitura no celular**, com a foto, e mostra "Sem internet: guardada para enviar depois". Pode continuar lendo os outros relógios normalmente.

- **O prédio abre mesmo sem sinal.** Quando tem internet, o app guarda no celular a lista de prédios e baixa sozinho as unidades de cada prédio. Sem sinal, ele mostra essa cópia, com uma faixa amarela dizendo de quando ela é ("Sem internet. Mostrando a cópia de hoje às 14:32").
- **Vai sozinho quando o sinal volta.** Com o app aberto, ele tenta mandar o que ficou guardado a cada 30 segundos, e também quando você volta para o app. Uma faixa azul mostra quantas leituras ainda estão no celular e some quando todas chegam ao ERP.
- **Nada vai duas vezes.** Se o sinal cair no meio do envio, o app manda de novo e o ERP só troca a leitura daquele relógio no mês, sem criar outra.
- **"Estou aqui" também espera.** Sem sinal, a localização do prédio fica guardada e vai junto com as leituras.

> Abra o app uma vez com internet antes de ir ao prédio (no escritório ou em casa) para ele baixar as unidades. Prédio que nunca foi aberto com internet não tem cópia.

## Enviar as guardadas

```tela app-leituras-enviar
app: leituras
rota: /enviar
legenda: Aba Enviar
1: text=Tudo enviado | Sem nada guardado no celular
```

1. Quando a internet voltar, toque na aba **Enviar**. O número em cima da aba mostra quantas leituras estão guardadas.
2. Toque no botão {{Enviar}}, que mostra quantas leituras vão ao ERP.
3. Se o ERP não aceitar uma leitura (por exemplo, o mês já foi fechado), ela fica na lista com o motivo. Corrija e envie de novo, ou fale com o escritório.

> Na aba **Prédio** também aparece o botão de enviar as guardadas daquele prédio.

## Sair do app

Em **Conta**, toque em {{Sair deste aparelho}}. Envie antes as leituras guardadas: ao sair, as que não foram enviadas são **apagadas** deste celular, e o app avisa quantas são.
