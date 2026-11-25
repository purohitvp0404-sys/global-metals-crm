CREATE TABLE IF NOT EXISTS employees (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('Admin','Employee','Data Entry Executive') NOT NULL DEFAULT 'Employee',
 permission_overrides TEXT NULL,
 active TINYINT NOT NULL DEFAULT 1,
 must_change TINYINT NOT NULL DEFAULT 0,
 session_version INT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS metals (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL UNIQUE, active TINYINT NOT NULL DEFAULT 1, archived_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS grades (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, metal_id INT UNSIGNED NOT NULL,
 name VARCHAR(120) NOT NULL, active TINYINT NOT NULL DEFAULT 1, archived_at DATETIME NULL,
 UNIQUE(metal_id,name), FOREIGN KEY(metal_id) REFERENCES metals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS conferences (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(180) NOT NULL,
 start_date DATE NOT NULL, end_date DATE NOT NULL, city VARCHAR(120) NOT NULL, country VARCHAR(120) NOT NULL,
 venue VARCHAR(200) NOT NULL, notes TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS contacts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 first_name VARCHAR(120) NOT NULL, last_name VARCHAR(120) NOT NULL, designation VARCHAR(120) NOT NULL,
 company VARCHAR(190) NOT NULL, email VARCHAR(190) NOT NULL, secondary_email VARCHAR(190) NOT NULL,
 mobile VARCHAR(40) NOT NULL, telephone VARCHAR(40) NOT NULL, whatsapp VARCHAR(40) NOT NULL,
 website VARCHAR(255) NOT NULL, address VARCHAR(500) NOT NULL, city VARCHAR(120) NOT NULL,
 state VARCHAR(120) NOT NULL, country VARCHAR(120) NOT NULL, postal_code VARCHAR(30) NOT NULL,
 classification VARCHAR(100) NOT NULL, archived_at DATETIME NULL,
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NOT NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6), revision INT UNSIGNED NOT NULL DEFAULT 1,
 KEY(email), KEY(secondary_email), KEY(company), KEY(country), KEY(classification,created_at), KEY(created_at),
 FOREIGN KEY(created_by) REFERENCES employees(id), FOREIGN KEY(updated_by) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS contact_metals (
 contact_id INT UNSIGNED NOT NULL, metal_id INT UNSIGNED NOT NULL, direction ENUM('Buying','Selling','Brokerage','Machinery','Other') NOT NULL,
 PRIMARY KEY(contact_id,metal_id,direction), KEY(metal_id,contact_id),
 FOREIGN KEY(contact_id) REFERENCES contacts(id), FOREIGN KEY(metal_id) REFERENCES metals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS contact_products (
 contact_id INT UNSIGNED NOT NULL, grade_id INT UNSIGNED NOT NULL, direction ENUM('Buying','Selling','Brokerage','Machinery','Other') NOT NULL,
 PRIMARY KEY(contact_id,grade_id,direction), KEY(grade_id,contact_id),
 FOREIGN KEY(contact_id) REFERENCES contacts(id), FOREIGN KEY(grade_id) REFERENCES grades(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS contact_conferences (
 contact_id INT UNSIGNED NOT NULL, conference_id INT UNSIGNED NOT NULL,
 PRIMARY KEY(contact_id,conference_id), KEY(conference_id,contact_id),
 FOREIGN KEY(contact_id) REFERENCES contacts(id), FOREIGN KEY(conference_id) REFERENCES conferences(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS cards (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contact_id INT UNSIGNED NOT NULL,
 side ENUM('Front','Back') NOT NULL, mime VARCHAR(40) NOT NULL, image MEDIUMBLOB NOT NULL,
 uploaded_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(contact_id,side), FOREIGN KEY(contact_id) REFERENCES contacts(id), FOREIGN KEY(uploaded_by) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS opportunities (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contact_id INT UNSIGNED NOT NULL, grade_id INT UNSIGNED NOT NULL,
 direction ENUM('Buying','Selling') NOT NULL, monthly_mt DECIMAL(13,3), specifications TEXT NOT NULL,
 origin VARCHAR(150) NOT NULL, destination VARCHAR(150) NOT NULL, target_price VARCHAR(120) NOT NULL,
 pricing_basis ENUM('LME','Fixed price','Other') NOT NULL, payment_terms VARCHAR(255) NOT NULL,
 delivery_terms VARCHAR(255) NOT NULL, notes TEXT NOT NULL,
 FOREIGN KEY(contact_id) REFERENCES contacts(id), FOREIGN KEY(grade_id) REFERENCES grades(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS followups (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contact_id INT UNSIGNED NOT NULL, assigned_to INT UNSIGNED NOT NULL,
 due_date DATE NOT NULL, priority ENUM('Low','Normal','High') NOT NULL,
 status ENUM('New','Contacted','Negotiation','Active','On Hold','Closed') NOT NULL,
 notes TEXT NOT NULL, completed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY(completed_at,due_date), KEY(contact_id,status),
 FOREIGN KEY(contact_id) REFERENCES contacts(id), FOREIGN KEY(assigned_to) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS followup_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, followup_id INT UNSIGNED NOT NULL, employee_id INT UNSIGNED NOT NULL,
 snapshot TEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(followup_id) REFERENCES followups(id), FOREIGN KEY(employee_id) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS audit_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, employee_id INT UNSIGNED NULL, event VARCHAR(80) NOT NULL,
 entity VARCHAR(80) NOT NULL, entity_id INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(employee_id) REFERENCES employees(id), KEY(created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS login_limits (
 bucket CHAR(64) PRIMARY KEY, attempts INT UNSIGNED NOT NULL, expires BIGINT UNSIGNED NOT NULL,
 KEY(expires)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
