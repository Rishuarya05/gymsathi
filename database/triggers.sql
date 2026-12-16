-- ════════════════════════════════════════════════════════════════════════════
--  Tamper guards. The database itself refuses to rewrite money history,
--  whatever the app (or anyone with the database password) tries.
--
--  - Payments: never deleted; can't be edited; can only be voided, once.
--  - Bills (memberships): never deleted; who/what/how much can't change.
--  - Payment allocations and the activity log: write-once.
--  - Sales, expenses, day closings: never deleted or edited, only cancelled.
--  - Gyms, members, staff: never deleted (archive / disable instead).
--  - Running numbers (receipts, member codes) only go up, so a receipt
--    number can never be reused.
--
--  install.php and migrate.php (re)create these every time they run, so they
--  survive restoring a backup onto a new server.
--
--  Statements are separated by a line holding only $$ (bodies contain ";").
-- ════════════════════════════════════════════════════════════════════════════

DROP TRIGGER IF EXISTS trg_payments_no_delete
$$
CREATE TRIGGER trg_payments_no_delete BEFORE DELETE ON payments FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payments are never deleted. Void the payment instead.'
$$
DROP TRIGGER IF EXISTS trg_payments_guard
$$
CREATE TRIGGER trg_payments_guard BEFORE UPDATE ON payments FOR EACH ROW
BEGIN
    IF OLD.status = 'void' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A voided payment is final and cannot be changed.';
    END IF;
    IF NEW.id <> OLD.id OR NEW.gym_id <> OLD.gym_id OR NEW.member_id <> OLD.member_id
       OR NEW.receipt_no <> OLD.receipt_no OR NEW.amount <> OLD.amount OR NEW.method <> OLD.method
       OR NEW.source <> OLD.source OR NEW.paid_at <> OLD.paid_at OR NEW.created_at <> OLD.created_at
       OR NOT (NEW.received_by <=> OLD.received_by) OR NOT (NEW.gateway_ref <=> OLD.gateway_ref) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A payment cannot be edited. Void it and record a new one.';
    END IF;
END
$$
DROP TRIGGER IF EXISTS trg_allocations_no_update
$$
CREATE TRIGGER trg_allocations_no_update BEFORE UPDATE ON payment_allocations FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment allocations are write-once.'
$$
DROP TRIGGER IF EXISTS trg_allocations_no_delete
$$
CREATE TRIGGER trg_allocations_no_delete BEFORE DELETE ON payment_allocations FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment allocations are write-once.'
$$
DROP TRIGGER IF EXISTS trg_memberships_no_delete
$$
CREATE TRIGGER trg_memberships_no_delete BEFORE DELETE ON memberships FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Bills are never deleted. Cancel the bill instead.'
$$
DROP TRIGGER IF EXISTS trg_memberships_guard
$$
CREATE TRIGGER trg_memberships_guard BEFORE UPDATE ON memberships FOR EACH ROW
BEGIN
    IF NEW.id <> OLD.id OR NEW.gym_id <> OLD.gym_id OR NEW.member_id <> OLD.member_id
       OR NEW.price <> OLD.price OR NEW.admission_fee <> OLD.admission_fee OR NEW.discount <> OLD.discount
       OR NEW.total_amount <> OLD.total_amount OR NEW.start_date <> OLD.start_date OR NEW.end_date <> OLD.end_date
       OR NOT (NEW.discount_reason <=> OLD.discount_reason) OR NOT (NEW.offer_id <=> OLD.offer_id)
       OR NEW.created_at <> OLD.created_at THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A bill cannot be edited. Cancel it and create a new one.';
    END IF;
    IF OLD.status = 'cancelled' AND NEW.status <> 'cancelled' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A cancelled bill stays cancelled.';
    END IF;
END
$$
DROP TRIGGER IF EXISTS trg_activity_log_no_update
$$
CREATE TRIGGER trg_activity_log_no_update BEFORE UPDATE ON activity_log FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The activity log is append-only.'
$$
DROP TRIGGER IF EXISTS trg_activity_log_no_delete
$$
CREATE TRIGGER trg_activity_log_no_delete BEFORE DELETE ON activity_log FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The activity log is append-only.'
$$
DROP TRIGGER IF EXISTS trg_subpay_no_update
$$
DROP TRIGGER IF EXISTS trg_subpay_guard
$$
CREATE TRIGGER trg_subpay_guard BEFORE UPDATE ON subscription_payments FOR EACH ROW
BEGIN
    IF OLD.status = 'void' OR NEW.status <> 'void' OR NEW.gym_id <> OLD.gym_id OR NEW.amount <> OLD.amount
       OR NEW.method <> OLD.method OR NEW.months <> OLD.months OR NEW.period_start <> OLD.period_start
       OR NEW.period_end <> OLD.period_end OR NEW.created_at <> OLD.created_at THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subscription payments cannot be edited, only cancelled once.';
    END IF;
END
$$
DROP TRIGGER IF EXISTS trg_subpay_no_delete
$$
CREATE TRIGGER trg_subpay_no_delete BEFORE DELETE ON subscription_payments FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subscription payments are never deleted.'
$$
DROP TRIGGER IF EXISTS trg_members_no_delete
$$
CREATE TRIGGER trg_members_no_delete BEFORE DELETE ON members FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Members are never deleted. Archive the member instead.'
$$
DROP TRIGGER IF EXISTS trg_members_guard
$$
CREATE TRIGGER trg_members_guard BEFORE UPDATE ON members FOR EACH ROW
BEGIN
    IF NEW.id <> OLD.id OR NEW.gym_id <> OLD.gym_id OR NEW.member_code <> OLD.member_code THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A member''s gym and member code cannot change.';
    END IF;
END
$$
DROP TRIGGER IF EXISTS trg_gyms_no_delete
$$
CREATE TRIGGER trg_gyms_no_delete BEFORE DELETE ON gyms FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Gyms are never deleted. Suspend the gym instead.'
$$
DROP TRIGGER IF EXISTS trg_users_no_delete
$$
CREATE TRIGGER trg_users_no_delete BEFORE DELETE ON users FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Staff accounts are never deleted. Disable the account instead.'
$$
DROP TRIGGER IF EXISTS trg_counters_only_up
$$
CREATE TRIGGER trg_counters_only_up BEFORE UPDATE ON gym_counters FOR EACH ROW
BEGIN
    IF NEW.value < OLD.value OR NEW.gym_id <> OLD.gym_id OR NEW.name <> OLD.name THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Running numbers only go up, so a receipt number is never reused.';
    END IF;
END
$$
$$
DROP TRIGGER IF EXISTS trg_sales_no_delete
$$
CREATE TRIGGER trg_sales_no_delete BEFORE DELETE ON sales FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Sales are never deleted. Cancel the sale instead.'
$$
DROP TRIGGER IF EXISTS trg_expenses_no_delete
$$
CREATE TRIGGER trg_expenses_no_delete BEFORE DELETE ON expenses FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Expenses are never deleted. Cancel the expense instead.'
$$
DROP TRIGGER IF EXISTS trg_plan_days_no_delete
$$
CREATE TRIGGER trg_plan_days_no_delete BEFORE DELETE ON plan_days FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Extra days are never deleted. Undo them instead.'
$$
DROP TRIGGER IF EXISTS trg_cash_closings_no_delete
$$
CREATE TRIGGER trg_cash_closings_no_delete BEFORE DELETE ON cash_closings FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A day closing is never deleted.'
$$
DROP TRIGGER IF EXISTS trg_sales_guard
$$
CREATE TRIGGER trg_sales_guard BEFORE UPDATE ON sales FOR EACH ROW
BEGIN
    IF OLD.voided_at IS NOT NULL OR NEW.amount <> OLD.amount OR NEW.method <> OLD.method OR NEW.sold_at <> OLD.sold_at OR NEW.gym_id <> OLD.gym_id THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A sale cannot be edited. Cancel it and record a new one.';
    END IF;
END
$$
DROP TRIGGER IF EXISTS trg_expenses_guard
$$
CREATE TRIGGER trg_expenses_guard BEFORE UPDATE ON expenses FOR EACH ROW
BEGIN
    IF OLD.voided_at IS NOT NULL OR NEW.amount <> OLD.amount OR NEW.method <> OLD.method OR NEW.spent_on <> OLD.spent_on OR NEW.gym_id <> OLD.gym_id THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'An expense cannot be edited. Cancel it and record a new one.';
    END IF;
END
$$
