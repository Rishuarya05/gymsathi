-- ════════════════════════════════════════════════════════════════════════════
--  GymSathi database schema
--  Needs MySQL 8.0.16+ or MariaDB 10.4+ (both enforce the CHECK rules below).
-- ════════════════════════════════════════════════════════════════════════════
--
--  How this database protects itself, even if the app has a bug:
--
--  1. Every gym's data is separate. Gym tables carry gym_id, and every link
--     between them goes through (gym_id, id). A bill, payment or reminder can
--     only point at a member, plan or payment of the SAME gym.
--  2. Money adds up. Amounts can't be negative, a bill's total always equals
--     price + admission − discount, and nothing is paid beyond its total.
--  3. Records stay valid. Phone numbers, UPI IDs, PIN codes, dates and every
--     status are checked by the database itself, not only by the app.
--  4. No double records. Receipt numbers and member codes are unique per gym,
--     and a member can have only one "I've paid" claim and one joining
--     request waiting at a time, even if they tap twice.
--  5. Money history can't be rewritten. database/triggers.sql blocks deleting
--     or editing payments, bills and the activity log (void instead).
--  6. Nothing is ever deleted except push subscriptions and old login attempts.
--     Members are archived, plans switched off, staff disabled. So every link
--     here is ON DELETE RESTRICT.
--
--  This file is the starting schema. After going live, never edit it to change
--  a live database: add a file to database/migrations/ (see README there).
--  Statements end with ";" at the end of a line (the installer splits on that).

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- ───────────────────────── Platform level ─────────────────────────

-- Our own price plans for gyms (what gym owners pay us)
CREATE TABLE saas_plans (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(60)  NOT NULL,
    price_monthly   DECIMAL(10,2) NOT NULL,
    max_members     INT UNSIGNED NULL COMMENT 'NULL = unlimited',
    max_branches    INT UNSIGNED NULL,
    max_staff       INT UNSIGNED NULL,
    description     VARCHAR(255) NULL,
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order      INT          NOT NULL DEFAULT 0,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_saas_plan_name (name),
    CONSTRAINT chk_saas_plans_name   CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    CONSTRAINT chk_saas_plans_price  CHECK (price_monthly >= 0),
    CONSTRAINT chk_saas_plans_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per customer gym (the "tenant")
CREATE TABLE gyms (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name                  VARCHAR(120) NOT NULL,
    slug                  VARCHAR(140) NOT NULL,
    join_code             VARCHAR(12)  NOT NULL COMMENT 'short public code for join links',
    owner_name            VARCHAR(100) NOT NULL,
    phone                 CHAR(10)     NOT NULL,
    email                 VARCHAR(160) NULL,
    address               VARCHAR(255) NULL,
    city                  VARCHAR(80)  NULL,
    state                 VARCHAR(80)  NULL,
    pincode               CHAR(6)      NULL,
    logo_path             VARCHAR(255) NULL,
    upi_id                VARCHAR(120) NULL,
    upi_name              VARCHAR(120) NULL,
    gstin                 CHAR(15)     NULL,
    gst_enabled           TINYINT(1)   NOT NULL DEFAULT 0,
    saas_plan_id          INT UNSIGNED NULL,
    status                ENUM('trial','active','suspended') NOT NULL DEFAULT 'trial',
    trial_ends_at         DATE         NOT NULL,
    subscription_ends_at  DATE         NULL,
    settings              JSON         NULL COMMENT 'per-gym preferences and reminder settings',
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gym_slug (slug),
    UNIQUE KEY uq_gym_join_code (join_code),
    KEY idx_gym_status (status),
    CONSTRAINT fk_gym_plan FOREIGN KEY (saas_plan_id) REFERENCES saas_plans(id),
    CONSTRAINT chk_gyms_name      CHECK (CHAR_LENGTH(TRIM(name)) > 0 AND CHAR_LENGTH(TRIM(owner_name)) > 0),
    CONSTRAINT chk_gyms_slug      CHECK (slug REGEXP '^[a-z0-9]+(-[a-z0-9]+)*$'),
    CONSTRAINT chk_gyms_join_code CHECK (join_code REGEXP '^[A-Z0-9]{4,12}$'),
    CONSTRAINT chk_gyms_phone     CHECK (phone REGEXP '^[6-9][0-9]{9}$'),
    CONSTRAINT chk_gyms_email     CHECK (email REGEXP '^[^@ ]+@[^@ ]+$'),
    CONSTRAINT chk_gyms_pincode   CHECK (pincode REGEXP '^[1-9][0-9]{5}$'),
    CONSTRAINT chk_gyms_upi       CHECK (upi_id REGEXP '^[a-z0-9._-]{2,}@[a-z][a-z0-9]{1,63}$'),
    CONSTRAINT chk_gyms_gstin     CHECK (gstin REGEXP '^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$'),
    CONSTRAINT chk_gyms_gst       CHECK (gst_enabled = 0 OR (gst_enabled = 1 AND gstin IS NOT NULL)),
    CONSTRAINT chk_gyms_dates     CHECK (trial_ends_at >= '2020-01-01')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Payments a gym made to us (collected in cash/UPI, recorded by the platform admin)
CREATE TABLE subscription_payments (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id        INT UNSIGNED NOT NULL,
    saas_plan_id  INT UNSIGNED NULL,
    amount        DECIMAL(10,2) NOT NULL,
    method        ENUM('cash','upi','bank','online') NOT NULL DEFAULT 'cash',
    status        ENUM('completed','void') NOT NULL DEFAULT 'completed',
    months        TINYINT UNSIGNED NOT NULL,
    period_start  DATE NOT NULL,
    period_end    DATE NOT NULL,
    reference     VARCHAR(100) NULL,
    notes         VARCHAR(255) NULL,
    void_reason   VARCHAR(255) NULL,
    voided_by     INT UNSIGNED NULL,
    voided_at     DATETIME NULL,
    gateway       VARCHAR(30)  NULL COMMENT 'future: razorpay, cashfree…',
    gateway_ref   VARCHAR(100) NULL,
    recorded_by   INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_subpay_gym (gym_id, created_at),
    UNIQUE KEY uq_subpay_gateway (gateway, gateway_ref),
    CONSTRAINT fk_subpay_gym  FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_subpay_plan FOREIGN KEY (saas_plan_id) REFERENCES saas_plans(id),
    CONSTRAINT chk_subpay_amount CHECK (amount >= 0),
    CONSTRAINT chk_subpay_months CHECK (months BETWEEN 1 AND 60),
    CONSTRAINT chk_subpay_period CHECK (period_end >= period_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE branches (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id      INT UNSIGNED NOT NULL,
    name        VARCHAR(100) NOT NULL,
    address     VARCHAR(255) NULL,
    phone       CHAR(10) NULL,
    is_main     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_branch_tenant (gym_id, id),
    CONSTRAINT fk_branch_gym FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT chk_branches_name  CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    CONSTRAINT chk_branches_phone CHECK (phone REGEXP '^[6-9][0-9]{9}$'),
    CONSTRAINT chk_branches_main  CHECK (is_main IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Everyone who can sign in: platform admin (gym_id NULL) and gym staff
CREATE TABLE users (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id         INT UNSIGNED NULL,
    branch_id      INT UNSIGNED NULL,
    name           VARCHAR(100) NOT NULL,
    email          VARCHAR(160) NULL,
    phone          CHAR(10)     NULL,
    password_hash  VARCHAR(255) NOT NULL,
    role           ENUM('super_admin','owner','manager','receptionist','trainer') NOT NULL,
    status         ENUM('active','disabled') NOT NULL DEFAULT 'active',
    last_login_at  DATETIME NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_email (email),
    UNIQUE KEY uq_user_phone (phone),
    UNIQUE KEY uq_user_tenant (gym_id, id),
    KEY idx_user_branch (gym_id, branch_id),
    CONSTRAINT fk_user_gym    FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_user_branch FOREIGN KEY (gym_id, branch_id) REFERENCES branches(gym_id, id),
    CONSTRAINT chk_users_name   CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    CONSTRAINT chk_users_login  CHECK (email IS NOT NULL OR phone IS NOT NULL),
    CONSTRAINT chk_users_email  CHECK (email REGEXP '^[^@ ]+@[^@ ]+$'),
    CONSTRAINT chk_users_phone  CHECK (phone REGEXP '^[6-9][0-9]{9}$'),
    -- only a real password hash (bcrypt or argon2) can be stored, never a plain password
    CONSTRAINT chk_users_hash   CHECK (password_hash REGEXP '^[$](2[aby]|argon2id?)[$]' AND CHAR_LENGTH(password_hash) >= 50),
    -- the platform admin belongs to no gym; everyone else belongs to exactly one
    CONSTRAINT chk_users_role   CHECK ((role = 'super_admin') = (gym_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    identifier    VARCHAR(160) NOT NULL,
    ip            VARCHAR(45)  NOT NULL,
    attempted_at  DATETIME     NOT NULL,
    KEY idx_attempts (identifier, ip, attempted_at),
    KEY idx_attempts_age (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-gym running numbers (member codes, receipt numbers). Only ever go up.
CREATE TABLE gym_counters (
    gym_id  INT UNSIGNED NOT NULL,
    name    VARCHAR(30)  NOT NULL,
    value   INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (gym_id, name),
    CONSTRAINT fk_counter_gym FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT chk_counters_name CHECK (name REGEXP '^[a-z_]+$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Audit trail: who did what, when. Append-only (see triggers.sql).
-- No foreign keys on purpose: history must be writable and readable no matter what.
CREATE TABLE activity_log (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id       INT UNSIGNED NULL,
    user_id      INT UNSIGNED NULL,
    action       VARCHAR(60)  NOT NULL,
    entity_type  VARCHAR(40)  NULL,
    entity_id    INT UNSIGNED NULL,
    details      JSON NULL,
    ip           VARCHAR(45)  NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_log_gym (gym_id, created_at),
    KEY idx_log_entity (entity_type, entity_id),
    CONSTRAINT chk_log_action CHECK (action REGEXP '^[a-z0-9_]+([.][a-z0-9_]+)*$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Database changes applied after the first install (filled in by migrate.php)
CREATE TABLE schema_migrations (
    version     VARCHAR(100) NOT NULL PRIMARY KEY,
    checksum    CHAR(64)     NOT NULL COMMENT 'sha256 of the migration file, to spot edits after it ran',
    applied_at  DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Platform-wide values, e.g. the keys that sign phone notifications
CREATE TABLE app_settings (
    name        VARCHAR(60) PRIMARY KEY,
    value       TEXT NOT NULL,
    updated_at  DATETIME NULL,
    CONSTRAINT chk_app_settings_name CHECK (name REGEXP '^[a-z0-9_.]+$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ───────────────────────── Gym level ─────────────────────────

-- Plans a gym sells to its members. Never deleted: switched off with is_active.
CREATE TABLE membership_plans (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id          INT UNSIGNED NOT NULL,
    name            VARCHAR(80)  NOT NULL,
    duration_value  SMALLINT UNSIGNED NOT NULL,
    duration_unit   ENUM('day','month') NOT NULL DEFAULT 'month',
    price           DECIMAL(10,2) NOT NULL,
    admission_fee   DECIMAL(10,2) NOT NULL DEFAULT 0,
    description     VARCHAR(255) NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    sort_order      INT NOT NULL DEFAULT 0,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_plan_tenant (gym_id, id),
    KEY idx_plan_gym (gym_id, is_active),
    CONSTRAINT fk_plan_gym FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT chk_plans_name     CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    CONSTRAINT chk_plans_duration CHECK (duration_value BETWEEN 1 AND 1000),
    CONSTRAINT chk_plans_money    CHECK (price >= 0 AND admission_fee >= 0),
    CONSTRAINT chk_plans_active   CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Members. Never deleted: archived with is_archived (bills and payments point here).
CREATE TABLE members (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id           INT UNSIGNED NOT NULL,
    branch_id        INT UNSIGNED NULL,
    member_code      VARCHAR(20)  NOT NULL,
    name             VARCHAR(100) NOT NULL,
    phone            CHAR(10)     NOT NULL COMMENT 'not unique: families often share one number',
    email            VARCHAR(160) NULL,
    gender           ENUM('male','female','other') NULL,
    dob              DATE NULL,
    address          VARCHAR(255) NULL,
    photo_path       VARCHAR(255) NULL,
    blood_group      VARCHAR(5)   NULL,
    emergency_name   VARCHAR(100) NULL,
    emergency_phone  CHAR(10)     NULL,
    health_notes     VARCHAR(500) NULL,
    goal             VARCHAR(60)  NULL,
    joined_on        DATE NOT NULL,
    expires_on       DATE NULL COMMENT 'last day of latest membership (kept in sync by Billing::sync)',
    starts_on        DATE NULL COMMENT 'when the running plan begins; later than today = not started yet',
    paused_from      DATE NULL,
    paused_till      DATE NULL,
    current_plan_id  INT UNSIGNED NULL,
    due_amount       DECIMAL(10,2) NOT NULL DEFAULT 0 COMMENT 'unpaid total (kept in sync by Billing::sync)',
    pay_by           DATE NULL COMMENT 'the day they promised to clear their dues, set by staff',
    source           ENUM('counter','join_link','import') NOT NULL DEFAULT 'counter',
    referred_by      INT UNSIGNED NULL COMMENT 'the member who brought them',
    notes            VARCHAR(500) NULL,
    portal_token     VARCHAR(24) NULL COMMENT 'secret part of the member''s personal link /m/{token}',
    is_archived      TINYINT(1) NOT NULL DEFAULT 0,
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_member_tenant (gym_id, id),
    UNIQUE KEY uq_member_code (gym_id, member_code),
    UNIQUE KEY uq_member_portal (portal_token),
    KEY idx_member_phone (gym_id, phone),
    KEY idx_member_expiry (gym_id, expires_on),
    KEY idx_member_dues (gym_id, due_amount),
    KEY idx_member_branch (gym_id, branch_id),
    KEY idx_member_plan (gym_id, current_plan_id),
    KEY idx_member_payby (gym_id, pay_by),
    KEY idx_member_ref (gym_id, referred_by),
    CONSTRAINT fk_member_gym     FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_member_branch  FOREIGN KEY (gym_id, branch_id) REFERENCES branches(gym_id, id),
    CONSTRAINT fk_member_plan    FOREIGN KEY (gym_id, current_plan_id) REFERENCES membership_plans(gym_id, id),
    CONSTRAINT fk_member_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_member_referrer FOREIGN KEY (gym_id, referred_by) REFERENCES members(gym_id, id),
    CONSTRAINT chk_members_name     CHECK (CHAR_LENGTH(TRIM(name)) > 0 AND CHAR_LENGTH(TRIM(member_code)) > 0),
    CONSTRAINT chk_members_phone    CHECK (phone REGEXP '^[6-9][0-9]{9}$'),
    CONSTRAINT chk_members_ephone   CHECK (emergency_phone REGEXP '^[6-9][0-9]{9}$'),
    CONSTRAINT chk_members_email    CHECK (email REGEXP '^[^@ ]+@[^@ ]+$'),
    CONSTRAINT chk_members_blood    CHECK (blood_group IN ('A+','A-','B+','B-','O+','O-','AB+','AB-')),
    CONSTRAINT chk_members_dates    CHECK (joined_on >= '1900-01-01' AND dob >= '1900-01-01'),
    CONSTRAINT chk_members_due      CHECK (due_amount >= 0),
    CONSTRAINT chk_members_token    CHECK (portal_token REGEXP '^[A-Za-z0-9_-]{16,24}$'),
    CONSTRAINT chk_members_archived CHECK (is_archived IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Each purchase/renewal of a plan (a bill). The money columns can't be edited later (triggers.sql).
CREATE TABLE memberships (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id         INT UNSIGNED NOT NULL,
    member_id      INT UNSIGNED NOT NULL,
    plan_id        INT UNSIGNED NULL,
    plan_name      VARCHAR(80)  NOT NULL COMMENT 'copy, so renaming a plan never changes history',
    start_date     DATE NOT NULL,
    end_date       DATE NOT NULL,
    extra_days     SMALLINT NOT NULL DEFAULT 0 COMMENT 'sum of plan_days: holidays, pauses, free days',
    valid_till     DATE GENERATED ALWAYS AS (end_date + INTERVAL extra_days DAY) STORED COMMENT 'the real last day',
    price          DECIMAL(10,2) NOT NULL,
    admission_fee  DECIMAL(10,2) NOT NULL DEFAULT 0,
    discount       DECIMAL(10,2) NOT NULL DEFAULT 0,
    discount_reason VARCHAR(120) NULL,
    offer_id       INT UNSIGNED NULL,
    total_amount   DECIMAL(10,2) NOT NULL,
    amount_paid    DECIMAL(10,2) NOT NULL DEFAULT 0,
    status         ENUM('active','cancelled') NOT NULL DEFAULT 'active',
    cancel_reason  VARCHAR(255) NULL,
    cancelled_by   INT UNSIGNED NULL,
    cancelled_at   DATETIME NULL,
    notes          VARCHAR(255) NULL,
    created_by     INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ms_tenant (gym_id, id),
    KEY idx_ms_member (gym_id, member_id, status, end_date),
    KEY idx_ms_end (gym_id, end_date),
    KEY idx_ms_plan (gym_id, plan_id),
    KEY idx_ms_valid (gym_id, member_id, status, valid_till),
    CONSTRAINT fk_ms_gym     FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_ms_member  FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id),
    CONSTRAINT fk_ms_plan    FOREIGN KEY (gym_id, plan_id) REFERENCES membership_plans(gym_id, id),
    CONSTRAINT fk_ms_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_ms_canceller FOREIGN KEY (cancelled_by) REFERENCES users(id),
    CONSTRAINT chk_ms_plan_name CHECK (CHAR_LENGTH(TRIM(plan_name)) > 0),
    CONSTRAINT chk_ms_dates     CHECK (end_date >= start_date AND start_date >= '1900-01-01'),
    CONSTRAINT chk_ms_money     CHECK (price >= 0 AND admission_fee >= 0 AND discount >= 0
                                       AND discount <= price + admission_fee),
    CONSTRAINT chk_ms_total     CHECK (total_amount = price + admission_fee - discount),
    CONSTRAINT chk_ms_paid      CHECK (amount_paid >= 0 AND amount_paid <= total_amount)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Money received. Never deleted or edited — only voided with a reason (triggers.sql).
CREATE TABLE payments (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id       INT UNSIGNED NOT NULL,
    member_id    INT UNSIGNED NOT NULL,
    receipt_no   INT UNSIGNED NOT NULL,
    amount       DECIMAL(10,2) NOT NULL,
    method       ENUM('cash','upi','card','bank','cheque','online') NOT NULL,
    status       ENUM('completed','pending','void') NOT NULL DEFAULT 'completed',
    source       ENUM('counter','member_link','gateway') NOT NULL DEFAULT 'counter',
    gateway      VARCHAR(30)  NULL COMMENT 'future: razorpay, cashfree…',
    gateway_ref  VARCHAR(100) NULL,
    paid_at      DATETIME NOT NULL,
    received_by  INT UNSIGNED NULL,
    notes        VARCHAR(255) NULL,
    void_reason  VARCHAR(255) NULL,
    voided_by    INT UNSIGNED NULL,
    voided_at    DATETIME NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pay_tenant (gym_id, id),
    UNIQUE KEY uq_receipt (gym_id, receipt_no),
    UNIQUE KEY uq_pay_gateway (gateway, gateway_ref) COMMENT 'one gateway transaction can never be recorded twice',
    KEY idx_pay_date (gym_id, status, paid_at),
    KEY idx_pay_member (gym_id, member_id),
    CONSTRAINT fk_pay_gym      FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_pay_member   FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id),
    CONSTRAINT fk_pay_receiver FOREIGN KEY (received_by) REFERENCES users(id),
    CONSTRAINT fk_pay_voider   FOREIGN KEY (voided_by) REFERENCES users(id),
    CONSTRAINT chk_pay_amount  CHECK (amount > 0),
    CONSTRAINT chk_pay_receipt CHECK (receipt_no > 0),
    CONSTRAINT chk_pay_void    CHECK ((status = 'void') = (void_reason IS NOT NULL AND voided_at IS NOT NULL)),
    CONSTRAINT chk_pay_reason  CHECK (void_reason IS NULL OR CHAR_LENGTH(TRIM(void_reason)) >= 3),
    CONSTRAINT chk_pay_gateway CHECK (source <> 'gateway' OR (gateway IS NOT NULL AND gateway_ref IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Which bill(s) each payment cleared, so a void can be reversed exactly. Write-once (triggers.sql).
CREATE TABLE payment_allocations (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id         INT UNSIGNED NOT NULL,
    payment_id     INT UNSIGNED NOT NULL,
    membership_id  INT UNSIGNED NOT NULL,
    amount         DECIMAL(10,2) NOT NULL,
    UNIQUE KEY uq_alloc (payment_id, membership_id),
    KEY idx_alloc_payment (gym_id, payment_id),
    KEY idx_alloc_ms (gym_id, membership_id),
    CONSTRAINT fk_alloc_payment FOREIGN KEY (gym_id, payment_id) REFERENCES payments(gym_id, id),
    CONSTRAINT fk_alloc_ms      FOREIGN KEY (gym_id, membership_id) REFERENCES memberships(gym_id, id),
    CONSTRAINT chk_alloc_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id         INT UNSIGNED NOT NULL,
    member_id      INT UNSIGNED NOT NULL,
    checked_in_at  DATETIME NOT NULL,
    method         ENUM('manual','qr','self','wifi') NOT NULL DEFAULT 'manual',
    was_expired    TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'checked in after membership ended (money leak)',
    created_by     INT UNSIGNED NULL,
    KEY idx_att_day (gym_id, checked_in_at),
    KEY idx_att_member (gym_id, member_id, checked_in_at),
    CONSTRAINT fk_att_gym     FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_att_member  FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id),
    CONSTRAINT fk_att_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT chk_att_expired CHECK (was_expired IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- People who filled the public "Join this gym" form, waiting for approval
CREATE TABLE join_requests (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id             INT UNSIGNED NOT NULL,
    kind               ENUM('new','details') NOT NULL DEFAULT 'new' COMMENT 'details = an existing member filled in their own details',
    name               VARCHAR(100) NOT NULL,
    phone              CHAR(10) NOT NULL,
    email              VARCHAR(160) NULL,
    gender             ENUM('male','female','other') NULL,
    dob                DATE NULL,
    address            VARCHAR(255) NULL,
    photo_path         VARCHAR(255) NULL,
    blood_group        VARCHAR(5) NULL,
    emergency_name     VARCHAR(100) NULL,
    emergency_phone    CHAR(10) NULL,
    health_notes       VARCHAR(500) NULL,
    goal               VARCHAR(60) NULL,
    preferred_plan_id  INT UNSIGNED NULL,
    referred_by        INT UNSIGNED NULL,
    consent_at         DATETIME NOT NULL,
    status             ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by        INT UNSIGNED NULL,
    reviewed_at        DATETIME NULL,
    member_id          INT UNSIGNED NULL,
    reject_reason      VARCHAR(255) NULL,
    ip                 VARCHAR(45) NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- one open request per phone number per gym, even if the form is sent twice at once
    pending_phone      CHAR(10) GENERATED ALWAYS AS (IF(status = 'pending', phone, NULL)) STORED,
    UNIQUE KEY uq_jr_tenant (gym_id, id),
    UNIQUE KEY uq_jr_pending (gym_id, pending_phone),
    KEY idx_jr_gym (gym_id, status, created_at),
    KEY idx_jr_plan (gym_id, preferred_plan_id),
    KEY idx_jr_member (gym_id, member_id),
    KEY idx_jr_ip (gym_id, ip, created_at),
    CONSTRAINT fk_jr_gym      FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_jr_plan     FOREIGN KEY (gym_id, preferred_plan_id) REFERENCES membership_plans(gym_id, id),
    CONSTRAINT fk_jr_member   FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id),
    CONSTRAINT fk_jr_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id),
    CONSTRAINT chk_jr_name     CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    CONSTRAINT chk_jr_phone    CHECK (phone REGEXP '^[6-9][0-9]{9}$'),
    CONSTRAINT chk_jr_ephone   CHECK (emergency_phone REGEXP '^[6-9][0-9]{9}$'),
    CONSTRAINT chk_jr_email    CHECK (email REGEXP '^[^@ ]+@[^@ ]+$'),
    CONSTRAINT chk_jr_blood    CHECK (blood_group IN ('A+','A-','B+','B-','O+','O-','AB+','AB-')),
    CONSTRAINT chk_jr_dob      CHECK (dob >= '1900-01-01'),
    CONSTRAINT chk_jr_reviewed CHECK ((status = 'pending') = (reviewed_at IS NULL)),
    CONSTRAINT chk_jr_approved CHECK (status <> 'approved' OR member_id IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ───────────────────────── Reminders (free channels only) ─────────────────────────

-- Every reminder the system lines up for a member. One row per member + kind + ref,
-- so the same reminder can never be created (or sent) twice.
CREATE TABLE reminders (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id         INT UNSIGNED NOT NULL,
    member_id      INT UNSIGNED NOT NULL,
    kind           ENUM('welcome','renew_soon','renew_today','renew_after','dues','birthday') NOT NULL,
    ref            VARCHAR(20) NOT NULL COMMENT 'what it is about: the expiry date, the year of a birthday…',
    due_on         DATE NOT NULL,
    status         ENUM('pending','sent','cancelled','missed') NOT NULL DEFAULT 'pending',
    channel        ENUM('push','whatsapp','email') NULL COMMENT 'push and email are sent automatically',
    message        TEXT NULL COMMENT 'the text as it was sent',
    sent_at        DATETIME NULL,
    sent_by        INT UNSIGNED NULL COMMENT 'NULL when sent automatically',
    cancel_reason  VARCHAR(40) NULL,
    created_at     DATETIME NOT NULL,
    UNIQUE KEY uq_reminder (gym_id, member_id, kind, ref),
    KEY idx_rem_queue (gym_id, status, due_on),
    KEY idx_rem_sent (gym_id, sent_at),
    CONSTRAINT fk_rem_gym    FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_rem_member FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id),
    CONSTRAINT fk_rem_sender FOREIGN KEY (sent_by) REFERENCES users(id),
    CONSTRAINT chk_rem_ref       CHECK (CHAR_LENGTH(TRIM(ref)) > 0),
    CONSTRAINT chk_rem_sent      CHECK (status <> 'sent' OR (sent_at IS NOT NULL AND channel IS NOT NULL)),
    CONSTRAINT chk_rem_cancelled CHECK (status <> 'cancelled' OR cancel_reason IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Phones that allowed notifications. owner says who they are for:
-- m:<member id> (reminders), u:<user id> (staff alerts), j:<join request id> (waiting for approval).
-- One phone can be shared, e.g. a parent and child at the same gym.
CREATE TABLE push_subscriptions (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id           INT UNSIGNED NOT NULL,
    owner            VARCHAR(24) NOT NULL,
    member_id        INT UNSIGNED NULL,
    user_id          INT UNSIGNED NULL,
    join_request_id  INT UNSIGNED NULL,
    endpoint         VARCHAR(700) NOT NULL,
    endpoint_hash    CHAR(64) NOT NULL,
    p256dh           VARCHAR(120) NOT NULL,
    auth             VARCHAR(40) NOT NULL,
    user_agent       VARCHAR(190) NULL,
    fail_count       TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_ok_at       DATETIME NULL,
    created_at       DATETIME NOT NULL,
    UNIQUE KEY uq_push (endpoint_hash, owner),
    KEY idx_push_member (gym_id, member_id),
    KEY idx_push_user (gym_id, user_id),
    KEY idx_push_join (gym_id, join_request_id),
    KEY idx_push_owner (owner, gym_id),
    CONSTRAINT fk_push_gym    FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_push_member FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id),
    CONSTRAINT fk_push_user   FOREIGN KEY (gym_id, user_id) REFERENCES users(gym_id, id),
    CONSTRAINT fk_push_join   FOREIGN KEY (gym_id, join_request_id) REFERENCES join_requests(gym_id, id),
    -- exactly one owner, and the owner label matches it (<=> is "equal, NULL-safe")
    CONSTRAINT chk_push_owner CHECK (
           (owner <=> CONCAT('m:', member_id)       AND user_id IS NULL   AND join_request_id IS NULL)
        OR (owner <=> CONCAT('u:', user_id)         AND member_id IS NULL AND join_request_id IS NULL)
        OR (owner <=> CONCAT('j:', join_request_id) AND member_id IS NULL AND user_id IS NULL)),
    CONSTRAINT chk_push_endpoint CHECK (endpoint REGEXP '^https?://' AND endpoint_hash = SHA2(endpoint, 256)),
    CONSTRAINT chk_push_keys     CHECK (CHAR_LENGTH(p256dh) >= 80 AND CHAR_LENGTH(auth) >= 16)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A member paid by UPI from their personal link and tapped "I've paid".
-- Staff check their UPI app and confirm in one tap; only then is a payment recorded.
CREATE TABLE payment_claims (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gym_id         INT UNSIGNED NOT NULL,
    member_id      INT UNSIGNED NOT NULL,
    kind           ENUM('renew','dues') NOT NULL,
    plan_id        INT UNSIGNED NULL,
    admission      TINYINT(1) NOT NULL DEFAULT 0,
    dues_included  DECIMAL(10,2) NOT NULL DEFAULT 0 COMMENT 'old dues paid together with a renewal',
    amount         DECIMAL(10,2) NOT NULL COMMENT 'total the member says they paid',
    status         ENUM('pending','confirmed','rejected') NOT NULL DEFAULT 'pending',
    payment_id     INT UNSIGNED NULL,
    reviewed_by    INT UNSIGNED NULL,
    reviewed_at    DATETIME NULL,
    ip             VARCHAR(45) NULL,
    created_at     DATETIME NOT NULL,
    -- one claim waiting per member, even if they tap "I've paid" twice at once
    pending_member INT UNSIGNED GENERATED ALWAYS AS (IF(status = 'pending', member_id, NULL)) STORED,
    UNIQUE KEY uq_claim_pending (gym_id, pending_member),
    UNIQUE KEY uq_claim_payment (payment_id),
    KEY idx_claim_gym (gym_id, status, created_at),
    KEY idx_claim_member (gym_id, member_id),
    KEY idx_claim_plan (gym_id, plan_id),
    KEY idx_claim_pay (gym_id, payment_id),
    CONSTRAINT fk_claim_gym      FOREIGN KEY (gym_id) REFERENCES gyms(id),
    CONSTRAINT fk_claim_member   FOREIGN KEY (gym_id, member_id) REFERENCES members(gym_id, id),
    CONSTRAINT fk_claim_plan     FOREIGN KEY (gym_id, plan_id) REFERENCES membership_plans(gym_id, id),
    CONSTRAINT fk_claim_payment  FOREIGN KEY (gym_id, payment_id) REFERENCES payments(gym_id, id),
    CONSTRAINT fk_claim_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id),
    CONSTRAINT chk_claim_money     CHECK (amount > 0 AND dues_included >= 0 AND dues_included <= amount),
    CONSTRAINT chk_claim_kind      CHECK ((kind = 'renew' AND plan_id IS NOT NULL) OR (kind = 'dues' AND plan_id IS NULL)),
    CONSTRAINT chk_claim_admission CHECK (admission IN (0, 1)),
    CONSTRAINT chk_claim_reviewed  CHECK ((status = 'pending') = (reviewed_at IS NULL)),
    CONSTRAINT chk_claim_payment   CHECK ((status = 'confirmed') = (payment_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bank SMS/app alerts forwarded from the gym's phone: they confirm UPI payments by themselves
CREATE TABLE bank_alerts (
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

-- Links to choose a password (forgotten, or a new staff member)
CREATE TABLE password_resets (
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

-- Offers, extra days, money out, and the tools at the desk

CREATE TABLE offers (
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

CREATE TABLE holidays (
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

CREATE TABLE plan_days (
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

CREATE TABLE expenses (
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

CREATE TABLE cash_closings (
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

CREATE TABLE products (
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

CREATE TABLE sales (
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

CREATE TABLE enquiries (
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

CREATE TABLE devices (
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

CREATE TABLE pay_intents (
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

CREATE TABLE lockers (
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

CREATE TABLE gym_classes (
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

CREATE TABLE class_bookings (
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

CREATE TABLE machines (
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

CREATE TABLE machine_faults (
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

CREATE TABLE coach_plans (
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

CREATE TABLE member_coach_plans (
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

-- ───────────────────────── Seed data ─────────────────────────

INSERT INTO saas_plans (name, price_monthly, max_members, max_branches, max_staff, description, sort_order) VALUES
('Starter', 499.00, 300, 1, 3,  'For a single gym getting organised', 1),
('Pro',     999.00, NULL, 3, 15, 'Unlimited members and a bigger team', 2);
