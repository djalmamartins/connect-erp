-- Tira a ERP 1.11.2; a mais recente que sobrar volta a ser a atual. As linhas "Fundação" do catálogo antigo não voltam
-- (eram só a marca da instalação, sem versão real).
DELETE FROM movesos_versions WHERE created_by IS NULL AND product = 'erp' AND version = '1.11.2';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'erp';
