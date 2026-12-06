# 0766 — Colunas dos relatórios em PDF: tudo à esquerda, dinheiro à direita com R$

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.27
- Relacionadas: 0314 (PDF e Excel das listas), 0383 (PDF em lotes), 0635 (base única de relatório, ?imprimir=1),
  0652 (prestação de contas em A4), 0754 (papel timbrado padrão)

## Contexto

Em 06/12/2026 o Djalma pediu: "em todos os relatórios, alinha tudo sempre à esquerda, a não ser quando for dinheiro;
quando for valores, à direita e coloca o R$", e logo depois "sendo só específico nos PDF". Também pediu para conferir
os alinhamentos em geral, "porque está ficando estranho na hora de visualizar".

CONFIRMADO no código antes da mudança:
- O PDF das listas e relatórios (`ListDocument::html`) alinhava à direita **qualquer** coluna de números (unidade
  "101", quantidade, dias, percentual, fração ideal) e mostrava o dinheiro sem R$ e sem ponto de milhar ("1234,56").
- O Livro caixa em PDF mostrava entradas, saídas e saldo do movimento sem R$; a Prestação de contas em PDF mostrava
  todos os valores sem R$ e com "(R$)" em alguns cabeçalhos.
- A folha de impressão (`?imprimir=1`) herdava o `.is-num` da tela (números à direita).
- PDF com 12 ou 13 colunas (Gastos por fornecedor, Acordos) passava da largura da folha e cortava as últimas colunas
  e o CNPJ do cabeçalho.

## Decisão

1. **Regra única** em `Source\Support\Erp\ReportMoney`: `brl()` ("R$ 1.234,56", negativo "−R$ 10,50"), detecção da
   coluna de dinheiro na tabela do CSV (`columns()`: todas as células preenchidas no formato 1234,56, ou inteiros
   quando o cabeçalho diz "(centavos)"; cabeçalho de %, fração, consumo, leitura, área ou índice nunca é dinheiro).
   `ReportScreens::brl` passa a usar a mesma função.
2. **PDF dos relatórios** (`ListDocument`): só a coluna de dinheiro vai à direita (`is-money`), com R$; o cabeçalho
   segue a coluna; "(centavos)" sai do título porque o valor já está em reais. O resto fica à esquerda.
   Tabela larga diminui a letra (`dense` de 10 a 12 colunas, `dense2` acima) para caber na folha deitada.
3. **Livro caixa e Prestação de contas em PDF**: todos os valores com R$ pela mesma função; "Lançamentos"
   (quantidade) à esquerda; os totais deixam de ter recuo próprio e alinham com a coluna.
4. **Folha de impressão** (`?imprimir=1`): o CSS da `.erp-report-sheet` põe tudo à esquerda; o `erp.js` marca com
   `is-money` as células que começam com "R$" e o cabeçalho e o "—" das colunas só de dinheiro.
5. **Telas, CSV e Excel não mudam** (pedido "só nos PDF"); o CSV e o Excel continuam com o número puro para somar.
   Na exportação de Pagamentos, as colunas Correção, Multa, Juros e Total do cálculo ganharam "(centavos)" no título,
   como Principal, porque são centavos inteiros.

**Regra para relatório novo:** dinheiro no PDF sai por `ReportMoney::brl()` (ou, na tabela do CSV, no formato
1234,56 com cabeçalho que não seja de %/medida) e nunca com `number_format` solto; nenhuma outra coluna vai à direita.

## Consequências

- Conferido gerando os PDFs (Inadimplentes, Acordos, Gastos por fornecedor, Rateio, Consumo, Livro razão, Pagamentos,
  Unidades, Configurações de cobrança, Livro caixa e Prestação de contas) com dados fictícios de BH e olhando cada folha.
- Risco: uma coluna de número com duas casas que não seja dinheiro e cujo título não tenha %, fração, consumo,
  leitura, área ou índice sairia como dinheiro; hoje nenhuma exportação tem esse caso.
- Lacuna: a folha `?imprimir=1` depende do JavaScript (sempre ativo na impressão pelo navegador).
