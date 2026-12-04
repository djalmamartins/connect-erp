# 0756 — Extrato bancário do mês no fim da prestação de contas (ERP 1.9.15)

- Status: Aceito
- Data: 04/12/2026
- Origem: Djalma (04/12/2026): "na prestação de contas, no final dela devia ter o extrato bancário daquele mês".
  Escopo congelado: tratado como correção do documento de prestação de contas.
- Relacionadas: ADR 0314 (prestação de contas no modelo de outubro), ADR 0652 (A4 retrato), ADR 0749 (anexos na
  ordem documento → comprovante), importação OFX (AP-140), extrato pela API do banco (Inter), AP-056 (Extrato Conta).

## Contexto

O documento terminava no relatório de lançamentos com os comprovantes. O extrato do banco já entra no sistema pela
API do Inter ou pelo arquivo OFX (`erp_bank_statement_lines`), e o AP-056 mostra os movimentos lançados em cada conta.
Não há arquivo de extrato do banco em PDF guardado.

## Decisão

1. A última parte do documento é **"Extrato bancário de <período>"**, uma tabela por conta bancária do livro do mês:
   nome, banco, agência e conta; saldo anterior; data, histórico, crédito, débito e saldo corrido; saldo final.
2. **Fonte**: as linhas do extrato do banco importadas no mês (todas, inclusive as ignoradas na conciliação, porque
   estão no extrato). Sem nenhuma linha importada para a conta no mês, entram os movimentos lançados nela (mesma
   consulta do AP-056), com o aviso "Extrato do banco não importado para este mês".
3. O saldo corrido parte do saldo anterior do livro caixa. Se o saldo final pelo extrato do banco não bate com o saldo
   do livro, o documento mostra a diferença e pede para conferir a conciliação.
4. Regra pura `AccountabilityDocument::statement()`; até 3.000 linhas no mês (todas as contas).

## Consequências

- A prestação sai completa com o extrato, sem passo a mais, para quem importa o extrato (Inter automático ou OFX).
- Não muda banco de dados nem coleta dado novo (LGPD): o extrato já estava no sistema.
- PENDENTE (se o Djalma quiser): anexar o PDF oficial do extrato emitido pelo banco, além da tabela.
