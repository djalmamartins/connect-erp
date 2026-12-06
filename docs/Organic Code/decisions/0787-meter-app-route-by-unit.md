# ADR 0787 — App Leituras: a pessoa escolhe a unidade e o relógio, sem sequência

- Status: Aceito
- Data: 06/12/2026
- Versões: app Leituras 1.2.0 (junto com os ADRs 0783 e 0784, ainda não publicados)

## Contexto

Djalma (06/12, duas mensagens):

1. no prédio, o leiturista anda andar por andar; ler toda a água e depois todo o gás obriga a percorrer o prédio duas
   vezes. Ele quer ler água e gás da mesma unidade e poder trocar entre os dois;
2. em seguida, preferiu **escolher** qual ler em vez de seguir uma sequência: às vezes começa no alto (1001) e desce a
   escada, e há prédios em que o gás fica no último andar e a água embaixo, ou duplex com o gás em cima e a água
   embaixo.

- CONFIRMADO: o ERP manda os relógios na ordem tipo → unidade (`MeterReadingApp::route`) e o app seguia o
  `nextMeter`, no mesmo tipo até acabar (ADR 0695).

## Decisão

- Sem sequência automática: `nextMeter` saiu. Depois de **Confirmar** (ou **Pular**), o app volta para a lista do
  prédio e a pessoa escolhe o próximo; acabou tudo, abre a tela de fim como antes.
- Aba **Prédio** = "Escolha a unidade": uma linha por unidade (`groupByUnit`) com um botão por relógio (Água, Gás,
  Energia), cada um com a situação (falta, lido com o número, esperando envio, pulado, para olhar). Busca pelo número
  da unidade (`matchUnit`) e ordem **Do térreo para cima** ou **Do alto para baixo** (número em ordem natural: 101,
  102, 201, 1001). Filtros Todas / Faltam / Para olhar contam unidades. Área comum (sem unidade) no fim.
- Na câmera e na conferência, botões Água / Gás / Energia da mesma unidade (`UnitSwitch`, com ✓ no já lido) para
  trocar sem voltar à lista.
- Início mostra quanto falta (relógios e unidades) e o botão **Escolher a unidade**, no lugar de "Próximo relógio".
- A API não muda.

## Consequências

- Testes Jest: ordem natural, subir/descer, duplex junto na mesma unidade, busca.
- Não testado em celular de verdade nesta entrega.
