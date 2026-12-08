# ADR 0800 — IP de origem dos webhooks do banco e segredo fora do log

- Status: Aceito
- Data: 07/12/2026
- Relacionados: ADR 0156 (webhook de cobrança), ADR 0360 (lista de IPs na hospedagem), ADR 0799 (segurança contra robôs)

## Contexto

O ADR 0360 criou `BANK_WEBHOOK_ALLOWED_IPS`, mas a lista continua vazia: o Inter ainda não informou os IPs de onde manda
as notificações. Em 07/12 ficou combinado com o Djalma que a lista sai das primeiras entregas reais na produção. Até
aqui, uma entrega aceita não deixava registro do IP de origem, só a recusada (`bank_webhook_ip_blocked`).

Na revisão apareceu outro ponto: o `AppLogger` grava o caminho da requisição, e o caminho do webhook leva o segredo
(`/api/v1/webhooks/bank/{banco}/{segredo}`). Uma falha no webhook deixava o segredo em Studio › Logs.

## Decisão

- Com `BANK_WEBHOOK_ALLOWED_IPS` vazio, cada notificação aceita pelo `BankWebhooks` (resposta abaixo de 400) grava um
  registro `info` `bank_webhook_source` no `app_log`, com o banco e o IP de `ClientIp::resolve()`. Recusa e falha não
  entram. Com a lista preenchida, o registro para, porque a lista já existe.
- `tools/hosting/webhook-ips.php [--dias=90]` lista esses IPs (banco, entregas, primeira e última) e mostra a linha
  pronta para o `.env`. Só lê. O Djalma confere com o banco antes de fechar a lista.
- `AppLogger::maskSecrets` troca o segredo do caminho do webhook por `***` antes de gravar qualquer log.
- Os registros `info` já nascem resolvidos e saem do `app_log` em 90 dias pela faxina existente.

## Consequências

- Até a lista ser preenchida, o webhook segue protegido pelo segredo do endereço e pela consulta do título no banco.
- Os logs antigos que já tenham o segredo no caminho continuam lá até a faxina; a produção ainda não recebeu webhook.

## Testes

- `BankWebhookSourcesTest`: segredo mascarado, linha do `.env` sem repetição e só com IP válido, registro só com a lista
  vazia e depois da resposta aceita, ferramenta só no terminal e sem escrita.
- `ClientIpTest`: a lista de IPs continua conferida antes de ler o corpo.
