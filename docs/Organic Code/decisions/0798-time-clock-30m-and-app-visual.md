# ADR 0798 — Ponto a 30 m do local e visual novo do app Connect Ponto

- Status: Aceito
- Data: 07/12/2026
- Versões: ERP 1.9.67 (número renumerado no merge com a main de 08/12) e app Ponto 1.2.0

## Contexto

Djalma (07/12) pediu para o Ponto a mesma revisão visual feita no Leituras, no SAC e no Meu Dia: prints das telas de
hoje, prévias de cada tela ao lado da proposta e só depois o código. Prints e prévias em
`/mnt/project-files/app-ponto/revisao-visual-07-12/` (painel-1..3, previa-1..3). Às 00:57 UTC ele respondeu
"a distância acho que pode ser 30 metros e pode fazer as melhorias".

- CONFIRMADO: nos prédios o ponto usava o raio de `condominium_geolocations`, o mesmo da vistoria e do app Leituras
  (padrão 150 m, migration 20261108_0101), e não os 80 m que o app e o plano diziam. O escritório da Connect começava
  com 80 m.
- CONFIRMADO: a folga da precisão do GPS (até 30 m, `MAX_TOLERANCE_M`) e o QR da portaria (até 300 m) continuam.
- Mantidos: ícone D (digital branca no dourado), abertura padrão (ADR 0705), barra de abas flutuante (ADR 0722), fila
  sem internet e todos os campos do comprovante (Portaria 671: empregador com CNPJ e endereço, local, pessoa com CPF,
  data e hora, NSR, código de conferência).

## Decisão

**Raio**
- `TimeClockRules::DEFAULT_RADIUS_M = 30`. Nos prédios o ponto vale sempre a 30 m do ponto no mapa, sem olhar o raio
  da vistoria (que continua 150 m para a vistoria e o Leituras). O escritório da Connect começa com 30 m e pode ser
  mudado no ERP (30 a 300 m). Aceita até 30 m + a precisão do GPS (no máximo mais 30 m).
- Migration `20261207_0200_time_clock_radius_30`: padrão da coluna `erp_time_clock_offices.radius_m` = 30 e os
  escritórios que estavam no padrão antigo (80 m) passam a 30 m. A volta (down) desfaz os dois.
- A tela do ERP (Ponto dos funcionários › QR) diz "o ponto vale a até 30 m dele (mais a folga do GPS)".

**App (só visual, sem mudança de API)**
- Ativar: fundo dourado da abertura, ícone menor e o código em 6 quadrinhos (um campo por baixo, para o iPhone sugerir
  o código).
- Ponto: "Boa tarde, nome" com as iniciais; cartão roxo com selo do local (verde no prédio, vermelho fora, amarelo GPS
  fraco), hora com segundos e o botão com aro dourado (apagado fora do prédio, mas quem decide continua sendo o
  servidor); fora do prédio, quadro com o raio e os botões Ler de novo e QR da portaria; o dia numa linha do tempo
  com o trabalhado até agora, as guardadas sem internet (azul), as recusadas (vermelho) e a próxima (tracejada).
- Ponto registrado: check verde, "Entrada/Saída registrada" e o comprovante num cartão de aro dourado. Compartilhar
  (novo) manda o texto do comprovante pelo menu do celular (`Share`), com os mesmos campos da tela.
- Mês: total grande com barrinhas por dia (vermelha no dia sem saída), selos de dia sem saída e ajuste esperando,
  cada dia numa linha; hoje mostra "hoje" e não "sem saída".
- Pedir ajuste: os últimos 4 dias em botões (com o que foi batido em cada um), outro dia pelo calendário, hora
  grande, "vai como Entrada/Saída" e motivos prontos.
- Comprovantes: separados por dia, Entrada/Saída com cor e ícone e busca por dia ou NSR.
- Conta: cartão roxo com iniciais, CPF escondido e função; "Onde vale o ponto" com o raio desenhado; empregador,
  Face ID/digital, seus dados e versão; sair em vermelho.
- Sem trava de Face ID na abertura: o Ponto já pede o dono do celular a cada batida.
- Regras puras em `src/lib/visual.ts`; `APP_VERSION` em `src/config.ts` igual a `VERSION_PONTO`.

## Consequências

- Quem trabalha na beira do terreno ou em prédio grande pode precisar do QR da portaria; o escritório pode ganhar um
  raio maior no ERP. Se algum prédio precisar de mais, a saída é um raio próprio do ponto por prédio (não feito).
- Testes: `TimeClockRulesTest` (padrão 30 m) e `TimeClockIntegrationTest` (a ~55 m é recusado mesmo com 80 m na
  tabela da vistoria; o local volta com `radius_m` 30); app: `__tests__/visual.test.ts`; TypeScript e Jest passando.
- Central de Ajuda: os 3 artigos do app Ponto e o do ERP falam dos 30 m; prints do app regerados.
- Não testado em celular de verdade nesta entrega: rodar `bash tools/apps/simulador.sh ponto` ou o Expo Go.
