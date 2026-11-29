# AP-120 — Agendamentos

- **Domínio:** operacional
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/app/agenda/mudanca/a`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0051, 0247 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: agendar as mudanças de entrada e saída das unidades por dia e período, sem duas mudanças no mesmo período do mesmo dia.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Unidade (obrigatória), Morador (obrigatório, até 160), Tipo (Entrada ou Saída), Data
  (obrigatória), Período (Manhã ou Tarde) e Observações.
- Um agendamento por período e dia em cada condomínio; o cancelado não conta. Situação: Agendada, Realizada ou Cancelada.
  Lista: Unidade, Morador, Tipo, Data e Período, com filtro de tipo; a busca procura o morador.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0530_operational_registries.sql`, com API REST gerada pelo motor:
`GET/POST /api/v1/moves` e `GET/PUT/PATCH/DELETE /api/v1/moves/{id}`.
- Baixa em lote (ADR 0247): `POST /api/v1/moves/settle-past` marca como Realizada (ou Cancelada, para quem não
  compareceu) os agendamentos com a data já passada, com motivo, tudo ou nada e prévia; a mudança de hoje fica de fora.
  Nenhum aviso é enviado ao morador.

## Permissões e segurança
FEITO: `erp.moves.view` para ver e `erp.moves.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. O nome do morador fica só no cadastro; a baixa em lote não devolve morador, unidade nem observação. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. Sem permissão ou sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do
navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php` e `MoveSettlementTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- A antecedência mínima e a taxa da configuração (AP-121) ainda não são conferidas no agendamento nem cobradas
  (ADR 0051, consequências).
- A baixa em lote existe só na API; ainda não há botão na tela.
- Verificação manual no Mac.
