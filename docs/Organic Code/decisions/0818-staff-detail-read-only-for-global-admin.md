# ADR 0818 — Ficha da equipe com os dados, só leitura, para o Admin global (ERP 1.11.6)

- Status: Aceito
- Data: 10/12/2026
- Relacionados: ADR 0691 (gestão da equipe pelo ERP), ADR 0817 (lista sem condomínio)

## Contexto

Na produção, o Djalma (Administrador global) criou no Studio uma conta completa (CPF, celular, papel). No ERP a ficha
mostrava só nome, sobrenome e e-mail mascarado: a tela escondia CPF, celular, nascimento e endereço de toda conta que
quem olha não pode editar, e o Administrador global é papel protegido (só o Desenvolvedor edita, `ErpAccess::canManage`).
O papel aparecia como "Papel atual fora da equipe", porque a lista de papéis oferecidos não inclui o do próprio nível.

## Decisão

- `StaffAccounts::detail` devolve `show_personal` (quem olha tem acesso global) e `role_name`.
- A ficha mostra os dados quando `editStaff` ou `show_personal`; os campos continuam desligados sem `editStaff`.
- Quem não tem acesso global (Gerente etc.) segue sem ver os dados de quem não edita.
- A regra de quem edita quem não muda.

## Consequências

- Teste `StaffAccountsTest::testGlobalAdminSeesDataOfProtectedAccount`.
- `VERSION_ERP = "1.11.6"`, migration `20261210_2330`.
