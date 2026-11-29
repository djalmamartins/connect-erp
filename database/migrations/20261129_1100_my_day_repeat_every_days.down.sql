-- Reverte 20261129_1100_my_day_repeat_every_days (ADR 0701). As regras de 15 em 15 e de 30 em 30 dias são encerradas
-- hoje (as ocorrências já criadas ficam na agenda como compromissos comuns) e ganham o valor antigo mais próximo
-- só para caber no enum anterior; com status 'ended' não geram mais nada.
UPDATE `my_day_recurrences` SET `status` = 'ended', `ends_on` = LEAST(COALESCE(`ends_on`, CURDATE()), CURDATE()), `frequency` = 'biweekly'
    WHERE `frequency` = 'every_15_days';
UPDATE `my_day_recurrences` SET `status` = 'ended', `ends_on` = LEAST(COALESCE(`ends_on`, CURDATE()), CURDATE()), `frequency` = 'monthly'
    WHERE `frequency` = 'every_30_days';
ALTER TABLE `my_day_recurrences`
    MODIFY COLUMN `frequency` enum('daily','weekdays','weekly','biweekly','monthly') NOT NULL;
