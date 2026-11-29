-- Contas fixas no checklist de chegada (ADR 0724): item novo na categoria Financeiro e fiscal. A ficha do item
-- lista os lançamentos fixos de despesa do condomínio (Copasa, Cemig, Gasmig, salários, guias) e abre o
-- cadastro já preenchido. Os condomínios que já começaram o checklist ganham o item, como o "Sincronizar".
INSERT IGNORE INTO `onboarding_item_templates` (`code`,`category`,`title`,`description`,`default_due_days`,`renewal_months`,`position`) VALUES
('contas_fixas','financeiro','Contas fixas do condomínio','Água (Copasa), energia (Cemig), gás (Gasmig), telefone e internet, salários e guias: dia, valor e como paga. Vão para o Meu Dia do Financeiro na semana do vencimento.',15,NULL,15);
UPDATE `onboarding_item_templates` SET `active` = 1 WHERE `code` = 'contas_fixas';

INSERT IGNORE INTO `condominium_onboarding_items` (`condominium_id`, `template_id`, `category`, `title`, `status`)
SELECT DISTINCT i.condominium_id, t.id, t.category, t.title, 'pending'
FROM condominium_onboarding_items i
JOIN onboarding_item_templates t ON t.code = 'contas_fixas' AND t.active = 1;
