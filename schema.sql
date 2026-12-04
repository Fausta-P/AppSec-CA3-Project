-- Shoes4You database schema + sample data
-- Import this in phpMyAdmin (Import tab) or run:  mysql -u root -p < schema.sql

DROP DATABASE IF EXISTS shoes4you;
CREATE DATABASE shoes4you CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE shoes4you;

-- User Table (customers and admins)
CREATE TABLE users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Product Table
CREATE TABLE products (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    brand       VARCHAR(100) NOT NULL,
    description TEXT,
    size        VARCHAR(20)  NOT NULL,
    price       DECIMAL(10,2) NOT NULL,
    stock       INT NOT NULL DEFAULT 0,
    image_url   VARCHAR(255) DEFAULT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Orders placed by customers
CREATE TABLE orders (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    total      DECIMAL(10,2) NOT NULL,
    status     ENUM('pending', 'paid') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Line items for each order (price is copied so history stays correct if a product changes)
CREATE TABLE order_items (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    order_id   INT NOT NULL,
    product_id INT NULL,
    product_name VARCHAR(150) NOT NULL,
    quantity   INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
);

-- Transactions recorded by the dummy payment gateway
CREATE TABLE payments (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    order_id       INT NOT NULL,
    transaction_ref VARCHAR(40) NOT NULL UNIQUE,
    amount         DECIMAL(10,2) NOT NULL,
    card_last4     CHAR(4) NOT NULL,
    status         ENUM('approved', 'declined') NOT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
);

-- Sample users
--   admin@shoes4you.com    / admin123
--   customer@example.com   / customer123
INSERT INTO users (name, email, password_hash, role) VALUES
('Site Admin',    'admin@shoes4you.com',  '$2y$10$6mnjay1/BjwjK4xH0gPBAuh72rK31ZTOB.dpQOjwLllkFyoBQiznK', 'admin'),
('Jane Customer', 'customer@example.com', '$2y$10$fgYT6QmtXhGCGlRFqKy4qOMAblgcRnfAsfqUkFMH588AYkK8XMRvq', 'customer');

-- Sample products
INSERT INTO products (name, brand, description, size, price, stock) VALUES
('Air Runner 2',      'Stride',   'Lightweight running shoe with breathable mesh upper.',  'UK 8',  79.99, 12),
('Classic Court',     'Baseline', 'White leather tennis-style trainer.',                  'UK 9',  59.50, 20),
('Trail Blazer GTX',  'Summit',   'Waterproof hiking shoe with grippy outsole.',          'UK 10', 119.00, 6),
('City Loafer',       'Oxford & Co', 'Brown suede slip-on loafer for smart casual wear.', 'UK 7',  65.00, 8),
('Canvas Low',        'Strand',   'Everyday canvas low-top in navy.',                     'UK 6',  34.99, 30),
('Chelsea Boot',      'Oxford & Co', 'Black leather Chelsea boot with elastic sides.',    'UK 9',  95.00, 5);

CREATE TABLE login_attempts (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(150) NOT NULL,
    ip           VARCHAR(45)  NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email_ip_time (email, ip, attempted_at)
);
-- SS-07: security audit log (append-only).
-- Unlike login_attempts above (a throttle counter that is deleted on success and
-- after lockout), rows here are never deleted by the application.
--  * user_id has NO foreign key on purpose: deleting a user must not delete their history.
--  * The triggers refuse UPDATE and DELETE, so even a bug or SQL injection in the
--    app cannot erase or edit entries. (TRUNCATE/DROP need higher privileges: see note below.)
CREATE TABLE security_log (
    id         BIGINT AUTO_INCREMENT PRIMARY KEY,
    event_type VARCHAR(30)  NOT NULL,   -- login_success, login_failure, login_locked, logout, session_timeout
    user_id    INT          NULL,       -- NULL when the email matched no account
    email      VARCHAR(150) NULL,       -- email as typed (lower-cased)
    ip         VARCHAR(45)  NOT NULL,
    user_agent VARCHAR(255) NULL,
    details    VARCHAR(255) NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_event_time (event_type, created_at),
    INDEX idx_ip_time    (ip, created_at),
    INDEX idx_email_time (email, created_at)
);

DELIMITER $$
CREATE TRIGGER security_log_no_update BEFORE UPDATE ON security_log
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'security_log is append-only';
END$$
CREATE TRIGGER security_log_no_delete BEFORE DELETE ON security_log
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'security_log is append-only';
END$$
DELIMITER ;

-- Production note: do not run the app as MySQL "root". Create a dedicated user and give it
-- only what it needs on this table, so it also cannot TRUNCATE or DROP the log:
--   GRANT SELECT, INSERT ON shoes4you.security_log TO 'shoes_app'@'localhost';
--   (plus normal SELECT/INSERT/UPDATE/DELETE on the other tables)