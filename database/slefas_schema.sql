-- SLEFAS database schema for MySQL/MariaDB.
-- This file creates structure and approved expense categories only.
-- It contains no user accounts, passwords, expenses, budgets, or notifications.
-- Import this file into a fresh empty database; do not use it to overwrite live data.

SET NAMES utf8mb4;

-- USERS: one row per SLEFAS student or administrator.
CREATE TABLE users (
    user_id INT NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL,
    email VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student', 'admin') DEFAULT 'student',
    account_status ENUM('active', 'inactive') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY username (username),
    UNIQUE KEY email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- CATEGORIES: the nine approved overall expense categories.
CREATE TABLE categories (
    category_id INT NOT NULL AUTO_INCREMENT,
    category_name VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (category_id),
    UNIQUE KEY category_name (category_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- EXPENSES: student expense records linked to users and categories.
-- total_amount is calculated and stored from quantity * unit_price.
CREATE TABLE expenses (
    expense_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    category_id INT NOT NULL,
    item_name VARCHAR(150) NOT NULL,
    quantity DECIMAL(10,2) NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    total_amount DECIMAL(12,2)
        GENERATED ALWAYS AS (quantity * unit_price) STORED,
    unit_of_measure VARCHAR(30) DEFAULT NULL,
    expense_date DATE NOT NULL,
    description TEXT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (expense_id),
    KEY user_id (user_id),
    KEY category_id (category_id),
    CONSTRAINT expenses_ibfk_1 FOREIGN KEY (user_id)
        REFERENCES users (user_id),
    CONSTRAINT expenses_ibfk_2 FOREIGN KEY (category_id)
        REFERENCES categories (category_id),
    CONSTRAINT chk_quantity CHECK (quantity > 0),
    CONSTRAINT chk_unit_price CHECK (unit_price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- BUDGETS: one overall monthly budget per student and calendar month.
CREATE TABLE budgets (
    budget_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    budget_month DATE NOT NULL,
    budget_amount DECIMAL(12,2) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (budget_id),
    UNIQUE KEY user_id (user_id, budget_month),
    CONSTRAINT budgets_ibfk_1 FOREIGN KEY (user_id)
        REFERENCES users (user_id),
    CONSTRAINT chk_budget_amount CHECK (budget_amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- NOTIFICATIONS: reminders and account updates shown to a student.
CREATE TABLE notifications (
    notification_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    notification_type VARCHAR(50) NOT NULL,
    message TEXT NOT NULL,
    scheduled_for DATE DEFAULT NULL,
    reference_month DATE DEFAULT NULL,
    status ENUM('unread', 'read') DEFAULT 'unread',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id),
    UNIQUE KEY user_id (user_id, notification_type, scheduled_for),
    CONSTRAINT notifications_ibfk_1 FOREIGN KEY (user_id)
        REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- PASSWORD_RESET_TOKENS: hashed, single-use password reset tokens.
CREATE TABLE password_reset_tokens (
    token_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (token_id),
    KEY user_id (user_id),
    CONSTRAINT password_reset_tokens_ibfk_1 FOREIGN KEY (user_id)
        REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- Approved category seed rows. These are configuration data, not student data.
INSERT INTO categories (category_id, category_name) VALUES
    (1, 'Food'),
    (2, 'Transportation'),
    (3, 'Accommodation'),
    (4, 'Internet and Data'),
    (5, 'Learning Materials'),
    (6, 'Healthcare'),
    (7, 'Entertainment'),
    (8, 'Personal Care'),
    (9, 'Other Expenses');
