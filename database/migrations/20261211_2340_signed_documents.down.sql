-- Desfaz o ADR 0828. Os PDFs assinados ficam na pasta privada (storage/private/documents/assinados).
DELETE rp FROM `access_role_permissions` rp JOIN `access_permissions` p ON p.id = rp.permission_id WHERE p.slug = 'erp.signed_documents.manage';
DELETE FROM `access_permissions` WHERE `slug` = 'erp.signed_documents.manage';
DROP TABLE IF EXISTS `erp_signed_document_versions`;
DROP TABLE IF EXISTS `erp_signed_document_signers`;
DROP TABLE IF EXISTS `erp_signed_documents`;
