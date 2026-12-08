-- ADR 0763: apps de celular no Simulador do iPhone e no emulador do Android, no Mac (ERP 1.9.18; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.18','Apps no simulador do Mac','Por que subiu: Melhoria: os seis apps de celular agora abrem no Simulador do iPhone (e no emulador do Android) no próprio Mac, sem Expo Go.

O que mudou:
- Novo comando tools/apps/simulador.sh: abre um app com as alterações aparecendo na hora, ou instala os seis de uma vez.
- Face ID e GPS em Belo Horizonte já preparados no simulador.
- Não precisa de conta paga da Apple nem do Google; só o Xcode (grátis) e, para Android, o Android Studio.','archived',NULL,'2026-12-05 01:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.18', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-05 01:30:00') manual);
