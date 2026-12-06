# 0767 — Links dos e-mails com o endereço do ambiente em que foram enviados

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.30
- Relacionadas: 0112 (convite com token depois do #), 0160 (link impresso só da configuração), 0656 (caixa de teste no lab), 0728 (modo de teste no Studio)

## Contexto

Em 06/12 o Djalma enviou, no lab, o convite de um morador para seguir o teste do manual. O link do e-mail levava para
`https://www.connectcondominios.com.br/convite`, que ainda não está no ar, e dava 404.

CONFIRMADO no código:
- `url()` usa o host da requisição só quando ela vem de um host `.lab` ou `localhost`. Sem requisição, usa
  `CONF_URL_SSL`, que vinha só de Studio > Configurações (`site_domain_ssl`, o domínio de produção).
- O convite, os avisos de boleto e atraso, a prestação de contas e o comunicado por e-mail saem da fila
  (`NotificationDispatcher`) no scheduler, pelo terminal, sem host. Por isso todos levavam ao domínio de produção.
- O `.env` do Mac tem `APP_ENV=local` e `APP_URL=https://www.connect.lab`.
- `BillingLetter` usava a constante `CONF_URL_BASE`, que não existe; a carta de cobrança sempre apontava para produção.

## Decisão

1. `Source\Support\SiteUrl::resolve()` decide a base de todo link absoluto (`CONF_URL_SSL`):
   - produção (`APP_ENV=production`) e testes automatizados: o domínio de Studio > Configurações, como antes;
   - fora da produção (lab): o `APP_URL` do `.env`, levado ao host do site (`erp.`, `studio.`, `app.`, `talk.` e
     `email.` viram `www.`), porque o convite, a recuperação de senha, o app do morador e o descadastro moram no
     host do site; `APP_URL` vazio ou inválido volta ao domínio do Studio.
2. Com isso, no lab, todo e-mail (convite, senha, boleto, atraso, prestação de contas, comunicado, boas-vindas da
   equipe, chamados), o rodapé dos e-mails, os links impressos nos documentos e o link dos Termos no convite usam
   `www.connect.lab`. Na produção nada muda.
3. A carta de cobrança passa a usar `CONF_URL_SSL` no lugar da constante inexistente.

O host vem só da configuração (`APP_URL`), nunca do `Host` da requisição: a regra da ADR 0160 continua valendo.

## Consequências

- Convite enviado antes da correção continua com o link de produção; para testar, reenviar o convite.
- O scheduler lê o `APP_URL` do `.env` ao iniciar: depois de atualizar, recriar `app` e `scheduler`.
- Teste: `tests/legacy/Unit/SiteUrlTest.php`.
