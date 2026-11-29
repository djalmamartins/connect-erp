# AP-118 — Seguros

- **Domínio:** operacional
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/agenda/seguro/listag`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 13
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0047, 0051, 0052, 0053, 0218, 0244 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: guardar as apólices de seguro do condomínio, com a vigência, o prêmio, a cobertura e a apólice em PDF, para não deixar o prédio sem seguro.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Corretora ou seguradora (fornecedor ativo, opcional), Seguradora (obrigatória, até 160),
  Apólice (obrigatória, até 60, não repete no condomínio), Início e Fim da vigência (obrigatórios, fim depois do início),
  Prêmio, Cobertura, Apólice (PDF) pelo Disco Virtual e Observações.
- Situação: Vigente ou Cancelada. Lista: Fornecedor, Seguradora, Apólice, Fim da vigência e Prêmio; a busca procura
  seguradora e apólice.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0530_operational_registries.sql`, com API REST gerada pelo motor:
`GET/POST /api/v1/insurances` e `GET/PUT/PATCH/DELETE /api/v1/insurances/{id}`.
- Cobertura numa data (ADR 0244): `GET /api/v1/reports/insurance-coverage` separa as apólices em vencidas, a renovar
  em até 30 dias, de 31 a 90 dias e em vigor por mais de 90 dias, com somas.
- Calendário de vencimentos (ADR 0218): `GET /api/v1/reports/obligation-calendar` junta o fim das apólices com contratos
  e mandatos, em janelas de 30, 60 ou 90 dias; os vencidos entram sempre.

## Permissões e segurança
FEITO: `erp.insurances.view` para ver e `erp.insurances.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. O anexo é conferido no servidor (arquivo do Disco Virtual do mesmo condomínio) e só é
baixado pela API do Disco Virtual, com permissão (ADR 0047 e 0052). Os relatórios acima não mostram seguradora, apólice nem documento. A tela
some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. O anexo usa o seletor do Disco Virtual: escolher um arquivo do condomínio ou enviar um novo no mesmo modal
(ADR 0052). O painel operacional conta os seguros vencidos e os que vencem em 30 dias (ADR 0053). Sem permissão ou sem banco a tela mostra a demonstração;
modais do sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php`,
  `InsuranceCoverageTest.php` e `ObligationCalendarTest.php`))
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- A cobertura e o calendário existem só na API; ainda não há botão na tela.
- "A renovar" e "Vencido" são calculados pela data nos relatórios e no painel, não são situações do cadastro.
- Verificação manual no Mac.
