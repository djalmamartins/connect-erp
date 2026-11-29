-- Repetir simplificado no Meu Dia (ADR 0701): Todo dia, De 15 em 15 dias e De 30 em 30 dias, contados do dia de início.
-- Só acrescenta os dois valores novos ao enum. Nenhuma regra existente muda: as antigas (de segunda a sexta, toda semana,
-- a cada 2 semanas, todo mês) continuam gerando a agenda como foram criadas, até alguém parar de repetir. Idempotente.
ALTER TABLE `my_day_recurrences`
    MODIFY COLUMN `frequency` enum('daily','weekdays','weekly','biweekly','monthly','every_15_days','every_30_days') NOT NULL
        COMMENT 'Novas: daily, every_15_days, every_30_days (ADR 0701); as outras são regras antigas da ADR 0689';
