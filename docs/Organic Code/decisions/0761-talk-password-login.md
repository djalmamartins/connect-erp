# 0761 — Login na tela do Talk com o usuário e a senha do ERP

- Status: aceita
- Data: 01/12/2026
- Pedido do Djalma: "pode entrar sem ERP usando os dados do ERP". O Talk continua sem usuários próprios (ADR 0359): quem
  valida é o ERP.

## Decisão
- `POST /talk/staff/password-login` (escopo `staff.login`) recebe `login` (e-mail ou CPF), `password`, `otp` e o `ip` de
  quem digitou no Talk.
- O ERP usa o `Auth::attempt` do login dele, o mesmo `LoginThrottle` (por conta e pelo IP de quem digitou), mensagem
  genérica e o 2FA: com o 2FA ativo, sem `otp` responde 428 e o Talk pede o código. Quem ainda precisa configurar o 2FA
  configura no ERP (403). Sem `talk.access`, a mesma recusa genérica (401).
- A resposta é a mesma do login pelo código (ADR 0739/0759), com `session_key`.
- A senha passa pelo servidor do Talk só para ser repassada ao ERP; o Talk não grava nem registra a senha.
- O botão "Entrar pelo Connect ERP" continua na tela do Talk.

## Consequências
- O Talk precisa estar em HTTPS (o túnel da Cloudflare em produção) porque a senha é digitada nele.
- Testes: `TalkStaffLoginTest::testPasswordLoginOnTheTalkScreenFollowsTheErpRules`.
