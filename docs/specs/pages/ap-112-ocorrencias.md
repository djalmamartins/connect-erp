# AP-112 — Ocorrências

- **Domínio:** operacional
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/agenda/ocorrencia/li`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 13
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0034, 0051, 0070,
  0213, 0255, 0256, 0305, 0637 e 0685. O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: registrar as ocorrências do condomínio (barulho, vazamento, dano). REGRA (ADR 0305, pedido do Djalma em 14/11):
toda ocorrência nasce como chamado do Help Desk, para o atendimento ficar num lugar só; a situação da ocorrência segue o
chamado.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Unidade (opcional), Assunto (obrigatório, até 160), Prioridade (Baixa, Média ou Alta), Data
  (obrigatória), Foto ou documento pelo Disco Virtual e Descrição (obrigatória, até 4000).
- Situação: Aberta, Em andamento ou Resolvida. Lista: Unidade, Assunto, Prioridade e Data, com filtro de prioridade; a
  busca procura o assunto.
- No formulário de uma ocorrência gravada, o card "Chamado no Help Desk" mostra o protocolo e o link para a fila
  (ADR 0070).

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0530_operational_registries.sql`, com o chamado ligado (`ticket_id`, só leitura), e
API REST gerada pelo motor: `GET/POST /api/v1/occurrences` e `GET/PUT/PATCH/DELETE /api/v1/occurrences/{id}`.
- Ao criar (ERP, API ou app do morador), `Occurrences::openForNew` abre o chamado na mesma transação; sem chamado, sem
  ocorrência. Protocolo `OCO` + AAAAMMDD + sequência do dia (ADR 0637); as antigas migradas têm `OC` + número.
- A situação segue o chamado (`Occurrences::followTickets`): aberto = Aberta; em atendimento ou aguardando cliente = Em
  andamento; resolvido ou fechado = Resolvida. Trocar no formulário para algo diferente do chamado é recusado.
- Operacional › Chamados filtra só as ocorrências (`GET /api/v1/tickets?kind=occurrence`), com o selo "Ocorrência #id".
- App do morador: `GET/POST /api/v1/resident/occurrences` (com o protocolo) e `GET/POST /api/v1/resident/tickets`; só os
  chamados que o próprio morador pediu.
- Rotas anteriores à ADR 0305, mantidas por compatibilidade: `POST /api/v1/occurrences/sync-tickets` (ADR 0213),
  `POST /api/v1/occurrences/close-stale` (ADR 0255) e `GET /api/v1/reports/occurrence-aging` (ADR 0256).

## Permissões e segurança
FEITO: `erp.occurrences.view` para ver e `erp.occurrences.manage` para gravar; escopo por condomínio (404 fora dele);
gravações auditadas, com CSRF. O morador vê só a conversa pública do chamado, nunca nota interna. A idade das
ocorrências não devolve assunto, descrição, unidade, documento nem chamado. A tela some do menu de quem não tem a
permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário; o anexo usa o seletor do Disco Virtual (ADR 0052). Sem permissão ou sem banco a tela mostra a demonstração;
modais do sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php`,
  `OccurrenceTicketSyncTest.php`, `OccurrenceClosingTest.php` e `OccurrenceAgingTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Mudar o assunto ou a descrição da ocorrência depois de criada não vai para o chamado (ADR 0305, lacunas).
- Com a ADR 0305, os relatórios de ocorrências sem chamado (0255 e 0256) ficam vazios; continuam por compatibilidade.
- Verificação manual no Mac.
