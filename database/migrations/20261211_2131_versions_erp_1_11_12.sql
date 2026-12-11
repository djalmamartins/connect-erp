-- ADR 0825: ERP 1.11.12. Avisos do boleto no aplicativo do morador (push) e primeiro aviso de atraso com 5 dias.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.12','Avisos do boleto no aplicativo','Por que subiu: Pedido do Djalma (11/12): o morador precisa saber do boleto pelo aplicativo, além do e-mail.

O que mudou:
- Boleto disponível: quando a Connect envia os boletos do mês, o morador recebe o aviso no aplicativo (sininho e notificação no celular), junto do e-mail.
- No dia do vencimento: e-mail e aviso no aplicativo "Seu boleto vence hoje".
- Em atraso: e-mail e aviso no aplicativo com 5, 15, 30, 45 e 60 dias (o primeiro era com 10 dias).
- Antes do vencimento não sai lembrete.
- O aviso no celular não mostra valor nem linha digitável; recebe o proprietário e o responsável financeiro, e o inquilino quando ele é o responsável pelo pagamento.
- O Meu Dia do Financeiro segue os mesmos marcos de atraso.','archived',NULL,'2026-12-11 18:31:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.12', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-11 18:31:00') manual);
