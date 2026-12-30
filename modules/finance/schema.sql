-- =====================================================================
-- Mechavision Finance module — schema + seed data
-- MySQL 8 / MariaDB 10.4+, utf8mb4. Safe to re-run (IF NOT EXISTS +
-- INSERT IGNORE / ON DUPLICATE KEY UPDATE for reference data).
-- Money is DECIMAL(19,2); exchange rates DECIMAL(19,8).
-- rate_per_usd means: 1 USD = rate units of the currency.
-- =====================================================================
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- Chart of accounts
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_fin_accounts (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code            VARCHAR(20)  NOT NULL,
    name_ku         VARCHAR(190) NOT NULL DEFAULT '',
    name_ar         VARCHAR(190) NOT NULL DEFAULT '',
    name_en         VARCHAR(190) NOT NULL DEFAULT '',
    type            ENUM('asset','liability','equity','revenue','expense') NOT NULL DEFAULT 'asset',
    parent_id       BIGINT UNSIGNED NULL,
    currency        CHAR(3) NOT NULL DEFAULT 'USD',
    opening_balance DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    description     VARCHAR(500) NOT NULL DEFAULT '',
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    sort_order      INT NOT NULL DEFAULT 0,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fin_accounts_code (code),
    KEY idx_fin_accounts_type (type),
    KEY idx_fin_accounts_parent (parent_id),
    CONSTRAINT fk_fin_accounts_parent FOREIGN KEY (parent_id)
        REFERENCES mv_fin_accounts (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Journal entries (double-entry header)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_fin_journal_entries (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    entry_no   VARCHAR(30) NOT NULL,
    entry_date DATE NOT NULL,
    memo_ku    VARCHAR(500) NOT NULL DEFAULT '',
    memo_ar    VARCHAR(500) NOT NULL DEFAULT '',
    memo_en    VARCHAR(500) NOT NULL DEFAULT '',
    reference  VARCHAR(120) NOT NULL DEFAULT '',
    status     ENUM('draft','posted','reversed') NOT NULL DEFAULT 'posted',
    currency   CHAR(3) NOT NULL DEFAULT 'USD',
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fin_je_no (entry_no),
    KEY idx_fin_je_date (entry_date),
    KEY idx_fin_je_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal lines: exactly one of debit/credit is positive (enforced in
-- lib.php fin_journal_balance() and by the CHECK below where supported).
CREATE TABLE IF NOT EXISTS mv_fin_journal_lines (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    entry_id   BIGINT UNSIGNED NOT NULL,
    account_id BIGINT UNSIGNED NOT NULL,
    debit      DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    credit     DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    memo       VARCHAR(500) NOT NULL DEFAULT '',
    line_no    INT NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_fin_jl_entry (entry_id),
    KEY idx_fin_jl_account (account_id),
    CONSTRAINT fk_fin_jl_entry FOREIGN KEY (entry_id)
        REFERENCES mv_fin_journal_entries (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_fin_jl_account FOREIGN KEY (account_id)
        REFERENCES mv_fin_accounts (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_fin_jl_amounts CHECK (debit >= 0 AND credit >= 0 AND NOT (debit > 0 AND credit > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Income / expense ledger (simple day-to-day book)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_fin_transactions (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    entry_date       DATE NOT NULL,
    kind             ENUM('income','expense') NOT NULL,
    account_id       BIGINT UNSIGNED NULL,
    category         VARCHAR(120) NOT NULL DEFAULT '',
    amount           DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    currency         CHAR(3) NOT NULL DEFAULT 'USD',
    method           ENUM('cash','bank','transfer','card') NOT NULL DEFAULT 'cash',
    counterparty     VARCHAR(190) NOT NULL DEFAULT '',
    reference        VARCHAR(120) NOT NULL DEFAULT '',
    notes            VARCHAR(500) NOT NULL DEFAULT '',
    journal_entry_id BIGINT UNSIGNED NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fin_tx_date (entry_date),
    KEY idx_fin_tx_kind (kind),
    KEY idx_fin_tx_account (account_id),
    CONSTRAINT fk_fin_tx_account FOREIGN KEY (account_id)
        REFERENCES mv_fin_accounts (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_fin_tx_journal FOREIGN KEY (journal_entry_id)
        REFERENCES mv_fin_journal_entries (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_fin_tx_amount CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Invoices (extended) + items + payments
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_fin_invoices (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    invoice_no      VARCHAR(30) NOT NULL,
    client_name     VARCHAR(190) NOT NULL DEFAULT '',
    client_email    VARCHAR(190) NOT NULL DEFAULT '',
    client_phone    VARCHAR(60)  NOT NULL DEFAULT '',
    issue_date      DATE NOT NULL,
    due_date        DATE NULL,
    currency        CHAR(3) NOT NULL DEFAULT 'USD',
    subtotal        DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    discount_pct    DECIMAL(7,3)  NOT NULL DEFAULT 0.000,
    discount_amount DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    tax_pct         DECIMAL(7,3)  NOT NULL DEFAULT 0.000,
    tax_amount      DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    total           DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    paid_amount     DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    status          ENUM('draft','unpaid','partial','paid','overdue','cancelled') NOT NULL DEFAULT 'unpaid',
    notes           VARCHAR(1000) NOT NULL DEFAULT '',
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fin_inv_no (invoice_no),
    KEY idx_fin_inv_status (status),
    KEY idx_fin_inv_due (due_date),
    KEY idx_fin_inv_issue (issue_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_fin_invoice_items (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    invoice_id   BIGINT UNSIGNED NOT NULL,
    description  VARCHAR(500) NOT NULL DEFAULT '',
    quantity     DECIMAL(14,3) NOT NULL DEFAULT 1.000,
    unit_price   DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    discount_pct DECIMAL(7,3)  NOT NULL DEFAULT 0.000,
    line_total   DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    sort_order   INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_fin_ii_invoice (invoice_id),
    CONSTRAINT fk_fin_ii_invoice FOREIGN KEY (invoice_id)
        REFERENCES mv_fin_invoices (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_fin_payments (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    invoice_id BIGINT UNSIGNED NOT NULL,
    amount     DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    paid_on    DATE NOT NULL,
    method     ENUM('cash','bank','transfer','card') NOT NULL DEFAULT 'cash',
    reference  VARCHAR(120) NOT NULL DEFAULT '',
    notes      VARCHAR(500) NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fin_pay_invoice (invoice_id),
    KEY idx_fin_pay_date (paid_on),
    CONSTRAINT fk_fin_pay_invoice FOREIGN KEY (invoice_id)
        REFERENCES mv_fin_invoices (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_fin_pay_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Budgets (monthly when period_month set, yearly when NULL)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_fin_budgets (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name_ku      VARCHAR(190) NOT NULL DEFAULT '',
    name_ar      VARCHAR(190) NOT NULL DEFAULT '',
    name_en      VARCHAR(190) NOT NULL DEFAULT '',
    account_id   BIGINT UNSIGNED NULL,
    category     VARCHAR(120) NOT NULL DEFAULT '',
    kind         ENUM('income','expense') NOT NULL DEFAULT 'expense',
    period_year  SMALLINT UNSIGNED NOT NULL,
    period_month TINYINT UNSIGNED NULL,
    amount       DECIMAL(19,2) NOT NULL DEFAULT 0.00,
    currency     CHAR(3) NOT NULL DEFAULT 'USD',
    notes        VARCHAR(500) NOT NULL DEFAULT '',
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fin_bud_period (period_year, period_month),
    KEY idx_fin_bud_account (account_id),
    CONSTRAINT fk_fin_bud_account FOREIGN KEY (account_id)
        REFERENCES mv_fin_accounts (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_fin_bud_month CHECK (period_month IS NULL OR period_month BETWEEN 1 AND 12)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Currency rates (manual, admin-maintained)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_fin_currency_rates (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code         CHAR(3) NOT NULL,
    name_ku      VARCHAR(120) NOT NULL DEFAULT '',
    name_ar      VARCHAR(120) NOT NULL DEFAULT '',
    name_en      VARCHAR(120) NOT NULL DEFAULT '',
    symbol       VARCHAR(10) NOT NULL DEFAULT '',
    rate_per_usd DECIMAL(19,8) NOT NULL DEFAULT 1.00000000,
    decimals     TINYINT UNSIGNED NOT NULL DEFAULT 2,
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fin_rate_code (code),
    CONSTRAINT chk_fin_rate_positive CHECK (rate_per_usd > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- Seed: currency rates (indicative — admin updates them in admin.php)
-- =====================================================================
INSERT INTO mv_fin_currency_rates (code, name_ku, name_ar, name_en, symbol, rate_per_usd, decimals) VALUES
    ('USD', 'دۆلاری ئەمریکی', 'الدولار الأمريكي', 'US Dollar',   '$',   1.00000000,    2),
    ('IQD', 'دیناری عێراقی',  'الدينار العراقي',  'Iraqi Dinar', 'د.ع', 1310.00000000, 0),
    ('EUR', 'یۆرۆ',           'اليورو',           'Euro',        '€',   0.92000000,    2)
ON DUPLICATE KEY UPDATE
    name_ku = VALUES(name_ku), name_ar = VALUES(name_ar), name_en = VALUES(name_en),
    symbol = VALUES(symbol), decimals = VALUES(decimals);
-- Note: rate_per_usd is deliberately NOT overwritten on re-import, so an
-- admin's live rate survives running this file again.

-- =====================================================================
-- Seed: chart of accounts (1000 assets, 2000 liabilities, 3000 equity,
-- 4000 revenue, 5000 expenses). Codes 1010/1020 = cash/bank by convention.
-- =====================================================================
INSERT IGNORE INTO mv_fin_accounts (id, code, name_ku, name_ar, name_en, type, sort_order) VALUES
    (1,  '1010', 'نەقدی لە دەستدا',        'النقد في الصندوق',      'Cash on hand',        'asset',     10),
    (2,  '1020', 'هەژماری بانک',           'الحساب البنكي',         'Bank account',        'asset',     20),
    (3,  '1030', 'قەرزی کڕیاران',          'ذمم العملاء',           'Accounts receivable', 'asset',     30),
    (4,  '1040', 'کۆگا / ئامێر',           'المخزون والمعدات',      'Inventory & equipment','asset',    40),
    (5,  '2010', 'قەرزی دابینکەران',       'ذمم الموردين',          'Accounts payable',    'liability', 50),
    (6,  '2020', 'باجی دراوە',             'الضريبة المستحقة',      'Tax payable',         'liability', 60),
    (7,  '2030', 'قەرزی بانک',             'قروض بنكية',            'Bank loans',          'liability', 70),
    (8,  '3010', 'سەرمایەی خاوەن',         'رأس مال المالك',        'Owner capital',       'equity',    80),
    (9,  '3020', 'قازانجی هەڵگیراو',      'الأرباح المحتجزة',      'Retained earnings',   'equity',    90),
    (10, '4010', 'داهاتی خزمەتگوزاری',     'إيرادات الخدمات',       'Service revenue',     'revenue',  100),
    (11, '4020', 'داهاتی پڕۆژەکان',        'إيرادات المشاريع',      'Project revenue',     'revenue',  110),
    (12, '4030', 'داهاتی خولەکان',         'إيرادات الدورات',       'Course revenue',      'revenue',  120),
    (13, '5010', 'مووچە',                  'الرواتب',               'Salaries',            'expense',  130),
    (14, '5020', 'کرێی شوێن',              'الإيجار',               'Rent',                'expense',  140),
    (15, '5030', 'کارەبا و ئینتەرنێت',     'الكهرباء والإنترنت',    'Utilities & internet','expense',  150),
    (16, '5040', 'کەرەستە و ئامێر',        'المواد والمعدات',       'Materials & hardware','expense',  160),
    (17, '5050', 'بازاڕگەری',              'التسويق',               'Marketing',           'expense',  170),
    (18, '5060', 'گواستنەوە',              'النقل',                 'Transport',           'expense',  180),
    (19, '5070', 'نەرمەکاڵا و هۆستینگ',    'البرمجيات والاستضافة',  'Software & hosting',  'expense',  190),
    (20, '5080', 'خەرجی تر',               'مصروفات أخرى',          'Other expenses',      'expense',  200);

-- =====================================================================
-- Seed: sample balanced journal entries (safe to delete after testing)
-- JE seed 1: owner puts 2,000 USD cash in.  Dr Cash / Cr Owner capital
-- JE seed 2: first project paid 750.   Dr Bank / Cr Project revenue
-- JE seed 3: rent paid 300 cash.       Dr Rent / Cr Cash
-- =====================================================================
INSERT IGNORE INTO mv_fin_journal_entries
    (id, entry_no, entry_date, memo_ku, memo_ar, memo_en, reference, status, currency) VALUES
    (1, 'JE-SEED-0001', CURDATE(), 'سەرمایەی دەستپێکی خاوەن', 'رأس المال الافتتاحي', 'Owner opening capital', 'SEED', 'posted', 'USD'),
    (2, 'JE-SEED-0002', CURDATE(), 'پارەی پڕۆژەی یەکەم',      'دفعة المشروع الأول',   'First project payment', 'SEED', 'posted', 'USD'),
    (3, 'JE-SEED-0003', CURDATE(), 'کرێی مانگانە',            'الإيجار الشهري',       'Monthly rent',          'SEED', 'posted', 'USD');

INSERT IGNORE INTO mv_fin_journal_lines (id, entry_id, account_id, debit, credit, memo, line_no) VALUES
    (1, 1, 1,  2000.00, 0.00,    'Cash in',        1),
    (2, 1, 8,  0.00,    2000.00, 'Owner capital',  2),
    (3, 2, 2,  750.00,  0.00,    'Bank received',  1),
    (4, 2, 11, 0.00,    750.00,  'Project revenue',2),
    (5, 3, 14, 300.00,  0.00,    'Rent expense',   1),
    (6, 3, 1,  0.00,    300.00,  'Cash out',       2);

-- Seed: matching simple ledger rows
INSERT IGNORE INTO mv_fin_transactions
    (id, entry_date, kind, account_id, category, amount, currency, method, counterparty, reference) VALUES
    (1, CURDATE(), 'income',  11, 'projects', 750.00, 'USD', 'bank', 'Sample client', 'SEED'),
    (2, CURDATE(), 'expense', 14, 'rent',     300.00, 'USD', 'cash', 'Landlord',      'SEED'),
    (3, CURDATE(), 'expense', 15, 'utilities', 45.00, 'USD', 'cash', 'Electricity',   'SEED');

-- Seed: one sample invoice, partially paid
-- 2 x 250.00 + 1 x 100.00 = 600.00; 10% discount = 540.00; 5% tax = 27.00; total 567.00
INSERT IGNORE INTO mv_fin_invoices
    (id, invoice_no, client_name, client_email, issue_date, due_date, currency,
     subtotal, discount_pct, discount_amount, tax_pct, tax_amount, total, paid_amount, status, notes) VALUES
    (1, 'INV-SEED-0001', 'Sample Client', 'client@example.com', CURDATE(),
     DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'USD',
     600.00, 10.000, 60.00, 5.000, 27.00, 567.00, 200.00, 'partial', 'Seed invoice — delete after testing.');

INSERT IGNORE INTO mv_fin_invoice_items (id, invoice_id, description, quantity, unit_price, discount_pct, line_total, sort_order) VALUES
    (1, 1, 'Robotics prototype work', 2.000, 250.00, 0.000, 500.00, 1),
    (2, 1, 'Training session',        1.000, 100.00, 0.000, 100.00, 2);

INSERT IGNORE INTO mv_fin_payments (id, invoice_id, amount, paid_on, method, reference, notes) VALUES
    (1, 1, 200.00, CURDATE(), 'transfer', 'SEED-PAY-1', 'Deposit');

-- Seed: budgets for the current year (monthly rent + yearly marketing)
INSERT IGNORE INTO mv_fin_budgets
    (id, name_ku, name_ar, name_en, account_id, category, kind, period_year, period_month, amount, currency) VALUES
    (1, 'بودجەی کرێ',      'ميزانية الإيجار',  'Rent budget',      14, 'rent',      'expense', YEAR(CURDATE()), MONTH(CURDATE()), 350.00,  'USD'),
    (2, 'بودجەی بازاڕگەری','ميزانية التسويق',  'Marketing budget', 17, 'marketing', 'expense', YEAR(CURDATE()), NULL,            1200.00, 'USD'),
    (3, 'ئامانجی داهات',    'هدف الإيرادات',    'Revenue target',   11, 'projects',  'income',  YEAR(CURDATE()), NULL,            10000.00,'USD');
