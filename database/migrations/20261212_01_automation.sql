-- Automation: bank alerts that confirm UPI payments, reminders by email, password reset links.
-- Safe to run twice.

CREATE TABLE IF NOT EXISTS bank_alerts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id       INT UNSIGNED NOT NULL,
    dedupe       CHAR(64) NOT NULL COMMENT 'the same alert arriving twice is stored once',
    ref          VARCHAR(40) NULL COMMENT 'UPI reference, when the bank includes it',
    amount       DECIMAL(10,2) NOT NULL,
    payer        VARCHAR(100) NULL,
    sender       VARCHAR(60) NOT NULL,
    message      VARCHAR(500) NOT NULL,
    status       ENUM('waiting','matched','duplicate') NOT NULL DEFAULT 'waiting',
    payment_id   INT UNSIGNED NULL,
    received_at  DATETIME NOT NULL,
    UNIQUE KEY uq_alert (gym_id, dedupe),
    KEY idx_alert_match (gym_id, status, amount, received_at),
    KEY idx_alert_payment (gym_id, payment_id),
    CONSTRAINT fk_alert_gym     FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_alert_payment FOREIGN KEY (gym_id, payment_id) REFERENCES payments(gym_id, id),
    CONSTRAINT chk_alert_amount CHECK (amount > 0),
    CONSTRAINT chk_alert_match  CHECK ((status = 'matched') = (payment_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_resets (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    token_hash  CHAR(64) NULL COMMENT 'only a hash is kept; NULL while someone still has to send the link',
    status      ENUM('asked','helped','sent','used') NOT NULL DEFAULT 'asked',
    expires_at  DATETIME NULL,
    ip          VARCHAR(45) NULL,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_reset_token (token_hash),
    KEY idx_reset_user (user_id, status, created_at),
    CONSTRAINT fk_reset_user  FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT chk_reset_sent CHECK (status IN ('asked','helped') OR (token_hash IS NOT NULL AND expires_at IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE reminders MODIFY channel ENUM('push','whatsapp','email') NULL COMMENT 'push and email are sent automatically';

UPDATE saas_plans SET description = 'Unlimited members and a bigger team' WHERE description = 'Unlimited members, up to 3 branches';
