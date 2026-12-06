-- ADR 0771: fim de semana e feriado no Meu Dia (ERP 1.9.34; a versão não passa da 1.9).
-- Tarefa que cairia no sábado, domingo ou feriado vai para o dia útil anterior; shifted_from guarda o dia original.
ALTER TABLE `studio_calendar_events`
    ADD COLUMN IF NOT EXISTS `shifted_from` date DEFAULT NULL COMMENT 'Dia original (fim de semana ou feriado) antes de ir para o dia útil anterior (ADR 0771)' AFTER `occurs_on`;

INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.34','Fim de semana no Meu Dia','Por que subiu: Melhoria pedida pelo Djalma: nada do Meu Dia fica para sábado e domingo.

O que mudou:
- Tarefa, compromisso, visita e manutenção que cairiam no sábado, no domingo ou num feriado aparecem na sexta (o dia útil anterior), com a data original ("Era sáb 12/12").
- Quem está com a tarefa pode passar para a segunda (o próximo dia útil) com um botão.
- A tarefa "Todo dia" não roda no sábado, no domingo e nos feriados.
- Conta a pagar que vence no sábado, no domingo ou num feriado aparece na segunda (o próximo dia útil); a guia de imposto continua no dia útil anterior.
- Os feriados são os nacionais, os dias sem banco e os do estado e da cidade do condomínio.
- Ao andar pelos dias (setas ou faixa), a página fica na mesma posição, sem voltar ao topo.','archived',NULL,'2026-12-06 16:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.34', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 16:00:00') manual);
