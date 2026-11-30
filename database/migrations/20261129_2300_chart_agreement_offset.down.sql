-- Reverte 20261129_2300. Remove a 2.92 do plano padrão só se foi esta migration que criou (nota do ADR 0727)
-- e ninguém usa. Conta usada fica, de propósito: não apagamos dado do usuário.
DELETE FROM `erp_chart_accounts`
WHERE `condominium_id` IS NULL AND `code` = '2.92' AND `notes` = 'Plano padrão Connect (ADR 0727).'
  AND NOT EXISTS (SELECT 1 FROM `erp_entries` u WHERE u.`chart_account_id` = `erp_chart_accounts`.`id`)
  AND NOT EXISTS (SELECT 1 FROM `erp_recurring_entries` u WHERE u.`chart_account_id` = `erp_chart_accounts`.`id`)
  AND NOT EXISTS (SELECT 1 FROM `erp_invoice_types` u WHERE u.`chart_account_id` = `erp_chart_accounts`.`id`)
  AND NOT EXISTS (SELECT 1 FROM `erp_agreements` u WHERE u.`chart_account_id` = `erp_chart_accounts`.`id`)
  AND NOT EXISTS (SELECT 1 FROM `erp_extra_charges` u WHERE u.`chart_account_id` = `erp_chart_accounts`.`id`)
  AND NOT EXISTS (SELECT 1 FROM `erp_budget_lines` u WHERE u.`chart_account_id` = `erp_chart_accounts`.`id`)
  AND NOT EXISTS (SELECT 1 FROM `erp_chart_account_openings` u WHERE u.`chart_account_id` = `erp_chart_accounts`.`id`)
  AND NOT EXISTS (SELECT 1 FROM `erp_patrimonial_entries` u WHERE u.`debit_account_id` = `erp_chart_accounts`.`id` OR u.`credit_account_id` = `erp_chart_accounts`.`id`);
