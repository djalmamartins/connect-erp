# 0744 — Papel Auxiliar administrativo (Financeiro + Operador)

- Status: Aceito
- Data: 01/12/2026
- Origem: pedido do Djalma (01/12/2026): "preciso de um usuario que tenha a função do financeiro mais a do operador e
  seja Auxiliar administrativo".
- Relacionadas: ADR 0682 (papéis simplificados), ADR 0691 (equipe gerida no ERP, Studio pessoa a pessoa), ADR 0706
  (contas da semana no Meu Dia do Financeiro).

## Contexto

`access_user_roles` aceita mais de um papel por pessoa, mas a tela Configurações › Usuários do Sistema
(`StaffAccounts`) e várias leituras (`Access::role`, ficha da pessoa, e-mail de boas-vindas) trabalham com um papel
só. Com o escopo congelado para a produção, dar dois papéis à mesma conta mexeria nessas telas todas.

## Decisão

1. Novo papel `admin_assistant`, nome **Auxiliar administrativo**, nível 45 (entre Gerente 50 e Financeiro 40), na
   migration `20261201_1400_admin_assistant_role`. O Administrador global e o Gerente o oferecem na criação da conta.
2. As permissões do papel são a soma das do Financeiro e do Operador no momento da migration (SAC e Talk inclusos).
   O Studio continua pessoa a pessoa (ADR 0691); nada de usuários, permissões ou configurações.
3. Conta como equipe em todo lugar que lista os papéis da equipe: `StaffAccounts::ROLES`/`legacyLevel` (users.level
   2), o nível do Studio, os trabalhadores do ponto (`TimeClock::workers`) e as contas da semana no Meu Dia
   (`MyDayBills::ROLES`).
4. Para não ficar para trás: toda migration posterior que der ou tirar permissão de `financial` ou `operator` tem de
   incluir `admin_assistant` no mesmo comando. O `AdminAssistantRoleTest` (unit, roda no CI) falha se faltar.
5. A volta (`.down.sql`) só apaga o papel se ninguém estiver com ele.
6. ERP 1.9.3 (a versão não passa da 1.9, regra do Djalma em 01/12/2026), com linha em Studio › Versões
   (migration `20261201_1401_versions_admin_assistant`).

## Alternativa descartada

Vários papéis por pessoa na tela de usuários: mais flexível, mas muda a criação, a ficha, os relatórios e o e-mail de
boas-vindas, o que não cabe no escopo congelado.

## Testes

`AdminAssistantRoleTest` (unit), `StaffAccountsTest` (papel oferecido pelo Admin global, nível legado) e
`AdminAssistantRoleMigrationTest` (integração: soma exata das permissões, idempotência, sem Studio, volta).
