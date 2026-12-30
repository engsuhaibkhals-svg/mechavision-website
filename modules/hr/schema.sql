-- ============================================================================
-- Mechavision HR module — schema.sql
-- Employees, departments, positions, attendance, leave, payroll-lite,
-- recruitment (openings / candidates / interviews), performance reviews,
-- goals, announcements. Org chart is derived from mv_hr_employees.manager_id.
--
-- Import AFTER the main database.sql, into the same database:
--   mysql -u root mechavision < modules/hr/schema.sql
-- Safe to re-run: every CREATE uses IF NOT EXISTS and every seed row uses
-- INSERT IGNORE keyed on a UNIQUE column, so existing data is never touched.
-- No passwords are stored anywhere in this module.
-- ============================================================================
SET NAMES utf8mb4;
-- ---------------------------------------------------------------- departments
CREATE TABLE IF NOT EXISTS mv_hr_departments (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code        VARCHAR(30)  NOT NULL, name_ku     VARCHAR(140) NOT NULL DEFAULT '', name_ar     VARCHAR(140) NOT NULL DEFAULT '',
  name_en     VARCHAR(140) NOT NULL DEFAULT '', desc_ku     TEXT NULL, desc_ar     TEXT NULL,
  desc_en     TEXT NULL, manager_id  INT UNSIGNED NULL, location    VARCHAR(140) NOT NULL DEFAULT '',
  color       VARCHAR(7)   NOT NULL DEFAULT '#e8102e', sort_order  INT NOT NULL DEFAULT 0, is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_hr_dept_code (code),
  KEY idx_hr_dept_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ------------------------------------------------------------------ positions
CREATE TABLE IF NOT EXISTS mv_hr_positions (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code          VARCHAR(30)  NOT NULL, department_id INT UNSIGNED NULL, title_ku      VARCHAR(160) NOT NULL DEFAULT '',
  title_ar      VARCHAR(160) NOT NULL DEFAULT '', title_en      VARCHAR(160) NOT NULL DEFAULT '', level         VARCHAR(40)  NOT NULL DEFAULT 'mid',
  min_salary    DECIMAL(14,2) NOT NULL DEFAULT 0, max_salary    DECIMAL(14,2) NOT NULL DEFAULT 0, headcount     INT UNSIGNED NOT NULL DEFAULT 1,
  is_active     TINYINT(1) NOT NULL DEFAULT 1, created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hr_pos_code (code), KEY idx_hr_pos_dept (department_id), CONSTRAINT fk_hr_pos_dept FOREIGN KEY (department_id)
    REFERENCES mv_hr_departments (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ------------------------------------------------------------------ employees
CREATE TABLE IF NOT EXISTS mv_hr_employees (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code            VARCHAR(30)  NOT NULL, full_name       VARCHAR(160) NOT NULL, name_ku         VARCHAR(160) NOT NULL DEFAULT '',
  name_ar         VARCHAR(160) NOT NULL DEFAULT '', email           VARCHAR(180) NOT NULL DEFAULT '',
  phone           VARCHAR(40)  NOT NULL DEFAULT '', department_id   INT UNSIGNED NULL, position_id     INT UNSIGNED NULL, manager_id      INT UNSIGNED NULL,
  employment_type ENUM('full_time','part_time','contract','intern','freelance')
                  NOT NULL DEFAULT 'full_time', status          ENUM('active','probation','on_leave','suspended','left')
                  NOT NULL DEFAULT 'active', hire_date       DATE NULL, end_date        DATE NULL, birth_date      DATE NULL,
  gender          ENUM('male','female','other','') NOT NULL DEFAULT '', city            VARCHAR(100) NOT NULL DEFAULT '',
  address         VARCHAR(255) NOT NULL DEFAULT '', emergency_name  VARCHAR(140) NOT NULL DEFAULT '',
  emergency_phone VARCHAR(40)  NOT NULL DEFAULT '', base_salary     DECIMAL(14,2) NOT NULL DEFAULT 0,
  currency        VARCHAR(8)   NOT NULL DEFAULT 'IQD', work_hours_day  DECIMAL(4,2) NOT NULL DEFAULT 8.00,
  work_days_week  TINYINT UNSIGNED NOT NULL DEFAULT 5, annual_leave_days DECIMAL(5,1) NOT NULL DEFAULT 21.0, bio_ku          TEXT NULL,
  bio_ar          TEXT NULL, bio_en          TEXT NULL, skills          VARCHAR(500) NOT NULL DEFAULT '',
  photo           VARCHAR(255) NOT NULL DEFAULT '', is_public       TINYINT(1) NOT NULL DEFAULT 1, sort_order      INT NOT NULL DEFAULT 0,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_hr_emp_code (code),
  KEY idx_hr_emp_dept (department_id), KEY idx_hr_emp_pos (position_id), KEY idx_hr_emp_manager (manager_id), KEY idx_hr_emp_status (status, is_public),
  CONSTRAINT fk_hr_emp_dept FOREIGN KEY (department_id)
    REFERENCES mv_hr_departments (id) ON DELETE SET NULL ON UPDATE CASCADE, CONSTRAINT fk_hr_emp_pos FOREIGN KEY (position_id)
    REFERENCES mv_hr_positions (id) ON DELETE SET NULL ON UPDATE CASCADE, CONSTRAINT fk_hr_emp_manager FOREIGN KEY (manager_id)
    REFERENCES mv_hr_employees (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ----------------------------------------------------------------- attendance
CREATE TABLE IF NOT EXISTS mv_hr_attendance (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, employee_id  INT UNSIGNED NOT NULL, work_date    DATE NOT NULL, check_in     DATETIME NULL,
  check_out    DATETIME NULL, break_minutes INT UNSIGNED NOT NULL DEFAULT 0, status       ENUM('present','late','absent','leave','holiday','remote','half_day')
               NOT NULL DEFAULT 'present', source       ENUM('admin','kiosk','manual','import') NOT NULL DEFAULT 'admin', note         VARCHAR(255) NOT NULL DEFAULT '',
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_hr_att_emp_date (employee_id, work_date),
  KEY idx_hr_att_date (work_date, status), CONSTRAINT fk_hr_att_emp FOREIGN KEY (employee_id)
    REFERENCES mv_hr_employees (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- --------------------------------------------------------------- leave types
CREATE TABLE IF NOT EXISTS mv_hr_leave_types (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code        VARCHAR(30) NOT NULL, name_ku     VARCHAR(120) NOT NULL DEFAULT '', name_ar     VARCHAR(120) NOT NULL DEFAULT '',
  name_en     VARCHAR(120) NOT NULL DEFAULT '', default_days DECIMAL(5,1) NOT NULL DEFAULT 0, is_paid     TINYINT(1) NOT NULL DEFAULT 1,
  requires_approval TINYINT(1) NOT NULL DEFAULT 1, color       VARCHAR(7) NOT NULL DEFAULT '#c9ccd4', is_active   TINYINT(1) NOT NULL DEFAULT 1, UNIQUE KEY uq_hr_leave_type_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ------------------------------------------------------------- leave balances
CREATE TABLE IF NOT EXISTS mv_hr_leave_balances (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, employee_id   INT UNSIGNED NOT NULL, leave_type_id INT UNSIGNED NOT NULL, year          SMALLINT UNSIGNED NOT NULL,
  entitled_days DECIMAL(5,1) NOT NULL DEFAULT 0, carried_days  DECIMAL(5,1) NOT NULL DEFAULT 0, used_days     DECIMAL(5,1) NOT NULL DEFAULT 0,
  adjustment_days DECIMAL(5,1) NOT NULL DEFAULT 0, note          VARCHAR(255) NOT NULL DEFAULT '', created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_hr_balance (employee_id, leave_type_id, year),
  CONSTRAINT fk_hr_bal_emp FOREIGN KEY (employee_id)
    REFERENCES mv_hr_employees (id) ON DELETE CASCADE ON UPDATE CASCADE, CONSTRAINT fk_hr_bal_type FOREIGN KEY (leave_type_id)
    REFERENCES mv_hr_leave_types (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ------------------------------------------------------------- leave requests
CREATE TABLE IF NOT EXISTS mv_hr_leave_requests (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, employee_id   INT UNSIGNED NOT NULL, leave_type_id INT UNSIGNED NOT NULL, start_date    DATE NOT NULL,
  end_date      DATE NOT NULL, days          DECIMAL(5,1) NOT NULL DEFAULT 0, half_day      TINYINT(1) NOT NULL DEFAULT 0, reason        VARCHAR(500) NOT NULL DEFAULT '',
  status        ENUM('pending','approved','rejected','cancelled')
                NOT NULL DEFAULT 'pending', decided_by    VARCHAR(140) NOT NULL DEFAULT '', decided_at    DATETIME NULL, decision_note VARCHAR(500) NOT NULL DEFAULT '',
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_hr_leave_emp (employee_id, status),
  KEY idx_hr_leave_dates (start_date, end_date), CONSTRAINT fk_hr_leave_emp FOREIGN KEY (employee_id)
    REFERENCES mv_hr_employees (id) ON DELETE CASCADE ON UPDATE CASCADE, CONSTRAINT fk_hr_leave_type FOREIGN KEY (leave_type_id)
    REFERENCES mv_hr_leave_types (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ------------------------------------------------- salary components (allowances
-- and deductions that repeat every month for one employee)
CREATE TABLE IF NOT EXISTS mv_hr_pay_components (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, employee_id  INT UNSIGNED NOT NULL, kind         ENUM('allowance','deduction') NOT NULL DEFAULT 'allowance',
  name_ku      VARCHAR(140) NOT NULL DEFAULT '', name_ar      VARCHAR(140) NOT NULL DEFAULT '', name_en      VARCHAR(140) NOT NULL DEFAULT '',
  amount       DECIMAL(14,2) NOT NULL DEFAULT 0, is_percent   TINYINT(1) NOT NULL DEFAULT 0, is_active    TINYINT(1) NOT NULL DEFAULT 1,
  starts_on    DATE NULL, ends_on      DATE NULL, created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP, KEY idx_hr_comp_emp (employee_id, kind, is_active),
  CONSTRAINT fk_hr_comp_emp FOREIGN KEY (employee_id)
    REFERENCES mv_hr_employees (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- --------------------------------------------------------------- payroll runs
CREATE TABLE IF NOT EXISTS mv_hr_payroll_runs (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, period_year  SMALLINT UNSIGNED NOT NULL, period_month TINYINT UNSIGNED NOT NULL, title        VARCHAR(160) NOT NULL DEFAULT '',
  status       ENUM('draft','approved','paid','cancelled') NOT NULL DEFAULT 'draft', currency     VARCHAR(8) NOT NULL DEFAULT 'IQD',
  tax_percent  DECIMAL(5,2) NOT NULL DEFAULT 0, overtime_rate DECIMAL(5,2) NOT NULL DEFAULT 1.50, total_gross  DECIMAL(16,2) NOT NULL DEFAULT 0,
  total_net    DECIMAL(16,2) NOT NULL DEFAULT 0, total_deductions DECIMAL(16,2) NOT NULL DEFAULT 0, employees_count INT UNSIGNED NOT NULL DEFAULT 0,
  paid_at      DATETIME NULL, note         VARCHAR(500) NOT NULL DEFAULT '', created_by   VARCHAR(140) NOT NULL DEFAULT '',
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hr_run_period (period_year, period_month, title)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ------------------------------------------------------ payroll items/payslips
CREATE TABLE IF NOT EXISTS mv_hr_payroll_items (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, run_id          INT UNSIGNED NOT NULL, employee_id     INT UNSIGNED NOT NULL, base_salary     DECIMAL(14,2) NOT NULL DEFAULT 0,
  allowances_total DECIMAL(14,2) NOT NULL DEFAULT 0, overtime_hours  DECIMAL(7,2) NOT NULL DEFAULT 0,
  overtime_amount DECIMAL(14,2) NOT NULL DEFAULT 0, bonus           DECIMAL(14,2) NOT NULL DEFAULT 0,
  absent_days     DECIMAL(5,1) NOT NULL DEFAULT 0, absent_deduction DECIMAL(14,2) NOT NULL DEFAULT 0,
  deductions_total DECIMAL(14,2) NOT NULL DEFAULT 0, tax_amount      DECIMAL(14,2) NOT NULL DEFAULT 0,
  gross           DECIMAL(14,2) NOT NULL DEFAULT 0, net             DECIMAL(14,2) NOT NULL DEFAULT 0,
  working_days    INT UNSIGNED NOT NULL DEFAULT 0, present_days    DECIMAL(5,1) NOT NULL DEFAULT 0, detail_json     TEXT NULL,
  status          ENUM('pending','paid','held') NOT NULL DEFAULT 'pending', paid_at         DATETIME NULL,
  note            VARCHAR(500) NOT NULL DEFAULT '', created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_hr_item (run_id, employee_id), KEY idx_hr_item_emp (employee_id),
  CONSTRAINT fk_hr_item_run FOREIGN KEY (run_id)
    REFERENCES mv_hr_payroll_runs (id) ON DELETE CASCADE ON UPDATE CASCADE, CONSTRAINT fk_hr_item_emp FOREIGN KEY (employee_id)
    REFERENCES mv_hr_employees (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ------------------------------------------------------- recruitment: openings
CREATE TABLE IF NOT EXISTS mv_hr_openings (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code          VARCHAR(30) NOT NULL, department_id INT UNSIGNED NULL, position_id   INT UNSIGNED NULL,
  title_ku      VARCHAR(190) NOT NULL DEFAULT '', title_ar      VARCHAR(190) NOT NULL DEFAULT '', title_en      VARCHAR(190) NOT NULL DEFAULT '',
  desc_ku       TEXT NULL, desc_ar       TEXT NULL, desc_en       TEXT NULL, requirements_ku TEXT NULL, requirements_ar TEXT NULL, requirements_en TEXT NULL,
  location      VARCHAR(140) NOT NULL DEFAULT 'Erbil', job_type      ENUM('full_time','part_time','contract','intern','remote')
                NOT NULL DEFAULT 'full_time', openings_count INT UNSIGNED NOT NULL DEFAULT 1, salary_min    DECIMAL(14,2) NOT NULL DEFAULT 0, salary_max    DECIMAL(14,2) NOT NULL DEFAULT 0,
  currency      VARCHAR(8) NOT NULL DEFAULT 'IQD', deadline      DATE NULL,
  status        ENUM('draft','open','paused','closed','filled') NOT NULL DEFAULT 'draft', is_public     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_hr_opening_code (code),
  KEY idx_hr_opening_status (status, is_public, deadline), CONSTRAINT fk_hr_open_dept FOREIGN KEY (department_id)
    REFERENCES mv_hr_departments (id) ON DELETE SET NULL ON UPDATE CASCADE, CONSTRAINT fk_hr_open_pos FOREIGN KEY (position_id)
    REFERENCES mv_hr_positions (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ----------------------------------------------------- recruitment: candidates
CREATE TABLE IF NOT EXISTS mv_hr_candidates (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, opening_id     INT UNSIGNED NULL, full_name      VARCHAR(160) NOT NULL, email          VARCHAR(180) NOT NULL DEFAULT '',
  phone          VARCHAR(40)  NOT NULL DEFAULT '', city           VARCHAR(100) NOT NULL DEFAULT '', current_job    VARCHAR(160) NOT NULL DEFAULT '',
  years_experience DECIMAL(4,1) NOT NULL DEFAULT 0, expected_salary DECIMAL(14,2) NOT NULL DEFAULT 0,
  skills         VARCHAR(600) NOT NULL DEFAULT '', cover_letter   TEXT NULL, cv_url         VARCHAR(500) NOT NULL DEFAULT '', portfolio_url  VARCHAR(500) NOT NULL DEFAULT '',
  source         ENUM('website','referral','walk_in','agency','other')
                 NOT NULL DEFAULT 'website', stage          ENUM('new','screening','interview','technical','offer','hired','rejected','withdrawn')
                 NOT NULL DEFAULT 'new', rating         TINYINT UNSIGNED NOT NULL DEFAULT 0, notes          TEXT NULL, applied_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_hr_cand_opening (opening_id, stage), KEY idx_hr_cand_email (email),
  CONSTRAINT fk_hr_cand_opening FOREIGN KEY (opening_id)
    REFERENCES mv_hr_openings (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ----------------------------------------------------- recruitment: interviews
CREATE TABLE IF NOT EXISTS mv_hr_interviews (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, candidate_id  INT UNSIGNED NOT NULL, interviewer_id INT UNSIGNED NULL, scheduled_at  DATETIME NOT NULL,
  duration_min  INT UNSIGNED NOT NULL DEFAULT 45, mode          ENUM('onsite','phone','video') NOT NULL DEFAULT 'onsite',
  location      VARCHAR(200) NOT NULL DEFAULT '', kind          ENUM('screening','technical','hr','final','other') NOT NULL DEFAULT 'hr',
  status        ENUM('scheduled','done','no_show','cancelled','rescheduled')
                NOT NULL DEFAULT 'scheduled', score         DECIMAL(4,1) NULL, feedback      TEXT NULL, created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP, KEY idx_hr_int_cand (candidate_id),
  KEY idx_hr_int_when (scheduled_at, status), CONSTRAINT fk_hr_int_cand FOREIGN KEY (candidate_id)
    REFERENCES mv_hr_candidates (id) ON DELETE CASCADE ON UPDATE CASCADE, CONSTRAINT fk_hr_int_emp FOREIGN KEY (interviewer_id)
    REFERENCES mv_hr_employees (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- --------------------------------------------------------- performance reviews
CREATE TABLE IF NOT EXISTS mv_hr_reviews (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, employee_id   INT UNSIGNED NOT NULL, reviewer_id   INT UNSIGNED NULL, period_label  VARCHAR(80) NOT NULL DEFAULT '',
  review_date   DATE NULL, quality       DECIMAL(3,1) NOT NULL DEFAULT 0, productivity  DECIMAL(3,1) NOT NULL DEFAULT 0,
  teamwork      DECIMAL(3,1) NOT NULL DEFAULT 0, communication DECIMAL(3,1) NOT NULL DEFAULT 0, initiative    DECIMAL(3,1) NOT NULL DEFAULT 0,
  punctuality   DECIMAL(3,1) NOT NULL DEFAULT 0, overall       DECIMAL(3,2) NOT NULL DEFAULT 0, strengths     TEXT NULL,
  improvements  TEXT NULL, recommendation ENUM('promote','raise','keep','train','warn','') NOT NULL DEFAULT '',
  status        ENUM('draft','shared','acknowledged') NOT NULL DEFAULT 'draft', created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_hr_rev_emp (employee_id, review_date), CONSTRAINT fk_hr_rev_emp FOREIGN KEY (employee_id)
    REFERENCES mv_hr_employees (id) ON DELETE CASCADE ON UPDATE CASCADE, CONSTRAINT fk_hr_rev_reviewer FOREIGN KEY (reviewer_id)
    REFERENCES mv_hr_employees (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ---------------------------------------------------------------------- goals
CREATE TABLE IF NOT EXISTS mv_hr_goals (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, employee_id   INT UNSIGNED NULL, department_id INT UNSIGNED NULL, title_ku      VARCHAR(220) NOT NULL DEFAULT '',
  title_ar      VARCHAR(220) NOT NULL DEFAULT '', title_en      VARCHAR(220) NOT NULL DEFAULT '', description   TEXT NULL,
  target_value  DECIMAL(14,2) NOT NULL DEFAULT 100, current_value DECIMAL(14,2) NOT NULL DEFAULT 0, unit          VARCHAR(40) NOT NULL DEFAULT '%',
  weight        DECIMAL(5,2) NOT NULL DEFAULT 1, start_date    DATE NULL, due_date      DATE NULL, status        ENUM('not_started','in_progress','done','missed','cancelled')
                NOT NULL DEFAULT 'not_started', created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_hr_goal_emp (employee_id, status), KEY idx_hr_goal_dept (department_id, status), CONSTRAINT fk_hr_goal_emp FOREIGN KEY (employee_id)
    REFERENCES mv_hr_employees (id) ON DELETE CASCADE ON UPDATE CASCADE, CONSTRAINT fk_hr_goal_dept FOREIGN KEY (department_id)
    REFERENCES mv_hr_departments (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- --------------------------------------------------------------- announcements
CREATE TABLE IF NOT EXISTS mv_hr_announcements (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title_ku      VARCHAR(240) NOT NULL DEFAULT '', title_ar      VARCHAR(240) NOT NULL DEFAULT '', title_en      VARCHAR(240) NOT NULL DEFAULT '',
  body_ku       TEXT NULL, body_ar       TEXT NULL, body_en       TEXT NULL, audience      ENUM('public','staff','department') NOT NULL DEFAULT 'public', department_id INT UNSIGNED NULL,
  priority      ENUM('normal','important','urgent') NOT NULL DEFAULT 'normal', is_pinned     TINYINT(1) NOT NULL DEFAULT 0,
  is_active     TINYINT(1) NOT NULL DEFAULT 1, publish_at    DATETIME NULL, expires_at    DATETIME NULL,
  author        VARCHAR(140) NOT NULL DEFAULT '', created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_hr_ann_live (is_active, audience, is_pinned, publish_at), CONSTRAINT fk_hr_ann_dept FOREIGN KEY (department_id)
    REFERENCES mv_hr_departments (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ============================================================================
-- SEED DATA (INSERT IGNORE — re-running never duplicates or overwrites)
-- ============================================================================
INSERT IGNORE INTO mv_hr_departments
  (code, name_ku, name_ar, name_en, desc_ku, desc_ar, desc_en, location, color, sort_order)
VALUES
  ('LEAD', 'سەرکردایەتی', 'القيادة', 'Leadership', 'ئاراستەکردنی تیم و بڕیارە ستراتیژییەکان', 'توجيه الفريق والقرارات الاستراتيجية',
   'Team direction and strategic decisions', 'Erbil', '#e8102e', 1), ('ENG', 'ئەندازیاری و ڕۆبۆتیک', 'الهندسة والروبوتات', 'Engineering & Robotics',
   'میکاتڕۆنیک، ڕۆبۆتیک و ئۆتۆمەیشن', 'الميكاترونيك والروبوتات والأتمتة', 'Mechatronics, robotics and automation', 'Erbil', '#ff2b47', 2),
  ('VIS', 'بینینی کۆمپیوتەر و زیرەکی دەستکرد', 'الرؤية الحاسوبية والذكاء الاصطناعي', 'Computer Vision & AI', 'سیستەمەکانی بینین و فێربوونی ئامێر', 'أنظمة الرؤية وتعلم الآلة',
   'Vision systems and machine learning', 'Erbil', '#c9ccd4', 3), ('OPS', 'کارگێڕی و پشتگیری', 'العمليات والدعم', 'Operations & Support',
   'بەڕێوەبردنی ڕۆژانە و پشتگیری کڕیار', 'الإدارة اليومية ودعم العملاء', 'Daily operations and client support', 'Erbil', '#9a9da8', 4);
INSERT IGNORE INTO mv_hr_positions
  (code, department_id, title_ku, title_ar, title_en, level, min_salary, max_salary, headcount)
SELECT 'OWNER', id, 'خاوەن و سەرۆکی تیم', 'المالك وقائد الفريق', 'Owner & Team Lead', 'executive', 0, 0, 1 FROM mv_hr_departments WHERE code = 'LEAD';
INSERT IGNORE INTO mv_hr_positions
  (code, department_id, title_ku, title_ar, title_en, level, min_salary, max_salary, headcount)
SELECT 'MECHA-ENG', id, 'ئەندازیاری میکاتڕۆنیک', 'مهندس ميكاترونيك', 'Mechatronics Engineer', 'mid', 600000, 1500000, 3 FROM mv_hr_departments WHERE code = 'ENG';
INSERT IGNORE INTO mv_hr_positions
  (code, department_id, title_ku, title_ar, title_en, level, min_salary, max_salary, headcount)
SELECT 'VISION-ENG', id, 'ئەندازیاری بینینی کۆمپیوتەر', 'مهندس رؤية حاسوبية', 'Computer Vision Engineer', 'mid', 700000, 1800000, 2
FROM mv_hr_departments WHERE code = 'VIS';
INSERT IGNORE INTO mv_hr_positions
  (code, department_id, title_ku, title_ar, title_en, level, min_salary, max_salary, headcount)
SELECT 'OPS-COORD', id, 'ڕێکخەری کارگێڕی', 'منسق عمليات', 'Operations Coordinator', 'junior', 400000, 900000, 1 FROM mv_hr_departments WHERE code = 'OPS';
INSERT IGNORE INTO mv_hr_positions
  (code, department_id, title_ku, title_ar, title_en, level, min_salary, max_salary, headcount)
SELECT 'INTERN', id, 'مەشقپێکراو', 'متدرب', 'Intern', 'intern', 0, 300000, 2
FROM mv_hr_departments WHERE code = 'ENG';
-- The four Mechavision team members, then two sample staff rows the admin can
-- edit or delete. Salaries are placeholders (IQD/month) — set real values in
-- the admin panel; nothing here is a credential.
INSERT IGNORE INTO mv_hr_employees
  (code, full_name, email, department_id, position_id, employment_type, status, hire_date, city, base_salary, currency, annual_leave_days,
   bio_ku, bio_ar, bio_en, skills, is_public, sort_order)
SELECT 'MV-001', 'Suhaib Kh Shakir', '', d.id, p.id, 'full_time', 'active', '2025-01-01', 'Erbil', 0, 'IQD', 21, 'خاوەن و سەرۆکی تیمی میکافیژن — ئێمە ئامێری بینەر دروست دەکەین.',
       'مالك وقائد فريق ميكافيجن — نبني آلات ترى.', 'Owner and leader of Mechavision — we build machines that see.', 'Mechatronics, Robotics, Computer Vision, Leadership', 1, 1
FROM mv_hr_departments d JOIN mv_hr_positions p ON p.code = 'OWNER'
WHERE d.code = 'LEAD';
INSERT IGNORE INTO mv_hr_employees
  (code, full_name, email, department_id, position_id, manager_id, employment_type, status, hire_date, city, base_salary, currency, annual_leave_days,
   bio_ku, bio_ar, bio_en, skills, is_public, sort_order)
SELECT 'MV-002', 'Osman E Taha', '', d.id, p.id, m.id, 'full_time', 'active', '2025-01-01', 'Erbil', 800000, 'IQD', 21, 'ئەندامی تیمی میکاتڕۆنیک لە میکافیژن.',
       'عضو فريق الميكاترونيك في ميكافيجن.', 'Mechatronics team member at Mechavision.', 'Mechatronics, Embedded Systems, CAD', 1, 2
FROM mv_hr_departments d JOIN mv_hr_positions p ON p.code = 'MECHA-ENG'
JOIN mv_hr_employees m ON m.code = 'MV-001'
WHERE d.code = 'ENG';
INSERT IGNORE INTO mv_hr_employees
  (code, full_name, email, department_id, position_id, manager_id, employment_type, status, hire_date, city, base_salary, currency, annual_leave_days,
   bio_ku, bio_ar, bio_en, skills, is_public, sort_order)
SELECT 'MV-003', 'Ariva W Osman', '', d.id, p.id, m.id, 'full_time', 'active', '2025-01-01', 'Sulaymaniyah', 800000, 'IQD', 21, 'ئەندامی تیمی میکافیژن.', 'عضو فريق ميكافيجن.',
       'Team member at Mechavision.', 'Mechatronics, Programming, Design', 1, 3
FROM mv_hr_departments d JOIN mv_hr_positions p ON p.code = 'MECHA-ENG'
JOIN mv_hr_employees m ON m.code = 'MV-001'
WHERE d.code = 'ENG';
INSERT IGNORE INTO mv_hr_employees
  (code, full_name, email, department_id, position_id, manager_id, employment_type, status, hire_date, city, base_salary, currency, annual_leave_days,
   bio_ku, bio_ar, bio_en, skills, is_public, sort_order)
SELECT 'MV-004', 'Ruzha A Nuradin', '', d.id, p.id, m.id, 'full_time', 'active', '2025-01-01', 'Erbil', 800000, 'IQD', 21, 'ئەندامی تیمی میکافیژن.', 'عضو فريق ميكافيجن.',
       'Team member at Mechavision.', 'Mechatronics, Electronics, Testing', 1, 4
FROM mv_hr_departments d JOIN mv_hr_positions p ON p.code = 'MECHA-ENG'
JOIN mv_hr_employees m ON m.code = 'MV-001'
WHERE d.code = 'ENG';
INSERT IGNORE INTO mv_hr_employees
  (code, full_name, email, phone, department_id, position_id, manager_id, employment_type, status, hire_date, city, base_salary, currency, bio_en, skills, is_public, sort_order)
SELECT 'MV-101', 'Sample Vision Engineer', 'sample.vision@example.com', '', d.id, p.id, m.id, 'full_time', 'probation', CURDATE(), 'Erbil',
       1000000, 'IQD', 'Sample staff row — edit or delete me in HR admin.', 'Python, OpenCV, YOLO', 0, 101
FROM mv_hr_departments d JOIN mv_hr_positions p ON p.code = 'VISION-ENG'
JOIN mv_hr_employees m ON m.code = 'MV-001'
WHERE d.code = 'VIS';
INSERT IGNORE INTO mv_hr_employees
  (code, full_name, email, phone, department_id, position_id, manager_id, employment_type, status, hire_date, city, base_salary, currency, bio_en, skills, is_public, sort_order)
SELECT 'MV-102', 'Sample Operations Coordinator', 'sample.ops@example.com', '', d.id, p.id, m.id, 'part_time', 'active', CURDATE(), 'Erbil',
       500000, 'IQD', 'Sample staff row — edit or delete me in HR admin.', 'Coordination, Support, Documentation', 0, 102
FROM mv_hr_departments d JOIN mv_hr_positions p ON p.code = 'OPS-COORD'
JOIN mv_hr_employees m ON m.code = 'MV-001'
WHERE d.code = 'OPS';
-- Department managers point at the owner until reassigned in admin.
UPDATE mv_hr_departments d
JOIN mv_hr_employees e ON e.code = 'MV-001'
SET d.manager_id = e.id
WHERE d.manager_id IS NULL;
INSERT IGNORE INTO mv_hr_leave_types
  (code, name_ku, name_ar, name_en, default_days, is_paid, color)
VALUES
  ('annual',   'مۆڵەتی ساڵانە', 'إجازة سنوية', 'Annual leave', 21, 1, '#3ddc84'), ('sick',     'مۆڵەتی نەخۆشی', 'إجازة مرضية', 'Sick leave', 10, 1, '#ffb02e'),
  ('unpaid',   'مۆڵەتی بێ مووچە', 'إجازة بدون راتب', 'Unpaid leave', 0, 0, '#9a9da8'), ('maternity','مۆڵەتی منداڵبوون', 'إجازة أمومة', 'Maternity leave', 90, 1, '#ff2b47'),
  ('emergency','مۆڵەتی ناچاری', 'إجازة طارئة', 'Emergency leave', 3, 1, '#e8102e'), ('study',    'مۆڵەتی خوێندن', 'إجازة دراسة', 'Study leave', 5, 1, '#c9ccd4');
-- Current-year balances for every seeded employee (annual + sick).
INSERT IGNORE INTO mv_hr_leave_balances
  (employee_id, leave_type_id, year, entitled_days)
SELECT e.id, lt.id, YEAR(CURDATE()), lt.default_days
FROM mv_hr_employees e JOIN mv_hr_leave_types lt ON lt.code IN ('annual','sick');
-- One recurring allowance example on a sample employee (transport).
INSERT IGNORE INTO mv_hr_pay_components
  (employee_id, kind, name_ku, name_ar, name_en, amount, is_percent, is_active)
SELECT id, 'allowance', 'کرێی گواستنەوە', 'بدل نقل', 'Transport allowance', 50000, 0, 1
FROM mv_hr_employees WHERE code = 'MV-101'
  AND NOT EXISTS (SELECT 1 FROM mv_hr_pay_components c
                  WHERE c.employee_id = mv_hr_employees.id
                    AND c.name_en = 'Transport allowance');
INSERT IGNORE INTO mv_hr_openings
  (code, department_id, position_id, title_ku, title_ar, title_en, desc_ku, desc_ar, desc_en, requirements_ku, requirements_ar, requirements_en,
   location, job_type, openings_count, salary_min, salary_max, status, is_public)
SELECT 'JOB-VIS-01', d.id, p.id, 'ئەندازیاری بینینی کۆمپیوتەر', 'مهندس رؤية حاسوبية', 'Computer Vision Engineer',
  'لەگەڵ تیمی میکافیژن سیستەمی بینین دروست بکە کە جیهان دەبینێت و تێدەگات و کار دەکات.', 'ابنِ مع فريق ميكافيجن أنظمة رؤية ترى العالم وتفهمه وتتصرف.',
  'Build vision systems with Mechavision that see the world, understand it, and act.', 'Python و OpenCV، بنەمای فێربوونی ئامێر، حەزی ڕۆبۆتیک.',
  'Python و OpenCV، أساسيات تعلم الآلة، شغف بالروبوتات.', 'Python and OpenCV, machine-learning basics, passion for robotics.', 'Erbil', 'full_time', 1, 700000, 1800000, 'open', 1
FROM mv_hr_departments d JOIN mv_hr_positions p ON p.code = 'VISION-ENG'
WHERE d.code = 'VIS';
INSERT IGNORE INTO mv_hr_openings
  (code, department_id, position_id, title_ku, title_ar, title_en, desc_ku, desc_ar, desc_en, requirements_ku, requirements_ar, requirements_en,
   location, job_type, openings_count, salary_min, salary_max, status, is_public)
SELECT 'JOB-INT-01', d.id, p.id, 'مەشقپێکراوی میکاتڕۆنیک', 'متدرب ميكاترونيك', 'Mechatronics Intern', 'مەشقێکی کردەیی لە میکاتڕۆنیک و ڕۆبۆتیک لەگەڵ تیمەکەمان.',
  'تدريب عملي في الميكاترونيك والروبوتات مع فريقنا.', 'Hands-on mechatronics and robotics internship with our team.', 'خوێندکاری میکاتڕۆنیک یان ئەندازیاری پەیوەندیدار، حەزی فێربوون.',
  'طالب ميكاترونيك أو هندسة ذات صلة، رغبة في التعلم.', 'Mechatronics or related engineering student, eager to learn.', 'Erbil', 'intern', 2, 0, 300000, 'open', 1
FROM mv_hr_departments d JOIN mv_hr_positions p ON p.code = 'INTERN'
WHERE d.code = 'ENG';
INSERT IGNORE INTO mv_hr_announcements
  (title_ku, title_ar, title_en, body_ku, body_ar, body_en, audience, priority, is_pinned, is_active, publish_at, author)
SELECT 'بەخێربێن بۆ تیمی میکافیژن', 'مرحباً بكم في فريق ميكافيجن', 'Welcome to the Mechavision team', 'ئێمە ئامێری بینەر دروست دەکەین — ببینە، بیربکەرەوە، کاربکە.',
       'نبني آلات ترى — انظر، فكّر، تصرّف.', 'We build machines that see — See, Think, Act.', 'public', 'normal', 1, 1, NOW(), 'Mechavision'
WHERE NOT EXISTS (SELECT 1 FROM mv_hr_announcements
                  WHERE title_en = 'Welcome to the Mechavision team');
INSERT IGNORE INTO mv_hr_goals
  (employee_id, department_id, title_ku, title_ar, title_en, description, target_value, current_value, unit, status)
SELECT e.id, e.department_id, 'تەواوکردنی وەشانی یەکەمی سیستەمی بینین', 'إكمال النسخة الأولى من نظام الرؤية', 'Ship vision system v1',
       'Seed goal — edit or delete in HR admin.', 100, 40, '%', 'in_progress'
FROM mv_hr_employees e WHERE e.code = 'MV-001'
  AND NOT EXISTS (SELECT 1 FROM mv_hr_goals g
                  WHERE g.employee_id = e.id AND g.title_en = 'Ship vision system v1');
