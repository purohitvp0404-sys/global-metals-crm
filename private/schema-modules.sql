CREATE TABLE IF NOT EXISTS product_categories (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 metal_id INT UNSIGNED NOT NULL,
 name VARCHAR(120) NOT NULL, active TINYINT NOT NULL DEFAULT 1, archived_at DATETIME NULL,
 UNIQUE(metal_id,name), FOREIGN KEY(metal_id) REFERENCES metals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS grade_categories (
 grade_id INT UNSIGNED PRIMARY KEY,
 category_id INT UNSIGNED NOT NULL,
 FOREIGN KEY(grade_id) REFERENCES grades(id), FOREIGN KEY(category_id) REFERENCES product_categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS contact_categories (
 contact_id INT UNSIGNED NOT NULL, category_id INT UNSIGNED NOT NULL, direction ENUM('Buying','Selling','Brokerage','Machinery','Other') NOT NULL,
 PRIMARY KEY(contact_id,category_id,direction), KEY(category_id,contact_id),
 FOREIGN KEY(contact_id) REFERENCES contacts(id), FOREIGN KEY(category_id) REFERENCES product_categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS companies (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS meetings (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contact_id INT UNSIGNED NOT NULL, conference_id INT UNSIGNED NULL,
 owner_id INT UNSIGNED NOT NULL, title VARCHAR(180) NOT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL,
 location VARCHAR(255) NOT NULL, agenda TEXT NOT NULL, external_participants VARCHAR(500) NOT NULL,
 status ENUM('Scheduled','Completed','Cancelled') NOT NULL,
 visibility ENUM('Team','Private') NOT NULL DEFAULT 'Team', notification_minutes INT UNSIGNED NULL,
 metal_id INT UNSIGNED NULL, category_id INT UNSIGNED NULL, grade_id INT UNSIGNED NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY(starts_at,ends_at), KEY(contact_id), KEY(conference_id),
 FOREIGN KEY(contact_id) REFERENCES contacts(id), FOREIGN KEY(conference_id) REFERENCES conferences(id), FOREIGN KEY(owner_id) REFERENCES employees(id),
 FOREIGN KEY(metal_id) REFERENCES metals(id), FOREIGN KEY(category_id) REFERENCES product_categories(id), FOREIGN KEY(grade_id) REFERENCES grades(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS meeting_participants (
 meeting_id INT UNSIGNED NOT NULL, employee_id INT UNSIGNED NOT NULL,
 PRIMARY KEY(meeting_id,employee_id), KEY(employee_id,meeting_id),
 FOREIGN KEY(meeting_id) REFERENCES meetings(id), FOREIGN KEY(employee_id) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS interactions (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contact_id INT UNSIGNED NULL, company_id INT UNSIGNED NULL, meeting_id INT UNSIGNED NULL,
 employee_id INT UNSIGNED NOT NULL, occurred_at DATETIME NOT NULL,
 kind ENUM('Note','Phone call','WhatsApp','Physical meeting','Video call','Completed meeting') NOT NULL,
 subject VARCHAR(180) NOT NULL, notes TEXT NOT NULL, followup_id INT UNSIGNED NULL,
 metal_id INT UNSIGNED NULL, category_id INT UNSIGNED NULL, grade_id INT UNSIGNED NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY(contact_id,occurred_at), KEY(company_id,occurred_at), KEY(meeting_id),
 FOREIGN KEY(contact_id) REFERENCES contacts(id), FOREIGN KEY(company_id) REFERENCES companies(id), FOREIGN KEY(meeting_id) REFERENCES meetings(id),
 FOREIGN KEY(employee_id) REFERENCES employees(id), FOREIGN KEY(followup_id) REFERENCES followups(id),
 FOREIGN KEY(metal_id) REFERENCES metals(id), FOREIGN KEY(category_id) REFERENCES product_categories(id), FOREIGN KEY(grade_id) REFERENCES grades(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS interaction_revisions (
 interaction_id INT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL, employee_id INT UNSIGNED NOT NULL,
 snapshot TEXT NOT NULL, changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(interaction_id,revision), FOREIGN KEY(interaction_id) REFERENCES interactions(id),
 FOREIGN KEY(employee_id) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS mail_accounts (
 employee_id INT UNSIGNED PRIMARY KEY, address VARCHAR(190) NOT NULL, secret TEXT NOT NULL,
 signature TEXT NOT NULL, FOREIGN KEY(employee_id) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS mail_drafts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, employee_id INT UNSIGNED NOT NULL, interaction_id INT UNSIGNED NULL,
 contact_id INT UNSIGNED NULL, recipients TEXT NOT NULL, subject VARCHAR(180) NOT NULL, body TEXT NOT NULL,
 signature TEXT NOT NULL, approved_by INT UNSIGNED NULL, approval_hash CHAR(64) NULL,
 state ENUM('Draft','Approved','Sending','Sent','Uncertain') NOT NULL DEFAULT 'Draft',
 purpose ENUM('Thank you','Follow-up','Test') NOT NULL,
 sent_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(employee_id) REFERENCES employees(id), FOREIGN KEY(approved_by) REFERENCES employees(id),
 FOREIGN KEY(interaction_id) REFERENCES interactions(id), FOREIGN KEY(contact_id) REFERENCES contacts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS attachments (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, interaction_id INT UNSIGNED NULL, draft_id INT UNSIGNED NULL,
 employee_id INT UNSIGNED NOT NULL, filename VARCHAR(190) NOT NULL, mime VARCHAR(80) NOT NULL,
 contents MEDIUMBLOB NOT NULL, FOREIGN KEY(interaction_id) REFERENCES interactions(id), FOREIGN KEY(draft_id) REFERENCES mail_drafts(id),
 FOREIGN KEY(employee_id) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS crm_options (
 name VARCHAR(80) PRIMARY KEY, setting TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ai_usage (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, employee_id INT UNSIGNED NOT NULL, purpose VARCHAR(40) NOT NULL,
 model VARCHAR(80) NOT NULL, outcome VARCHAR(30) NOT NULL, input_tokens INT UNSIGNED NOT NULL DEFAULT 0,
 output_tokens INT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY(employee_id,created_at), FOREIGN KEY(employee_id) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS reminder_events (
 meeting_id INT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL, employee_id INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, push_state ENUM('Pending','Claimed','Sent','Failed') NOT NULL DEFAULT 'Pending',
 PRIMARY KEY(meeting_id,revision,employee_id), KEY(employee_id,created_at),
 FOREIGN KEY(meeting_id) REFERENCES meetings(id), FOREIGN KEY(employee_id) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS push_subscriptions (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, employee_id INT UNSIGNED NOT NULL,
 endpoint_hash CHAR(64) NOT NULL UNIQUE, subscription TEXT NOT NULL,
 FOREIGN KEY(employee_id) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS contact_business_types (
 contact_id INT UNSIGNED NOT NULL, direction ENUM('Buying','Selling','Brokerage','Machinery','Other') NOT NULL,
 name VARCHAR(120) NOT NULL, PRIMARY KEY(contact_id,direction,name), KEY(name,contact_id),
 FOREIGN KEY(contact_id) REFERENCES contacts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS contact_changes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contact_id INT UNSIGNED NOT NULL,
 employee_id INT UNSIGNED NOT NULL, employee_name VARCHAR(120) NOT NULL,
 changed_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 action ENUM('Created','Edited','Archived','Restored') NOT NULL,
 previous_values MEDIUMTEXT NULL, updated_values MEDIUMTEXT NOT NULL,
 KEY(contact_id,id), FOREIGN KEY(contact_id) REFERENCES contacts(id),
 FOREIGN KEY(employee_id) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
