# 0749 — Conta e comprovante no lançamento e na prestação de contas (ERP 1.9.7)

- Status: Aceito
- Data: 04/12/2026
- Origem: Djalma no teste do manual (04/12/2026): "quando eu pagar a Copasa, eu vou ter que anexar a conta da Copasa,
  e aí tem que entrar a conta da Copasa e em seguida o comprovante de pagamento do banco". Escopo congelado: tratado
  como correção (a função existia, mas não aparecia ao lançar e não saía completa no PDF).
- Relacionadas: ADR 0174 (anexos dos lançamentos), ADR 0301 (link público), ADR 0323 (comprovantes em PDF juntados),
  ADR 0652 (prestação em retrato), ADR 0745 (Dar baixa na linha).

## Contexto

Os anexos de lançamento já existiam (`erp_entry_attachments`, tipos nota fiscal, conta ou fatura, comprovante, recibo
e outro), mas:

1. o cartão "Notas e comprovantes" só aparece na ficha de um lançamento **já salvo**: no "Nova conta a pagar" não
   havia onde pôr o arquivo, por isso o Djalma "não viu essa parte";
2. o Dar baixa da linha (ADR 0745) não aceitava o comprovante;
3. na prestação de contas em PDF, o PDF que o FPDI gratuito não lê (PDF 1.5+ com object streams, o formato da maior
   parte dos boletos, contas de consumo e comprovantes de banco) ficava só citado ("no pacote");
4. foto e PDF misturados podiam inverter a ordem: a foto ia dentro da folha da despesa e o PDF depois dela, então um
   comprovante em foto saía **antes** da conta em PDF;
5. o link público usava outra ordem (comprovante, conta, nota fiscal; pedido de 14/11).

## Decisão

1. **Lançamento novo** (Lançamentos, Contas a pagar e a receber, só para quem tem `erp.entries.manage`): grupo "Conta e
   comprovante" com tipo do documento (conta ou fatura, nota fiscal, recibo, outro), o arquivo do documento e o
   comprovante de pagamento, ambos opcionais. O formulário passa a `multipart/form-data`. Depois de salvar,
   `EntryAttachmentScreens::attachOnCreate()` anexa pelo mesmo `EntryAttachments::attach()` (Disco Virtual, antivírus,
   reaproveitamento por sha256, auditoria); com várias unidades (ADR 0313) usa `attachMany()`. Falha num anexo não
   desfaz o lançamento: volta como aviso e, com um lançamento só, abre a ficha em `#anexos`.
2. **Dar baixa na linha**: campo opcional "Comprovante de pagamento"; depois da baixa, envia para
   `POST /api/v1/entries/{id}/attachments` com `kind=comprovante` (API existente, CSRF e sessão). Falha no envio não
   desfaz a baixa: aviso para anexar na ficha.
3. **Uma ordem só**: `EntryAttachments::ORDER = nota fiscal, conta, comprovante, recibo, outro` vale na lista do
   lançamento, no livro caixa, na prestação de contas e no link público (`AccountabilityLinks::DOCUMENT_ORDER`).
   Links já publicados mantêm o JSON congelado; a ordem nova vale na próxima versão gerada.
4. **PDF legível**: `PdfAnnexPages::readablePdf()` usa o arquivo se o FPDI lê; senão faz uma cópia com `qpdf
   --object-streams=disable` ou, sem qpdf, Ghostscript `pdfwrite` 1.4 (`-dSAFER`), por `proc_open` com lista de
   argumentos (sem shell), 60 s no máximo, cópia em pasta temporária com nome por sha1. Sem ferramenta (ou com
   `proc_open` desligado) o anexo continua citado, como antes. O Docker do lab ganha `qpdf` e `ghostscript`.
5. **Ordem com foto e PDF**: `AccountabilityDocument::arrange()` (regra pura) põe a foto que vem depois de um PDF
   juntado como página A4 própria (JPEG pelo GD, inteira, centrada), para a sequência documento → comprovante valer
   sempre. Foto antes de qualquer PDF continua dentro da folha da despesa.

## Consequências

- O financeiro anexa a conta da Copasa e o comprovante do banco no mesmo lugar em que lança ou dá a baixa.
- Na hospedagem de produção (Hostinger Cloud Startup) é preciso conferir se `qpdf` ou `gs` existem (`which qpdf gs`
  pelo SSH). **PENDENTE**: sem eles, os PDFs modernos seguem só citados no PDF da prestação (continuam no pacote ZIP e
  no link).
- LGPD: nenhum dado novo é coletado; o arquivo segue a mesma guarda do Disco Virtual. As cópias temporárias ficam só
  no servidor.
- Riscos: Ghostscript lendo PDF de terceiros (mitigado: antivírus do upload, `-dSAFER`, tempo máximo, qpdf primeiro).
