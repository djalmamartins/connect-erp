# 0824 — Conta ativa ao criar a senha pelo link de boas-vindas, e conta inativa não entra (ERP 1.11.11)

Data: 11/12/2026 · Situação: Aceito

## Contexto
Na produção (ERP 1.11.10), uma pessoa da equipe recebeu as boas-vindas, criou a senha, fez o 2FA e entrava no sistema, mas o Studio › Usuários mostrava "Inativo". Duas falhas:
1. `users.status` (`confirmed` = Ativo, `registered` = Inativo, herdado do MovesCode, onde era a confirmação do e-mail) nunca mudava ao criar a senha. A conta criada pelo Studio nasce `registered` e ficava assim para sempre.
2. O login (`Auth::attempt`) não olhava `users.status`. "Inativo" no Studio não bloqueava nada.

## Decisão
1. `user_password_resets.activates_account`: o link de boas-vindas da equipe (`StaffAccounts::mailLink` e `whatsappLink`, 72 horas) é emitido com 1. `Auth::resetWithToken` usa `PasswordResetService::consumeLink` e, se o link ativa e a conta está `registered`, grava `confirmed` na mesma transação da senha, com auditoria (`origin = welcome_link`). O "Esqueci a senha" (`Auth::forget`) emite 0 e nunca ativa: quem foi inativado não volta sozinho.
2. Conta inativa não entra: `Auth::attempt` recusa quem não está `confirmed`, depois de conferir a senha (a mensagem não revela contas), com "Sua conta está inativa. Fale com a administradora para ativar o acesso." Web, apps da equipe e do morador (`ResidentAppSessions::login`) e Talk (`TalkStaffLogin`) passam por ele.
3. Sessões abertas: `Auth::user()` encerra a sessão de conta inativa; `ResidentAppSessions::authenticate` (apps da equipe e do morador) recusa o token. O Studio, ao mudar o status de Ativo para Inativo, chama `SessionRevocation::revokeAll`. Ninguém inativa a própria conta.
4. Conta nova da equipe criada no ERP nasce `registered` (antes `confirmed`) e fica ativa ao criar a senha, a mesma regra do Studio. A lista Usuários do Sistema (AP-149) mostra a marca "Inativa". O convite do morador continua criando a conta já `confirmed`, porque ali a pessoa cria a senha no mesmo passo.
5. Dados: a migration `20261211_1700` ativa quem estava `registered` mas já usava o sistema (2FA confirmado, "Realizou login" no `app_log` ou token de app).
6. `DeployReadiness::database` (deploy-check e update.sh): "sem 2FA confirmado" só lista contas ativas; as inativas saem em "conta(s) inativa(s), ainda sem a senha criada pelo link de boas-vindas".

## Consequências
- Quem tiver sido marcado Inativo de propósito no Studio e já tivesse entrado alguma vez volta a Ativo pela migration; inative de novo se for o caso.
- Conta criada no Studio com senha digitada pelo administrador continua Inativa até alguém mudar o status para Ativo ou a pessoa usar as boas-vindas.
- A conta `id 1` continua sempre ativa (`User::save`).
- O app mostra "E-mail, CPF ou senha não conferem" para conta inativa (mensagem genérica do app, sem mudança).
