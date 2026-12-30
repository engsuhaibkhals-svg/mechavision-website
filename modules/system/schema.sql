-- =====================================================================
-- Mechavision — System module schema (platform layer)
-- Roles/permissions, feature flags, DB translations, media/file
-- registries, scheduler + queue, webhooks, API v2 keys + rate limit,
-- extended audit, backup registry, health runs, notifications.
-- Safe to re-run: CREATE TABLE IF NOT EXISTS + INSERT IGNORE seeds.
-- Secrets are stored HASHED only (API keys, webhook secrets).
-- =====================================================================
SET NAMES utf8mb4;
-- ---------------------------------------------------------------------
-- Roles & permissions
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_sys_roles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60) NOT NULL UNIQUE, name_ku VARCHAR(120) NOT NULL DEFAULT '',
  name_ar VARCHAR(120) NOT NULL DEFAULT '', name_en VARCHAR(120) NOT NULL DEFAULT '', desc_ku VARCHAR(255) NOT NULL DEFAULT '',
  desc_ar VARCHAR(255) NOT NULL DEFAULT '', desc_en VARCHAR(255) NOT NULL DEFAULT '', is_system TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sys_permissions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, perm_key VARCHAR(100) NOT NULL UNIQUE, group_name VARCHAR(60) NOT NULL DEFAULT 'system',
  name_ku VARCHAR(120) NOT NULL DEFAULT '', name_ar VARCHAR(120) NOT NULL DEFAULT '', name_en VARCHAR(120) NOT NULL DEFAULT '',
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sys_role_permissions (
  role_id INT UNSIGNED NOT NULL, permission_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (role_id, permission_id),
  KEY idx_rp_permission (permission_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES mv_sys_roles(id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES mv_sys_permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sys_admin_roles (
  admin_id INT UNSIGNED NOT NULL, role_id INT UNSIGNED NOT NULL, assigned_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (admin_id, role_id),
  KEY idx_ar_role (role_id),
  CONSTRAINT fk_ar_role FOREIGN KEY (role_id) REFERENCES mv_sys_roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ---------------------------------------------------------------------
-- Feature flags
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_sys_flags (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, flag_key VARCHAR(80) NOT NULL UNIQUE, name_ku VARCHAR(140) NOT NULL DEFAULT '',
  name_ar VARCHAR(140) NOT NULL DEFAULT '', name_en VARCHAR(140) NOT NULL DEFAULT '', desc_ku VARCHAR(255) NOT NULL DEFAULT '',
  desc_ar VARCHAR(255) NOT NULL DEFAULT '', desc_en VARCHAR(255) NOT NULL DEFAULT '', is_enabled TINYINT(1) NOT NULL DEFAULT 0,
  is_public TINYINT(1) NOT NULL DEFAULT 0, rollout_percent TINYINT UNSIGNED NOT NULL DEFAULT 100, environment VARCHAR(30) NOT NULL DEFAULT 'all',
  allow_roles VARCHAR(255) NOT NULL DEFAULT '', deny_roles VARCHAR(255) NOT NULL DEFAULT '', starts_at DATETIME NULL, ends_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_flags_public (is_public, is_enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ---------------------------------------------------------------------
-- Translations manager (DB overrides for lang strings)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_sys_translations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, trans_key VARCHAR(120) NOT NULL UNIQUE, group_name VARCHAR(60) NOT NULL DEFAULT 'system',
  value_ku TEXT NULL, value_ar TEXT NULL, value_en TEXT NULL, note VARCHAR(255) NOT NULL DEFAULT '', updated_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_trans_group (group_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ---------------------------------------------------------------------
-- Media library registry (assets/uploads) + file manager registry
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_sys_media (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, path VARCHAR(255) NOT NULL UNIQUE, filename VARCHAR(190) NOT NULL DEFAULT '',
  ext VARCHAR(20) NOT NULL DEFAULT '', mime VARCHAR(100) NOT NULL DEFAULT '', kind VARCHAR(20) NOT NULL DEFAULT 'other',
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0, width INT UNSIGNED NULL, height INT UNSIGNED NULL, checksum CHAR(64) NOT NULL DEFAULT '',
  alt_ku VARCHAR(190) NOT NULL DEFAULT '', alt_ar VARCHAR(190) NOT NULL DEFAULT '', alt_en VARCHAR(190) NOT NULL DEFAULT '',
  modified_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_media_kind (kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sys_files (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, path VARCHAR(255) NOT NULL UNIQUE, filename VARCHAR(190) NOT NULL DEFAULT '',
  ext VARCHAR(20) NOT NULL DEFAULT '', mime VARCHAR(100) NOT NULL DEFAULT '', kind VARCHAR(20) NOT NULL DEFAULT 'other',
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0, width INT UNSIGNED NULL, height INT UNSIGNED NULL, checksum CHAR(64) NOT NULL DEFAULT '',
  modified_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_files_kind (kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ---------------------------------------------------------------------
-- Scheduler + queue
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_sys_schedules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(140) NOT NULL, cron_expr VARCHAR(80) NOT NULL DEFAULT '0 * * * *',
  handler VARCHAR(60) NOT NULL DEFAULT 'noop', payload_json TEXT NULL, max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3,
  is_active TINYINT(1) NOT NULL DEFAULT 1, last_run_at DATETIME NULL, next_run_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_sched_due (is_active, next_run_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sys_jobs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, job_type VARCHAR(60) NOT NULL, payload_json TEXT NULL,
  status ENUM('pending','running','done','failed','cancelled') NOT NULL DEFAULT 'pending', priority TINYINT UNSIGNED NOT NULL DEFAULT 5,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3, run_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  started_at DATETIME NULL, finished_at DATETIME NULL, duration_ms INT UNSIGNED NULL, output TEXT NULL, error TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_jobs_due (status, run_at, priority)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sys_job_runs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, schedule_id INT UNSIGNED NULL, job_id BIGINT UNSIGNED NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'enqueued', output VARCHAR(500) NOT NULL DEFAULT '', duration_ms INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_runs_schedule (schedule_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ---------------------------------------------------------------------
-- Webhooks (extended) + deliveries log
-- secret_hash = SHA-256 of the one-time-shown secret; it is also the
-- HMAC signing key. Receivers compute SHA-256(secret) to verify.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_sys_webhooks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(140) NOT NULL, url VARCHAR(500) NOT NULL, events VARCHAR(500) NOT NULL DEFAULT 'test.ping',
  secret_hash CHAR(64) NOT NULL DEFAULT '', is_active TINYINT(1) NOT NULL DEFAULT 1, failure_count INT UNSIGNED NOT NULL DEFAULT 0,
  last_status SMALLINT NULL, last_delivered_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sys_webhook_deliveries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, webhook_id INT UNSIGNED NOT NULL, event VARCHAR(80) NOT NULL DEFAULT '', payload_json TEXT NULL,
  status_code SMALLINT NOT NULL DEFAULT 0, response VARCHAR(1000) NOT NULL DEFAULT '', duration_ms INT UNSIGNED NULL,
  attempt TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_deliveries_hook (webhook_id, created_at),
  CONSTRAINT fk_del_hook FOREIGN KEY (webhook_id) REFERENCES mv_sys_webhooks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ---------------------------------------------------------------------
-- API v2 keys (hash only), rate limit windows, request log
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_sys_api_keys (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(140) NOT NULL,
  key_prefix VARCHAR(16) NOT NULL UNIQUE,
  key_hash CHAR(64) NOT NULL, scopes VARCHAR(500) NOT NULL DEFAULT 'projects.read,services.read,stats.read',
  rate_per_minute SMALLINT UNSIGNED NOT NULL DEFAULT 60, is_active TINYINT(1) NOT NULL DEFAULT 1, expires_at DATETIME NULL,
  last_used_at DATETIME NULL, use_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sys_api_rate (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identity VARCHAR(80) NOT NULL, endpoint VARCHAR(80) NOT NULL, window_start DATETIME NOT NULL,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_rate_window (identity, endpoint, window_start),
  KEY idx_rate_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sys_api_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, api_key_id INT UNSIGNED NULL, endpoint VARCHAR(80) NOT NULL DEFAULT '',
  method VARCHAR(10) NOT NULL DEFAULT 'GET', status_code SMALLINT NOT NULL DEFAULT 200, ip VARCHAR(45) NOT NULL DEFAULT '',
  duration_ms INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_apilog_key (api_key_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ---------------------------------------------------------------------
-- Extended audit, backups registry, health runs, notifications
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mv_sys_audit (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, admin_id INT UNSIGNED NULL, actor VARCHAR(80) NOT NULL DEFAULT 'system',
  action VARCHAR(120) NOT NULL, entity VARCHAR(60) NOT NULL DEFAULT '', entity_id VARCHAR(60) NOT NULL DEFAULT '',
  level ENUM('info','warning','critical') NOT NULL DEFAULT 'info', ip VARCHAR(45) NOT NULL DEFAULT '', user_agent VARCHAR(255) NOT NULL DEFAULT '',
  meta_json TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_action (action, created_at),
  KEY idx_audit_entity (entity, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sys_backups (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(140) NOT NULL, kind VARCHAR(30) NOT NULL DEFAULT 'manifest',
  status ENUM('pending','done','failed') NOT NULL DEFAULT 'done', size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  checksum CHAR(64) NOT NULL DEFAULT '', manifest_json MEDIUMTEXT NULL, note VARCHAR(255) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sys_health_runs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, status ENUM('operational','degraded','down') NOT NULL DEFAULT 'operational',
  ok_count SMALLINT UNSIGNED NOT NULL DEFAULT 0, warn_count SMALLINT UNSIGNED NOT NULL DEFAULT 0, fail_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  checks_json TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_sys_notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, target VARCHAR(60) NOT NULL DEFAULT 'admins',
  level ENUM('info','warning','critical') NOT NULL DEFAULT 'info', title VARCHAR(190) NOT NULL, message VARCHAR(1000) NOT NULL DEFAULT '',
  link VARCHAR(255) NOT NULL DEFAULT '', is_read TINYINT(1) NOT NULL DEFAULT 0, read_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notif_target (target, is_read, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- =====================================================================
-- Seeds: roles
-- =====================================================================
INSERT IGNORE INTO mv_sys_roles (slug, name_ku, name_ar, name_en, desc_ku, desc_ar, desc_en, is_system) VALUES
('owner',   'خاوەن',        'المالك',      'Owner',   'هەموو دەسەڵاتەکان',        'كل الصلاحيات',          'Every permission',        1),
('admin',   'بەڕێوەبەر',    'المشرف',      'Admin',   'بەڕێوەبردنی ڕۆژانە',      'الإدارة اليومية',       'Day-to-day management',   1),
('editor',  'دەستکاریکەر',  'المحرر',      'Editor',  'دەستکاری ناوەڕۆک و وەرگێڕان', 'تحرير المحتوى والترجمة', 'Content & translations', 1),
('support', 'پاڵپشتی',      'الدعم',       'Support', 'بینین و ئاگادارکردنەوە',  'العرض والإشعارات',       'View & notifications',    1),
('viewer',  'بینەر',        'المشاهد',     'Viewer',  'تەنها بینین',             'العرض فقط',             'Read only',               1);
-- =====================================================================
-- Seeds: permissions (ku / ar / en names)
-- =====================================================================
INSERT IGNORE INTO mv_sys_permissions (perm_key, group_name, name_ku, name_ar, name_en, is_system) VALUES
('system.view',          'system',        'بینینی سیستەم',        'عرض النظام',          'View system',           1),
('system.manage',        'system',        'بەڕێوەبردنی سیستەم',   'إدارة النظام',        'Manage system',         1),
('system.health',        'system',        'تەندروستی سیستەم',     'صحة النظام',          'System health',         1),
('system.audit',         'system',        'چاودێری',              'التدقيق',             'Audit log',             1),
('system.backup',        'system',        'پاشەکەوت',             'النسخ الاحتياطي',     'Backups',               1),
('roles.view',           'roles',         'بینینی ڕۆڵەکان',       'عرض الأدوار',         'View roles',            1),
('roles.manage',         'roles',         'بەڕێوەبردنی ڕۆڵەکان',  'إدارة الأدوار',       'Manage roles',          1),
('permissions.manage',   'roles',         'بەڕێوەبردنی دەسەڵات',  'إدارة الصلاحيات',     'Manage permissions',    1),
('flags.view',           'flags',         'بینینی ئاڵاکان',       'عرض الأعلام',         'View flags',            1),
('flags.manage',         'flags',         'بەڕێوەبردنی ئاڵاکان',  'إدارة الأعلام',       'Manage flags',          1),
('translations.view',    'translations',  'بینینی وەرگێڕان',      'عرض الترجمات',        'View translations',     1),
('translations.manage',  'translations',  'بەڕێوەبردنی وەرگێڕان', 'إدارة الترجمات',      'Manage translations',   1),
('media.view',           'media',         'بینینی میدیا',         'عرض الوسائط',         'View media',            1),
('media.manage',         'media',         'بەڕێوەبردنی میدیا',    'إدارة الوسائط',       'Manage media',          1),
('files.view',           'media',         'بینینی فایلەکان',      'عرض الملفات',         'View files',            1),
('files.manage',         'media',         'بەڕێوەبردنی فایلەکان', 'إدارة الملفات',       'Manage files',          1),
('jobs.view',            'jobs',          'بینینی کارەکان',       'عرض المهام',          'View jobs',             1),
('jobs.manage',          'jobs',          'بەڕێوەبردنی کارەکان',  'إدارة المهام',        'Manage jobs',           1),
('jobs.run',             'jobs',          'کارپێکردنی کارەکان',   'تشغيل المهام',        'Run jobs',              1),
('schedules.manage',     'jobs',          'بەڕێوەبردنی خشتەکان',  'إدارة الجداول',       'Manage schedules',      1),
('webhooks.view',        'webhooks',      'بینینی وێبهوک',        'عرض الويب هوك',       'View webhooks',         1),
('webhooks.manage',      'webhooks',      'بەڕێوەبردنی وێبهوک',   'إدارة الويب هوك',     'Manage webhooks',       1),
('webhooks.test',        'webhooks',      'تاقیکردنەوەی وێبهوک',  'اختبار الويب هوك',    'Test webhooks',         1),
('api.view',             'api',           'بینینی API',           'عرض API',             'View API',              1),
('api.manage',           'api',           'بەڕێوەبردنی API',      'إدارة API',           'Manage API',            1),
('api.keys',             'api',           'کلیلەکانی API',        'مفاتيح API',          'API keys',              1),
('notifications.view',   'notifications', 'بینینی ئاگادارکردنەوە','عرض الإشعارات',       'View notifications',    1),
('notifications.manage', 'notifications', 'بەڕێوەبردنی ئاگادارکردنەوە','إدارة الإشعارات','Manage notifications',  1);
-- Admin role: everything except role/permission management.
INSERT IGNORE INTO mv_sys_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM mv_sys_roles r, mv_sys_permissions p
WHERE r.slug = 'admin' AND p.perm_key NOT IN ('roles.manage', 'permissions.manage', 'system.backup');
-- Editor role: view + translations/media/notifications.
INSERT IGNORE INTO mv_sys_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM mv_sys_roles r, mv_sys_permissions p
WHERE r.slug = 'editor' AND p.perm_key IN
  ('system.view','flags.view','translations.view','translations.manage',
   'media.view','media.manage','files.view','notifications.view');
-- Support role: view + notifications + jobs view.
INSERT IGNORE INTO mv_sys_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM mv_sys_roles r, mv_sys_permissions p
WHERE r.slug = 'support' AND p.perm_key IN
  ('system.view','system.health','jobs.view','notifications.view','notifications.manage','media.view');
-- Viewer role: read-only basics.
INSERT IGNORE INTO mv_sys_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM mv_sys_roles r, mv_sys_permissions p
WHERE r.slug = 'viewer' AND p.perm_key IN
  ('system.view','flags.view','media.view','files.view','notifications.view');
-- =====================================================================
-- Seeds: feature flags
-- =====================================================================
INSERT IGNORE INTO mv_sys_flags
  (flag_key, name_ku, name_ar, name_en, desc_ku, desc_ar, desc_en, is_enabled, is_public, rollout_percent, environment) VALUES
('system.status_page', 'پەڕەی دۆخی گشتی', 'صفحة الحالة العامة', 'Public status page',
 'پیشاندانی دۆخی سیستەم بۆ هەمووان', 'عرض حالة النظام للجميع', 'Show system status publicly', 1, 1, 100, 'all'),
('system.api_v2', 'API v2', 'API v2', 'API v2', 'خاڵەکانی API v2 چالاکن', 'نقاط API v2 مفعلة', 'API v2 endpoints enabled', 1, 1, 100, 'all'),
('system.queue_worker', 'کارکەری ڕیز', 'عامل القائمة', 'Queue worker',
 'چارەسەرکردنی کارەکانی ڕیز', 'معالجة مهام القائمة', 'Process queued jobs', 1, 0, 100, 'all'),
('system.webhooks', 'وێبهوکەکان', 'الويب هوك', 'Webhooks',
 'ناردنی ڕووداوەکان بۆ وێبهوک', 'إرسال الأحداث إلى الويب هوك', 'Deliver events to webhooks', 1, 0, 100, 'all'),
('site.maintenance_banner', 'بانەری چاککردنەوە', 'شريط الصيانة', 'Maintenance banner',
 'ئاگادارکردنەوەی چاککردنەوە لە ماڵپەڕ', 'تنبيه الصيانة في الموقع', 'Maintenance notice on site', 0, 1, 100, 'all'),
('site.new_home_hero', 'هیرۆی نوێی ماڵەوە', 'واجهة رئيسية جديدة', 'New home hero',
 'بڵاوکردنەوەی هێواش بۆ هیرۆی نوێ', 'إطلاق تدريجي للواجهة الجديدة', 'Gradual rollout of new hero', 0, 0, 10, 'all');
-- =====================================================================
-- Seeds: translations (starter overrides, ku / ar / en)
-- =====================================================================
INSERT IGNORE INTO mv_sys_translations (trans_key, group_name, value_ku, value_ar, value_en, note) VALUES
('system.title', 'system', 'سیستەمی پلاتفۆرم', 'نظام المنصة', 'Platform System', 'Module title'),
('system.status', 'system', 'دۆخ', 'الحالة', 'Status', ''), ('system.operational', 'system', 'کار دەکات', 'يعمل', 'Operational', ''),
('system.degraded', 'system', 'کەمبوونەوەی کارکردن', 'أداء منخفض', 'Degraded', ''), ('system.down', 'system', 'وەستاوە', 'متوقف', 'Down', ''),
('site.welcome', 'site', 'بەخێربێیت بۆ Mechavision', 'مرحباً بك في Mechavision', 'Welcome to Mechavision', 'Example site string'),
('site.tagline', 'site', 'ئێمە ئامێر دروست دەکەین کە دەبینن', 'نبني آلات ترى', 'We build machines that see', 'Brand slogan');
-- =====================================================================
-- Seeds: schedules (demo-safe handlers)
-- =====================================================================
INSERT IGNORE INTO mv_sys_schedules (id, name, cron_expr, handler, payload_json, is_active) VALUES
(1, 'Health snapshot hourly', '0 * * * *', 'health_snapshot', '{}', 1), (2, 'Clean rate windows daily', '15 3 * * *', 'cleanup_rate', '{}', 1),
(3, 'Translation coverage daily', '30 3 * * *', 'translation_coverage', '{}', 0);
-- Seed a welcome notification only when the table is empty.
INSERT INTO mv_sys_notifications (target, level, title, message)
SELECT 'admins', 'info', 'System module ready', 'Import complete. Review roles, flags and API keys.'
WHERE NOT EXISTS (SELECT 1 FROM mv_sys_notifications);
