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
