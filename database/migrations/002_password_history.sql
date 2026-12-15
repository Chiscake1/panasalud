-- Aplicar manualmente a cibv_app despues de respaldar la base.
-- Conserva solo el hash de la contraseña inmediatamente anterior de cada usuario.

CREATE TABLE IF NOT EXISTS user_password_history (
    user_id INT NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_user_password_history_user
        FOREIGN KEY (user_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
