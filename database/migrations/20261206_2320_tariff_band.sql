-- ADR 0787: faixa pronta e tarifa fixa nas Tarifas (AP-043). 'fixa' = valor do mês cobrado mesmo sem consumo (como a
-- tarifa fixa da Copasa); '0-5', '5-10'... = faixa de consumo pronta (De e Até preenchidos pelo sistema); 'outra' ou
-- NULL = De e Até digitados (as faixas que já existiam). Idempotente.
ALTER TABLE `erp_tariffs`
  ADD COLUMN IF NOT EXISTS `band` varchar(10) DEFAULT NULL COMMENT 'Faixa pronta (ADR 0787): fixa, 0-5, 5-10... 100+, outra; NULL = De/Até digitados' AFTER `kind`;
