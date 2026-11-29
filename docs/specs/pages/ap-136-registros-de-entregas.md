# AP-136 — Registros de Entregas

- **Domínio:** portaria
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/portaria/corresponde`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0042, 0146, 0166 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: acompanhar as entregas da portaria (aguardando, retiradas e canceladas) e dar baixa na retirada sem abrir o
cadastro.

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/operational/deliveries.php`, condomínio da barra superior):
- Filtros: situação, período (até 366 dias) e unidade; período inválido aparece com aviso.
- Resumo: aguardando, retiradas, canceladas, média de dias até a retirada e a espera mais antiga.
- Lista das entregas com a baixa da retirada: nome de quem retirou (2 a 160 caracteres) e data (padrão hoje, entre a
  chegada e hoje).

## Modelo de dados e dependências
FEITO: sem tabela própria; lê `erp_deliveries` do cadastro de Entregas (AP-135) pelo `DeliveryLog`.
- API: `GET /api/v1/reports/deliveries` (até 5000 linhas, com `truncated`) e `POST /api/v1/delivery-pickups`, só para
  entrega aguardando (já retirada ou cancelada = 409; fora do escopo = 404). O UPDATE é condicional, o que evita baixa
  dupla.

## Permissões e segurança
FEITO: `erp.deliveries.view` para ver e `erp.deliveries.manage` para dar baixa; escopo por condomínio; CSRF no
cabeçalho. A auditoria registra a mudança de situação e a data, mas não o nome; foto e documento de quem retira não são
guardados. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela própria ligada à API (ADR 0146); sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/AccountabilityDeliveriesOpeningsTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.
