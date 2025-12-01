CREATE TABLE IF NOT EXISTS expenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    amount DECIMAL(15,2) NOT NULL,
    category VARCHAR(100) NOT NULL,
    date DATE NOT NULL,
    note VARCHAR(255),
    currency CHAR(3) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_date (date),
    INDEX idx_currency (currency)
);

CREATE TABLE IF NOT EXISTS settings (
    id TINYINT PRIMARY KEY DEFAULT 1,
    default_currency CHAR(3) NOT NULL DEFAULT 'USD'
);

INSERT INTO settings (id, default_currency)
VALUES (1, 'USD')
ON DUPLICATE KEY UPDATE default_currency = default_currency;

CREATE TABLE IF NOT EXISTS exchange_rates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    base_currency CHAR(3) NOT NULL,
    target_currency CHAR(3) NOT NULL,
    rate DECIMAL(18,8) NOT NULL,
    rate_date DATE NOT NULL,
    UNIQUE KEY uq_rate (base_currency, target_currency, rate_date)
);
