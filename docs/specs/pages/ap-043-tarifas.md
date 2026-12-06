# AP-043 — Tarifas

- **Domínio:** leituras
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/leitura/tarifacao/li`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0045, 0258, 0259, 0642 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: cadastrar as faixas progressivas de preço por tipo de relógio, usadas no valor das leituras (AP-042).

## Campos, controles, filtros, colunas e links
FEITO (lista e formulário do motor de cadastros, condomínio da barra superior ou padrão da Connect):
- Campos: tipo, "de", "até" (vazio = sem limite), preço por m³ ou kWh e vigência.
- Explicação no topo da tela e na dica do campo "De" de que "10,001" continua a faixa "0 a 10" (ADR 0642).
- Reajuste em lote por percentual, com nova vigência, prévia e motivo (ADR 0259).
- FEITO (ADR 0787): faixa pronta no select (`band`: fixa, 0-5, 5-10, 10-15, 15-20, 20-30 ... 90-100, 100+, outra) que
  preenche De, Até e o nome; tarifa fixa cobrada todo mês, mesmo sem consumo, com as faixas somando por cima (Copasa).

## Modelo de dados e dependências
FEITO: cadastro `tariffs` em `Definitions.php` (escopo opcional: sem condomínio é o padrão da Connect; o
condomínio com faixas próprias vigentes usa só as dele).
- Conferência da cobertura numa data por tipo: origem, vigência, faixas, início em zero e buracos (ADR 0258).
- API: `GET/POST /api/v1/tariffs`, `GET/PUT/DELETE /api/v1/tariffs/{id}` (motor de cadastros), `POST /api/v1/tariffs/readjust`
  e `GET /api/v1/reports/tariff-coverage`.

## Permissões e segurança
FEITO: `erp.tariffs.view` para ver e `erp.tariffs.manage` para cadastrar e reajustar; escopo por condomínio (404 fora dele); tudo auditado; CSRF nas gravações. A tela some do menu
de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos (leituras de água e gás nos condomínios de teste, ADR 0640)
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/TariffCoverageTest.php`, `TariffReadjustmentTest.php` e os testes de integração de mesmo nome)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.
