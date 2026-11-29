# AP-121 — Configurações

- **Domínio:** operacional
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/app/agenda/mudanca/c`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0051 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: guardar as regras de mudança de cada condomínio: dias permitidos, horário, antecedência mínima e taxa.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Dias permitidos (obrigatório, até 80, ex.: segunda a sábado), Horário (até 80, ex.: 8h às
  17h), Antecedência mínima em dias (0 a 365), Taxa e Observações.
- Uma configuração por condomínio. Lista: Dias permitidos, Horário, Antecedência e Taxa.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0530_operational_registries.sql`, com API REST gerada pelo motor:
`GET/POST /api/v1/move-settings` e `GET/PUT/PATCH/DELETE /api/v1/move-settings/{id}`.
- Usa a mesma permissão dos agendamentos de mudança (AP-120).

## Permissões e segurança
FEITO: `erp.moves.view` para ver e `erp.moves.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. Sem permissão ou sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do
navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- A configuração é só informativa: o agendamento (AP-120) ainda não confere a antecedência nem cobra a taxa
  (ADR 0051, consequências).
- Verificação manual no Mac.
