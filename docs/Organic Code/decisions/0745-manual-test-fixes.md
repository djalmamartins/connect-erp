# 0745 — Correções do teste do manual de produção (ERP 1.9.4)

- Status: Aceito
- Data: 01/12/2026
- Origem: manual de teste da versão de produção marcado pelo Djalma (01/12/2026) e os pedidos dele na mesma conversa
  ("botões de ação: pagar", botão de editar invisível para operador/financeiro, boletos com nome e unidade).
- Relacionadas: ADR 0682 (papéis simplificados, nível 2 da equipe), ADR 0706 (lançamentos fixos e contas da semana),
  ADR 0191 e 0192 (baixa e estorno em lote), ADR 0301 (link público da prestação de contas), ADR 0740 (alternador).

## Contexto

O teste com o manual (condomínio de teste, papéis Operador, Financeiro, Gerente e Admin global) achou erros de três
tipos: pessoas da equipe fora das listas, telas sem a ação esperada e números sem explicação. Com o escopo congelado,
só entram correções e o que faltava para o fluxo do manual funcionar.

## Decisão

1. **Quem é da equipe**: `Source\Support\TeamMembers::sql()` troca a régua `users.level >= 5` (que deixava de fora
   todo papel de nível 2 desde a ADR 0682) por "nível legado ou papel com `erp.access`". Usada no checklist de
   chegada, responsável financeiro, Meu Dia (equipe e alertas), Help Desk, SAC e vistoria. Morador e imobiliária
   continuam fora (não têm `erp.access`).
2. **Lançamento fixo**: ao gravar, `RecurringEntries::generateUpcoming()` gera na hora as mesmas competências da rotina
   diária (o mês e, a partir do dia 20, o seguinte). Assim a conta aparece logo em Contas a pagar e no Meu Dia.
3. **Dar baixa e estornar**: em Contas a pagar e a receber, ícone "Dar baixa" na linha (data do pagamento, conta
   bancária do lançamento, `POST /api/v1/entries/settle`); sem conta bancária abre a ficha em "Pago em". Na ficha da
   conta paga, cartão "Baixa" com "Estornar a baixa" (motivo obrigatório, `POST /api/v1/entries/unsettle`, mesmas
   travas). No Meu Dia, "Dar baixa" sem conta bancária abre a ficha direto no campo.
4. **Filtro de datas**: definição `date_filter` (vencimento de/até, `?de=` e `?ate=`, datas validadas por
   `RegistryService::isoDate`) em Lançamentos, Contas a pagar e Contas a receber.
5. **Boletos**: coluna "Quem paga" (nome e unidade), banco e número, linha digitável curta (inteira no título e no
   botão de copiar), ações em ícones com nome no hover e "Emitir de novo" no boleto cancelado ou recusado. No modal de
   emissão, a conta a receber mostra a unidade. O banco "Teste interno" não gera PDF nem Pix (é o motivo dos itens
   10.6 a 10.8 do manual).
6. **Encargos**: multa, juros e correção somados por unidade em Atendimento de cobrança, acordos e relatórios de
   inadimplência (tela e CSV), além do total com encargos.
7. **Rateio sem despesas**: o demonstrativo explica que não há despesas na competência e onde está o rateio da fatura.
8. **Prestação de contas**: a tela mostra o link público dos moradores do mês (ou que ainda não foi gerado), com o
   caminho para o livro caixa, onde ele é gerido.
9. **Contas bancárias**: saldo inicial na lista. **Listas**: coluna de ações fixa à direita em todas as tabelas, para o
   botão de editar não ficar cortado (só o fundo verde aparecia).

## Consequências

- ERP 1.9.4 (migration `20261201_2240_versions_manual_test_fixes`).
- Testes: `ManualTestFixesTest` (datas, competências, régua da equipe, filtro nas definições) e `CollectionReportsTest`
  atualizado para as novas colunas.
- Não muda: o valor continua obrigatório no lançamento fixo (é o valor previsto; a conta do mês pode ser ajustada).
