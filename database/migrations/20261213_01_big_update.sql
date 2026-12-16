-- Offers, pauses and holidays, corrections, expenses, day closing, enquiries, Wi-Fi presence,
-- sales, lockers, classes, machines, workouts, and undoing a platform payment.

ALTER TABLE members
    ADD COLUMN starts_on    DATE NULL COMMENT 'when the running plan begins; later than today = not started yet' AFTER expires_on,
    ADD COLUMN paused_from  DATE NULL AFTER starts_on,
    ADD COLUMN paused_till  DATE NULL AFTER paused_from,
    ADD COLUMN pay_by       DATE NULL COMMENT 'the day they promised to clear their dues, set by staff' AFTER due_amount,
    ADD COLUMN referred_by  INT UNSIGNED NULL COMMENT 'the member who brought them' AFTER source,
    ADD KEY idx_member_payby (gym_id, pay_by),
    ADD KEY idx_member_ref (gym_id, referred_by),
    ADD CONSTRAINT fk_member_referrer FOREIGN KEY (gym_id, referred_by) REFERENCES members(gym_id, id);

ALTER TABLE memberships
    ADD COLUMN extra_days      SMALLINT NOT NULL DEFAULT 0 COMMENT 'sum of plan_days: holidays, pauses, free days' AFTER end_date,
    ADD COLUMN valid_till      DATE GENERATED ALWAYS AS (end_date + INTERVAL extra_days DAY) STORED COMMENT 'the real last day' AFTER extra_days,
    ADD COLUMN discount_reason VARCHAR(120) NULL AFTER discount,
    ADD COLUMN offer_id        INT UNSIGNED NULL AFTER discount_reason,
    ADD COLUMN cancel_reason   VARCHAR(255) NULL AFTER status,
    ADD COLUMN cancelled_by    INT UNSIGNED NULL AFTER cancel_reason,
    ADD COLUMN cancelled_at    DATETIME NULL AFTER cancelled_by,
    ADD KEY idx_ms_valid (gym_id, member_id, status, valid_till),
    ADD CONSTRAINT fk_ms_canceller FOREIGN KEY (cancelled_by) REFERENCES users(id);

ALTER TABLE attendance MODIFY COLUMN method ENUM('manual','qr','self','wifi') NOT NULL DEFAULT 'manual';

ALTER TABLE subscription_payments
    ADD COLUMN status      ENUM('completed','void') NOT NULL DEFAULT 'completed' AFTER method,
    ADD COLUMN void_reason VARCHAR(255) NULL AFTER notes,
    ADD COLUMN voided_by   INT UNSIGNED NULL AFTER void_reason,
    ADD COLUMN voided_at   DATETIME NULL AFTER voided_by;

ALTER TABLE join_requests
    ADD COLUMN kind        ENUM('new','details') NOT NULL DEFAULT 'new' COMMENT 'details = an existing member filled in their own details' AFTER gym_id,
    ADD COLUMN referred_by INT UNSIGNED NULL AFTER preferred_plan_id;

CREATE TABLE IF NOT EXISTS offers (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id      INT UNSIGNED NOT NULL,
    name        VARCHAR(80) NOT NULL,
    kind        ENUM('percent','flat','days') NOT NULL,
    value       DECIMAL(10,2) NOT NULL COMMENT 'percent off, rupees off, or free days',
    plan_id     INT UNSIGNED NULL COMMENT 'NULL = every plan',
    starts_on   DATE NULL,
    ends_on     DATE NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_offer_tenant (gym_id, id),
    KEY idx_offer_plan (gym_id, plan_id),
    CONSTRAINT fk_offer_gym     FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_offer_plan    FOREIGN KEY (gym_id, plan_id) REFERENCES membership_plans(gym_id, id),
    CONSTRAINT fk_offer_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT chk_offer_name   CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    CONSTRAINT chk_offer_value  CHECK (value > 0 AND (kind <> 'percent' OR value <= 100) AND (kind <> 'days' OR value <= 365)),
    CONSTRAINT chk_offer_dates  CHECK (ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS holidays (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id      INT UNSIGNED NOT NULL,
    name        VARCHAR(80) NOT NULL,
    from_date   DATE NOT NULL,
    to_date     DATE NOT NULL,
    members     INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'how many plans were extended',
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    undone_at   DATETIME NULL,
    UNIQUE KEY uq_holiday_tenant (gym_id, id),
    CONSTRAINT fk_holiday_gym     FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_holiday_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT chk_holiday_dates  CHECK (to_date >= from_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plan_days (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id         INT UNSIGNED NOT NULL,
    member_id      INT UNSIGNED NOT NULL,
    membership_id  INT UNSIGNED NOT NULL,
    kind           ENUM('gift','holiday','pause','offer','referral','transfer') NOT NULL,
    days           SMALLINT NOT NULL,
    from_date      DATE NULL COMMENT 'pauses: first day away',
    to_date        DATE NULL COMMENT 'pauses: last day away',
    holiday_id     INT UNSIGNED NULL,
    reason         VARCHAR(160) NULL,
    created_by     INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL,
    undone_by      INT UNSIGNED NULL,
    undone_at      DATETIME NULL,
    KEY idx_days_member (gym_id, member_id, kind),
    KEY idx_days_ms (gym_id, membership_id),
    KEY idx_days_holiday (gym_id, holiday_id),
    CONSTRAINT fk_days_gym     FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_days_member  FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id),
    CONSTRAINT fk_days_ms      FOREIGN KEY (gym_id, membership_id) REFERENCES memberships(gym_id, id),
    CONSTRAINT fk_days_holiday FOREIGN KEY (gym_id, holiday_id) REFERENCES holidays(gym_id, id),
    CONSTRAINT fk_days_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS expenses (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id       INT UNSIGNED NOT NULL,
    spent_on     DATE NOT NULL,
    category     VARCHAR(40) NOT NULL,
    amount       DECIMAL(10,2) NOT NULL,
    method       ENUM('cash','upi','card','bank') NOT NULL DEFAULT 'cash',
    note         VARCHAR(160) NULL,
    repeats      TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'added again by itself on the same day every month',
    repeat_of    INT UNSIGNED NULL,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL,
    void_reason  VARCHAR(160) NULL,
    voided_by    INT UNSIGNED NULL,
    voided_at    DATETIME NULL,
    UNIQUE KEY uq_expense_tenant (gym_id, id),
    UNIQUE KEY uq_expense_repeat (gym_id, repeat_of, spent_on),
    KEY idx_expense_day (gym_id, spent_on),
    CONSTRAINT fk_expense_gym     FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_expense_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_expense_voider  FOREIGN KEY (voided_by) REFERENCES users(id),
    CONSTRAINT chk_expense_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cash_closings (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id      INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL COMMENT 'whose cash was counted',
    day         DATE NOT NULL,
    expected    DECIMAL(10,2) NOT NULL,
    counted     DECIMAL(10,2) NOT NULL,
    note        VARCHAR(160) NULL,
    closed_by   INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_closing (gym_id, user_id, day),
    CONSTRAINT fk_closing_gym  FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_closing_user FOREIGN KEY (gym_id, user_id) REFERENCES users(gym_id, id),
    CONSTRAINT fk_closing_by   FOREIGN KEY (closed_by) REFERENCES users(id),
    CONSTRAINT chk_closing_counted CHECK (counted >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id      INT UNSIGNED NOT NULL,
    name        VARCHAR(80) NOT NULL,
    price       DECIMAL(10,2) NOT NULL,
    stock       INT NULL COMMENT 'NULL = not counted',
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_product_tenant (gym_id, id),
    CONSTRAINT fk_product_gym   FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT chk_product_name CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    CONSTRAINT chk_product_price CHECK (price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sales (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id       INT UNSIGNED NOT NULL,
    product_id   INT UNSIGNED NULL,
    item         VARCHAR(80) NOT NULL COMMENT 'copy, so renaming a product never changes history',
    qty          SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    amount       DECIMAL(10,2) NOT NULL,
    method       ENUM('cash','upi','card','bank') NOT NULL DEFAULT 'cash',
    sold_by      INT UNSIGNED NULL,
    sold_at      DATETIME NOT NULL,
    void_reason  VARCHAR(160) NULL,
    voided_by    INT UNSIGNED NULL,
    voided_at    DATETIME NULL,
    KEY idx_sale_day (gym_id, sold_at),
    KEY idx_sale_product (gym_id, product_id),
    CONSTRAINT fk_sale_gym     FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_sale_product FOREIGN KEY (gym_id, product_id) REFERENCES products(gym_id, id),
    CONSTRAINT fk_sale_seller  FOREIGN KEY (sold_by) REFERENCES users(id),
    CONSTRAINT fk_sale_voider  FOREIGN KEY (voided_by) REFERENCES users(id),
    CONSTRAINT chk_sale_money  CHECK (amount > 0 AND qty > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enquiries (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id      INT UNSIGNED NOT NULL,
    name        VARCHAR(100) NOT NULL,
    phone       CHAR(10) NOT NULL,
    source      ENUM('walkin','phone','website','whatsapp','friend','other') NOT NULL DEFAULT 'walkin',
    status      ENUM('open','joined','lost') NOT NULL DEFAULT 'open',
    follow_on   DATE NULL,
    note        VARCHAR(255) NULL,
    member_id   INT UNSIGNED NULL,
    ip          VARCHAR(45) NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NULL,
    KEY idx_enq_follow (gym_id, status, follow_on),
    KEY idx_enq_phone (gym_id, phone),
    KEY idx_enq_member (gym_id, member_id),
    CONSTRAINT fk_enq_gym     FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_enq_member  FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id),
    CONSTRAINT fk_enq_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT chk_enq_name   CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    CONSTRAINT chk_enq_phone  CHECK (phone REGEXP '^[6-9][0-9]{9}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS devices (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id        INT UNSIGNED NOT NULL,
    member_id     INT UNSIGNED NOT NULL,
    device_hash   CHAR(64) NOT NULL COMMENT 'one-way code of the phone''s Wi-Fi address; the address itself is never stored',
    paired_at     DATETIME NOT NULL,
    last_seen_at  DATETIME NULL,
    UNIQUE KEY uq_device (gym_id, device_hash),
    KEY idx_device_member (gym_id, member_id),
    KEY idx_device_seen (gym_id, last_seen_at),
    CONSTRAINT fk_device_gym    FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_device_member FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pay_intents (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id         INT UNSIGNED NOT NULL,
    member_id      INT UNSIGNED NOT NULL,
    kind           ENUM('renew','dues') NOT NULL,
    plan_id        INT UNSIGNED NULL,
    admission      TINYINT(1) NOT NULL DEFAULT 0,
    dues_included  DECIMAL(10,2) NOT NULL DEFAULT 0,
    full_amount    DECIMAL(10,2) NOT NULL,
    amount         DECIMAL(10,2) NOT NULL COMMENT 'what the QR asks for; Rs 1 less if someone else is paying the same amount right now',
    created_at     DATETIME NOT NULL,
    used_at        DATETIME NULL,
    UNIQUE KEY uq_intent_member (gym_id, member_id),
    KEY idx_intent_amount (gym_id, amount, created_at),
    KEY idx_intent_plan (gym_id, plan_id),
    CONSTRAINT fk_intent_gym    FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_intent_member FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id),
    CONSTRAINT fk_intent_plan   FOREIGN KEY (gym_id, plan_id) REFERENCES membership_plans(gym_id, id),
    CONSTRAINT chk_intent_money CHECK (amount > 0 AND full_amount >= amount)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lockers (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id     INT UNSIGNED NOT NULL,
    number     VARCHAR(12) NOT NULL,
    member_id  INT UNSIGNED NULL,
    till       DATE NULL,
    UNIQUE KEY uq_locker (gym_id, number),
    KEY idx_locker_member (gym_id, member_id),
    CONSTRAINT fk_locker_gym    FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_locker_member FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gym_classes (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id      INT UNSIGNED NOT NULL,
    name        VARCHAR(80) NOT NULL,
    trainer     VARCHAR(80) NULL,
    days        VARCHAR(20) NOT NULL COMMENT '1 = Monday … 7 = Sunday, comma separated',
    starts_at   TIME NOT NULL,
    minutes     SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    seats       SMALLINT UNSIGNED NOT NULL DEFAULT 20,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_class_tenant (gym_id, id),
    CONSTRAINT fk_class_gym  FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT chk_class_name CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    CONSTRAINT chk_class_days CHECK (days REGEXP '^[1-7](,[1-7])*$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS class_bookings (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id      INT UNSIGNED NOT NULL,
    class_id    INT UNSIGNED NOT NULL,
    member_id   INT UNSIGNED NOT NULL,
    day         DATE NOT NULL,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_booking (gym_id, class_id, day, member_id),
    KEY idx_booking_member (gym_id, member_id),
    CONSTRAINT fk_booking_class  FOREIGN KEY (gym_id, class_id) REFERENCES gym_classes(gym_id, id),
    CONSTRAINT fk_booking_member FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS machines (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id      INT UNSIGNED NOT NULL,
    name        VARCHAR(80) NOT NULL,
    code        VARCHAR(16) NOT NULL COMMENT 'public code in the sticker QR',
    service_on  DATE NULL COMMENT 'next service',
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_machine_tenant (gym_id, id),
    UNIQUE KEY uq_machine_code (code),
    CONSTRAINT fk_machine_gym  FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT chk_machine_name CHECK (CHAR_LENGTH(TRIM(name)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS machine_faults (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id       INT UNSIGNED NOT NULL,
    machine_id   INT UNSIGNED NOT NULL,
    problem      VARCHAR(160) NOT NULL,
    reports      SMALLINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'how many people reported it',
    ip           VARCHAR(45) NULL,
    reported_at  DATETIME NOT NULL,
    fixed_at     DATETIME NULL,
    fixed_by     INT UNSIGNED NULL,
    KEY idx_fault_open (gym_id, fixed_at),
    KEY idx_fault_machine (gym_id, machine_id),
    CONSTRAINT fk_fault_machine FOREIGN KEY (gym_id, machine_id) REFERENCES machines(gym_id, id),
    CONSTRAINT fk_fault_fixer   FOREIGN KEY (fixed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coach_plans (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id      INT UNSIGNED NOT NULL,
    kind        ENUM('workout','diet') NOT NULL,
    title       VARCHAR(80) NOT NULL,
    body        TEXT NOT NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NULL,
    UNIQUE KEY uq_coach_tenant (gym_id, id),
    CONSTRAINT fk_coach_gym     FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_coach_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT chk_coach_title  CHECK (CHAR_LENGTH(TRIM(title)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS member_coach_plans (
    gym_id         INT UNSIGNED NOT NULL,
    member_id      INT UNSIGNED NOT NULL,
    kind           ENUM('workout','diet') NOT NULL,
    coach_plan_id  INT UNSIGNED NOT NULL,
    given_by       INT UNSIGNED NULL,
    given_at       DATETIME NOT NULL,
    PRIMARY KEY (gym_id, member_id, kind),
    KEY idx_mcp_plan (gym_id, coach_plan_id),
    CONSTRAINT fk_mcp_member FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id),
    CONSTRAINT fk_mcp_plan   FOREIGN KEY (gym_id, coach_plan_id) REFERENCES coach_plans(gym_id, id),
    CONSTRAINT fk_mcp_giver  FOREIGN KEY (given_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE members m SET starts_on = (
    SELECT MIN(ms.start_date) FROM memberships ms
     WHERE ms.gym_id = m.gym_id AND ms.member_id = m.id AND ms.status = 'active' AND ms.valid_till >= CURDATE()
);
