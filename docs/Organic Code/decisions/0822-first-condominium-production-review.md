# 0822 — Vistoria do primeiro condomínio na produção (ERP 1.11.9)

Data: 11/12/2026 · Situação: Aceito

## Contexto
O Djalma tentou salvar o endereço do Connect Talk na produção e não conseguiu, e pediu uma vistoria geral antes de cadastrar o primeiro condomínio real. A vistoria rodou numa cópia igual à produção: MariaDB do zero com `db:install` e `criar-admin`, `APP_ENV=production`, PHP com `exec`, `passthru`, `shell_exec`, `proc_open`, `system` e `popen` desligados, hosts `erp.`, `www.` e `studio.` por HTTPS. Passos: 196 telas do ERP vazias e com dados, 400 do Studio e do site, condomínio, 6 unidades, pessoas, síndico, equipe (Operador e Financeiro), conta, fração, tipo de fatura, fatura, 6 boletos no sandbox, boleto impresso, convite e 33 telas do app do morador, comunicado, token do Talk e API `/api/v1/talk`, e as telas com o Operador.

## Decisão
1. `ErpSettings::normalize('talk.url')` aceita o endereço sem esquema (vira `https://`) e com caminho, consulta ou `#` (ficam fora); continua recusando usuário/senha no endereço e esquema diferente de http/https. O campo da tela vira `type="text" inputmode="url"`, para o navegador não barrar antes.
2. `app_url()` e `site_home_url()` no host `erp.` apontam para `www.` (o `url()` continua no próprio `erp.`, ADR 0813). Afeta o QR Code do boleto impresso, o 2FA que volta ao app e links do site feitos no ERP.
3. Criar conta da equipe com `link_sent: false` mostra aviso e não "e-mail enviado".
4. Preparar fatura mostra o atalho para Tipos de faturas. Não semeamos tipos na instalação: nome e conta de receita são decisão da administradora.

## Fora desta decisão (registrado como risco)
- Sem credenciais do Inter, a conta usa o sandbox interno e os boletos saem "Registrado" com linha `SANDBOX` não pagável; a tela de Boletos já avisa. Não mandar aos moradores reais até o Inter estar ligado.
- O e-mail da equipe sai direto pelo SMTP; o do morador vai pela fila do cron (`tools/hosting/cron.sh minuto`).
