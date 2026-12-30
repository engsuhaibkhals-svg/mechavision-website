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
