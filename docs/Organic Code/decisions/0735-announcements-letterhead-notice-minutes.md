# 0735 — Comunicado, edital e ata em papel timbrado

- Status: Aceito
- Data: 30/11/2026
- Origem: prints das telas "Novo/Alterar Comunicado" de outro sistema e um PDF de comunicado em papel timbrado da
  Connect, mandados pelo Djalma em 30/11 ("os comunicados poderia ser assim e a parte da ata também", "e assembleia").
  Ele aprovou a prévia ("Sim, tudo como na prévia") apesar do escopo congelado de 29/11. Os prints são referência de
  requisito; nada de código, texto ou visual foi copiado.

## Decisão

### Comunicado (AP-111)

1. **Anexos:** até 5 arquivos de até 10 MB cada (`AnnouncementAttachments`), guardados pelo Disco Virtual
   (`VirtualDisk::upload`: tipo pelo conteúdo, antivírus, pasta privada) na pasta nova `comunicados`, ligados por
   `erp_announcement_attachments`. O mesmo arquivo (SHA-256) na pasta é reaproveitado. Tirar o anexo é exclusão
   lógica; o arquivo fica no Disco Virtual. Arquivo bloqueado pelo antivírus aparece sem download.
2. **Para quem** (`audience_groups`): Proprietário, Inquilino, Morador, Síndico e conselho, Responsável financeiro.
   Nenhum ou todos marcados = todos veem (NULL). O morador vê pelo vínculo (`ResidentLinks.relationship`); o grupo
   do conselho vale para quem tem mandato em vigor em `erp_board_members`.
3. **Fica no app até** (`visible_until`): de hoje até 730 dias. No dia seguinte o comunicado some do app e do portal
   (continua no ERP, marcado "Saiu do app").
4. **Vários condomínios** (`condominium_ids`, até 50): um comunicado por condomínio, para todas as unidades, numa
   transação só com o mesmo `batch_key` (tudo ou nada). Escolher unidades com mais de um condomínio é recusado. Os
   anexos sobem para cada comunicado, e cada condomínio guarda a sua cópia.
5. **Editar** (`POST /api/v1/announcements/{id}`): título, texto, grupos, data de saída e "imprimir só os anexos".
   Não cria aviso novo. A data de publicação só muda enquanto agendado, e os eventos da fila andam com ela.
   Cancelado ou aviso de cobrança não se edita. Auditado com antes e depois.
6. **PDF em papel timbrado** (`LetterheadDocument`, A4 retrato): logo e dados da Connect (`ListDocument::issuer`),
   data, condomínio, título, texto do editor (limpo de novo pelo `RichText`), lista de anexos e rodapé com o site e
   a página. Os anexos PDF entram página por página (FPDI) e as imagens JPG/PNG numa página cada; planilha e texto
   ficam só na lista. PDF protegido ou quebrado fica só na lista. `print_attachments_only` gera só os anexos.
7. **Sem cópia por e-mail e sem Porteiro**: o morador recebe só os 5 e-mails do ADR 0601; o comunicado chega pelo
   app, pelo portal e pelo sininho. Porteiro não tem conta no ERP nem no app do morador (ADR 0696).

### Assembleia (AP-018)

8. **Edital no editor** (`notice_body`): no rascunho o cartão "Edital de convocação" traz o texto formal gerado por
   `Assemblies::noticeHtml` (saudação, tipo e modo, data e horas por extenso, segunda convocação, local ou link,
   pauta, procuração, cidade e data). A equipe ajusta e salva; ao convocar, o comunicado do edital leva esse texto.
   O PDF do edital usa a mesma folha timbrada.

### Ata

9. **Observações da ata** (`minutes_notes`): texto livre no editor, só com a assembleia encerrada, fora do SHA-256
   da ata gerada (que não muda). O PDF da ata traz o texto gerado, as observações, o SHA-256 e as linhas de
   assinatura "Presidente da mesa" e "Secretário(a)". A ata assinada é guardada em Disco Virtual > Atas.

### API, app e permissões

10. Rotas novas no `docs/api/openapi.yaml`: anexos, PDF e edição do comunicado; PDF e anexo do comunicado para o
    morador (`/resident/announcements/{id}/pdf` e `/attachments/{attachment}/file`); edital, PDF do edital,
    observações e PDF da ata. Mesmas permissões (`erp.announcements.*`, `erp.assemblies.*`), escopo por condomínio,
    CSRF no cabeçalho e auditoria (inclusive download e PDF).
11. App web e app do morador mostram o texto formatado, os anexos e "Ver em PDF".

## Banco

Migration `20261130_1300_announcements_letterhead` (e `.down`): colunas novas em `erp_announcements` e
`erp_assemblies`, a pasta `comunicados` em `erp_documents.folder` e a tabela `erp_announcement_attachments`.
Versões em `20261130_1301_versions_comunicados`: ERP 1.7.0, app web 1.6.0, app do morador 1.5.0.

## Testes

`tests/legacy/Unit/AnnouncementLetterheadTest.php` (grupos, data, lote, folha, PDF com imagem, edital e ata) e
`tests/legacy/Integration/AnnouncementLetterheadIntegrationTest.php` (lote tudo ou nada, grupos no portal, data de
saída, edição sem aviso novo, anexos no Disco Virtual e no PDF, morador fora do grupo, edital e observações).

## Riscos e lacunas

- O PDF do comunicado com muitos anexos grandes pode demorar; o limite é 5 × 10 MB.
- Os prints da Central de Ajuda precisam ser regerados no Mac (`bash tools/help/prints.sh --only comunicados-gerais`).
- Verificação visual pela pessoa no Mac.
