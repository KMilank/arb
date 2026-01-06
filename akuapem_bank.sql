-- Akuapem Rural Bank - Database Schema
-- Created: 2025-12-23
-- Purpose: Complete banking system with users, accounts, transactions, loans, and audit logs

-- ============================================================================
-- DATABASE SETUP
-- ============================================================================

CREATE DATABASE IF NOT EXISTS akuapem_bank CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE akuapem_bank;

-- ============================================================================
-- USERS TABLE - Stores customer, staff, and admin accounts
-- ============================================================================

CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) DEFAULT NULL,
  email VARCHAR(255) UNIQUE,
  phone VARCHAR(20) UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('customer','staff','admin') NOT NULL DEFAULT 'customer',
  is_verified TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  verification_code VARCHAR(128) DEFAULT NULL,
  security_question VARCHAR(255) DEFAULT NULL,
  security_answer_hash VARCHAR(255) DEFAULT NULL,
  date_of_birth DATE DEFAULT NULL,
  address_line1 VARCHAR(255) DEFAULT NULL,
  address_line2 VARCHAR(255) DEFAULT NULL,
  id_number VARCHAR(50) DEFAULT NULL,
  occupation VARCHAR(100) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  last_login TIMESTAMP NULL DEFAULT NULL,
  INDEX (email),
  INDEX (phone),
  INDEX (role),
  INDEX (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- ACCOUNTS TABLE - Bank accounts for customers
-- ============================================================================

CREATE TABLE accounts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  account_number CHAR(10) NOT NULL UNIQUE,
  account_type ENUM('savings','current','business') NOT NULL DEFAULT 'savings',
  currency CHAR(3) NOT NULL DEFAULT 'GHS',
  balance DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  status ENUM('active','closed','suspended') NOT NULL DEFAULT 'active',
  opening_balance DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  opened_date DATE NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX (account_number),
  INDEX (status),
  INDEX (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- TRANSACTIONS TABLE - All transactions and ledger entries
-- ============================================================================

CREATE TABLE transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_from_id BIGINT UNSIGNED NULL,
  account_to_id BIGINT UNSIGNED NULL,
  amount DECIMAL(14,2) NOT NULL CHECK (amount > 0),
  transaction_type ENUM('transfer','deposit','withdrawal','bill_payment','loan_payment','fee','interest') NOT NULL,
  status ENUM('pending','completed','failed','reversed') NOT NULL DEFAULT 'pending',
  reference VARCHAR(128) NOT NULL UNIQUE,
  narration VARCHAR(255) DEFAULT NULL,
  recipient_name VARCHAR(255) DEFAULT NULL,
  recipient_bank VARCHAR(100) DEFAULT NULL,
  fee_applied DECIMAL(10,2) DEFAULT 0.00,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at TIMESTAMP NULL DEFAULT NULL,
  reversed_at TIMESTAMP NULL DEFAULT NULL,
  FOREIGN KEY (account_from_id) REFERENCES accounts(id) ON DELETE SET NULL,
  FOREIGN KEY (account_to_id) REFERENCES accounts(id) ON DELETE SET NULL,
  INDEX (created_at),
  INDEX (status),
  INDEX (transaction_type),
  INDEX (reference),
  INDEX (account_from_id),
  INDEX (account_to_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- LOANS TABLE - Loan requests and approvals
-- ============================================================================

CREATE TABLE loans (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED DEFAULT NULL,
  loan_type ENUM('personal','business','agricultural','micro') NOT NULL DEFAULT 'personal',
  principal_amount DECIMAL(14,2) NOT NULL CHECK (principal_amount > 0),
  term_months INT NOT NULL CHECK (term_months > 0),
  interest_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  monthly_installment DECIMAL(14,2) DEFAULT NULL,
  total_interest DECIMAL(14,2) DEFAULT NULL,
  status ENUM('pending','approved','rejected','needs_info','disbursed','completed','defaulted') NOT NULL DEFAULT 'pending',
  purpose TEXT DEFAULT NULL,
  requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at TIMESTAMP NULL DEFAULT NULL,
  processed_by BIGINT UNSIGNED NULL,
  approval_notes TEXT DEFAULT NULL,
  disbursed_at TIMESTAMP NULL DEFAULT NULL,
  next_payment_date DATE DEFAULT NULL,
  payments_completed INT DEFAULT 0,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE SET NULL,
  FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX (status),
  INDEX (requested_at),
  INDEX (user_id),
  INDEX (loan_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- LOAN PAYMENTS TABLE - Track individual loan installments
-- ============================================================================

CREATE TABLE loan_payments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  loan_id BIGINT UNSIGNED NOT NULL,
  payment_number INT NOT NULL,
  payment_amount DECIMAL(14,2) NOT NULL,
  principal_portion DECIMAL(14,2) NOT NULL,
  interest_portion DECIMAL(14,2) NOT NULL,
  status ENUM('pending','paid','partial','overdue') NOT NULL DEFAULT 'pending',
  due_date DATE NOT NULL,
  paid_date DATE DEFAULT NULL,
  transaction_id BIGINT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE CASCADE,
  FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE SET NULL,
  INDEX (loan_id),
  INDEX (status),
  INDEX (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- SESSIONS TABLE - Authentication tokens and session management
-- ============================================================================

CREATE TABLE sessions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  token VARCHAR(255) NOT NULL UNIQUE,
  user_agent VARCHAR(255) DEFAULT NULL,
  ip_address VARCHAR(45) DEFAULT NULL,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX (expires_at),
  INDEX (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- AUDIT LOGS TABLE - Track all system actions
-- ============================================================================

CREATE TABLE audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  action VARCHAR(128) NOT NULL,
  entity_type VARCHAR(64) DEFAULT NULL,
  entity_id BIGINT UNSIGNED DEFAULT NULL,
  old_values JSON DEFAULT NULL,
  new_values JSON DEFAULT NULL,
  ip_address VARCHAR(45) DEFAULT NULL,
  user_agent VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX (user_id),
  INDEX (created_at),
  INDEX (action),
  INDEX (entity_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- BENEFICIARIES TABLE - Saved recipient accounts
-- ============================================================================

CREATE TABLE beneficiaries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  beneficiary_name VARCHAR(255) NOT NULL,
  account_number VARCHAR(20) NOT NULL,
  bank_name VARCHAR(100) DEFAULT NULL,
  account_type ENUM('own','other') NOT NULL DEFAULT 'other',
  is_favorite TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX (user_id),
  UNIQUE KEY unique_beneficiary (user_id, account_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- SAMPLE DATA
-- ============================================================================

-- Insert admin user
INSERT INTO users (first_name, last_name, email, phone, password_hash, role, is_verified)
VALUES ('Admin', 'User', 'admin@akuapembank.com', '+233500000000', '$2y$10$ZN2qFfOO1Vv5VGV5P5lh5O5lh5O5lh5O5lh5O5lh5O5lh5O5lh5O5', 'admin', 1);

-- Insert sample customers
INSERT INTO users (first_name, last_name, email, phone, password_hash, role, is_verified, date_of_birth)
VALUES 
  ('Kwame', 'Mensah', 'kwame@example.com', '+233241234567', '$2y$10$ZN2qFfOO1Vv5VGV5P5lh5O5lh5O5lh5O5lh5O5lh5O5lh5O5lh5O5', 'customer', 1, '1990-05-15'),
  ('Ama', 'Owusu', 'ama@example.com', '+233501234567', '$2y$10$ZN2qFfOO1Vv5VGV5P5lh5O5lh5O5lh5O5lh5O5lh5O5lh5O5lh5O5', 'customer', 1, '1995-08-22'),
  ('Kofi', 'Asante', 'kofi@example.com', '+233551234567', '$2y$10$ZN2qFfOO1Vv5VGV5P5lh5O5lh5O5lh5O5lh5O5lh5O5lh5O5lh5O5', 'customer', 1, '1992-03-10');

-- Insert sample accounts
INSERT INTO accounts (user_id, account_number, balance, opening_balance, opened_date)
VALUES 
  (2, '0000000001', 5000.00, 5000.00, '2024-01-15'),
  (3, '0000000002', 12500.00, 10000.00, '2024-02-20'),
  (4, '0000000003', 3200.00, 3200.00, '2024-03-10');

-- Insert sample transactions
INSERT INTO transactions (account_from_id, account_to_id, amount, transaction_type, status, reference, narration, created_at, completed_at)
VALUES 
  (1, 2, 500.00, 'transfer', 'completed', 'TRF-20241215001', 'Salary payment', NOW(), NOW()),
  (2, NULL, 120.00, 'bill_payment', 'completed', 'BILL-20241215001', 'ECG electricity payment', NOW(), NOW()),
  (3, 1, 250.00, 'transfer', 'completed', 'TRF-20241215002', 'Loan repayment', NOW(), NOW());

-- Insert sample loans
INSERT INTO loans (user_id, account_id, loan_type, principal_amount, term_months, interest_rate, monthly_installment, total_interest, status, purpose, requested_at, processed_at, processed_by)
VALUES 
  (2, 1, 'personal', 5000.00, 12, 18.00, 484.00, 812.00, 'approved', 'Emergency funding', NOW(), NOW(), 1),
  (3, 2, 'business', 15000.00, 24, 16.00, 715.00, 2160.00, 'pending', 'Business expansion', NOW(), NULL, NULL);

-- Insert sample loan payments
INSERT INTO loan_payments (loan_id, payment_number, payment_amount, principal_portion, interest_portion, due_date, status)
VALUES 
  (1, 1, 484.00, 401.00, 83.00, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'pending'),
  (1, 2, 484.00, 403.00, 81.00, DATE_ADD(CURDATE(), INTERVAL 60 DAY), 'pending');

-- Insert sample beneficiaries
INSERT INTO beneficiaries (user_id, beneficiary_name, account_number, bank_name, account_type, is_favorite)
VALUES 
  (2, 'Ama Owusu', '0000000002', 'Akuapem Rural Bank', 'own', 1),
  (2, 'John Smith', '1234567890', 'GT Bank', 'other', 0),
  (3, 'Kwame Mensah', '0000000001', 'Akuapem Rural Bank', 'own', 1);

-- ============================================================================
-- COMMON QUERIES FOR THE APPLICATION
-- ============================================================================

-- Sign-in: Get user and verify password
-- SELECT id, password_hash, role, is_verified FROM users WHERE email = ? OR phone = ? LIMIT 1;

-- Get customer dashboard metrics
-- SELECT 
--   (SELECT COUNT(*) FROM users WHERE role = 'customer') as total_customers,
--   (SELECT COUNT(*) FROM accounts WHERE status = 'active') as active_accounts,
--   (SELECT COUNT(*) FROM loans WHERE status = 'pending') as pending_loans,
--   (SELECT COUNT(*) FROM transactions WHERE DATE(created_at) = CURDATE()) as today_transactions;

-- Get customer account details with balance
-- SELECT a.id, a.account_number, a.account_type, a.balance, a.status, u.first_name, u.last_name
-- FROM accounts a
-- JOIN users u ON u.id = a.user_id
-- WHERE a.user_id = ? AND a.status = 'active';

-- Get transaction history for a customer
-- SELECT t.id, t.amount, t.transaction_type, t.status, t.reference, t.narration, t.created_at,
--        u_from.first_name as from_name, a_from.account_number as from_account,
--        u_to.first_name as to_name, a_to.account_number as to_account
-- FROM transactions t
-- LEFT JOIN accounts a_from ON t.account_from_id = a_from.id
-- LEFT JOIN users u_from ON a_from.user_id = u_from.id
-- LEFT JOIN accounts a_to ON t.account_to_id = a_to.id
-- LEFT JOIN users u_to ON a_to.user_id = u_to.id
-- WHERE (t.account_from_id IN (SELECT id FROM accounts WHERE user_id = ?) 
--    OR t.account_to_id IN (SELECT id FROM accounts WHERE user_id = ?))
-- ORDER BY t.created_at DESC LIMIT 50;

-- Staff: List pending loan applications
-- SELECT l.id, l.user_id, l.loan_type, l.principal_amount, l.term_months, l.status, l.requested_at,
--        u.first_name, u.last_name, u.email, u.phone
-- FROM loans l
-- JOIN users u ON u.id = l.user_id
-- WHERE l.status = 'pending'
-- ORDER BY l.requested_at ASC;

-- Get registered customers for staff portal
-- SELECT u.id, u.first_name, u.last_name, u.email, u.phone, COUNT(a.id) as account_count, 
--        u.created_at, MAX(u.last_login) as last_login
-- FROM users u
-- LEFT JOIN accounts a ON u.id = a.user_id
-- WHERE u.role = 'customer'
-- GROUP BY u.id
-- ORDER BY u.created_at DESC;

-- Dashboard: Monthly transaction volume
-- SELECT DATE_TRUNC(created_at, MONTH) as month, COUNT(*) as transaction_count, SUM(amount) as total_amount
-- FROM transactions
-- WHERE status = 'completed'
-- GROUP BY DATE_TRUNC(created_at, MONTH)
-- ORDER BY month DESC;

-- ============================================================================
-- TRIGGERS AND PROCEDURES (Optional - Advanced)
-- ============================================================================

-- Auto-generate monthly loan payment schedules
-- DELIMITER //
-- CREATE PROCEDURE generate_loan_schedule(IN loan_id INT)
-- BEGIN
--   DECLARE i INT DEFAULT 1;
--   DECLARE term INT;
--   DECLARE monthly_payment DECIMAL(14,2);
--   
--   SELECT term_months, monthly_installment INTO term, monthly_payment FROM loans WHERE id = loan_id;
--   
--   WHILE i <= term DO
--     INSERT INTO loan_payments (loan_id, payment_number, payment_amount, principal_portion, interest_portion, due_date)
--     VALUES (loan_id, i, monthly_payment, 0, 0, DATE_ADD(CURDATE(), INTERVAL (i * 30) DAY));
--     SET i = i + 1;
--   END WHILE;
-- END //
-- DELIMITER ;

-- ============================================================================
-- END OF DATABASE SCHEMA
-- ============================================================================
