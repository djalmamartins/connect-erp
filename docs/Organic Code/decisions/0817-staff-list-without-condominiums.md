# ADR 0817 — Usuários do sistema na instalação nova, sem condomínio (ERP 1.11.5)

- Status: Aceito
- Data: 10/12/2026
- Relacionados: ADR 0691 (gestão da equipe pelo ERP), ADR 0812 (instalação do zero)

## Contexto

A produção começou com o banco do zero (só o Administrador global, id 1, e nenhum condomínio). Em ERP › Configurações ›
Acesso › Usuários do sistema a lista vinha vazia, nem a conta do próprio Djalma aparecia, e Nova conta da equipe recusava
com "Marque pelo menos um condomínio".

Causa: `ErpAccess::users` saía cedo quando o escopo não tinha condomínio (`ids === []`), antes do trecho que lista a
equipe sem condomínio para quem acessa todos. `StaffAccounts::create` exigia ao menos um condomínio para todo papel menos
o Administrador global.

## Decisão

- `users` não sai mais cedo: sem condomínio, pula só a consulta por condomínio e segue para a equipe sem condomínio
  (só para quem tem acesso global e sem filtro de condomínio, como antes).
- `create` aceita a conta sem condomínio quando quem cria tem acesso global e não existe nenhum condomínio ativo. Com
  pelo menos um condomínio cadastrado, a regra antiga volta a valer.
- A conta sem condomínio não vê dado de condomínio nenhum (o escopo continua por `condominium_id`).

## Consequências

- Teste `StaffAccountsTest::testFreshInstallWithoutCondominiumsListsAndCreatesStaff`.
- Conta criada no Studio só aparece se tiver papel da equipe do ERP (Administrador global, Gerente, Auxiliar
  administrativo, Financeiro, Operador ou Atendente).
