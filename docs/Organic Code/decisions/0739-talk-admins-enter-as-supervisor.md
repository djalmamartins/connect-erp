# 0739 — Desenvolvedor e Administrador global entram no Talk como supervisor

- Situação: Aceito (30/11/2026, Djalma: "meu usuário é desenvolvedor, deveria ter acesso a tudo")
- Relacionadas: ADR 0643 (login único do Talk), ADR 0682 (papéis simplificados)

## Decisão
`POST /api/v1/talk/staff/login`, `GET /talk/staff` e `GET /talk/staff/{id}` devolvem `admin: true` para os papéis
`developer` e `super_admin`. O Talk dá a essas pessoas o papel de supervisor (vê todos os setores e cuida da equipe) no
primeiro login e a cada login. Os demais papéis seguem com o papel e os setores escolhidos na tela Equipe do Talk.

## Consequências
- Nenhuma tabela nova. O Talk só promove: tirar o papel de admin no ERP não rebaixa ninguém no Talk (o supervisor faz isso na Equipe).
