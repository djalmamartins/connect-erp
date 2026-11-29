-- Reverte 20261129_1700 (ADR 0712): o texto antigo do Studio volta para a página e sai o rascunho de cópia;
-- somem a versão aceita e o histórico dos textos. O site volta a mostrar o texto padrão do código só se o código
-- também voltar (sem a coluna, LegalPages usa o texto padrão).
UPDATE `pages` p JOIN `pages` b ON b.`uri` = CONCAT(p.`uri`, '-texto-antigo')
SET p.`content` = b.`content`
WHERE p.`uri` IN ('politica-de-privacidade', 'termos-de-uso');
DELETE FROM `pages` WHERE `uri` IN ('politica-de-privacidade-texto-antigo', 'termos-de-uso-texto-antigo') AND `status` = 'draft';
DROP TABLE IF EXISTS `legal_document_versions`;
ALTER TABLE `pages` DROP COLUMN IF EXISTS `legal_version`;
