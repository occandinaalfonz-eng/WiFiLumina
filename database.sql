-- WiFiLumina: Local ISP Subscriber Billing
-- Alfonz Nicolas Andina (BSIT-3B)

CREATE DATABASE IF NOT EXISTS andina_wifilumina;
USE andina_wifilumina;

DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS bills;
DROP TABLE IF EXISTS subscribers;
DROP TABLE IF EXISTS plans;
DROP TABLE IF EXISTS users;

-- Login accounts (billing staff and subscribers)
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('billing_staff','subscriber') NOT NULL DEFAULT 'subscriber'
);

CREATE TABLE plans (
  id INT AUTO_INCREMENT PRIMARY KEY,
  plan_name VARCHAR(50) NOT NULL UNIQUE,
  speed VARCHAR(20) NOT NULL,                      -- e.g. '25 Mbps'
  monthly_fee DECIMAL(10,2) NOT NULL CHECK (monthly_fee > 0),
  status ENUM('active','inactive') NOT NULL DEFAULT 'active'
);

CREATE TABLE subscribers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,                     -- one login per subscriber
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(100) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  address VARCHAR(255) NOT NULL,
  plan_id INT NOT NULL,
  account_status ENUM('active','disconnected') NOT NULL DEFAULT 'active',
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (plan_id) REFERENCES plans(id)
);

CREATE TABLE bills (
  id INT AUTO_INCREMENT PRIMARY KEY,
  subscriber_id INT NOT NULL,
  plan_id INT NOT NULL,
  billing_period DATE NOT NULL,                    -- first day of the month
  prorated_charge DECIMAL(10,2) NOT NULL DEFAULT 0.00 CHECK (prorated_charge >= 0),
  total_amount DECIMAL(10,2) NOT NULL CHECK (total_amount >= 0),
  due_date DATE NOT NULL,
  payment_status ENUM('unpaid','partially_paid','paid') NOT NULL DEFAULT 'unpaid',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (subscriber_id, billing_period),          -- no duplicate bill for the same month
  FOREIGN KEY (subscriber_id) REFERENCES subscribers(id),
  FOREIGN KEY (plan_id) REFERENCES plans(id)
);

CREATE TABLE payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  bill_id INT NOT NULL,
  subscriber_id INT NOT NULL,
  amount_paid DECIMAL(10,2) NOT NULL CHECK (amount_paid > 0),
  payment_date DATE NOT NULL,
  payment_method ENUM('cash','gcash','bank_transfer') NOT NULL,
  reference_number VARCHAR(50) UNIQUE,             -- optional for cash
  FOREIGN KEY (bill_id) REFERENCES bills(id),
  FOREIGN KEY (subscriber_id) REFERENCES subscribers(id)
);

-- ===== SAMPLE DATA =====
-- Replace each REPLACE_WITH_HASH using the PHP command below the SQL.
INSERT INTO users (username, password_hash, role) VALUES
 ('staff1',  'REPLACE_WITH_HASH', 'billing_staff'),
 ('maria',   'REPLACE_WITH_HASH', 'subscriber'),
 ('jose',    'REPLACE_WITH_HASH', 'subscriber'),
 ('ana',     'REPLACE_WITH_HASH', 'subscriber');

INSERT INTO plans (plan_name, speed, monthly_fee, status) VALUES
 ('Basic',    '10 Mbps', 799.00,  'active'),
 ('Standard', '25 Mbps', 999.00,  'active'),
 ('Premium',  '50 Mbps', 1499.00, 'active'),
 ('Legacy',   '5 Mbps',  499.00,  'inactive');

INSERT INTO subscribers (user_id, full_name, email, phone, address, plan_id, account_status) VALUES
 (2, 'Maria Santos', 'maria@example.com', '09171234567', 'Purok 1, Sta. Lumina', 2, 'active'),
 (3, 'Jose Reyes',   'jose@example.com',  '09181234567', 'Purok 2, Sta. Lumina', 3, 'active'),
 (4, 'Ana Cruz',     'ana@example.com',   '09191234567', 'Purok 3, Sta. Lumina', 1, 'active');

-- Dates are relative to today, so the tests stay valid whenever you import.
INSERT INTO bills (subscriber_id, plan_id, billing_period, prorated_charge, total_amount, due_date, payment_status) VALUES
 -- Maria: unpaid, due 45 days ago -> SHOULD appear in the overdue list (PASS)
 (1, 2, DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 2 MONTH),'%Y-%m-01'), 0.00, 999.00,
  DATE_SUB(CURDATE(), INTERVAL 45 DAY), 'unpaid'),
 -- Jose: unpaid, due only 10 days ago -> should NOT appear (not over 30 days)
 -- Prorated: 15 days on Standard (499.50) + 15 days on Premium (749.50) = 1249.00
 (2, 3, DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH),'%Y-%m-01'), 1249.00, 1249.00,
  DATE_SUB(CURDATE(), INTERVAL 10 DAY), 'unpaid'),
 -- Ana: old bill but PAID -> should NOT appear
 (3, 1, DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 3 MONTH),'%Y-%m-01'), 0.00, 799.00,
  DATE_SUB(CURDATE(), INTERVAL 60 DAY), 'paid');

INSERT INTO payments (bill_id, subscriber_id, amount_paid, payment_date, payment_method, reference_number) VALUES
 (3, 3, 799.00, DATE_SUB(CURDATE(), INTERVAL 55 DAY), 'gcash', 'GC-100001');

-- ===== RULES THAT SHOULD FAIL (keep commented so the import has no errors) =====
-- Negative fee, breaks monthly_fee > 0:
-- INSERT INTO plans (plan_name, speed, monthly_fee) VALUES ('Bad', '1 Mbps', -50);
-- Invalid role, breaks the ENUM:
-- INSERT INTO users (username, password_hash, role) VALUES ('x','h','hacker');
-- Second bill for the same month, breaks UNIQUE (subscriber_id, billing_period):
-- INSERT INTO bills (subscriber_id, plan_id, billing_period, total_amount, due_date)
--   VALUES (1, 2, DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 2 MONTH),'%Y-%m-01'), 999, CURDATE());

-- ===== OVERDUE QUERY (your PHP endpoint will use this idea) =====
-- SELECT s.full_name, b.total_amount, b.due_date
-- FROM bills b JOIN subscribers s ON s.id = b.subscriber_id
-- WHERE b.payment_status <> 'paid' AND b.due_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY);
-- Expected result: only Maria Santos.