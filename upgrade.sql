-- Mechavision UPGRADE — for existing installs. Import in phpMyAdmin. Safe to run once.
-- بۆ دامەزراندنی کۆن: لە phpMyAdmin هاوردەی بکە.
CREATE DATABASE IF NOT EXISTS mechavision CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mechavision;
SET NAMES utf8mb4;

-- Existing-table upgrades (MariaDB / XAMPP)
ALTER TABLE admins ADD COLUMN IF NOT EXISTS role ENUM('owner','editor') NOT NULL DEFAULT 'owner';
ALTER TABLE admins ADD COLUMN IF NOT EXISTS totp_secret VARCHAR(64) NULL;
ALTER TABLE admins ADD COLUMN IF NOT EXISTS totp_enabled TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE services ADD COLUMN IF NOT EXISTS image VARCHAR(255) NOT NULL DEFAULT '';
ALTER TABLE services ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL;
ALTER TABLE projects ADD COLUMN IF NOT EXISTS image VARCHAR(255) NOT NULL DEFAULT '';
ALTER TABLE projects ADD COLUMN IF NOT EXISTS challenge_ku TEXT, ADD COLUMN IF NOT EXISTS challenge_ar TEXT, ADD COLUMN IF NOT EXISTS challenge_en TEXT;
ALTER TABLE projects ADD COLUMN IF NOT EXISTS solution_ku TEXT, ADD COLUMN IF NOT EXISTS solution_ar TEXT, ADD COLUMN IF NOT EXISTS solution_en TEXT;
ALTER TABLE projects ADD COLUMN IF NOT EXISTS result_ku TEXT, ADD COLUMN IF NOT EXISTS result_ar TEXT, ADD COLUMN IF NOT EXISTS result_en TEXT;
ALTER TABLE projects ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL;
ALTER TABLE team ADD COLUMN IF NOT EXISTS image VARCHAR(255) NOT NULL DEFAULT '';
ALTER TABLE team ADD COLUMN IF NOT EXISTS social_url VARCHAR(255) NOT NULL DEFAULT '';
ALTER TABLE team ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL;
ALTER TABLE messages ADD COLUMN IF NOT EXISTS user_id INT UNSIGNED NULL;
ALTER TABLE messages ADD COLUMN IF NOT EXISTS status ENUM('new','reviewing','accepted','in_progress','done','rejected') NOT NULL DEFAULT 'new';
ALTER TABLE messages ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL;
ALTER TABLE messages ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('owner','editor') NOT NULL DEFAULT 'owner',
  totp_secret VARCHAR(64) NULL,
  totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS settings (setting_key VARCHAR(80) PRIMARY KEY, setting_value TEXT NULL) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS custom_fields (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  field_key VARCHAR(120) NOT NULL UNIQUE,
  group_name VARCHAR(80) NOT NULL DEFAULT 'general',
  field_type ENUM('text','textarea','number','color','image','url','boolean','select') NOT NULL DEFAULT 'text',
  label VARCHAR(190) NOT NULL DEFAULT '',
  value_ku TEXT, value_ar TEXT, value_en TEXT,
  options VARCHAR(500) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_system TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, icon VARCHAR(10) NOT NULL DEFAULT '◉',
  title_ku VARCHAR(160) NOT NULL DEFAULT '', title_ar VARCHAR(160) NOT NULL DEFAULT '', title_en VARCHAR(160) NOT NULL DEFAULT '',
  desc_ku TEXT, desc_ar TEXT, desc_en TEXT, image VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS projects (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title_ku VARCHAR(160) NOT NULL DEFAULT '', title_ar VARCHAR(160) NOT NULL DEFAULT '', title_en VARCHAR(160) NOT NULL DEFAULT '',
  desc_ku TEXT, desc_ar TEXT, desc_en TEXT,
  challenge_ku TEXT, challenge_ar TEXT, challenge_en TEXT,
  solution_ku TEXT, solution_ar TEXT, solution_en TEXT,
  result_ku TEXT, result_ar TEXT, result_en TEXT,
  category VARCHAR(80) NOT NULL DEFAULT '', image VARCHAR(255) NOT NULL DEFAULT '',
  status ENUM('live','concept','dev') NOT NULL DEFAULT 'concept',
  sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS team (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL,
  role_ku VARCHAR(120) NOT NULL DEFAULT '', role_ar VARCHAR(120) NOT NULL DEFAULT '', role_en VARCHAR(120) NOT NULL DEFAULT '',
  bio_ku TEXT, bio_ar TEXT, bio_en TEXT, image VARCHAR(255) NOT NULL DEFAULT '', social_url VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL UNIQUE, phone VARCHAR(40) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL, email VARCHAR(160) NOT NULL, phone VARCHAR(40) NOT NULL DEFAULT '',
  project_type VARCHAR(60) NOT NULL DEFAULT 'other', budget VARCHAR(80) NOT NULL DEFAULT '',
  message TEXT NOT NULL, status ENUM('new','reviewing','accepted','in_progress','done','rejected') NOT NULL DEFAULT 'new',
  is_read TINYINT(1) NOT NULL DEFAULT 0, deleted_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS client_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, message_id INT UNSIGNED NOT NULL,
  sender ENUM('client','admin') NOT NULL, body TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_cm_message (message_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(190) NOT NULL UNIQUE,
  title_ku VARCHAR(190) NOT NULL DEFAULT '', title_ar VARCHAR(190) NOT NULL DEFAULT '', title_en VARCHAR(190) NOT NULL DEFAULT '',
  excerpt_ku TEXT, excerpt_ar TEXT, excerpt_en TEXT, body_ku TEXT, body_ar TEXT, body_en TEXT,
  image VARCHAR(255) NOT NULL DEFAULT '', is_published TINYINT(1) NOT NULL DEFAULT 1,
  published_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS subscribers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(160) NOT NULL UNIQUE,
  lang VARCHAR(5) NOT NULL DEFAULT 'ku', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS testimonials (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, company VARCHAR(120) NOT NULL DEFAULT '',
  text_ku TEXT, text_ar TEXT, text_en TEXT, rating TINYINT NOT NULL DEFAULT 5, image VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS partners (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, logo VARCHAR(255) NOT NULL DEFAULT '',
  url VARCHAR(255) NOT NULL DEFAULT '', sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS gallery (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, image VARCHAR(255) NOT NULL DEFAULT '',
  caption_ku VARCHAR(190) NOT NULL DEFAULT '', caption_ar VARCHAR(190) NOT NULL DEFAULT '', caption_en VARCHAR(190) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS jobs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title_ku VARCHAR(190) NOT NULL DEFAULT '', title_ar VARCHAR(190) NOT NULL DEFAULT '', title_en VARCHAR(190) NOT NULL DEFAULT '',
  desc_ku TEXT, desc_ar TEXT, desc_en TEXT, location VARCHAR(120) NOT NULL DEFAULT '', job_type VARCHAR(60) NOT NULL DEFAULT 'Full-time',
  is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS applications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, job_id INT UNSIGNED NULL, name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL, phone VARCHAR(40) NOT NULL DEFAULT '', cover TEXT,
  is_read TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS bookings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(160) NOT NULL,
  phone VARCHAR(40) NOT NULL DEFAULT '', book_date DATE NOT NULL, book_time VARCHAR(10) NOT NULL,
  topic VARCHAR(190) NOT NULL DEFAULT '', status ENUM('new','confirmed','done','cancelled') NOT NULL DEFAULT 'new',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title_ku VARCHAR(190) NOT NULL DEFAULT '', title_ar VARCHAR(190) NOT NULL DEFAULT '', title_en VARCHAR(190) NOT NULL DEFAULT '',
  desc_ku TEXT, desc_ar TEXT, desc_en TEXT, event_date DATETIME NULL, location VARCHAR(190) NOT NULL DEFAULT '',
  seats INT NOT NULL DEFAULT 30, image VARCHAR(255) NOT NULL DEFAULT '', is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS event_registrations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, event_id INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL, phone VARCHAR(40) NOT NULL DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS courses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title_ku VARCHAR(190) NOT NULL DEFAULT '', title_ar VARCHAR(190) NOT NULL DEFAULT '', title_en VARCHAR(190) NOT NULL DEFAULT '',
  desc_ku TEXT, desc_ar TEXT, desc_en TEXT, lessons INT NOT NULL DEFAULT 0, price VARCHAR(60) NOT NULL DEFAULT '',
  image VARCHAR(255) NOT NULL DEFAULT '', is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS enrollments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, course_id INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL, phone VARCHAR(40) NOT NULL DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS resources (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title_ku VARCHAR(190) NOT NULL DEFAULT '', title_ar VARCHAR(190) NOT NULL DEFAULT '', title_en VARCHAR(190) NOT NULL DEFAULT '',
  desc_ku TEXT, desc_ar TEXT, desc_en TEXT, file_url VARCHAR(500) NOT NULL DEFAULT '', kind VARCHAR(60) NOT NULL DEFAULT 'PDF',
  is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS awards (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title_ku VARCHAR(190) NOT NULL DEFAULT '', title_ar VARCHAR(190) NOT NULL DEFAULT '', title_en VARCHAR(190) NOT NULL DEFAULT '',
  desc_ku TEXT, desc_ar TEXT, desc_en TEXT, year VARCHAR(10) NOT NULL DEFAULT '', image VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS pricing_plans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name_ku VARCHAR(120) NOT NULL DEFAULT '', name_ar VARCHAR(120) NOT NULL DEFAULT '', name_en VARCHAR(120) NOT NULL DEFAULT '',
  price VARCHAR(60) NOT NULL DEFAULT '', features_ku TEXT, features_ar TEXT, features_en TEXT,
  is_popular TINYINT(1) NOT NULL DEFAULT 0, sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS coupons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(60) NOT NULL UNIQUE,
  percent INT NOT NULL DEFAULT 10, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS referrals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(160) NOT NULL DEFAULT '',
  friend_name VARCHAR(120) NOT NULL, friend_contact VARCHAR(190) NOT NULL, note TEXT,
  is_read TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS survey_responses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, q1 VARCHAR(190) NOT NULL DEFAULT '', q2 VARCHAR(190) NOT NULL DEFAULT '',
  rating TINYINT NOT NULL DEFAULT 5, comment TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS kb_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name_ku VARCHAR(120) NOT NULL DEFAULT '', name_ar VARCHAR(120) NOT NULL DEFAULT '', name_en VARCHAR(120) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS kb_articles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, category_id INT UNSIGNED NULL,
  title_ku VARCHAR(190) NOT NULL DEFAULT '', title_ar VARCHAR(190) NOT NULL DEFAULT '', title_en VARCHAR(190) NOT NULL DEFAULT '',
  body_ku TEXT, body_ar TEXT, body_en TEXT, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS contract_templates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL,
  body_ku TEXT, body_ar TEXT, body_en TEXT, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS invoices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(40) NOT NULL UNIQUE,
  kind ENUM('invoice','quotation') NOT NULL DEFAULT 'invoice', client_name VARCHAR(160) NOT NULL,
  client_email VARCHAR(160) NOT NULL DEFAULT '', items TEXT NOT NULL, subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount_percent INT NOT NULL DEFAULT 0, total DECIMAL(12,2) NOT NULL DEFAULT 0, currency VARCHAR(10) NOT NULL DEFAULT 'USD',
  status ENUM('draft','sent','paid','cancelled') NOT NULL DEFAULT 'draft', notes TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS page_views (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, path VARCHAR(190) NOT NULL, lang VARCHAR(5) NOT NULL DEFAULT 'ku',
  referrer VARCHAR(190) NOT NULL DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_pv_date (created_at)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS activity_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, admin_id INT UNSIGNED NULL, admin_name VARCHAR(60) NOT NULL DEFAULT '',
  action VARCHAR(120) NOT NULL, details VARCHAR(500) NOT NULL DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS redirects (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, from_path VARCHAR(255) NOT NULL UNIQUE, to_path VARCHAR(500) NOT NULL,
  code INT NOT NULL DEFAULT 302, is_active TINYINT(1) NOT NULL DEFAULT 1, deleted_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS ip_blocklist (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(64) NOT NULL UNIQUE, reason VARCHAR(190) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, scope VARCHAR(30) NOT NULL, identity VARCHAR(160) NOT NULL,
  ip VARCHAR(64) NOT NULL DEFAULT '', success TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS webhook_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, event VARCHAR(80) NOT NULL, url VARCHAR(500) NOT NULL,
  payload TEXT, status_code INT NOT NULL DEFAULT 0, response VARCHAR(500) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Admin: admin / Mechavision@2026 — CHANGE after first login!
INSERT INTO admins (username, password_hash, role) VALUES
('admin', '$2y$10$ukXv3Z2tBmlhK5ftn8Cu4OBMlulhXEfa18s7NHriylRFTaosjoMqy', 'owner')
ON DUPLICATE KEY UPDATE username = username;
INSERT INTO settings (setting_key, setting_value) VALUES
('site_name','Mechavision'),('slogan','We build machines that see'),('email',''),('phone',''),('city','Kurdistan'),
('stat_projects','12'),('stat_clients','8'),('maintenance_mode','0'),('whatsapp',''),
('social_github',''),('social_instagram',''),('social_linkedin',''),('social_youtube',''),('social_telegram',''),
('api_key',''),('webhook_url',''),('menu_extra',''),('footer_note','')
ON DUPLICATE KEY UPDATE setting_key = setting_key;
INSERT IGNORE INTO posts (slug,title_ku,title_ar,title_en,excerpt_ku,excerpt_ar,excerpt_en,body_ku,body_ar,body_en) VALUES
('welcome-to-mechavision','بەخێربێن بۆ Mechavision','أهلاً بكم في Mechavision','Welcome to Mechavision',
 'چاوەکە کرایەوە — ئێمە ئامێر دروست دەکەین کە دەبینن.','فُتحت العين — نصنع آلاتٍ ترى.','The eye is open — we build machines that see.',
 'ئەمە یەکەم پۆستی ئێمەیە. Mechavision تیمێکی میکاترۆنیکس و ڕۆبۆتیکە؛ سیستەمی بینین، ئۆتۆمەیشن و ئامێری زیرەک دروست دەکەین. لەم بلۆگەدا چیرۆکی پڕۆژەکانمان بڵاو دەکەینەوە.',
 'هذا أول منشور لنا. Mechavision فريق ميكاترونيكس وروبوتات؛ نبني أنظمة رؤية وأتمتة وآلات ذكية. هنا ننشر قصص مشاريعنا.',
 'This is our first post. Mechavision is a mechatronics and robotics team; we build vision systems, automation and smart machines. Here we publish the stories behind our projects.'),
('lens-shidat-ai','LENS — Shidat AI: چاوێک لە گیرفانتدا','LENS — Shidat AI: عين في جيبك','LENS / Shidat AI: an eye in your pocket',
 'پڕۆژە سەرەکییەکەمان کامێرای زیندوو دەکاتە یاریدەدەرێکی زیرەک.','مشروعنا الرئيسي يحوّل الكاميرا الحية إلى مساعد ذكي.','Our flagship turns a live camera into a smart assistant.',
 'LENS کامێرای مۆبایلەکەت دەکاتە چاوێکی زیرەک: شت و شوێن دەناسێتەوە، دەخوێنێتەوە و وەڵام دەداتەوە. ئێستا لە گەشەپێداندایە.',
 'LENS يحوّل كاميرا هاتفك إلى عين ذكية: يتعرف على الأشياء والأماكن ويقرأ ويجيب. قيد التطوير الآن.',
 'LENS turns your phone camera into a smart eye: it recognises objects and places, reads, and answers. Now in development.'),
('see-think-act','ببینە، بیربکەرەوە، کاربکە','انظر، فكّر، اعمل','See, Think, Act',
 'ڕێبازەکەمان لە سێ وشەدا.','منهجنا في ثلاث كلمات.','Our process in three words.',
 'هەر پڕۆژەیەک بە بینین دەست پێدەکات: کامێرا و هەستەوەر جیهان دەخوێننەوە، زیرەکی دەستکرد بڕیار دەدات، ئامێرەکە کار دەکات.',
 'كل مشروع يبدأ بالرؤية: الكاميرات والحساسات تقرأ العالم، الذكاء الاصطناعي يقرر، والآلة تعمل.',
 'Every project starts with seeing: cameras and sensors read the world, AI decides, and the machine acts.');
INSERT IGNORE INTO testimonials (name,company,text_ku,text_ar,text_en,rating,sort_order) VALUES
('Workshop Owner','Erbil','تیمەکە خێرا و ورد بوون — سیستەمەکە لە یەکەم ڕۆژەوە کاری کرد.','كان الفريق سريعاً ودقيقاً — عمل النظام من أول يوم.','The team was fast and precise — the system worked from day one.',5,1),
('Factory Manager','Sulaymaniyah','هەڵەکانمان زۆر کەم بوونەوە دوای سیستەمی بینینەکە.','قلّت أخطاؤنا كثيراً بعد نظام الرؤية.','Our defects dropped sharply after the vision system.',5,2),
('University Lecturer','Soran','ئەندازیارانی گەنج بە بیرۆکەی گەورە و کاری جدی.','مهندسون شباب بأفكار كبيرة وعمل جدي.','Young engineers with big ideas and serious work.',5,3);
INSERT IGNORE INTO partners (name,sort_order) VALUES ('Mechavision Lab',1),('Soran University',2),('Kurdistan Tech',3);
INSERT IGNORE INTO pricing_plans (name_ku,name_ar,name_en,price,features_ku,features_ar,features_en,is_popular,sort_order) VALUES
('دەستپێک','البداية','Starter','$499+','ڕاوێژی خۆڕایی|نموونەی یەکەم|پشتگیری 1 مانگ','استشارة مجانية|نموذج أولي|دعم شهر','Free consultation|First prototype|1 month support',0,1),
('پرۆفیشناڵ','احترافي','Professional','$1,499+','هەموو دەستپێک|سیستەمی بینینی تەواو|ڕاهێنانی تیم|پشتگیری 6 مانگ','كل البداية|نظام رؤية كامل|تدريب الفريق|دعم 6 أشهر','Everything in Starter|Full vision system|Team training|6 months support',1,2),
('کۆمپانیا','الشركات','Enterprise','Custom','هەموو پرۆفیشناڵ|ئۆتۆمەیشنی تەواو|پشتگیری 12 مانگ|پێشینەی خێرا','كل الاحترافي|أتمتة كاملة|دعم 12 شهراً|أولوية سريعة','Everything in Professional|Full automation|12 months support|Priority support',0,3);
INSERT IGNORE INTO coupons (code,percent) VALUES ('MECHA10',10),('VISION20',20);
INSERT IGNORE INTO kb_categories (name_ku,name_ar,name_en,sort_order) VALUES ('دەستپێکردن','البدء','Getting started',1),('نرخ و پارەدان','الأسعار والدفع','Pricing & payment',2),('پشتگیری','الدعم','Support',3);
INSERT IGNORE INTO kb_articles (category_id,title_ku,title_ar,title_en,body_ku,body_ar,body_en) VALUES
(1,'چۆن پڕۆژەیەک دەست پێبکەم؟','كيف أبدأ مشروعاً؟','How do I start a project?','فۆڕمی داواکاری پڕۆژە پڕ بکەرەوە یان کۆبوونەوە حیجز بکە. لە ماوەیەکی کورتدا وەڵامت دەدەینەوە و پلانەکە پێکەوە دادەنێین.','املأ نموذج طلب المشروع أو احجز اجتماعاً. نرد قريباً ونضع الخطة معاً.','Fill the project-request form or book a meeting. We reply soon and plan together.'),
(2,'نرخەکان چۆن دیاری دەکرێن؟','كيف تُحدد الأسعار؟','How is pricing decided?','بەپێی جۆر و ئاڵۆزی پڕۆژەکە. حیسابکەری نرخەکەمان خەمڵاندنێکی خێرات پێ دەدات.','حسب نوع المشروع وتعقيده. حاسبة السعر تعطيك تقديراً سريعاً.','By project type and complexity. Our estimator gives a quick range.'),
(3,'پشتگیری چەندە؟','ما مدة الدعم؟','How long is support?','بەپێی پلانەکەت: لە 1 تا 12 مانگ.','حسب خطتك: من شهر إلى 12 شهراً.','Depending on your plan: 1 to 12 months.');
INSERT IGNORE INTO events (title_ku,title_ar,title_en,desc_ku,desc_ar,desc_en,event_date,location,seats) VALUES
('وۆرکشۆپی بینینی دەستکرد','ورشة الرؤية الاصطناعية','AI Vision Workshop','دەستت بە کامێرا و زیرەکی دەستکرد بگەیەنە لە یەک ڕۆژدا.','جرّب الكاميرات والذكاء الاصطناعي في يوم واحد.','Hands-on cameras and AI in one day.',DATE_ADD(NOW(),INTERVAL 14 DAY),'Erbil',30);
INSERT IGNORE INTO courses (title_ku,title_ar,title_en,desc_ku,desc_ar,desc_en,lessons,price) VALUES
('بنەماکانی بینینی کۆمپیوتەر','أساسيات الرؤية الحاسوبية','Computer Vision Basics','لە سفرەوە تا یەکەم سیستەمی ناسینەوەت.','من الصفر إلى أول نظام تعرف لديك.','From zero to your first recognition system.',12,'$79');
INSERT IGNORE INTO jobs (title_ku,title_ar,title_en,desc_ku,desc_ar,desc_en,location,job_type) VALUES
('ئەندازیاری بینینی دەستکرد','مهندس رؤية اصطناعية','AI Vision Engineer','لەگەڵمان سیستەمی بینین دروست بکە بۆ کارگە و ئامێرە زیرەکەکان.','ابنِ معنا أنظمة رؤية للمصانع والآلات الذكية.','Build vision systems with us for factories and smart machines.','Erbil / Hybrid','Full-time');
INSERT IGNORE INTO resources (title_ku,title_ar,title_en,desc_ku,desc_ar,desc_en,file_url,kind) VALUES
('پەڕەی ناساندنی Mechavision','ورقة تعريف Mechavision','Mechavision one-pager','پوختەی براند و خزمەتگوزارییەکان لە یەک پەڕەدا.','ملخص العلامة والخدمات في صفحة واحدة.','Brand and services summary on one page.','press.php','Page');
INSERT IGNORE INTO awards (title_ku,title_ar,title_en,desc_ku,desc_ar,desc_en,year,sort_order) VALUES
('بیرۆکەی داهێنەرانە','فكرة مبتكرة','Innovative Idea','بۆ بیرۆکەی چاوی زیندوو لە ئامێرە زیرەکەکاندا.','لفكرة العين الحية في الآلات الذكية.','For the living-eye concept in smart machines.','2026',1);
INSERT IGNORE INTO contract_templates (name,body_ku,body_ar,body_en) VALUES
('گرێبەستی خزمەتگوزاری','ئەم گرێبەستە لە نێوان Mechavision و کڕیاردا...','هذا العقد بين Mechavision والعميل...','This agreement is between Mechavision and the client...');

INSERT IGNORE INTO team (name, role_ku, role_ar, role_en, bio_ku, bio_ar, bio_en, sort_order) VALUES
('Suhaib Kh Shakir', 'خاوەن و سەرکردەی تیم', 'المالك وقائد الفريق', 'Owner / Leader',
 'ئەندازیاری میکاترۆنیکس، دامەزرێنەری Mechavision. بیرۆکەکە دەکاتە ئامێرێک کە دەبینێت.',
 'مهندس ميكاترونيكس، مؤسس Mechavision. يحوّل الفكرة إلى آلة ترى.',
 'Mechatronics engineer, founder of Mechavision. Turns the idea into a machine that sees.', 1),
('Osman E Taha', 'ئەندامی تیم', 'عضو الفريق', 'Team member', '', '', '', 2),
('Ariva W Osman', 'ئەندامی تیم', 'عضو الفريق', 'Team member', '', '', '', 3),
('Ruzha A Nuradin', 'ئەندامی تیم', 'عضو الفريق', 'Team member', '', '', '', 4);

INSERT IGNORE INTO services (icon, title_ku, title_ar, title_en, desc_ku, desc_ar, desc_en, sort_order) VALUES
('◉', 'سیستەمی بینینی دەستکرد', 'أنظمة الرؤية الاصطناعية', 'AI Vision Systems',
 'کامێرا و زیرەکی دەستکرد بۆ ناسینەوەی شت، کەس و هەڵە لە هێڵی بەرهەمهێناندا.',
 'كاميرات وذكاء اصطناعي للتعرف على الأشياء والأشخاص والأخطاء في خط الإنتاج.',
 'Cameras and AI that recognise objects, people and defects on the production line.', 1),
('⚙', 'ئۆتۆمەیشن و کۆنترۆڵ', 'الأتمتة والتحكم', 'Automation & Control',
 'کۆنترۆڵی ئامێر، هەستەوەر و مۆتۆر بە سیستەمێکی زیرەک و سەلامەت.',
 'التحكم بالآلات والحساسات والمحركات بأنظمة ذكية وآمنة.',
 'Machine, sensor and motor control with smart, safe systems.', 2),
('⬡', 'ڕۆبۆتیک', 'الروبوتات', 'Robotics',
 'قۆڵی ڕۆبۆت و ئامێری جووڵاو بۆ کارە دووبارە و مەترسیدارەکان.',
 'أذرع روبوتية وآلات متحركة للأعمال المتكررة والخطرة.',
 'Robot arms and moving machines for repetitive and dangerous work.', 3),
('▦', 'نەرمەکاڵا و داشبۆرد', 'البرمجيات ولوحات التحكم', 'Software & Dashboards',
 'وێب و ئەپ بۆ چاودێریکردن و بەڕێوەبردنی سیستەمەکانت لە یەک شوێنەوە.',
 'ويب وتطبيقات لمراقبة أنظمتك وإدارتها من مكان واحد.',
 'Web and apps to monitor and manage your systems from one place.', 4);

INSERT IGNORE INTO projects (title_ku, title_ar, title_en, desc_ku, desc_ar, desc_en, category, status, sort_order) VALUES
('LENS — Shidat AI', 'LENS — Shidat AI', 'LENS / Shidat AI',
 'ئەپی زیرەکی بینین: کامێرای زیندوو شت و شوێن دەناسێتەوە و وەڵام دەداتەوە. پڕۆژەی سەرەکی Mechavision.',
 'تطبيق ذكاء بصري: كاميرا حية تتعرف على الأشياء والأماكن وتجيب. المشروع الرئيسي لـ Mechavision.',
 'An AI vision app: a live camera recognises objects and places and answers. The flagship Mechavision project.',
 'AI Vision', 'dev', 1),
('درۆنی پشکنین', 'طائرة فحص', 'Inspection Drone',
 'درۆنێک بە چاوی زیرەک بۆ پشکنینی بینا و شوێنە بەرزەکان.',
 'طائرة بعين ذكية لفحص المباني والأماكن العالية.',
 'A drone with a smart eye for inspecting buildings and high places.',
 'Robotics', 'concept', 2),
('کارگەی زیرەک', 'المصنع الذكي', 'Smart Factory',
 'هێڵێکی بەرهەمهێنان کە هەڵەکان بە چاو دەبینێت پێش ئەوەی ببنە زیان.',
 'خط إنتاج يرى الأخطاء بعينه قبل أن تصبح خسارة.',
 'A production line that sees defects before they become losses.',
 'Automation', 'concept', 3),
('یاریدەدەری وەرشە', 'مساعد الورشة', 'Workshop Assistant',
 'یاریدەدەرێکی زیرەک بۆ وەرشە: ئامراز دەناسێتەوە و یارمەتی ئەندازیار دەدات.',
 'مساعد ذكي للورشة: يتعرف على الأدوات ويساعد المهندس.',
 'A smart workshop assistant: recognises tools and helps the engineer.',
 'AI Vision', 'concept', 4);

INSERT IGNORE INTO custom_fields (field_key,group_name,field_type,label,value_ku,value_ar,value_en,sort_order,is_system) VALUES
('site_name','brand','text','Site name','Mechavision','Mechavision','Mechavision',0,1),
('slogan','brand','text','Slogan','ئێمە ئامێر دروست دەکەین کە دەبینن','نصنع آلاتٍ ترى','We build machines that see',1,1),
('logo','brand','image','Logo','','','assets/img/logo.webp',2,1),
('favicon','brand','image','Favicon','','','assets/img/logo.webp',3,1),
('accent_color','design','color','Accent color','','','#e8102e',4,1),
('accent_color_2','design','color','Accent color 2','','','#ff2b47',5,1),
('gold_color','design','color','Gold accent','','','#c9a227',6,1),
('bg_color','design','color','Background','','','#050506',7,1),
('announcement_on','announcement','boolean','Announcement bar on/off','','','0',8,1),
('announcement_text','announcement','text','Announcement text','بەخێربێن بۆ Mechavision ◉','أهلاً بكم في Mechavision ◉','Welcome to Mechavision ◉',9,1),
('announcement_url','announcement','url','Announcement link','','','#contact',10,1),
('hero_kicker','hero','text','hero_kicker','میکاترۆنیکس · ڕۆبۆتیک · بینینی دەستکرد','ميكاترونيكس · روبوتات · رؤية اصطناعية','Mechatronics · Robotics · AI Vision',11,1),
('hero_title','hero','text','hero_title','ئێمە ئامێر دروست دەکەین کە دەبینن','نصنع آلاتٍ ترى','We build machines that see',12,1),
('hero_sub','hero','textarea','hero_sub','Mechavision تیمێکی میکاترۆنیکس و ڕۆبۆتیکە — سیستەمی بینین، ئۆتۆمەیشن و ئامێری زیرەک دروست دەکەین کە جیهان دەبینن، تێدەگەن و کار دەکەن.','Mechavision فريق ميكاترونيكس وروبوتات — نبني أنظمة رؤية وأتمتة وآلات ذكية ترى العالم وتفهمه وتعمل.','Mechavision is a mechatronics and robotics team — we build vision systems, automation and smart machines that see the world, understand it, and act.',13,1),
('hero_cta1','hero','text','hero_cta1','پڕۆژەکەت دەست پێبکە','ابدأ مشروعك','Start your project',14,1),
('hero_cta2','hero','text','hero_cta2','پڕۆژەکانمان ببینە','شاهد مشاريعنا','See our projects',15,1),
('hero_eye_hint','hero','text','hero_eye_hint','چاوەکە بەدوای ماوسەکەتدا دەڕوات','العين تتبع مؤشرك','The eye follows your cursor',16,1),
('about_title','about','text','about_title','دەربارەی Mechavision','عن Mechavision','About Mechavision',17,1),
('about_text','about','textarea','about_text','ئێمە تیمێکی چوار کەسین لە ئەندازیارانی میکاترۆنیکس. باوەڕمان وایە ئامێری داهاتوو تەنها کار ناکات — دەبینێت. لە بینینی کۆمپیوتەرەوە تا ڕۆبۆتیک و ئۆتۆمەیشن، هەر پڕۆژەیەک بە چاوێکی زیندوو دەست پێدەکات: ببینە، بیربکەرەوە، کاربکە.','نحن فريق من أربعة مهندسي ميكاترونيكس. نؤمن أن آلة المستقبل لا تعمل فقط — بل ترى. من الرؤية الحاسوبية إلى الروبوتات والأتمتة، كل مشروع يبدأ بعين حية: انظر، فكّر، اعمل.','We are a team of four mechatronics engineers. We believe the machine of the future does not only work — it sees. From computer vision to robotics and automation, every project begins with a living eye: See, Think, Act.',18,1),
('stats_projects_label','stats','text','stats_projects label','پڕۆژە','مشروع','Projects',19,1),
('stats_team_label','stats','text','stats_team label','ئەندامی تیم','عضو في الفريق','Team members',20,1),
('stats_services_label','stats','text','stats_services label','خزمەتگوزاری','خدمة','Services',21,1),
('stats_languages_label','stats','text','stats_languages label','زمان','لغات','Languages',22,1),
('stat_projects_num','stats','number','Projects number','','','12',23,1),
('stat_clients_num','stats','number','Clients number','','','8',24,1),
('stat_years_num','stats','number','Years number','','','3',25,1),
('services_title','sections','text','services_title','خزمەتگوزارییەکانمان','خدماتنا','Our services',26,1),
('services_sub','sections','text','services_sub','ئەوەی بۆ کڕیارەکانمان دروست دەکەین','ما نبنيه لعملائنا','What we build for our clients',27,1),
('projects_title','sections','text','projects_title','پڕۆژەکانمان','مشاريعنا','Our projects',28,1),
('projects_sub','sections','text','projects_sub','کارەکانمان و بیرۆکەکانمان','أعمالنا وأفكارنا','Our work and our ideas',29,1),
('process_title','sections','text','process_title','ڕێبازەکەمان','منهجنا','Our process',30,1),
('team_title','sections','text','team_title','تیمەکەمان','فريقنا','Our team',31,1),
('team_sub','sections','text','team_sub','چوار کەس، یەک چاو، یەک ئامانج','أربعة أشخاص، عين واحدة، هدف واحد','Four people, one eye, one goal',32,1),
('faq_title','sections','text','faq_title','پرسیارە باوەکان','الأسئلة الشائعة','Frequently asked questions',33,1),
('contact_title','sections','text','contact_title','پڕۆژەکەتمان پێ بڵێ','أخبرنا عن مشروعك','Tell us about your project',34,1),
('contact_sub','sections','text','contact_sub','بیرۆکەکەت بنووسە، ئێمە دەیکەینە ئامێرێک کە دەبینێت','اكتب فكرتك، ونحن نحوّلها إلى آلة ترى','Write your idea — we turn it into a machine that sees',35,1),
('blog_title','sections','text','blog_title','هەواڵ و بیرۆکەکان','الأخبار والرؤى','News & insights',36,1),
('blog_sub','sections','text','blog_sub','چیرۆک لە تاقیگەکانەوە','قصص من المختبر','Stories from the lab',37,1),
('testimonials_title','sections','text','testimonials_title','خەڵک چی دەڵێن','ماذا يقول الناس','What people say',38,1),
('partners_title','sections','text','partners_title','هاوبەش و کڕیارەکان','الشركاء والعملاء','Partners & clients',39,1),
('gallery_title','sections','text','gallery_title','گەلەری','المعرض','Gallery',40,1),
('roadmap_title','sections','text','roadmap_title','نەخشەڕێگا','خارطة الطريق','Roadmap',41,1),
('awards_title','sections','text','awards_title','خەڵات و بڕوانامەکان','الجوائز والشهادات','Awards & certifications',42,1),
('vision_demo_title','sections','text','vision_demo_title','دیمۆی بینینی زیندوو','عرض الرؤية المباشر','Live vision demo',43,1),
('vision_demo_sub','sections','text','vision_demo_sub','دیمۆیەکی براوزەر کە ئامێر چۆن دەبینێت — هێڵ، ناو، شوێنکەوتن.','عرض في المتصفح لكيف ترى الآلة — حدود وتسميات وتتبع.','A browser demo of how a machine sees — outlines, labels, tracking.',44,1),
('estimator_title','sections','text','estimator_title','حیسابکەری نرخی پڕۆژە','حاسبة سعر المشروع','Project price estimator',45,1),
('estimator_sub','sections','text','estimator_sub','هەڵبژاردنەکان دیاری بکە — دەستبەجێ نرخێکی نزیک وەربگرە.','اختر الخيارات واحصل على تقدير فوري.','Pick options — get an instant estimate.',46,1),
('booking_title','sections','text','booking_title','کۆبوونەوە حیجز بکە','احجز اجتماعاً','Book a meeting',47,1),
('booking_sub','sections','text','booking_sub','بەروار و کات هەڵبژێرە — بە ئیمەیڵ پشتڕاستی دەکەینەوە.','اختر التاريخ والوقت — نؤكد بالبريد.','Pick a date and time — we confirm by email.',48,1),
('newsletter_title','sections','text','newsletter_title','ببە بە بەشداربووی نامەی Mechavision','اشترك في رسالة Mechavision','Join the Mechavision letter',49,1),
('newsletter_sub','sections','text','newsletter_sub','یەک ئیمەیڵ کاتێک شتێکی نوێ دەردەکەین. سپام نییە.','رسالة واحدة عند إطلاق شيء جديد. بلا إزعاج.','One email when we ship something new. No spam.',50,1),
('pricing_title','sections','text','pricing_title','پاکێجی خزمەتگوزارییەکان','باقات الخدمات','Service packages',51,1),
('pricing_sub','sections','text','pricing_sub','پلانی ڕوون، ئەندازیاری جدی','خطط واضحة وهندسة جدية','Clear plans, serious engineering',52,1),
('events_title','sections','text','events_title','ڕووداو و وۆرکشۆپەکان','الفعاليات وورش العمل','Events & workshops',53,1),
('events_sub','sections','text','events_sub','چاوەکە لە نزیکەوە ببینە','قابل العين عن قرب','Meet the eye in person',54,1),
('courses_title','sections','text','courses_title','ڕاهێنان و کۆرسەکان','التدريب والدورات','Training & courses',55,1),
('courses_sub','sections','text','courses_sub','فێربە ئامێر دروست بکەیت کە دەبینن','تعلّم بناء آلات ترى','Learn to build machines that see',56,1),
('careers_title','sections','text','careers_title','لەگەڵمان کار بکە','اعمل معنا','Work with us',57,1),
('careers_sub','sections','text','careers_sub','شوێنە کراوەکان لە Mechavision','الوظائف المفتوحة في Mechavision','Open positions at Mechavision',58,1),
('resources_title','sections','text','resources_title','داگرتن و سەرچاوەکان','التنزيلات والمصادر','Downloads & resources',59,1),
('resources_sub','sections','text','resources_sub','ڕێنمایی، پەڕە و میدیا','أدلة وملفات ووسائط','Guides, sheets and media',60,1),
('kb_title','sections','text','kb_title','بنکەی زانین','قاعدة المعرفة','Knowledge base',61,1),
('kb_sub','sections','text','kb_sub','وەڵام، ڕێنمایی و چۆنیەتی','إجابات وأدلة وشروحات','Answers, guides and how-tos',62,1),
('referral_title','sections','text','referral_title','هاوڕێیەک بناسێنە','عرّف صديقاً','Refer a friend',63,1),
('referral_sub','sections','text','referral_sub','کەسێک دەناسیت پێویستی بە ئامێرێکە کە دەبینێت؟','تعرف من يحتاج آلة ترى؟','Know someone who needs a machine that sees?',64,1),
('survey_title','sections','text','survey_title','ڕاپرسی خێرا','استبيان سريع','Quick survey',65,1),
('survey_sub','sections','text','survey_sub','30 چرکە — یارمەتیمان بدە باشتر بین','30 ثانية — ساعدنا نتحسن','30 seconds — help us improve',66,1),
('process_1_t','process','text','Process 1 title','ببینە','انظر','See',67,1),
('process_1_d','process','textarea','Process 1 text','کامێرا و هەستەوەرەکان جیهانەکە دەخوێننەوە — شت، شوێن، جووڵە.','الكاميرات والحساسات تقرأ العالم — الأشياء والمواقع والحركة.','Cameras and sensors read the world — objects, places, motion.',68,1),
('faq_1_q','faq','text','FAQ 1 question','چ جۆرە پڕۆژەیەک وەردەگرن؟','ما أنواع المشاريع التي تقبلونها؟','What kinds of projects do you take?',69,1),
('faq_1_a','faq','textarea','FAQ 1 answer','سیستەمی بینینی کۆمپیوتەر، ئۆتۆمەیشنی کارگە و ئۆفیس، ڕۆبۆتیک، و ئامێری زیرەکی تایبەت بۆ پێویستییەکەت.','أنظمة الرؤية الحاسوبية، أتمتة المصانع والمكاتب، الروبوتات، والآلات الذكية المصممة حسب حاجتك.','Computer-vision systems, factory and office automation, robotics, and smart machines built for your exact need.',70,1),
('process_2_t','process','text','Process 2 title','بیربکەرەوە','فكّر','Think',71,1),
('process_2_d','process','textarea','Process 2 text','زیرەکی دەستکرد ئەوەی بینراوە تێدەگات و بڕیار دەدات.','الذكاء الاصطناعي يفهم ما رُئي ويتخذ القرار.','Artificial intelligence understands what was seen and decides.',72,1),
('faq_2_q','faq','text','FAQ 2 question','چۆن دەست پێبکەم؟','كيف أبدأ؟','How do I start?',73,1),
('faq_2_a','faq','textarea','FAQ 2 answer','فۆڕمی داواکاری پڕۆژە پڕ بکەرەوە لە خوارەوە — لە ماوەیەکی کورتدا وەڵامت دەدەینەوە و پێکەوە پلانەکە دادەنێین.','املأ نموذج طلب المشروع في الأسفل — سنرد عليك قريباً ونضع الخطة معاً.','Fill in the project-request form below — we reply soon and plan it together with you.',74,1),
('process_3_t','process','text','Process 3 title','کاربکە','اعمل','Act',75,1),
('process_3_d','process','textarea','Process 3 text','مۆتۆر و ئامێرەکان بڕیارەکە دەکەنە کردارێکی ڕاستەقینە.','المحركات والآلات تحوّل القرار إلى فعل حقيقي.','Motors and machines turn the decision into real action.',76,1),
('faq_3_q','faq','text','FAQ 3 question','پڕۆژەکەم لە کوێیە لە کاتی دروستکردندا؟','كيف أتابع مشروعي أثناء التنفيذ؟','How do I follow my project while you build it?',77,1),
('faq_3_a','faq','textarea','FAQ 3 answer','لە هەر هەنگاوێکدا ئاگادارت دەکەینەوە: دیزاین، نموونەی یەکەم، تاقیکردنەوە و ڕادەستکردن.','نطلعك على كل خطوة: التصميم، النموذج الأولي، الاختبار والتسليم.','We update you at every step: design, first prototype, testing and delivery.',78,1),
('contact_email','contact','text','Contact email','','','',79,1),
('contact_phone','contact','text','Contact phone','','','',80,1),
('contact_city','contact','text','City','کوردستان','كردستان','Kurdistan',81,1),
('whatsapp_number','contact','text','WhatsApp number (9647xxxxxxxx)','','','',82,1),
('social_github','social','url','Social github','','','',83,1),
('social_instagram','social','url','Social instagram','','','',84,1),
('social_linkedin','social','url','Social linkedin','','','',85,1),
('social_youtube','social','url','Social youtube','','','',86,1),
('social_telegram','social','url','Social telegram','','','',87,1),
('footer_text','footer','textarea','Footer text','Mechavision — ئێمە ئامێر دروست دەکەین کە دەبینن.','Mechavision — نصنع آلاتٍ ترى.','Mechavision — We build machines that see.',88,1),
('footer_rights','footer','text','Footer rights','هەموو مافەکان پارێزراون','جميع الحقوق محفوظة','All rights reserved',89,1),
('footer_col2_title','footer','text','Footer column 2 title','بەشەکان','الأقسام','Sections',90,1),
('footer_col3_title','footer','text','Footer column 3 title','پەیوەندی','تواصل','Contact',91,1),
('seo_title','seo','text','SEO title','Mechavision — ئێمە ئامێر دروست دەکەین کە دەبینن','Mechavision — نصنع آلاتٍ ترى','Mechavision — We build machines that see',92,1),
('seo_description','seo','textarea','SEO description','Mechavision تیمێکی میکاترۆنیکس و ڕۆبۆتیکە — سیستەمی بینین، ئۆتۆمەیشن و ئامێری زیرەک دروست دەکەین کە جیهان دەبینن، تێدەگەن و کار دەکەن.','Mechavision فريق ميكاترونيكس وروبوتات — نبني أنظمة رؤية وأتمتة وآلات ذكية ترى العالم وتفهمه وتعمل.','Mechavision is a mechatronics and robotics team — we build vision systems, automation and smart machines that see the world, understand it, and act.',93,1),
('seo_keywords','seo','text','SEO keywords','','','mechatronics, robotics, AI vision, Kurdistan, Mechavision',94,1),
('og_image','seo','image','OpenGraph image','','','assets/img/logo.webp',95,1),
('section_hero_visible','section_visibility','boolean','Show section: hero','','','1',96,1),
('section_hero_order','section_order','number','Order: hero','','','10',97,1),
('section_marquee_visible','section_visibility','boolean','Show section: marquee','','','1',98,1),
('section_marquee_order','section_order','number','Order: marquee','','','20',99,1),
('section_about_visible','section_visibility','boolean','Show section: about','','','1',100,1),
('section_about_order','section_order','number','Order: about','','','30',101,1),
('section_services_visible','section_visibility','boolean','Show section: services','','','1',102,1),
('section_services_order','section_order','number','Order: services','','','40',103,1),
('section_vision_visible','section_visibility','boolean','Show section: vision','','','1',104,1),
('section_vision_order','section_order','number','Order: vision','','','50',105,1),
('section_projects_visible','section_visibility','boolean','Show section: projects','','','1',106,1),
('section_projects_order','section_order','number','Order: projects','','','60',107,1),
('section_process_visible','section_visibility','boolean','Show section: process','','','1',108,1),
('section_process_order','section_order','number','Order: process','','','70',109,1),
('section_pricing_visible','section_visibility','boolean','Show section: pricing','','','1',110,1),
('section_pricing_order','section_order','number','Order: pricing','','','80',111,1),
('section_testimonials_visible','section_visibility','boolean','Show section: testimonials','','','1',112,1),
('section_testimonials_order','section_order','number','Order: testimonials','','','90',113,1),
('section_partners_visible','section_visibility','boolean','Show section: partners','','','1',114,1),
('section_partners_order','section_order','number','Order: partners','','','100',115,1),
('section_gallery_visible','section_visibility','boolean','Show section: gallery','','','1',116,1),
('section_gallery_order','section_order','number','Order: gallery','','','110',117,1),
('section_roadmap_visible','section_visibility','boolean','Show section: roadmap','','','1',118,1),
('section_roadmap_order','section_order','number','Order: roadmap','','','120',119,1),
('section_awards_visible','section_visibility','boolean','Show section: awards','','','1',120,1),
('section_awards_order','section_order','number','Order: awards','','','130',121,1),
('section_blog_visible','section_visibility','boolean','Show section: blog','','','1',122,1),
('section_blog_order','section_order','number','Order: blog','','','140',123,1),
('section_events_visible','section_visibility','boolean','Show section: events','','','1',124,1),
('section_events_order','section_order','number','Order: events','','','150',125,1),
('section_courses_visible','section_visibility','boolean','Show section: courses','','','1',126,1),
('section_courses_order','section_order','number','Order: courses','','','160',127,1),
('section_estimator_visible','section_visibility','boolean','Show section: estimator','','','1',128,1),
('section_estimator_order','section_order','number','Order: estimator','','','170',129,1),
('section_booking_visible','section_visibility','boolean','Show section: booking','','','1',130,1),
('section_booking_order','section_order','number','Order: booking','','','180',131,1),
('section_team_visible','section_visibility','boolean','Show section: team','','','1',132,1),
('section_team_order','section_order','number','Order: team','','','190',133,1),
('section_faq_visible','section_visibility','boolean','Show section: faq','','','1',134,1),
('section_faq_order','section_order','number','Order: faq','','','200',135,1),
('section_referral_visible','section_visibility','boolean','Show section: referral','','','1',136,1),
('section_referral_order','section_order','number','Order: referral','','','210',137,1),
('section_survey_visible','section_visibility','boolean','Show section: survey','','','1',138,1),
('section_survey_order','section_order','number','Order: survey','','','220',139,1),
('section_newsletter_visible','section_visibility','boolean','Show section: newsletter','','','1',140,1),
('section_newsletter_order','section_order','number','Order: newsletter','','','230',141,1),
('section_contact_visible','section_visibility','boolean','Show section: contact','','','1',142,1),
('section_contact_order','section_order','number','Order: contact','','','240',143,1);
