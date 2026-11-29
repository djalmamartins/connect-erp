-- Reverte 20261129_2200 (ADR 0724): tira o item "Contas fixas do condomínio" dos checklists ainda sem trabalho
-- (A verificar, sem protocolo) e desliga o modelo. Os lançamentos fixos cadastrados continuam.
DELETE i FROM condominium_onboarding_items i
JOIN onboarding_item_templates t ON t.id = i.template_id
WHERE t.code = 'contas_fixas' AND i.status = 'pending' AND i.protocol IS NULL;
UPDATE `onboarding_item_templates` SET `active` = 0 WHERE `code` = 'contas_fixas';
