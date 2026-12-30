-- Mechavision Support module schema
-- Import once into the Mechavision database (phpMyAdmin or mysql CLI).
-- Safe to re-run: every table is IF NOT EXISTS and seeds use INSERT IGNORE
-- on unique keys, so existing tickets are never wiped.
-- All tables: mv_sup_ prefix, utf8mb4 / utf8mb4_unicode_ci (ku/ar/en safe).
-- No passwords are stored by this module. Agents link to the existing
-- admin accounts by admin_id only; authentication stays in admin/login.php.
SET NAMES utf8mb4;
-- Departments: the queues a ticket or chat can belong to.
CREATE TABLE IF NOT EXISTS mv_sup_departments (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug        VARCHAR(60)  NOT NULL,
    name_en     VARCHAR(120) NOT NULL DEFAULT '',
    name_ku     VARCHAR(120) NOT NULL DEFAULT '',
    name_ar     VARCHAR(120) NOT NULL DEFAULT '',
    desc_en     VARCHAR(255) NOT NULL DEFAULT '',
    desc_ku     VARCHAR(255) NOT NULL DEFAULT '',
    desc_ar     VARCHAR(255) NOT NULL DEFAULT '',
    email       VARCHAR(190) NOT NULL DEFAULT '',
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order  INT          NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sup_dept_slug (slug),
    KEY idx_sup_dept_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- SLA policies: one row per priority. Times are minutes.
-- business_hours_only = 1 means the clock only runs Sun-Thu 09:00-17:00
-- (see sup_add_business_minutes() in lib.php); 0 means wall-clock time.
CREATE TABLE IF NOT EXISTS mv_sup_sla_policies (
    id                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    priority               ENUM('low','medium','high','critical') NOT NULL,
    name_en                VARCHAR(120) NOT NULL DEFAULT '',
    name_ku                VARCHAR(120) NOT NULL DEFAULT '',
    name_ar                VARCHAR(120) NOT NULL DEFAULT '',
    first_response_minutes INT UNSIGNED NOT NULL DEFAULT 240,
    resolution_minutes     INT UNSIGNED NOT NULL DEFAULT 1440,
    business_hours_only    TINYINT(1)   NOT NULL DEFAULT 0,
    is_active              TINYINT(1)   NOT NULL DEFAULT 1,
    created_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sup_sla_priority (priority)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Agents: support staff. admin_id optionally links to the platform's
-- admins table (no FK: the core schema owns that table and its ids).
CREATE TABLE IF NOT EXISTS mv_sup_agents (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    admin_id      INT UNSIGNED NULL,
    department_id INT UNSIGNED NULL,
    name          VARCHAR(120) NOT NULL DEFAULT '',
    email         VARCHAR(190) NOT NULL DEFAULT '',
    is_online     TINYINT(1)   NOT NULL DEFAULT 0,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    max_open      INT UNSIGNED NOT NULL DEFAULT 10,
    last_seen_at  DATETIME     NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sup_agent_admin (admin_id),
    KEY idx_sup_agent_dept (department_id, is_online, is_active),
    CONSTRAINT fk_sup_agent_dept FOREIGN KEY (department_id)
        REFERENCES mv_sup_departments (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Tickets. code is the public tracking code (MV-YYYY-XXXXXX-C, the last
-- character is a check digit). Requesters prove ownership with code+email,
-- so no requester account or password is needed.
-- first_response_due / resolution_due are stamped at creation from the
-- SLA policy of the ticket's priority; editing a policy later does not
-- silently rewrite promises already made to requesters.
CREATE TABLE IF NOT EXISTS mv_sup_tickets (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code                VARCHAR(24)  NOT NULL,
    department_id       INT UNSIGNED NULL,
    agent_id            INT UNSIGNED NULL,
    requester_name      VARCHAR(120) NOT NULL DEFAULT '',
    requester_email     VARCHAR(190) NOT NULL DEFAULT '',
    requester_phone     VARCHAR(40)  NOT NULL DEFAULT '',
    subject             VARCHAR(255) NOT NULL DEFAULT '',
    impact              ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
    urgency             ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
    priority            ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
    status              ENUM('new','open','pending','waiting_customer','resolved','closed')
                        NOT NULL DEFAULT 'new',
    channel             ENUM('web','chat','admin','email') NOT NULL DEFAULT 'web',
    lang                ENUM('ku','ar','en') NOT NULL DEFAULT 'ku',
    first_response_due  DATETIME NULL,
    resolution_due      DATETIME NULL,
    first_responded_at  DATETIME NULL,
    resolved_at         DATETIME NULL,
    closed_at           DATETIME NULL,
    last_reply_at       DATETIME NULL,
    last_reply_by       ENUM('requester','agent','system') NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sup_ticket_code (code),
    KEY idx_sup_ticket_queue (status, priority, resolution_due),
    KEY idx_sup_ticket_agent (agent_id, status),
    KEY idx_sup_ticket_dept (department_id, status),
    KEY idx_sup_ticket_email (requester_email),
    KEY idx_sup_ticket_created (created_at),
    CONSTRAINT fk_sup_ticket_dept FOREIGN KEY (department_id)
        REFERENCES mv_sup_departments (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_sup_ticket_agent FOREIGN KEY (agent_id)
        REFERENCES mv_sup_agents (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Ticket messages. is_internal = 1 rows are agent-only notes and are
-- never shown on the public tracking page.
CREATE TABLE IF NOT EXISTS mv_sup_messages (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id   INT UNSIGNED NOT NULL,
    author_type ENUM('requester','agent','system') NOT NULL DEFAULT 'requester',
    author_name VARCHAR(120) NOT NULL DEFAULT '',
    body        TEXT         NOT NULL,
    is_internal TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sup_msg_ticket (ticket_id, created_at),
    CONSTRAINT fk_sup_msg_ticket FOREIGN KEY (ticket_id)
        REFERENCES mv_sup_tickets (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Canned replies (agent macros) with {{name}} {{code}} {{agent}}
-- {{department}} placeholders, in all three languages.
CREATE TABLE IF NOT EXISTS mv_sup_canned (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    department_id INT UNSIGNED NULL,
    shortcut      VARCHAR(40)  NOT NULL DEFAULT '',
    title_en      VARCHAR(160) NOT NULL DEFAULT '',
    title_ku      VARCHAR(160) NOT NULL DEFAULT '',
    title_ar      VARCHAR(160) NOT NULL DEFAULT '',
    body_en       TEXT         NOT NULL,
    body_ku       TEXT         NOT NULL,
    body_ar       TEXT         NOT NULL,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    usage_count   INT UNSIGNED NOT NULL DEFAULT 0,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sup_canned_active (is_active, department_id),
    CONSTRAINT fk_sup_canned_dept FOREIGN KEY (department_id)
        REFERENCES mv_sup_departments (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Knowledge base articles used for FAQ search and the "suggested
-- answers" shown while a visitor types a ticket subject.
CREATE TABLE IF NOT EXISTS mv_sup_kb (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    department_id INT UNSIGNED NULL,
    question_en   VARCHAR(255) NOT NULL DEFAULT '',
    question_ku   VARCHAR(255) NOT NULL DEFAULT '',
    question_ar   VARCHAR(255) NOT NULL DEFAULT '',
    answer_en     TEXT         NOT NULL,
    answer_ku     TEXT         NOT NULL,
    answer_ar     TEXT         NOT NULL,
    keywords      VARCHAR(255) NOT NULL DEFAULT '',
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    views         INT UNSIGNED NOT NULL DEFAULT 0,
    helpful       INT UNSIGNED NOT NULL DEFAULT 0,
    sort_order    INT          NOT NULL DEFAULT 0,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sup_kb_active (is_active, sort_order),
    CONSTRAINT fk_sup_kb_dept FOREIGN KEY (department_id)
        REFERENCES mv_sup_departments (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Live chat sessions. HONEST NOTE: chat is polling-based. The visitor
-- and agent pages ask the server for new messages every few seconds;
-- there is no WebSocket server. That is deliberate: it runs on plain
-- PHP/MySQL shared hosting (XAMPP, InfinityFree-style) with no daemon.
CREATE TABLE IF NOT EXISTS mv_sup_chat_sessions (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code            VARCHAR(24)  NOT NULL,
    department_id   INT UNSIGNED NULL,
    agent_id        INT UNSIGNED NULL,
    ticket_id       INT UNSIGNED NULL,
    visitor_name    VARCHAR(120) NOT NULL DEFAULT '',
    visitor_email   VARCHAR(190) NOT NULL DEFAULT '',
    status          ENUM('waiting','active','ended') NOT NULL DEFAULT 'waiting',
    lang            ENUM('ku','ar','en') NOT NULL DEFAULT 'ku',
    last_visitor_at DATETIME     NULL,
    last_agent_at   DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ended_at        DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sup_chat_code (code),
    KEY idx_sup_chat_queue (status, created_at),
    KEY idx_sup_chat_agent (agent_id, status),
    CONSTRAINT fk_sup_chat_dept FOREIGN KEY (department_id)
        REFERENCES mv_sup_departments (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_sup_chat_agent FOREIGN KEY (agent_id)
        REFERENCES mv_sup_agents (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_sup_chat_ticket FOREIGN KEY (ticket_id)
        REFERENCES mv_sup_tickets (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sup_chat_messages (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    session_id  INT UNSIGNED NOT NULL,
    sender      ENUM('visitor','agent','system') NOT NULL DEFAULT 'visitor',
    sender_name VARCHAR(120) NOT NULL DEFAULT '',
    body        TEXT         NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sup_chatmsg_session (session_id, id),
    CONSTRAINT fk_sup_chatmsg_session FOREIGN KEY (session_id)
        REFERENCES mv_sup_chat_sessions (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Satisfaction ratings: one per ticket (unique), score 1-5.
-- CSAT % in lib.php counts scores >= 4 as satisfied.
CREATE TABLE IF NOT EXISTS mv_sup_ratings (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id  INT UNSIGNED NOT NULL,
    score      TINYINT UNSIGNED NOT NULL DEFAULT 5,
    comment    VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sup_rating_ticket (ticket_id),
    KEY idx_sup_rating_score (score, created_at),
    CONSTRAINT fk_sup_rating_ticket FOREIGN KEY (ticket_id)
        REFERENCES mv_sup_tickets (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_sup_rating_score CHECK (score BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Audit trail for ticket/chat changes (who did what, when).
CREATE TABLE IF NOT EXISTS mv_sup_events (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id   INT UNSIGNED NULL,
    actor       VARCHAR(120) NOT NULL DEFAULT '',
    action      VARCHAR(80)  NOT NULL DEFAULT '',
    details     VARCHAR(500) NOT NULL DEFAULT '',
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sup_event_ticket (ticket_id, created_at),
    CONSTRAINT fk_sup_event_ticket FOREIGN KEY (ticket_id)
        REFERENCES mv_sup_tickets (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Seeds (idempotent)
INSERT IGNORE INTO mv_sup_departments
    (slug, name_en, name_ku, name_ar, desc_en, desc_ku, desc_ar, sort_order) VALUES
    ('technical', 'Technical Support', 'پشتگیری تەکنیکی', 'الدعم الفني', 'Websites, apps, cameras and vision systems', 'ماڵپەڕ، ئەپ، کامێرا و سیستەمی بینین', 'المواقع والتطبيقات والكاميرات وأنظمة الرؤية', 1),
    ('sales', 'Sales & Pricing', 'فرۆشتن و نرخ', 'المبيعات والأسعار', 'Quotes, packages and offers', 'نرخپێدان، پاکێج و ئۆفەرەکان', 'عروض الأسعار والباقات', 2),
    ('billing', 'Billing', 'پارەدان', 'الفواتير', 'Invoices and payments', 'وەسڵ و پارەدانەکان', 'الفواتير والمدفوعات', 3),
    ('general', 'General', 'گشتی', 'عام', 'Anything else', 'هەر شتێکی تر', 'أي شيء آخر', 4);
-- Default SLA promises. Critical is wall-clock (24/7); the rest pause
-- outside business hours. Tune these in admin.php, not here.
INSERT IGNORE INTO mv_sup_sla_policies
    (priority, name_en, name_ku, name_ar, first_response_minutes, resolution_minutes, business_hours_only) VALUES
    ('critical', 'Critical — 15m / 4h',  'زۆر گرنگ — ١٥خ / ٤کاتژمێر', 'حرج — ١٥د / ٤ساعات', 15,   240,  0),
    ('high',     'High — 1h / 8h',       'بەرز — ١ / ٨ کاتژمێر',        'مرتفع — ساعة / ٨ ساعات', 60, 480, 1),
    ('medium',   'Medium — 4h / 24h',    'ناوەند — ٤ / ٢٤ کاتژمێر',      'متوسط — ٤ / ٢٤ ساعة',    240, 1440, 1),
    ('low',      'Low — 8h / 72h',       'نزم — ٨ / ٧٢ کاتژمێر',        'منخفض — ٨ / ٧٢ ساعة',    480, 4320, 1);
INSERT IGNORE INTO mv_sup_canned
    (id, shortcut, title_en, title_ku, title_ar, body_en, body_ku, body_ar) VALUES
    (1, 'hello', 'Greeting', 'سڵاوکردن', 'تحية', 'Hello {{name}}, thank you for contacting Mechavision. We are looking into ticket {{code}} now.', 'سڵاو {{name}}، سوپاس بۆ پەیوەندیکردنت بە میکەڤیژن. ئێستا تیکێتی {{code}} دەپشکنین.', 'مرحباً {{name}}، شكراً لتواصلك مع ميكافيجن. نتحقق الآن من التذكرة {{code}}.'),
    (2, 'needinfo', 'Need more info', 'زانیاری زیاتر پێویستە', 'نحتاج معلومات إضافية', 'Hello {{name}}, could you share a screenshot and the exact steps that cause the problem?', 'سڵاو {{name}}، دەتوانیت وێنەیەکی شاشە و هەنگاوە وردەکان بنێریت کە کێشەکە دروست دەکەن؟', 'مرحباً {{name}}، هل يمكنك إرسال لقطة شاشة والخطوات الدقيقة التي تسبب المشكلة؟'),
    (3, 'working', 'Working on it', 'کار لەسەر دەکەین', 'نعمل على ذلك', 'We are working on this now and will update you here as soon as there is news.', 'ئێستا کار لەسەر ئەمە دەکەین و هەر کاتێک هەواڵێک هەبێت لێرە نوێی دەکەینەوە.', 'نعمل على هذا الآن وسنحدّثك هنا فور وجود جديد.'),
    (4, 'fixed', 'Fixed — please confirm', 'چارەسەرکرا — تکایە پشتڕاست بکەرەوە', 'تم الإصلاح — يرجى التأكيد', 'Hello {{name}}, this should be fixed now. Please test it and reply here if anything still fails.', 'سڵاو {{name}}، دەبێت ئێستا چارەسەرکرابێت. تکایە تاقیبکەرەوە و ئەگەر شتێک هێشتا کار ناکات لێرە وەڵامبدەرەوە.', 'مرحباً {{name}}، يُفترض أن هذا تم إصلاحه الآن. يرجى اختباره والرد هنا إذا استمر أي خلل.'),
    (5, 'quote', 'Quote timeline', 'کاتی نرخپێدان', 'مدة عرض السعر', 'Thank you {{name}}. Our team will prepare your quote and reply within one business day.', 'سوپاس {{name}}. تیمەکەمان نرخەکەت ئامادە دەکات و لە ماوەی یەک ڕۆژی کاردا وەڵام دەداتەوە.', 'شكراً {{name}}. سيُعدّ فريقنا عرض السعر ويرد خلال يوم عمل واحد.'),
    (6, 'closing', 'Closing', 'داخستن', 'إغلاق', 'Thank you for contacting Mechavision, {{name}}. We will close ticket {{code}} now — reply here any time to reopen it.', 'سوپاس بۆ پەیوەندیکردنت بە میکەڤیژن، {{name}}. ئێستا تیکێتی {{code}} دادەخەین — هەر کاتێک لێرە وەڵامبدەرەوە بۆ کردنەوەی دووبارە.', 'شكراً لتواصلك مع ميكافيجن، {{name}}. سنغلق التذكرة {{code}} الآن — رد هنا في أي وقت لإعادة فتحها.');
INSERT IGNORE INTO mv_sup_kb
    (id, question_en, question_ku, question_ar, answer_en, answer_ku, answer_ar, keywords, sort_order) VALUES
    (1, 'How long does a website take?', 'ماڵپەڕێک چەند کاتی دەوێت؟', 'كم يستغرق بناء موقع؟', 'A standard company website takes 1-3 weeks depending on content and features. Open a Sales ticket for an exact quote and timeline.', 'ماڵپەڕێکی ئاسایی کۆمپانیا ١-٣ هەفتەی دەوێت بەپێی ناوەڕۆک و تایبەتمەندییەکان. تیکێتێکی فرۆشتن بکەرەوە بۆ نرخ و کاتی ورد.', 'يستغرق موقع شركة قياسي ١-٣ أسابيع حسب المحتوى والميزات. افتح تذكرة مبيعات لعرض سعر ومدة دقيقين.', 'website time duration how long price quote', 1),
    (2, 'How do I track my ticket?', 'چۆن شوێنی تیکێتەکەم بکەوم؟', 'كيف أتتبّع تذكرتي؟', 'Use the Track tab on this page with the ticket code (MV-...) and the same email you used when submitting.', 'تابی شوێنکەوتن لەم پەڕەیەدا بەکاربهێنە بە کۆدی تیکێتەکە (MV-...) و هەمان ئیمەیڵ کە بەکارت هێنا.', 'استخدم تبويب التتبّع في هذه الصفحة مع رمز التذكرة (MV-...) ونفس البريد الذي استخدمته.', 'track ticket code status follow', 2),
    (3, 'Do you build camera / vision systems?', 'ئایا سیستەمی کامێرا / بینین دروست دەکەن؟', 'هل تبنون أنظمة كاميرات / رؤية؟', 'Yes — Mechavision builds machines that see: camera inspection, object detection and AI vision apps. Open a Technical ticket with your use case.', 'بەڵێ — میکەڤیژن ئامێر دروست دەکات کە دەبینن: پشکنینی کامێرا، دەستنیشانکردنی شت و ئەپی بینینی زیرەکی دەستکرد. تیکێتێکی تەکنیکی بکەرەوە.', 'نعم — ميكافيجن تبني آلات ترى: فحص بالكاميرات وكشف الأشياء وتطبيقات رؤية بالذكاء الاصطناعي. افتح تذكرة فنية.', 'camera vision ai detection lens machine', 3),
    (4, 'What languages do you support?', 'چ زمانێک پشتگیری دەکەن؟', 'ما اللغات التي تدعمونها؟', 'Kurdish Sorani, Arabic and English — including full right-to-left layouts.', 'کوردی سۆرانی، عەرەبی و ئینگلیزی — بە دیزاینی تەواوی ڕاست بۆ چەپەوە.', 'الكردية السورانية والعربية والإنجليزية — مع تخطيط كامل من اليمين إلى اليسار.', 'language kurdish arabic english rtl', 4),
    (5, 'How do I pay an invoice?', 'چۆن وەسڵێک بدەم؟', 'كيف أدفع فاتورة؟', 'Reply on your Billing ticket or open a new one with the invoice number and we will send the payment details.', 'لە تیکێتی پارەدانەکەت وەڵامبدەرەوە یان یەکێکی نوێ بکەرەوە بە ژمارەی وەسڵەکە و وردەکاری پارەدانەکە دەنێرین.', 'رد على تذكرة الفواتير أو افتح واحدة جديدة برقم الفاتورة وسنرسل تفاصيل الدفع.', 'pay invoice billing payment money', 5),
    (6, 'My website is down. What should I do?', 'ماڵپەڕەکەم وەستاوە. چی بکەم؟', 'موقعي متوقف. ماذا أفعل؟', 'Open a Technical ticket with high impact and urgency — that gives it critical priority and the fastest SLA. Include the exact error you see.', 'تیکێتێکی تەکنیکی بکەرەوە بە کاریگەری و پەلەپەلی بەرز — ئەوە پێشینەی زۆر گرنگ و خێراترین SLAی دەداتێ. هەڵە وردەکە بنووسە.', 'افتح تذكرة فنية بأثر وإلحاح مرتفعين — يمنحها ذلك أولوية حرجة وأسرع SLA. اذكر الخطأ الدقيق.', 'down offline error broken urgent critical', 6),
    (7, 'Can you maintain our existing system?', 'دەتوانن سیستەمە ئێستاکەمان بپارێزن؟', 'هل يمكنكم صيانة نظامنا الحالي؟', 'Yes. Send the system type and current problems in a Technical ticket and we will assess it before quoting.', 'بەڵێ. جۆری سیستەمەکە و کێشە ئێستاکان لە تیکێتێکی تەکنیکیدا بنێرە و پێش نرخپێدان هەڵیسەنگێنین.', 'نعم. أرسل نوع النظام والمشاكل الحالية في تذكرة فنية وسنقيّمه قبل عرض السعر.', 'maintenance maintain existing support contract', 7),
    (8, 'Where are you located?', 'لە کوێن؟', 'أين موقعكم؟', 'Mechavision is a Kurdistan-based mechatronics team; most support is handled online through this page.', 'میکەڤیژن تیمێکی میکاتڕۆنیکی کوردستانە؛ زۆربەی پشتگیرییەکە ئۆنلاین لەم پەڕەیەوە دەکرێت.', 'ميكافيجن فريق ميكاترونكس من كردستان؛ تتم معظم خدمات الدعم عبر الإنترنت من هذه الصفحة.', 'location address where kurdistan erbil soran', 8);
-- Sample tickets so the admin queue/stats are not empty on first install.
-- Codes carry valid check digits (see sup_ticket_code_valid in lib.php).
-- Delete them in admin.php when going live. INSERT IGNORE keeps re-runs safe.
INSERT IGNORE INTO mv_sup_tickets
    (id, code, department_id, requester_name, requester_email, subject,
     impact, urgency, priority, status, channel, lang,
     first_response_due, resolution_due, created_at) VALUES
    (1, 'MV-2026-DEMO01-9',
     (SELECT id FROM mv_sup_departments WHERE slug = 'technical'), 'Demo Customer', 'demo@example.com', 'Camera feed freezes after a few minutes', 'high', 'medium', 'high', 'open', 'web', 'en',
     DATE_ADD(NOW(), INTERVAL 1 HOUR), DATE_ADD(NOW(), INTERVAL 8 HOUR), NOW()),
    (2, 'MV-2026-DEMO02-9',
     (SELECT id FROM mv_sup_departments WHERE slug = 'sales'), 'Demo Customer', 'demo@example.com', 'Quote for a company website with booking', 'medium', 'medium', 'medium', 'new', 'web', 'en',
     DATE_ADD(NOW(), INTERVAL 4 HOUR), DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW()),
    (3, 'MV-2026-DEMO03-9',
     (SELECT id FROM mv_sup_departments WHERE slug = 'general'), 'Demo Customer', 'demo@example.com', 'Question about maintenance plans', 'low', 'low', 'low', 'resolved', 'web', 'en',
     DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_ADD(NOW(), INTERVAL 1 DAY),
     DATE_SUB(NOW(), INTERVAL 3 DAY));
INSERT IGNORE INTO mv_sup_messages (id, ticket_id, author_type, author_name, body) VALUES
    (1, 1, 'requester', 'Demo Customer', 'The live camera view freezes after a few minutes and only a refresh brings it back.'),
    (2, 2, 'requester', 'Demo Customer', 'We need a company website in Kurdish, Arabic and English with an online booking form. Please send a quote.'),
    (3, 3, 'requester', 'Demo Customer', 'Do you offer monthly maintenance for an existing system?'),
    (4, 3, 'agent', 'Mechavision Support', 'Yes — monthly maintenance covers updates, backups and priority support. We sent the plans by email.');
UPDATE mv_sup_tickets
   SET first_responded_at = DATE_SUB(NOW(), INTERVAL 2 DAY),
       resolved_at = DATE_SUB(NOW(), INTERVAL 1 DAY),
       last_reply_at = DATE_SUB(NOW(), INTERVAL 1 DAY),
       last_reply_by = 'agent'
 WHERE id = 3 AND first_responded_at IS NULL;
INSERT IGNORE INTO mv_sup_ratings (ticket_id, score, comment) VALUES
    (3, 5, 'Fast and clear answer, thank you.');
