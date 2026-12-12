-- ADR 0835: ERP 1.12.5. Apps prontos para as lojas: Excluir minha conta no app do morador e conta de demonstração para a revisão.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.12.5','Apps prontos para a App Store e o Google Play','Por que subiu: Pedido do Djalma (12/12): preparar os apps para a primeira versão nas lojas da Apple e do Google.

O que mudou:
- No app e no portal do morador, Perfil > Privacidade e meus dados ganhou Excluir minha conta: com a senha e a palavra EXCLUIR, o acesso some na hora em todos os aparelhos.
- O cadastro da unidade, os boletos e a prestação de contas continuam com o condomínio; a exclusão abre um pedido LGPD para a equipe.
- A Central de Ajuda tem o artigo Excluir minha conta do app do morador, que serve de página de exclusão para o Google Play.
- Condomínio de demonstração Residencial Belas Artes (Belo Horizonte) para a revisão das lojas, criado e recriado pelo tools/lojas/conta-revisao.php.
- Os 6 apps estão na versão 1.0.0, com a configuração de build da Expo (EAS) apontando para a produção.','archived',NULL,'2026-12-12 07:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.12.5', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-12 07:30:00') manual);
