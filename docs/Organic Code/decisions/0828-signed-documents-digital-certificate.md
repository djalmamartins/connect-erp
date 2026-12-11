# ADR 0828 — Atas, editais e certidões assinados com certificado digital, só pelo Administrador global (CN-032)

- Status: Aceito
- Data: 11/12/2026
- ERP: 1.12.3 (as versões de 1.11.12 a 1.12.2 foram de outras entregas do mesmo dia)
- Relacionadas: 0735 (comunicado, edital e ata em papel timbrado), 0754 (papel timbrado), 0764 (A1 do condomínio para a
  NFS-e), 0808/0811 (A1 da Connect para a NFS-e), 0780 (prazos da assembleia), 0826 (lista de presença), 0638 (CND
  nunca com débito), 0779 (Termo de nada consta e declaração do inquilino)

## Contexto

O Djalma (11/12/2026) pediu que ata, edital e tudo que leva a assinatura do síndico e da administradora seja gerado e
impresso só pelo Administrador global, já assinado com certificado digital: o da Connect, o do condomínio e algo que
represente o síndico. Pediu também que a lei fosse conferida. É exceção ao escopo congelado, pedida por ele, e ele
escolheu no cartão a opção "Connect e condomínio + link".

O que a lei diz (conferido em 11/12/2026):
- MP 2.200-2/2001, art. 10 §1º: documento assinado com certificado ICP-Brasil presume-se verdadeiro em relação a quem
  assinou (vale como assinatura de próprio punho, CC art. 219). Lei 14.063/2020: é a assinatura "qualificada".
- MP 2.200-2/2001, art. 6º, parágrafo único: a chave privada é gerada pelo titular e fica sob seu "exclusivo controle,
  uso e conhecimento". Por isso a Connect **não** guarda o e-CPF do síndico: ou ele assina (gov.br ou certificado
  próprio), ou a assinatura do condomínio (e-CNPJ, cujo responsável é o síndico) o representa.
- Código Civil arts. 1.347–1.355 e 1.354-A: não dizem quem assina a ata; vale a convenção (normalmente presidente e
  secretário da mesa). Por isso quem assina pelo link é escolhido em cada documento.
- Registro de Títulos e Documentos aceita documento nato-digital assinado com ICP-Brasil (Lei 14.382/2022 e Código de
  Normas do CNJ); o CNJ dispensa firma reconhecida em ata de condomínio. A assinatura pelo gov.br (avançada) é aceita
  por muitos cartórios, não por todos: confirmar com o cartório antes de registrar.

## Decisão

1. **Assinatura PAdES em PHP puro** (`Source\Services\Erp\Signature`): `PdfSigner` acrescenta ao PDF uma atualização
   incremental com o campo de assinatura e o CMS (`/SubFilter /ETSI.CAdES.detached`); `CadesSignature` monta o CMS
   CAdES-BES com `contentType`, `messageDigest` e `signingCertificateV2`, SHA-256 (RSA ou EC). Sem openssl da linha de
   comando e sem biblioteca nova (a Hostinger bloqueia exec/proc_open). Incremental: a Connect assina, depois o
   condomínio, depois quem tem o link, sem quebrar as anteriores. Lê só PDF com xref clássica (os que o sistema gera).
2. **Conferência** (`PdfSignatures`): para cada `/ByteRange`, confere o `messageDigest` e a assinatura com a chave do
   certificado; diz quem assinou, se é ICP-Brasil ou gov.br e se cobre o arquivo inteiro. Cadeia e revogação ficam com
   o validar.iti.gov.br, indicado na tela e no PDF. Validado também com o pyHanko (validador independente) durante o
   desenvolvimento.
3. **Certificados**: o A1 da Connect (`CompanyNfse::signingMaterial()`, Minha empresa › Certificado digital) e o A1 do
   condomínio (`NfseCertificates::material()`, Condomínios › Nota fiscal), cifrados no cofre (BankVault). Sem o A1 do
   condomínio, nada é gerado e a mensagem diz onde enviar.
4. **Tabelas** (migration `20261211_2230`): `erp_signed_documents` (ata ou edital de uma assembleia, situação),
   `erp_signed_document_signers` (Connect, condomínio e pessoas; o link guardado só como SHA-256, 30 dias) e
   `erp_signed_document_versions` (cada passo é um arquivo novo com SHA-256; nada é apagado nem regravado; o arquivo é
   conferido pelo SHA-256 ao ler). PDFs na pasta privada dos documentos (`assinados/{condomínio}/`), pelo DocumentStore.
5. **Acesso**: permissão nova `erp.signed_documents.manage` (Desenvolvedor e Administrador global) **e** acesso a todos
   os condomínios. Tela CN-032 (Comunicação › Documentos assinados), API `/api/v1/signed-documents` e, desde agora, o PDF
   da ata com linhas de assinatura (`/assemblies/{id}/minutes/pdf`) só para quem passa nessa regra. O PDF do edital
   continua para a equipe, porque é o comunicado publicado aos moradores.
6. **Link de quem assina** (`/assinar/{token}` no host do app, sem login): baixa o PDF atual, assina pelo gov.br
   (assinador.iti.br) ou com o próprio certificado e envia. O sistema exige que o arquivo comece exatamente com a versão
   atual, que todas as assinaturas fechem e que a última seja nova e cubra o arquivo inteiro. Compara o nome do
   certificado com o nome digitado e marca "Confira" na tela se não bater. Até 10 envios por hora por link. O link é
   mostrado uma vez só ao Administrador global (com o texto pronto para o WhatsApp); pode gerar link novo.
7. **Sem e-mail novo**: o link vai pelo WhatsApp ou como o Admin preferir (regra dos e-mails do morador, ADR 0601).
8. **Certidão de débitos e declaração do inquilino** (pedido do Djalma às 20:30 de 11/12: "O CND acho que precisa ser com
   certificado digital"): no documento já emitido da unidade (AP-123 e AP-125), o Administrador global toca em
   **Assinar digitalmente** e cai no formulário da CN-032 com o documento escolhido (`kind` `debt_certificate` ou
   `tenant_quittance`, `source_id` = id em `erp_unit_documents`). A folha é o mesmo texto da tela (Termo de nada consta,
   ADR 0779), com o código de verificação no rodapé. A emissão continua com a equipe; a assinatura é só do Admin global.
   A certidão nunca sai com débito (ADR 0638): a assinatura confere de novo, na hora, se a unidade tem conta vencida em
   aberto hoje e recusa (`DebtCertificateBlocked`, auditado); certidão cancelada ou que mostra débito também é recusada.
   O síndico em nome próprio é opcional: papel sugerido com o nome em branco não conta como pessoa (vale também na ata e
   no edital).

## Consequências

- A ata e o edital assinados valem como documento original digital; o cartório confere pelo validador do ITI.
- O certificado pessoal de ninguém passa pelo sistema.
- Limites: sem carimbo do tempo (PAdES-B-B, como as assinaturas do gov.br e do Adobe), sem a política de assinatura
  ICP-Brasil (AD-RB) no CMS e sem selo visual da assinatura (o quadro "Documento assinado digitalmente" é impresso na
  folha).
- Riscos: assinador que reescreve o PDF em vez de acrescentar (o envio é recusado com explicação); certificado A1
  vencido (mensagem diz onde enviar de novo).

## Testes

- `tests/legacy/Unit/PdfSignatureTest.php`: duas assinaturas seguidas válidas, byte mudado quebra tudo, pessoa assina
  por cima (EC, como gov.br), arquivo trocado/sem assinatura/editado depois recusado, nomes, pessoas, quadro no HTML.
- `tests/legacy/Integration/SignedDocumentsTest.php` (MariaDB): Admin global gera e a pessoa assina pelo link até
  fechar; operador sem acesso global não gera; sem A1 do condomínio nada é criado; link novo derruba o anterior;
  cancelar derruba os links; link vencido não abre; certidão nada consta sai assinada e, com conta vencida depois da
  emissão, é recusada; tipo trocado não acha o documento.
- `PdfSignatureTest`: folha da certidão e da declaração do inquilino no modelo da Connect, com nomes escapados; formulário
  aberto pelo documento da unidade; papel sem nome não conta.
