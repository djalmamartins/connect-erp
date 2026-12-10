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

- `erp_context_url()` (e `erp_url()`): no host `erp.` do domínio do site, fora do lab, o link usa `https://erp.<domínio>`.
- `erp_host_origin($host, $siteBase)` só aceita exatamente `erp.` + domínio do `CONF_URL_SSL` (sem www.): um Host forjado
  não vira link.
- Arquivos (CSS/JS) continuam no www.; o CSP já libera os subdomínios do próprio domínio.
- `VERSION_ERP = "1.11.3"`, migration `20261210_1920`.

## Consequências

- Atualizar o servidor com `tools/hosting/update.sh`. O smoke HTTP deveria conferir também o Location do `/` do ERP
  (fica como melhoria).
