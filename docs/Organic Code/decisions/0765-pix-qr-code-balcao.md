# 0765 — Pix com QR Code no balcão e no boleto impresso

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.26
- Relacionadas: 0156 (Banco Inter, boleto com Pix), 0320 (carta de cobrança), 0029 (QR gerado no servidor)

## Contexto

Em 06/12 o Djalma pediu, em Cobrança > Boletos, um botão Pix que abra o QR Code para a pessoa pagar no escritório,
e o QR Code do Pix no boleto. A conferência mostrou:

- CONFIRMADO no código: o Inter devolve `pix.pixCopiaECola` na consulta e o ERP grava em `erp_bank_charges.pix_copy_paste`;
  a carta de cobrança já desenhava o QR quando esse campo existia.
- CONFIRMADO no código: o botão da lista só **copiava** o código (ícone sem texto), não mostrava QR Code.
- CONFIRMADO no código: o banco "Teste interno" (sandbox) não gerava Pix, então os boletos de teste saíam sem botão
  e sem QR no boleto impresso.
- INFERIDO: no Safari os ícones só de imagem da coluna Ações encolhiam até sumir (corrigido na thread dos ícones),
  o que também escondia os botões Pix e Simular pagamento.

## Decisão

1. Rota `GET /api/v1/bank-charges/{id}/pix` (erp.bank_charges.view, escopo por condomínio): devolve o copia e cola,
   valor, vencimento, pagador, unidade e o QR Code em SVG desenhado no servidor (`Source\Support\QrCode`,
   BaconQrCode). Só boleto **Registrado**; sem Pix ou fora dessa situação = 409. Leitura auditada.
2. Na lista de boletos, o botão **Pix** (ícone com a palavra Pix) abre a janela "Pagar com Pix" com o QR grande,
   o código e o botão "Copiar o código Pix".
3. `BankCharges::pixOf()` é a fonte única do Pix: o código do banco; no sandbox interno, um Pix de teste
   `SANDBOX-PIX TESTE-NAO-PAGAVEL …` (não segue o padrão EMV, nenhum app de banco paga). A lista, a janela e a carta
   de cobrança impressa usam essa função; boletos antigos do sandbox ganham o Pix de teste sem migration de dados.
4. A janela avisa quando o Pix é de teste.

## Consequências

- Boletos reais (Inter, Sicoob) mostram o Pix que o banco devolveu, sem alteração no cadastro.
- Nenhum dado sai para serviço externo de QR.
- Se o banco não devolver Pix, não há botão; "Consultar no banco" atualiza o código.
