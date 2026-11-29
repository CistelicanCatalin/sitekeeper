-- SiteKeeper database schema (MySQL 5.7+ / MariaDB 10.3+).
-- The installer runs this file. Every statement is safe to run again.

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clients (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  contact_name VARCHAR(120) NULL,
  report_email VARCHAR(500) NULL,            -- comma-separated recipients of the monthly report
  report_enabled TINYINT(1) NOT NULL DEFAULT 0,
  status_enabled TINYINT(1) NOT NULL DEFAULT 0,
  status_slug VARCHAR(80) NULL UNIQUE,       -- public status page: status.php?s=<slug>
  status_title VARCHAR(120) NULL,
  notes TEXT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sites (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL,
  url VARCHAR(500) NOT NULL,
  check_interval SMALLINT UNSIGNED NOT NULL DEFAULT 5,   -- minutes
  keyword VARCHAR(190) NULL,                              -- text that must appear on the page
  active TINYINT(1) NOT NULL DEFAULT 1,
  status ENUM('unknown','up','down') NOT NULL DEFAULT 'unknown',
  fail_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  status_since DATETIME NULL,
  last_checked_at DATETIME NULL,
  last_http_code SMALLINT NULL,
  last_response_ms INT NULL,
  last_ttfb_ms INT NULL,
  last_error VARCHAR(500) NULL,
  ssl_expires_at DATETIME NULL,
  ssl_issuer VARCHAR(190) NULL,
  ssl_error VARCHAR(255) NULL,
  ssl_checked_at DATETIME NULL,
  domain_expires_at DATETIME NULL,
  domain_manual TINYINT(1) NOT NULL DEFAULT 0,             -- expiry typed in by hand (registries without RDAP)
  domain_error VARCHAR(255) NULL,
  domain_checked_at DATETIME NULL,
  wp_version VARCHAR(20) NULL,
  wp_checked_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  KEY idx_due (active, last_checked_at),
  KEY idx_client (client_id),
  CONSTRAINT fk_sites_client FOREIGN KEY (client_id) REFERENCES clients (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Raw results of every uptime check (pruned after "history_days").
CREATE TABLE IF NOT EXISTS checks (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  checked_at DATETIME NOT NULL,
  ok TINYINT(1) NOT NULL,
  in_maintenance TINYINT(1) NOT NULL DEFAULT 0,
  http_code SMALLINT NULL,
  response_ms INT NULL,
  ttfb_ms INT NULL,
  error VARCHAR(500) NULL,
  KEY idx_site_time (site_id, checked_at),
  CONSTRAINT fk_checks_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per site per day; kept for good, so status pages and reports stay fast.
CREATE TABLE IF NOT EXISTS site_days (
  site_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  checks INT UNSIGNED NOT NULL DEFAULT 0,
  ok INT UNSIGNED NOT NULL DEFAULT 0,
  response_sum BIGINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (site_id, day),
  CONSTRAINT fk_days_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS incidents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  started_at DATETIME NOT NULL,
  resolved_at DATETIME NULL,
  cause VARCHAR(500) NULL,                 -- the error that opened the incident
  title VARCHAR(190) NULL,                 -- shown on the public status page
  root_cause TEXT NULL,                    -- your notes after the fact
  acknowledged_at DATETIME NULL,
  last_reminder_at DATETIME NULL,
  is_public TINYINT(1) NOT NULL DEFAULT 1,
  KEY idx_site (site_id, started_at),
  KEY idx_open (resolved_at),
  CONSTRAINT fk_incidents_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS incident_updates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  incident_id INT UNSIGNED NOT NULL,
  kind VARCHAR(20) NOT NULL,               -- detected, note, acknowledged, update, resolved
  message VARCHAR(1000) NOT NULL,
  is_public TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY idx_incident (incident_id, created_at),
  CONSTRAINT fk_updates_incident FOREIGN KEY (incident_id) REFERENCES incidents (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Planned work. While a window is active, failures do not alert or open incidents.
CREATE TABLE IF NOT EXISTS maintenance (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NULL,             -- whole client ...
  site_id INT UNSIGNED NULL,               -- ... or a single site (both empty = every site)
  title VARCHAR(190) NOT NULL,
  notes VARCHAR(1000) NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  is_public TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  KEY idx_window (starts_at, ends_at),
  CONSTRAINT fk_maint_client FOREIGN KEY (client_id) REFERENCES clients (id) ON DELETE CASCADE,
  CONSTRAINT fk_maint_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What you did for a client, listed in their monthly report.
CREATE TABLE IF NOT EXISTS work_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NOT NULL,
  site_id INT UNSIGNED NULL,
  done_on DATE NOT NULL,
  description VARCHAR(500) NOT NULL,
  minutes SMALLINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  KEY idx_client_day (client_id, done_on),
  CONSTRAINT fk_work_client FOREIGN KEY (client_id) REFERENCES clients (id) ON DELETE CASCADE,
  CONSTRAINT fk_work_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Monthly reports. Each one has a secret link the client can open without an account.
CREATE TABLE IF NOT EXISTS reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NOT NULL,
  period CHAR(7) NOT NULL,                 -- YYYY-MM
  token CHAR(40) NOT NULL UNIQUE,
  created_at DATETIME NOT NULL,
  sent_at DATETIME NULL,
  sent_to VARCHAR(500) NULL,
  UNIQUE KEY uq_client_period (client_id, period),
  CONSTRAINT fk_reports_client FOREIGN KEY (client_id) REFERENCES clients (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NULL,
  type VARCHAR(30) NOT NULL,               -- down, up, ssl, domain, wordpress, maintenance, report, system
  message VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_time (created_at),
  KEY idx_site (site_id, created_at),
  CONSTRAINT fk_events_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Remembers which one-off warnings were already sent, so each goes out once.
CREATE TABLE IF NOT EXISTS notices (
  site_id INT UNSIGNED NOT NULL,
  kind VARCHAR(30) NOT NULL,
  ref VARCHAR(100) NOT NULL,
  sent_at DATETIME NOT NULL,
  PRIMARY KEY (site_id, kind, ref),
  CONSTRAINT fk_notices_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  name VARCHAR(60) PRIMARY KEY,
  value MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
