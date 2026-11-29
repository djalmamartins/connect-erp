# AP-036 — Arquivo de Retorno

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/retorno/p`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0035, 0038, 0156, 0640 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO (só em ambiente de teste): importar o arquivo de retorno do banco e dar baixa automática só no que confere; o resto vai para a fila de revisão (AP-038).

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/finance/bank-return-import.php`, condomínio da barra superior):
- Escolha da conta bancária e do arquivo; o navegador lê o arquivo como texto (até 2 MB) e envia em JSON.
- Resultado: resumo do arquivo e cada ocorrência (aplicada, repetida ou divergência).

## Modelo de dados e dependências
FEITO: `erp_bank_return_files` e `erp_bank_events`. O adaptador valida o arquivo inteiro (layout, campos, datas,
eventos repetidos, trailer e soma) antes de gravar; o mesmo arquivo (sha256 por conta) e o mesmo evento não são
processados duas vezes.
- Baixa automática só para pagamento de valor igual ao do título (`BankReturns::decide()`). Pago em atraso, até multa +
  juros da regra + R$ 1,00, também baixa: a diferença vira receita "Multa e juros por atraso" na conta 1.03 (ADR 0640).
- Vai para a fila (AP-038), nunca para baixa silenciosa: pagamento parcial ou a maior, repetido, título cancelado, conta
  já baixada à mão ou cancelada, competência do pagamento fechada e nosso número desconhecido.
- Hoje só o formato do sandbox (`SANDBOX-RETORNO;v1`); o Inter não tem arquivo de retorno e usa o webhook (ADR 0156).
- API: `POST /api/v1/bank-returns`.

## Permissões e segurança
FEITO: `erp.bank_charges.view` para ver e `erp.bank_charges.manage` para importar; escopo por condomínio (404 fora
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
- PENDENTE: leitura de CNAB 240/400 quando entrar o primeiro banco com arquivo de retorno (Itaú ou CNAB, depois do
  Inter).
