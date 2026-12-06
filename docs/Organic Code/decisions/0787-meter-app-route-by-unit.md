# ADR 0787 — App Leituras: caminho unidade por unidade, com água e gás juntos

- Status: Aceito
- Data: 06/12/2026
- Versões: app Leituras 1.2.0 (junto com os ADRs 0783 e 0784, ainda não publicados)

## Contexto

Djalma (06/12): no prédio, o leiturista anda andar por andar. Se o app manda ler toda a água e só depois todo o gás,
ele sobe e desce o prédio duas vezes. Ele pediu para fazer a água e o gás da mesma unidade e só então passar à
próxima, podendo trocar entre os dois.

- CONFIRMADO: o ERP manda os relógios na ordem tipo → unidade (`MeterReadingApp::route`) e o `nextMeter` do app
  seguia no mesmo tipo até acabar (ADR 0695).

## Decisão

- `byUnit` (regra pura no app): caminho unidade por unidade, com o rótulo da unidade em ordem natural (101, 102,
  201, 1001), e dentro da unidade água, gás e energia. Relógio sem unidade (área comum) no fim.
- `nextMeter`: primeiro o que falta na mesma unidade; depois a unidade seguinte no caminho; no fim, volta para o que
  ficou para trás. "Confirmar e ir para o próximo" e "Pular" seguem essa regra.
- Botões Água / Gás / Energia da mesma unidade na câmera e na conferência (`UnitSwitch`), com ✓ no que já foi lido,
  para trocar de relógio sem sair da unidade.
- Aba Prédio lista na mesma ordem do caminho.
- A API não muda: a ordem é do app, então o ERP e outras telas continuam como estão.

## Consequências

- Testes Jest: ordem do caminho (natural, área comum no fim), próximo na mesma unidade, volta para o que ficou e fim.
- Não testado em celular de verdade nesta entrega.
