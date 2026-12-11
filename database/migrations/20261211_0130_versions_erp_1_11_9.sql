-- ADR 0822: ERP 1.11.9. Vistoria do primeiro condomínio na produção: endereço do Talk, QR do app no boleto e avisos.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.9','Vistoria do primeiro condomínio','Por que subiu: Pedido do Djalma (10/12): o endereço do Talk não salvava; vistoria geral antes do primeiro condomínio.

O que mudou:
- Configurações › Integrações: o endereço do Connect Talk salva colado como está no navegador (sem https:// ou com /login no fim); guarda só o começo, mesmo com o Talk desligado.
- Boleto impresso e links do app do morador feitos no ERP: o QR Code e o endereço vão para www.connectcondominios.com.br/app (iam para erp./app, que abria o login da equipe).
- Usuários do sistema: se o e-mail para criar a senha não sair, a tela avisa em vez de dizer que enviou.
- Faturas › Preparar fatura: atalho para cadastrar o primeiro tipo de fatura (a instalação nova vem sem nenhum).','archived',NULL,'2026-12-11 01:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.9', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-11 01:30:00') manual);
