CREATE TABLE IF NOT EXISTS v3_users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  login VARCHAR(64) NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(16) NOT NULL DEFAULT 'seller',
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_v3_users_login (login)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS v3_products (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  source_id INT UNSIGNED NULL,
  sku VARCHAR(32) NULL,
  name VARCHAR(160) NOT NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'Без категории',
  purchase_price_kop INT UNSIGNED NOT NULL DEFAULT 0,
  sale_price_kop INT UNSIGNED NOT NULL DEFAULT 0,
  unit VARCHAR(16) NOT NULL DEFAULT 'шт',
  low_stock INT NOT NULL DEFAULT 3,
  photo VARCHAR(255) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  legacy_qty INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_v3_products_source (source_id),
  KEY idx_v3_products_active (active),
  KEY idx_v3_products_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS v3_starting_stock (
  product_id INT UNSIGNED NOT NULL,
  qty INT NOT NULL DEFAULT 0,
  PRIMARY KEY (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS v3_settings (
  skey VARCHAR(64) NOT NULL,
  svalue TEXT NULL,
  PRIMARY KEY (skey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS v3_shifts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number INT UNSIGNED NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'open',
  opened_by INT UNSIGNED NOT NULL,
  opened_at DATETIME NOT NULL,
  closed_by INT UNSIGNED NULL,
  closed_at DATETIME NULL,
  edited_by INT UNSIGNED NULL,
  edited_at DATETIME NULL,
  draft_json MEDIUMTEXT NULL,
  draft_at DATETIME NULL,
  total_revenue_kop BIGINT NOT NULL DEFAULT 0,
  total_cost_kop BIGINT NOT NULL DEFAULT 0,
  total_expense_kop BIGINT NOT NULL DEFAULT 0,
  total_profit_kop BIGINT NOT NULL DEFAULT 0,
  total_sold INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_v3_shifts_number (number),
  KEY idx_v3_shifts_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS v3_shift_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  shift_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  sku VARCHAR(32) NULL,
  unit VARCHAR(16) NOT NULL DEFAULT 'шт',
  opening_qty INT NOT NULL DEFAULT 0,
  income_qty INT NOT NULL DEFAULT 0,
  expense_qty INT NOT NULL DEFAULT 0,
  expense_comment VARCHAR(255) NOT NULL DEFAULT '',
  closing_qty INT NOT NULL DEFAULT 0,
  sold_qty INT NOT NULL DEFAULT 0,
  sale_price_kop INT UNSIGNED NOT NULL DEFAULT 0,
  cost_price_kop INT UNSIGNED NOT NULL DEFAULT 0,
  revenue_kop BIGINT NOT NULL DEFAULT 0,
  cost_kop BIGINT NOT NULL DEFAULT 0,
  expense_cost_kop BIGINT NOT NULL DEFAULT 0,
  profit_kop BIGINT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_v3_shift_product (shift_id, product_id),
  KEY idx_v3_shift_items_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS v3_locks (
  id TINYINT UNSIGNED NOT NULL DEFAULT 1,
  shift_id INT UNSIGNED NOT NULL,
  admin_id INT UNSIGNED NOT NULL,
  admin_name VARCHAR(120) NOT NULL DEFAULT '',
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS v3_price_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  old_purchase_kop INT UNSIGNED NOT NULL DEFAULT 0,
  new_purchase_kop INT UNSIGNED NOT NULL DEFAULT 0,
  old_sale_kop INT UNSIGNED NOT NULL DEFAULT 0,
  new_sale_kop INT UNSIGNED NOT NULL DEFAULT 0,
  comment VARCHAR(160) NOT NULL DEFAULT '',
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_v3_price_history_product (product_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS v3_audit (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  details TEXT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_v3_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
