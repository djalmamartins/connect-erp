# ADR 0813 — Links do ERP no próprio host em produção (ERP 1.11.3)

- Status: Aceito
- Data: 10/12/2026
- Relacionados: ADR 0767 (SiteUrl), ADR 0812 (1.11.2)

## Contexto

No primeiro dia da produção, https://erp.connectcondominios.com.br/ respondia 302 para
https://www.connectcondominios.com.br/login, que dá 404. Em produção o `url()` usa sempre o domínio do site (`CONF_URL_SSL`,
www.); no host do ERP o `erp_base()` é vazio, então `erp_url('/login')` virava www./login. No lab o `url()` usa o host
do pedido, por isso nunca apareceu. O smoke HTTP abria `/login` direto e passou.

## Decisão

- Em produção o ERP abre em `www.<domínio>/erp` (mesmo host do site, do Studio e do 2FA; uma sessão só).
- `Source\Support\ErpHostRedirect`: GET/HEAD em `erp.<domínio>` (exatamente o erp. do domínio do `CONF_URL_SSL`) fora
  de `/api/` vão com 301 para `www.<domínio>/erp` + caminho. POST e a API continuam respondendo no host erp. (Talk e
  integrações). No lab nada muda.
- Primeira tentativa (links no próprio host erp.) descartada: o formulário de login usa `url()` e o POST ia para www.
  (CORS), e o 2FA fica em www./studio.
- Smoke HTTP confere o ERP em www./erp e o 301 do erp.
- `VERSION_ERP = "1.11.3"`, migration `20261210_1920`.

## Consequências

- Turnstile: a chave precisa estar liberada para o domínio na Cloudflare (o 400 de 10/12 desligou o Turnstile no .env
  até conferir os hostnames).
