-- Tira as enquetes dos grupos do Talk (ADR 0831). Apaga a prova guardada: faça backup antes.
DROP TABLE IF EXISTS `erp_talk_poll_votes`;
DROP TABLE IF EXISTS `erp_talk_polls`;
