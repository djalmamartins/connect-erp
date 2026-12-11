# Connect ERP 1.11.11

11/12/2026 (ADR 0824). Pedido do Djalma: a pessoa da equipe criou a senha pelas boas-vindas, fez o 2FA e entrava no sistema, mas a lista de usuários ainda mostrava "Inativa".

- Criar a senha pelo link de boas-vindas (e-mail ou WhatsApp, 72 horas) deixa a conta **Ativa** (`users.status = confirmed`).
- Conta inativa (`registered`) não entra: login web, apps (equipe e morador) e Talk passam por `Auth::attempt()`, que recusa com "Sua conta está inativa…". A sessão aberta e os tokens dos apps de quem foi inativado deixam de valer; inativar no Studio encerra tudo na hora.
- O "Esqueci a senha" troca a senha mas não ativa (`user_password_resets.activates_account = 0`).
- Conta nova da equipe criada no ERP nasce Inativa até a pessoa criar a senha. A lista Usuários do Sistema mostra "Inativa".
- Ninguém inativa a própria conta no Studio.
- Dados: a migration ativa quem estava "registered" mas já usava o sistema (2FA confirmado, login no log ou app ligado).
- `deploy-check`: o aviso "sem 2FA confirmado" mostra só contas ativas; as inativas (ainda sem senha criada) saem num aviso à parte.

Migrations novas: `20261211_1700_activate_on_welcome_password` e `20261211_1701_versions_erp_1_11_11` (com down).
