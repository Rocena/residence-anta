-- ANTA immo 2.1 : versement du 15, dépenses récurrentes, signaux de contrôle.
CREATE TABLE IF NOT EXISTS remittances (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  property_id INT UNSIGNED NOT NULL,
  period DATE NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  paid_on DATE NOT NULL,
  reference VARCHAR(80) NOT NULL DEFAULT '',
  file_id INT UNSIGNED NULL,
  from_account_id INT UNSIGNED NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pending',
  reason VARCHAR(255) NOT NULL DEFAULT '',
  transfer_key CHAR(16) NULL,
  created_by INT UNSIGNED NOT NULL,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (property_id, period), KEY (status),
  FOREIGN KEY (property_id) REFERENCES properties(id),
  FOREIGN KEY (file_id) REFERENCES files(id),
  FOREIGN KEY (from_account_id) REFERENCES money_accounts(id),
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY (reviewed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recurring_expenses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  property_id INT UNSIGNED NOT NULL,
  label VARCHAR(150) NOT NULL,
  category VARCHAR(20) NOT NULL,
  payee VARCHAR(120) NOT NULL DEFAULT '',
  amount BIGINT UNSIGNED NOT NULL,
  day TINYINT UNSIGNED NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_period DATE NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (property_id) REFERENCES properties(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- colonne: expenses.recurring_id INT UNSIGNED NULL
-- colonne: expenses.is_urgent TINYINT(1) NOT NULL DEFAULT 0
-- colonne: expenses.urgent_reason VARCHAR(255) NOT NULL DEFAULT ''
-- colonne: expenses.flags VARCHAR(255) NOT NULL DEFAULT ''
-- colonne: projects.flags VARCHAR(255) NOT NULL DEFAULT ''
-- colonne: rents.auto_reminded DATE NULL
