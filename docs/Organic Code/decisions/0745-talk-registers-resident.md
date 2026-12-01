# 0745 — Cadastro de proprietário ou inquilino pelo Talk, em nome do atendente

- Status: aceita
- Data: 01/12/2026
- Pedido do Djalma: "se a pessoa se identificar, a gente precisa conseguir cadastrar ela no ERP pelo sistema". Decisão
  do mesmo dia: o ERP é a fonte de tudo; o Talk grava primeiro no ERP e guarda só uma cópia.

## Decisão
- `POST /talk/residents` (escopo novo `people.write`, fora dos escopos antigos) cadastra a pessoa em `erp_residents`.
- Quem cadastra é o atendente, identificado pela `session_key` do login do Talk (ADR 0744), não o usuário do token. Valem
  as permissões dele (`erp.access`, `erp.residents.view`, `erp.residents.manage`), o escopo de condomínio dele e o
  `RegistryService` da tela Proprietários e inquilinos (validações, CPF/CNPJ, duplicidade, unidade ativa, auditoria).
- Vínculos pelo Talk: proprietário, inquilino ou morador. Responsável financeiro continua só na tela do ERP.
- O telefone do WhatsApp entra marcado "É WhatsApp" (ADR 0710).
- A resposta tem o formato de `GET /talk/people`, para o Talk ligar o contato à pessoa na hora.

## Consequências
- O token do Talk precisa do escopo `people.write` marcado em Integrações (e `condominiums.read` para escolher o condomínio e a unidade).
- Testes: `TalkResidentRegisterTest`.
