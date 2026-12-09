-- ADR 0808: nota fiscal da administradora (Connect) para cada condomínio, todo mês, pela API da NFS-e Nacional
-- (Emissor Nacional / ADN), com o certificado A1 da Connect. Conselheiro Lafaiete-MG aderiu ao padrão nacional e,
-- desde 1º/11/2026 (Resolução CGSN 191/2026), ME e EPP do Simples emitem só pelo emissor nacional (web ou API).
-- Também a chave "nota para moradores" (nfse.residents_enabled), que nasce desligada (erp_settings sem linha =
-- desligada). Idempotente (a suíte reaplica as migrations).

-- Pedido da nota dos honorários vira a nota de fato: DPS, ambiente, tentativas, resposta da Receita.
ALTER TABLE `erp_nfse_requests`
  MODIFY `status` enum('requested','blocked','issued','rejected','failed','cancelled') NOT NULL DEFAULT 'requested',
  ADD COLUMN IF NOT EXISTS `environment` enum('restricted','production') NOT NULL DEFAULT 'restricted' AFTER `status`,
  ADD COLUMN IF NOT EXISTS `origin` enum('manual','monthly') NOT NULL DEFAULT 'manual' AFTER `environment`,
  ADD COLUMN IF NOT EXISTS `dps_series` char(5) DEFAULT NULL AFTER `origin`,
  ADD COLUMN IF NOT EXISTS `dps_number` int unsigned DEFAULT NULL AFTER `dps_series`,
  ADD COLUMN IF NOT EXISTS `dps_id` char(45) DEFAULT NULL AFTER `dps_number`,
  ADD COLUMN IF NOT EXISTS `attempts` tinyint unsigned NOT NULL DEFAULT 0 AFTER `dps_id`,
  ADD COLUMN IF NOT EXISTS `message` varchar(500) DEFAULT NULL AFTER `attempts`,
  ADD COLUMN IF NOT EXISTS `nfse_xml` mediumblob DEFAULT NULL COMMENT 'XML da nota autorizada (gzip)' AFTER `access_key`,
  ADD COLUMN IF NOT EXISTS `issued_at` timestamp NULL DEFAULT NULL AFTER `nfse_xml`;

-- Dados fiscais da Connect como prestadora (uma linha só, id = 1). O CNPJ e a razão social vêm do Studio ›
-- Configurações (site_cnpj, site_company_name); aqui ficam o que só a nota usa e o certificado cifrado (BankVault).
CREATE TABLE IF NOT EXISTS `erp_company_nfse` (
  `id` tinyint unsigned NOT NULL DEFAULT 1,
  `municipal_registration` varchar(20) DEFAULT NULL COMMENT 'Inscrição municipal em Conselheiro Lafaiete',
  `city_code` char(7) NOT NULL DEFAULT '3118304' COMMENT 'IBGE de Conselheiro Lafaiete-MG',
  `tax_regime` enum('simples','mei','normal') DEFAULT NULL COMMENT 'Pendente com o Djalma/contador',
  `simples_rate` decimal(5,2) DEFAULT NULL COMMENT 'Alíquota efetiva do Simples (pTotTribSN), opcional',
  `iss_rate` decimal(5,2) DEFAULT NULL COMMENT 'Alíquota do ISS fora do Simples, quando a prefeitura pedir',
  `service_code` char(6) NOT NULL DEFAULT '171201' COMMENT 'cTribNac: LC 116, 17.12 administração de bens de terceiros',
  `nbs_code` char(9) DEFAULT NULL,
  `operation_code` char(6) DEFAULT NULL COMMENT 'cIndOp (IBS/CBS), opcional em 2026',
  `cst` char(3) DEFAULT NULL,
  `class_code` char(6) DEFAULT NULL,
  `dps_series` char(5) NOT NULL DEFAULT '00001',
  `next_dps_number` int unsigned NOT NULL DEFAULT 1,
  `monthly_enabled` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Emitir sozinha todo mês',
  `issue_day` tinyint unsigned NOT NULL DEFAULT 1 CHECK (`issue_day` BETWEEN 1 AND 28),
  `certificate_secrets` blob DEFAULT NULL COMMENT 'pfx + senha cifrados (BankVault)',
  `certificate_holder` varchar(190) DEFAULT NULL,
  `certificate_document` char(14) DEFAULT NULL,
  `certificate_issuer` varchar(190) DEFAULT NULL,
  `certificate_serial_hint` varchar(20) DEFAULT NULL,
  `certificate_valid_from` date DEFAULT NULL,
  `certificate_expires_on` date DEFAULT NULL,
  `certificate_fingerprint` char(64) DEFAULT NULL,
  `updated_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_erp_company_nfse_single` CHECK (`id` = 1),
  CONSTRAINT `fk_erp_company_nfse_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `erp_company_nfse` (`id`) VALUES (1);
