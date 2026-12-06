# ADR 0788 — App Leituras: a pessoa escolhe a unidade e o relógio, sem sequência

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
- Aba **Prédio** = "Escolha a unidade", no modelo que o Djalma enviou e aprovou na prévia de 06/12
  (/mnt/project-files/app-leituras/previa-unidades/): no alto **Água**, **Gás** ou **Os dois** (Todos com energia) e
  o botão de ordem **Do térreo** / **Do alto** (número em ordem natural: 101, 102, 201, 1001; `groupByUnit`); busca
  pela unidade ou bloco (`matchUnit`); barra "X de Y lidos" com a porcentagem; unidades em quadrados de 4 colunas
  (`shortUnit`: número grande e bloco pequeno), separadas em **Sem leitura** / **Com leitura** (em Os dois: **Falta
  algum** / **Tudo lido**, `unitDone`), que abrem e fecham. Cor do quadrado: branco falta, verde lido, azul esperando
  envio, amarelo para olhar, borda vermelha tracejada pulado. Num tipo, o quadrado abre a câmera do relógio; em Os
  dois, mostra gota e chama (cheias com ✓ quando lidas) e, ao tocar, pergunta qual ler, com o lugar de cada relógio,
  ou pula a unidade. Área comum (sem unidade) no fim. Busca pelo nome do responsável ficou de fora: o app não recebe
  nome de morador (ADR 0695).
- Na câmera e na conferência, botões Água / Gás / Energia da mesma unidade (`UnitSwitch`, com ✓ no já lido) para
  trocar sem voltar à lista.
- Início mostra quanto falta (relógios e unidades) e o botão **Escolher a unidade**, no lugar de "Próximo relógio".
- A API não muda.

## Consequências

- Testes Jest: ordem natural, subir/descer, duplex junto na mesma unidade, busca, nome curto e unidade lida.
- Não testado em celular de verdade nesta entrega.
