-- Desfaz a vistoria em quadro (ADR 0723). As tarefas já criadas no Meu Dia ficam na agenda.
DROP TABLE IF EXISTS `inspection_answer_comments`;
DROP TABLE IF EXISTS `inspection_answer_members`;
ALTER TABLE `inspections` DROP COLUMN IF EXISTS `issues_ticket_id`;
ALTER TABLE `inspection_answers`
  DROP FOREIGN KEY IF EXISTS `fk_insp_answers_responsible`,
  DROP FOREIGN KEY IF EXISTS `fk_insp_answers_resolved_by`;
ALTER TABLE `inspection_answers`
  DROP KEY IF EXISTS `idx_insp_answers_responsible`,
  DROP COLUMN IF EXISTS `follow_up`, DROP COLUMN IF EXISTS `responsible_user_id`, DROP COLUMN IF EXISTS `due_date`,
  DROP COLUMN IF EXISTS `work_date`, DROP COLUMN IF EXISTS `calendar_event_id`, DROP COLUMN IF EXISTS `resolved_at`,
  DROP COLUMN IF EXISTS `resolved_by`;
