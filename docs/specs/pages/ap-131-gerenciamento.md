# AP-131 — Gerenciamento

- **Domínio:** portaria
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/portaria/gerenciamen`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0042, 0294, 0295, 0696 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: cadastrar as portarias de cada condomínio: tipo, turnos e responsável.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Nome (obrigatório, até 80, ex.: Portaria principal), Tipo (Presencial, Remota ou Híbrida),
  Turnos (1 a 6), Responsável (até 160), Telefone e Observações.
- Lista: Nome, Tipo (com filtro), Turnos e Responsável; a busca procura nome e responsável.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0525_gatehouse.sql` (ADR 0042), com API REST gerada pelo motor: `GET/POST /api/v1/gatehouses` e
`GET/PUT/PATCH/DELETE /api/v1/gatehouses/{id}`.
- Portaria apontada por um acesso ou entrega ativa não pode ser excluída (ADR 0020).
- Situação das portarias (ADR 0294): `GET /api/v1/reports/gatehouses` com os tipos e os acessos dos últimos N dias.
- Inativação em lote das paradas (ADR 0295): `POST /api/v1/gatehouses/deactivate-idle`, sem acesso há mais de N dias
  (padrão 90), com motivo, tudo ou nada e prévia.
- O app da portaria (tablet e PIN do porteiro) é a tela própria App da portaria (CN-014, ADR 0696).

## Permissões e segurança
FEITO: `erp.gatehouses.view` para ver e `erp.gatehouses.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. Os relatórios não devolvem nome da portaria, responsável nem telefone. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. Sem permissão ou sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do
navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php`, `GatehouseOverviewTest.php` e `GatehouseDeactivationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Integração com controle de acesso físico (catraca, interfone) fica para depois (ADR 0042).
- O relatório e a inativação em lote existem só na API; ainda não há botão na tela.
- Verificação manual no Mac.
