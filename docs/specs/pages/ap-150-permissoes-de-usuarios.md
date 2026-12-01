# AP-150 — Permissões de Usuários

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/permis`
- **Situação da rota na auditoria:** PENDENTE
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0150, 0168, 0682, 0685 e 0691.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.
  Permissões já existiam no Organic Code: esta tela estende o módulo existente, não o recria.

## Objetivo funcional
Mostrar e ajustar o que cada papel pode fazer no ERP (matriz papel × permissão `erp.*`) e as exceções de uma
pessoa, que liberam ou bloqueiam uma permissão só para ela por cima do papel.

## Campos, controles, filtros, colunas e links
- Matriz: uma coluna por papel visível (nível até o de quem consulta, sem o Desenvolvedor) e uma linha por permissão `erp.*`, com uma caixa que grava na hora e volta ao valor anterior se a API recusar.
- A caixa fica travada quando quem consulta não acessa todos os condomínios ou o papel não é editável.
- Exceção por pessoa: escolher a pessoa (`?usuario=`, só da lista do escopo; id fora dela é ignorado) e, para cada permissão, Segue o papel, Liberar ou Bloquear, com o que vem do papel e o efetivo; bloquear sempre vence.
- Na exceção da pessoa entram também as entradas dos sistemas e as partes do Studio da ficha da AP-149 (ADR 0691); no papel, só `erp.*`.
- API REST:
  - `GET /api/v1/erp-permissions` (matriz) e `POST /api/v1/erp-permissions` com `{role, permission, allowed}`;
  - `GET /api/v1/erp-users/{id}/permissions` e `POST /api/v1/erp-users/{id}/permissions` com `{permission, effect}` (`allow`, `deny` ou `inherit`, que tira a exceção).

## Modelo de dados e dependências
- Usa as tabelas do Organic Code: `access_roles`, `access_permissions`, `access_role_permissions` e `access_user_overrides`.
- Serviço `ErpAccess` (`matrix`, permissão do papel e exceção da pessoa).
- Papéis da equipe definidos na ADR 0682 (Administrador global, Gerente, Auxiliar administrativo — ADR 0744 —, Financeiro, Operador e Atendente, mais Morador e Imobiliária).

## Permissões e segurança
- `erp.permissions.view` para ver (Administrador global, Desenvolvedor e Gerente) e `erp.permissions.manage` para mudar (Administrador global e Desenvolvedor). O menu esconde a tela de quem não tem a permissão (ADR 0685).
- Mudar a permissão de um papel exige acesso a todos os condomínios, porque o papel vale para todos.
- Só se mexe em papel de nível menor que o seu, nunca em `developer` nem `super_admin`, e nunca em si mesmo.
- Só permissões cadastradas; conceder exige que quem concede tenha a permissão (tirar não exige).
- `erp.condominiums.all` só pelo Desenvolvedor, porque muda o escopo.
- Pessoa fora do escopo responde 404; inválido, 422; sem poder, 403.
- Toda mudança vai para a auditoria e limpa o cache do `Access`.

## UI e estados
- Sem `erp.permissions.manage`, a matriz e as exceções aparecem só para consulta.
- Sem pessoa escolhida, a parte das exceções pede para escolher alguém da lista.

## Critérios de aceite
- [x] Regras da matriz e da exceção cobertas por `ErpAccessAdminTest`
- [x] Tela, modo só leitura e gravação só pela API cobertos por `ErpAdminScreensTest` e pelo `tests/erp/render-smoke.php`
- [x] Exceções da ficha da pessoa cobertas por `StaffAccountsTest`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- Revisar com o Djalma as permissões que só exigem `erp.access`. O `GET /api/v1/ticket-service-times` já recusa a imobiliária parceira (ADR 0731).
