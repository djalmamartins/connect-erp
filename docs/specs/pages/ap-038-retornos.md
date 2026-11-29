# AP-038 — Retornos

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/retorno/l`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0035, 0038, 0041, 0156 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO (só em ambiente de teste): ver os arquivos de retorno importados e revisar as ocorrências que não deram baixa automática (ADR 0035, 0038 e 0041).

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/finance/bank-divergences.php`, condomínio da barra superior):
- Arquivos importados: Arquivo, Conta bancária, Importado em, Ocorrências, Aplicadas e Total.
- Fila de revisão: Data, Condomínio, Nosso número, Ocorrência, Valor, Motivo, Conciliação e Ações.
- "Marcar como revisada" com nota de 5 a 255 caracteres. A correção em si é feita à mão no lançamento ou no boleto.

## Modelo de dados e dependências
FEITO: lê `erp_bank_return_files` e `erp_bank_events`. Entram na fila as ocorrências do retorno e do webhook que
não deram baixa (valor diferente, repetido, título cancelado, conta já baixada ou cancelada, competência fechada,
nosso número desconhecido e a baixa manual marcada no Inter, que só gera aviso).
- API: `GET /api/v1/bank-returns`, `GET /api/v1/bank-events/divergences` e `POST /api/v1/bank-events/{id}/resolve`.

## Permissões e segurança
FEITO: `erp.bank_charges.view` para ver e `erp.bank_charges.manage` para marcar como revisada; escopo por condomínio (404 fora
dele); auditado; CSRF no cabeçalho da API. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: aviso fixo de ambiente de testes; componentes do design system do ERP; sem permissão ou sem banco a tela mostra
a demonstração; modais do sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta no sandbox, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/BankingTest.php` e
  `ErpBankingScreensTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual e da homologação real do banco.
