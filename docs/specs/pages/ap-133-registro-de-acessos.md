# AP-133 — Registro de Acessos

- **Domínio:** portaria
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/portaria/visita/regi`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0042, 0230, 0696 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: registrar as entradas e saídas na portaria: visitantes, prestadores, entregadores e moradores.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Unidade (opcional), Pessoa (obrigatória, até 160), Documento (CPF ou RG, opcional), Tipo
  (Visitante, Prestador, Entregador ou Morador), Placa, Entrada (data e hora obrigatórias), Saída (hora, no mesmo dia),
  Portaria e Visita prevista (opcionais, do mesmo condomínio) e Observações.
- Situação: Registrado ou Cancelado. Lista: Unidade, Pessoa, Tipo (com filtro), Entrada e Hora; a busca procura
  pessoa, documento e placa.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0525_gatehouse.sql` (ADR 0042), com API REST gerada pelo motor: `GET/POST /api/v1/access-logs` e
`GET/PUT/PATCH/DELETE /api/v1/access-logs/{id}`.
- Movimento da portaria (ADR 0230): `GET /api/v1/reports/gatehouse-traffic`, com as contagens por tipo e período.
- App Portaria (ADR 0696): o tablet da portaria, ativado na tela App da portaria e usado pelo porteiro com PIN, grava a entrada e a saída nesta mesma tabela, com a origem "App Portaria" e o porteiro na auditoria.

## Permissões e segurança
FEITO: `erp.access_logs.view` para ver e `erp.access_logs.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. LGPD (ADR 0696): do visitante, só nome, unidade e horário são necessários; documento e placa são opcionais, sem foto. Entradas com mais de 1 ano ficam sem nome, documento, placa e observação (`tools/gatehouse-retention.php`, no cron diário). O movimento da portaria não devolve nome nem documento. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. Sem permissão ou sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do
navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php`, `GatehouseTrafficTest.php` e `GatehouseAppTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Integração com catraca e interfone fica para depois (ADR 0042).
- Verificação manual no Mac.
