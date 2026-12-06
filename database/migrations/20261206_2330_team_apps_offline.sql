-- ADR 0788: apps da equipe sem internet, etapa 1 no app Leituras 1.3.0. Só registra a versão em Studio > Versões.
-- Idempotente; versões publicadas à mão no Studio não são alteradas.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('leituras','1.3.0','Trabalhar sem internet','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Sem sinal no prédio, o app abre a lista de prédios e as unidades com a última cópia guardada no celular.
- O app baixa sozinho as unidades dos prédios quando tem internet, para abrir qualquer um depois sem sinal.
- As leituras e as fotos guardadas vão sozinhas para o ERP quando o sinal volta (o app tenta a cada 30 segundos).
- O "Estou aqui" sem sinal fica guardado e vai junto com as leituras.
- Uma faixa no topo mostra quantas leituras estão guardadas no celular e some quando tudo chega ao ERP.','archived',NULL,'2026-12-06 23:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.3.0', 'current', 'archived') WHERE product = 'leituras' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'leituras' AND created_by IS NOT NULL AND published_at > '2026-12-06 23:30:00') manual);
