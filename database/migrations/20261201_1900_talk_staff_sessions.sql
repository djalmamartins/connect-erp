-- Troca de ambiente a partir do Talk (ADR 0744): no login do Talk o ERP entrega uma chave de sessão (12 h) presa
-- àquele funcionário. Só com ela o Talk pede o código de uso único de outro ambiente; o token de integração
-- sozinho não abre sessão de ninguém. Só o hash SHA-256 da chave fica no banco.
CREATE TABLE IF NOT EXISTS talk_staff_sessions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    key_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_talk_staff_session_key (key_hash),
    KEY idx_talk_staff_session_expires (expires_at),
    CONSTRAINT fk_talk_staff_session_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
