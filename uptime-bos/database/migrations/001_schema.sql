-- Uptime USA Business Operating System
-- Initial schema. Historical KPI rows live in kpi_measurements (one row per submission).

CREATE TABLE departments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(32) NOT NULL,
  name VARCHAR(120) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_departments_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE roles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(32) NOT NULL,
  name VARCHAR(80) NOT NULL,
  description VARCHAR(255) NULL,
  is_read_only TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  name VARCHAR(120) NOT NULL,
  role_id INT UNSIGNED NOT NULL,
  department_id INT UNSIGNED NULL,
  title VARCHAR(120) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role (role_id),
  KEY idx_users_department (department_id),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id),
  CONSTRAINT fk_users_department FOREIGN KEY (department_id) REFERENCES departments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Optional per-user TOTP. A second login step runs only when enabled = 1.
CREATE TABLE user_mfa (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  secret VARCHAR(64) NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  confirmed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_user_mfa_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_mfa_recovery_codes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_mfa_recovery_user (user_id),
  CONSTRAINT fk_mfa_recovery_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  skey VARCHAR(64) NOT NULL PRIMARY KEY,
  svalue TEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kpi_definitions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(64) NOT NULL,
  name VARCHAR(160) NOT NULL,
  description TEXT NULL,
  department_id INT UNSIGNED NULL,
  category VARCHAR(32) NOT NULL,
  owner_user_id INT UNSIGNED NULL,
  frequency ENUM('weekly', 'monthly', 'quarterly') NOT NULL DEFAULT 'monthly',
  unit ENUM('dollars', 'percent', 'count', 'days', 'minutes') NOT NULL,
  polarity ENUM('higher_better', 'lower_better') NOT NULL DEFAULT 'higher_better',
  green_ratio DECIMAL(8, 4) NOT NULL DEFAULT 0.9500,
  yellow_ratio DECIMAL(8, 4) NOT NULL DEFAULT 0.8000,
  default_target DECIMAL(18, 4) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  show_on_company_scorecard TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 100,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_kpi_code (code),
  KEY idx_kpi_department (department_id),
  KEY idx_kpi_owner (owner_user_id),
  KEY idx_kpi_scorecard (show_on_company_scorecard, sort_order),
  CONSTRAINT fk_kpi_department FOREIGN KEY (department_id) REFERENCES departments (id),
  CONSTRAINT fk_kpi_owner FOREIGN KEY (owner_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kpi_targets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kpi_id INT UNSIGNED NOT NULL,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  target_value DECIMAL(18, 4) NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_kpi_target_period (kpi_id, period_start, period_end),
  CONSTRAINT fk_kpi_target_kpi FOREIGN KEY (kpi_id) REFERENCES kpi_definitions (id),
  CONSTRAINT fk_kpi_target_user FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE integration_sources (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  connector VARCHAR(32) NOT NULL,
  config_json JSON NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE import_batches (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_id INT UNSIGNED NULL,
  filename VARCHAR(255) NULL,
  status ENUM('pending', 'completed', 'failed', 'partial') NOT NULL,
  row_count INT NOT NULL DEFAULT 0,
  inserted_count INT NOT NULL DEFAULT 0,
  error_count INT NOT NULL DEFAULT 0,
  log_text MEDIUMTEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_import_source (source_id),
  CONSTRAINT fk_import_source FOREIGN KEY (source_id) REFERENCES integration_sources (id),
  CONSTRAINT fk_import_user FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kpi_measurements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kpi_id INT UNSIGNED NOT NULL,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  actual_value DECIMAL(18, 4) NOT NULL,
  previous_value DECIMAL(18, 4) NULL,
  target_value DECIMAL(18, 4) NULL,
  variance_value DECIMAL(18, 4) NULL,
  variance_pct DECIMAL(10, 4) NULL,
  status ENUM('green', 'yellow', 'red') NOT NULL,
  source ENUM('manual', 'csv', 'connector') NOT NULL DEFAULT 'manual',
  is_current TINYINT(1) NOT NULL DEFAULT 1,
  notes TEXT NULL,
  corrective_action TEXT NULL,
  submitted_by INT UNSIGNED NULL,
  submitted_at DATETIME NOT NULL,
  import_batch_id INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_measurement_kpi_period (kpi_id, period_end, is_current),
  KEY idx_measurement_batch (import_batch_id),
  CONSTRAINT fk_measurement_kpi FOREIGN KEY (kpi_id) REFERENCES kpi_definitions (id),
  CONSTRAINT fk_measurement_user FOREIGN KEY (submitted_by) REFERENCES users (id),
  CONSTRAINT fk_measurement_batch FOREIGN KEY (import_batch_id) REFERENCES import_batches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kpi_comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kpi_id INT UNSIGNED NOT NULL,
  measurement_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_comment_kpi (kpi_id),
  CONSTRAINT fk_comment_kpi FOREIGN KEY (kpi_id) REFERENCES kpi_definitions (id),
  CONSTRAINT fk_comment_measurement FOREIGN KEY (measurement_id) REFERENCES kpi_measurements (id),
  CONSTRAINT fk_comment_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE financial_entries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  line_code VARCHAR(64) NOT NULL,
  line_name VARCHAR(160) NOT NULL,
  actual_amount DECIMAL(18, 2) NOT NULL,
  budget_amount DECIMAL(18, 2) NULL,
  prior_amount DECIMAL(18, 2) NULL,
  notes TEXT NULL,
  updated_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_financial_line (period_start, period_end, line_code),
  CONSTRAINT fk_financial_user FOREIGN KEY (updated_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sales_pipeline (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  customer_name VARCHAR(180) NULL,
  stage ENUM('lead', 'qualified', 'proposal', 'negotiation', 'won', 'lost') NOT NULL,
  amount DECIMAL(18, 2) NOT NULL,
  mrr_amount DECIMAL(18, 2) NULL,
  probability DECIMAL(5, 2) NULL,
  owner_user_id INT UNSIGNED NULL,
  expected_close DATE NULL,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_pipeline_stage (stage),
  CONSTRAINT fk_pipeline_owner FOREIGN KEY (owner_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  segment VARCHAR(80) NULL,
  mrr DECIMAL(18, 2) NOT NULL DEFAULT 0,
  started_on DATE NULL,
  renewal_on DATE NULL,
  status ENUM('active', 'at_risk', 'churned') NOT NULL DEFAULT 'active',
  csat DECIMAL(4, 2) NULL,
  owner_user_id INT UNSIGNED NULL,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_customers_status (status),
  CONSTRAINT fk_customers_owner FOREIGN KEY (owner_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE service_snapshots (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  sla_pct DECIMAL(8, 2) NULL,
  first_response_minutes DECIMAL(8, 2) NULL,
  tickets_resolved INT NULL,
  backlog INT NULL,
  utilization_pct DECIMAL(8, 2) NULL,
  mttr_minutes DECIMAL(8, 2) NULL,
  notes TEXT NULL,
  submitted_by INT UNSIGNED NULL,
  submitted_at DATETIME NOT NULL,
  UNIQUE KEY uq_service_period (period_start, period_end),
  CONSTRAINT fk_service_user FOREIGN KEY (submitted_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE people_snapshots (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  headcount INT NOT NULL,
  hires INT NOT NULL DEFAULT 0,
  terminations INT NOT NULL DEFAULT 0,
  open_reqs INT NOT NULL DEFAULT 0,
  turnover_pct DECIMAL(8, 2) NULL,
  time_to_fill_days DECIMAL(8, 2) NULL,
  notes TEXT NULL,
  submitted_by INT UNSIGNED NULL,
  submitted_at DATETIME NOT NULL,
  UNIQUE KEY uq_people_period (period_start, period_end),
  CONSTRAINT fk_people_user FOREIGN KEY (submitted_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quarterly_rocks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  quarter CHAR(7) NOT NULL,
  department_id INT UNSIGNED NULL,
  owner_user_id INT UNSIGNED NULL,
  company_level TINYINT(1) NOT NULL DEFAULT 0,
  percent_complete DECIMAL(5, 2) NOT NULL DEFAULT 0,
  status ENUM('on_track', 'off_track', 'complete', 'not_started') NOT NULL DEFAULT 'on_track',
  due_date DATE NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_rocks_quarter (quarter),
  KEY idx_rocks_owner (owner_user_id),
  CONSTRAINT fk_rocks_department FOREIGN KEY (department_id) REFERENCES departments (id),
  CONSTRAINT fk_rocks_owner FOREIGN KEY (owner_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rock_milestones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rock_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  due_date DATE NULL,
  done TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_milestone_rock FOREIGN KEY (rock_id) REFERENCES quarterly_rocks (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meetings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  meeting_type ENUM('level10', 'departmental', 'board') NOT NULL DEFAULT 'level10',
  department_id INT UNSIGNED NULL,
  scheduled_at DATETIME NOT NULL,
  facilitator_user_id INT UNSIGNED NULL,
  segue_notes TEXT NULL,
  headlines TEXT NULL,
  scorecard_notes TEXT NULL,
  rock_notes TEXT NULL,
  ids_notes TEXT NULL,
  rating DECIMAL(3, 1) NULL,
  rating_notes TEXT NULL,
  status ENUM('scheduled', 'in_progress', 'closed') NOT NULL DEFAULT 'scheduled',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_meetings_scheduled (scheduled_at),
  CONSTRAINT fk_meetings_department FOREIGN KEY (department_id) REFERENCES departments (id),
  CONSTRAINT fk_meetings_facilitator FOREIGN KEY (facilitator_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meeting_attendees (
  meeting_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (meeting_id, user_id),
  CONSTRAINT fk_attendee_meeting FOREIGN KEY (meeting_id) REFERENCES meetings (id) ON DELETE CASCADE,
  CONSTRAINT fk_attendee_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meeting_scorecards (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  meeting_id INT UNSIGNED NOT NULL,
  kpi_id INT UNSIGNED NOT NULL,
  measurement_id INT UNSIGNED NULL,
  status ENUM('green', 'yellow', 'red') NOT NULL,
  notes TEXT NULL,
  exception_flag TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_meeting_kpi (meeting_id, kpi_id),
  CONSTRAINT fk_mscore_meeting FOREIGN KEY (meeting_id) REFERENCES meetings (id) ON DELETE CASCADE,
  CONSTRAINT fk_mscore_kpi FOREIGN KEY (kpi_id) REFERENCES kpi_definitions (id),
  CONSTRAINT fk_mscore_measurement FOREIGN KEY (measurement_id) REFERENCES kpi_measurements (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE issues (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  department_id INT UNSIGNED NULL,
  kpi_id INT UNSIGNED NULL,
  owner_user_id INT UNSIGNED NULL,
  priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
  status ENUM('open', 'discussing', 'solved', 'dropped') NOT NULL DEFAULT 'open',
  identified_at DATE NULL,
  discussed_notes TEXT NULL,
  solution TEXT NULL,
  solved_at DATETIME NULL,
  carry_forward TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_issues_status (status),
  KEY idx_issues_owner (owner_user_id),
  KEY idx_issues_kpi (kpi_id),
  CONSTRAINT fk_issues_department FOREIGN KEY (department_id) REFERENCES departments (id),
  CONSTRAINT fk_issues_kpi FOREIGN KEY (kpi_id) REFERENCES kpi_definitions (id),
  CONSTRAINT fk_issues_owner FOREIGN KEY (owner_user_id) REFERENCES users (id),
  CONSTRAINT fk_issues_creator FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE todos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  assignee_user_id INT UNSIGNED NULL,
  department_id INT UNSIGNED NULL,
  due_date DATE NULL,
  status ENUM('open', 'done', 'dropped') NOT NULL DEFAULT 'open',
  issue_id INT UNSIGNED NULL,
  completed_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_todos_assignee (assignee_user_id, status),
  KEY idx_todos_due (due_date),
  CONSTRAINT fk_todos_assignee FOREIGN KEY (assignee_user_id) REFERENCES users (id),
  CONSTRAINT fk_todos_department FOREIGN KEY (department_id) REFERENCES departments (id),
  CONSTRAINT fk_todos_issue FOREIGN KEY (issue_id) REFERENCES issues (id),
  CONSTRAINT fk_todos_creator FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meeting_issues (
  meeting_id INT UNSIGNED NOT NULL,
  issue_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (meeting_id, issue_id),
  CONSTRAINT fk_mi_meeting FOREIGN KEY (meeting_id) REFERENCES meetings (id) ON DELETE CASCADE,
  CONSTRAINT fk_mi_issue FOREIGN KEY (issue_id) REFERENCES issues (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meeting_todos (
  meeting_id INT UNSIGNED NOT NULL,
  todo_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (meeting_id, todo_id),
  CONSTRAINT fk_mt_meeting FOREIGN KEY (meeting_id) REFERENCES meetings (id) ON DELETE CASCADE,
  CONSTRAINT fk_mt_todo FOREIGN KEY (todo_id) REFERENCES todos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accountability_chart (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  seat_title VARCHAR(160) NOT NULL,
  roles_responsibilities TEXT NULL,
  user_id INT UNSIGNED NULL,
  reports_to_id INT UNSIGNED NULL,
  department_id INT UNSIGNED NULL,
  sort_order INT NOT NULL DEFAULT 0,
  KEY idx_acct_reports (reports_to_id),
  CONSTRAINT fk_acct_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT fk_acct_reports FOREIGN KEY (reports_to_id) REFERENCES accountability_chart (id),
  CONSTRAINT fk_acct_department FOREIGN KEY (department_id) REFERENCES departments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE acquisitions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  target_company VARCHAR(180) NOT NULL,
  status ENUM('prospect', 'diligence', 'signed', 'integrating', 'complete') NOT NULL DEFAULT 'integrating',
  close_date DATE NULL,
  synergy_target DECIMAL(18, 2) NULL,
  synergy_realized DECIMAL(18, 2) NULL,
  owner_user_id INT UNSIGNED NULL,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_acq_owner FOREIGN KEY (owner_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE integration_milestones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  acquisition_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  due_date DATE NULL,
  percent_complete DECIMAL(5, 2) NOT NULL DEFAULT 0,
  status ENUM('not_started', 'in_progress', 'complete', 'blocked') NOT NULL DEFAULT 'not_started',
  owner_user_id INT UNSIGNED NULL,
  notes TEXT NULL,
  KEY idx_int_ms_acq (acquisition_id),
  CONSTRAINT fk_int_ms_acq FOREIGN KEY (acquisition_id) REFERENCES acquisitions (id) ON DELETE CASCADE,
  CONSTRAINT fk_int_ms_owner FOREIGN KEY (owner_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE strategic_goals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  horizon ENUM('vision', 'annual', 'quarter', 'long_term', 'budget') NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  metric VARCHAR(160) NULL,
  target_value VARCHAR(80) NULL,
  fiscal_year SMALLINT NULL,
  owner_user_id INT UNSIGNED NULL,
  status ENUM('active', 'achieved', 'at_risk', 'retired') NOT NULL DEFAULT 'active',
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_goals_horizon (horizon),
  CONSTRAINT fk_goals_owner FOREIGN KEY (owner_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE company_values (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(120) NOT NULL,
  description TEXT NULL,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sops (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(64) NOT NULL,
  title VARCHAR(200) NOT NULL,
  department_id INT UNSIGNED NULL,
  body MEDIUMTEXT NOT NULL,
  owner_user_id INT UNSIGNED NULL,
  version VARCHAR(20) NOT NULL DEFAULT '1.0',
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sops_code (code),
  CONSTRAINT fk_sops_department FOREIGN KEY (department_id) REFERENCES departments (id),
  CONSTRAINT fk_sops_owner FOREIGN KEY (owner_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(64) NOT NULL,
  entity_type VARCHAR(64) NOT NULL,
  entity_id VARCHAR(64) NULL,
  summary VARCHAR(255) NULL,
  before_json JSON NULL,
  after_json JSON NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_entity (entity_type, entity_id),
  KEY idx_audit_created (created_at),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  kind VARCHAR(40) NOT NULL,
  message VARCHAR(255) NOT NULL,
  link_path VARCHAR(190) NULL,
  dedupe_key VARCHAR(160) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at DATETIME NULL,
  UNIQUE KEY uq_notification_dedupe (dedupe_key),
  KEY idx_notification_user (user_id, read_at),
  CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cron_runs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  started_at DATETIME NOT NULL,
  finished_at DATETIME NULL,
  status VARCHAR(20) NOT NULL,
  message VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
