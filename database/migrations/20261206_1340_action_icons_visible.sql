-- ADR 0765: ícones dos botões de ação sempre visíveis e coluna de ações fixa (ERP 1.9.26; a versão não passa da 1.9).
-- Só registra a versão em Studio > Versões. Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.26','Ícones dos botões de ação','Por que subiu: Correção: o Djalma viu nas listas de Unidades e de Boletos os botões de ação sem ícone (só o quadrado verde ou um pontinho) na tela do notebook.

O que mudou:
- Os ícones dos botões (lápis, olho, lixeira, check...) nunca encolhem, em nenhum navegador.
- A coluna de ações fica presa à direita com o título, no mesmo tamanho; o resto da linha rola para o lado.
- Todo botão que só tem ícone mostra o que faz ao passar o mouse (por exemplo "Editar registro 12").
- No Studio, a coluna de ações das listas também fica presa à direita.','archived',NULL,'2026-12-06 13:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.26', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 13:40:00') manual);
