# AP-119 — Contratos

- **Domínio:** operacional
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/agenda/contrato/list`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0047, 0051, 0052, 0053, 0217, 0218, 0245, 0246 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: guardar os contratos do condomínio com fornecedores: objeto, vigência, valor mensal, reajuste e o contrato assinado, com renovação e encerramento em lote.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Fornecedor (ativo, obrigatório), Objeto (obrigatório, até 255), Início (obrigatório), Fim
  (depois do início; vazio = prazo indeterminado), Valor mensal (positivo), Reajuste (IPCA, IGP-M ou Sem reajuste),
  Contrato assinado pelo Disco Virtual e Observações.
- Situação: Vigente, Encerrado ou Cancelado. Lista: Fornecedor, Objeto, Fim e Valor mensal; a busca procura o objeto.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0530_operational_registries.sql`, com API REST gerada pelo motor:
`GET/POST /api/v1/contracts` e `GET/PUT/PATCH/DELETE /api/v1/contracts/{id}`.
- Renovação em lote (ADR 0217): `POST /api/v1/contracts/renew` soma meses ao fim e aplica o reajuste opcional, com
  motivo, tudo ou nada e prévia; o lançamento fixo que paga o contrato não muda (o reajuste dele é a ADR 0204).
- Encerramento em lote (ADR 0245): `POST /api/v1/contracts/close-ended` encerra os vigentes com o fim já passado.
- Carteira numa data (ADR 0246): `GET /api/v1/reports/contract-portfolio` com os contratos por faixa de fim, os de prazo
  indeterminado, os sem contrato assinado e os reajustes dos próximos 90 dias.
- Calendário de vencimentos (ADR 0218): o fim dos contratos entra em `GET /api/v1/reports/obligation-calendar`; contrato
  sem fim fica de fora.

## Permissões e segurança
FEITO: `erp.contracts.view` para ver e `erp.contracts.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. O anexo é conferido no servidor (arquivo do Disco Virtual do mesmo condomínio) e só é
baixado pela API do Disco Virtual, com permissão (ADR 0047 e 0052). Os relatórios acima não mostram objeto, fornecedor, documento nem observação. A tela
some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. O anexo usa o seletor do Disco Virtual: escolher um arquivo do condomínio ou enviar um novo no mesmo modal
(ADR 0052). O painel operacional conta os contratos vencidos e os que vencem em 30 dias (ADR 0053). Sem permissão ou sem banco a tela mostra a demonstração;
modais do sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php`,
  `ContractRenewalTest.php`, `ContractClosingTest.php`, `ContractPortfolioTest.php` e `ObligationCalendarTest.php`))
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- A renovação, o encerramento e a carteira existem só na API; ainda não há botão na tela.
- Verificação manual no Mac.
