-- ADR 0765: Pix com QR Code no balcão e no boleto impresso (ERP 1.9.26; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.26','Pix com QR Code nos boletos','Por que subiu: Melhoria: o Djalma pediu o botão Pix com QR Code para receber no escritório e o QR do Pix no boleto.

O que mudou:
- Cobrança > Boletos: botão Pix abre a janela Pagar com Pix, com o QR Code grande e o copia e cola.
- Boleto para imprimir (carta de cobrança) mostra o QR Code do Pix sempre que o boleto tem Pix.
- Boletos do Teste interno ganharam um Pix de teste (não pagável) para conferir o caminho no laboratório.','archived',NULL,'2026-12-06 14:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.26', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 14:00:00') manual);
