# AP-035 — Boletos

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/boleto/li`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0035, 0038, 0156,
  0317, 0322, 0331, 0600 e 0685. O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO (só em ambiente de teste): emitir o boleto de uma conta a receber em aberto pelo adaptador do banco da conta,
consultar, cancelar e entregar a linha digitável, o Pix copia e cola, o PDF e a carta de cobrança (ADR 0035, 0038 e
0156). Nada emitido hoje é pagável.

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/finance/bank-charges.php`, condomínio da barra superior):
- Aviso fixo de que é ambiente de testes.
- Filtros por situação (`situacao`) e busca (`busca`), com paginação.
- Tabela: Nosso número, Vencimento, Valor, Situação, Linha digitável e Ações.
- Emitir: conta a receber válida e em aberto e conta bancária do condomínio.
- Consultar no banco e cancelar só em "aguardando banco" ou "registrado"; copiar a linha digitável ou o Pix; abrir o
  PDF do boleto; carta de cobrança para imprimir e enviar pelo Correio (ADR 0317).

## Modelo de dados e dependências
FEITO: `erp_bank_charges`, um título ativo por conta (`active_key`), nosso número sequencial por conta bancária sob
lock. O título é gravado `pending` antes da chamada ao banco e só vira `registered` com confirmação; sem resposta fica
pendente com o erro, verificável depois, sem reemitir.
- Adaptador por conta bancária (`erp_bank_accounts.adapter`): `sandbox` e Inter (só a URL do sandbox; produção é
  recusada até outro ADR). Cora desativada (ADR 0322). Credenciais cifradas no cofre (`BankVault`), entradas só pelo
  terminal.
- Pagador: responsável financeiro da unidade, senão proprietário, com CPF/CNPJ; dado faltando deixa o boleto
  "Recusado" sem chamar o banco. Multa e juros da regra de cobrança.
- Boleto único: o rateio da Nova Receita com o tipo da fatura entra no boleto da fatura (ADR 0331) e, ligado na regra,
  um boleto por responsável com várias unidades (ADR 0600).
- Pagamento pelo webhook (consulta o banco antes de mudar o estado) ou pelo retorno (AP-036); divergências vão para
  AP-038.
- API: `GET/POST /api/v1/bank-charges`, `GET /api/v1/bank-charges/{id}`, `POST /api/v1/bank-charges/{id}/refresh`,
  `POST /api/v1/bank-charges/{id}/cancel`, `GET /api/v1/bank-charges/{id}/pdf`, `GET /api/v1/bank-charges/{id}/letter`
  e `POST /api/v1/bank-charges/{id}/simulate-payment` (só no sandbox do Inter).

## Permissões e segurança
FEITO: `erp.bank_charges.view` para ver e `erp.bank_charges.manage` para emitir, consultar e cancelar; escopo por
condomínio (404 fora dele); auditado; CSRF no cabeçalho da API. A tela some do menu de quem não tem a permissão
(ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta no sandbox, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/BankingTest.php`,
  `InterBankAdapterTest.php`, `ErpBankingScreensTest.php` e `tests/legacy/Integration/BankChargeBundleTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- PENDENTE: homologação do Inter em produção, com aprovação explícita do Djalma antes de emitir qualquer título real.
- PENDENTE: Itaú e CNAB (remessa) depois do Inter; Sicoob só no sandbox.
