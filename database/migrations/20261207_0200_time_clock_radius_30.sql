-- ADR 0798: o ponto vale a 30 m do local (decisão do Djalma, 07/12/2026). Nos prédios o raio é fixo no código
-- (TimeClockRules::DEFAULT_RADIUS_M); aqui o escritório da Connect passa a começar com 30 m e os que ainda estavam no
-- padrão antigo (80 m) vão para 30 m. Um raio escolhido à mão (diferente de 80) fica. Idempotente.
ALTER TABLE `erp_time_clock_offices` MODIFY `radius_m` smallint(5) unsigned NOT NULL DEFAULT 30;
UPDATE `erp_time_clock_offices` SET `radius_m` = 30 WHERE `radius_m` = 80;
