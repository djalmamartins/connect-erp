# 0827 — Recibo de prestação de serviço para quem não emite nota fiscal (ERP 1.11.21)

Data: 11/12/2026 · Situação: Aceito

## Contexto
Djalma (11/12/2026) lembrava de um recibo para o prestador de serviço que atende o condomínio e não emite nota fiscal
("fica mais barato para o condomínio, o pessoal prefere"). Procuramos no código, no histórico do Git, nos ADRs, nas
issues e na Central de Ajuda: esse recibo **nunca foi feito**. O que existia era o recibo do morador (AP-040, ADR 0057),
que vai do condomínio para quem paga a unidade, e o tipo de anexo "Recibo" da despesa (ADR 0174), que só guarda um
arquivo enviado. Ele autorizou fazer como proposto, como exceção ao escopo congelado.

## Decisão
1. **Onde:** na ficha da despesa salva (Contas a pagar, Lançamentos), cartão "Recibo do prestador", logo abaixo de
   "Notas e comprovantes". Receita não tem o cartão.
2. **Campos:** nome e CPF/CNPJ de quem prestou o serviço (sugeridos do fornecedor da despesa, editáveis, documento
   validado), serviço prestado (sugerido da descrição), data do pagamento (até hoje; sugerida do Pago em), forma de
   pagamento (Pix, transferência, dinheiro, cheque, boleto, outro) e cidade (sugerida do condomínio). O **valor é o da
   despesa**, sem digitar, para o recibo nunca divergir do lançamento.
3. **Documento:** PDF no papel timbrado padrão (`LetterheadDocument`, ADR 0754): condomínio pagador com CNPJ, valor em
   número e por extenso (`ServiceReceipts::amountInWords`, regra pura), serviço, data e forma de pagamento, cidade e data
   por extenso, linha de assinatura com nome e CPF/CNPJ do prestador e rodapé com número e código de verificação.
4. **Um recibo válido por despesa** (`erp_service_receipts.active_entry_id`, coluna gerada com chave única, e trava da
   despesa com `FOR UPDATE`). Cancelar exige motivo (5 a 255) e libera a despesa para outro. Emitido não muda: o nome e
   o CNPJ do condomínio ficam gravados na data.
5. **Verificação pública:** o código tem o formato dos documentos da unidade e é conferido na mesma página
   (`DocumentVerification`, uma consulta `UNION ALL` nas duas tabelas). A página mostra só "Recibo de prestação de
   serviço", a data e o condomínio; nunca nome, CPF ou valor. Cancelado recebe a mensagem genérica.
6. **Prestação de contas:** o PDF gerado é a folha para assinar. A **cópia assinada** entra pelo anexo "Recibo" já
   existente, que é o que vai para o livro caixa e a prestação de contas. Não anexamos o PDF sem assinatura sozinho, para
   não parecer comprovante sem a assinatura de quem recebeu.
7. **Permissões existentes:** `erp.entries.view` abre o PDF; `erp.entries.manage` emite e cancela. Escopo pelo
   condomínio da despesa (fora = 404). Emitir, cancelar e baixar o PDF vão para a auditoria.
8. **API REST:** `GET|POST /api/v1/entries/{id}/service-receipts`, `GET /api/v1/service-receipts/{id}`,
   `GET /api/v1/service-receipts/{id}/pdf`, `POST /api/v1/service-receipts/{id}/cancel` (OpenAPI atualizado).
9. **Migration:** `20261211_2200_service_receipts` (com down) cria `erp_service_receipts`.

## Consequências e cuidados
- Pagar pessoa física sem nota (autônomo) pode obrigar o condomínio a reter INSS (11%), recolher a parte patronal (20%),
  reter IRRF e ISS conforme o caso e informar no eSocial e na EFD-Reinf. O recibo não calcula retenções; o artigo da
  ajuda pede para confirmar com o contador. Se o Djalma quiser o RPA com retenções, é uma etapa nova (versão 2).
- Prints novos da Central de Ajuda para o cartão ficam para a próxima rodada do `tools/help/prints.sh` no Mac.
