-- ADR 0832: ERP 1.12.0. Enquetes dos grupos do WhatsApp (Connect Talk) guardadas como prova da assembleia.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.12.0','Enquetes do WhatsApp na assembleia','Por que subiu: Pedido do Djalma (11/12): a enquete feita no grupo do WhatsApp pelo Connect Talk precisa ficar registrada no ERP, ligada à assembleia, para guardar os votos em caso de necessidade.

O que mudou:
- Card Enquetes do WhatsApp na Assembleia Virtual e no Parecer, com o placar e o histórico de cada voto.
- Os votos ficam como prova e não entram na apuração oficial da assembleia.
- O token do Talk ganhou a permissão "Guardar as enquetes dos grupos do WhatsApp e os votos como prova".','archived',NULL,'2026-12-11 23:01:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.12.0', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-11 23:01:00') manual);
