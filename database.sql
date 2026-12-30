-- Mechavision Premium Platform — database (import in phpMyAdmin / XAMPP)
-- داتابەیسەکە لە phpMyAdmin هاوردە بکە
CREATE DATABASE IF NOT EXISTS mechavision CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mechavision;
SET NAMES utf8mb4;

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
INSERT INTO posts (slug,title_ku,title_ar,title_en,excerpt_ku,excerpt_ar,excerpt_en,body_ku,body_ar,body_en) VALUES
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
INSERT INTO testimonials (name,company,text_ku,text_ar,text_en,rating,sort_order) VALUES
('Workshop Owner','Erbil','تیمەکە خێرا و ورد بوون — سیستەمەکە لە یەکەم ڕۆژەوە کاری کرد.','كان الفريق سريعاً ودقيقاً — عمل النظام من أول يوم.','The team was fast and precise — the system worked from day one.',5,1),
('Factory Manager','Sulaymaniyah','هەڵەکانمان زۆر کەم بوونەوە دوای سیستەمی بینینەکە.','قلّت أخطاؤنا كثيراً بعد نظام الرؤية.','Our defects dropped sharply after the vision system.',5,2),
('University Lecturer','Soran','ئەندازیارانی گەنج بە بیرۆکەی گەورە و کاری جدی.','مهندسون شباب بأفكار كبيرة وعمل جدي.','Young engineers with big ideas and serious work.',5,3);
INSERT INTO partners (name,sort_order) VALUES ('Mechavision Lab',1),('Soran University',2),('Kurdistan Tech',3);
INSERT INTO pricing_plans (name_ku,name_ar,name_en,price,features_ku,features_ar,features_en,is_popular,sort_order) VALUES
('دەستپێک','البداية','Starter','$499+','ڕاوێژی خۆڕایی|نموونەی یەکەم|پشتگیری 1 مانگ','استشارة مجانية|نموذج أولي|دعم شهر','Free consultation|First prototype|1 month support',0,1),
('پرۆفیشناڵ','احترافي','Professional','$1,499+','هەموو دەستپێک|سیستەمی بینینی تەواو|ڕاهێنانی تیم|پشتگیری 6 مانگ','كل البداية|نظام رؤية كامل|تدريب الفريق|دعم 6 أشهر','Everything in Starter|Full vision system|Team training|6 months support',1,2),
('کۆمپانیا','الشركات','Enterprise','Custom','هەموو پرۆفیشناڵ|ئۆتۆمەیشنی تەواو|پشتگیری 12 مانگ|پێشینەی خێرا','كل الاحترافي|أتمتة كاملة|دعم 12 شهراً|أولوية سريعة','Everything in Professional|Full automation|12 months support|Priority support',0,3);
INSERT INTO coupons (code,percent) VALUES ('MECHA10',10),('VISION20',20);
INSERT INTO kb_categories (name_ku,name_ar,name_en,sort_order) VALUES ('دەستپێکردن','البدء','Getting started',1),('نرخ و پارەدان','الأسعار والدفع','Pricing & payment',2),('پشتگیری','الدعم','Support',3);
INSERT INTO kb_articles (category_id,title_ku,title_ar,title_en,body_ku,body_ar,body_en) VALUES
(1,'چۆن پڕۆژەیەک دەست پێبکەم؟','كيف أبدأ مشروعاً؟','How do I start a project?','فۆڕمی داواکاری پڕۆژە پڕ بکەرەوە یان کۆبوونەوە حیجز بکە. لە ماوەیەکی کورتدا وەڵامت دەدەینەوە و پلانەکە پێکەوە دادەنێین.','املأ نموذج طلب المشروع أو احجز اجتماعاً. نرد قريباً ونضع الخطة معاً.','Fill the project-request form or book a meeting. We reply soon and plan together.'),
(2,'نرخەکان چۆن دیاری دەکرێن؟','كيف تُحدد الأسعار؟','How is pricing decided?','بەپێی جۆر و ئاڵۆزی پڕۆژەکە. حیسابکەری نرخەکەمان خەمڵاندنێکی خێرات پێ دەدات.','حسب نوع المشروع وتعقيده. حاسبة السعر تعطيك تقديراً سريعاً.','By project type and complexity. Our estimator gives a quick range.'),
(3,'پشتگیری چەندە؟','ما مدة الدعم؟','How long is support?','بەپێی پلانەکەت: لە 1 تا 12 مانگ.','حسب خطتك: من شهر إلى 12 شهراً.','Depending on your plan: 1 to 12 months.');
INSERT INTO events (title_ku,title_ar,title_en,desc_ku,desc_ar,desc_en,event_date,location,seats) VALUES
('وۆرکشۆپی بینینی دەستکرد','ورشة الرؤية الاصطناعية','AI Vision Workshop','دەستت بە کامێرا و زیرەکی دەستکرد بگەیەنە لە یەک ڕۆژدا.','جرّب الكاميرات والذكاء الاصطناعي في يوم واحد.','Hands-on cameras and AI in one day.',DATE_ADD(NOW(),INTERVAL 14 DAY),'Erbil',30);
INSERT INTO courses (title_ku,title_ar,title_en,desc_ku,desc_ar,desc_en,lessons,price) VALUES
('بنەماکانی بینینی کۆمپیوتەر','أساسيات الرؤية الحاسوبية','Computer Vision Basics','لە سفرەوە تا یەکەم سیستەمی ناسینەوەت.','من الصفر إلى أول نظام تعرف لديك.','From zero to your first recognition system.',12,'$79');
INSERT INTO jobs (title_ku,title_ar,title_en,desc_ku,desc_ar,desc_en,location,job_type) VALUES
('ئەندازیاری بینینی دەستکرد','مهندس رؤية اصطناعية','AI Vision Engineer','لەگەڵمان سیستەمی بینین دروست بکە بۆ کارگە و ئامێرە زیرەکەکان.','ابنِ معنا أنظمة رؤية للمصانع والآلات الذكية.','Build vision systems with us for factories and smart machines.','Erbil / Hybrid','Full-time');
INSERT INTO resources (title_ku,title_ar,title_en,desc_ku,desc_ar,desc_en,file_url,kind) VALUES
('پەڕەی ناساندنی Mechavision','ورقة تعريف Mechavision','Mechavision one-pager','پوختەی براند و خزمەتگوزارییەکان لە یەک پەڕەدا.','ملخص العلامة والخدمات في صفحة واحدة.','Brand and services summary on one page.','press.php','Page');
INSERT INTO awards (title_ku,title_ar,title_en,desc_ku,desc_ar,desc_en,year,sort_order) VALUES
('بیرۆکەی داهێنەرانە','فكرة مبتكرة','Innovative Idea','بۆ بیرۆکەی چاوی زیندوو لە ئامێرە زیرەکەکاندا.','لفكرة العين الحية في الآلات الذكية.','For the living-eye concept in smart machines.','2026',1);
INSERT INTO contract_templates (name,body_ku,body_ar,body_en) VALUES
('گرێبەستی خزمەتگوزاری','ئەم گرێبەستە لە نێوان Mechavision و کڕیاردا...','هذا العقد بين Mechavision والعميل...','This agreement is between Mechavision and the client...');

INSERT INTO team (name, role_ku, role_ar, role_en, bio_ku, bio_ar, bio_en, sort_order) VALUES
('Suhaib Kh Shakir', 'خاوەن و سەرکردەی تیم', 'المالك وقائد الفريق', 'Owner / Leader',
 'ئەندازیاری میکاترۆنیکس، دامەزرێنەری Mechavision. بیرۆکەکە دەکاتە ئامێرێک کە دەبینێت.',
 'مهندس ميكاترونيكس، مؤسس Mechavision. يحوّل الفكرة إلى آلة ترى.',
 'Mechatronics engineer, founder of Mechavision. Turns the idea into a machine that sees.', 1),
('Osman E Taha', 'ئەندامی تیم', 'عضو الفريق', 'Team member', '', '', '', 2),
('Ariva W Osman', 'ئەندامی تیم', 'عضو الفريق', 'Team member', '', '', '', 3),
('Ruzha A Nuradin', 'ئەندامی تیم', 'عضو الفريق', 'Team member', '', '', '', 4);

INSERT INTO services (icon, title_ku, title_ar, title_en, desc_ku, desc_ar, desc_en, sort_order) VALUES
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

INSERT INTO projects (title_ku, title_ar, title_en, desc_ku, desc_ar, desc_en, category, status, sort_order) VALUES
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

-- ============================================================
-- PLATFORM MODULES (12 modules, see modules/)
-- ============================================================

-- ============================================================
-- MODULE: commerce (modules/commerce/schema.sql)
-- ============================================================
-- Mechavision Commerce module schema (MySQL 8 / MariaDB 10.4+, InnoDB, utf8mb4)
-- Import in phpMyAdmin into the mechavision database. Safe to re-run: IF NOT EXISTS + INSERT IGNORE.
-- Prices are in Iraqi dinar (IQD), stored as DECIMAL(14,2). No passwords are stored by this module.
SET NAMES utf8mb4;
SET time_zone = '+03:00';

CREATE TABLE IF NOT EXISTS mv_shop_categories (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(120) NOT NULL UNIQUE,
  name_ku VARCHAR(190) NOT NULL DEFAULT '',
  name_ar VARCHAR(190) NOT NULL DEFAULT '',
  name_en VARCHAR(190) NOT NULL DEFAULT '',
  desc_ku TEXT NULL,
  desc_ar TEXT NULL,
  desc_en TEXT NULL,
  icon VARCHAR(16) NOT NULL DEFAULT '◉',
  image_url VARCHAR(500) NOT NULL DEFAULT '',
  parent_id INT UNSIGNED NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_cat_active_sort (is_active, sort_order),
  KEY idx_cat_parent (parent_id),
  CONSTRAINT fk_cat_parent FOREIGN KEY (parent_id) REFERENCES mv_shop_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_shop_products (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NULL,
  sku VARCHAR(64) NOT NULL UNIQUE,
  slug VARCHAR(160) NOT NULL UNIQUE,
  name_ku VARCHAR(220) NOT NULL DEFAULT '',
  name_ar VARCHAR(220) NOT NULL DEFAULT '',
  name_en VARCHAR(220) NOT NULL DEFAULT '',
  desc_ku TEXT NULL,
  desc_ar TEXT NULL,
  desc_en TEXT NULL,
  specs TEXT NULL,
  brand VARCHAR(120) NOT NULL DEFAULT 'Mechavision',
  price DECIMAL(14,2) NOT NULL DEFAULT 0,
  compare_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  cost_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  tax_rate_id INT UNSIGNED NULL,
  weight_kg DECIMAL(8,3) NOT NULL DEFAULT 0,
  stock INT NOT NULL DEFAULT 0,
  low_stock_at INT NOT NULL DEFAULT 3,
  sold_count INT UNSIGNED NOT NULL DEFAULT 0,
  rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0,
  rating_count INT UNSIGNED NOT NULL DEFAULT 0,
  image_url VARCHAR(500) NOT NULL DEFAULT '',
  gallery TEXT NULL,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_prod_cat (category_id),
  KEY idx_prod_active (is_active, is_featured),
  KEY idx_prod_price (price),
  KEY idx_prod_stock (stock),
  FULLTEXT KEY ft_prod (name_ku, name_ar, name_en, desc_en),
  CONSTRAINT fk_prod_cat FOREIGN KEY (category_id) REFERENCES mv_shop_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_shop_tax_rates (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name_ku VARCHAR(160) NOT NULL DEFAULT '',
  name_ar VARCHAR(160) NOT NULL DEFAULT '',
  name_en VARCHAR(160) NOT NULL DEFAULT '',
  rate_percent DECIMAL(6,3) NOT NULL DEFAULT 0,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_shop_shipping_zones (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name_ku VARCHAR(160) NOT NULL DEFAULT '',
  name_ar VARCHAR(160) NOT NULL DEFAULT '',
  name_en VARCHAR(160) NOT NULL DEFAULT '',
  cities VARCHAR(500) NOT NULL DEFAULT '',
  flat_fee DECIMAL(14,2) NOT NULL DEFAULT 0,
  free_over DECIMAL(14,2) NOT NULL DEFAULT 0,
  eta_days_min INT NOT NULL DEFAULT 1,
  eta_days_max INT NOT NULL DEFAULT 3,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_shop_coupons (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(64) NOT NULL UNIQUE,
  type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  value DECIMAL(14,2) NOT NULL DEFAULT 0,
  min_subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  max_discount DECIMAL(14,2) NOT NULL DEFAULT 0,
  category_id INT UNSIGNED NULL,
  free_shipping TINYINT(1) NOT NULL DEFAULT 0,
  usage_limit INT UNSIGNED NOT NULL DEFAULT 0,
  used_count INT UNSIGNED NOT NULL DEFAULT 0,
  starts_at DATETIME NULL,
  expires_at DATETIME NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_coupon_active (is_active, expires_at),
  CONSTRAINT fk_coupon_cat FOREIGN KEY (category_id) REFERENCES mv_shop_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_shop_orders (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_number VARCHAR(32) NOT NULL UNIQUE,
  customer_name VARCHAR(190) NOT NULL,
  customer_email VARCHAR(190) NOT NULL DEFAULT '',
  customer_phone VARCHAR(40) NOT NULL,
  city VARCHAR(120) NOT NULL DEFAULT '',
  address VARCHAR(500) NOT NULL DEFAULT '',
  notes TEXT NULL,
  internal_note TEXT NULL,
  shipping_zone_id INT UNSIGNED NULL,
  coupon_code VARCHAR(64) NOT NULL DEFAULT '',
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  discount DECIMAL(14,2) NOT NULL DEFAULT 0,
  shipping_fee DECIMAL(14,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  currency VARCHAR(8) NOT NULL DEFAULT 'IQD',
  payment_method ENUM('cod','bank','card') NOT NULL DEFAULT 'cod',
  payment_status ENUM('unpaid','paid','refunded') NOT NULL DEFAULT 'unpaid',
  status ENUM('pending','confirmed','processing','shipped','delivered','cancelled','refunded') NOT NULL DEFAULT 'pending',
  lang VARCHAR(4) NOT NULL DEFAULT 'ku',
  ip VARCHAR(64) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_order_status (status, created_at),
  KEY idx_order_phone (customer_phone),
  KEY idx_order_zone (shipping_zone_id),
  CONSTRAINT fk_order_zone FOREIGN KEY (shipping_zone_id) REFERENCES mv_shop_shipping_zones(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_shop_order_items (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  sku VARCHAR(64) NOT NULL DEFAULT '',
  name_snapshot VARCHAR(220) NOT NULL DEFAULT '',
  unit_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  qty INT UNSIGNED NOT NULL DEFAULT 1,
  line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  KEY idx_item_order (order_id),
  KEY idx_item_product (product_id),
  CONSTRAINT fk_item_order FOREIGN KEY (order_id) REFERENCES mv_shop_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_item_product FOREIGN KEY (product_id) REFERENCES mv_shop_products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_shop_order_events (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  old_status VARCHAR(32) NOT NULL DEFAULT '',
  new_status VARCHAR(32) NOT NULL DEFAULT '',
  note VARCHAR(500) NOT NULL DEFAULT '',
  admin_name VARCHAR(160) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_event_order (order_id),
  CONSTRAINT fk_event_order FOREIGN KEY (order_id) REFERENCES mv_shop_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_shop_wishlist (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_key VARCHAR(128) NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_wish (session_key, product_id),
  KEY idx_wish_session (session_key),
  CONSTRAINT fk_wish_product FOREIGN KEY (product_id) REFERENCES mv_shop_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_shop_reviews (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  order_id INT UNSIGNED NULL,
  author_name VARCHAR(160) NOT NULL,
  author_email VARCHAR(190) NOT NULL DEFAULT '',
  rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
  title VARCHAR(220) NOT NULL DEFAULT '',
  body TEXT NULL,
  is_approved TINYINT(1) NOT NULL DEFAULT 0,
  is_verified TINYINT(1) NOT NULL DEFAULT 0,
  helpful_count INT UNSIGNED NOT NULL DEFAULT 0,
  lang VARCHAR(4) NOT NULL DEFAULT 'ku',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_review_product (product_id, is_approved),
  KEY idx_review_order (order_id),
  CONSTRAINT fk_review_product FOREIGN KEY (product_id) REFERENCES mv_shop_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_review_order FOREIGN KEY (order_id) REFERENCES mv_shop_orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_shop_returns (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  customer_phone VARCHAR(40) NOT NULL DEFAULT '',
  reason TEXT NULL,
  status ENUM('requested','approved','rejected','received','refunded') NOT NULL DEFAULT 'requested',
  refund_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  admin_note VARCHAR(500) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_return_order (order_id),
  KEY idx_return_status (status),
  CONSTRAINT fk_return_order FOREIGN KEY (order_id) REFERENCES mv_shop_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_shop_stock_movements (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  order_id INT UNSIGNED NULL,
  delta INT NOT NULL,
  stock_after INT NOT NULL DEFAULT 0,
  reason ENUM('initial','sale','return','adjust','damage','restock','cancel') NOT NULL DEFAULT 'adjust',
  note VARCHAR(500) NOT NULL DEFAULT '',
  admin_name VARCHAR(160) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_move_product (product_id, created_at),
  KEY idx_move_order (order_id),
  CONSTRAINT fk_move_product FOREIGN KEY (product_id) REFERENCES mv_shop_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_move_order FOREIGN KEY (order_id) REFERENCES mv_shop_orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_shop_coupon_uses (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  coupon_id INT UNSIGNED NOT NULL,
  order_id INT UNSIGNED NULL,
  phone VARCHAR(40) NOT NULL DEFAULT '',
  discount DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_use_coupon (coupon_id),
  KEY idx_use_order (order_id),
  CONSTRAINT fk_use_coupon FOREIGN KEY (coupon_id) REFERENCES mv_shop_coupons(id) ON DELETE CASCADE,
  CONSTRAINT fk_use_order FOREIGN KEY (order_id) REFERENCES mv_shop_orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed: categories
INSERT IGNORE INTO mv_shop_categories (id,slug,name_ku,name_ar,name_en,icon,sort_order) VALUES (1,'cameras','کامێرای بینینی ئامێر','كاميرات الرؤية الآلية','Machine-vision cameras','◉',1);
INSERT IGNORE INTO mv_shop_categories (id,slug,name_ku,name_ar,name_en,icon,sort_order) VALUES (2,'vision-kits','کێتی بینینی زیرەک','أطقم الرؤية الذكية','AI vision kits','⬢',2);
INSERT IGNORE INTO mv_shop_categories (id,slug,name_ku,name_ar,name_en,icon,sort_order) VALUES (3,'robotics','ڕۆبۆتیک و جوڵە','الروبوتات والحركة','Robotics & motion','⚙',3);
INSERT IGNORE INTO mv_shop_categories (id,slug,name_ku,name_ar,name_en,icon,sort_order) VALUES (4,'sensors','هەستەوەرەکان','الحساسات','Sensors','◎',4);
INSERT IGNORE INTO mv_shop_categories (id,slug,name_ku,name_ar,name_en,icon,sort_order) VALUES (5,'controllers','کۆنترۆڵەر و بۆرد','المتحكمات واللوحات','Controllers & boards','▦',5);
INSERT IGNORE INTO mv_shop_categories (id,slug,name_ku,name_ar,name_en,icon,sort_order) VALUES (6,'lighting','ڕووناکی پیشەسازی','الإضاءة الصناعية','Industrial lighting','☀',6);
INSERT IGNORE INTO mv_shop_categories (id,slug,name_ku,name_ar,name_en,icon,sort_order) VALUES (7,'lab','ئامێری تاقیگە','معدات المختبر','Lab equipment','⚗',7);
INSERT IGNORE INTO mv_shop_categories (id,slug,name_ku,name_ar,name_en,icon,sort_order) VALUES (8,'accessories','پێداویستییەکان','الإكسسوارات','Accessories','✦',8);

-- Seed: tax rates (Iraq: no general VAT; default 0% — admin can enable a rate)
INSERT IGNORE INTO mv_shop_tax_rates (id,name_ku,name_ar,name_en,rate_percent,is_default) VALUES (1,'بێ باج','بدون ضريبة','No tax',0,1);
INSERT IGNORE INTO mv_shop_tax_rates (id,name_ku,name_ar,name_en,rate_percent,is_default) VALUES (2,'باجی خزمەتگوزاری ٥٪','ضريبة خدمة ٥٪','Service tax 5%',5,0);

-- Seed: shipping zones (fee in IQD, free_over = free-shipping threshold)
INSERT IGNORE INTO mv_shop_shipping_zones (id,name_ku,name_ar,name_en,cities,flat_fee,free_over,eta_days_min,eta_days_max,sort_order) VALUES (1,'هەولێر و دەوروبەری','أربيل وضواحيها','Erbil & surroundings','Erbil,Hawler',5000,250000,1,2,1);
INSERT IGNORE INTO mv_shop_shipping_zones (id,name_ku,name_ar,name_en,cities,flat_fee,free_over,eta_days_min,eta_days_max,sort_order) VALUES (2,'سلێمانی و هەڵەبجە','السليمانية وحلبجة','Sulaymaniyah & Halabja','Sulaymaniyah,Halabja',7000,300000,1,3,2);
INSERT IGNORE INTO mv_shop_shipping_zones (id,name_ku,name_ar,name_en,cities,flat_fee,free_over,eta_days_min,eta_days_max,sort_order) VALUES (3,'دهۆک و زاخۆ','دهوك وزاخو','Duhok & Zakho','Duhok,Zakho',7000,300000,2,3,3);
INSERT IGNORE INTO mv_shop_shipping_zones (id,name_ku,name_ar,name_en,cities,flat_fee,free_over,eta_days_min,eta_days_max,sort_order) VALUES (4,'کەرکوک','كركوك','Kirkuk','Kirkuk',8000,350000,2,4,4);
INSERT IGNORE INTO mv_shop_shipping_zones (id,name_ku,name_ar,name_en,cities,flat_fee,free_over,eta_days_min,eta_days_max,sort_order) VALUES (5,'بەغدا','بغداد','Baghdad','Baghdad',10000,400000,2,4,5);
INSERT IGNORE INTO mv_shop_shipping_zones (id,name_ku,name_ar,name_en,cities,flat_fee,free_over,eta_days_min,eta_days_max,sort_order) VALUES (6,'بەسرە و باشوور','البصرة والجنوب','Basra & south','Basra,Nasiriyah,Amarah',15000,500000,3,6,6);
INSERT IGNORE INTO mv_shop_shipping_zones (id,name_ku,name_ar,name_en,cities,flat_fee,free_over,eta_days_min,eta_days_max,sort_order) VALUES (7,'سۆران و ڕواندز','سوران ورواندز','Soran & Rawandiz','Soran,Rawandiz,Shaqlawa',6000,250000,1,2,7);
INSERT IGNORE INTO mv_shop_shipping_zones (id,name_ku,name_ar,name_en,cities,flat_fee,free_over,eta_days_min,eta_days_max,sort_order) VALUES (8,'شارەکانی تر','مدن أخرى','Other cities','',12000,450000,3,7,8);

-- Seed: products (robotics / vision gear; prices IQD)
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (1,2,'MV-LENS-01','lens-ai-vision-kit','کێتی بینینی زیرەکی LENS','طقم الرؤية الذكية LENS','LENS AI Vision Kit','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','Camera + edge AI board, object & landmark recognition, ku/ar/en app. Tested by the Mechavision team; Kurdish quick-start guide included.','Camera + edge AI board, object & landmark recognition, ku/ar/en app','Mechavision',185000,220000,114700,1,14,3,112,4.9,37,1,1);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (2,1,'MV-CAM-4K','industrial-4k-camera','کامێرای پیشەسازی 4K','كاميرا صناعية 4K','Industrial 4K Camera','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','12MP, global shutter, USB3, C-mount. Tested by the Mechavision team; Kurdish quick-start guide included.','12MP, global shutter, USB3, C-mount','Mechavision',240000,0,148800,1,9,3,58,4.8,21,1,2);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (3,1,'MV-CAM-DEPTH','depth-camera-d435','کامێرای قووڵایی سێ ڕەهەندی','كاميرا العمق ثلاثية الأبعاد','3D Depth Camera','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','Stereo depth 0.3-10m, IMU, USB-C. Tested by the Mechavision team; Kurdish quick-start guide included.','Stereo depth 0.3-10m, IMU, USB-C','VisionPro',310000,355000,192200,1,6,3,44,4.7,18,1,3);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (4,1,'MV-CAM-THERM','thermal-camera-module','مۆدیوڵی کامێرای گەرمی','وحدة الكاميرا الحرارية','Thermal Camera Module','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','256x192 IR, -20..550C, SPI/USB. Tested by the Mechavision team; Kurdish quick-start guide included.','256x192 IR, -20..550C, SPI/USB','VisionPro',420000,0,260400,1,4,3,17,4.6,9,0,4);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (5,2,'MV-KIT-ROBOTARM','robot-arm-vision-kit','کێتی قۆڵی ڕۆبۆت و بینین','طقم ذراع روبوت ورؤية','Robot Arm + Vision Kit','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','6-DOF arm, camera, gripper, lessons in Kurdish. Tested by the Mechavision team; Kurdish quick-start guide included.','6-DOF arm, camera, gripper, lessons in Kurdish','Mechavision',540000,620000,334800,1,5,3,29,5.0,12,1,5);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (6,3,'MV-SERVO-25','servo-motor-25kg','مۆتۆری سێرڤۆ ٢٥ کیلۆ','محرك سيرفو ٢٥ كغ','Servo Motor 25kg·cm','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','Metal gears, 180deg, 4.8-7.4V. Tested by the Mechavision team; Kurdish quick-start guide included.','Metal gears, 180deg, 4.8-7.4V','TorqueLab',28000,35000,17360,1,80,3,390,4.7,64,0,6);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (7,3,'MV-STEP-NEMA23','stepper-nema23','مۆتۆری هەنگاو NEMA23','محرك خطوي NEMA23','Stepper Motor NEMA 23','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','1.9Nm, 2.8A, 8mm shaft. Tested by the Mechavision team; Kurdish quick-start guide included.','1.9Nm, 2.8A, 8mm shaft','TorqueLab',45000,0,27900,1,42,3,150,4.8,31,0,7);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (8,3,'MV-DRV-TB6600','stepper-driver-tb6600','درایڤەری مۆتۆری هەنگاو TB6600','مشغل محرك خطوي TB6600','Stepper Driver TB6600','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','9-42V, up to 4A, microstepping. Tested by the Mechavision team; Kurdish quick-start guide included.','9-42V, up to 4A, microstepping','TorqueLab',32000,40000,19840,1,55,3,180,4.6,27,0,8);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (9,4,'MV-SEN-LIDAR','lidar-360-sensor','هەستەوەری لایدار ٣٦٠ پلە','حساس ليدار ٣٦٠ درجة','360° LiDAR Sensor','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','12m range, 8000 pts/s, UART/USB. Tested by the Mechavision team; Kurdish quick-start guide included.','12m range, 8000 pts/s, UART/USB','SenseWorks',265000,300000,164300,1,8,3,36,4.8,15,1,9);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (10,4,'MV-SEN-ULTRA','ultrasonic-sensor-set','کۆمەڵە هەستەوەری دەنگی سەروو','مجموعة حساسات فوق صوتية','Ultrasonic Sensor Set (5)','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','HC-SR04 type, 2-400cm, with cables. Tested by the Mechavision team; Kurdish quick-start guide included.','HC-SR04 type, 2-400cm, with cables','SenseWorks',15000,0,9300,1,120,3,640,4.5,88,0,10);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (11,4,'MV-SEN-IMU','imu-9axis-module','مۆدیوڵی IMU نۆ میحوەر','وحدة IMU تسعة محاور','9-Axis IMU Module','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','Accel+gyro+mag, I2C/SPI, Kalman examples. Tested by the Mechavision team; Kurdish quick-start guide included.','Accel+gyro+mag, I2C/SPI, Kalman examples','SenseWorks',24000,30000,14880,1,65,3,260,4.7,42,0,11);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (12,4,'MV-SEN-COLOR','color-sensor-tcs','هەستەوەری ڕەنگ','حساس الألوان','Color Sensor Module','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','RGB + clear, white LED, I2C. Tested by the Mechavision team; Kurdish quick-start guide included.','RGB + clear, white LED, I2C','SenseWorks',18000,0,11160,1,90,3,210,4.4,35,0,12);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (13,5,'MV-BRD-ESP32CAM','esp32-cam-board','بۆردی ESP32-CAM','لوحة ESP32-CAM','ESP32-CAM Board','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','OV2640 camera, Wi-Fi, microSD, FTDI included. Tested by the Mechavision team; Kurdish quick-start guide included.','OV2640 camera, Wi-Fi, microSD, FTDI included','Mechavision',22000,28000,13640,1,75,3,820,4.6,120,0,13);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (14,5,'MV-BRD-JETSON','jetson-nano-kit','کێتی جێتسۆن نانۆ','طقم جيتسون نانو','Jetson Nano Developer Kit','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','4GB, 128-core GPU, case + power supply. Tested by the Mechavision team; Kurdish quick-start guide included.','4GB, 128-core GPU, case + power supply','NVIDIA',480000,0,297600,1,7,3,63,4.9,26,1,14);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (15,5,'MV-BRD-RPI5','raspberry-pi-5-8gb','ڕاسپبێری پای ٥ — ٨ گێگا','راسبيري باي ٥ — ٨ غيغا','Raspberry Pi 5 (8GB)','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','2.4GHz quad-core, PCIe, active cooler. Tested by the Mechavision team; Kurdish quick-start guide included.','2.4GHz quad-core, PCIe, active cooler','Raspberry Pi',210000,235000,130200,1,18,3,310,4.9,73,0,15);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (16,5,'MV-BRD-ARDUINO','arduino-uno-r4','ئاردوینۆ ئونۆ R4','أردوينو أونو R4','Arduino Uno R4 WiFi','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','RA4M1, Wi-Fi/BLE, LED matrix. Tested by the Mechavision team; Kurdish quick-start guide included.','RA4M1, Wi-Fi/BLE, LED matrix','Arduino',65000,0,40300,1,34,3,240,4.8,51,0,16);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (17,6,'MV-LGT-RING','ring-light-inspection','ڕووناکی بازنەیی پشکنین','إضاءة حلقية للفحص','Inspection Ring Light','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','Adjustable segments, 24V, strobe input. Tested by the Mechavision team; Kurdish quick-start guide included.','Adjustable segments, 24V, strobe input','LumenLab',58000,72000,35960,1,22,3,84,4.7,19,0,17);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (18,6,'MV-LGT-BAR','bar-light-machine','ڕووناکی هێڵی ئامێر','إضاءة شريطية للآلات','Machine Bar Light','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','300mm, diffuse, IP65. Tested by the Mechavision team; Kurdish quick-start guide included.','300mm, diffuse, IP65','LumenLab',74000,0,45880,1,16,3,47,4.6,11,0,18);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (19,7,'MV-LAB-SCOPE','oscilloscope-100mhz','ئۆسیلۆسکۆپ ١٠٠ مێگاهێرتز','راسم إشارة ١٠٠ ميغاهرتز','Oscilloscope 100MHz','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','2ch, 1GSa/s, 7in display, probes included. Tested by the Mechavision team; Kurdish quick-start guide included.','2ch, 1GSa/s, 7in display, probes included','LabCore',390000,450000,241800,1,6,3,33,4.9,14,1,19);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (20,7,'MV-LAB-PSU','bench-power-supply','سەرچاوەی کارەبای تاقیگە','مصدر طاقة مختبري','Bench Power Supply 30V/10A','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','Dual display, CC/CV, USB charging port. Tested by the Mechavision team; Kurdish quick-start guide included.','Dual display, CC/CV, USB charging port','LabCore',145000,0,89900,1,11,3,96,4.8,29,0,20);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (21,7,'MV-LAB-SOLDER','soldering-station','وێستگەی لحیمکردن','محطة لحام','Soldering Station 75W','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','PID control, 5 tips, ESD safe. Tested by the Mechavision team; Kurdish quick-start guide included.','PID control, 5 tips, ESD safe','LabCore',68000,85000,42160,1,28,3,175,4.7,44,0,21);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (22,8,'MV-ACC-LENS25','c-mount-lens-25mm','لێنزی C-mount ٢٥مم','عدسة C-mount ٢٥مم','C-Mount Lens 25mm','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','f/1.4, 2/3in sensor, manual iris. Tested by the Mechavision team; Kurdish quick-start guide included.','f/1.4, 2/3in sensor, manual iris','VisionPro',92000,0,57040,1,20,3,58,4.8,16,0,22);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (23,8,'MV-ACC-TRIPOD','vision-tripod-stand','ستاندی کامێرای بینین','حامل كاميرا الرؤية','Vision Camera Stand','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','Aluminium, fine height adjust, ball head. Tested by the Mechavision team; Kurdish quick-start guide included.','Aluminium, fine height adjust, ball head','Mechavision',54000,65000,33480,1,15,3,41,4.5,13,0,23);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (24,8,'MV-ACC-CABLE','usb3-industrial-cable','کێبڵی پیشەسازی USB3','كابل صناعي USB3','Industrial USB3 Cable 5m','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','Screw-lock, drag-chain rated. Tested by the Mechavision team; Kurdish quick-start guide included.','Screw-lock, drag-chain rated','Mechavision',26000,0,16120,1,60,3,290,4.6,38,0,24);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (25,2,'MV-KIT-QC','factory-qc-vision-kit','کێتی پشکنینی کوالێتی کارگە','طقم فحص الجودة للمصنع','Factory QC Vision Kit','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','Camera+light+software, defect detection, install support. Tested by the Mechavision team; Kurdish quick-start guide included.','Camera+light+software, defect detection, install support','Mechavision',890000,990000,551800,1,3,3,15,5.0,7,1,25);
INSERT IGNORE INTO mv_shop_products (id,category_id,sku,slug,name_ku,name_ar,name_en,desc_ku,desc_ar,desc_en,specs,brand,price,compare_price,cost_price,tax_rate_id,stock,low_stock_at,sold_count,rating_avg,rating_count,is_featured,sort_order) VALUES (26,3,'MV-ROBOT-CAR','smart-robot-car-kit','کێتی ئۆتۆمبێلی ڕۆبۆتی زیرەک','طقم سيارة روبوت ذكية','Smart Robot Car Kit','بەرهەمێکی تاقیکراوە لەلایەن تیمی میکەڤیژنەوە، لەگەڵ ڕێبەرێکی خێرای کوردی.','منتج مختبر من فريق ميكافيجن، مع دليل بدء سريع.','4WD, camera, line tracking, Kurdish guide. Tested by the Mechavision team; Kurdish quick-start guide included.','4WD, camera, line tracking, Kurdish guide','Mechavision',98000,120000,60760,1,25,3,330,4.7,57,0,26);

-- Seed: coupons (extended: category scope, free shipping, caps, usage limits, windows)
INSERT IGNORE INTO mv_shop_coupons (id,code,type,value,min_subtotal,max_discount,category_id,free_shipping,usage_limit,expires_at) VALUES (1,'MECHA10','percent',10,50000,40000,NULL,0,500,'2027-12-31 23:59:59');
INSERT IGNORE INTO mv_shop_coupons (id,code,type,value,min_subtotal,max_discount,category_id,free_shipping,usage_limit,expires_at) VALUES (2,'STUDENT15','percent',15,30000,60000,NULL,0,1000,'2027-06-30 23:59:59');
INSERT IGNORE INTO mv_shop_coupons (id,code,type,value,min_subtotal,max_discount,category_id,free_shipping,usage_limit,expires_at) VALUES (3,'FREESHIP','percent',0,150000,0,NULL,1,0,'2027-12-31 23:59:59');
INSERT IGNORE INTO mv_shop_coupons (id,code,type,value,min_subtotal,max_discount,category_id,free_shipping,usage_limit,expires_at) VALUES (4,'VISION20','percent',20,100000,80000,2,0,200,'2027-03-31 23:59:59');
INSERT IGNORE INTO mv_shop_coupons (id,code,type,value,min_subtotal,max_discount,category_id,free_shipping,usage_limit,expires_at) VALUES (5,'WELCOME5000','fixed',5000,40000,0,NULL,0,0,'2027-12-31 23:59:59');

-- Seed: approved reviews (shown on product pages; new reviews need admin approval)
INSERT IGNORE INTO mv_shop_reviews (id,product_id,author_name,rating,title,body,is_approved,is_verified,lang) VALUES (1,1,'ئارام ع.',5,'زۆر باشە','کامێراکە بە خێرایی شتەکان دەناسێتەوە و ڕێبەرە کوردییەکە یارمەتی دام.',1,1,'ku');
INSERT IGNORE INTO mv_shop_reviews (id,product_id,author_name,rating,title,body,is_approved,is_verified,lang) VALUES (2,1,'Sara M.',5,'Great for our lab','Object recognition worked out of the box; support answered in Kurdish.',1,1,'en');
INSERT IGNORE INTO mv_shop_reviews (id,product_id,author_name,rating,title,body,is_approved,is_verified,lang) VALUES (3,5,'هێمن ک.',5,'قۆڵەکە وردە','جوڵەکانی قۆڵی ڕۆبۆتەکە نەرم و وردن، بۆ فێربوون زۆر گونجاوە.',1,1,'ku');
INSERT IGNORE INTO mv_shop_reviews (id,product_id,author_name,rating,title,body,is_approved,is_verified,lang) VALUES (4,13,'Omar A.',4,'قيمة ممتازة','لوحة ESP32-CAM تعمل جيداً مع البث المباشر.',1,1,'ar');
INSERT IGNORE INTO mv_shop_reviews (id,product_id,author_name,rating,title,body,is_approved,is_verified,lang) VALUES (5,14,'Dilan R.',5,'Fast AI inference','Jetson kit runs our YOLO model smoothly at the edge.',1,1,'en');
INSERT IGNORE INTO mv_shop_reviews (id,product_id,author_name,rating,title,body,is_approved,is_verified,lang) VALUES (6,19,'ڕێبین س.',5,'ئۆسیلۆسکۆپێکی بەهێز','شاشەکەی ڕوونە و پڕۆبەکانی لەگەڵدایە.',1,1,'ku');
INSERT IGNORE INTO mv_shop_reviews (id,product_id,author_name,rating,title,body,is_approved,is_verified,lang) VALUES (7,26,'ئاڤا ن.',5,'خۆشە بۆ قوتابی','کوڕەکەم بەم کێتە فێری بەرنامەسازی بوو.',1,1,'ku');
INSERT IGNORE INTO mv_shop_reviews (id,product_id,author_name,rating,title,body,is_approved,is_verified,lang) VALUES (8,9,'Karwan T.',4,'Accurate mapping','LiDAR maps our small warehouse reliably.',1,1,'en');

-- Seed: opening stock movements (audit trail starts at import)
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (1,1,14,14,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (2,2,9,9,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (3,3,6,6,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (4,4,4,4,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (5,5,5,5,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (6,6,80,80,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (7,7,42,42,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (8,8,55,55,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (9,9,8,8,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (10,10,120,120,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (11,11,65,65,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (12,12,90,90,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (13,13,75,75,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (14,14,7,7,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (15,15,18,18,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (16,16,34,34,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (17,17,22,22,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (18,18,16,16,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (19,19,6,6,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (20,20,11,11,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (21,21,28,28,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (22,22,20,20,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (23,23,15,15,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (24,24,60,60,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (25,25,3,3,'initial','Opening stock from schema seed');
INSERT IGNORE INTO mv_shop_stock_movements (id,product_id,delta,stock_after,reason,note) VALUES (26,26,25,25,'initial','Opening stock from schema seed');


-- ============================================================
-- MODULE: crm (modules/crm/schema.sql)
-- ============================================================
-- Mechavision CRM module — leads / pipeline / deals / quotations /
-- campaigns / segments / reminders. Import once (phpMyAdmin or CLI).
-- All tables InnoDB + utf8mb4_unicode_ci, IF NOT EXISTS, seed is
-- idempotent (INSERT IGNORE with fixed ids). No passwords anywhere.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS mv_crm_stages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  stage_key VARCHAR(30) NOT NULL UNIQUE,
  name_ku VARCHAR(80) NOT NULL DEFAULT '',
  name_ar VARCHAR(80) NOT NULL DEFAULT '',
  name_en VARCHAR(80) NOT NULL DEFAULT '',
  probability TINYINT UNSIGNED NOT NULL DEFAULT 10,
  color VARCHAR(9) NOT NULL DEFAULT '#9a9da8',
  is_open TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_leads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(32) NOT NULL DEFAULT '',
  company VARCHAR(160) NOT NULL DEFAULT '',
  city VARCHAR(80) NOT NULL DEFAULT '',
  project_type VARCHAR(30) NOT NULL DEFAULT 'other',
  budget DECIMAL(14,2) NOT NULL DEFAULT 0,
  timeline VARCHAR(20) NOT NULL DEFAULT 'later',
  employees INT UNSIGNED NOT NULL DEFAULT 0,
  message TEXT NULL,
  source VARCHAR(30) NOT NULL DEFAULT 'website',
  lang VARCHAR(5) NOT NULL DEFAULT 'ku',
  stage VARCHAR(30) NOT NULL DEFAULT 'new',
  score TINYINT UNSIGNED NOT NULL DEFAULT 0,
  owner VARCHAR(80) NOT NULL DEFAULT '',
  consent TINYINT(1) NOT NULL DEFAULT 0,
  follow_up_at DATE NULL,
  last_activity_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_lead_email (email),
  KEY idx_lead_stage (stage),
  KEY idx_lead_score (score),
  KEY idx_lead_source (source),
  KEY idx_lead_follow (follow_up_at),
  KEY idx_lead_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_deals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  stage VARCHAR(30) NOT NULL DEFAULT 'new',
  value DECIMAL(14,2) NOT NULL DEFAULT 0,
  currency VARCHAR(5) NOT NULL DEFAULT 'USD',
  probability TINYINT UNSIGNED NOT NULL DEFAULT 10,
  owner VARCHAR(80) NOT NULL DEFAULT '',
  expected_close DATE NULL,
  closed_at DATETIME NULL,
  lost_reason VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_deal_lead (lead_id),
  KEY idx_deal_stage (stage),
  KEY idx_deal_owner (owner),
  CONSTRAINT fk_deal_lead FOREIGN KEY (lead_id) REFERENCES mv_crm_leads(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_activities (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  deal_id INT UNSIGNED NULL,
  type VARCHAR(20) NOT NULL DEFAULT 'note',
  title VARCHAR(200) NOT NULL,
  body TEXT NULL,
  actor VARCHAR(80) NOT NULL DEFAULT '',
  status VARCHAR(10) NOT NULL DEFAULT 'done',
  due_at DATETIME NULL,
  done_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_act_lead (lead_id, created_at),
  KEY idx_act_due (status, due_at),
  CONSTRAINT fk_act_lead FOREIGN KEY (lead_id) REFERENCES mv_crm_leads(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_quotations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NULL,
  deal_id INT UNSIGNED NULL,
  title VARCHAR(200) NOT NULL DEFAULT 'Quotation',
  currency VARCHAR(5) NOT NULL DEFAULT 'USD',
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  discount_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
  discount DECIMAL(14,2) NOT NULL DEFAULT 0,
  tax_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
  tax DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  valid_until DATE NULL,
  notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_quote_lead (lead_id),
  KEY idx_quote_status (status),
  CONSTRAINT fk_quote_lead FOREIGN KEY (lead_id) REFERENCES mv_crm_leads(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_quotation_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quotation_id INT UNSIGNED NOT NULL,
  description VARCHAR(255) NOT NULL,
  qty DECIMAL(10,2) NOT NULL DEFAULT 1,
  unit_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  discount_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  KEY idx_qitem_quote (quotation_id, sort_order),
  CONSTRAINT fk_qitem_quote FOREIGN KEY (quotation_id)
    REFERENCES mv_crm_quotations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_tags (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL UNIQUE,
  color VARCHAR(9) NOT NULL DEFAULT '#e8102e',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_lead_tags (
  lead_id INT UNSIGNED NOT NULL,
  tag_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (lead_id, tag_id),
  CONSTRAINT fk_lt_lead FOREIGN KEY (lead_id) REFERENCES mv_crm_leads(id) ON DELETE CASCADE,
  CONSTRAINT fk_lt_tag FOREIGN KEY (tag_id) REFERENCES mv_crm_tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_segments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name_ku VARCHAR(120) NOT NULL DEFAULT '',
  name_ar VARCHAR(120) NOT NULL DEFAULT '',
  name_en VARCHAR(120) NOT NULL DEFAULT '',
  description VARCHAR(255) NOT NULL DEFAULT '',
  rules_json TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_lists (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(60) NOT NULL UNIQUE,
  name_ku VARCHAR(120) NOT NULL DEFAULT '',
  name_ar VARCHAR(120) NOT NULL DEFAULT '',
  name_en VARCHAR(120) NOT NULL DEFAULT '',
  is_public TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_subscribers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL DEFAULT '',
  lang VARCHAR(5) NOT NULL DEFAULT 'ku',
  status VARCHAR(20) NOT NULL DEFAULT 'subscribed',
  source VARCHAR(30) NOT NULL DEFAULT 'website',
  score TINYINT UNSIGNED NOT NULL DEFAULT 0,
  token VARCHAR(64) NOT NULL DEFAULT '',
  subscribed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  unsubscribed_at DATETIME NULL,
  KEY idx_sub_status (status),
  KEY idx_sub_lang (lang)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_list_members (
  list_id INT UNSIGNED NOT NULL,
  subscriber_id INT UNSIGNED NOT NULL,
  joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (list_id, subscriber_id),
  CONSTRAINT fk_lm_list FOREIGN KEY (list_id) REFERENCES mv_crm_lists(id) ON DELETE CASCADE,
  CONSTRAINT fk_lm_sub FOREIGN KEY (subscriber_id) REFERENCES mv_crm_subscribers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_campaigns (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  list_id INT UNSIGNED NULL,
  segment_id INT UNSIGNED NULL,
  name VARCHAR(160) NOT NULL,
  subject_ku VARCHAR(255) NOT NULL DEFAULT '',
  subject_ar VARCHAR(255) NOT NULL DEFAULT '',
  subject_en VARCHAR(255) NOT NULL DEFAULT '',
  body_ku TEXT NULL,
  body_ar TEXT NULL,
  body_en TEXT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  scheduled_at DATETIME NULL,
  queued_at DATETIME NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_camp_status (status),
  CONSTRAINT fk_camp_list FOREIGN KEY (list_id) REFERENCES mv_crm_lists(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_campaign_sends (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id INT UNSIGNED NOT NULL,
  subscriber_id INT UNSIGNED NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'queued',
  token VARCHAR(64) NOT NULL DEFAULT '',
  sent_at DATETIME NULL,
  opened_at DATETIME NULL,
  clicked_at DATETIME NULL,
  bounced_at DATETIME NULL,
  unsubscribed_at DATETIME NULL,
  UNIQUE KEY uq_send (campaign_id, subscriber_id),
  KEY idx_send_status (status),
  CONSTRAINT fk_send_camp FOREIGN KEY (campaign_id) REFERENCES mv_crm_campaigns(id) ON DELETE CASCADE,
  CONSTRAINT fk_send_sub FOREIGN KEY (subscriber_id) REFERENCES mv_crm_subscribers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_crm_reminders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  deal_id INT UNSIGNED NULL,
  title VARCHAR(200) NOT NULL,
  due_at DATE NOT NULL,
  owner VARCHAR(80) NOT NULL DEFAULT '',
  status VARCHAR(10) NOT NULL DEFAULT 'open',
  snoozed_to DATE NULL,
  done_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rem_due (status, due_at),
  CONSTRAINT fk_rem_lead FOREIGN KEY (lead_id) REFERENCES mv_crm_leads(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- Seed: stages ----------------
INSERT IGNORE INTO mv_crm_stages (id,stage_key,name_ku,name_ar,name_en,probability,color,is_open,sort_order) VALUES
(1,'new','نوێ','جديد','New',10,'#9a9da8',1,1),
(2,'contacted','پەیوەندی کرا','تم التواصل','Contacted',25,'#c9ccd4',1,2),
(3,'qualified','هەڵسەنگێنرا','مؤهّل','Qualified',45,'#ffb02e',1,3),
(4,'proposal','پێشنیار','اقتراح','Proposal',65,'#ff2b47',1,4),
(5,'negotiation','دانوستان','تفاوض','Negotiation',85,'#e8102e',1,5),
(6,'won','براوە','رابحة','Won',100,'#3ddc84',0,6),
(7,'lost','دۆڕاو','خاسرة','Lost',0,'#55565f',0,7);

-- ---------------- Seed: tags / lists / segments ----------------
INSERT IGNORE INTO mv_crm_tags (id,name,color) VALUES
(1,'vip','#c9a227'),(2,'factory','#e8102e'),(3,'university','#3ddc84'),
(4,'returning','#ffb02e'),(5,'needs-quote','#ff2b47'),(6,'kurdistan','#c9ccd4');

INSERT IGNORE INTO mv_crm_lists (id,slug,name_ku,name_ar,name_en,is_public) VALUES
(1,'vision-news','هەواڵی بینین','أخبار الرؤية','Vision news',1),
(2,'robotics','ڕۆبۆتیک','الروبوتات','Robotics',1),
(3,'courses','کۆرسەکان','الدورات','Courses',1),
(4,'partners','هاوبەشەکان','الشركاء','Partners',0);

INSERT IGNORE INTO mv_crm_segments (id,name_ku,name_ar,name_en,description,rules_json) VALUES
(1,'لیدە گەرمەکان','العملاء الساخنون','Hot leads','Score 70+',
 '[{"field":"score","op":"gte","value":"70"}]'),
(2,'کارگەکان','المصانع','Factories','Tagged factory',
 '[{"field":"tags","op":"has_tag","value":"factory"}]'),
(3,'بینین لە هەولێر','رؤية في أربيل','Vision in Erbil','Vision + Erbil',
 '[{"field":"project_type","op":"eq","value":"vision"},{"field":"city","op":"contains","value":"Erbil"}]'),
(4,'بودجەی بەرز','ميزانية عالية','High budget','Budget 10000+',
 '[{"field":"budget","op":"gte","value":"10000"}]');

-- ---------------- Seed: leads / deals ----------------
INSERT IGNORE INTO mv_crm_leads
(id,name,email,phone,company,city,project_type,budget,timeline,employees,message,source,lang,stage,score,owner,consent,follow_up_at) VALUES
(1,'ئارام حەسەن','aram.factory@example.com','+9647500000001','کارگەی ئارام','Erbil','vision',15000,'now',60,'کامێرای پشکنینی کوالێتی بۆ هێڵی بەرهەمهێنان','referral','ku','proposal',88,'Shada',1,DATE_ADD(CURDATE(),INTERVAL 1 DAY)),
(2,'Sara Ahmed','sara@university.example','+9647700000002','Soran University','Soran','course',800,'month',12,'Robotics course for engineering students','website','en','qualified',52,'Shada',1,DATE_ADD(CURDATE(),INTERVAL 3 DAY)),
(3,'محمد علي','mohammed@logistics.example','+9647800000003','شركة النقل السريع','Baghdad','automation',25000,'quarter',140,'أتمتة فرز الطرود بالرؤية الحاسوبية','event','ar','negotiation',91,'Osman',1,DATE_ADD(CURDATE(),INTERVAL 2 DAY)),
(4,'Dilan Omar','dilan@cafe.example','','Dilan Cafe','Sulaymaniyah','software',1200,'later',6,'Simple ordering website','social','ku','new',34,'',1,DATE_ADD(CURDATE(),INTERVAL 7 DAY)),
(5,'هێمن کەریم','hemin@farm.example','+9647500000005','کێڵگەی هێمن','Erbil','vision',6000,'month',18,'چاودێری ئاژەڵ بە کامێرا','walkin','ku','contacted',63,'Ruzha',1,CURDATE()),
(6,'Layla Nuri','layla@hospital.example','+9647700000006','Nuri Hospital','Erbil','robotics',40000,'now',220,'Delivery robot pilot inside the hospital','referral','en','won',95,'Shada',1,NULL),
(7,'Omar Farouk','omar@shop.example','','Farouk Shop','Kirkuk','other',300,'later',3,'Just exploring prices','website','ar','lost',18,'',1,NULL),
(8,'ئاڤا ڕەشید','ava@school.example','+9647500000008','قوتابخانەی ئاڤا','Duhok','course',1500,'quarter',25,'کۆرسی ڕۆبۆتیک بۆ قوتابیان','social','ku','new',47,'Ariva',1,DATE_ADD(CURDATE(),INTERVAL 5 DAY));

INSERT IGNORE INTO mv_crm_deals (id,lead_id,title,stage,value,probability,owner,expected_close,closed_at,lost_reason) VALUES
(1,1,'کارگەی ئارام — quality vision','proposal',15000,65,'Shada',DATE_ADD(CURDATE(),INTERVAL 14 DAY),NULL,''),
(2,2,'Soran University — robotics course','qualified',800,45,'Shada',DATE_ADD(CURDATE(),INTERVAL 30 DAY),NULL,''),
(3,3,'شركة النقل السريع — parcel sorting','negotiation',25000,85,'Osman',DATE_ADD(CURDATE(),INTERVAL 10 DAY),NULL,''),
(4,4,'Dilan Cafe — website','new',1200,10,'',NULL,NULL,''),
(5,5,'کێڵگەی هێمن — livestock cameras','contacted',6000,25,'Ruzha',DATE_ADD(CURDATE(),INTERVAL 21 DAY),NULL,''),
(6,6,'Nuri Hospital — delivery robot','won',40000,100,'Shada',NULL,NOW(),''),
(7,7,'Farouk Shop — exploring','lost',300,0,'',NULL,NOW(),'Budget'),
(8,8,'قوتابخانەی ئاڤا — robotics course','new',1500,10,'Ariva',NULL,NULL,'');

INSERT IGNORE INTO mv_crm_lead_tags (lead_id,tag_id) VALUES
(1,2),(1,5),(1,6),(2,3),(3,2),(3,1),(5,6),(6,1),(8,3);

-- ---------------- Seed: activities / reminders ----------------
INSERT IGNORE INTO mv_crm_activities (id,lead_id,type,title,body,actor,status,due_at) VALUES
(1,1,'call','Discovery call','6 cameras, defect detection on bottles.','Shada','done',NULL),
(2,1,'quote','MV-Q quotation sent','Two options: 4 and 6 cameras.','Shada','done',NULL),
(3,3,'meeting','Site visit — Baghdad warehouse','Conveyor speed 1.2 m/s, needs strobe light.','Osman','done',NULL),
(4,5,'note','Prefers Kurdish calls in the evening','','Ruzha','done',NULL),
(5,2,'task','Send course outline','12 weeks, 2 labs.','Shada','open',DATE_ADD(NOW(),INTERVAL 2 DAY)),
(6,8,'task','Call about class size','','Ariva','open',DATE_ADD(NOW(),INTERVAL 4 DAY));

INSERT IGNORE INTO mv_crm_reminders (id,lead_id,title,due_at,owner,status) VALUES
(1,1,'Follow up quotation — کارگەی ئارام',DATE_ADD(CURDATE(),INTERVAL 1 DAY),'Shada','open'),
(2,3,'Negotiation call — parcel sorting',DATE_ADD(CURDATE(),INTERVAL 2 DAY),'Osman','open'),
(3,5,'Evening call — livestock cameras',CURDATE(),'Ruzha','open'),
(4,4,'Gentle check-in — cafe website',DATE_SUB(CURDATE(),INTERVAL 2 DAY),'','open');

-- ---------------- Seed: quotations ----------------
INSERT IGNORE INTO mv_crm_quotations
(id,lead_id,deal_id,title,currency,status,subtotal,discount_pct,discount,tax_pct,tax,total,valid_until,notes) VALUES
(1,1,1,'Quality-inspection vision line','USD','sent',14200,5,710,0,0,13490,DATE_ADD(CURDATE(),INTERVAL 21 DAY),'Includes installation in Erbil.'),
(2,6,6,'Hospital delivery robot pilot','USD','accepted',40000,0,0,0,0,40000,DATE_ADD(CURDATE(),INTERVAL 30 DAY),'Pilot: one robot, two floors.'),
(3,3,3,'Parcel sorting automation','USD','draft',25000,10,2500,0,0,22500,DATE_ADD(CURDATE(),INTERVAL 14 DAY),'Draft — awaiting conveyor data.');

INSERT IGNORE INTO mv_crm_quotation_items (id,quotation_id,description,qty,unit_price,discount_pct,line_total,sort_order) VALUES
(1,1,'Industrial camera + lens',6,900,0,5400,0),
(2,1,'Edge AI computer',1,2800,0,2800,1),
(3,1,'Lighting + mounting',6,350,0,2100,2),
(4,1,'Software, training, installation',1,3900,0,3900,3),
(5,2,'Delivery robot (pilot unit)',1,32000,0,32000,0),
(6,2,'Mapping, docking, training',1,8000,0,8000,1),
(7,3,'Vision sorting cell',2,9000,0,18000,0),
(8,3,'Integration + commissioning',1,7000,0,7000,1);

-- ---------------- Seed: subscribers / campaigns ----------------
INSERT IGNORE INTO mv_crm_subscribers (id,email,name,lang,status,source,score,token) VALUES
(1,'aram.factory@example.com','ئارام حەسەن','ku','subscribed','lead',80,'seed-token-aram'),
(2,'sara@university.example','Sara Ahmed','en','subscribed','website',40,'seed-token-sara'),
(3,'mohammed@logistics.example','محمد علي','ar','subscribed','event',75,'seed-token-mohammed'),
(4,'ava@school.example','ئاڤا ڕەشید','ku','subscribed','website',35,'seed-token-ava'),
(5,'old@example.com','Old Subscriber','en','unsubscribed','website',0,'seed-token-old');

INSERT IGNORE INTO mv_crm_list_members (list_id,subscriber_id) VALUES
(1,1),(1,3),(2,2),(2,4),(3,2),(3,4),(4,1);

INSERT IGNORE INTO mv_crm_campaigns
(id,list_id,segment_id,name,subject_ku,subject_ar,subject_en,body_ku,body_ar,body_en,status) VALUES
(1,1,1,'Vision launch','کامێرای نوێی پشکنین گەیشت','وصلت كاميرا الفحص الجديدة','New inspection camera is here',
 'ئەم مانگە سیستەمی پشکنینی کوالێتی نوێمان تاقیکردەوە.','اختبرنا هذا الشهر نظام فحص جودة جديدًا.','This month we tested a new quality-inspection system.','draft'),
(2,3,NULL,'Course intake','کۆرسی ڕۆبۆتیک دەستپێدەکات','تبدأ دورة الروبوتات','Robotics course intake open',
 'تۆمارکردن بۆ کۆرسی نوێ کراوەیە.','التسجيل مفتوح للدورة الجديدة.','Registration is open for the new course.','draft');


-- ============================================================
-- MODULE: projects (modules/projects/schema.sql)
-- ============================================================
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


-- ============================================================
-- MODULE: hr (modules/hr/schema.sql)
-- ============================================================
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


-- ============================================================
-- MODULE: finance (modules/finance/schema.sql)
-- ============================================================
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


-- ============================================================
-- MODULE: support (modules/support/schema.sql)
-- ============================================================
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


-- ============================================================
-- MODULE: lms (modules/lms/schema.sql)
-- ============================================================
-- ============================================================
-- Mechavision LMS module — schema + seed
-- Import once:  mysql -u root mechavision < modules/lms/schema.sql
-- All tables prefixed mv_lms_, utf8mb4_unicode_ci, IF NOT EXISTS.
-- No passwords are stored anywhere in this module: students are
-- identified by email only; admins use the main site login.
-- ============================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS mv_lms_instructors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL DEFAULT '',
  email VARCHAR(160) NOT NULL DEFAULT '',
  specialty_ku VARCHAR(190) NOT NULL DEFAULT '',
  specialty_ar VARCHAR(190) NOT NULL DEFAULT '',
  specialty_en VARCHAR(190) NOT NULL DEFAULT '',
  bio_ku TEXT, bio_ar TEXT, bio_en TEXT,
  photo VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_courses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(120) NOT NULL DEFAULT '',
  instructor_id INT UNSIGNED NULL,
  title_ku VARCHAR(190) NOT NULL DEFAULT '',
  title_ar VARCHAR(190) NOT NULL DEFAULT '',
  title_en VARCHAR(190) NOT NULL DEFAULT '',
  desc_ku TEXT, desc_ar TEXT, desc_en TEXT,
  category VARCHAR(60) NOT NULL DEFAULT 'mechatronics',
  level ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
  price VARCHAR(60) NOT NULL DEFAULT '',
  image VARCHAR(255) NOT NULL DEFAULT '',
  duration_hours DECIMAL(6,1) NOT NULL DEFAULT 0,
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_lms_course_slug (slug),
  KEY idx_lms_course_status (status, sort_order),
  KEY idx_lms_course_instructor (instructor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_modules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id INT UNSIGNED NOT NULL,
  title_ku VARCHAR(190) NOT NULL DEFAULT '',
  title_ar VARCHAR(190) NOT NULL DEFAULT '',
  title_en VARCHAR(190) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  KEY idx_lms_module_course (course_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_lessons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id INT UNSIGNED NOT NULL,
  module_id INT UNSIGNED NULL,
  title_ku VARCHAR(190) NOT NULL DEFAULT '',
  title_ar VARCHAR(190) NOT NULL DEFAULT '',
  title_en VARCHAR(190) NOT NULL DEFAULT '',
  content_ku MEDIUMTEXT, content_ar MEDIUMTEXT, content_en MEDIUMTEXT,
  video_url VARCHAR(500) NOT NULL DEFAULT '',
  duration_min INT NOT NULL DEFAULT 10,
  is_preview TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_lms_lesson_course (course_id, sort_order),
  KEY idx_lms_lesson_module (module_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_enrollments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id INT UNSIGNED NOT NULL,
  student_name VARCHAR(120) NOT NULL DEFAULT '',
  student_email VARCHAR(160) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  status ENUM('active','completed','dropped') NOT NULL DEFAULT 'active',
  enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  completed_at TIMESTAMP NULL,
  UNIQUE KEY uq_lms_enroll (course_id, student_email),
  KEY idx_lms_enroll_email (student_email),
  KEY idx_lms_enroll_course (course_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_progress (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  enrollment_id INT UNSIGNED NOT NULL,
  lesson_id INT UNSIGNED NOT NULL,
  completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_lms_progress (enrollment_id, lesson_id),
  KEY idx_lms_progress_enroll (enrollment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_quizzes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id INT UNSIGNED NOT NULL,
  lesson_id INT UNSIGNED NULL,
  title_ku VARCHAR(190) NOT NULL DEFAULT '',
  title_ar VARCHAR(190) NOT NULL DEFAULT '',
  title_en VARCHAR(190) NOT NULL DEFAULT '',
  pass_percent INT NOT NULL DEFAULT 60,
  time_limit_min INT NOT NULL DEFAULT 0,
  max_attempts INT NOT NULL DEFAULT 3,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  KEY idx_lms_quiz_course (course_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_questions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quiz_id INT UNSIGNED NOT NULL,
  qtype ENUM('single','multiple','truefalse','short') NOT NULL DEFAULT 'single',
  question_ku TEXT, question_ar TEXT, question_en TEXT,
  options_json TEXT,
  correct_json TEXT,
  explanation_ku TEXT, explanation_ar TEXT, explanation_en TEXT,
  points INT NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  KEY idx_lms_question_quiz (quiz_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quiz_id INT UNSIGNED NOT NULL,
  enrollment_id INT UNSIGNED NOT NULL,
  score_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
  earned_points INT NOT NULL DEFAULT 0,
  total_points INT NOT NULL DEFAULT 0,
  passed TINYINT(1) NOT NULL DEFAULT 0,
  answers_json MEDIUMTEXT,
  started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  submitted_at TIMESTAMP NULL,
  KEY idx_lms_attempt_quiz (quiz_id, enrollment_id),
  KEY idx_lms_attempt_enroll (enrollment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_assignments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id INT UNSIGNED NOT NULL,
  lesson_id INT UNSIGNED NULL,
  title_ku VARCHAR(190) NOT NULL DEFAULT '',
  title_ar VARCHAR(190) NOT NULL DEFAULT '',
  title_en VARCHAR(190) NOT NULL DEFAULT '',
  desc_ku TEXT, desc_ar TEXT, desc_en TEXT,
  max_score INT NOT NULL DEFAULT 100,
  due_at DATETIME NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  KEY idx_lms_assign_course (course_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_submissions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  assignment_id INT UNSIGNED NOT NULL,
  enrollment_id INT UNSIGNED NOT NULL,
  answer_text MEDIUMTEXT,
  score DECIMAL(6,2) NULL,
  feedback TEXT,
  graded_at TIMESTAMP NULL,
  submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_lms_submission (assignment_id, enrollment_id),
  KEY idx_lms_sub_assign (assignment_id),
  KEY idx_lms_sub_enroll (enrollment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_certificates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  enrollment_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  student_name VARCHAR(120) NOT NULL DEFAULT '',
  student_email VARCHAR(160) NOT NULL DEFAULT '',
  verify_code VARCHAR(32) NOT NULL DEFAULT '',
  final_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
  status ENUM('valid','revoked') NOT NULL DEFAULT 'valid',
  issued_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_lms_cert_code (verify_code),
  UNIQUE KEY uq_lms_cert_enroll (enrollment_id),
  KEY idx_lms_cert_email (student_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_discussions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id INT UNSIGNED NOT NULL,
  author_name VARCHAR(120) NOT NULL DEFAULT '',
  author_email VARCHAR(160) NOT NULL DEFAULT '',
  title VARCHAR(190) NOT NULL DEFAULT '',
  body TEXT,
  is_pinned TINYINT(1) NOT NULL DEFAULT 0,
  is_hidden TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_lms_disc_course (course_id, is_pinned, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lms_discussion_replies (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  discussion_id INT UNSIGNED NOT NULL,
  author_name VARCHAR(120) NOT NULL DEFAULT '',
  author_email VARCHAR(160) NOT NULL DEFAULT '',
  body TEXT,
  is_hidden TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_lms_reply_disc (discussion_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- Seed: instructors ----------------
INSERT INTO mv_lms_instructors (id, name, specialty_ku, specialty_ar, specialty_en, bio_ku, bio_ar, bio_en, sort_order)
VALUES
 (1, 'Suhaib Kh Shakir',
  'مێکاترۆنیکس و بینینی کۆمپیوتەر', 'الميكاترونكس ورؤية الحاسوب', 'Mechatronics & Computer Vision',
  'دامەزرێنەری مێکافیژن. ئامێر دروست دەکات کە دەبینن.',
  'مؤسس ميكافيجن. يبني آلات ترى.',
  'Founder of Mechavision. Builds machines that see.', 1),
 (2, 'Mechavision Team',
  'ڕۆبۆتیک و ئۆتۆمەیشن', 'الروبوتات والأتمتة', 'Robotics & Automation',
  'تیمی مێکافیژن وانەکان بە نموونەی ڕاستەقینە ئامادە دەکات.',
  'فريق ميكافيجن يعدّ الدروس بأمثلة واقعية.',
  'The Mechavision team prepares lessons with real examples.', 2)
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- ---------------- Seed: courses ----------------
INSERT INTO mv_lms_courses
 (id, slug, instructor_id, title_ku, title_ar, title_en, desc_ku, desc_ar, desc_en,
  category, level, price, duration_hours, status, sort_order)
VALUES
 (1, 'mechatronics-foundations', 1,
  'بنەماکانی مێکاترۆنیکس', 'أساسيات الميكاترونكس', 'Mechatronics Foundations',
  'سێنسەر، ئەکتوەیتەر، مایکرۆکۆنتڕۆڵەر و کۆنترۆڵ — لە سفرەوە تا سیستەمێکی کارا.',
  'الحساسات والمشغلات والمتحكمات والتحكم — من الصفر إلى نظام يعمل.',
  'Sensors, actuators, microcontrollers and control — from zero to a working system.',
  'mechatronics', 'beginner', '', 6.0, 'published', 1),
 (2, 'computer-vision-machines-that-see', 1,
  'بینینی کۆمپیوتەر: ئامێرەکان دەبینن', 'رؤية الحاسوب: آلات ترى', 'Computer Vision: Machines That See',
  'کامێرا، پرۆسێسکردنی وێنە و دۆزینەوەی شتەکان بە OpenCV و مۆدێلی زیرەکی دەستکرد.',
  'الكاميرات ومعالجة الصور واكتشاف الأشياء بـ OpenCV ونماذج الذكاء الاصطناعي.',
  'Cameras, image processing and object detection with OpenCV and AI models.',
  'vision', 'intermediate', '', 8.0, 'published', 2),
 (3, 'robotics-arduino-to-arm', 2,
  'ڕۆبۆتیک: لە ئاردوینۆوە تا قۆڵی ڕۆبۆت', 'الروبوتات: من أردوينو إلى ذراع روبوت', 'Robotics: Arduino to Robot Arm',
  'مۆتۆری سێرڤۆ، کینیماتیک و کۆنترۆڵی قۆڵی ڕۆبۆت بە پراکتیکی.',
  'محركات السيرفو والحركية والتحكم بذراع روبوت عملياً.',
  'Servo motors, kinematics and practical robot-arm control.',
  'robotics', 'beginner', '', 5.0, 'published', 3)
ON DUPLICATE KEY UPDATE slug = VALUES(slug);

INSERT INTO mv_lms_modules (id, course_id, title_ku, title_ar, title_en, sort_order) VALUES
 (1, 1, 'دەستپێک', 'البداية', 'Getting started', 1),
 (2, 1, 'سێنسەر و ئەکتوەیتەر', 'الحساسات والمشغلات', 'Sensors & actuators', 2),
 (3, 2, 'بنەماکانی وێنە', 'أساسيات الصورة', 'Image basics', 1),
 (4, 2, 'دۆزینەوەی شتەکان', 'اكتشاف الأشياء', 'Object detection', 2),
 (5, 3, 'ئاردوینۆ و سێرڤۆ', 'أردوينو والسيرفو', 'Arduino & servos', 1)
ON DUPLICATE KEY UPDATE title_en = VALUES(title_en);

INSERT INTO mv_lms_lessons
 (id, course_id, module_id, title_ku, title_ar, title_en, content_ku, content_ar, content_en,
  video_url, duration_min, is_preview, sort_order)
VALUES
 (1, 1, 1, 'مێکاترۆنیکس چییە؟', 'ما هي الميكاترونكس؟', 'What is mechatronics?',
  'مێکاترۆنیکس یەکگرتنی میکانیک، ئەلیکترۆنیک و کۆمپیوتەرە. ئامێرێک دەبینێت (سێنسەر)، بیر دەکاتەوە (کۆنترۆڵەر) و دەجووڵێت (ئەکتوەیتەر).',
  'الميكاترونكس هي اندماج الميكانيك والإلكترونيات والحاسوب. الآلة تحسّ وتفكّر وتتحرك.',
  'Mechatronics merges mechanics, electronics and computing. A machine senses, decides and acts.',
  '', 12, 1, 1),
 (2, 1, 1, 'مایکرۆکۆنتڕۆڵەرەکان', 'المتحكمات الدقيقة', 'Microcontrollers',
  'ئاردوینۆ و ESP32 مێشکی سیستەمەکەن. فێربە چۆن پینەکان دەخوێنیتەوە و دەنووسیت.',
  'أردوينو و ESP32 هما عقل النظام. تعلّم قراءة وكتابة الأطراف.',
  'Arduino and ESP32 are the brain of the system. Learn to read and write pins.',
  '', 18, 0, 2),
 (3, 1, 2, 'سێنسەرەکان: چاوی ئامێر', 'الحساسات: عين الآلة', 'Sensors: the eyes of the machine',
  'سێنسەری دووری، گەرمی و ڕووناکی. هەڵبژاردنی سێنسەری گونجاو نیوەی کارەکەیە.',
  'حساسات المسافة والحرارة والضوء. اختيار الحساس المناسب نصف العمل.',
  'Distance, temperature and light sensors. Choosing the right sensor is half the job.',
  '', 20, 0, 3),
 (4, 1, 2, 'مۆتۆر و ئەکتوەیتەر', 'المحركات والمشغلات', 'Motors & actuators',
  'مۆتۆری DC، سێرڤۆ و ستێپەر — جیاوازییەکانیان و کەی هەریەکەیان بەکاردێت.',
  'محركات DC والسيرفو والخطوة — فروقها ومتى يُستخدم كل منها.',
  'DC, servo and stepper motors — their differences and when to use each.',
  '', 22, 0, 4),
 (5, 2, 3, 'وێنە وەک ژمارە', 'الصورة كأرقام', 'An image is numbers',
  'هەر پیکسڵێک ژمارەیە. ڕەنگ، ڕەشوسپی و فلتەرەکان لە بنەڕەتدا بیرکارین.',
  'كل بكسل رقم. اللون والتدرج الرمادي والفلاتر رياضيات في الأساس.',
  'Every pixel is a number. Colour, grayscale and filters are mathematics underneath.',
  '', 15, 1, 1),
 (6, 2, 3, 'OpenCV بە پراکتیکی', 'OpenCV عملياً', 'OpenCV in practice',
  'خوێندنەوەی وێنە و ڤیدیۆ، گۆڕینی قەبارە و دۆزینەوەی لێوارەکان (Canny).',
  'قراءة الصور والفيديو وتغيير الحجم واكتشاف الحواف (Canny).',
  'Reading images and video, resizing, and edge detection with Canny.',
  '', 25, 0, 2),
 (7, 2, 4, 'دۆزینەوەی شتەکان بە AI', 'اكتشاف الأشياء بالذكاء الاصطناعي', 'Object detection with AI',
  'مۆدێلی YOLO شتەکان لە ڤیدیۆی ڕاستەخۆدا دەدۆزێتەوە. لەسەر کامێرای خۆت تاقی بکەرەوە.',
  'نموذج YOLO يكتشف الأشياء في الفيديو المباشر. جرّبه على كاميرتك.',
  'YOLO models find objects in live video. Try it on your own camera.',
  '', 30, 0, 3),
 (8, 3, 5, 'یەکەم سێرڤۆت بجووڵێنە', 'حرّك أول سيرفو', 'Move your first servo',
  'بەستنەوەی سێرڤۆ بە ئاردوینۆ و کۆنترۆڵکردنی گۆشەکەی لە 0 تا 180 پلە.',
  'توصيل السيرفو بأردوينو والتحكم بزاويته من 0 إلى 180 درجة.',
  'Wire a servo to an Arduino and control its angle from 0 to 180 degrees.',
  '', 16, 1, 1),
 (9, 3, 5, 'کینیماتیکی قۆڵی ڕۆبۆت', 'حركية ذراع الروبوت', 'Robot arm kinematics',
  'چۆن گۆشەی جومگەکان دەبنە شوێنی دەستەکە — کینیماتیکی پێشەوە و دواوە.',
  'كيف تتحول زوايا المفاصل إلى موضع اليد — الحركية الأمامية والعكسية.',
  'How joint angles become hand position — forward and inverse kinematics.',
  '', 28, 0, 2)
ON DUPLICATE KEY UPDATE title_en = VALUES(title_en);

-- ---------------- Seed: quiz + questions (course 1) ----------------
INSERT INTO mv_lms_quizzes (id, course_id, title_ku, title_ar, title_en, pass_percent, time_limit_min, max_attempts, is_active, sort_order)
VALUES
 (1, 1, 'تاقیکردنەوەی بنەماکان', 'اختبار الأساسيات', 'Foundations quiz', 60, 10, 3, 1, 1),
 (2, 2, 'تاقیکردنەوەی بینین', 'اختبار الرؤية', 'Vision quiz', 60, 10, 3, 1, 1)
ON DUPLICATE KEY UPDATE title_en = VALUES(title_en);

-- options_json: [{"ku":"..","ar":"..","en":".."}, ...]  correct_json: [0-based indexes] or ["text"]
INSERT INTO mv_lms_questions
 (id, quiz_id, qtype, question_ku, question_ar, question_en, options_json, correct_json,
  explanation_ku, explanation_ar, explanation_en, points, sort_order)
VALUES
 (1, 1, 'single',
  'سێنسەر لە سیستەمی مێکاترۆنیکسدا چی دەکات؟', 'ماذا يفعل الحساس في نظام ميكاترونكس؟', 'What does a sensor do in a mechatronic system?',
  '[{"ku":"دەجووڵێت","ar":"يتحرك","en":"It moves"},{"ku":"دەبینێت / دەپێوێت","ar":"يحسّ / يقيس","en":"It senses / measures"},{"ku":"هەڵدەگرێت","ar":"يخزّن","en":"It stores data"}]',
  '[1]',
  'سێنسەر چاوی ئامێرەکەیە: دەپێوێت و زانیاری دەدات بە کۆنترۆڵەر.',
  'الحساس عين الآلة: يقيس ويعطي المعلومات للمتحكم.',
  'The sensor is the eye of the machine: it measures and feeds the controller.', 1, 1),
 (2, 1, 'single',
  'کامەیان ئەکتوەیتەرە؟', 'أيّها مشغّل؟', 'Which of these is an actuator?',
  '[{"ku":"سێنسەری گەرمی","ar":"حساس حرارة","en":"Temperature sensor"},{"ku":"مۆتۆری سێرڤۆ","ar":"محرك سيرفو","en":"Servo motor"},{"ku":"کامێرا","ar":"كاميرا","en":"Camera"}]',
  '[1]',
  'ئەکتوەیتەر بڕیارەکە دەگۆڕێت بۆ جووڵە — وەک مۆتۆر.',
  'المشغّل يحوّل القرار إلى حركة — كالمحرك.',
  'An actuator turns a decision into motion — like a motor.', 1, 2),
 (3, 1, 'truefalse',
  'ESP32 دەتوانێت بە Wi-Fi پەیوەندی بکات.', 'يمكن لـ ESP32 الاتصال بالواي فاي.', 'An ESP32 can connect over Wi-Fi.',
  '[{"ku":"ڕاست","ar":"صحيح","en":"True"},{"ku":"هەڵە","ar":"خطأ","en":"False"}]',
  '[0]',
  'ESP32 Wi-Fi و Bluetoothی لەخۆگرتووە.',
  'ESP32 يحتوي واي فاي وبلوتوث مدمجين.',
  'The ESP32 has built-in Wi-Fi and Bluetooth.', 1, 3),
 (4, 1, 'multiple',
  'کامانە بەشێکن لە مێکاترۆنیکس؟ (هەموو ڕاستەکان هەڵبژێرە)', 'ما أجزاء الميكاترونكس؟ (اختر كل الصحيح)', 'Which are parts of mechatronics? (choose all correct)',
  '[{"ku":"میکانیک","ar":"الميكانيك","en":"Mechanics"},{"ku":"ئەلیکترۆنیک","ar":"الإلكترونيات","en":"Electronics"},{"ku":"چێشتلێنان","ar":"الطبخ","en":"Cooking"},{"ku":"کۆمپیوتەر","ar":"الحاسوب","en":"Computing"}]',
  '[0,1,3]',
  'مێکاترۆنیکس = میکانیک + ئەلیکترۆنیک + کۆمپیوتەر.',
  'الميكاترونكس = ميكانيك + إلكترونيات + حاسوب.',
  'Mechatronics = mechanics + electronics + computing.', 2, 4),
 (5, 2, 'single',
  'پیکسڵ چییە؟', 'ما هو البكسل؟', 'What is a pixel?',
  '[{"ku":"بچووکترین خاڵی وێنە","ar":"أصغر نقطة في الصورة","en":"The smallest point of an image"},{"ku":"جۆرێک کامێرا","ar":"نوع كاميرا","en":"A type of camera"},{"ku":"فلتەرێک","ar":"فلتر","en":"A filter"}]',
  '[0]',
  'وێنە لە ملیۆنان پیکسڵ پێکدێت، هەریەکەیان ژمارەیە.',
  'الصورة تتكون من ملايين البكسلات، كل منها رقم.',
  'An image is millions of pixels, each one a number.', 1, 1),
 (6, 2, 'single',
  'YOLO بۆ چی بەکاردێت؟', 'لأي شيء يُستخدم YOLO؟', 'What is YOLO used for?',
  '[{"ku":"دۆزینەوەی شتەکان","ar":"اكتشاف الأشياء","en":"Object detection"},{"ku":"چاپکردن","ar":"الطباعة","en":"Printing"},{"ku":"دەنگ","ar":"الصوت","en":"Audio"}]',
  '[0]',
  'YOLO شتەکان لە وێنە و ڤیدیۆدا دەدۆزێتەوە.',
  'YOLO يكتشف الأشياء في الصور والفيديو.',
  'YOLO detects objects in images and video.', 1, 2)
ON DUPLICATE KEY UPDATE question_en = VALUES(question_en);

INSERT INTO mv_lms_assignments
 (id, course_id, title_ku, title_ar, title_en, desc_ku, desc_ar, desc_en, max_score, due_at, is_active, sort_order)
VALUES
 (1, 1,
  'پڕۆژەی یەکەم: ئاگادارکەرەوەی دووری', 'المشروع الأول: منبّه مسافة', 'Project 1: Distance alarm',
  'بە سێنسەری ئۆڵتراسۆنیک و بازەر ئاگادارکەرەوەیەک دروست بکە کە لە 20سم کەمتر دەنگ بدات. بەستەری ڤیدیۆ یان کۆدەکەت بنێرە.',
  'اصنع منبّهاً بحساس فوق صوتي وجرس يصدر صوتاً عند أقل من 20 سم. أرسل رابط فيديو أو الكود.',
  'Build an ultrasonic + buzzer alarm that sounds under 20 cm. Send a video link or your code.',
  100, NULL, 1, 1),
 (2, 2,
  'دۆزینەوەی ڕەنگ بە OpenCV', 'اكتشاف لون بـ OpenCV', 'Colour detection with OpenCV',
  'بەرنامەیەک بنووسە کە ڕەنگێک لە کامێراکەتدا بدۆزێتەوە و چوارچێوەی لەدەور بکێشێت.',
  'اكتب برنامجاً يكتشف لوناً في كاميرتك ويرسم إطاراً حوله.',
  'Write a program that finds one colour in your camera and draws a box around it.',
  100, NULL, 1, 1)
ON DUPLICATE KEY UPDATE title_en = VALUES(title_en);


-- ============================================================
-- MODULE: content (modules/content/schema.sql)
-- ============================================================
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


-- ============================================================
-- MODULE: lab (modules/lab/schema.sql)
-- ============================================================
-- Mechavision Lab module schema (MySQL 8 / MariaDB, utf8mb4)
-- Import once:  mysql -u USER -p DBNAME < schema.sql
-- Safe to re-run: CREATE TABLE IF NOT EXISTS + INSERT IGNORE on slug.
-- Seed metrics are published/approximate EXAMPLE figures (COCO val where
-- stated in the description) — measure on your own data before use.
-- Sensor rows describe SIMULATED channels for the dashboard demo; no real
-- sensor is connected by this module.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS mv_lab_models (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug          VARCHAR(80)  NOT NULL,
    name_ku       VARCHAR(160) NOT NULL DEFAULT '',
    name_ar       VARCHAR(160) NOT NULL DEFAULT '',
    name_en       VARCHAR(160) NOT NULL DEFAULT '',
    task          ENUM('detection','segmentation','pose','ocr','tracking','classification')
                  NOT NULL DEFAULT 'detection',
    architecture  VARCHAR(160) NOT NULL DEFAULT '',
    input_size    VARCHAR(40)  NOT NULL DEFAULT '',
    params_m      DECIMAL(8,2) NOT NULL DEFAULT 0,
    map50         DECIMAL(6,4) NOT NULL DEFAULT 0,
    map5095       DECIMAL(6,4) NOT NULL DEFAULT 0,
    precision_v   DECIMAL(6,4) NOT NULL DEFAULT 0,
    recall_v      DECIMAL(6,4) NOT NULL DEFAULT 0,
    latency_ms    DECIMAL(10,2) NOT NULL DEFAULT 0,
    fps           DECIMAL(10,2) NOT NULL DEFAULT 0,
    license       VARCHAR(80)  NOT NULL DEFAULT '',
    framework     VARCHAR(120) NOT NULL DEFAULT '',
    download_url  VARCHAR(500) NOT NULL DEFAULT '',
    desc_ku       TEXT NULL,
    desc_ar       TEXT NULL,
    desc_en       TEXT NULL,
    status        ENUM('active','draft') NOT NULL DEFAULT 'active',
    sort_order    INT NOT NULL DEFAULT 0,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mv_lab_models_slug (slug),
    KEY idx_mv_lab_models_task (task, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lab_datasets (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug              VARCHAR(80)  NOT NULL,
    name_ku           VARCHAR(200) NOT NULL DEFAULT '',
    name_ar           VARCHAR(200) NOT NULL DEFAULT '',
    name_en           VARCHAR(200) NOT NULL DEFAULT '',
    task              ENUM('detection','segmentation','pose','ocr','tracking','classification')
                      NOT NULL DEFAULT 'detection',
    images_count      BIGINT UNSIGNED NOT NULL DEFAULT 0,
    classes_count     INT UNSIGNED NOT NULL DEFAULT 0,
    annotations_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    size_mb           BIGINT UNSIGNED NOT NULL DEFAULT 0,
    license           VARCHAR(160) NOT NULL DEFAULT '',
    source_url        VARCHAR(500) NOT NULL DEFAULT '',
    desc_ku           TEXT NULL,
    desc_ar           TEXT NULL,
    desc_en           TEXT NULL,
    status            ENUM('active','draft') NOT NULL DEFAULT 'active',
    sort_order        INT NOT NULL DEFAULT 0,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mv_lab_datasets_slug (slug),
    KEY idx_mv_lab_datasets_task (task, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lab_demos (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug        VARCHAR(80)  NOT NULL,
    name_ku     VARCHAR(200) NOT NULL DEFAULT '',
    name_ar     VARCHAR(200) NOT NULL DEFAULT '',
    name_en     VARCHAR(200) NOT NULL DEFAULT '',
    demo_type   VARCHAR(40)  NOT NULL DEFAULT 'detection',
    model_id    INT UNSIGNED NULL,
    demo_url    VARCHAR(500) NOT NULL DEFAULT '',
    config_json TEXT NULL,
    desc_ku     TEXT NULL,
    desc_ar     TEXT NULL,
    desc_en     TEXT NULL,
    status      ENUM('active','draft') NOT NULL DEFAULT 'active',
    sort_order  INT NOT NULL DEFAULT 0,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mv_lab_demos_slug (slug),
    KEY idx_mv_lab_demos_model (model_id),
    CONSTRAINT fk_mv_lab_demos_model FOREIGN KEY (model_id)
        REFERENCES mv_lab_models (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lab_sensors (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug        VARCHAR(80)  NOT NULL,
    name_ku     VARCHAR(160) NOT NULL DEFAULT '',
    name_ar     VARCHAR(160) NOT NULL DEFAULT '',
    name_en     VARCHAR(160) NOT NULL DEFAULT '',
    sensor_type ENUM('temperature','vibration','current','voltage','humidity','pressure','other')
                NOT NULL DEFAULT 'temperature',
    unit        VARCHAR(20)  NOT NULL DEFAULT '',
    location    VARCHAR(200) NOT NULL DEFAULT '',
    warn_low    DECIMAL(12,4) NULL,
    warn_high   DECIMAL(12,4) NULL,
    crit_low    DECIMAL(12,4) NULL,
    crit_high   DECIMAL(12,4) NULL,
    sim_base    DECIMAL(12,4) NOT NULL DEFAULT 0,
    sim_amp     DECIMAL(12,4) NOT NULL DEFAULT 1,
    sim_period  INT UNSIGNED NOT NULL DEFAULT 60,
    status      ENUM('active','draft') NOT NULL DEFAULT 'active',
    sort_order  INT NOT NULL DEFAULT 0,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mv_lab_sensors_slug (slug),
    KEY idx_mv_lab_sensors_type (sensor_type, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lab_annotations (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    image_name  VARCHAR(255) NOT NULL DEFAULT '',
    label       VARCHAR(120) NOT NULL DEFAULT '',
    boxes_json  MEDIUMTEXT NULL,
    boxes_count INT UNSIGNED NOT NULL DEFAULT 0,
    annotator   VARCHAR(120) NOT NULL DEFAULT '',
    status      ENUM('new','reviewed','rejected') NOT NULL DEFAULT 'new',
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mv_lab_annotations_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_lab_calibrations (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(200) NOT NULL DEFAULT '',
    camera      VARCHAR(200) NOT NULL DEFAULT '',
    cols        INT UNSIGNED NOT NULL DEFAULT 9,
    rows_count  INT UNSIGNED NOT NULL DEFAULT 6,
    square_mm   DECIMAL(8,3) NOT NULL DEFAULT 25,
    fx          DECIMAL(14,4) NULL,
    fy          DECIMAL(14,4) NULL,
    cx          DECIMAL(14,4) NULL,
    cy          DECIMAL(14,4) NULL,
    rms_error   DECIMAL(10,5) NULL,
    notes       TEXT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mv_lab_calibrations_camera (camera)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ seeds

INSERT IGNORE INTO mv_lab_models
    (slug, name_ku, name_ar, name_en, task, architecture, input_size, params_m,
     map50, map5095, precision_v, recall_v, latency_ms, fps, license, framework,
     desc_ku, desc_ar, desc_en, sort_order)
VALUES
('yolov8n','YOLOv8n','YOLOv8n','YOLOv8n','detection','CSPDarknet + PAN','640×640',3.2,
 0.525,0.377,0.558,0.479,8,125,'AGPL-3.0','PyTorch / ONNX',
 'دەستنیشانکەرێکی بچووک بۆ ئامێرە لاوەکییەکان. ژمارەکان نموونەی COCOن — لەسەر داتای خۆت بیپێوە.',
 'كاشف صغير للأجهزة الطرفية. الأرقام أمثلة من COCO — تحقق على بياناتك.',
 'Nano detector for edge devices. Example COCO-val figures — verify on your data.',1),
('yolov8s','YOLOv8s','YOLOv8s','YOLOv8s','detection','CSPDarknet + PAN','640×640',11.2,
 0.611,0.449,0.643,0.563,16,62,'AGPL-3.0','PyTorch / ONNX',
 'دەستنیشانکەرێکی بچووک، هاوسەنگی باشی خێرایی و وردی. ژمارە نموونەیین.',
 'كاشف صغير بتوازن جيد بين السرعة والدقة. أرقام نموذجية.',
 'Small detector, good speed/accuracy balance. Example figures.',2),
('yolov8m-seg','YOLOv8m-seg','YOLOv8m-seg','YOLOv8m-seg','segmentation','CSPDarknet + PAN + proto','640×640',27.3,
 0.637,0.490,0.660,0.590,34,29,'AGPL-3.0','PyTorch / ONNX',
 'دابەشکردنی نموونەکان (ماسک بۆ هەر شتێک). ژمارە نموونەیین.',
 'تجزئة الحالات (قناع لكل شيء). أرقام نموذجية.',
 'Instance segmentation (mask per object). Example figures.',3),
('yolov8n-pose','YOLOv8n-pose','YOLOv8n-pose','YOLOv8n-pose','pose','CSPDarknet + keypoints','640×640',3.3,
 0.705,0.500,0.720,0.640,9,110,'AGPL-3.0','PyTorch / ONNX',
 'هەڵوێستی مرۆڤ بە ١٧ خاڵ (COCO). ژمارە نموونەیین.',
 'وضعية الإنسان بـ١٧ نقطة (COCO). أرقام نموذجية.',
 '17-keypoint human pose (COCO keypoints). Example figures.',4),
('mobilenetv3','MobileNetV3-Large','MobileNetV3-Large','MobileNetV3-Large','classification','Depthwise-separable CNN','224×224',5.4,
 0,0,0.752,0.752,5,200,'Apache-2.0','PyTorch / TFLite',
 'پۆلێنکەری وێنە؛ ستونی وردی top-1ی ImageNet نیشان دەدات (نموونە).',
 'مصنّف صور؛ عمود الدقة يعرض top-1 على ImageNet (مثال).',
 'Image classifier; precision column shows ImageNet top-1 (example).',5),
('easyocr','EasyOCR (CRNN)','EasyOCR (CRNN)','EasyOCR (CRNN)','ocr','CRAFT + CRNN','variable',12.0,
 0,0,0.860,0.820,120,8,'Apache-2.0','PyTorch',
 'دەستنیشانکردن و خوێندنەوەی دەق. ژمارە نموونەیین و بەپێی زمان دەگۆڕێن.',
 'كشف النص وقراءته. أرقام نموذجية وتعتمد على اللغة.',
 'Text detection + recognition. Example figures; language-dependent.',6);

INSERT IGNORE INTO mv_lab_datasets
    (slug, name_ku, name_ar, name_en, task, images_count, classes_count,
     annotations_count, size_mb, license, source_url, desc_ku, desc_ar, desc_en, sort_order)
VALUES
('coco-2017','COCO 2017','COCO 2017','COCO 2017','detection',118287,80,860001,19000,
 'CC BY 4.0 (images vary)','https://cocodataset.org',
 'شتی ڕۆژانە بە سندوق و ماسک و خاڵەوە. پێوەری ستانداردی دەستنیشانکردن.',
 'أشياء يومية بصناديق وأقنعة ونقاط. المعيار القياسي للكشف.',
 'Everyday objects with boxes, masks and keypoints. The standard detection benchmark.',1),
('voc-2012','Pascal VOC 2012','Pascal VOC 2012','Pascal VOC 2012','detection',17125,20,40158,2000,
 'Research use','http://host.robots.ox.ac.uk/pascal/VOC/',
 'داتاسێتی کلاسیکی ٢٠ پۆل، باشە بۆ فێرکردن.',
 'مجموعة كلاسيكية بـ٢٠ فئة، جيدة للتعليم.',
 'Classic 20-class detection/segmentation set, good for teaching.',2),
('kitti','KITTI','KITTI','KITTI','detection',14999,8,80256,12000,
 'CC BY-NC-SA 3.0','https://www.cvlibs.net/datasets/kitti/',
 'دیمەنی لێخوڕین: ئۆتۆمبێل، پیادە، پاسکیل، ستێریۆ و LiDAR.',
 'مشاهد قيادة: سيارات ومشاة ودراجات وستيريو وLiDAR.',
 'Driving scenes: cars, pedestrians, cyclists, stereo + LiDAR.',3),
('imagenet','ImageNet-1k','ImageNet-1k','ImageNet-1k','classification',1281167,1000,1281167,150000,
 'Research, non-commercial','https://www.image-net.org',
 'پێوەری پۆلێنکردن؛ زۆربەی مۆدێلەکان لەسەری ڕاهێنراون.',
 'معيار التصنيف؛ معظم النماذج مُدرّبة عليه مسبقاً.',
 'The classification benchmark; most backbones are pretrained on it.',4),
('mechavision-field','داتاسێتی مەیدانی میکافیژن (پلانکراو)','مجموعة ميكافيجن الميدانية (مخطط لها)',
 'Mechavision field set (planned)','detection',0,6,0,0,'Internal','',
 'داتاسێتێکی ناوخۆیی پلانکراو (وۆرکشۆپ/شوێنی کار) کە بە ئامرازی نیشانەکردنەکە کۆدەکرێتەوە. هێشتا کۆنەکراوەتەوە.',
 'مجموعة محلية مخطط لها (ورشة/موقع عمل) تُجمع بأداة التعليق أعلاه. لم تُجمع بعد.',
 'Planned local dataset (workshop / site scenes) to collect with the annotation tool. Not collected yet.',5);

INSERT IGNORE INTO mv_lab_demos
    (slug, name_ku, name_ar, name_en, demo_type, model_id, demo_url,
     desc_ku, desc_ar, desc_en, sort_order)
VALUES
('detection-sim','دەستنیشانکردنی شتەکان (هاوشێوەکراو)','كشف الأشياء (محاكاة)',
 'Object detection (simulated)','detection',
 (SELECT id FROM mv_lab_models WHERE slug = 'yolov8n'),'#demos',
 'دیمەنێکی دروستکراو بە سندوق و متمانەی هاوشێوەکراو. شێوازی دەرهاویشتە نیشان دەدات، مۆدێلی ڕاستەقینە نییە.',
 'مشهد مُنشأ بصناديق وثقة محاكاة. يعرض شكل المخرجات، ليس نموذجاً حقيقياً.',
 'Synthetic scene with simulated boxes + confidence. Shows output shape, not a real model.',1),
('annotation','ئامرازی نیشانەکردن','أداة التعليق','Annotation tool','annotation',NULL,'#annotate',
 'لە وێبگەڕەکەتدا لەسەر وێنەی خۆت سندوق بکێشە و COCO/YOLO دەربهێنە.',
 'ارسم صناديق على صورتك في المتصفح وصدّر COCO/YOLO.',
 'Draw boxes on your own image in the browser and export COCO/YOLO JSON.',2),
('arm-ik','هاوشێوەسازی IKی قۆڵی ڕۆبۆت','محاكاة IK لذراع الروبوت','Robot arm IK simulator',
 'robotics',NULL,'#arm',
 'قۆڵی ٢–٣ بەستەر، IKی شیکاری، ئامانجەکە ڕابکێشە.',
 'ذراع بوصْلتين أو ثلاث، IK تحليلي، اسحب الهدف.',
 '2–3 link planar arm, analytic inverse kinematics, drag the target.',3),
('sensor-dash','داشبۆردی هەستەوەر (هاوشێوەکراو)','لوحة الحساسات (محاكاة)',
 'Sensor dashboard (simulated)','sensors',NULL,'#sensors',
 'گرافی گەرمی/لەرینەوە/تەزوو بە ئاگادارکردنەوەی ئاست، داتای هاوشێوەکراو.',
 'رسوم حرارة/اهتزاز/تيار مع تنبيهات عتبة، بيانات محاكاة.',
 'Temperature / vibration / current charts with threshold alerts, simulated data.',4);

INSERT IGNORE INTO mv_lab_sensors
    (slug, name_ku, name_ar, name_en, sensor_type, unit, location,
     warn_low, warn_high, crit_low, crit_high, sim_base, sim_amp, sim_period, sort_order)
VALUES
('motor-temp','پلەی گەرمی مۆتۆر','حرارة المحرك','Motor temperature','temperature','°C',
 'Arm joint 1 (simulated)',NULL,70,NULL,85,58,9,60,1),
('arm-vibration','لەرینەوەی قۆڵ','اهتزاز الذراع','Arm vibration','vibration','mm/s',
 'End effector (simulated)',NULL,4.5,NULL,7.1,2.6,1.6,45,2),
('motor-current','تەزووی مۆتۆر','تيار المحرك','Motor current','current','A',
 'Joint 1 driver (simulated)',NULL,6.0,NULL,8.0,3.8,1.9,38,3),
('cabinet-humidity','شێی کابینە','رطوبة الخزانة','Cabinet humidity','humidity','%RH',
 'Control cabinet (simulated)',25,65,15,80,46,14,90,4);

INSERT IGNORE INTO mv_lab_calibrations
    (id, name, camera, cols, rows_count, square_mm, notes)
VALUES
(1,'Example profile — replace with real calibration','Example camera (not calibrated yet)',
 9,6,25,'Placeholder row showing the shape of a saved profile. fx/fy/cx/cy and RMS are empty until a real OpenCV calibration is run and entered in admin.');


-- ============================================================
-- MODULE: system (modules/system/schema.sql)
-- ============================================================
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


-- ============================================================
-- MODULE: community (modules/community/schema.sql)
-- ============================================================
-- Mechavision Community module — schema
-- Import into the existing Mechavision database (same DB as database.sql).
-- All tables are prefixed mv_com_ and use utf8mb4_unicode_ci so Kurdish
-- Sorani, Arabic and English text sort and compare correctly.
-- Safe to re-run: CREATE TABLE IF NOT EXISTS + INSERT IGNORE seeds.
-- NO member accounts are seeded — there are no default passwords.
-- Members register through modules/community/index.php?view=register
-- and passwords are stored only as password_hash() values.

SET NAMES utf8mb4;

-- Members: local community accounts (separate from platform admins)
CREATE TABLE IF NOT EXISTS mv_com_members (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, username VARCHAR(30) NOT NULL,
    display_name VARCHAR(120) NOT NULL DEFAULT '', email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL, bio VARCHAR(500) NOT NULL DEFAULT '',
    points INT NOT NULL DEFAULT 0, level TINYINT UNSIGNED NOT NULL DEFAULT 1,
    role ENUM('member','moderator') NOT NULL DEFAULT 'member', status ENUM('active','banned') NOT NULL DEFAULT 'active',
    muted_until DATETIME NULL DEFAULT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at  DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_com_members_username (username),
    UNIQUE KEY uq_com_members_email (email),
    KEY idx_com_members_points (points),
    KEY idx_com_members_status (status),
    KEY idx_com_members_last_seen (last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Forum categories (trilingual names/descriptions)
CREATE TABLE IF NOT EXISTS mv_com_categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, slug VARCHAR(120) NOT NULL,
    name_ku VARCHAR(190) NOT NULL DEFAULT '', name_ar VARCHAR(190) NOT NULL DEFAULT '',
    name_en VARCHAR(190) NOT NULL DEFAULT '', description_ku VARCHAR(500) NOT NULL DEFAULT '', description_ar VARCHAR(500) NOT NULL DEFAULT '',
    description_en VARCHAR(500) NOT NULL DEFAULT '', icon VARCHAR(16) NOT NULL DEFAULT '◉',
    sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_com_categories_slug (slug),
    KEY idx_com_categories_sort (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Forum topics
CREATE TABLE IF NOT EXISTS mv_com_topics (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, category_id INT UNSIGNED NOT NULL,
    member_id INT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL,
    body TEXT NOT NULL, status ENUM('open','locked','hidden') NOT NULL DEFAULT 'open',
    is_pinned TINYINT(1) NOT NULL DEFAULT 0, views INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL DEFAULT NULL,
    last_post_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_com_topics_category (category_id),
    KEY idx_com_topics_member (member_id),
    KEY idx_com_topics_status (status),
    KEY idx_com_topics_last_post (last_post_at),
    CONSTRAINT fk_com_topics_category FOREIGN KEY (category_id)
        REFERENCES mv_com_categories (id) ON DELETE CASCADE,
    CONSTRAINT fk_com_topics_member FOREIGN KEY (member_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Forum replies (posts inside a topic)
CREATE TABLE IF NOT EXISTS mv_com_posts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, topic_id INT UNSIGNED NOT NULL,
    member_id INT UNSIGNED NOT NULL, body TEXT NOT NULL,
    status ENUM('visible','hidden') NOT NULL DEFAULT 'visible', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_com_posts_topic (topic_id),
    KEY idx_com_posts_member (member_id),
    KEY idx_com_posts_status (status),
    CONSTRAINT fk_com_posts_topic FOREIGN KEY (topic_id)
        REFERENCES mv_com_topics (id) ON DELETE CASCADE,
    CONSTRAINT fk_com_posts_member FOREIGN KEY (member_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Likes on topics OR posts (exactly one target per row)
CREATE TABLE IF NOT EXISTS mv_com_likes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, member_id INT UNSIGNED NOT NULL,
    topic_id INT UNSIGNED NULL DEFAULT NULL, post_id INT UNSIGNED NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_com_likes_topic (member_id, topic_id),
    UNIQUE KEY uq_com_likes_post (member_id, post_id),
    KEY idx_com_likes_topic (topic_id),
    KEY idx_com_likes_post (post_id),
    CONSTRAINT fk_com_likes_member FOREIGN KEY (member_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE,
    CONSTRAINT fk_com_likes_topic FOREIGN KEY (topic_id)
        REFERENCES mv_com_topics (id) ON DELETE CASCADE,
    CONSTRAINT fk_com_likes_post FOREIGN KEY (post_id)
        REFERENCES mv_com_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Badges catalogue (codes mirror com_badge_rules() in lib.php)
CREATE TABLE IF NOT EXISTS mv_com_badges (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, code VARCHAR(60) NOT NULL,
    name_ku VARCHAR(120) NOT NULL DEFAULT '', name_ar VARCHAR(120) NOT NULL DEFAULT '',
    name_en VARCHAR(120) NOT NULL DEFAULT '', description_ku VARCHAR(300) NOT NULL DEFAULT '', description_ar VARCHAR(300) NOT NULL DEFAULT '',
    description_en VARCHAR(300) NOT NULL DEFAULT '', icon VARCHAR(16) NOT NULL DEFAULT '◉',
    is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_com_badges_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_com_member_badges (
    member_id INT UNSIGNED NOT NULL, badge_id INT UNSIGNED NOT NULL,
    awarded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (member_id, badge_id),
    KEY idx_com_member_badges_badge (badge_id),
    CONSTRAINT fk_com_mb_member FOREIGN KEY (member_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE,
    CONSTRAINT fk_com_mb_badge FOREIGN KEY (badge_id)
        REFERENCES mv_com_badges (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Points ledger (every award/deduction is auditable)
CREATE TABLE IF NOT EXISTS mv_com_points_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, member_id INT UNSIGNED NOT NULL,
    action VARCHAR(60) NOT NULL, points INT NOT NULL DEFAULT 0,
    note VARCHAR(190) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_com_points_member (member_id),
    KEY idx_com_points_action (action),
    KEY idx_com_points_created (created_at),
    CONSTRAINT fk_com_points_member FOREIGN KEY (member_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Groups + membership + group wall posts
CREATE TABLE IF NOT EXISTS mv_com_groups (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, slug VARCHAR(120) NOT NULL,
    owner_id INT UNSIGNED NOT NULL, name VARCHAR(160) NOT NULL,
    description VARCHAR(800) NOT NULL DEFAULT '', status ENUM('active','hidden') NOT NULL DEFAULT 'active',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_com_groups_slug (slug),
    KEY idx_com_groups_owner (owner_id),
    KEY idx_com_groups_status (status),
    CONSTRAINT fk_com_groups_owner FOREIGN KEY (owner_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_com_group_members (
    group_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL,
    role ENUM('member','admin') NOT NULL DEFAULT 'member', joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (group_id, member_id),
    KEY idx_com_gm_member (member_id),
    CONSTRAINT fk_com_gm_group FOREIGN KEY (group_id)
        REFERENCES mv_com_groups (id) ON DELETE CASCADE,
    CONSTRAINT fk_com_gm_member FOREIGN KEY (member_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_com_group_posts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, group_id INT UNSIGNED NOT NULL,
    member_id INT UNSIGNED NOT NULL, body TEXT NOT NULL,
    status ENUM('visible','hidden') NOT NULL DEFAULT 'visible', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_com_gp_group (group_id),
    KEY idx_com_gp_member (member_id),
    CONSTRAINT fk_com_gp_group FOREIGN KEY (group_id)
        REFERENCES mv_com_groups (id) ON DELETE CASCADE,
    CONSTRAINT fk_com_gp_member FOREIGN KEY (member_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Polls + options + one vote per member per poll
CREATE TABLE IF NOT EXISTS mv_com_polls (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, member_id INT UNSIGNED NOT NULL,
    question VARCHAR(300) NOT NULL, status ENUM('open','closed','hidden') NOT NULL DEFAULT 'open',
    ends_at DATETIME NULL DEFAULT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_com_polls_member (member_id),
    KEY idx_com_polls_status (status),
    CONSTRAINT fk_com_polls_member FOREIGN KEY (member_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_com_poll_options (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, poll_id INT UNSIGNED NOT NULL,
    label VARCHAR(190) NOT NULL, sort_order INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_com_po_poll (poll_id),
    CONSTRAINT fk_com_po_poll FOREIGN KEY (poll_id)
        REFERENCES mv_com_polls (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_com_poll_votes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, poll_id INT UNSIGNED NOT NULL,
    option_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_com_poll_votes_member (poll_id, member_id),
    KEY idx_com_pv_option (option_id),
    KEY idx_com_pv_member (member_id),
    CONSTRAINT fk_com_pv_poll FOREIGN KEY (poll_id)
        REFERENCES mv_com_polls (id) ON DELETE CASCADE,
    CONSTRAINT fk_com_pv_option FOREIGN KEY (option_id)
        REFERENCES mv_com_poll_options (id) ON DELETE CASCADE,
    CONSTRAINT fk_com_pv_member FOREIGN KEY (member_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Community events (extended: capacity, location, RSVP states)
CREATE TABLE IF NOT EXISTS mv_com_events (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, member_id INT UNSIGNED NOT NULL,
    title VARCHAR(190) NOT NULL, description TEXT NOT NULL,
    location VARCHAR(190) NOT NULL DEFAULT '', starts_at DATETIME NOT NULL,
    ends_at DATETIME NULL DEFAULT NULL, capacity INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('active','hidden','cancelled') NOT NULL DEFAULT 'active', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_com_events_member (member_id),
    KEY idx_com_events_starts (starts_at),
    KEY idx_com_events_status (status),
    CONSTRAINT fk_com_events_member FOREIGN KEY (member_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_com_event_rsvps (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, event_id INT UNSIGNED NOT NULL,
    member_id INT UNSIGNED NOT NULL, status ENUM('yes','maybe','no') NOT NULL DEFAULT 'yes',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_com_rsvp_member (event_id, member_id),
    KEY idx_com_rsvp_member (member_id),
    CONSTRAINT fk_com_rsvp_event FOREIGN KEY (event_id)
        REFERENCES mv_com_events (id) ON DELETE CASCADE,
    CONSTRAINT fk_com_rsvp_member FOREIGN KEY (member_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Private messages (lite): 1-to-1 between members, soft delete per side
CREATE TABLE IF NOT EXISTS mv_com_messages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, sender_id INT UNSIGNED NOT NULL,
    recipient_id INT UNSIGNED NOT NULL, body TEXT NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0, deleted_by_sender TINYINT(1) NOT NULL DEFAULT 0,
    deleted_by_recipient TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_com_msg_sender (sender_id),
    KEY idx_com_msg_recipient (recipient_id),
    KEY idx_com_msg_pair (sender_id, recipient_id),
    CONSTRAINT fk_com_msg_sender FOREIGN KEY (sender_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE,
    CONSTRAINT fk_com_msg_recipient FOREIGN KEY (recipient_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Moderation reports (topic / post / group post / message)
CREATE TABLE IF NOT EXISTS mv_com_reports (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT, reporter_id INT UNSIGNED NOT NULL, target_type ENUM('topic','post','group_post','message') NOT NULL,
    target_id INT UNSIGNED NOT NULL, reason VARCHAR(500) NOT NULL DEFAULT '',
    status ENUM('open','resolved','dismissed') NOT NULL DEFAULT 'open', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_com_reports_status (status),
    KEY idx_com_reports_target (target_type, target_id),
    CONSTRAINT fk_com_reports_reporter FOREIGN KEY (reporter_id)
        REFERENCES mv_com_members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seeds: categories (ku / ar / en)
INSERT IGNORE INTO mv_com_categories
    (slug, name_ku, name_ar, name_en, description_ku, description_ar, description_en, icon, sort_order)
VALUES
    ('announcements',
     'ڕاگەیاندنەکان', 'الإعلانات', 'Announcements',
     'هەواڵ و ڕاگەیاندنی فەرمیی تیمی مێکافیژن',
     'أخبار وإعلانات فريق ميكافيجن الرسمية',
     'Official Mechavision team news and announcements', '📣', 1),
    ('mechatronics',
     'میکاترۆنیک و ڕۆبۆتیک', 'الميكاترونيات والروبوتات', 'Mechatronics & Robotics',
     'مۆتۆر، کۆنتڕۆڵ، هەستەوەر و دروستکردنی ئامێر',
     'المحركات والتحكم والحساسات وبناء الآلات',
     'Motors, control, sensors and building machines', '⚙', 2),
    ('ai-vision',
     'بینینی دەستکرد', 'الرؤية الحاسوبية', 'AI Vision',
     'کامێرا، ناسینەوەی شتەکان و زیرەکیی دەستکرد',
     'الكاميرات والتعرف على الأشياء والذكاء الاصطناعي',
     'Cameras, object recognition and artificial intelligence', '◉', 3),
    ('programming',
     'بەرنامەسازی', 'البرمجة', 'Programming',
     'کۆد، وێب، ئەپ و ئۆتۆمەیشن',
     'الكود والويب والتطبيقات والأتمتة',
     'Code, web, apps and automation', '⌨', 4),
    ('projects',
     'پڕۆژەکانمان', 'مشاريعنا', 'Show Your Project',
     'پڕۆژەکەت پیشان بدە و ڕای کۆمەڵگە وەربگرە',
     'اعرض مشروعك واحصل على آراء المجتمع',
     'Show your project and get community feedback', '⬢', 5),
    ('study',
     'خوێندن و یارمەتی', 'الدراسة والمساعدة', 'Study Help',
     'پرسیاری وانەکان، تاقیکردنەوە و فێربوون پێکەوە',
     'أسئلة الدروس والامتحانات والتعلم معًا',
     'Course questions, exams and learning together', '✎', 6),
    ('ideas',
     'بیرۆکە و پێشنیار', 'الأفكار والاقتراحات', 'Ideas & Suggestions',
     'بیرۆکەی نوێ بۆ مێکافیژن و کۆمەڵگەکە',
     'أفكار جديدة لميكافيجن والمجتمع',
     'New ideas for Mechavision and the community', '✦', 7),
    ('general',
     'گفتوگۆی گشتی', 'نقاش عام', 'General Talk',
     'هەر بابەتێکی تر — بە ڕێزەوە',
     'أي موضوع آخر — باحترام',
     'Anything else — with respect', '☕', 8);

-- Seeds: badges (codes must match com_badge_rules() in lib.php)
INSERT IGNORE INTO mv_com_badges
    (code, name_ku, name_ar, name_en, description_ku, description_ar, description_en, icon)
VALUES
    ('first_topic', 'یەکەم بابەت', 'أول موضوع', 'First Topic',
     'یەکەم بابەتی خۆتت بڵاوکردەوە', 'نشرت أول موضوع لك', 'You published your first topic', '◉'),
    ('topic_10', 'دەستپێکەری گفتوگۆ', 'مُشعل النقاش', 'Discussion Starter',
     '١٠ بابەتت بڵاوکردەوە', 'نشرت ١٠ مواضيع', 'You published 10 topics', '⬢'),
    ('topic_50', 'دەنگی کۆمەڵگە', 'صوت المجتمع', 'Voice of the Community',
     '٥٠ بابەتت بڵاوکردەوە', 'نشرت ٥٠ موضوعًا', 'You published 50 topics', '⬣'),
    ('first_reply', 'یەکەم وەڵام', 'أول رد', 'First Reply',
     'یەکەم وەڵامی خۆتت دا', 'كتبت أول رد لك', 'You wrote your first reply', '↩'),
    ('reply_25', 'یارمەتیدەر', 'المساعد', 'Helper',
     '٢٥ وەڵامت داوە', 'كتبت ٢٥ ردًا', 'You wrote 25 replies', '✦'),
    ('reply_100', 'پاڵپشتی کۆمەڵگە', 'عمود المجتمع', 'Community Pillar',
     '١٠٠ وەڵامت داوە', 'كتبت ١٠٠ رد', 'You wrote 100 replies', '✧'),
    ('liked_10', 'خۆشەویست', 'المحبوب', 'Well Liked',
     '١٠ بەدڵبوونت وەرگرتووە', 'حصلت على ١٠ إعجابات', 'You received 10 likes', '♥'),
    ('liked_50', 'ئەستێرەی کۆمەڵگە', 'نجم المجتمع', 'Community Star',
     '٥٠ بەدڵبوونت وەرگرتووە', 'حصلت على ٥٠ إعجابًا', 'You received 50 likes', '❤'),
    ('voter_10', 'دەنگدەری چالاک', 'المصوّت النشط', 'Active Voter',
     'لە ١٠ ڕاپرسیدا دەنگت داوە', 'صوّتّ في ١٠ استطلاعات', 'You voted in 10 polls', '☑'),
    ('event_5', 'بەشداربووی ڕووداو', 'حاضر الفعاليات', 'Event Regular',
     'بۆ ٥ ڕووداو بەشداریت تۆمارکردووە', 'سجلت حضورك في ٥ فعاليات', 'You RSVP’d yes to 5 events', '⚑'),
    ('group_3', 'ئەندامی تیم', 'عضو الفريق', 'Team Player',
     'بەشداریی ٣ گرووپت کردووە', 'انضممت إلى ٣ مجموعات', 'You joined 3 groups', '⚇'),
    ('points_500', 'کۆکەرەوەی خاڵ', 'جامع النقاط', 'Point Collector',
     '٥٠٠ خاڵت کۆکردەوە', 'جمعت ٥٠٠ نقطة', 'You collected 500 points', '◆'),
    ('points_2000', 'مامۆستای خاڵ', 'أستاذ النقاط', 'Point Master',
     '٢٠٠٠ خاڵت کۆکردەوە', 'جمعت ٢٠٠٠ نقطة', 'You collected 2000 points', '◇'),
    ('veteran_365', 'کۆنەئەندام', 'العضو المخضرم', 'Veteran',
     'ساڵێکە ئەندامیت', 'عضو منذ سنة', 'Member for one year', '♛'),
    ('early_member', 'ئەندامی سەرەتایی', 'العضو المؤسس', 'Early Member',
     'لە یەکەم ٥٠ ئەندامەکەیت', 'من أول ٥٠ عضوًا', 'Among the first 50 members', '☀');

-- Seed: one pinned welcome topic per language is NOT inserted here,
-- because topics need a real member author and no member accounts are
-- seeded (no default passwords). After registering, an admin/moderator
-- can create the welcome topic from the forum UI and pin it in
-- modules/community/admin.php.


-- ============================================================
-- MODULE: tools (modules/tools/schema.sql)
-- ============================================================
-- Mechavision Tools module schema (MySQL 8 / MariaDB 10.4+).
-- Import once:  mysql -u USER -p DBNAME < schema.sql
-- Safe to re-run: tables use IF NOT EXISTS, seeds use INSERT IGNORE,
-- so an admin's enable/disable choices are never overwritten.
-- All tools work WITHOUT these tables; they only power saved history,
-- usage statistics and the admin enable/disable switches.

CREATE TABLE IF NOT EXISTS mv_tool_registry (
  tool_id    VARCHAR(40)  NOT NULL,
  category   VARCHAR(30)  NOT NULL DEFAULT 'dev',
  name_en    VARCHAR(120) NOT NULL DEFAULT '',
  name_ku    VARCHAR(160) NOT NULL DEFAULT '',
  name_ar    VARCHAR(160) NOT NULL DEFAULT '',
  is_enabled TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order INT          NOT NULL DEFAULT 0,
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (tool_id),
  KEY idx_mv_tool_registry_category (category, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mv_tool_history (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tool_id    VARCHAR(40)  NOT NULL,
  summary    VARCHAR(500) NOT NULL,
  lang       CHAR(2)      NOT NULL DEFAULT 'ku',
  ip_hash    CHAR(64)     NOT NULL DEFAULT '',
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mv_tool_history_tool (tool_id, created_at),
  KEY idx_mv_tool_history_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed the tool registry (ku / ar / en names). INSERT IGNORE keeps
-- existing rows (and their is_enabled state) untouched on re-import.
INSERT IGNORE INTO mv_tool_registry
  (tool_id, category, name_en, name_ku, name_ar, is_enabled, sort_order) VALUES
  ('ohm', 'electrical', 'Ohm''s Law & Power', 'یاسای ئۆم و توانا', 'قانون أوم والقدرة', 1, 10),
  ('divider', 'electrical', 'Voltage Divider', 'دابەشکەری ڤۆڵتیە', 'مقسّم الجهد', 1, 20),
  ('led', 'electrical', 'LED Resistor', 'بەرگری LED', 'مقاومة LED', 1, 30),
  ('resistor', 'electrical', 'Resistor Colour Codes', 'کۆدی ڕەنگی بەرگری', 'أكواد ألوان المقاومة', 1, 40),
  ('wire', 'electrical', 'Wire Gauge / Ampacity', 'ئەستووری وایەر', 'مقياس السلك', 1, 50),
  ('battery', 'electrical', 'Battery Life', 'تەمەنی پاتری', 'عمر البطارية', 1, 60),
  ('torque', 'mechanical', 'Torque · Power · RPM', 'تۆرک · توانا · RPM', 'العزم · القدرة · RPM', 1, 70),
  ('gear', 'mechanical', 'Gear Ratio & Speed', 'ڕێژەی گێڕ و خێرایی', 'نسبة التروس والسرعة', 1, 80),
  ('belt', 'mechanical', 'Belt & Pulley', 'قایش و پوڵی', 'السير والبكرة', 1, 90),
  ('beam', 'mechanical', 'Beam Deflection', 'چەمانەوەی تیر', 'انحراف العارضة', 1, 100),
  ('spring', 'mechanical', 'Spring Calculator', 'ژمێرەری سپرینگ', 'حاسبة النابض', 1, 110),
  ('pid', 'control', 'PID Tuner Simulator', 'هاوشێوەکەری PID', 'محاكي ضبط PID', 1, 120),
  ('units', 'mechanical', 'Unit Converter', 'گۆڕەری یەکەکان', 'محول الوحدات', 1, 130),
  ('qr', 'dev', 'QR Code Generator', 'دروستکەری کۆدی QR', 'مولّد رمز QR', 1, 140),
  ('password', 'dev', 'Password Generator', 'دروستکەری وشەی نهێنی', 'مولّد كلمات المرور', 1, 150),
  ('markdown', 'dev', 'Markdown Editor', 'دەستکاریکەری Markdown', 'محرر Markdown', 1, 160),
  ('json', 'dev', 'JSON Formatter', 'فۆرماتکەری JSON', 'منسّق JSON', 1, 170),
  ('regex', 'dev', 'Regex Tester', 'تاقیکەرەوەی Regex', 'مختبر Regex', 1, 180),
  ('encode', 'dev', 'Base64 / URL Encode', 'کۆدکردنی Base64 / URL', 'ترميز Base64 / URL', 1, 190),
  ('timestamp', 'dev', 'Timestamp Converter', 'گۆڕەری مۆری کات', 'محول الطابع الزمني', 1, 200),
  ('uuidhash', 'dev', 'UUID & Hash', 'UUID و هاش', 'UUID والتجزئة', 1, 210),
  ('palette', 'design', 'Colour Palette & Contrast', 'پاڵێتی ڕەنگ و کۆنتراست', 'لوحة الألوان والتباين', 1, 220),
  ('aspect', 'design', 'Aspect Ratio', 'ڕێژەی لایەنەکان', 'نسبة العرض إلى الارتفاع', 1, 230),
  ('subnet', 'network', 'Subnet Calculator', 'ژمێرەری سەبنێت', 'حاسبة الشبكة الفرعية', 1, 240);

-- Optional housekeeping (run manually / from cron if history grows):
-- DELETE FROM mv_tool_history WHERE created_at < NOW() - INTERVAL 180 DAY;
