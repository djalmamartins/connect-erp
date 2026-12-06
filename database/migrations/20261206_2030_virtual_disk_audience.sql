-- ADR 0782: quem vê cada arquivo do Disco Virtual no app do morador e a pasta Prestação de contas.
-- visible_to: 'all' (todos os moradores) ou lista separada por vírgula de sindico, conselho, owner, tenant.
-- NULL = só a equipe. shared_with_residents continua e acompanha (1 quando há público).
ALTER TABLE `erp_documents`
  ADD COLUMN IF NOT EXISTS `visible_to` varchar(80) DEFAULT NULL COMMENT 'Quem vê no app do morador (ADR 0782): all ou sindico,conselho,owner,tenant; NULL = só a equipe' AFTER `shared_with_residents`,
  MODIFY COLUMN `folder` enum('atas','contratos','plantas','prestacao_contas','notas_fiscais','comprovantes','documentos','comunicados','outros') NOT NULL;

-- O que já estava com "Mostrar" passa a "Todos os moradores".
UPDATE `erp_documents` SET `visible_to` = 'all' WHERE `shared_with_residents` = 1 AND `visible_to` IS NULL;

-- Studio > Versões (ADR 0729): ERP 1.9.47 (a versão não passa da 1.9). Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.47','Quem vê cada arquivo no Disco Virtual','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Ao enviar um arquivo, você escolhe quem vê no app do morador: todos os moradores, síndico, conselho, proprietários ou inquilinos.
- A lista mostra quem vê cada arquivo, e o ícone do olho muda isso depois.
- Pastas em cartões com quantidade e tamanho; notas fiscais e comprovantes ficam em Prestação de contas.
- O envio abre numa janela e as ações da lista são ícones com o nome ao passar o mouse.','archived',NULL,'2026-12-06 20:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.47', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 20:30:00') manual);
