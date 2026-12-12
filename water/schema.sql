-- Gujarati Water Business Management System schema.
-- MariaDB 10.11 and MySQL 8. All InnoDB, utf8mb4.
-- Money DECIMAL(12,2). Jar and capsule quantities INT, litres DECIMAL(12,2).
-- Status and kind columns are VARCHAR with the contract values documented
-- inline, so a new value never needs a schema change on shared hosting.
-- Balances are always derived from movements and ledgers. No total column
-- anywhere is hand edited.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
    skey VARCHAR(100) NOT NULL,
    svalue TEXT NULL,
    PRIMARY KEY (skey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS counters (
    name VARCHAR(50) NOT NULL,
    next_no BIGINT NOT NULL DEFAULT 1,
    PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS roles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(50) NOT NULL,
    name_gu VARCHAR(150) NOT NULL,
    is_system TINYINT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
    role_id BIGINT UNSIGNED NOT NULL,
    permission VARCHAR(100) NOT NULL,
    PRIMARY KEY (role_id, permission),
    KEY idx_role_permissions_permission (permission),
    CONSTRAINT fk_role_permissions_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    username VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    phone VARCHAR(30) NULL,
    active TINYINT NOT NULL DEFAULT 1,
    failed_attempts INT NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    last_login_at DATETIME NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    KEY idx_users_role (role_id),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id),
    CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_users_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- kind: partner, staff, driver, collector
CREATE TABLE IF NOT EXISTS people (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    kind VARCHAR(30) NOT NULL DEFAULT 'staff',
    phone VARCHAR(30) NULL,
    user_id BIGINT UNSIGNED NULL,
    active TINYINT NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_people_kind_active (kind, active),
    KEY idx_people_user (user_id),
    CONSTRAINT fk_people_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_modes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(50) NOT NULL,
    name_gu VARCHAR(150) NOT NULL,
    is_cash TINYINT NOT NULL DEFAULT 0,
    account_name VARCHAR(150) NULL,
    active TINYINT NOT NULL DEFAULT 1,
    sort INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payment_modes_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS expense_categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(50) NULL,
    name_gu VARCHAR(150) NOT NULL,
    active TINYINT NOT NULL DEFAULT 1,
    sort INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_expense_categories_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_types (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(50) NOT NULL,
    name_gu VARCHAR(150) NOT NULL,
    active TINYINT NOT NULL DEFAULT 1,
    sort INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_customer_types_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS water_types (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(50) NOT NULL,
    name_gu VARCHAR(150) NOT NULL,
    jar_price DECIMAL(12,2) NOT NULL DEFAULT 0,
    litre_price DECIMAL(12,2) NOT NULL DEFAULT 0,
    active TINYINT NOT NULL DEFAULT 1,
    sort INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_water_types_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS suppliers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(30) NULL,
    address TEXT NULL,
    active TINYINT NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    mobile VARCHAR(30) NULL,
    mobile2 VARCHAR(30) NULL,
    address TEXT NULL,
    area VARCHAR(150) NULL,
    map_url VARCHAR(500) NULL,
    type_id BIGINT UNSIGNED NULL,
    joined_on DATE NULL,
    regular_day VARCHAR(50) NULL,
    usual_jars INT NOT NULL DEFAULT 0,
    special_discount DECIMAL(12,2) NOT NULL DEFAULT 0,
    note TEXT NULL,
    active TINYINT NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_customers_mobile (mobile),
    KEY idx_customers_area (area),
    KEY idx_customers_type (type_id),
    KEY idx_customers_active_name (active, name),
    CONSTRAINT fk_customers_type FOREIGN KEY (type_id) REFERENCES customer_types (id) ON DELETE SET NULL,
    CONSTRAINT fk_customers_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_customers_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `number` VARCHAR(50) NOT NULL,
    driver_id BIGINT UNSIGNED NULL,
    driver_mobile VARCHAR(30) NULL,
    added_on DATE NULL,
    insurance_due DATE NULL,
    service_due DATE NULL,
    note TEXT NULL,
    active TINYINT NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vehicles_number (`number`),
    KEY idx_vehicles_driver (driver_id),
    CONSTRAINT fk_vehicles_driver FOREIGN KEY (driver_id) REFERENCES people (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- item: water_litre, jar_filled, jar_empty, jar_damaged, jar_customer, capsule
-- qty is signed. Every stock figure is SUM(qty), nothing else.
CREATE TABLE IF NOT EXISTS stock_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item VARCHAR(30) NOT NULL,
    water_type_id BIGINT UNSIGNED NULL,
    customer_id BIGINT UNSIGNED NULL,
    qty DECIMAL(12,2) NOT NULL,
    reason VARCHAR(100) NOT NULL,
    ref_type VARCHAR(50) NULL,
    ref_id BIGINT UNSIGNED NULL,
    movement_date DATE NOT NULL,
    note TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_stock_item_type (item, water_type_id),
    KEY idx_stock_ref (ref_type, ref_id),
    KEY idx_stock_customer (customer_id, item),
    KEY idx_stock_date (movement_date),
    CONSTRAINT fk_stock_water_type FOREIGN KEY (water_type_id) REFERENCES water_types (id) ON DELETE SET NULL,
    CONSTRAINT fk_stock_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
    CONSTRAINT fk_stock_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS water_production (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    production_date DATE NOT NULL,
    water_type_id BIGINT UNSIGNED NOT NULL,
    litres DECIMAL(12,2) NOT NULL DEFAULT 0,
    jars_filled INT NOT NULL DEFAULT 0,
    note TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_production_date_type (production_date, water_type_id),
    CONSTRAINT fk_production_water_type FOREIGN KEY (water_type_id) REFERENCES water_types (id),
    CONSTRAINT fk_production_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- item: capsule, jar
CREATE TABLE IF NOT EXISTS inventory_purchases (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    purchase_date DATE NOT NULL,
    item VARCHAR(30) NOT NULL,
    supplier_id BIGINT UNSIGNED NULL,
    qty DECIMAL(12,2) NOT NULL,
    cost DECIMAL(12,2) NOT NULL DEFAULT 0,
    note TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_purchases_date_item (purchase_date, item),
    CONSTRAINT fk_purchases_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE SET NULL,
    CONSTRAINT fk_purchases_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- frequency: daily, weekly, custom. weekdays: csv of 0 (Sunday) to 6.
-- slot: morning, afternoon, evening. status: active, paused
CREATE TABLE IF NOT EXISTS recurring_orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id BIGINT UNSIGNED NOT NULL,
    frequency VARCHAR(20) NOT NULL DEFAULT 'daily',
    weekdays VARCHAR(30) NULL,
    interval_days INT NOT NULL DEFAULT 1,
    start_date DATE NOT NULL,
    end_date DATE NULL,
    delivery_time TIME NULL,
    slot VARCHAR(20) NOT NULL DEFAULT 'morning',
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    paused_until DATE NULL,
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    driver_id BIGINT UNSIGNED NULL,
    vehicle_id BIGINT UNSIGNED NULL,
    note TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_recurring_customer (customer_id),
    KEY idx_recurring_status (status, start_date),
    CONSTRAINT fk_recurring_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
    CONSTRAINT fk_recurring_driver FOREIGN KEY (driver_id) REFERENCES people (id) ON DELETE SET NULL,
    CONSTRAINT fk_recurring_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (id) ON DELETE SET NULL,
    CONSTRAINT fk_recurring_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_recurring_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- item_type: jar, capsule
CREATE TABLE IF NOT EXISTS recurring_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    recurring_id BIGINT UNSIGNED NOT NULL,
    item_type VARCHAR(20) NOT NULL,
    water_type_id BIGINT UNSIGNED NULL,
    qty INT NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_recurring_items_recurring (recurring_id),
    CONSTRAINT fk_recurring_items_recurring FOREIGN KEY (recurring_id) REFERENCES recurring_orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_recurring_items_water_type FOREIGN KEY (water_type_id) REFERENCES water_types (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recurring_skips (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    recurring_id BIGINT UNSIGNED NOT NULL,
    skip_date DATE NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_recurring_skips_pair (recurring_id, skip_date),
    CONSTRAINT fk_recurring_skips_recurring FOREIGN KEY (recurring_id) REFERENCES recurring_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- status: new, confirmed, ready, out, delivered, cancelled
-- delivery_status: pending, assigned, out, delivered, failed, rescheduled
-- stock_applied is the exactly once guard for delivery stock.
-- Unique recurring_id + delivery_date makes auto generation idempotent.
-- MySQL allows many NULL recurring_id rows in that unique key.
CREATE TABLE IF NOT EXISTS orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_no VARCHAR(50) NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    recurring_id BIGINT UNSIGNED NULL,
    order_date DATE NOT NULL,
    delivery_date DATE NOT NULL,
    delivery_time TIME NULL,
    slot VARCHAR(20) NOT NULL DEFAULT 'morning',
    status VARCHAR(30) NOT NULL DEFAULT 'new',
    delivery_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    driver_id BIGINT UNSIGNED NULL,
    vehicle_id BIGINT UNSIGNED NULL,
    out_at DATETIME NULL,
    delivered_at DATETIME NULL,
    fail_reason TEXT NULL,
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    discount_reason VARCHAR(255) NULL,
    discount_by BIGINT UNSIGNED NULL,
    due_date DATE NULL,
    promise_date DATE NULL,
    note TEXT NULL,
    stock_applied TINYINT NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_order_no (order_no),
    UNIQUE KEY uq_orders_recurring_date (recurring_id, delivery_date),
    KEY idx_orders_customer (customer_id, delivery_date),
    KEY idx_orders_delivery (delivery_date, status),
    KEY idx_orders_status (status),
    KEY idx_orders_driver (driver_id, delivery_date),
    KEY idx_orders_vehicle (vehicle_id, delivery_date),
    CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
    CONSTRAINT fk_orders_recurring FOREIGN KEY (recurring_id) REFERENCES recurring_orders (id) ON DELETE SET NULL,
    CONSTRAINT fk_orders_driver FOREIGN KEY (driver_id) REFERENCES people (id) ON DELETE SET NULL,
    CONSTRAINT fk_orders_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (id) ON DELETE SET NULL,
    CONSTRAINT fk_orders_discount_by FOREIGN KEY (discount_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_orders_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_orders_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    item_type VARCHAR(20) NOT NULL,
    water_type_id BIGINT UNSIGNED NULL,
    qty INT NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_order_items_order (order_id),
    KEY idx_order_items_type (item_type, water_type_id),
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_order_items_water_type FOREIGN KEY (water_type_id) REFERENCES water_types (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jar_returns (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    return_date DATE NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    order_id BIGINT UNSIGNED NULL,
    qty INT NOT NULL DEFAULT 0,
    damaged_qty INT NOT NULL DEFAULT 0,
    received_by BIGINT UNSIGNED NULL,
    note TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_jar_returns_customer (customer_id, return_date),
    KEY idx_jar_returns_order (order_id),
    CONSTRAINT fk_jar_returns_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
    CONSTRAINT fk_jar_returns_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE SET NULL,
    CONSTRAINT fk_jar_returns_received_by FOREIGN KEY (received_by) REFERENCES people (id) ON DELETE SET NULL,
    CONSTRAINT fk_jar_returns_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS retail_sales (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sale_date DATE NOT NULL,
    sale_time TIME NULL,
    customer_id BIGINT UNSIGNED NULL,
    customer_name VARCHAR(150) NULL,
    bottle_litres DECIMAL(12,2) NOT NULL DEFAULT 0,
    bottle_qty INT NOT NULL DEFAULT 0,
    water_type_id BIGINT UNSIGNED NOT NULL,
    price_per_litre DECIMAL(12,2) NOT NULL DEFAULT 0,
    total DECIMAL(12,2) NOT NULL DEFAULT 0,
    received DECIMAL(12,2) NOT NULL DEFAULT 0,
    mode_id BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_retail_date (sale_date),
    KEY idx_retail_customer (customer_id),
    CONSTRAINT fk_retail_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
    CONSTRAINT fk_retail_water_type FOREIGN KEY (water_type_id) REFERENCES water_types (id),
    CONSTRAINT fk_retail_mode FOREIGN KEY (mode_id) REFERENCES payment_modes (id) ON DELETE SET NULL,
    CONSTRAINT fk_retail_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bills (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    bill_no VARCHAR(50) NOT NULL,
    customer_id BIGINT UNSIGNED NULL,
    order_id BIGINT UNSIGNED NULL,
    retail_sale_id BIGINT UNSIGNED NULL,
    bill_date DATE NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    discount_reason VARCHAR(255) NULL,
    discount_by BIGINT UNSIGNED NULL,
    total DECIMAL(12,2) NOT NULL DEFAULT 0,
    due_date DATE NULL,
    promise_date DATE NULL,
    note TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bills_bill_no (bill_no),
    UNIQUE KEY uq_bills_order (order_id),
    UNIQUE KEY uq_bills_retail_sale (retail_sale_id),
    KEY idx_bills_customer (customer_id, bill_date),
    KEY idx_bills_due (due_date),
    CONSTRAINT fk_bills_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
    CONSTRAINT fk_bills_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE SET NULL,
    CONSTRAINT fk_bills_retail_sale FOREIGN KEY (retail_sale_id) REFERENCES retail_sales (id) ON DELETE SET NULL,
    CONSTRAINT fk_bills_discount_by FOREIGN KEY (discount_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_bills_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_bills_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- kind: normal, advance, reversal. A negative amount is a reversal entry.
-- Financial entries are never deleted, they are reversed.
CREATE TABLE IF NOT EXISTS payments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id BIGINT UNSIGNED NULL,
    bill_id BIGINT UNSIGNED NULL,
    payment_date DATE NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    mode_id BIGINT UNSIGNED NOT NULL,
    txn_id VARCHAR(150) NULL,
    collected_by BIGINT UNSIGNED NULL,
    entered_by BIGINT UNSIGNED NULL,
    kind VARCHAR(20) NOT NULL DEFAULT 'normal',
    reversal_of BIGINT UNSIGNED NULL,
    remark TEXT NULL,
    proof_path VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_payments_customer (customer_id, payment_date),
    KEY idx_payments_bill (bill_id),
    KEY idx_payments_date (payment_date),
    KEY idx_payments_mode (mode_id, payment_date),
    KEY idx_payments_reversal_of (reversal_of),
    CONSTRAINT fk_payments_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
    CONSTRAINT fk_payments_bill FOREIGN KEY (bill_id) REFERENCES bills (id) ON DELETE SET NULL,
    CONSTRAINT fk_payments_mode FOREIGN KEY (mode_id) REFERENCES payment_modes (id),
    CONSTRAINT fk_payments_collected_by FOREIGN KEY (collected_by) REFERENCES people (id) ON DELETE SET NULL,
    CONSTRAINT fk_payments_entered_by FOREIGN KEY (entered_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_payments_reversal_of FOREIGN KEY (reversal_of) REFERENCES payments (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- status: approved, pending. A negative amount is a reversal entry.
CREATE TABLE IF NOT EXISTS expenses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    expense_date DATE NOT NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    mode_id BIGINT UNSIGNED NULL,
    spent_by BIGINT UNSIGNED NULL,
    paid_to VARCHAR(150) NULL,
    vehicle_id BIGINT UNSIGNED NULL,
    description TEXT NULL,
    receipt_path VARCHAR(500) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'approved',
    approved_by BIGINT UNSIGNED NULL,
    reversal_of BIGINT UNSIGNED NULL,
    entered_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_expenses_date_status (expense_date, status),
    KEY idx_expenses_category (category_id, expense_date),
    KEY idx_expenses_vehicle (vehicle_id, expense_date),
    KEY idx_expenses_reversal_of (reversal_of),
    CONSTRAINT fk_expenses_category FOREIGN KEY (category_id) REFERENCES expense_categories (id),
    CONSTRAINT fk_expenses_mode FOREIGN KEY (mode_id) REFERENCES payment_modes (id) ON DELETE SET NULL,
    CONSTRAINT fk_expenses_spent_by FOREIGN KEY (spent_by) REFERENCES people (id) ON DELETE SET NULL,
    CONSTRAINT fk_expenses_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (id) ON DELETE SET NULL,
    CONSTRAINT fk_expenses_approved_by FOREIGN KEY (approved_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_expenses_reversal_of FOREIGN KEY (reversal_of) REFERENCES expenses (id) ON DELETE SET NULL,
    CONSTRAINT fk_expenses_entered_by FOREIGN KEY (entered_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- kind: petrol, maintenance, service, repair, insurance, other
CREATE TABLE IF NOT EXISTS vehicle_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    log_date DATE NOT NULL,
    kind VARCHAR(30) NOT NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    expense_id BIGINT UNSIGNED NULL,
    note TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_vehicle_logs_vehicle (vehicle_id, log_date),
    KEY idx_vehicle_logs_kind (kind, log_date),
    CONSTRAINT fk_vehicle_logs_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (id),
    CONSTRAINT fk_vehicle_logs_expense FOREIGN KEY (expense_id) REFERENCES expenses (id) ON DELETE SET NULL,
    CONSTRAINT fk_vehicle_logs_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cash_closings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    closing_date DATE NOT NULL,
    expected_cash DECIMAL(12,2) NOT NULL DEFAULT 0,
    counted_cash DECIMAL(12,2) NOT NULL DEFAULT 0,
    difference DECIMAL(12,2) NOT NULL DEFAULT 0,
    closed_by BIGINT UNSIGNED NULL,
    note TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cash_closings_date (closing_date),
    CONSTRAINT fk_cash_closings_closed_by FOREIGN KEY (closed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- kind: filter, light_bill, service, payment, expense, closing, other
CREATE TABLE IF NOT EXISTS reminders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    kind VARCHAR(50) NOT NULL DEFAULT 'other',
    due_date DATE NOT NULL,
    repeat_days INT NULL,
    vehicle_id BIGINT UNSIGNED NULL,
    customer_id BIGINT UNSIGNED NULL,
    done_at DATETIME NULL,
    note TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_reminders_due (due_date, done_at),
    CONSTRAINT fk_reminders_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (id) ON DELETE SET NULL,
    CONSTRAINT fk_reminders_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
    CONSTRAINT fk_reminders_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Also the live update version: MAX(id) is what api.php polls.
CREATE TABLE IF NOT EXISTS activity_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL,
    module VARCHAR(50) NOT NULL,
    action VARCHAR(100) NOT NULL,
    ref VARCHAR(150) NULL,
    old_json TEXT NULL,
    new_json TEXT NULL,
    ip VARCHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_activity_user (user_id, created_at),
    KEY idx_activity_module (module, created_at),
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
