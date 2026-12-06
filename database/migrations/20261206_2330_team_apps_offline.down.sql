-- Reverte o ADR 0788 em Studio > Versões: tira a versão desta migration e a mais recente que sobrar volta a ser a atual.
DELETE FROM movesos_versions WHERE created_by IS NULL AND (product,version) IN (('leituras','1.3.0'));
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'leituras' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'leituras';
