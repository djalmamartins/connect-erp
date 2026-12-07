# AP-042 — Leituras

- **Domínio:** leituras
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/leitura/leitura/list`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0045, 0048, 0220, 0642, 0695 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: lançar a leitura de cada relógio no mês, calcular consumo e valor pelas tarifas e faturar como contas a receber (ADR 0045 e 0048).

## Campos, controles, filtros, colunas e links
FEITO (tela das leituras do mês, condomínio da barra superior):
- Filtros: competência (`?competencia=AAAA-MM`, padrão o mês atual) e tipo (`?tipo=agua|gas|energia`).
- Folha com uma linha por relógio ativo: leitura anterior e a do mês; lançar em lote com a data da leitura para todos,
  consumo mostrado ao digitar, leitura inválida ou menor que a anterior marcada antes de enviar; leitura já cobrada
  sem campo.
- Indicadores: relógios lidos, consumo, valor e cobradas; aviso das leituras sem tarifa vigente, com link para Tarifas.
- Faturar (só com um condomínio escolhido): conta de receita analítica e vencimento.
- FEITO (ADR 0787): no Faturar, "Boleto" com a fatura da competência (padrão; a conta vai no boleto da fatura da
  unidade, com o vencimento dela) ou "Boleto separado", e "Dividir a conta do prédio pelo consumo" (total da conta;
  cada unidade paga a parte do consumo, centavo pelo maior resto).
- Leitura pelo celular: app Connect Leituras, com o prédio pela localização e a foto do relógio guardada com a leitura
  (ADR 0695).

## Modelo de dados e dependências
FEITO: serviço `MeterReadings`, uma leitura por relógio e competência. Consumo = leitura − anterior; menor que a
anterior é recusada. Valor pelas faixas progressivas vigentes na data da leitura, com a vigência gravada; sem tarifa,
valor zero. A faixa que começa até 0,01 depois do fim da anterior continua a anterior (ADR 0642).
- Corrigir só sem cobrança e sem leitura posterior. Faturar é tudo ou nada, uma conta a receber por leitura com valor,
  pelo `RegistryService` (trava do fechamento); `entry_id` único barra cobrar duas vezes.
- Conferência do mês, só leitura: sem leitura, pico, queda, zero e fora de sequência (ADR 0220).
- API: `GET/POST /api/v1/meter-readings`, `POST /api/v1/meter-readings/bill`, `GET /api/v1/meter-readings/{id}/photo`,
  as rotas do app `/api/v1/meter-readings/app/*` e `GET /api/v1/reports/meter-reading-review`.

## Permissões e segurança
FEITO: `erp.meter_readings.view` para ver e `erp.meter_readings.manage` para lançar e faturar; escopo por condomínio (404 fora dele); tudo auditado; CSRF nas gravações. A tela some do menu
de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos (leituras de água e gás nos condomínios de teste, ADR 0640)
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/MeterReadingsTest.php`, `ErpMeterReadingsScreenTest.php`, `MeterReadingReviewTest.php`, `MeterReadingAppTest.php` e `tests/legacy/Integration/MeterReadingsIntegrationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.
