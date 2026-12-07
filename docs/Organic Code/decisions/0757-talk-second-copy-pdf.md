# 0757 — PDF da 2ª via do boleto para o Connect Talk

- Status: Aceito
- Data: 04/12/2026
- Origem: Djalma pediu um botão no Talk para, durante o atendimento, buscar no ERP a 2ª via do boleto e mandar ao cliente (04/12/2026).
- Relacionadas: ADR 0386 (2ª via para o Talk, `GET /talk/charges`), ADR 0302 (PDF do boleto no aplicativo do morador), ADR 0308 (API do Talk).

## Contexto

O `GET /api/v1/talk/charges` já devolvia a linha digitável e o Pix copia e cola dos boletos em aberto do morador, e o Talk
mandava esse texto. Não havia como o Talk pegar o PDF do boleto, que é o que o morador costuma pedir.

## Decisão

- Nova rota `GET /api/v1/talk/charges/{id}/pdf?resident_id=&phone=` (escopo `charges.read`, mesmo limite de 60 por minuto).
- `TalkCharges::pdf()` refaz a conferência do `open()` (morador ativo, vínculo proprietário ou responsável financeiro,
  telefone do cadastro, escopo de condomínios do token) e só entrega o PDF se o boleto estiver na lista que o morador
  receberia agora (registrado, em aberto, vencido há no máximo 60 dias, entre os 3 primeiros). Qualquer dúvida = 404.
- O arquivo vem de `BankCharges::residentPdf()` com o condomínio e a unidade do morador, a mesma regra do aplicativo do
  morador; a auditoria registra `channel: talk`.
- Banco sem PDF (sandbox, ou banco que não fornece): o ERP gera a **carta de cobrança** (ADR 0317, `BillingLetter`), com
  a ficha do boleto, linha digitável, código de barras e QR do Pix. Pedido do Djalma no teste do lab em 07/12/2026
  ("precisa ir o boleto em pdf"). A lista ganha `pdf_available` = há linha digitável. Falha da carta = 409
  `pdf_unavailable`; falha do banco = 502.
- Sem tabela nova e sem migration; não muda o número de versão do ERP (entra na próxima).

- **Link sem login** (pedido do Djalma em 07/12/2026: "o link, a pessoa tem que entrar no app"): a lista ganha
  `download_url` = `/boleto/{boleto}.{morador}.{token}.{vence}.{assinatura}` (`TalkChargeLink`), HMAC com o segredo do
  ERP, válido por 7 dias e preso ao token de integração do Talk (revogado ou vencido derruba o link). No download o ERP
  refaz toda a conferência do `GET /talk/charges` com o telefone do cadastro: boleto pago ou fora da lista = 404 igual
  a link inválido. Rota pública `TalkBoletoPublic` com limite de 30 por 10 min por IP, sem cache, sem referrer,
  fora dos buscadores e com CSP sandbox.

## Consequências

- O Talk manda o texto e, quando `pdf_available`, o PDF como documento no WhatsApp.
- Teste em `TalkIntegrationTest::testSecondCopyPdfOnlyForAChargeInTheResidentsList`. Contrato em `docs/api/openapi.yaml`.
