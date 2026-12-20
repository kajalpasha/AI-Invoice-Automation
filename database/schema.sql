CREATE DATABASE IF NOT EXISTS ai_invoice_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ai_invoice_demo;

CREATE TABLE IF NOT EXISTS invoices (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  original_filename VARCHAR(255) NOT NULL,
  stored_filename VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  file_size BIGINT UNSIGNED NOT NULL,
  vendor_name VARCHAR(255) NULL,
  invoice_number VARCHAR(120) NULL,
  invoice_date DATE NULL,
  due_date DATE NULL,
  currency CHAR(3) NULL,
  subtotal DECIMAL(14,2) NULL,
  tax_amount DECIMAL(14,2) NULL,
  total_amount DECIMAL(14,2) NULL,
  status ENUM('uploaded','processed','needs_review','failed') NOT NULL DEFAULT 'uploaded',
  extraction_json JSON NULL,
  extraction_provider VARCHAR(40) NULL,
  error_message TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_invoice_status (status),
  INDEX idx_invoice_date (invoice_date),
  INDEX idx_vendor (vendor_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS processing_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT UNSIGNED NULL,
  level ENUM('info','warning','error') NOT NULL DEFAULT 'info',
  message VARCHAR(500) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_log_invoice (invoice_id),
  CONSTRAINT fk_log_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
) ENGINE=InnoDB;
