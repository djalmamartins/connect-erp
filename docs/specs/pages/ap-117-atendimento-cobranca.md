# AP-117 — Atendimento Cobrança

- **Domínio:** operacional
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/agenda/atendimento-c`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 13
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0066, 0076, 0080 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: atender as unidades em atraso: fila do dia, histórico de contatos, promessa de pagamento e próxima ação.

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/collections/desk.php`, condomínio da barra superior):
- Totais do dia e fila: Unidade, Em aberto, Último contato, Próxima ação e Ações, com os selos de promessa quebrada,
  próxima ação vencida e caso judicial. Ordem: promessa quebrada, próxima ação vencida, sem contato, maior atraso.
- "Atender" (`?unidade=ID#atender`) abre o histórico da unidade e o registro de contato: canal, contato, resultado,
  nota (obrigatórios), data e valor prometidos (só com "Promessa de pagamento", data obrigatória, até 90 dias) e
  próxima ação (até 180 dias).

## Modelo de dados e dependências
FEITO: contatos de cobrança guardam o valor vencido em aberto no momento; é histórico, não se edita nem se apaga.
Promessa quebrada (`Collections::promiseBroken`): o último contato prometeu, a data passou e a unidade segue em atraso.
- Depende da inadimplência (AP-033, ADR 0039) e mostra o caso judicial aberto (AP-039).
- API: `GET /api/v1/collection-desk`, `GET /api/v1/units/{id}/collection-contacts` e `POST /api/v1/collection-contacts`.

## Permissões e segurança
FEITO: `erp.collections.view` para ver e `erp.collections.manage` para registrar contato; a fila exige também `erp.agreements.view`; escopo por condomínio (404 fora dele); gravações auditadas, com
CSRF. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/ErpCollectionScreensTest.php` e
  `CollectionsTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.
