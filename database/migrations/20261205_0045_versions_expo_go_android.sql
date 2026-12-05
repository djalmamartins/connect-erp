-- ADR 0762: apps de celular abrem no Expo Go do Android sem a tela vermelha ExpoApplication (ERP 1.9.17; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.17','Apps no Expo Go do Android','Por que subiu: Correção: no Android, pelo Expo Go, os apps SAC, Morador e Meu Dia abriam com a tela vermelha "Cannot find native module ExpoApplication".

O que mudou:
- SAC, Morador e Meu Dia carregam as notificações só onde o celular tem o recurso; no Expo Go do Android abrem normal, sem push.
- No iPhone e no app instalado, push, lembretes e número no ícone continuam iguais.
- O teste automático do repositório barra novo import direto das notificações nos apps.','archived',NULL,'2026-12-05 00:45:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.17', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-05 00:45:00') manual);
