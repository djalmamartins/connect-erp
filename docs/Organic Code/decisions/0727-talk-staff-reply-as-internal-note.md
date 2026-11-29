# 0727 — Resposta do atendente do Talk como nota interna no chamado

- Situação: Aceito (29/11/2026, Djalma: "finalize tudo" para o Talk 1.0)
- Relacionadas: ADR 0634 (conversa dos chamados do Talk nos dois sentidos), ADR 0643, ADR 0008 do Talk

## Contexto
Com o Talk 1.7.0, a resposta do SAC chega ao cliente pelo WhatsApp e a resposta do cliente entra no chamado. Faltava a
equipe do SAC ver o que o atendente do Talk respondeu ao cliente depois de aberto o chamado.

## Decisão
`POST /api/v1/talk/tickets/{id}/messages` aceita `from: "staff"` e `author`. Nesse caso a mensagem entra como **nota
interna** ("Ana Souza respondeu ao cliente no WhatsApp (Connect Talk): …"), sem mudar a situação do chamado e sem aviso
à equipe. Idempotente pelo mesmo `talk_message_id`. O padrão (`from` ausente ou `customer`) continua igual.

## Consequências
- Nota interna nunca sai no feed: não volta ao Talk nem aparece para o morador.
- Nenhuma tabela nova.
