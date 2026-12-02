-- ADR 0746: contas fixas no Meu Dia de quem está no checklist e aviso do meio-dia (ERP 1.9.5).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.5','Contas fixas no Meu Dia','Por que subiu: Correção: contas fixas do checklist não apareciam no Meu Dia de quem estava marcado.

O que mudou:
- As contas fixas aparecem no Meu Dia, no dia do vencimento, para o responsável financeiro, para quem está no item Contas fixas do checklist (responsável e equipe) e para todos do Financeiro e do Auxiliar administrativo.
- O Meu Dia gera a conta do mês sozinho, sem esperar a rotina da madrugada; meses à frente aparecem como Conta fixa prevista.
- Salário no 5º dia útil conta o sábado (CLT); se cair no sábado, aparece na sexta.
- Conta sem baixa ao meio-dia avisa a administração no sininho.','archived',NULL,'2026-12-02 09:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.5', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-02 09:30:00') manual);
