# 0691 — Gestão da equipe pelo ERP, SAC e Talk para todos e Studio pessoa a pessoa

- Status: Aceito
- Data: 28/11/2026
- Pedido: Djalma, 28/11/2026 11:22 (Brasília): "queria que todos tivessem acesso ao Talk e ... ao SAC ...
  atendente, operador, financeiro, gerente, administrador global ... pelo ERP, sem precisar entrar no Studio
  ... criar o usuário, fazer tudo pelo ERP ... e o Studio ... poder dar acesso a cada parte ... um atendente
  que eu quero que ele tenha acesso só à parte de conteúdo ... controle total de dar acesso para cada pessoa."

## Contexto

Depois da ADR 0682 o Financeiro não entrava no SAC nem no Talk. O SAC web (Help Desk) ainda exigia
`studio.access`: Operador e Atendente tinham `support.manage`, mas o Help Desk os mandava de volta para o login.
Criar conta, trocar papel e dar exceção fora do `erp.*` só existia no Studio › Usuários. O Studio vinha inteiro
pelo papel do Gerente, sem como dar só uma parte.

## Decisão

1. **SAC e Talk para todos da equipe.** Migration `20261128_1440_staff_access_by_person` (com `.down.sql`,
   idempotente): Gerente, Financeiro, Operador e Atendente com `support.manage` e `talk.access`. O Help Desk
   (`/helpdesk`) passa a abrir com `support.manage`, sem `studio.access` (`Source\Support\StudioAccess`,
   `Studio::guard`, login, 2FA e `POST /tickets/reassign`). Sininho, busca e segurança da conta aceitam os dois.
2. **Studio pessoa a pessoa.** O papel Gerente deixa de dar o Studio; os Gerentes que já existiam recebem cada
   parte como exceção "Liberar" (ninguém perde acesso). Só o Administrador global tem o Studio pelo papel. As
   partes são as do menu: Visão geral (Dashboard, Relatórios, Notificações), Conteúdo (Páginas, Artigos, Mídia,
   Destaques, Depoimentos, FAQ) e Gestão (Propostas, Usuários do Studio, Configurações). Liberar uma parte libera
   também `studio.access`; quem tem só algumas partes entra direto na primeira delas (sem 403 no Dashboard).
3. **Tudo pelo ERP** (Configurações › Acesso › Usuários do Sistema, AP-149, serviço `StaffAccounts`):
   - criar a conta (nome, e-mail, CPF, celular opcional, papel e condomínios; o CPF é obrigatório porque
     `users.document` é único); ninguém digita senha: a pessoa
     recebe o e-mail "Crie a sua senha" (`staff-welcome`, link de 72 horas, `PasswordResetService::issue` com
     `$ttl`);
   - ficha da pessoa: dados e papel, condomínios, acessos por sistema (ERP, SAC, Talk e cada parte do Studio,
     com Segue o papel / Liberar / Bloquear), enviar link de senha, zerar 2FA e bloquear/desbloquear a conta
     (fecha ERP, SAC, Talk, Studio e app e encerra as sessões);
   - quem acessa todos os condomínios vê também a equipe sem condomínio (conta recém-criada).
   - API REST junto: `POST /erp-users`, `GET /erp-users/{id}`, `POST /erp-users/{id}/profile|condominiums|access|
     block|unblock|password-link|two-factor/reset` (OpenAPI atualizada).
4. As regras são as da ADR 0168: só se mexe em papel de nível menor que o seu, nunca em si mesmo nem em papel
   protegido; só se libera o que se tem; condomínios só do próprio escopo; tudo auditado. O Log técnico
   (`logs.view`) e o 2FA de administração não são liberados pela tela. O Studio › Usuários continua para
   consulta e contas antigas, com o botão "Abrir no ERP".

## Consequências

- Um Gerente novo não abre o Studio até alguém liberar; o Administrador global continua com tudo. Para dar outro
  Administrador global, só o desenvolvedor (papel protegido, como antes).
- E-mail novo para a equipe (não é morador, a regra dos 5 e-mails da ADR 0601 não muda).
- Testes: `tests/legacy/Unit/StaffAccountsTest.php` e `tests/legacy/Integration/StaffAccessByPersonMigrationTest.php`.
