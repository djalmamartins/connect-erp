# 0764 — Nota fiscal do condomínio (NFS-e Nacional) com certificado A1 por condomínio

- Status: Aceito
- Data: 05/12/2026
- ERP: 1.9.25
- Relacionadas: 0402 (NFS-e dos honorários, etapa 1), 0728 (modo de teste no Studio), 0601 (e-mails do morador)

## Contexto

Em 14/11 o Djalma decidiu um motor só para a NFS-e, pela API do Ambiente Nacional (Sefin Nacional) com o
certificado A1 do próprio condomínio, a nota sai sozinha quando o boleto é pago e vai por e-mail para quem pagou.
Em 05/12 pediu para terminar e deixar pronto para teste, com uma parte em cada condomínio para enviar e trocar o
certificado (modelo: tela de certificado do Bling) e o tomador sendo o proprietário ou o inquilino já cadastrados.
Também pediu que o sistema avise quando as taxas chegarem aos 80% da receita.

CONFIRMADO (pesquisa de 05/12/2026):
- NT 009 v1.02 (23/10/2026) criou o código 99.05.01 e os grupos `IBSCBS/imovel` (cMun; gUnidImob com
  inscImobFisc opcional e cCIB **ou** endereço) e `IBSCBS/condominios` (dVencOrig, gCobranca com tpCobranca,
  vCobranca e gDetCobranca). A produção restrita usa o pacote de XSD de 24/11/2026.
- API: `POST https://sefin.producaorestrita.nfse.gov.br/SefinNacional/nfse` com `{"dpsXmlGZipB64"}` e mTLS do
  A1 (ICP-Brasil); 201 devolve chaveAcesso e nfseXmlGZipB64; erros com códigos E; 409 é repetida.
  A API do DANFSe está suspensa.
- Esclarecimento Receita/CGIBS de 27/11/2026: o condomínio **não é contribuinte** do IBS/CBS. Só emite nota se
  (a) optar pelo regime regular (aí todas as cobranças, inclusive as taxas) ou (b) se as taxas forem **menos de 80%**
  da receita (aí só as outras operações, como aluguel de antena e de espaço). Exatamente 80% não entra.

## Decisão

1. **Situação fiscal por condomínio** (`erp_nfse_profiles`): "Não obrigado" (padrão), "Taxas abaixo de 80%" e
   "Regime regular", com início (padrão 01/01/2027), momento (no pagamento ou manual), município IBGE, série,
   cIndOp, CST, cClassTrib e NBS. Códigos tributários vêm do contador; sem eles a nota fica "Falta dado".
2. **Conta dos 80%** (`NfseProfiles::revenueShare`): receitas pagas dos últimos 12 meses; receita com unidade conta
   como taxa. Abaixo de 80% = alerta (vermelho), de 80% a 85% = perto (amarelo). Cron diário
   `tools/nfse-condominios.php alertas` manda o sininho à equipe com erp.nfse.view no escopo (no máximo 1 a cada
   30 dias por condomínio e título), e também quando o certificado vence em 30 dias.
3. **Certificado A1** (`erp_nfse_certificates`): .pfx/.p12 até 64 KB com senha, conferido na hora (senha, validade,
   CNPJ igual ao do condomínio), guardado cifrado pelo cofre dos bancos (`BankVault`, AES-256-GCM, contexto por
   condomínio). A tela mostra validade, titular, CNPJ e emissor; pode trocar ou remover. **Não há exportar**: o
   certificado e a senha nunca saem do sistema (LGPD); o aviso pede que a equipe guarde a cópia original.
   Envio limitado a 10 por hora por usuário; tudo auditado.
4. **Motor** (`CondominiumNfse`, cron de hora `emitir 100`): só para "Regime regular". Boleto pago vira uma nota
   (`charge:ID`), lançamento de unidade pago sem boleto também (`entry:ID`). Tomador = quem pagou ou o responsável
   pela cobrança da unidade (inquilino/proprietário). Monta a DPS (`DpsXml`, grupos imovel com CIB ou endereço e
   condominios com as cobranças), assina (`XmlSignature`) e envia (`NationalNfseClient`). Até 6 tentativas.
   Nota autorizada guarda o XML (gzip) e manda o e-mail `nfse.issued` ao morador (7º tipo permitido no
   `ResidentEmailPolicy`, decisão do Djalma de 14/11).
5. **Ambiente**: produção restrita por padrão. A chave "Notas fiscais em produção" do Modo de teste (Studio) só pode
   ser ligada num servidor com `CONF_APP_ENV=production`; a chave geral `nfse.enabled` continua desligada por padrão.
6. Unidade ganhou "Inscrição do IPTU" (o CIB já existia). Tela CN-024 Condomínios › Nota fiscal e API
   `GET /api/v1/condominiums/{id}/nfse` e `POST /api/v1/nfse-documents/{id}/issue`.

## Lacunas (PENDENTE)

- Ordem exata das tags conforme o XSD de 24/11 ainda não conferida no envio real; a produção restrita dirá (E1235).
  A tela tem "Ver DPS" para conferir.
- Notas da situação "Taxas abaixo de 80%" (aluguel, antena, tomador de fora) não são automáticas: usar o Emissor
  Nacional por enquanto.
- Cancelamento de nota autorizada (evento e101101) e DANFSe em PDF ainda não existem.
- Teste real exige o e-CNPJ A1 do condomínio e os códigos do contador.
