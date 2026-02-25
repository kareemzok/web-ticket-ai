CREATE DATABASE IF NOT EXISTS web_ticket CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE web_ticket;

CREATE TABLE IF NOT EXISTS tickets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requester_name VARCHAR(120) NULL,
    requester_email VARCHAR(180) NULL,
    subject VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    raw_text LONGTEXT NOT NULL,
    normalized_hash CHAR(40) NOT NULL,
    category VARCHAR(60) NOT NULL,
    severity VARCHAR(20) NOT NULL,
    routing_team VARCHAR(120) NOT NULL,
    suggested_response TEXT NOT NULL,
    extracted_fields JSON NULL,
    missing_fields JSON NULL,
    quality_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
    duplicate_of INT UNSIGNED NULL,
    duplicate_score DECIMAL(5,2) NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'new',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_duplicate_ticket FOREIGN KEY (duplicate_of) REFERENCES tickets(id) ON DELETE SET NULL,
    INDEX idx_ticket_created (created_at),
    INDEX idx_ticket_category (category),
    INDEX idx_ticket_severity (severity),
    INDEX idx_ticket_status (status),
    INDEX idx_ticket_hash (normalized_hash)
);

