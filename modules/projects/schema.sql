-- Mechavision projects module (mv_pm_*)
-- Import once in phpMyAdmin (database: mechavision). Safe to re-run:
-- tables use IF NOT EXISTS and seeds use INSERT IGNORE on unique keys.
-- هاوردەکردن: یەک جار لە phpMyAdmin ـدا ئەم پەڕگەیە هاوردە بکە.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS mv_pm_projects (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(120) NOT NULL, title_ku VARCHAR(200) NOT NULL DEFAULT '',
  title_ar VARCHAR(200) NOT NULL DEFAULT '', title_en VARCHAR(200) NOT NULL DEFAULT '', desc_ku TEXT NULL, desc_ar TEXT NULL,
  desc_en TEXT NULL, client VARCHAR(160) NOT NULL DEFAULT '', category VARCHAR(80) NOT NULL DEFAULT '',
  owner_name VARCHAR(120) NOT NULL DEFAULT '',
  status ENUM('planning','active','on_hold','done','archived') NOT NULL DEFAULT 'planning',
  priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal', color VARCHAR(7) NOT NULL DEFAULT '#e8102e',
  budget_hours DECIMAL(8,1) NOT NULL DEFAULT 0, start_date DATE NULL, due_date DATE NULL, is_public TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_pm_project_slug (slug),
  KEY idx_pm_project_status (status), KEY idx_pm_project_public (is_public, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_pm_milestones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL, title_ku VARCHAR(200) NOT NULL DEFAULT '',
  title_ar VARCHAR(200) NOT NULL DEFAULT '', title_en VARCHAR(200) NOT NULL DEFAULT '', desc_ku TEXT NULL, desc_ar TEXT NULL,
  desc_en TEXT NULL, due_date DATE NULL, status ENUM('pending','reached','missed') NOT NULL DEFAULT 'pending',
  sort_order INT NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_pm_milestone_project (project_id, sort_order), CONSTRAINT fk_pm_milestone_project FOREIGN KEY (project_id)
    REFERENCES mv_pm_projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_pm_tasks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL, parent_id INT UNSIGNED NULL,
  milestone_id INT UNSIGNED NULL, title_ku VARCHAR(220) NOT NULL DEFAULT '', title_ar VARCHAR(220) NOT NULL DEFAULT '',
  title_en VARCHAR(220) NOT NULL DEFAULT '', desc_ku TEXT NULL, desc_ar TEXT NULL, desc_en TEXT NULL,
  status ENUM('todo','in_progress','review','blocked','done') NOT NULL DEFAULT 'todo',
  priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal', assignee VARCHAR(120) NOT NULL DEFAULT '',
  estimate_hours DECIMAL(8,1) NOT NULL DEFAULT 0, progress_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, start_date DATE NULL,
  due_date DATE NULL, completed_at DATETIME NULL, sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_pm_task_project (project_id, status, sort_order), KEY idx_pm_task_parent (parent_id),
  KEY idx_pm_task_milestone (milestone_id), KEY idx_pm_task_assignee (assignee), KEY idx_pm_task_due (due_date),
  CONSTRAINT fk_pm_task_project FOREIGN KEY (project_id)
    REFERENCES mv_pm_projects (id) ON DELETE CASCADE, CONSTRAINT fk_pm_task_parent FOREIGN KEY (parent_id)
    REFERENCES mv_pm_tasks (id) ON DELETE CASCADE, CONSTRAINT fk_pm_task_milestone FOREIGN KEY (milestone_id)
    REFERENCES mv_pm_milestones (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_pm_labels (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(80) NOT NULL, name_ku VARCHAR(80) NOT NULL DEFAULT '',
  name_ar VARCHAR(80) NOT NULL DEFAULT '', name_en VARCHAR(80) NOT NULL DEFAULT '', color VARCHAR(7) NOT NULL DEFAULT '#e8102e',
  sort_order INT NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_pm_label_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_pm_task_labels (
  task_id INT UNSIGNED NOT NULL, label_id INT UNSIGNED NOT NULL, PRIMARY KEY (task_id, label_id),
  KEY idx_pm_task_label_label (label_id), CONSTRAINT fk_pm_tl_task FOREIGN KEY (task_id)
    REFERENCES mv_pm_tasks (id) ON DELETE CASCADE, CONSTRAINT fk_pm_tl_label FOREIGN KEY (label_id)
    REFERENCES mv_pm_labels (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_pm_dependencies (
  task_id INT UNSIGNED NOT NULL, depends_on_id INT UNSIGNED NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (task_id, depends_on_id), KEY idx_pm_dep_on (depends_on_id), CONSTRAINT fk_pm_dep_task FOREIGN KEY (task_id)
    REFERENCES mv_pm_tasks (id) ON DELETE CASCADE, CONSTRAINT fk_pm_dep_on FOREIGN KEY (depends_on_id)
    REFERENCES mv_pm_tasks (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_pm_time_entries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL, project_id INT UNSIGNED NOT NULL,
  user_name VARCHAR(120) NOT NULL DEFAULT '', started_at DATETIME NOT NULL, ended_at DATETIME NULL,
  minutes INT UNSIGNED NOT NULL DEFAULT 0, note VARCHAR(500) NOT NULL DEFAULT '', billable TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_pm_time_task (task_id, started_at),
  KEY idx_pm_time_project (project_id, started_at), KEY idx_pm_time_user_open (user_name, ended_at),
  CONSTRAINT fk_pm_time_task FOREIGN KEY (task_id)
    REFERENCES mv_pm_tasks (id) ON DELETE CASCADE, CONSTRAINT fk_pm_time_project FOREIGN KEY (project_id)
    REFERENCES mv_pm_projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_pm_files (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL, task_id INT UNSIGNED NULL,
  name VARCHAR(200) NOT NULL, path VARCHAR(500) NOT NULL, mime VARCHAR(100) NOT NULL DEFAULT '',
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0, uploaded_by VARCHAR(120) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_pm_file_project (project_id, id),
  KEY idx_pm_file_task (task_id), CONSTRAINT fk_pm_file_project FOREIGN KEY (project_id)
    REFERENCES mv_pm_projects (id) ON DELETE CASCADE, CONSTRAINT fk_pm_file_task FOREIGN KEY (task_id)
    REFERENCES mv_pm_tasks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_pm_comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL, task_id INT UNSIGNED NULL,
  author VARCHAR(120) NOT NULL DEFAULT '', body TEXT NOT NULL, is_internal TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_pm_comment_project (project_id, id),
  KEY idx_pm_comment_task (task_id), CONSTRAINT fk_pm_comment_project FOREIGN KEY (project_id)
    REFERENCES mv_pm_projects (id) ON DELETE CASCADE, CONSTRAINT fk_pm_comment_task FOREIGN KEY (task_id)
    REFERENCES mv_pm_tasks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------
-- Seeds: real Mechavision work, ku/ar/en. INSERT IGNORE = re-runnable.
-- ------------------------------------------------------------------
INSERT IGNORE INTO mv_pm_labels (slug, name_ku, name_ar, name_en, color, sort_order) VALUES
  ('vision',   'بینین',      'رؤية',       'Vision',   '#e8102e', 1),
  ('web',      'وێب',        'ويب',        'Web',      '#c9ccd4', 2),
  ('hardware', 'هاردوێر',    'عتاد',       'Hardware', '#ff8a3d', 3),
  ('ai',       'زیرەکی دەستکرد', 'ذكاء اصطناعي', 'AI',   '#7c5cff', 4),
  ('urgent-fix','چاککردنی بەپەلە','إصلاح عاجل','Urgent fix','#ffb02e', 5),
  ('research', 'توێژینەوە',  'بحث',        'Research', '#3ddc84', 6);

INSERT IGNORE INTO mv_pm_projects
  (slug, title_ku, title_ar, title_en, desc_ku, desc_ar, desc_en,
   client, category, owner_name, status, priority, color, budget_hours, start_date, due_date, is_public, sort_order)
VALUES
  ('lens-shidat-ai',
   'LENS / Shidat AI — چاوی زیرەک', 'LENS / Shidat AI — العين الذكية', 'LENS / Shidat AI — the smart eye',
   'ئەپێکی بینینی زیرەک: سکانی ڕاستەوخۆ بە کامێرا، ناسینەوەی شت و شوێن، یاریدەدەر و مێژوو.',
   'تطبيق رؤية ذكي: مسح مباشر بالكاميرا، التعرف على الأشياء والأماكن، مساعد وسجل.',
   'AI vision app: live camera scanning, object and landmark recognition, assistant and history.',
   'Mechavision', 'AI Vision', 'Suhaib Kh Shakir', 'active', 'high', '#e8102e', 120,
   '2026-12-04', '2027-03-01', 1, 1),
  ('mechavision-website',
   'ماڵپەڕی Mechavision', 'موقع Mechavision', 'Mechavision website',
   'ماڵپەڕی فەرمی تیمەکە بە سێ زمان و بەڕێوەبەری تەواو.',
   'الموقع الرسمي للفريق بثلاث لغات ولوحة إدارة كاملة.',
   'The team''s official site in three languages with a full admin panel.',
   'Mechavision', 'Web', 'Suhaib Kh Shakir', 'active', 'high', '#ff2b47', 80,
   '2026-12-20', '2027-01-31', 1, 2),
  ('dli-qalaka-game',
   'یاری «دڵی قەڵاکە»', 'لعبة «قلب القلعة»', 'Heart of the Castle game',
   'یارییەکی 3D لەسەر چیرۆکی قەڵای هەورامان بە Godot.',
   'لعبة ثلاثية الأبعاد عن قصة قلعة هورامان بمحرك Godot.',
   'A 3D Godot game on the Hawraman castle story.',
   'Mechavision', 'Game', 'Suhaib Kh Shakir', 'active', 'normal', '#c9a227', 100,
   '2026-12-28', '2027-02-15', 1, 3),
  ('youth-opportunities',
   'پلاتفۆرمی دەرفەتەکانی گەنجان', 'منصة فرص الشباب', 'Youth opportunities platform',
   'دەرفەتەکانی گەنجان: سکۆلەرشیپ، کۆنفرانس و کۆرسی ئۆنلاین لە یەک شوێن.',
   'فرص الشباب: منح ومؤتمرات ودورات عبر الإنترنت في مكان واحد.',
   'Youth opportunities: scholarships, conferences and online courses in one place.',
   'Mechavision', 'Web', 'Suhaib Kh Shakir', 'planning', 'normal', '#7c5cff', 60,
   '2026-12-22', '2027-04-01', 1, 4);

-- Milestones + tasks attach by slug lookup so re-runs stay harmless
-- only when the tables are still empty for that project.
INSERT INTO mv_pm_milestones (project_id, title_ku, title_ar, title_en, due_date, status, sort_order)
SELECT p.id, 'وەشانی یەکەم', 'الإصدار الأول', 'First release', '2027-02-01', 'pending', 1
FROM mv_pm_projects p WHERE p.slug = 'lens-shidat-ai'
  AND NOT EXISTS (SELECT 1 FROM mv_pm_milestones m WHERE m.project_id = p.id);

INSERT INTO mv_pm_milestones (project_id, title_ku, title_ar, title_en, due_date, status, sort_order)
SELECT p.id, 'بڵاوکردنەوەی گشتی', 'الإطلاق العام', 'Public launch', '2027-01-31', 'pending', 1
FROM mv_pm_projects p WHERE p.slug = 'mechavision-website'
  AND NOT EXISTS (SELECT 1 FROM mv_pm_milestones m WHERE m.project_id = p.id);

INSERT INTO mv_pm_tasks
  (project_id, title_ku, title_ar, title_en, status, priority, assignee,
   estimate_hours, progress_pct, start_date, due_date, sort_order)
SELECT p.id, t.title_ku, t.title_ar, t.title_en, t.status, t.priority, t.assignee,
       t.estimate_hours, t.progress_pct, t.start_date, t.due_date, t.sort_order
FROM mv_pm_projects p
JOIN (
  SELECT 'lens-shidat-ai' AS slug, 'سکانی ڕاستەوخۆ بە کامێرا' AS title_ku,
         'المسح المباشر بالكاميرا' AS title_ar, 'Live camera scanning' AS title_en,
         'done' AS status, 'high' AS priority, 'Suhaib Kh Shakir' AS assignee,
         16 AS estimate_hours, 100 AS progress_pct,
         '2026-12-04' AS start_date, '2026-12-10' AS due_date, 1 AS sort_order
  UNION ALL SELECT 'lens-shidat-ai', 'ناسینەوەی شتەکان', 'التعرف على الأشياء',
         'Object recognition', 'in_progress', 'high', 'Suhaib Kh Shakir',
         24, 60, '2026-12-11', '2027-01-20', 2
  UNION ALL SELECT 'lens-shidat-ai', 'ناسینەوەی شوێنەکان', 'التعرف على الأماكن',
         'Landmark recognition', 'todo', 'normal', 'Ariva W Osman',
         20, 0, '2027-01-21', '2027-02-15', 3
  UNION ALL SELECT 'mechavision-website', 'دیزاینی Mercury', 'تصميم Mercury',
         'Mercury design', 'done', 'high', 'Suhaib Kh Shakir',
         12, 100, '2026-12-20', '2026-12-26', 1
  UNION ALL SELECT 'mechavision-website', 'پلاتفۆرمی PHP و MySQL', 'منصة PHP و MySQL',
         'PHP + MySQL platform', 'in_progress', 'urgent', 'Suhaib Kh Shakir',
         30, 70, '2026-12-27', '2027-01-15', 2
  UNION ALL SELECT 'mechavision-website', 'پاراستنی پانێڵی بەڕێوەبەر', 'حماية لوحة الإدارة',
         'Secure the admin panel', 'todo', 'urgent', 'Suhaib Kh Shakir',
         6, 0, '2027-01-10', '2027-01-20', 3
  UNION ALL SELECT 'dli-qalaka-game', 'کامێرای نەرم وەک Resident Evil', 'كاميرا سلسة مثل Resident Evil',
         'Smooth Resident Evil-like camera', 'in_progress', 'high', 'Suhaib Kh Shakir',
         18, 50, '2026-12-29', '2027-01-25', 1
  UNION ALL SELECT 'dli-qalaka-game', 'ژوور و دەرگای کراوە', 'غرف وأبواب قابلة للفتح',
         'Openable rooms and doors', 'todo', 'normal', 'Osman E Taha',
         22, 0, '2027-01-26', '2027-02-20', 2
  UNION ALL SELECT 'youth-opportunities', 'ناوی تیمەکە هەڵبژێرە', 'اختيار اسم الفريق',
         'Choose the team name', 'todo', 'normal', 'Ruzha A Nuradin',
         4, 0, '2027-01-05', '2027-01-31', 1
) t ON t.slug = p.slug
WHERE NOT EXISTS (SELECT 1 FROM mv_pm_tasks x WHERE x.project_id = p.id);
