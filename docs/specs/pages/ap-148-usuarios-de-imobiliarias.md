# AP-148 — Usuários de Imobiliárias

> **REINTERPRETAR (ADR-002):** Imobiliárias são parceiros externos com acesso limitado a condomínios específicos, não clientes da plataforma.

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/imobil`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0090, 0094, 0147, 0343, 0682, 0684 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Cadastrar as imobiliárias parceiras e ligar a elas as contas das pessoas que trabalham nelas, com acesso só de
leitura às unidades que cada imobiliária administra. Imobiliária é parceira externa, não cliente: o Connect ERP
continua com uma administradora só (ADR-002).

## Campos, controles, filtros, colunas e links
- Cadastro da imobiliária: nome, CNPJ válido e contato; ação para desativar.
- Lista das imobiliárias (até 500) com contatos mascarados, os usuários ligados e os condomínios concedidos dentro do escopo de quem consulta.
- Ações: cadastrar, desativar, vincular usuário, conceder condomínio, revogar condomínio e desvincular usuário.
- O seletor "Vincular usuário" já mostra só as contas que a API aceita (ADR 0147).
- API REST:
  - `GET/POST /api/v1/partner-agencies` e `POST /api/v1/partner-agencies/{id}/deactivate`;
  - `POST /api/v1/partner-agencies/{id}/users` (vincular) e `POST /api/v1/partner-users/{user}/unlink`;
  - `POST /api/v1/partner-users/{user}/condominiums` (conceder) e `POST /api/v1/partner-users/{user}/condominiums/revoke`;
  - `GET /api/v1/partner/view` (o que a própria imobiliária vê).

## Modelo de dados e dependências
- Tabelas `erp_partner_agencies` e `erp_partner_agency_users` (migration `20261108_0544`, com down).
- A unidade aponta para a imobiliária que a administra em `erp_units.partner_agency_id` (migration `20261116_0030`).
- O que a imobiliária vê (ADR 0684): só as unidades com `partner_agency_id` dela e os moradores delas, com e-mail, telefone e documento mascarados, mais a situação de pagamento por unidade (em dia ou em atraso, contas e valor vencidos, vencida desde, valor em aberto e último pagamento).
- Ela não vê descrição de conta, pagador, boleto, documentos nem os chamados do condomínio; vê só os chamados que ela mesma abriu (ADR 0343).
- A conta de imobiliária enxerga só a tela CN-012 "Unidades da imobiliária" (`/condominios/imobiliaria`), e o painel redireciona para ela.

## Permissões e segurança
- Tela: menu com `erp.access_admin.view` (Administrador global, Desenvolvedor e Gerente); ações com `erp.access_admin.manage` (Administrador global e Desenvolvedor). O menu esconde a tela de quem não tem a permissão (ADR 0685).
- Papel fixo Imobiliária (`erp_partner`, nível 1), só com `erp.access` e `erp.partner.view`. O serviço não recebe papel como parâmetro e nunca concede outro papel.
- Vincular aceita só conta sem nada além do papel Morador ou Imobiliária: papel da equipe, condomínio liberado ou exceção individual barram.
- Quem concede só concede condomínio do próprio escopo, e só a usuário parceiro.
- Desvincular tira o papel, todos os condomínios e o vínculo; desativar a imobiliária desvincula todos, conferindo tudo antes para não deixar pela metade (ADR 0094).
- Nenhuma das rotas com id dos cadastros responde 2xx para a imobiliária, mesmo no condomínio concedido (`ApiCrossCondominiumIntegrationTest`).
- Cadastro, vínculo, concessão, revogação e desvínculo vão para a auditoria.

## UI e estados
- Lista vazia com o botão para cadastrar a primeira imobiliária.
- Erro da API (CNPJ inválido, conta que não pode ser vinculada, condomínio fora do escopo) mostrado com a mensagem do serviço.
- Sem `erp.access_admin.manage`, a lista aparece sem os botões de ação.

## Critérios de aceite
- [x] Regras de vínculo, concessão e desvínculo cobertas por `AccessAdminTest` e `AccessAdminIntegrationTest`
- [x] Tela e listagem com teto e escopo cobertas por `AccessScreensIntegrationTest` e `QualityPassIntegrationTest`
- [x] Situação de pagamento da imobiliária coberta por `PartnerPaymentSummaryTest`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- `GET /api/v1/ticket-service-times` (tempos médios de atendimento por condomínio, só números) também exige apenas `erp.access`; ficou para a revisão das permissões com o Djalma (ADR 0343).
- Ligar cada unidade à imobiliária certa na implantação de cada condomínio.
