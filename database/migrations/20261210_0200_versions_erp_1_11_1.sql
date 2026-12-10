-- ADR 0811: ERP 1.11.1 (Djalma, 10/12: "sobe a versão 1.11.1, não tem problema, só arruma essa parte"). A nota fiscal
-- da Connect sai de Condomínios › Honorários e vai para Minha empresa, em quatro páginas.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.1','Nota fiscal da Connect em Minha empresa','Por que subiu: Pedido do Djalma (10/12) para separar a nota fiscal da Connect em páginas menores.

O que mudou:
- Minha empresa › Nota fiscal: todas as notas da Connect para os condomínios, 50 por página, com filtros por mês, situação e condomínio.
- Minha empresa › Emitir notas do mês: pede as que faltam e envia a fila de uma vez, ou uma por uma.
- Minha empresa › Certificado digital: o e-CNPJ A1 da Connect.
- Minha empresa › Dados fiscais: inscrição municipal, regime, códigos e a emissão sozinha todo mês.
- Condomínios › Honorários fica só com o contrato e mostra a situação da nota.','archived',NULL,'2026-12-10 02:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.1', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-10 02:00:00') manual);
