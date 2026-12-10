# ADR 0810 — ERP 1.11.0: versão de produção com a nota fiscal da administradora e as férias

- Status: Aceito
- Data: 10/12/2026
- Relacionados: ADR 0804 (1.10.0), ADR 0806 (1.10.1), ADR 0807 (LAB do Mac mini), ADR 0808 (nota fiscal da
  administradora), ADR 0809 (férias dos funcionários, CN-027)

## Contexto

Em 09/12 o Djalma abriu duas exceções ao escopo congelado (a nota fiscal mensal da Connect para cada condomínio e o
controle de férias dos funcionários dos prédios), disse que nada mais entra e completou: "com as novas mudanças vamos
lançar na 1.11.0". A main estava em 1.10.1, que ainda não tinha ido ao servidor. As duas entregas entraram na main sem
mexer no número (PRs #946 e #948).

## Decisão

- `VERSION_ERP = "1.11.0"`. Em Studio › Versões, nova linha ERP 1.11.0 "Nota fiscal da administradora e férias dos
  funcionários" como atual (migration `20261210_0040_versions_erp_1_11_0`, com down). As notas da 1.10.0 e da 1.10.1
  ficam como estão.
- A produção sobe com a 1.11.0 (a 1.10.0 e a 1.10.1 nunca foram ao servidor). Notas em `docs/releases/ERP-1.11.0.md`.
- Daqui em diante só o último número sobe (1.11.1, 1.11.2…); 1.12 ou 2.0 só a pedido do Djalma.

## Consequências

- Antes da primeira nota de verdade: certificado A1 da Connect e dados da empresa (Admin global), conferir a série e o
  ambiente da NFS-e Nacional. O `tools/hosting/cron.sh` já roda `tools/nfse-administradora.php` todo dia.
- O Talk continua na 1.10.0 (envio agendado dos boletos); nada novo nele para a 1.11.0.
