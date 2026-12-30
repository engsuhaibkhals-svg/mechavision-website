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
