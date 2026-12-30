-- Mechavision content module schema (MySQL 8 / MariaDB, utf8mb4).
-- Import once:  mysql -u root mechavision < schema.sql
-- Safe to re-run: every CREATE uses IF NOT EXISTS, seeds use INSERT IGNORE.
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS mv_cnt_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(120) NOT NULL UNIQUE,
  name_ku VARCHAR(160) NOT NULL DEFAULT '', name_ar VARCHAR(160) NOT NULL DEFAULT '', name_en VARCHAR(160) NOT NULL DEFAULT '',
  desc_ku TEXT, desc_ar TEXT, desc_en TEXT,
  color VARCHAR(20) NOT NULL DEFAULT '#e8102e',
  parent_id INT UNSIGNED NULL,
  sort_order INT NOT NULL DEFAULT 0,
  deleted_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_parent (parent_id),
  CONSTRAINT fk_cnt_cat_parent FOREIGN KEY (parent_id)
    REFERENCES mv_cnt_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(190) NOT NULL UNIQUE,
  category_id INT UNSIGNED NULL,
  author VARCHAR(120) NOT NULL DEFAULT 'Mechavision',
  title_ku VARCHAR(255) NOT NULL DEFAULT '', title_ar VARCHAR(255) NOT NULL DEFAULT '', title_en VARCHAR(255) NOT NULL DEFAULT '',
  excerpt_ku TEXT, excerpt_ar TEXT, excerpt_en TEXT,
  body_ku MEDIUMTEXT, body_ar MEDIUMTEXT, body_en MEDIUMTEXT,
  cover_image VARCHAR(500) NOT NULL DEFAULT '',
  status ENUM('draft','published','scheduled','archived')
    NOT NULL DEFAULT 'draft',
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  allow_comments TINYINT(1) NOT NULL DEFAULT 1,
  seo_title VARCHAR(255) NOT NULL DEFAULT '',
  seo_meta VARCHAR(320) NOT NULL DEFAULT '',
  seo_keywords VARCHAR(320) NOT NULL DEFAULT '',
  og_image VARCHAR(500) NOT NULL DEFAULT '',
  views INT UNSIGNED NOT NULL DEFAULT 0,
  published_at TIMESTAMP NULL,
  scheduled_at TIMESTAMP NULL,
  deleted_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_status_date (status, published_at),
  KEY idx_category (category_id),
  KEY idx_scheduled (status, scheduled_at),
  CONSTRAINT fk_cnt_post_cat FOREIGN KEY (category_id)
    REFERENCES mv_cnt_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_tags (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(120) NOT NULL UNIQUE,
  name_ku VARCHAR(120) NOT NULL DEFAULT '', name_ar VARCHAR(120) NOT NULL DEFAULT '', name_en VARCHAR(120) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_post_tags (
  post_id INT UNSIGNED NOT NULL,
  tag_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (post_id, tag_id),
  KEY idx_tag (tag_id),
  CONSTRAINT fk_cnt_pt_post FOREIGN KEY (post_id)
    REFERENCES mv_cnt_posts(id) ON DELETE CASCADE,
  CONSTRAINT fk_cnt_pt_tag FOREIGN KEY (tag_id)
    REFERENCES mv_cnt_tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id INT UNSIGNED NOT NULL,
  parent_id INT UNSIGNED NULL,
  author_name VARCHAR(120) NOT NULL DEFAULT '',
  author_email VARCHAR(160) NOT NULL DEFAULT '',
  body TEXT NOT NULL,
  status ENUM('pending','approved','spam','rejected')
    NOT NULL DEFAULT 'pending',
  spam_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ip_hash CHAR(64) NOT NULL DEFAULT '',
  deleted_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_post_status (post_id, status),
  KEY idx_status_date (status, created_at),
  CONSTRAINT fk_cnt_comment_post FOREIGN KEY (post_id)
    REFERENCES mv_cnt_posts(id) ON DELETE CASCADE,
  CONSTRAINT fk_cnt_comment_parent FOREIGN KEY (parent_id)
    REFERENCES mv_cnt_comments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_landing (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(160) NOT NULL UNIQUE,
  title_ku VARCHAR(255) NOT NULL DEFAULT '', title_ar VARCHAR(255) NOT NULL DEFAULT '', title_en VARCHAR(255) NOT NULL DEFAULT '',
  blocks_json MEDIUMTEXT,
  seo_title VARCHAR(255) NOT NULL DEFAULT '',
  seo_meta VARCHAR(320) NOT NULL DEFAULT '',
  seo_keywords VARCHAR(320) NOT NULL DEFAULT '',
  og_image VARCHAR(500) NOT NULL DEFAULT '',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  deleted_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_popups (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL DEFAULT '',
  title_ku VARCHAR(255) NOT NULL DEFAULT '', title_ar VARCHAR(255) NOT NULL DEFAULT '', title_en VARCHAR(255) NOT NULL DEFAULT '',
  body_ku TEXT, body_ar TEXT, body_en TEXT,
  image VARCHAR(500) NOT NULL DEFAULT '',
  cta_label_ku VARCHAR(120) NOT NULL DEFAULT '', cta_label_ar VARCHAR(120) NOT NULL DEFAULT '', cta_label_en VARCHAR(120) NOT NULL DEFAULT '',
  cta_url VARCHAR(500) NOT NULL DEFAULT '',
  trigger_type ENUM('delay','scroll','exit','immediate')
    NOT NULL DEFAULT 'delay',
  delay_seconds INT UNSIGNED NOT NULL DEFAULT 5,
  scroll_percent TINYINT UNSIGNED NOT NULL DEFAULT 50,
  frequency_days INT UNSIGNED NOT NULL DEFAULT 7,
  page_match VARCHAR(190) NOT NULL DEFAULT '',
  priority INT NOT NULL DEFAULT 0,
  starts_at TIMESTAMP NULL,
  ends_at TIMESTAMP NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  clicks INT UNSIGNED NOT NULL DEFAULT 0,
  deleted_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_banners (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL DEFAULT '',
  title_ku VARCHAR(255) NOT NULL DEFAULT '', title_ar VARCHAR(255) NOT NULL DEFAULT '', title_en VARCHAR(255) NOT NULL DEFAULT '',
  body_ku TEXT, body_ar TEXT, body_en TEXT,
  image VARCHAR(500) NOT NULL DEFAULT '',
  cta_label_ku VARCHAR(120) NOT NULL DEFAULT '', cta_label_ar VARCHAR(120) NOT NULL DEFAULT '', cta_label_en VARCHAR(120) NOT NULL DEFAULT '',
  cta_url VARCHAR(500) NOT NULL DEFAULT '',
  position ENUM('top','bottom','sidebar','inline') NOT NULL DEFAULT 'top',
  bg_color VARCHAR(20) NOT NULL DEFAULT '#101013',
  sort_order INT NOT NULL DEFAULT 0,
  starts_at TIMESTAMP NULL,
  ends_at TIMESTAMP NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  clicks INT UNSIGNED NOT NULL DEFAULT 0,
  deleted_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_position (position, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_ab_tests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  test_key VARCHAR(120) NOT NULL UNIQUE,
  name VARCHAR(190) NOT NULL DEFAULT '',
  goal VARCHAR(255) NOT NULL DEFAULT '',
  description TEXT,
  status ENUM('running','paused','finished') NOT NULL DEFAULT 'paused',
  winner_variant_id INT UNSIGNED NULL,
  starts_at TIMESTAMP NULL,
  ends_at TIMESTAMP NULL,
  deleted_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_ab_variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  test_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL DEFAULT '',
  content_ku TEXT, content_ar TEXT, content_en TEXT,
  cta_label_ku VARCHAR(120) NOT NULL DEFAULT '', cta_label_ar VARCHAR(120) NOT NULL DEFAULT '', cta_label_en VARCHAR(120) NOT NULL DEFAULT '',
  cta_url VARCHAR(500) NOT NULL DEFAULT '',
  weight INT UNSIGNED NOT NULL DEFAULT 50,
  visitors INT UNSIGNED NOT NULL DEFAULT 0,
  conversions INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_test (test_id),
  CONSTRAINT fk_cnt_variant_test FOREIGN KEY (test_id)
    REFERENCES mv_cnt_ab_tests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_ab_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id INT UNSIGNED NOT NULL,
  event_type ENUM('view','conversion') NOT NULL,
  visitor_hash CHAR(64) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_variant_event (variant_id, event_type),
  KEY idx_created (created_at),
  CONSTRAINT fk_cnt_event_variant FOREIGN KEY (variant_id)
    REFERENCES mv_cnt_ab_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_social (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  platform VARCHAR(40) NOT NULL DEFAULT 'website',
  label_ku VARCHAR(120) NOT NULL DEFAULT '', label_ar VARCHAR(120) NOT NULL DEFAULT '', label_en VARCHAR(120) NOT NULL DEFAULT '',
  url VARCHAR(500) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  clicks INT UNSIGNED NOT NULL DEFAULT 0,
  deleted_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_redirects (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  from_path VARCHAR(255) NOT NULL UNIQUE,
  to_path VARCHAR(500) NOT NULL,
  code INT NOT NULL DEFAULT 302,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  note VARCHAR(255) NOT NULL DEFAULT '',
  deleted_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mv_cnt_calendar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title_ku VARCHAR(255) NOT NULL DEFAULT '', title_ar VARCHAR(255) NOT NULL DEFAULT '', title_en VARCHAR(255) NOT NULL DEFAULT '',
  note_ku TEXT, note_ar TEXT, note_en TEXT,
  event_date DATE NOT NULL,
  color VARCHAR(20) NOT NULL DEFAULT '#e8102e',
  is_done TINYINT(1) NOT NULL DEFAULT 0,
  deleted_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_event_date (event_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ---------------- Seeds (idempotent) ----------------
INSERT IGNORE INTO mv_cnt_categories (slug, name_ku, name_ar, name_en, sort_order) VALUES
  ('vision', 'بینینی دەستکرد', 'الرؤية الحاسوبية', 'Computer Vision', 1),
  ('robotics', 'ڕۆبۆتیک', 'الروبوتات', 'Robotics', 2),
  ('news', 'هەواڵ', 'الأخبار', 'News', 3);
INSERT IGNORE INTO mv_cnt_tags (slug, name_ku, name_ar, name_en) VALUES
  ('ai', 'زیرەکی دەستکرد', 'الذكاء الاصطناعي', 'AI'),
  ('mechavision', 'میکافیژن', 'ميكافيجن', 'Mechavision'),
  ('automation', 'ئۆتۆماتیک', 'الأتمتة', 'Automation');
INSERT IGNORE INTO mv_cnt_posts
  (slug, category_id, author, title_ku, title_ar, title_en,
   excerpt_ku, excerpt_ar, excerpt_en, body_ku, body_ar, body_en,
   status, is_featured, seo_keywords, published_at)
SELECT 'living-eye-intro', c.id, 'Mechavision',
  'چاوە زیندووەکە: ئامێرێک کە دەبینێت',
  'العين الحية: آلة ترى العالم',
  'The Living Eye: a machine that sees',
  'میکافیژن ئامێر دروست دەکات کە دەبینێت، بیر دەکاتەوە و کردار دەکات.',
  'ميكافيجن تبني آلات ترى وتفكر وتتصرف.',
  'Mechavision builds machines that see, think and act.',
  '<p>میکافیژن تیمێکی میکاتڕۆنیک و ڕۆبۆتیکە. ئێمە سیستەمی بینین و ئۆتۆماتیک دروست دەکەین.</p><h2>بینین، بیرکردنەوە، کردار</h2><p>هەر پڕۆژەیەک بە چاوێکی زیندوو دەست پێدەکات: کامێرا دەبینێت، زیرەکی دەستکرد بیر دەکاتەوە، ئامێرەکە کردار دەکات.</p>',
  '<p>ميكافيجن فريق ميكاترونكس وروبوتات. نبني أنظمة رؤية وأتمتة.</p><h2>رؤية، تفكير، فعل</h2><p>كل مشروع يبدأ بعين حية: الكاميرا ترى، والذكاء الاصطناعي يفكر، والآلة تتصرف.</p>',
  '<p>Mechavision is a mechatronics and robotics team. We build vision systems and automation.</p><h2>See, Think, Act</h2><p>Every project begins with a living eye: the camera sees, the AI thinks, the machine acts.</p>',
  'published', 1, 'mechavision, computer vision, robotics', NOW()
FROM mv_cnt_categories c WHERE c.slug = 'vision';
INSERT IGNORE INTO mv_cnt_posts
  (slug, category_id, author, title_ku, title_ar, title_en,
   excerpt_ku, excerpt_ar, excerpt_en, body_ku, body_ar, body_en,
   status, seo_keywords, published_at)
SELECT 'what-is-mechatronics', c.id, 'Mechavision',
  'میکاتڕۆنیک چییە؟',
  'ما هي الميكاترونكس؟',
  'What is mechatronics?',
  'میکاتڕۆنیک میکانیک و ئەلیکترۆنیک و کۆمپیوتەر پێکەوە دەبەستێت.',
  'الميكاترونكس تجمع الميكانيك والإلكترونيات والحاسوب.',
  'Mechatronics joins mechanics, electronics and computing.',
  '<p>میکاتڕۆنیک سێ زانست پێکەوە دەبەستێت بۆ دروستکردنی ئامێری زیرەک.</p>',
  '<p>الميكاترونكس تجمع ثلاثة علوم لبناء آلات ذكية.</p>',
  '<p>Mechatronics joins three sciences to build smart machines.</p>',
  'published', 'mechatronics, robotics', NOW()
FROM mv_cnt_categories c WHERE c.slug = 'robotics';
INSERT IGNORE INTO mv_cnt_landing
  (slug, title_ku, title_ar, title_en, blocks_json, is_active)
VALUES ('welcome',
  'بەخێربێن بۆ میکافیژن', 'مرحباً بكم في ميكافيجن', 'Welcome to Mechavision',
  '[{"type":"hero","title_ku":"ئێمە ئامێر دروست دەکەین کە دەبینێت","title_ar":"نبني آلات ترى","title_en":"We build machines that see","text_ku":"میکاتڕۆنیک · ڕۆبۆتیک · بینینی دەستکرد","text_ar":"ميكاترونكس · روبوتات · رؤية ذكية","text_en":"Mechatronics · Robotics · AI Vision","cta_label_ku":"دەستپێبکە","cta_label_ar":"ابدأ","cta_label_en":"Get started","cta_url":"index.php?view=blog"},{"type":"features","title_ku":"خزمەتگوزارییەکان","title_ar":"خدماتنا","title_en":"What we do","items":[{"icon":"◉","title_ku":"بینین","title_ar":"الرؤية","title_en":"Vision","text_ku":"کامێرا و هەستەوەر","text_ar":"كاميرات وحساسات","text_en":"Cameras and sensors"},{"icon":"⬢","title_ku":"بیرکردنەوە","title_ar":"التفكير","title_en":"Think","text_ku":"زیرەکی دەستکرد","text_ar":"ذكاء اصطناعي","text_en":"Artificial intelligence"},{"icon":"➤","title_ku":"کردار","title_ar":"الفعل","title_en":"Act","text_ku":"ڕۆبۆت و ئۆتۆماتیک","text_ar":"روبوتات وأتمتة","text_en":"Robots and automation"}]}]',
  1);
INSERT IGNORE INTO mv_cnt_social (platform, label_ku, label_ar, label_en, url, sort_order) VALUES
  ('website', 'ماڵپەڕی سەرەکی', 'الموقع الرئيسي', 'Main website', '../../index.php', 1),
  ('instagram', 'ئینستاگرام', 'إنستغرام', 'Instagram', 'https://instagram.com/', 2),
  ('youtube', 'یوتیوب', 'يوتيوب', 'YouTube', 'https://youtube.com/', 3),
  ('telegram', 'تێلێگرام', 'تلغرام', 'Telegram', 'https://t.me/', 4);
INSERT IGNORE INTO mv_cnt_redirects (from_path, to_path, code, note) VALUES
  ('/old-blog', '/modules/content/index.php?view=blog', 301, 'Legacy blog path');
INSERT IGNORE INTO mv_cnt_ab_tests (test_key, name, goal, status) VALUES
  ('hero-cta', 'Hero CTA wording', 'CTA click', 'paused');
