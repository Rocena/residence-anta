-- ANTA immo 2.0 : dossiers d'entrée, comptabilité, aide et support.
-- Appliqué tout seul à la première visite (voir app/Updates.php). Sans effet s'il est rejoué.
CREATE TABLE IF NOT EXISTS onboardings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  unit_id INT UNSIGNED NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'sent',
  token_hash CHAR(64) NOT NULL UNIQUE,
  token_secret VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  locale CHAR(2) NOT NULL DEFAULT 'fr',
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(20) NULL,
  email VARCHAR(190) NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,
  rent BIGINT UNSIGNED NOT NULL,
  charges BIGINT UNSIGNED NOT NULL DEFAULT 0,
  deposit BIGINT UNSIGNED NOT NULL DEFAULT 0,
  due_day TINYINT UNSIGNED NOT NULL DEFAULT 5,
  answers TEXT NULL,
  id_file INT UNSIGNED NULL,
  id_file_back INT UNSIGNED NULL,
  opened_at DATETIME NULL,
  filled_at DATETIME NULL,
  fix_note VARCHAR(500) NOT NULL DEFAULT '',
  contract MEDIUMTEXT NULL,
  contract_hash CHAR(64) NULL,
  approved_by INT UNSIGNED NULL,
  approved_name VARCHAR(120) NOT NULL DEFAULT '',
  approved_at DATETIME NULL,
  signed_name VARCHAR(120) NOT NULL DEFAULT '',
  signed_drawing TEXT NULL,
  signed_at DATETIME NULL,
  signed_ip VARCHAR(45) NOT NULL DEFAULT '',
  signed_agent VARCHAR(255) NOT NULL DEFAULT '',
  lease_id INT UNSIGNED NULL,
  document_id INT UNSIGNED NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (status), KEY (document_id),
  FOREIGN KEY (unit_id) REFERENCES units(id),
  FOREIGN KEY (id_file) REFERENCES files(id),
  FOREIGN KEY (id_file_back) REFERENCES files(id),
  FOREIGN KEY (lease_id) REFERENCES leases(id),
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS money_accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  kind VARCHAR(10) NOT NULL,
  country CHAR(2) NOT NULL,
  property_id INT UNSIGNED NULL,
  opening BIGINT NOT NULL DEFAULT 0,
  archived_at DATETIME NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (property_id) REFERENCES properties(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS imports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  content MEDIUMTEXT NULL,
  mapping TEXT NULL,
  country CHAR(2) NOT NULL,
  property_id INT UNSIGNED NULL,
  account_id INT UNSIGNED NULL,
  line_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (property_id) REFERENCES properties(id),
  FOREIGN KEY (account_id) REFERENCES money_accounts(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS entries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  property_id INT UNSIGNED NULL,
  country CHAR(2) NOT NULL,
  on_date DATE NOT NULL,
  direction VARCHAR(3) NOT NULL,
  category VARCHAR(20) NOT NULL,
  label VARCHAR(190) NOT NULL,
  party VARCHAR(120) NOT NULL DEFAULT '',
  reference VARCHAR(80) NOT NULL DEFAULT '',
  amount BIGINT UNSIGNED NOT NULL,
  account_id INT UNSIGNED NULL,
  file_id INT UNSIGNED NULL,
  import_id INT UNSIGNED NULL,
  transfer_key CHAR(16) NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (on_date), KEY (transfer_key),
  FOREIGN KEY (property_id) REFERENCES properties(id),
  FOREIGN KEY (account_id) REFERENCES money_accounts(id),
  FOREIGN KEY (file_id) REFERENCES files(id),
  FOREIGN KEY (import_id) REFERENCES imports(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tickets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  subject VARCHAR(150) NOT NULL,
  topic VARCHAR(20) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'open',
  context VARCHAR(500) NOT NULL DEFAULT '',
  assignee_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (status),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (assignee_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  is_internal TINYINT(1) NOT NULL DEFAULT 0,
  file_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (file_id) REFERENCES files(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- colonne: users.welcomed_at DATETIME NULL
-- colonne: users.seen_version VARCHAR(10) NOT NULL DEFAULT ''
-- colonne: users.start_hidden TINYINT(1) NOT NULL DEFAULT 0
-- colonne: payments.account_id INT UNSIGNED NULL
-- colonne: expenses.account_id INT UNSIGNED NULL
-- colonne: properties.closed_until DATE NULL

ALTER TABLE files MODIFY uploaded_by INT UNSIGNED NULL;
