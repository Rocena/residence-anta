-- ANTA immo 2.2 : thème, double vérification par e-mail, clés d'accès.
-- colonne: users.theme VARCHAR(5) NOT NULL DEFAULT 'auto'
-- colonne: users.mfa_email TINYINT(1) NOT NULL DEFAULT 0
CREATE TABLE IF NOT EXISTS passkeys (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  credential_id VARBINARY(255) NOT NULL,
  public_key TEXT NOT NULL,
  algorithm SMALLINT NOT NULL,
  sign_count INT UNSIGNED NOT NULL DEFAULT 0,
  name VARCHAR(80) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at DATETIME NULL,
  UNIQUE KEY (credential_id),
  KEY (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
