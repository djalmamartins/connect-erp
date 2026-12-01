# 0745 — Troca de ambiente a partir do Talk pelo código de uso único

- Status: aceita
- Data: 01/12/2026
- Pedido do Djalma: "na parte de ambientes ele não abre para mim, eu não consigo mudar de ambiente, devia mudar igual no ERP".

## Contexto
O alternador do Talk (ADR 0739) levava a `ERP_WEB_URL/ambiente/{chave}`. Isso só funciona se o navegador ainda tem a
sessão do ERP; quando ela venceu, o ERP pedia o login de novo. Dentro do ERP a troca não pede login porque o host de
origem emite um código de uso único (ADR 0034) e o destino troca o código pela sessão.

## Decisão
- No login do Talk (`POST /talk/staff/login`) o ERP devolve também `session_key`: 64 hex, 12 h, presa ao funcionário.
  Só o hash SHA-256 fica em `talk_staff_sessions`.
- `POST /talk/staff/handoff` (escopo `staff.login`) recebe `session_key`, `environment` e `erp_web_url`. Com a chave
  válida, `talk.access` e a permissão do ambiente, emite o mesmo código do alternador do ERP (60 s, uso único) e devolve
  o endereço `/ambiente/entrar/{ambiente}/{código}` no host do ambiente. Ambientes sem login (Site, E-mail) recebem
  o endereço direto.
- O token de integração sozinho não abre sessão de ninguém: sem a chave do login daquele funcionário, 404.
- `erp_web_url` precisa ser `erp.<domínio>` ou host único, sem caminho, usuário ou consulta, nunca `*.internal`.
- O Talk leva o navegador por `/ambiente/{chave}` no próprio Talk; se a troca falhar, cai no link direto de antes.

## Consequências
- Migração `20261201_1900_talk_staff_sessions`. Sem ela, o login segue com `session_key: null` e o link de antes.
- Auditoria `environment_handoff_issued` (origin talk) e log `talk_handoff_rejected` nas recusas.
- Testes: `TalkStaffLoginTest::testSwitchFromTheTalkNeedsTheSessionKeyOfTheLogin`.
