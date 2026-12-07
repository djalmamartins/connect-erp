# ADR 0789 — Apps da equipe sem internet, etapas 2 e 3: caixa de saída com Idempotency-Key (SAC e Meu Dia)

- Status: Aceito (etapas 2 e 3; etapa 1 = ADR 0788)
- Data: 07/12/2026
- Versões: app SAC 1.5.0, app Meu Dia 1.6.0

## Contexto

Pedido do Djalma de 06/12 (ADR 0788): os apps da equipe guardam no celular o que a pessoa faz sem sinal e mandam ao
ERP quando o sinal volta, sem perder e sem duplicar. No SAC, abrir chamado e responder **não** são idempotentes no
ERP: repetir o POST /sac/tickets abre outro chamado (outro protocolo, outro aviso ao morador).

- CONFIRMADO: `SacDesk::store` e `SacDesk::answer` gravam sempre um registro novo.
- CONFIRMADO: o ERP já usava Idempotency-Key só nas importações patrimoniais (chave própria em outra tabela).

## Decisão

- ERP: `Source\Services\Team\IdempotentRequests` e a tabela `erp_app_idempotency` (migration 20261206_2340). Com o
  cabeçalho `Idempotency-Key` (8 a 64 letras, números e hífen), a primeira resposta de sucesso fica guardada por pessoa,
  ação e chave; a repetição devolve a mesma resposta com `Idempotent-Replayed: true`, sem rodar de novo. Enquanto a
  primeira roda, a repetição recebe 409 `in_progress`; reserva sem resposta há mais de 10 min é liberada. Erro não fica
  gravado. Guarda de 14 dias, apagada sozinha (registro LGPD, linha 21). Sem cabeçalho, nada muda.
- Ligado em `POST /sac/tickets` (escopo `sac.tickets.store`) e `POST /sac/tickets/{id}/answers`
  (`sac.tickets.answer.{id}`). OpenAPI atualizado.
- App: `src/lib/outbox.ts` e `src/lib/OutboxContext.tsx` (iguais nos apps da equipe). `submit` tenta mandar na hora
  com a chave; só falta de conexão, servidor fora (5xx) ou `in_progress` guardam no celular, com as fotos copiadas
  para a pasta do app. Erro de validação continua aparecendo no formulário. O que ficou guardado vai na ordem pelo
  `useAutoSend` (ADR 0788) e para na primeira falta de conexão; recusado pelo ERP fica com o motivo para Tentar de novo
  ou Apagar.
- SAC: chamado novo e resposta/nota com fotos pela caixa de saída; Fila (primeira página e números), chamado e listas
  do Novo chamado com a cópia sem internet (`offlineCopy.ts`, 40 chaves). Guardados aparecem com borda tracejada no
  topo da Fila e na conversa; faixa `OfflineBanner` nas três telas. Sair da conta apaga caixa, fotos e cópias, e o
  Sair avisa quantos envios ainda estão guardados.
- Assumir, passar e triagem continuam só com internet (mudam o chamado para outras pessoas na hora).
- Se já há algo esperando na caixa, o envio novo entra no fim da fila (não passa na frente), para manter a ordem
  (a foto antes do Concluir). 401 também espera: a sessão vencida não apaga nada; só o Sair apaga a caixa.

### Meu Dia (etapa 3)

- Pela caixa de saída (`useOfflineApi`, mesma forma de chamar a API, resposta com `saved: true` quando guardou):
  concluir, cancelar e reabrir compromisso (`/my-day/events/{id}/status`), adiar (`/move`), rotina feita
  (`/my-day/routines/check`) e tarefa nova (`POST /my-day/events`, com Idempotency-Key, escopo `my-day.events.store`).
  Status, adiar e rotina já gravam "o valor pedido" no ERP, então repetir não duplica.
- Vistoria já começada: situação e descrição do item (PUT, repetir não duplica), foto (`POST .../photos`, escopo
  `inspections.photo.{id}`) e Concluir (`POST .../complete`, escopo `inspections.complete.{id}`). A tela mostra o que
  está guardado por cima da cópia (`pendingRules.ts`: item respondido, foto do arquivo local com id negativo, que conta
  para "foto obrigatória"); foto ainda no celular não pode ser removida.
- Começar a vistoria (check-in) precisa de sinal uma vez: o ERP monta a lista de itens e devolve o id. Sem sinal, o
  app explica e pede para começar num ponto com sinal. Cancelar, remover foto enviada, Parar de repetir e as contas
  (Paguei, Caiu, Não caiu) continuam só com internet (decisão de 06/12: baixa de conta paga só com internet).
- Hoje e Semana mostram o compromisso já mudado (`dayWithPending`), o Painel da visita e a vistoria abrem da cópia, e
  a Conta lista o que está guardado (Enviar agora, Tentar de novo, Apagar). `OfflineBanner` do Meu Dia passou a ser o
  compartilhado (ADR 0669 continua para a cópia do dia).
- Conflito: se outra pessoa mudou o mesmo compromisso, vale o último que chegou ao ERP; a tela atualiza quando o envio
  chega.

## Consequências

- `TeamAppsOfflineFilesTest` confere que `offlineCopy.ts`, `useAutoSend.ts`, `OfflineBanner.tsx`, `outbox.ts` e
  `OutboxContext.tsx` são iguais em todos os apps que os têm.
- Testes: PHPUnit `IdempotentRequestsTest` (chave do cabeçalho) e `IdempotentRequestsIntegrationTest` (mesma chave
  devolve a primeira resposta, outra pessoa ou ação é outro envio, erro não fica gravado, `in_progress` e reserva
  velha). Jest `outbox.test.ts` no SAC e no Meu Dia, `pendingRules.test.ts` no Meu Dia.
- PENDENTE: teste em celular de verdade em modo avião.
