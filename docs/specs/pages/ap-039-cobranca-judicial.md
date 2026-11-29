# AP-039 — Cobrança Judicial

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/cobranca-`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0066, 0076, 0080,
  0250 e 0251. O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: acompanhar a cobrança judicial das unidades inadimplentes. É só acompanhamento: o ERP não envia nada a advogado
nem a tribunal e não cria encargo novo (ADR 0080).

## Campos, controles, filtros, colunas e links
FEITO (tela da Cobrança Judicial no ERP, condomínio da barra superior; ADR 0076):
- Aviso fixo de que a tela é só acompanhamento.
- Lista dos processos filtrada pela situação (padrão: não encerrados).
- Abrir processo: escolhe a unidade com conta vencida e sem processo aberto, as contas (com o total), o advogado do
  cadastro, o número do processo, a vara, a data e a nota.
- Detalhe: valor na abertura e ainda em aberto, as contas (paga, em aberto ou fora da cobrança) e o andamento.
- Registrar andamento: nota com data e só as mudanças de situação permitidas (em preparação, ajuizado, suspenso, acordo
  judicial, encerrado). Encerrar pede confirmação e motivo, porque é definitivo.
- Encerramento em lote dos processos com as contas todas quitadas, com prévia e motivo (ADR 0251).

## Modelo de dados e dependências
FEITO: `erp_legal_cases`, com as contas do processo e o valor de cada uma na abertura (`claimed_cents`, sem encargos).
As contas precisam estar vencidas, em aberto, fora de acordo e ser da mesma unidade e condomínio (ADR 0066).
- Depende da inadimplência e dos acordos (AP-033, ADR 0039) e do cadastro de advogados.
- API: `GET/POST /api/v1/legal-cases`, `GET /api/v1/legal-cases/{id}`, `POST /api/v1/legal-cases/{id}/events`,
  `POST /api/v1/legal-cases/close-settled` e o resumo da carteira `GET /api/v1/reports/legal-cases` (ADR 0250).

## Permissões e segurança
FEITO: `erp.collections.view` para ver e `erp.collections.manage` para abrir, registrar andamento e encerrar; abrir
exige também `erp.agreements.view`. Escopo por condomínio (404 fora dele); gravações auditadas, com CSRF.

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/ErpCollectionScreensTest.php`,
  `LegalCasePortfolioTest.php`, `LegalCaseSettlementTest.php` e os testes de integração de mesmo nome)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- PENDENTE (ADR 0076): anexos no processo, que podem vir do Disco Virtual.
