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

- O endereço do ERP em produção é `erp.connectcondominios.com.br` (escolha do Djalma, 10/12).
- `url()`: no host exatamente `erp.` + domínio do `CONF_URL_SSL` (sem www.), fora do lab, a base é `https://erp.<domínio>`,
  como no lab (`erp.connect.lab` já usava o host do pedido). O host erp. responde todas as rotas (site, Studio, 2FA,
  convite, app), então os links continuam abrindo. Outro host (Host forjado) usa a base de sempre: `erp_host_origin()`.
- O smoke HTTP confere que o `/dashboard` sem login manda para o login no próprio erp.
- Tentativa descartada no mesmo PR: só o `erp_url()` no host erp. (o formulário de login usa `url()` e o POST ia para
  www., com erro de CORS) e depois mandar erp. para www./erp (o Djalma quer o endereço erp.).
- `VERSION_ERP = "1.11.3"`, migration `20261210_1920`.

## Consequências

- Turnstile: a chave precisa estar liberada para o domínio na Cloudflare (Hostnames do widget); em 10/12 dava 400.
- E-mail enviado dentro de um pedido no ERP (convite) leva o link erp.<domínio>/convite, que funciona.
