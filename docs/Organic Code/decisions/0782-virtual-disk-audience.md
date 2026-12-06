# 0782 — Disco Virtual: quem vê cada arquivo no app, pastas em cartões e envio em janela

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.46
- Relacionadas: 0047 e 0049 (Disco Virtual), 0302 (documentos no app do morador), 0683 (o que o inquilino vê),
  0686 (síndico e conselho), 0735 (grupos do comunicado), 0765 (ações só com ícone e dica pelo aria-label),
  0628 e 0708 (envio de arquivos padrão)

## Contexto

O Djalma (06/12/2026) reclamou que, ao subir um documento no Disco Virtual, a tela não diz para quem ele aparece.
Hoje havia só o botão **Mostrar/Esconder** (`shared_with_residents`): ou todos os moradores do condomínio viam,
ou ninguém. Ele pediu para escolher o público: síndico, conselho e moradores (todos), e depois também
**proprietário** e **inquilino** separados ("um orçamento o proprietário vê, o inquilino não precisa ver").

No mesmo pedido, ele pediu um redesenho da tela (com prints de outro sistema só como referência de ideia):
- a lista segue o condomínio da barra; em "Todos", cada arquivo mostra o condomínio;
- pastas Atas, Contratos, Plantas, Prestação de contas, Documentos do condomínio, Comunicados e Outros; notas e
  comprovantes não precisam de pasta própria ("vai ser prestação de conta");
- ações só com ícone, com o nome ao passar o mouse;
- o envio num botão que abre uma janela, em vez do painel ao lado que apertava a lista em tela pequena.

A prévia mostrava etiquetas ao digitar (componente do ADR 0775) e chavinhas. O Djalma pediu para tirar o campo de
digitar e deixar só as chavinhas.

CONFIRMADO (código): `erp_documents.folder` já tinha `notas_fiscais` e `comprovantes`, usadas pelos anexos dos
lançamentos (`EntryAttachments::FOLDER`) e pelo checklist de chegada (`OnboardingAttachments`). O cargo vem de
`erp_board_members.role` (sindico, subsindico, fiscal, consultivo, suplente), ligado ao morador por `resident_id`;
o vínculo com a unidade vem de `erp_residents.relationship` (owner, tenant, resident, financial).

## Decisão

1. Coluna `erp_documents.visible_to` (migration `20261206_2030_virtual_disk_audience`): `all` (todos os moradores)
   ou lista separada por vírgula de `sindico`, `conselho`, `owner`, `tenant`. NULL = só a equipe.
   `shared_with_residents` continua e acompanha (1 quando há público), para não mexer no checklist de chegada e na
   limpeza de cópias. O que já estava "Mostrar" vira `all` na migration; marcado sem `visible_to` também conta como
   todos (quem ainda grava só `shared_with_residents`).
2. Regra pura `VirtualDisk::visibleTo()`: **Todos os moradores** libera qualquer vínculo válido; **Proprietários** e
   **Inquilinos** pelo vínculo com a unidade; **Síndico** = síndico e subsíndico; **Conselho** = conselheiros fiscais,
   consultivos e suplentes; os dois pelo cadastro Síndico e conselho, ativos e com mandato em dia. Morador
   (familiar) e responsável financeiro só veem o que é de todos.
3. `ResidentPortal::documents()` e `documentFile()` passam o vínculo e os cargos da pessoa: a lista e o download
   (app web, app de celular pela API `/api/v1/resident/documents` e Talk) só trazem o que ela pode ver. Download de
   arquivo fora do público = 404, como arquivo de outro condomínio.
4. API da equipe: `POST /api/v1/documents/{id}/audience {visible_to: [...]}` (lista vazia = só a equipe), e
   `visible_to` no envio (`POST /documents`). `/share` continua: `true` = todos, `false` = só a equipe. Toda mudança
   é auditada com o antes e o depois.
5. Pasta nova `prestacao_contas`. A tela mostra **Prestação de contas** reunindo `prestacao_contas`, `notas_fiscais`
   e `comprovantes` (`VirtualDisk::SCREEN_FOLDERS` e `FOLDER_GROUPS`); as chaves antigas continuam válidas para os
   anexos dos lançamentos e para a API. No app do morador, nota e comprovante também aparecem em Prestação de contas.
6. Tela: cartões das pastas com quantidade e tamanho (`VirtualDisk::summary()`), total guardado no topo, lista na
   largura toda com a coluna **Quem vê no app** (etiquetas; "Só a equipe" quando ninguém vê) e o condomínio de cada
   arquivo. Ações só com ícone (baixar, quem vê, excluir), com `aria-label` que vira a dica (ADR 0765).
   **Enviar arquivo** e **Quem vê no app** abrem janelas com chavinhas (`.erp-switch`, caixa de marcar com
   `role="switch"`). "Todos os moradores" ligada desliga e trava as outras.

## Consequências

- Um orçamento pode ir só para síndico, conselho e proprietários; o inquilino não vê nem baixa.
- Sem nenhuma chavinha, o arquivo nasce só para a equipe (antes, nascia escondido do mesmo jeito).
- O conselheiro que sai do cargo (mandato vencido ou inativo) para de ver os arquivos do conselho na hora.
- Bundles `erp.min.css` e `erp.min.js` regenerados; ícone `folder` novo.
- Central de Ajuda: artigo `disco-virtual` reescrito, com o print novo `disco-virtual-quem-ve` (gerado no Mac) e a
  nota no artigo do app do morador.
- Testes: regra pura em `VirtualDiskTest::testAudienceRules`, tela em `ErpVirtualDiskScreenTest` e no
  `render-smoke`, e integração `ResidentAppIntegrationTest::testDocumentAudienceFollowsRelationshipAndBoard`
  (proprietário, inquilino, morador, conselheiro e mandato vencido).
- Pendente: grupo "Síndico e conselho" do comunicado (ADR 0735) continua um só; se o Djalma quiser, dá para usar
  a mesma separação lá.
