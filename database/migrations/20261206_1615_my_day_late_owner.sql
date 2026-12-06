-- ADR 0772: quem está com cada item do "Ficou para trás" no Meu Dia (ERP 1.9.35). Só registra a versão em Studio > Versões.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.35','Responsável no Ficou para trás','Por que subiu: Melhoria pedida pelo Djalma: saber de quem é cada item atrasado, para poder cobrar.

O que mudou:
- No Meu Dia, cada item do "Ficou para trás" mostra a foto de quem está com ele, à direita.
- Embaixo, depois de um tracejado, aparecem o nome e os botões (Concluir, Abrir).
- Manutenção mostra quem agendou; sem isso, aparece "Equipe".
- "Ficou para trás na equipe" mostra a foto de cada pessoa.
- No app Meu Dia, o mesmo nos atrasados.','archived',NULL,'2026-12-06 16:15:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.35', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 16:15:00') manual);
