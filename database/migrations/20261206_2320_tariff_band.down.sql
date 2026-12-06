-- Reverte 20261206_2320: a tarifa fixa deixa de existir (a linha 'fixa' passaria a valer como faixa de 0 sem limite,
-- então sai junto); as faixas prontas ficam com o De e o Até que o sistema já gravou.
DELETE FROM `erp_tariffs` WHERE `band` = 'fixa';
ALTER TABLE `erp_tariffs` DROP COLUMN IF EXISTS `band`;
