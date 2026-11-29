# AP-110 — Manutenções

- **Domínio:** operacional
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/agenda/manutencao/li`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 13
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0051, 0052, 0053, 0070, 0208, 0248, 0261 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: planejar as manutenções preventivas e corretivas do condomínio (serviço, fornecedor, data prevista e periodicidade), registrar a conclusão e gerar a próxima.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Serviço (obrigatório, até 160), Fornecedor (ativo, opcional), Data prevista (obrigatória),
  Periodicidade (Única, Mensal, Trimestral, Semestral ou Anual), Concluída em, Documento (laudo, nota) pelo Disco Virtual
  e Descrição (até 4000).
- Situação: Agendada, Em execução, Concluída ou Cancelada. Lista: Serviço, Fornecedor, Data prevista e Periodicidade, com
  filtro de periodicidade; a busca procura o serviço.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0530_operational_registries.sql`, com API REST gerada pelo motor:
`GET/POST /api/v1/maintenances` e `GET/PUT/PATCH/DELETE /api/v1/maintenances/{id}`.
- Próxima manutenção (ADR 0053): `POST /api/v1/maintenances/{id}/next` cria a próxima pela periodicidade, só de manutenção
  concluída e recorrente; uma manutenção gera no máximo uma próxima (`previous_id` único, migration
  `20261108_0531_operational_followups.sql`).
- Conclusão em lote (ADR 0208): `POST /api/v1/maintenances/complete` conclui várias com a data e, se pedido, agenda a
  próxima de cada uma, tudo ou nada, com prévia.
- Cumprimento do plano (ADR 0248): `GET /api/v1/reports/maintenance-compliance` por periodicidade num período (padrão os
  últimos 12 meses).
- Cancelamento em lote (ADR 0261): `POST /api/v1/maintenances/cancel-overdue` cancela as agendadas e esquecidas há mais de
  N dias (padrão 60), com motivo.

## Permissões e segurança
FEITO: `erp.maintenances.view` para ver e `erp.maintenances.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. O cumprimento do plano e o cancelamento em lote não mostram serviço, fornecedor, descrição nem documento. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. O anexo usa o seletor do Disco Virtual (ADR 0052). Na manutenção concluída e recorrente, o
card **Gerar próxima** cria a próxima e leva até ela; o servidor confere de novo a situação e se a próxima já existe
(ADR 0070). O painel operacional mostra as manutenções atrasadas e as da semana (ADR 0053). Sem permissão ou sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do
navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php`, `MaintenanceCompletionTest.php`, `MaintenanceComplianceTest.php` e `MaintenanceCancellationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- A conclusão em lote, o cumprimento do plano e o cancelamento em lote existem só na API; ainda não há botão na tela.
- Verificação manual no Mac.
