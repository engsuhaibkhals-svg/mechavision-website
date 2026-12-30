-- Mechavision database — import this file in phpMyAdmin (XAMPP)
-- ئەم فایلە لە phpMyAdmin هاوردە بکە
CREATE DATABASE IF NOT EXISTS mechavision CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mechavision;

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(80) PRIMARY KEY,
  setting_value TEXT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  icon VARCHAR(10) NOT NULL DEFAULT '◉',
  title_ku VARCHAR(160) NOT NULL DEFAULT '', title_ar VARCHAR(160) NOT NULL DEFAULT '', title_en VARCHAR(160) NOT NULL DEFAULT '',
  desc_ku TEXT, desc_ar TEXT, desc_en TEXT,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS projects (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title_ku VARCHAR(160) NOT NULL DEFAULT '', title_ar VARCHAR(160) NOT NULL DEFAULT '', title_en VARCHAR(160) NOT NULL DEFAULT '',
  desc_ku TEXT, desc_ar TEXT, desc_en TEXT,
  category VARCHAR(80) NOT NULL DEFAULT '',
  status ENUM('live','concept','dev') NOT NULL DEFAULT 'concept',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS team (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  role_ku VARCHAR(120) NOT NULL DEFAULT '', role_ar VARCHAR(120) NOT NULL DEFAULT '', role_en VARCHAR(120) NOT NULL DEFAULT '',
  bio_ku TEXT, bio_ar TEXT, bio_en TEXT,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL,
  phone VARCHAR(40) NOT NULL DEFAULT '',
  project_type VARCHAR(60) NOT NULL DEFAULT 'other',
  budget VARCHAR(80) NOT NULL DEFAULT '',
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Admin user: username "admin" / password "Mechavision@2026" — CHANGE IT after first login!
INSERT INTO admins (username, password_hash) VALUES
('admin', '$2y$10$ukXv3Z2tBmlhK5ftn8Cu4OBMlulhXEfa18s7NHriylRFTaosjoMqy')
ON DUPLICATE KEY UPDATE username = username;

INSERT INTO settings (setting_key, setting_value) VALUES
('site_name', 'Mechavision'),
('slogan', 'We build machines that see'),
('email', ''),
('phone', ''),
('city', 'Kurdistan'),
('stat_projects', '12'),
('stat_clients', '8')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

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
