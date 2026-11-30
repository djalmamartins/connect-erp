-- Reverte 20261129_2345: tira o registro do uso pelo navegador. O relatório CN-019 passa a mostrar só os apps.
DROP TABLE IF EXISTS `erp_web_usage`;
