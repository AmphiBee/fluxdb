-- Setup MySQL replication for LudicrousDB testing
-- This script runs on container startup

-- Create replication user on primary
CREATE USER IF NOT EXISTS 'repl'@'%' IDENTIFIED BY 'replpass';
GRANT REPLICATION SLAVE ON *.* TO 'repl'@'%';

-- Create test database and tables
USE ludicrousdb_test;

-- WordPress-style tables for testing
CREATE TABLE IF NOT EXISTS wp_posts (
    ID bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    post_author bigint(20) unsigned NOT NULL DEFAULT '0',
    post_date datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
    post_title text NOT NULL,
    post_content longtext NOT NULL,
    post_status varchar(20) NOT NULL DEFAULT 'publish',
    PRIMARY KEY (ID),
    KEY post_author (post_author),
    KEY post_status (post_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wp_users (
    ID bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    user_login varchar(60) NOT NULL DEFAULT '',
    user_email varchar(100) NOT NULL DEFAULT '',
    user_registered datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
    PRIMARY KEY (ID),
    KEY user_login (user_login),
    KEY user_email (user_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Heartbeat table for lag detection
CREATE TABLE IF NOT EXISTS heartbeat (
    id int(11) NOT NULL AUTO_INCREMENT,
    ts datetime NOT NULL,
    server_id int(11) NOT NULL DEFAULT '0',
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert initial heartbeat
INSERT INTO heartbeat (ts, server_id) VALUES (NOW(), 1)
ON DUPLICATE KEY UPDATE ts = NOW();

-- Sample test data
INSERT INTO wp_users (user_login, user_email, user_registered) VALUES 
('testuser1', 'test1@example.com', NOW()),
('testuser2', 'test2@example.com', NOW());

INSERT INTO wp_posts (post_author, post_date, post_title, post_content, post_status) VALUES
(1, NOW(), 'Test Post 1', 'This is a test post for LudicrousDB', 'publish'),
(2, NOW(), 'Test Post 2', 'Another test post for database replication', 'publish');

FLUSH PRIVILEGES;