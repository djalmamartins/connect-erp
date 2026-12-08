# ADR 0793 — App Leituras: visual novo e aviso do dia da leitura

- Status: Aceito
- Data: 07/12/2026
- Versões: app Leituras 1.4.0, ERP 1.9.58 (migration 20261207_0110 só registra as versões em Studio > Versões)
- Base: branch do PR #925 (sem internet, ADRs 0790/0791) com o do PR #921 (ADRs 0783/0784/0788/0794)

## Contexto

Djalma (06/12, 21h) pediu para melhorar o layout do Leituras como um todo. Vimos os prints do app atual e ele aprovou
as 7 prévias de hoje × proposta (`/mnt/project-files/app-leituras/revisao-visual-07-12/`): "vamos às melhorias".
Depois pediu duas coisas a mais:

- "No bom dia coloca o ícone da Connect" (INFERIDO: o símbolo dourado da Connect ao lado da saudação do Início).
- "Notifica todo dia 28 para fazer leitura; se for sábado ou domingo, antecipa" (CONFIRMADO no pedido).

CONFIRMADO no repositório: o push da equipe já existe (TeamPush, ADR 0660, fila `team_push_queue` e o cron de cada
minuto), com o registro de "aviso já enviado" do Meu Dia (`my_day_push_log`, ADR 0659). O Leituras não registrava o
aparelho para push.

## Decisão

Visual (só o app, a API não muda):

- Início: título "Bom dia, Nome" com o símbolo da Connect à direita; um cartão verde-escuro do prédio com o anel de
  relógios lidos (react-native-svg), Água/Gás com barras e um botão só, "Continuar leitura" (ou "Começar leitura");
  embaixo, "Próximo prédio" (o mais perto que ainda tem leitura). Mantém o aviso de mês fechado, o "Estou aqui", o
  prédio sem relógio e a faixa do sem internet (OfflineBanner, igual nos apps, não mudou).
- Prédio: Água / Gás / Os dois com quanto já foi lido em cada um; busca com a ordem num botão de seta ao lado; barra
  fina; "Faltam N unidades" e "Lidas (N)"; quadrados maiores, com água e gás em meias-barras na mesma linha.
- Toque na unidade em Os dois: folha de baixo (`src/ui/UnitSheet.tsx`) com um cartão por relógio (lugar, leitura
  anterior, Ler ou Corrigir) e "Pular esta unidade (sem acesso)". Antes era um aviso genérico do sistema.
- Câmera: fora do quadrado a imagem escurece, cantos verdes, dica em cima ("Encaixe os números na faixa tracejada"),
  o número lido num selo verde embaixo, botões redondos Digitar e Sem acesso. O recorte da foto (ADR 0784) não mudou;
  o desenho usa a tela inteira até a medida da câmera chegar.
- Conferir: foto grande no alto com "Tirar outra", número centralizado, Anterior e Consumo lado a lado, observação
  que abre ao tocar e o botão "Confirmar e voltar à lista".
- Conta em lista (Face ID, leitura automática, aviso do dia da leitura, guardadas no celular) e Sair com contorno.
- Trava do Face ID com o ícone e o nome do Leituras (como o Entrar) e quantas leituras guardadas continuam a salvo.
- Textos sem "(s)" (`count()` em `src/lib/format.ts`) e a leitura guardada em Enviar com ponto de milhar.

Aviso do dia da leitura:

- `Source\Services\Erp\MeterReadingPush`, chamado pelo mesmo `tools/my-day-push.php` (cron de cada minuto, sem mudar
  o cron do servidor). No dia 28 a partir das 8h; se o dia 28 cair no sábado ou no domingo, na sexta antes (26 ou
  27). Feriado não antecipa (o pedido foi só fim de semana).
- Vai para quem tem o Leituras no celular (`team_push_devices` com app `leituras`, que passa a valer em
  `TeamPush::APPS` e no enum do `/team/push-devices`). Um aviso por pessoa por mês: `my_day_push_log` com kind
  `leituras` e ref `AAAA-MM`, gravado antes do envio. Sem migration de tabela (`app` é varchar(10)).
- O app registra o aparelho depois de entrar e apaga ao sair (`src/lib/push.ts`, cópia do SAC, carregando o
  expo-notifications só pelo `notificationsModule.ts`, ADR 0762). Texto sem dado de morador nem valor.

## Consequências

- Dependências novas no app: `react-native-svg` 15.16.0 (o anel) e `expo-notifications` ~58.0.11 (igual ao SAC).
  Precisa de `npm install` no `apps/leituras`; o push só chega no app instalado com o projectId do EAS.
- Testes: `__tests__/visual.test.ts` (count e saudação), `tests/legacy/Unit/MeterReadingPushTest.php` (dia 28, sábado e
  domingo para sexta, texto, nada fora do dia ou antes das 8h) e `tests/legacy/Integration/MeterReadingPushTest.php`
  (um aviso por pessoa por mês, no MariaDB de teste; só roda no Mac).
- Central de Ajuda: artigos do app Leituras e prints `app-leituras-*` regerados pelo `tools/help/apps.mjs`.
- Não testado em celular de verdade nesta entrega (prints pela web, com dados fictícios de Belo Horizonte).
