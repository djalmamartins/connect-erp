# ADR 0819 — Enviar boas-vindas na equipe, também para outro Admin global (ERP 1.11.7)

- Status: Aceito
- Data: 10/12/2026
- Relacionados: ADR 0710 (boas-vindas por e-mail ou WhatsApp), ADR 0818 (ficha só leitura)

## Contexto

Djalma (10/12): "na equipe poderia ter enviar boas vindas". O ERP já mandava o e-mail de criar a senha ("Reenviar
boas-vindas" na lista, "Enviar link de senha" na ficha), mas só para quem a pessoa pode editar. Conta de outro
Administrador global (criada no Studio) ficava sem botão.

## Decisão

- `ErpAccess::canWelcome(actor, target, self, global)`: pode quem edita a pessoa, ou quem tem acesso global para qualquer
  papel da equipe (`StaffAccounts::ROLES`, inclui Administrador global). Nunca para si mesmo; Desenvolvedor fica fora.
- `passwordLink` e `whatsappLink` usam `assertWelcome` (visível + `canWelcome`); a rota continua exigindo
  `erp.users.manage`. Só gera o link de senha; dados e papel não mudam.
- Lista e ficha mostram **Enviar boas-vindas** e **Boas-vindas pelo WhatsApp**; "Enviar link de senha" passa a se chamar
  "Enviar boas-vindas".

## Consequências

- Teste `StaffAccountsTest::testGlobalAdminSendsWelcomeToAnotherGlobalAdmin`.
- `VERSION_ERP = "1.11.7"`, migration `20261210_2350`.
