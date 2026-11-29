# AP-122 — Disco Virtual

- **Domínio:** documentos
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/documento/disco-virt`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0047, 0049, 0098, 0160, 0174, 0274 a 0277, 0302, 0373, 0374 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Guardar os arquivos de cada condomínio (atas, contratos, plantas, notas fiscais, comprovantes e outros) num lugar privado,
com envio, busca, download, exclusão lógica e a opção de mostrar o arquivo no aplicativo do morador.

## Campos, controles, filtros, colunas e links
- Pastas (abas): Atas, Contratos, Plantas, Notas fiscais, Comprovantes, Documentos do condomínio e Outros (`VirtualDisk::FOLDERS`).
- Filtros: pasta (`?pasta=`) e busca por título (`?q=`), 50 por página; o condomínio vem da barra superior (ADR 0049).
- Envio: um arquivo por vez, título e pasta, com barra de progresso (XHR multipart com CSRF).
- Tipos aceitos, conferidos pelo conteúdo (finfo) e com extensão que combina: PDF, JPG, PNG, WebP, DOCX, XLSX, ODT, ODS, CSV, TXT e XML da NF-e (ADR 0174). Máximo de 20 MB.
- O mesmo arquivo (sha256) na mesma pasta do condomínio é recusado com 409.
- Ações por linha: baixar, mostrar/esconder no app do morador (ADR 0302) e excluir, com confirmação no modal do sistema.
- API REST: `GET/POST /api/v1/documents`, `GET /api/v1/documents/{id}`, `GET /api/v1/documents/{id}/download`, `POST /api/v1/documents/{id}/share` (`{shared: bool}`) e `DELETE /api/v1/documents/{id}`.
- Rotinas em lote, sem título, nome ou hash na resposta: inventário `GET /api/v1/reports/virtual-disk` (ADR 0274), cópias repetidas para a lixeira `POST /api/v1/documents/trash-duplicates` (ADR 0275), vínculos `GET /api/v1/reports/document-links` (ADR 0276) e volta da lixeira dos arquivos com vínculo `POST /api/v1/documents/restore-linked` (ADR 0277), as duas de escrita com prévia, motivo e tudo ou nada.

## Modelo de dados e dependências
- Tabela `erp_documents`: `condominium_id`, `folder`, `title`, `original_name`, `path`, `mime`, `size_bytes`, `sha256`, `uploaded_by`, `scan_status`, `scanned_at`, `shared_with_residents` e `deleted_at`.
- Arquivo em `storage/private/documents/{condomínio}/{ano}/{aleatório}.{ext}`, fora do Git e com `.htaccess` negando acesso direto (ADR 0047).
- Com `DOCUMENT_STORAGE=onedrive` o arquivo vai para o OneDrive da Connect pelo Microsoft Graph, com cópia local em `storage/cache/onedrive/documents`; se a configuração estiver incompleta, continua no disco local (ADR 0373 e 0374).
- Antivírus por `UploadScanPolicy`: `scan_status` é clean, infected, unscanned ou error; infectado é recusado com 422 no envio, e infectado ou com erro não é baixado (403, ADR 0098 e 0160).

## Permissões e segurança
- `erp.documents.view` para listar e baixar; `erp.documents.manage` para enviar, mostrar no app e excluir. O menu esconde a tela de quem não tem a permissão (ADR 0685).
- Escopo por condomínio no servidor: arquivo de outro condomínio responde 404.
- Download como anexo com `nosniff`, CSP `sandbox` e `no-store`; o caminho é conferido para não sair da pasta.
- O morador só vê arquivo marcado, do condomínio dele, não excluído e não bloqueado pelo antivírus (`GET /api/v1/resident/documents`).
- Envio, mudança de compartilhamento e exclusão ficam na auditoria; a exclusão é lógica e o arquivo continua no disco.

## UI e estados
- Abas das pastas, lista com título, tipo, tamanho, data e quem enviou, e paginação.
- Vazio por pasta com o botão de envio; erro de tipo, tamanho, duplicado ou vírus mostrado junto do formulário.
- Sem condomínio na barra superior, a tela pede para escolher um.

## Critérios de aceite
- [x] Envio, busca, download e exclusão por condomínio cobertos por `VirtualDiskTest` e `ErpVirtualDiskScreenTest`
- [x] Tipo pelo conteúdo, tamanho e antivírus cobertos por `UploadSecurityTest`, `UploadScannerTest` e `DocumentRescanTest`
- [x] Inventário, duplicados, vínculos, restauração e OneDrive cobertos por `VirtualDiskInventoryTest`, `VirtualDiskDeduplicationTest`, `VirtualDiskLinksTest`, `VirtualDiskRestoreTest` e `OneDriveDocumentStoreTest`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- Versões do mesmo arquivo e cota por condomínio (ADR 0047).
- Envio de vários arquivos de uma vez e prévia no navegador (ADR 0049).
- O antivírus vem desligado (`ERP_AV_MODE=off`); ligar na produção antes de abrir.
- O backup da produção precisa incluir `storage/private/documents` (ou o OneDrive, se for o armazenamento escolhido).
