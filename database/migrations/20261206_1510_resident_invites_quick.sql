-- ADR 0769: convite de moradores em lista com marcar todos, morador novo pela própria tela, portal ligado por padrão
-- e convite pelo Operador e pelo Gerente (erp.residents.manage). Sem tabela nova: só Studio > Versões
-- (ERP 1.9.33; a versão não passa da 1.9).
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.33','Convite de moradores mais rápido','Por que subiu: Melhoria: o Djalma pediu para não precisar marcar morador por morador e para cadastrar o morador na própria tela do convite.

O que mudou:
- Configurações > Criação de usuários para moradores: lista com Marcar todos e Desmarcar todos.
- Botão Novo morador: cadastra proprietário, inquilino ou morador sem sair da tela, e ele já volta marcado.
- Operador e Gerente agora enviam os convites (antes só o Administrador global).
- Permissões de Moradores: tudo começa ligado, com Ligar todas e Desligar todas.','archived',NULL,'2026-12-06 15:10:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.33', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 15:10:00') manual);
