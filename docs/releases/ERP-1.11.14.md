# Connect ERP 1.11.14

11/12/2026 (ADR 0827). Pedido do Djalma: gerar o recibo para o prestador de serviço que atende o condomínio e não emite nota fiscal assinar. Conferimos antes: esse recibo nunca tinha sido feito (o recibo que existia, em Financeiro › Recibos, é o do morador).

- Na despesa salva (Contas a pagar ou Lançamentos), o cartão **Recibo do prestador** pede nome e CPF/CNPJ de quem prestou o serviço (sugeridos do fornecedor), o serviço, a data e a forma de pagamento e a cidade.
- O valor é o da despesa. O PDF sai no papel timbrado com o valor por extenso, a linha de assinatura e o código de verificação, conferido na página pública de verificação de documentos (sem nome, CPF nem valor).
- Um recibo válido por despesa; cancelar pede o motivo e libera a despesa para outro.
- A cópia assinada entra em Notas e comprovantes, no tipo Recibo, e é ela que vai para o livro caixa e a prestação de contas.
- API: `/api/v1/entries/{id}/service-receipts` e `/api/v1/service-receipts/{id}` (pdf, cancel), no OpenAPI.

Migrations novas: `20261211_2200_service_receipts` e `20261211_2201_versions_erp_1_11_14` (com down).
