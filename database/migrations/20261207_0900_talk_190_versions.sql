-- Talk 1.9.0 (primeira versão de produção no Raspberry Pi) e ERP 1.9.63, com as ADRs 0757, 0759, 0760 e 0761.
-- Só registra as versões em Studio > Versões. Idempotente; versões publicadas à mão no Studio não são alteradas.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.63','API do Talk 1.9.0','Por que subiu: Melhoria pedida pelo Djalma para a versão de produção do Talk.

O que mudou:
- Troca de ambiente a partir do Talk sem pedir o login de novo, pelo código de uso único (ADR 0759).
- O Talk cadastra proprietário ou inquilino em nome do atendente, com as mesmas regras da tela Proprietários e inquilinos (ADR 0760).
- Login na tela do Talk com o e-mail e a senha do ERP, com 2FA e limite de tentativas (ADR 0761).
- PDF da 2ª via do boleto pela API do Talk (ADR 0757).','archived',NULL,'2026-12-07 09:00:00'),
('talk','1.9.0','Versão de produção','Por que subiu: Primeira versão do Talk para o Raspberry Pi do escritório.

O que mudou:
- Entrar com o e-mail e a senha do ERP direto na tela do Talk, ou pelo botão Entrar pelo Connect ERP.
- Alternador Ambientes Connect igual ao do ERP e menu lateral escuro.
- Cadastrar no ERP o contato que se identificou no WhatsApp.
- Enviar 2ª via do boleto com o PDF no WhatsApp, sempre à vista na conversa.
- Abrir chamado mostra o motivo quando o ERP recusa.','archived',NULL,'2026-12-07 09:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.0', 'current', 'archived') WHERE product = 'talk' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'talk' AND created_by IS NOT NULL AND published_at > '2026-12-07 09:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.9.63', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-07 09:00:00') manual);
