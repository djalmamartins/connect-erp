-- ADR 0748: papel timbrado padrão da Connect em tudo que o sistema imprime (ERP 1.9.6; a versão não passa da 1.9, regra do Djalma em 01/12/2026).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.6','Papel timbrado padrão','Por que subiu: Melhoria: pedido do Djalma em 02/12/2026.

O que mudou:
- Tudo que o sistema imprime sai no mesmo papel timbrado da Connect: fundo branco, logo dourada, razão social e CNPJ no alto com um fio dourado fino.
- Rodapé com razão social e CNPJ, endereço, telefone (31) 97147-2258, e-mail sac@connectcondominios.com.br e site, e o número da página.
- A marca da Connect bem clarinha no canto de baixo da folha.
- Vale para o Imprimir das telas, as listas em PDF, comunicado, edital e ata, prestação de contas, Livro caixa, vistoria, certidão de débitos e o recibo e o edital do app do morador.','archived',NULL,'2026-12-02 10:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.6', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-02 10:00:00') manual);
