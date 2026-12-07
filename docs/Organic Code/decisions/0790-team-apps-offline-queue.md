# ADR 0790 — Apps da equipe sem internet: cópia dos dados, envio sozinho e faixa do que está guardado (etapa 1: Leituras)

- Status: Aceito (etapa 1 de 3)
- Data: 06/12/2026
- Versões: app Leituras 1.3.0

## Contexto

Djalma (06/12): em condomínio com sinal ruim, o app tem de guardar tudo no aparelho (leitura, foto, registros) e
mandar ao ERP quando pegar sinal. Vale para o Leituras primeiro e depois para o SAC e o Meu Dia.

- CONFIRMADO: o Leituras já guardava a leitura e a foto no celular quando o envio falhava (`src/lib/queue.ts`,
  ADR 0695), e reenviar não duplica, porque o ERP grava uma leitura por relógio e mês (`MeterReadingApp::record`,
  mandar de novo corrige).
- CONFIRMADO: faltavam três coisas. Sem sinal, a lista de prédios e os relógios do prédio não abriam (só GET ao
  servidor); o reenvio só acontecia ao abrir o app; e o "Estou aqui" sem sinal dava erro e se perdia.
- O Ponto (ADR 0697) e o dia sem internet do Meu Dia (ADR 0669/0673) são o modelo: arquivo JSON na pasta de documentos
  do app, só da pessoa conectada, apagado ao sair.

## Decisão

- `src/lib/offlineCopy.ts` (igual nos apps da equipe): cópia da última resposta de cada GET por chave, só da pessoa
  conectada, com as N chaves mais recentes, gravações uma de cada vez. `freshOrCopy` busca no ERP e, só quando falta
  conexão (`network`/`timeout`), devolve a cópia com a hora. Erro do servidor continua aparecendo como erro.
- Leituras guarda a lista de prédios do mês e os relógios de cada prédio (40 chaves, `src/lib/copies.ts`). Depois de
  carregar a lista com internet, baixa sozinho os relógios de até 30 prédios, um de cada vez, para abrir qualquer um
  sem sinal. O último prédio escolhido à mão fica guardado e é aberto quando a localização não acha prédio.
- `src/lib/useAutoSend.ts` (igual nos apps): enquanto houver algo guardado, tenta enviar a cada 30 s com o app aberto e
  ao voltar para o app. O envio para na primeira falta de conexão (as outras ficam esperando sem gastar o tempo de
  resposta de cada uma).
- "Estou aqui" sem sinal entra na fila (`locations`, uma por prédio) e vai junto com as leituras; se o ERP recusar
  (prédio já tem ponto ou fora do escopo), a posição é descartada.
- `src/ui/OfflineBanner.tsx` (igual nos apps): faixa amarela "Sem internet. Mostrando a cópia de hoje às 14:32" e azul
  "3 leituras guardadas no celular. Vai sozinho…", no Início e na aba Prédio. Some quando tudo chega ao ERP.
- Arquivo da fila de versão anterior (sem `locations`) continua valendo (`normalize`).
- A API não muda nesta etapa: a leitura e o ponto do prédio já eram idempotentes no ERP.

## Próximas etapas

- Etapa 2 (SAC): novo chamado e resposta com fotos na fila. Como abrir chamado não é idempotente, o ERP passa a aceitar
  o cabeçalho `Idempotency-Key` (mesma chave = mesma resposta, sem gravar de novo).
- Etapa 3 (Meu Dia): concluir e adiar tarefa, vistoria (itens, fotos, concluir) e rotinas na fila; conflito = vale o
  ERP e o app avisa. Dar baixa em conta paga continua só com internet (proposta ao Djalma em 06/12).

## Consequências

- Testes Jest: cópia por pessoa, limite de chaves, hora da cópia, fila com posições, arquivo antigo, contagem do que
  vai sozinho.
- PENDENTE: teste em celular de verdade em modo avião (o Expo Go não simula sinal ruim).
- A cópia ocupa pouco (JSON dos relógios, sem fotos); as fotos guardadas continuam só as das leituras na fila.
