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
