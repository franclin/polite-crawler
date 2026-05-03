CREATE DATABASE IF NOT EXISTS crawler_db;
USE crawler_db;

-- Table for crawled URLs
CREATE TABLE IF NOT EXISTS crawled_urls (
    id INT AUTO_INCREMENT PRIMARY KEY,
    url VARCHAR(2000) NOT NULL,
    domain VARCHAR(255) NOT NULL,
    status_code INT,
    content_length INT,
    title TEXT,
    crawled_at DATETIME NOT NULL,
    depth INT DEFAULT 0,
    error_message TEXT,
    INDEX idx_domain (domain),
    INDEX idx_crawled_at (crawled_at),
    UNIQUE KEY uk_url (url(255))
);

-- Table for crawl logs
CREATE TABLE IF NOT EXISTS crawl_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    domain VARCHAR(255) NOT NULL,
    url VARCHAR(2000),
    event_type VARCHAR(50),
    message TEXT,
    created_at DATETIME NOT NULL,
    INDEX idx_domain (domain)
);

-- Table for rate limit tracking
CREATE TABLE IF NOT EXISTS rate_limit_tracking (
    id INT AUTO_INCREMENT PRIMARY KEY,
    domain VARCHAR(255) NOT NULL,
    last_request_at DATETIME NOT NULL,
    request_count INT DEFAULT 1,
    UNIQUE KEY uk_domain (domain)
);