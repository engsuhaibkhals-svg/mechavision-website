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
