# AP-149 — Usuários do Sistema

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/usuari`
- **Situação da rota na auditoria:** PENDENTE
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0150, 0168, 0282, 0283, 0682, 0685, 0691 e 0710.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.
  Usuários, permissões e logs já existiam no Organic Code: esta tela estende o módulo existente, não o recria.

## Objetivo funcional
Gerir pelo ERP as contas da equipe da Connect: criar a conta, escolher o papel e os condomínios, liberar ou
bloquear cada sistema (ERP, SAC, Talk e cada parte do Studio), mandar o link de senha, zerar o 2FA e bloquear a conta.

## Campos, controles, filtros, colunas e links
- Lista das contas com acesso a condomínios do escopo: nome, e-mail mascarado, papel, condomínios e se quem consulta pode mexer (`manageable`). Quem acessa todos os condomínios vê também a equipe sem condomínio.
- Criar conta: nome, e-mail, CPF (obrigatório, porque é único), celular opcional, papel e condomínios. Ninguém digita senha: a pessoa recebe o e-mail "Crie a sua senha" com link de 72 horas.
- Ficha da pessoa:
  - dados e papel, entre Administrador global, Gerente, Auxiliar administrativo (Financeiro + Operador, ADR 0744), Financeiro, Operador e Atendente (ADR 0682);
  - condomínios;
  - acessos por sistema, cada um com Segue o papel, Liberar ou Bloquear;
  - enviar o link de senha por e-mail ou pelo WhatsApp (endereço wa.me com o texto pronto; o servidor não manda nada, ADR 0710);
  - zerar o 2FA;
  - bloquear e desbloquear a conta, o que fecha ERP, SAC, Talk, Studio e app e encerra as sessões.
- API REST:
  - `GET/POST /api/v1/erp-users`, `GET /api/v1/erp-users/{id}`;
  - `POST /api/v1/erp-users/{id}/profile`, `/condominiums`, `/access`, `/block`, `/unblock`, `/password-link`, `/password-link/whatsapp` e `/two-factor/reset`;
  - `POST /api/v1/erp-users/invite` (dar condomínios a uma conta que já existe) e `POST /api/v1/erp-users/{id}/deactivate` (tirar o acesso a um condomínio ou a todos do escopo, sem apagar a conta);
  - `GET /api/v1/reports/user-access` (acessos por papel, sem papel, exceções e situação da conta, sem nome, e-mail ou documento, ADR 0282);
  - `POST /api/v1/users/revoke-condominium-access` (tirar em lote o condomínio de quem, pela regra, não entra no ERP, com prévia, motivo e tudo ou nada, ADR 0283).

## Modelo de dados e dependências
- Usa as tabelas do Organic Code: `users`, `access_roles`, `access_user_roles`, `access_user_overrides` e `user_condominium_access`.
- Serviços `StaffAccounts` (contas da equipe) e `ErpAccess` (convite, desativar e permissões); o link de senha usa `PasswordResetService::issue`.
- Acessos por pessoa e SAC e Talk para toda a equipe na migration `20261128_1440_staff_access_by_person` (com down).
- O Studio › Usuários continua para consulta e contas antigas, com o botão "Abrir no ERP".

## Permissões e segurança
- `erp.users.view` para ver (Administrador global, Desenvolvedor e Gerente); `erp.users.manage` para mudar (Administrador global e Desenvolvedor); nos acessos por sistema, também `erp.permissions.manage`. O menu esconde a tela de quem não tem a permissão (ADR 0685).
- Só se mexe em papel de nível menor que o seu, nunca em si mesmo nem em papel protegido; só se libera o que se tem; condomínios só do próprio escopo.
- Conta fora do escopo responde 404; inválido, 422; sem poder, 403; nada a desativar, 409.
- O Log técnico (`logs.view`) e o 2FA de administração não são liberados pela tela.
- E-mail e IP chegam mascarados; tudo vai para a auditoria e limpa o cache do `Access`.

## UI e estados
- Lista e o formulário "Criar conta" para quem pode mudar; sem `erp.users.manage`, a lista é só de consulta.
- Erros da API (CPF repetido, papel acima do seu, condomínio fora do escopo) mostrados com a mensagem do serviço.

## Critérios de aceite
- [x] Criar conta, papel, condomínios, acessos, bloqueio e link de senha cobertos por `StaffAccountsTest`
- [x] Regras de escopo, nível e convite cobertas por `ErpAccessAdminTest` e a tela por `ErpAdminScreensTest`
- [x] Relatório de acessos e retirada em lote cobertos por `UserAccessReportTest` e `UserAccessRevocationTest` (unidade e integração)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- Criar as contas reais da equipe na produção depois do `criar-admin` da instalação.
