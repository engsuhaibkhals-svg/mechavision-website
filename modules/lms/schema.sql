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
