-- ADR 0782: quem vê cada arquivo do Disco Virtual no app do morador e a pasta Prestação de contas.
-- visible_to: 'all' (todos os moradores) ou lista separada por vírgula de sindico, conselho, owner, tenant.
-- NULL = só a equipe. shared_with_residents continua e acompanha (1 quando há público).
ALTER TABLE `erp_documents`
  ADD COLUMN IF NOT EXISTS `visible_to` varchar(80) DEFAULT NULL COMMENT 'Quem vê no app do morador (ADR 0782): all ou sindico,conselho,owner,tenant; NULL = só a equipe' AFTER `shared_with_residents`,
  MODIFY COLUMN `folder` enum('atas','contratos','plantas','prestacao_contas','notas_fiscais','comprovantes','documentos','comunicados','outros') NOT NULL;

-- O que já estava com "Mostrar" passa a "Todos os moradores".
UPDATE `erp_documents` SET `visible_to` = 'all' WHERE `shared_with_residents` = 1 AND `visible_to` IS NULL;
