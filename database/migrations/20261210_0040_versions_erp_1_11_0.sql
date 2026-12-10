-- ADR 0810: ERP 1.11.0 (Djalma, 09/12: "com as novas mudanças vamos lançar na 1.11.0"). Nota fiscal da administradora
-- (ADR 0808) e férias dos funcionários (ADR 0809). É a versão que vai para o servidor de produção.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.0','Nota fiscal da administradora e férias dos funcionários','Por que subiu: Versão que vai para o servidor de produção (decisão do Djalma, 09/12).

O que mudou:
- Condomínios › Honorários: nota fiscal da Connect para cada condomínio pela NFS-e Nacional, com o certificado A1 da Connect, na hora ou sozinha todo mês.
- Condomínios › Nota fiscal: chave Nota para moradores (vem desligada).
- Férias dos funcionários dos condomínios pela CLT (SAC › Equipe): períodos e vencimento, marcar, aviso de férias para imprimir, pagamento, alerta no Meu Dia do Financeiro 45 dias antes e dias de férias no espelho do Ponto.
- LAB do Mac mini no SSD com o proxy central.','archived',NULL,'2026-12-10 00:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.0', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-10 00:40:00') manual);
