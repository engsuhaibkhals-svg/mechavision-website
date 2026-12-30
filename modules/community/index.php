<?php
/**
 * Mechavision Community — public forum.
 *
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';
[$lang, $t] = com_lang();
$ready = com_tables_ready();
$member = $ready ? com_current_member() : null;
$view = (string)($_GET['view'] ?? 'home');
$allowedViews = [
    'home', 'category', 'topic', 'new_topic', 'register', 'login',
    'leaderboard', 'members', 'member', 'profile', 'groups', 'group',
    'polls', 'poll', 'new_poll', 'events', 'event', 'new_event',
    'messages', 'thread', 'search',
];
if (!in_array($view, $allowedViews, true)) {
    $view = 'home';
}
/* Small local helpers                                                 */
function com_redirect(array $params, string $lang): void
{
    $params['lang'] = $lang;
    header('Location: ' . com_url($params));
    exit;
}
function com_fail(string $messageKey, array $params, string $lang, array $t): void
{
    flash('error', com_t($t, $messageKey));
    com_redirect($params, $lang);
}
function com_require_member(?array $member, string $lang, array $t): array
{
    if ($member === null) {
        flash('error', com_t($t, 'login_required'));
        com_redirect(['view' => 'login'], $lang);
    }
    return $member;
}
function com_require_can_post(array $member, array $params, string $lang, array $t): void
{
    if (($member['status'] ?? '') === 'banned') {
        com_fail('banned', $params, $lang, $t);
    }
    if (!com_can_post($member)) {
        com_fail('muted', $params, $lang, $t);
    }
    if (com_recent_post_count((int)$member['id'], 5) >= 10) {
        flash('error', com_t($t, 'muted'));
        com_redirect($params, $lang);
    }
}
/* POST actions (all CSRF-checked, then redirect — PRG pattern)        */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$ready) {
        flash('error', com_t($t, 'install_text'));
        com_redirect(['view' => 'home'], $lang);
    }
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'register') {
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $display = trim((string)($_POST['display_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');
        $errors = com_validate_registration($username, $email, $pass, $confirm);
        if ($errors !== []) {
            com_fail($errors[0], ['view' => 'register'], $lang, $t);
        }
        [$newMember, $error] = com_register_member($username, $display, $email, $pass);
        if ($newMember === null) {
            com_fail($error ?? 'invalid_credentials', ['view' => 'register'], $lang, $t);
        }
        com_login_member($newMember);
        flash('success', com_t($t, 'account_created'));
        com_redirect(['view' => 'home'], $lang);
    }
    if ($action === 'login') {
        $identity = trim((string)($_POST['identity'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        if (function_exists('login_locked') && login_locked('community', $identity)) {
            com_fail('invalid_credentials', ['view' => 'login'], $lang, $t);
        }
        [$found, $error] = com_attempt_login($identity, $pass);
        if (function_exists('record_login_attempt')) {
            record_login_attempt('community', $identity, $found !== null);
        }
        if ($found === null) {
            com_fail($error ?? 'invalid_credentials', ['view' => 'login'], $lang, $t);
        }
        com_login_member($found);
        flash('success', com_t($t, 'welcome_back') . ', ' . $found['display_name']);
        com_redirect(['view' => 'home'], $lang);
    }
    if ($action === 'logout') {
        com_logout_member();
        com_redirect(['view' => 'home'], $lang);
    }
    // Everything below needs a logged-in member.
    $member = com_require_member($member, $lang, $t);
    $mid = (int)$member['id'];
    if ($action === 'new_topic') {
        com_require_can_post($member, ['view' => 'new_topic'], $lang, $t);
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        if (com_category_by_id($categoryId) === null
            || mb_strlen($title) < 3 || mb_strlen($title) > MV_COM_MAX_TITLE
            || mb_strlen($body) < 2 || mb_strlen($body) > MV_COM_MAX_BODY) {
            flash('error', com_t($t, 'no_results'));
            com_redirect(['view' => 'new_topic'], $lang);
        }
        com_exec(
            'INSERT INTO mv_com_topics (category_id, member_id, title, body, status, created_at, last_post_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
            [$categoryId, $mid, $title, $body, 'open']
        );
        $topicId = (int)db()->lastInsertId();
        $award = com_award_points($mid, 'topic');
        flash('success', com_t($t, 'topic_created') . ' +' . com_points_for('topic') . ' ' . com_t($t, 'points'));
        if ($award['new_badges'] !== []) {
            flash('success', com_t($t, 'badge_earned') . ': ' . implode(', ', $award['new_badges']));
        }
        com_redirect(['view' => 'topic', 'id' => $topicId], $lang);
    }
    if ($action === 'reply') {
        $topicId = (int)($_POST['topic_id'] ?? 0);
        $topic = com_topic_by_id($topicId);
        if ($topic === null || ($topic['status'] ?? '') === 'hidden') {
            com_fail('no_results', ['view' => 'home'], $lang, $t);
        }
        if (($topic['status'] ?? '') === 'locked') {
            com_fail('locked', ['view' => 'topic', 'id' => $topicId], $lang, $t);
        }
        com_require_can_post($member, ['view' => 'topic', 'id' => $topicId], $lang, $t);
        $body = trim((string)($_POST['body'] ?? ''));
        if (mb_strlen($body) < 1 || mb_strlen($body) > MV_COM_MAX_BODY) {
            com_fail('no_posts', ['view' => 'topic', 'id' => $topicId], $lang, $t);
        }
        com_exec(
            'INSERT INTO mv_com_posts (topic_id, member_id, body, status, created_at) VALUES (?, ?, ?, ?, NOW())',
            [$topicId, $mid, $body, 'visible']
        );
        com_exec('UPDATE mv_com_topics SET last_post_at = NOW() WHERE id = ?', [$topicId]);
        com_award_points($mid, 'reply');
        flash('success', com_t($t, 'reply_posted'));
        com_redirect(['view' => 'topic', 'id' => $topicId], $lang);
    }
    if ($action === 'like_topic' || $action === 'like_post') {
        $isTopic = $action === 'like_topic';
        $targetId = (int)($_POST['target_id'] ?? 0);
        $backTopic = (int)($_POST['topic_id'] ?? $targetId);
        $column = $isTopic ? 'topic_id' : 'post_id';
        $exists = com_scalar(
            "SELECT COUNT(*) FROM mv_com_likes WHERE member_id = ? AND {$column} = ?",
            [$mid, $targetId]
        );
        if ($exists > 0) {
            com_exec("DELETE FROM mv_com_likes WHERE member_id = ? AND {$column} = ?", [$mid, $targetId]);
        } else {
            $authorId = $isTopic
                ? com_scalar('SELECT member_id FROM mv_com_topics WHERE id = ?', [$targetId])
                : com_scalar('SELECT member_id FROM mv_com_posts WHERE id = ?', [$targetId]);
            if ($authorId > 0) {
                com_exec(
                    "INSERT IGNORE INTO mv_com_likes (member_id, {$column}, created_at) VALUES (?, ?, NOW())",
                    [$mid, $targetId]
                );
                if ($authorId !== $mid) {
                    com_award_points($authorId, 'like_received');
                }
            }
        }
        com_redirect(['view' => 'topic', 'id' => $backTopic], $lang);
    }
    if ($action === 'report') {
        $type = (string)($_POST['target_type'] ?? '');
        $targetId = (int)($_POST['target_id'] ?? 0);
        $reason = mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 500);
        if (in_array($type, ['topic', 'post', 'group_post', 'message'], true) && $targetId > 0) {
            com_exec(
                'INSERT INTO mv_com_reports (reporter_id, target_type, target_id, reason, status, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())',
                [$mid, $type, $targetId, $reason, 'open']
            );
            flash('success', com_t($t, 'reported'));
        }
        $back = (int)($_POST['topic_id'] ?? 0);
        com_redirect($back > 0 ? ['view' => 'topic', 'id' => $back] : ['view' => 'home'], $lang);
    }
    if ($action === 'profile_save') {
        $display = mb_substr(trim((string)($_POST['display_name'] ?? '')), 0, 120);
        $bio = mb_substr(trim((string)($_POST['bio'] ?? '')), 0, 500);
        if ($display === '') {
            $display = (string)$member['username'];
        }
        $wasEmpty = trim((string)($member['bio'] ?? '')) === '';
        com_exec(
            'UPDATE mv_com_members SET display_name = ?, bio = ? WHERE id = ?',
            [$display, $bio, $mid]
        );
        if ($wasEmpty && $bio !== '') {
            com_award_points($mid, 'profile_done');
        }
        flash('success', com_t($t, 'profile_saved'));
        com_redirect(['view' => 'profile'], $lang);
    }
    if ($action === 'password_change') {
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');
        if (!com_verify_password($current, (string)$member['password_hash'])) {
            com_fail('invalid_credentials', ['view' => 'profile'], $lang, $t);
        }
        if (!com_valid_password($new)) {
            com_fail('password_short', ['view' => 'profile'], $lang, $t);
        }
        if ($new !== $confirm) {
            com_fail('password_mismatch', ['view' => 'profile'], $lang, $t);
        }
        com_exec(
            'UPDATE mv_com_members SET password_hash = ? WHERE id = ?',
            [com_hash_password($new), $mid]
        );
        flash('success', com_t($t, 'password_changed'));
        com_redirect(['view' => 'profile'], $lang);
    }
    if ($action === 'group_create') {
        com_require_can_post($member, ['view' => 'groups'], $lang, $t);
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 160);
        $desc = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 800);
        if (mb_strlen($name) < 3) {
            com_fail('no_results', ['view' => 'groups'], $lang, $t);
        }
        $slug = com_slug($name);
        if (com_scalar('SELECT COUNT(*) FROM mv_com_groups WHERE slug = ?', [$slug]) > 0) {
            $slug .= '-' . substr(bin2hex(random_bytes(3)), 0, 6);
        }
        com_exec(
            'INSERT INTO mv_com_groups (slug, owner_id, name, description, status, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())',
            [$slug, $mid, $name, $desc, 'active']
        );
        $groupId = (int)db()->lastInsertId();
        com_exec(
            'INSERT INTO mv_com_group_members (group_id, member_id, role, joined_at) VALUES (?, ?, ?, NOW())',
            [$groupId, $mid, 'admin']
        );
        com_award_points($mid, 'group_create');
        com_redirect(['view' => 'group', 'id' => $groupId], $lang);
    }
    if ($action === 'group_join' || $action === 'group_leave') {
        $groupId = (int)($_POST['group_id'] ?? 0);
        $group = com_group_by_id($groupId);
        if ($group === null) {
            com_fail('no_results', ['view' => 'groups'], $lang, $t);
        }
        if ($action === 'group_join') {
            $inserted = com_exec(
                'INSERT IGNORE INTO mv_com_group_members (group_id, member_id, role, joined_at)
                 VALUES (?, ?, ?, NOW())',
                [$groupId, $mid, 'member']
            );
            if ($inserted > 0) {
                com_award_points($mid, 'group_join');
            }
        } elseif ((int)$group['owner_id'] !== $mid) {
            com_exec(
                'DELETE FROM mv_com_group_members WHERE group_id = ? AND member_id = ?',
                [$groupId, $mid]
            );
        }
        com_redirect(['view' => 'group', 'id' => $groupId], $lang);
    }
    if ($action === 'group_post') {
        $groupId = (int)($_POST['group_id'] ?? 0);
        if (!com_is_group_member($groupId, $mid)) {
            com_fail('login_required', ['view' => 'group', 'id' => $groupId], $lang, $t);
        }
        com_require_can_post($member, ['view' => 'group', 'id' => $groupId], $lang, $t);
        $body = trim((string)($_POST['body'] ?? ''));
        if ($body === '' || mb_strlen($body) > MV_COM_MAX_BODY) {
            com_fail('no_posts', ['view' => 'group', 'id' => $groupId], $lang, $t);
        }
        com_exec(
            'INSERT INTO mv_com_group_posts (group_id, member_id, body, status, created_at)
             VALUES (?, ?, ?, ?, NOW())',
            [$groupId, $mid, $body, 'visible']
        );
        com_award_points($mid, 'group_post');
        com_redirect(['view' => 'group', 'id' => $groupId], $lang);
    }
    if ($action === 'poll_create') {
        com_require_can_post($member, ['view' => 'polls'], $lang, $t);
        $question = mb_substr(trim((string)($_POST['question'] ?? '')), 0, 300);
        $options = com_clean_poll_options((array)($_POST['options'] ?? []));
        $endsRaw = trim((string)($_POST['ends_at'] ?? ''));
        $endsAt = null;
        if ($endsRaw !== '') {
            $ts = strtotime($endsRaw);
            if ($ts !== false && $ts > time()) {
                $endsAt = date('Y-m-d H:i:s', $ts);
            }
        }
        if (mb_strlen($question) < 5 || count($options) < 2) {
            com_fail('no_results', ['view' => 'new_poll'], $lang, $t);
        }
        com_exec(
            'INSERT INTO mv_com_polls (member_id, question, status, ends_at, created_at)
             VALUES (?, ?, ?, ?, NOW())',
            [$mid, $question, 'open', $endsAt]
        );
        $pollId = (int)db()->lastInsertId();
        foreach ($options as $i => $label) {
            com_exec(
                'INSERT INTO mv_com_poll_options (poll_id, label, sort_order) VALUES (?, ?, ?)',
                [$pollId, $label, $i]
            );
        }
        com_award_points($mid, 'poll_create');
        com_redirect(['view' => 'poll', 'id' => $pollId], $lang);
    }
    if ($action === 'poll_vote') {
        $pollId = (int)($_POST['poll_id'] ?? 0);
        $optionId = (int)($_POST['option_id'] ?? 0);
        $poll = com_poll_by_id($pollId);
        if ($poll === null || !com_poll_is_open((string)$poll['status'], $poll['ends_at'] ?? null)) {
            com_fail('poll_closed', ['view' => 'poll', 'id' => $pollId], $lang, $t);
        }
        $optionOk = com_scalar(
            'SELECT COUNT(*) FROM mv_com_poll_options WHERE id = ? AND poll_id = ?',
            [$optionId, $pollId]
        );
        if ($optionOk === 0) {
            com_fail('no_results', ['view' => 'poll', 'id' => $pollId], $lang, $t);
        }
        $inserted = com_exec(
            'INSERT IGNORE INTO mv_com_poll_votes (poll_id, option_id, member_id, created_at)
             VALUES (?, ?, ?, NOW())',
            [$pollId, $optionId, $mid]
        );
        if ($inserted > 0) {
            com_award_points($mid, 'poll_vote');
            flash('success', com_t($t, 'voted'));
        }
        com_redirect(['view' => 'poll', 'id' => $pollId], $lang);
    }
    if ($action === 'event_create') {
        com_require_can_post($member, ['view' => 'events'], $lang, $t);
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, MV_COM_MAX_TITLE);
        $desc = trim((string)($_POST['description'] ?? ''));
        $location = mb_substr(trim((string)($_POST['location'] ?? '')), 0, 190);
        $capacity = max(0, min(100000, (int)($_POST['capacity'] ?? 0)));
        $startsRaw = trim((string)($_POST['starts_at'] ?? ''));
        $startsTs = $startsRaw !== '' ? strtotime($startsRaw) : false;
        if (mb_strlen($title) < 3 || $desc === '' || $startsTs === false) {
            com_fail('no_results', ['view' => 'new_event'], $lang, $t);
        }
        com_exec(
            'INSERT INTO mv_com_events (member_id, title, description, location, starts_at, capacity, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
            [$mid, $title, mb_substr($desc, 0, MV_COM_MAX_BODY), $location,
             date('Y-m-d H:i:s', $startsTs), $capacity, 'active']
        );
        $eventId = (int)db()->lastInsertId();
        com_exec(
            'INSERT IGNORE INTO mv_com_event_rsvps (event_id, member_id, status, created_at)
             VALUES (?, ?, ?, NOW())',
            [$eventId, $mid, 'yes']
        );
        com_award_points($mid, 'event_create');
        com_redirect(['view' => 'event', 'id' => $eventId], $lang);
    }
    if ($action === 'event_rsvp') {
        $eventId = (int)($_POST['event_id'] ?? 0);
        $status = (string)($_POST['status'] ?? 'yes');
        if (!in_array($status, ['yes', 'maybe', 'no'], true)) {
            $status = 'yes';
        }
        $event = com_event_by_id($eventId);
        if ($event === null || ($event['status'] ?? '') !== 'active') {
            com_fail('no_results', ['view' => 'events'], $lang, $t);
        }
        if ($status === 'yes' && (int)$event['capacity'] > 0
            && (int)$event['yes_count'] >= (int)$event['capacity']
            && com_member_rsvp($eventId, $mid) !== 'yes') {
            flash('error', com_t($t, 'capacity'));
            com_redirect(['view' => 'event', 'id' => $eventId], $lang);
        }
        $previous = com_member_rsvp($eventId, $mid);
        com_exec(
            'INSERT INTO mv_com_event_rsvps (event_id, member_id, status, created_at)
             VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE status = VALUES(status), updated_at = NOW()',
            [$eventId, $mid, $status]
        );
        if ($previous === null && $status === 'yes') {
            com_award_points($mid, 'event_rsvp');
        }
        com_redirect(['view' => 'event', 'id' => $eventId], $lang);
    }
    if ($action === 'message_send') {
        $recipientId = (int)($_POST['recipient_id'] ?? 0);
        $body = trim((string)($_POST['body'] ?? ''));
        $recipient = com_member_by_id($recipientId);
        if ($recipient === null || $recipientId === $mid
            || ($recipient['status'] ?? '') === 'banned'
            || $body === '' || mb_strlen($body) > MV_COM_MAX_MESSAGE) {
            com_fail('no_results', ['view' => 'messages'], $lang, $t);
        }
        com_exec(
            'INSERT INTO mv_com_messages (sender_id, recipient_id, body, is_read, created_at)
             VALUES (?, ?, ?, 0, NOW())',
            [$mid, $recipientId, $body]
        );
        flash('success', com_t($t, 'message_sent'));
        com_redirect(['view' => 'thread', 'id' => $recipientId], $lang);
    }
    if ($action === 'message_delete') {
        $messageId = (int)($_POST['message_id'] ?? 0);
        $partnerId = (int)($_POST['partner_id'] ?? 0);
        com_exec(
            'UPDATE mv_com_messages SET deleted_by_sender = 1 WHERE id = ? AND sender_id = ?',
            [$messageId, $mid]
        );
        com_exec(
            'UPDATE mv_com_messages SET deleted_by_recipient = 1 WHERE id = ? AND recipient_id = ?',
            [$messageId, $mid]
        );
        com_redirect(['view' => 'thread', 'id' => $partnerId], $lang);
    }
    com_redirect(['view' => 'home'], $lang);
}
/* Render                                                              */
$unread = ($ready && $member !== null) ? com_unread_count((int)$member['id']) : 0;
$pageTitle = com_t($t, 'forum');
com_head($pageTitle, $lang, $t, $member, $unread);
if (!$ready) {
    ?>
<section class="com-hero">
  <p class="com-kicker">◉ MECHAVISION</p>
  <h1><?= e(com_t($t, 'title')) ?></h1>
  <p class="com-sub"><?= e(com_t($t, 'tagline')) ?></p>
</section>
<section class="com-card com-install">
  <h2><?= e(com_t($t, 'install_title')) ?></h2>
  <p><?= e(com_t($t, 'install_text')) ?></p>
  <p><code>modules/community/schema.sql</code></p>
</section>
<?php
    com_foot($t);
    exit;
}
/* ---------- home / search ---------- */
if ($view === 'home' || $view === 'search') {
    $stats = com_community_stats();
    $query = trim((string)($_GET['q'] ?? ''));
    $categories = com_categories();
    $topics = com_topics(null, 20, 0, $view === 'search' ? $query : '');
    $leaders = com_leaderboard(5);
    $polls = com_polls(2);
    $events = com_events(3, true);
    ?>
<section class="com-hero">
  <p class="com-kicker">◉ MECHAVISION</p>
  <h1><?= e(com_t($t, 'title')) ?></h1>
  <p class="com-sub"><?= e(com_t($t, 'tagline')) ?></p>
  <form method="get" action="index.php" class="com-search" role="search">
    <input type="hidden" name="view" value="search">
    <input type="hidden" name="lang" value="<?= e($lang) ?>">
    <input type="search" name="q" value="<?= e($query) ?>"
           placeholder="<?= e(com_t($t, 'search_placeholder')) ?>" aria-label="<?= e(com_t($t, 'search')) ?>">
    <button type="submit" class="com-btn com-btn-red"><?= e(com_t($t, 'search')) ?></button>
    <?php if ($member !== null): ?>
      <a class="com-btn com-btn-ghost" href="<?= e(com_url(['view' => 'new_topic', 'lang' => $lang])) ?>">+ <?= e(com_t($t, 'new_topic')) ?></a>
    <?php endif; ?>
  </form>
  <div class="com-stats">
    <span><b data-count="<?= (int)$stats['members'] ?>"><?= (int)$stats['members'] ?></b><small><?= e(com_t($t, 'total_members')) ?></small></span>
    <span><b data-count="<?= (int)$stats['topics'] ?>"><?= (int)$stats['topics'] ?></b><small><?= e(com_t($t, 'total_topics')) ?></small></span>
    <span><b data-count="<?= (int)$stats['posts'] ?>"><?= (int)$stats['posts'] ?></b><small><?= e(com_t($t, 'total_posts')) ?></small></span>
    <span><b data-count="<?= (int)$stats['active_24h'] ?>"><?= (int)$stats['active_24h'] ?></b><small><?= e(com_t($t, 'online_hint')) ?></small></span>
  </div>
</section>
<?php if ($view === 'home'): ?>
<h2 class="com-section-title"><?= e(com_t($t, 'categories')) ?></h2>
<div class="com-grid com-grid-4">
  <?php foreach ($categories as $cat): ?>
    <a class="com-card com-cat-card" href="<?= e(com_url(['view' => 'category', 'id' => (int)$cat['id'], 'lang' => $lang])) ?>">
      <span class="com-cat-icon"><?= e($cat['icon']) ?></span>
      <h3><?= e(com_local($cat, 'name', $lang)) ?></h3>
      <p class="com-muted"><?= e(com_local($cat, 'description', $lang)) ?></p>
      <p class="com-meta"><b><?= (int)$cat['topic_count'] ?></b> <?= e(com_t($t, 'topics')) ?>
        · <b><?= (int)$cat['post_count'] ?></b> <?= e(com_t($t, 'posts')) ?></p>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<div class="com-layout">
  <div class="com-main-col">
    <h2 class="com-section-title"><?= e($view === 'search' ? com_t($t, 'search') : com_t($t, 'recent_topics')) ?></h2>
    <?php if ($topics === []): ?>
      <p class="com-empty"><?= e(com_t($t, $view === 'search' ? 'no_results' : 'no_topics')) ?></p>
    <?php endif; ?>
    <?php foreach ($topics as $topic) { com_topic_card($topic, $lang, $t); } ?>
  </div>
  <aside class="com-side-col">
    <section class="com-card">
      <h3>🏆 <?= e(com_t($t, 'top_members')) ?></h3>
      <ol class="com-leaders" data-leaderboard>
        <?php foreach ($leaders as $i => $leader): ?>
          <li>
            <span class="com-rank"><?= e(com_rank_label($i + 1)) ?></span>
            <?= com_member_link($leader, $lang) ?>
            <b><?= number_format((int)$leader['points']) ?></b>
          </li>
        <?php endforeach; ?>
        <?php if ($leaders === []): ?><li class="com-muted"><?= e(com_t($t, 'no_results')) ?></li><?php endif; ?>
      </ol>
      <a href="<?= e(com_url(['view' => 'leaderboard', 'lang' => $lang])) ?>"><?= e(com_t($t, 'leaderboard')) ?> ←</a>
    </section>
    <?php foreach ($polls as $poll) { com_poll_block($poll, $member, $lang, $t, true); } ?>
    <?php if ($events !== []): ?>
      <section class="com-card">
        <h3>⚑ <?= e(com_t($t, 'events')) ?></h3>
        <?php foreach ($events as $event) { com_event_card($event, $lang, $t); } ?>
      </section>
    <?php endif; ?>
    <section class="com-card">
      <h3><?= e(com_t($t, 'rules_title')) ?></h3>
      <p class="com-muted"><?= e(com_t($t, 'rules_text')) ?></p>
    </section>
  </aside>
</div>
<?php
}
/* ---------- category ---------- */
if ($view === 'category') {
    $categoryId = (int)($_GET['id'] ?? 0);
    $category = com_category_by_id($categoryId);
    if ($category === null) {
        echo '<p class="com-empty">' . e(com_t($t, 'no_results')) . '</p>';
    } else {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $topics = com_topics($categoryId, 20, ($page - 1) * 20);
        ?>
<p><a href="<?= e(com_url(['view' => 'home', 'lang' => $lang])) ?>">← <?= e(com_t($t, 'forum')) ?></a></p>
<section class="com-hero small">
  <span class="com-cat-icon big"><?= e($category['icon']) ?></span>
  <h1><?= e(com_local($category, 'name', $lang)) ?></h1>
  <p class="com-sub"><?= e(com_local($category, 'description', $lang)) ?></p>
  <?php if ($member !== null): ?>
    <a class="com-btn com-btn-red" href="<?= e(com_url(['view' => 'new_topic', 'category' => $categoryId, 'lang' => $lang])) ?>">+ <?= e(com_t($t, 'new_topic')) ?></a>
  <?php endif; ?>
</section>
<?php if ($topics === []): ?><p class="com-empty"><?= e(com_t($t, 'no_topics')) ?></p><?php endif; ?>
<?php foreach ($topics as $topic) { com_topic_card($topic, $lang, $t); } ?>
<nav class="com-pager">
  <?php if ($page > 1): ?>
    <a class="com-btn com-btn-ghost com-btn-sm" href="<?= e(com_url(['view' => 'category', 'id' => $categoryId, 'page' => $page - 1, 'lang' => $lang])) ?>">←</a>
  <?php endif; ?>
  <?php if (count($topics) === 20): ?>
    <a class="com-btn com-btn-ghost com-btn-sm" href="<?= e(com_url(['view' => 'category', 'id' => $categoryId, 'page' => $page + 1, 'lang' => $lang])) ?>">→</a>
  <?php endif; ?>
</nav>
<?php
    }
}
/* ---------- topic ---------- */
if ($view === 'topic') {
    $topicId = (int)($_GET['id'] ?? 0);
    $topic = com_topic_by_id($topicId);
    if ($topic === null || ($topic['status'] ?? '') === 'hidden') {
        echo '<p class="com-empty">' . e(com_t($t, 'no_results')) . '</p>';
    } else {
        com_exec('UPDATE mv_com_topics SET views = views + 1 WHERE id = ?', [$topicId]);
        $posts = com_topic_posts($topicId);
        $authorBadges = com_member_badges((int)$topic['member_id']);
        ?>
<p><a href="<?= e(com_url(['view' => 'category', 'id' => (int)$topic['category_id'], 'lang' => $lang])) ?>">
  ← <?= e(com_local($topic, 'name', $lang)) ?></a></p>
<article class="com-card com-post-full">
  <h1>
    <?php if (!empty($topic['is_pinned'])): ?><span class="com-tag pin">📌 <?= e(com_t($t, 'pinned')) ?></span><?php endif; ?>
    <?php if (($topic['status'] ?? '') === 'locked'): ?><span class="com-tag lock">🔒 <?= e(com_t($t, 'locked')) ?></span><?php endif; ?>
    <?= e($topic['title']) ?>
  </h1>
  <p class="com-meta"><?= com_member_link($topic, $lang) ?>
    <span>· <?= e(com_t($t, 'level')) ?> <?= (int)$topic['member_level'] ?></span>
    <span>· <?= e(date('Y-m-d H:i', strtotime((string)$topic['created_at']))) ?></span>
    <span>· <?= (int)$topic['views'] + 1 ?> <?= e(com_t($t, 'views')) ?></span>
  </p>
  <?= com_badge_chips($authorBadges, $lang) ?>
  <div class="com-body"><?= nl2br(e($topic['body'])) ?></div>
  <div class="com-actions">
    <?php if ($member !== null): ?>
      <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="like_topic">
        <input type="hidden" name="target_id" value="<?= $topicId ?>">
        <input type="hidden" name="topic_id" value="<?= $topicId ?>">
        <button type="submit" class="com-btn com-btn-ghost com-btn-sm">♥ <?= e(com_t($t, 'like')) ?> (<?= (int)$topic['like_count'] ?>)</button>
      </form>
      <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-inline-form"
            onsubmit="return confirm('<?= e(com_t($t, 'report')) ?>?')">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="report">
        <input type="hidden" name="target_type" value="topic">
        <input type="hidden" name="target_id" value="<?= $topicId ?>">
        <input type="hidden" name="topic_id" value="<?= $topicId ?>">
        <button type="submit" class="com-btn com-btn-ghost com-btn-sm">⚑ <?= e(com_t($t, 'report')) ?></button>
      </form>
    <?php else: ?>
      <span class="com-muted">♥ <?= (int)$topic['like_count'] ?> <?= e(com_t($t, 'likes')) ?></span>
    <?php endif; ?>
  </div>
</article>
<h2 class="com-section-title"><?= e(com_t($t, 'replies')) ?> (<?= count($posts) ?>)</h2>
<?php if ($posts === []): ?><p class="com-empty"><?= e(com_t($t, 'no_posts')) ?></p><?php endif; ?>
<?php foreach ($posts as $post): ?>
<article class="com-card com-reply" id="post-<?= (int)$post['id'] ?>">
  <p class="com-meta"><?= com_member_link($post, $lang) ?>
    <span>· <?= e(com_t($t, 'level')) ?> <?= (int)$post['member_level'] ?></span>
    <span>· <?= e(com_time_ago((string)$post['created_at'], $lang)) ?></span>
  </p>
  <div class="com-body"><?= nl2br(e($post['body'])) ?></div>
  <?php if ($member !== null): ?>
  <div class="com-actions">
    <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-inline-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="like_post">
      <input type="hidden" name="target_id" value="<?= (int)$post['id'] ?>">
      <input type="hidden" name="topic_id" value="<?= $topicId ?>">
      <button type="submit" class="com-btn com-btn-ghost com-btn-sm">♥ <?= (int)$post['like_count'] ?></button>
    </form>
    <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-inline-form"
          onsubmit="return confirm('<?= e(com_t($t, 'report')) ?>?')">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="report">
      <input type="hidden" name="target_type" value="post">
      <input type="hidden" name="target_id" value="<?= (int)$post['id'] ?>">
      <input type="hidden" name="topic_id" value="<?= $topicId ?>">
      <button type="submit" class="com-btn com-btn-ghost com-btn-sm">⚑ <?= e(com_t($t, 'report')) ?></button>
    </form>
  </div>
  <?php endif; ?>
</article>
<?php endforeach; ?>
<?php if (($topic['status'] ?? '') === 'locked'): ?>
  <p class="com-empty">🔒 <?= e(com_t($t, 'locked')) ?></p>
<?php elseif ($member !== null): ?>
<section class="com-card">
  <h3><?= e(com_t($t, 'reply')) ?></h3>
  <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="reply">
    <input type="hidden" name="topic_id" value="<?= $topicId ?>">
    <label>
      <textarea name="body" rows="5" maxlength="<?= MV_COM_MAX_BODY ?>" required
                placeholder="<?= e(com_t($t, 'write_reply')) ?>" data-counter></textarea>
      <small class="com-muted"><span data-counter-out><?= MV_COM_MAX_BODY ?></span> <?= e(com_t($t, 'chars_left')) ?></small>
    </label>
    <button type="submit" class="com-btn com-btn-red"><?= e(com_t($t, 'send')) ?> (+<?= com_points_for('reply') ?> <?= e(com_t($t, 'points')) ?>)</button>
  </form>
</section>
<?php else: ?>
  <p class="com-empty"><a href="<?= e(com_url(['view' => 'login', 'lang' => $lang])) ?>"><?= e(com_t($t, 'login')) ?></a>
    · <?= e(com_t($t, 'login_required')) ?></p>
<?php endif; ?>
<?php
    }
}
/* ---------- new topic ---------- */
if ($view === 'new_topic') {
    if ($member === null) {
        echo '<p class="com-empty"><a href="' . e(com_url(['view' => 'login', 'lang' => $lang])) . '">'
            . e(com_t($t, 'login')) . '</a> · ' . e(com_t($t, 'login_required')) . '</p>';
    } else {
        $preselect = (int)($_GET['category'] ?? 0);
        ?>
<section class="com-card com-form-card">
  <h1><?= e(com_t($t, 'new_topic')) ?></h1>
  <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="new_topic">
    <label><?= e(com_t($t, 'category')) ?>
      <select name="category_id" required>
        <?php foreach (com_categories() as $cat): ?>
          <option value="<?= (int)$cat['id'] ?>" <?= $preselect === (int)$cat['id'] ? 'selected' : '' ?>>
            <?= e($cat['icon']) ?> <?= e(com_local($cat, 'name', $lang)) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= e(com_t($t, 'title_field')) ?>
      <input type="text" name="title" maxlength="<?= MV_COM_MAX_TITLE ?>" required data-counter>
      <small class="com-muted"><span data-counter-out><?= MV_COM_MAX_TITLE ?></span> <?= e(com_t($t, 'chars_left')) ?></small>
    </label>
    <label><?= e(com_t($t, 'body')) ?>
      <textarea name="body" rows="9" maxlength="<?= MV_COM_MAX_BODY ?>" required
                placeholder="<?= e(com_t($t, 'write_topic')) ?>" data-counter></textarea>
      <small class="com-muted"><span data-counter-out><?= MV_COM_MAX_BODY ?></span> <?= e(com_t($t, 'chars_left')) ?></small>
    </label>
    <button type="submit" class="com-btn com-btn-red"><?= e(com_t($t, 'create')) ?> (+<?= com_points_for('topic') ?> <?= e(com_t($t, 'points')) ?>)</button>
  </form>
</section>
<?php
    }
}
/* ---------- register / login ---------- */
if ($view === 'register' || $view === 'login') {
    $isRegister = $view === 'register';
    ?>
<section class="com-card com-form-card com-auth-card">
  <span class="com-eye big" aria-hidden="true"></span>
  <h1><?= e(com_t($t, $isRegister ? 'register' : 'login')) ?></h1>
  <p class="com-muted"><?= e(com_t($t, 'tagline')) ?></p>
  <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $isRegister ? 'register' : 'login' ?>">
    <?php if ($isRegister): ?>
      <label><?= e(com_t($t, 'username')) ?>
        <input type="text" name="username" required pattern="[a-z0-9_]{3,30}" autocomplete="username"
               placeholder="shada_2026">
        <small class="com-muted"><?= e(com_t($t, 'username_invalid')) ?></small>
      </label>
      <label><?= e(com_t($t, 'display_name')) ?>
        <input type="text" name="display_name" maxlength="120" autocomplete="name">
      </label>
      <label><?= e(com_t($t, 'email')) ?>
        <input type="email" name="email" required maxlength="190" autocomplete="email">
      </label>
    <?php else: ?>
      <label><?= e(com_t($t, 'username')) ?> / <?= e(com_t($t, 'email')) ?>
        <input type="text" name="identity" required autocomplete="username">
      </label>
    <?php endif; ?>
    <label><?= e(com_t($t, 'password')) ?>
      <input type="password" name="password" required minlength="8" maxlength="200"
             autocomplete="<?= $isRegister ? 'new-password' : 'current-password' ?>">
    </label>
    <?php if ($isRegister): ?>
      <label><?= e(com_t($t, 'password_confirm')) ?>
        <input type="password" name="password_confirm" required minlength="8" maxlength="200"
               autocomplete="new-password">
      </label>
    <?php endif; ?>
    <button type="submit" class="com-btn com-btn-red com-btn-block">
      <?= e(com_t($t, $isRegister ? 'register' : 'login')) ?></button>
  </form>
  <p class="com-muted">
    <?php if ($isRegister): ?>
      <a href="<?= e(com_url(['view' => 'login', 'lang' => $lang])) ?>"><?= e(com_t($t, 'login')) ?></a>
    <?php else: ?>
      <a href="<?= e(com_url(['view' => 'register', 'lang' => $lang])) ?>"><?= e(com_t($t, 'register')) ?></a>
    <?php endif; ?>
  </p>
</section>
<?php
}
/* ---------- leaderboard / members ---------- */
if ($view === 'leaderboard' || $view === 'members') {
    $rows = com_leaderboard($view === 'leaderboard' ? 50 : 100);
    ?>
<section class="com-hero small">
  <h1><?= e(com_t($t, $view === 'leaderboard' ? 'leaderboard' : 'members')) ?></h1>
  <p class="com-sub"><?= e(com_t($t, 'tagline')) ?></p>
</section>
<section class="com-card">
  <div class="com-table-wrap">
  <table class="com-table" data-leaderboard>
    <thead><tr>
      <th><?= e(com_t($t, 'rank')) ?></th><th><?= e(com_t($t, 'member')) ?></th>
      <th><?= e(com_t($t, 'level')) ?></th><th><?= e(com_t($t, 'points')) ?></th>
      <th><?= e(com_t($t, 'joined')) ?></th><th><?= e(com_t($t, 'last_seen')) ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $i => $row): ?>
      <tr class="<?= $member !== null && (int)$member['id'] === (int)$row['id'] ? 'me' : '' ?>">
        <td class="com-rank"><?= e(com_rank_label($i + 1)) ?></td>
        <td><?= com_member_link($row, $lang) ?>
          <?php if (($row['role'] ?? '') === 'moderator'): ?><span class="com-tag pin"><?= e(com_t($t, 'moderator_role')) ?></span><?php endif; ?>
          <small class="com-muted">@<?= e($row['username']) ?></small></td>
        <td><?= (int)$row['level'] ?> · <?= e(com_t($t, com_level_name_key((int)$row['level']))) ?>
          <div class="com-bar slim"><span style="width:<?= com_level_progress((int)$row['points']) ?>%"></span></div></td>
        <td><b data-points><?= number_format((int)$row['points']) ?></b></td>
        <td><?= e(date('Y-m-d', strtotime((string)$row['created_at']))) ?></td>
        <td><?= e(com_time_ago($row['last_seen_at'] ?? null, $lang)) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if ($rows === []): ?>
      <tr><td colspan="6" class="com-muted"><?= e(com_t($t, 'no_results')) ?></td></tr>
    <?php endif; ?>
    </tbody>
  </table>
  </div>
</section>
<?php
}
/* ---------- member profile (public) / my profile ---------- */
if ($view === 'member' || $view === 'profile') {
    $targetId = $view === 'profile'
        ? (int)($member['id'] ?? 0)
        : (int)($_GET['id'] ?? 0);
    $target = $targetId > 0 ? com_member_by_id($targetId) : null;
    if ($target === null || ($target['status'] ?? '') === 'banned') {
        echo '<p class="com-empty">' . e(com_t($t, 'no_results')) . '</p>';
    } else {
        $isMe = $member !== null && (int)$member['id'] === (int)$target['id'];
        $stats = com_member_stats((int)$target['id']);
        $badges = com_member_badges((int)$target['id']);
        $rank = com_member_rank((int)$target['id']);
        $recentTopics = com_all(
            "SELECT * FROM mv_com_topics WHERE member_id = ? AND status <> 'hidden'
             ORDER BY id DESC LIMIT 10",
            [(int)$target['id']]
        );
        $pointsLog = $isMe ? com_all(
            'SELECT * FROM mv_com_points_log WHERE member_id = ? ORDER BY id DESC LIMIT 15',
            [(int)$target['id']]
        ) : [];
        ?>
<section class="com-card com-profile">
  <div class="com-profile-head">
    <span class="com-avatar xl" style="--hue:<?= com_avatar_hue((string)$target['username']) ?>"><?= e(com_initial((string)$target['display_name'])) ?></span>
    <div>
      <h1><?= e($target['display_name']) ?></h1>
      <p class="com-muted">@<?= e($target['username']) ?>
        <?php if (($target['role'] ?? '') === 'moderator'): ?><span class="com-tag pin"><?= e(com_t($t, 'moderator_role')) ?></span><?php endif; ?>
        · <?= e(com_t($t, 'rank')) ?> #<?= (int)$rank ?>
        · <?= e(com_t($t, 'joined')) ?> <?= e(date('Y-m-d', strtotime((string)$target['created_at']))) ?></p>
      <?php if (trim((string)($target['bio'] ?? '')) !== ''): ?>
        <p><?= nl2br(e($target['bio'])) ?></p>
      <?php endif; ?>
      <?= com_badge_chips($badges, $lang) ?>
    </div>
    <?php if ($member !== null && !$isMe): ?>
      <a class="com-btn com-btn-red" href="<?= e(com_url(['view' => 'thread', 'id' => (int)$target['id'], 'lang' => $lang])) ?>">
        ✉ <?= e(com_t($t, 'send_message')) ?></a>
    <?php endif; ?>
  </div>
  <?= com_level_bar($t, (int)$target['points']) ?>
  <div class="com-stats">
    <span><b><?= (int)$stats['topics'] ?></b><small><?= e(com_t($t, 'topics')) ?></small></span>
    <span><b><?= (int)$stats['replies'] ?></b><small><?= e(com_t($t, 'replies')) ?></small></span>
    <span><b><?= (int)$stats['likes_received'] ?></b><small><?= e(com_t($t, 'likes')) ?></small></span>
    <span><b><?= (int)$stats['polls_voted'] ?></b><small><?= e(com_t($t, 'votes')) ?></small></span>
    <span><b><?= (int)$stats['events_rsvp'] ?></b><small><?= e(com_t($t, 'events')) ?></small></span>
    <span><b><?= count($badges) ?></b><small><?= e(com_t($t, 'badges')) ?></small></span>
  </div>
</section>
<?php if ($recentTopics !== []): ?>
<h2 class="com-section-title"><?= e(com_t($t, 'topics')) ?></h2>
<?php foreach ($recentTopics as $topic): ?>
  <article class="com-card com-topic-card">
    <div class="com-topic-main">
      <h3><a href="<?= e(com_url(['view' => 'topic', 'id' => (int)$topic['id'], 'lang' => $lang])) ?>"><?= e($topic['title']) ?></a></h3>
      <p class="com-meta"><?= e(com_time_ago((string)$topic['created_at'], $lang)) ?>
        · <?= (int)$topic['views'] ?> <?= e(com_t($t, 'views')) ?></p>
    </div>
  </article>
<?php endforeach; ?>
<?php endif; ?>
<?php if ($isMe): ?>
<div class="com-grid com-grid-2">
  <section class="com-card">
    <h3><?= e(com_t($t, 'edit')) ?> · <?= e(com_t($t, 'profile')) ?></h3>
    <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="profile_save">
      <label><?= e(com_t($t, 'display_name')) ?>
        <input type="text" name="display_name" maxlength="120" value="<?= e($target['display_name']) ?>">
      </label>
      <label><?= e(com_t($t, 'bio')) ?>
        <textarea name="bio" rows="4" maxlength="500" data-counter><?= e($target['bio'] ?? '') ?></textarea>
        <small class="com-muted"><span data-counter-out>500</span> <?= e(com_t($t, 'chars_left')) ?></small>
      </label>
      <button type="submit" class="com-btn com-btn-red"><?= e(com_t($t, 'save')) ?></button>
    </form>
    <hr class="com-hr">
    <h3><?= e(com_t($t, 'password')) ?></h3>
    <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="password_change">
      <label><?= e(com_t($t, 'current_password')) ?>
        <input type="password" name="current_password" required autocomplete="current-password"></label>
      <label><?= e(com_t($t, 'new_password')) ?>
        <input type="password" name="new_password" required minlength="8" maxlength="200" autocomplete="new-password"></label>
      <label><?= e(com_t($t, 'password_confirm')) ?>
        <input type="password" name="password_confirm" required minlength="8" maxlength="200" autocomplete="new-password"></label>
      <button type="submit" class="com-btn com-btn-ghost"><?= e(com_t($t, 'save')) ?></button>
    </form>
  </section>
  <section class="com-card">
    <h3><?= e(com_t($t, 'points_history')) ?></h3>
    <?php if ($pointsLog === []): ?><p class="com-muted"><?= e(com_t($t, 'no_results')) ?></p><?php endif; ?>
    <ul class="com-points-log">
      <?php foreach ($pointsLog as $log): ?>
        <li><span><?= e($log['action']) ?><?= $log['note'] !== '' ? ' · ' . e($log['note']) : '' ?></span>
          <b class="<?= (int)$log['points'] >= 0 ? 'plus' : 'minus' ?>">
            <?= (int)$log['points'] >= 0 ? '+' : '' ?><?= (int)$log['points'] ?></b>
          <small class="com-muted"><?= e(com_time_ago((string)$log['created_at'], $lang)) ?></small></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
<?php endif; ?>
<?php
    }
}
/* ---------- groups ---------- */
if ($view === 'groups') {
    $groups = com_groups(30);
    ?>
<section class="com-hero small">
  <h1><?= e(com_t($t, 'groups')) ?></h1>
  <p class="com-sub"><?= e(com_t($t, 'tagline')) ?></p>
</section>
<div class="com-grid com-grid-3">
  <?php foreach ($groups as $group): ?>
    <article class="com-card">
      <span class="com-cat-icon">⚇</span>
      <h3><a href="<?= e(com_url(['view' => 'group', 'id' => (int)$group['id'], 'lang' => $lang])) ?>"><?= e($group['name']) ?></a></h3>
      <p class="com-muted"><?= e(com_excerpt((string)$group['description'], 140)) ?></p>
      <p class="com-meta"><b><?= (int)$group['member_count'] ?></b> <?= e(com_t($t, 'members')) ?>
        · <b><?= (int)$group['post_count'] ?></b> <?= e(com_t($t, 'posts')) ?>
        · <?= e($group['owner_name']) ?></p>
    </article>
  <?php endforeach; ?>
  <?php if ($groups === []): ?><p class="com-empty"><?= e(com_t($t, 'no_results')) ?></p><?php endif; ?>
</div>
<?php if ($member !== null): ?>
<section class="com-card com-form-card">
  <h2><?= e(com_t($t, 'new_group')) ?></h2>
  <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="group_create">
    <label><?= e(com_t($t, 'title_field')) ?>
      <input type="text" name="name" maxlength="160" required></label>
    <label><?= e(com_t($t, 'body')) ?>
      <textarea name="description" rows="3" maxlength="800" data-counter></textarea>
      <small class="com-muted"><span data-counter-out>800</span> <?= e(com_t($t, 'chars_left')) ?></small>
    </label>
    <button type="submit" class="com-btn com-btn-red"><?= e(com_t($t, 'create')) ?> (+<?= com_points_for('group_create') ?> <?= e(com_t($t, 'points')) ?>)</button>
  </form>
</section>
<?php endif; ?>
<?php
}
if ($view === 'group') {
    $groupId = (int)($_GET['id'] ?? 0);
    $group = com_group_by_id($groupId);
    if ($group === null || ($group['status'] ?? '') === 'hidden') {
        echo '<p class="com-empty">' . e(com_t($t, 'no_results')) . '</p>';
    } else {
        $isMember = $member !== null && com_is_group_member($groupId, (int)$member['id']);
        $posts = com_group_posts($groupId);
        $members = com_group_members($groupId);
        ?>
<p><a href="<?= e(com_url(['view' => 'groups', 'lang' => $lang])) ?>">← <?= e(com_t($t, 'groups')) ?></a></p>
<section class="com-card">
  <h1>⚇ <?= e($group['name']) ?></h1>
  <p><?= nl2br(e($group['description'])) ?></p>
  <p class="com-meta"><b><?= (int)$group['member_count'] ?></b> <?= e(com_t($t, 'members')) ?>
    · <?= e($group['owner_name']) ?></p>
  <?php if ($member !== null && (int)$group['owner_id'] !== (int)$member['id']): ?>
    <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-inline-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $isMember ? 'group_leave' : 'group_join' ?>">
      <input type="hidden" name="group_id" value="<?= $groupId ?>">
      <button type="submit" class="com-btn <?= $isMember ? 'com-btn-ghost' : 'com-btn-red' ?>">
        <?= e(com_t($t, $isMember ? 'leave_group' : 'join_group')) ?></button>
    </form>
  <?php endif; ?>
</section>
<div class="com-layout">
  <div class="com-main-col">
    <h2 class="com-section-title"><?= e(com_t($t, 'group_posts')) ?></h2>
    <?php if ($isMember): ?>
    <section class="com-card">
      <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="group_post">
        <input type="hidden" name="group_id" value="<?= $groupId ?>">
        <label><textarea name="body" rows="3" maxlength="<?= MV_COM_MAX_BODY ?>" required
                    placeholder="<?= e(com_t($t, 'write_reply')) ?>" data-counter></textarea>
          <small class="com-muted"><span data-counter-out><?= MV_COM_MAX_BODY ?></span> <?= e(com_t($t, 'chars_left')) ?></small>
        </label>
        <button type="submit" class="com-btn com-btn-red"><?= e(com_t($t, 'send')) ?></button>
      </form>
    </section>
    <?php endif; ?>
    <?php if ($posts === []): ?><p class="com-empty"><?= e(com_t($t, 'no_posts')) ?></p><?php endif; ?>
    <?php foreach ($posts as $post): ?>
      <article class="com-card com-reply">
        <p class="com-meta"><?= com_member_link($post, $lang) ?>
          <span>· <?= e(com_time_ago((string)$post['created_at'], $lang)) ?></span></p>
        <div class="com-body"><?= nl2br(e($post['body'])) ?></div>
      </article>
    <?php endforeach; ?>
  </div>
  <aside class="com-side-col">
    <section class="com-card">
      <h3><?= e(com_t($t, 'group_members')) ?></h3>
      <ol class="com-leaders">
        <?php foreach ($members as $gm): ?>
          <li><?= com_member_link($gm, $lang) ?>
            <?php if (($gm['group_role'] ?? '') === 'admin'): ?><span class="com-tag pin">admin</span><?php endif; ?>
            <b><?= number_format((int)$gm['points']) ?></b></li>
        <?php endforeach; ?>
      </ol>
    </section>
  </aside>
</div>
<?php
    }
}
/* ---------- polls ---------- */
if ($view === 'polls') {
    ?>
<section class="com-hero small">
  <h1><?= e(com_t($t, 'polls')) ?></h1>
  <?php if ($member !== null): ?>
    <a class="com-btn com-btn-red" href="<?= e(com_url(['view' => 'new_poll', 'lang' => $lang])) ?>">+ <?= e(com_t($t, 'new_poll')) ?></a>
  <?php endif; ?>
</section>
<?php
    $polls = com_polls(20);
    if ($polls === []) {
        echo '<p class="com-empty">' . e(com_t($t, 'no_results')) . '</p>';
    }
    foreach ($polls as $poll) {
        com_poll_block($poll, $member, $lang, $t, true);
    }
}
if ($view === 'poll') {
    $poll = com_poll_by_id((int)($_GET['id'] ?? 0));
    if ($poll === null || ($poll['status'] ?? '') === 'hidden') {
        echo '<p class="com-empty">' . e(com_t($t, 'no_results')) . '</p>';
    } else {
        echo '<p><a href="' . e(com_url(['view' => 'polls', 'lang' => $lang])) . '">← '
            . e(com_t($t, 'polls')) . '</a></p>';
        com_poll_block($poll, $member, $lang, $t, false);
    }
}
if ($view === 'new_poll') {
    if ($member === null) {
        echo '<p class="com-empty"><a href="' . e(com_url(['view' => 'login', 'lang' => $lang])) . '">'
            . e(com_t($t, 'login')) . '</a> · ' . e(com_t($t, 'login_required')) . '</p>';
    } else {
        ?>
<section class="com-card com-form-card">
  <h1><?= e(com_t($t, 'new_poll')) ?></h1>
  <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-form" data-poll-form>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="poll_create">
    <label><?= e(com_t($t, 'poll_question')) ?>
      <input type="text" name="question" maxlength="300" required></label>
    <div data-poll-options>
      <?php for ($i = 0; $i < 4; $i++): ?>
        <label><?= e(com_t($t, 'poll_option')) ?> <?= $i + 1 ?>
          <input type="text" name="options[]" maxlength="190" <?= $i < 2 ? 'required' : '' ?>></label>
      <?php endfor; ?>
    </div>
    <button type="button" class="com-btn com-btn-ghost com-btn-sm" data-add-option>
      + <?= e(com_t($t, 'add_option')) ?></button>
    <label><?= e(com_t($t, 'poll_ends')) ?>
      <input type="datetime-local" name="ends_at"></label>
    <button type="submit" class="com-btn com-btn-red"><?= e(com_t($t, 'create')) ?> (+<?= com_points_for('poll_create') ?> <?= e(com_t($t, 'points')) ?>)</button>
  </form>
</section>
<?php
    }
}
/* ---------- events ---------- */
if ($view === 'events') {
    ?>
<section class="com-hero small">
  <h1><?= e(com_t($t, 'events')) ?></h1>
  <?php if ($member !== null): ?>
    <a class="com-btn com-btn-red" href="<?= e(com_url(['view' => 'new_event', 'lang' => $lang])) ?>">+ <?= e(com_t($t, 'new_event')) ?></a>
  <?php endif; ?>
</section>
<?php
    $events = com_events(30, false);
    if ($events === []) {
        echo '<p class="com-empty">' . e(com_t($t, 'no_results')) . '</p>';
    }
    foreach ($events as $event) {
        com_event_card($event, $lang, $t);
    }
}
if ($view === 'event') {
    $eventId = (int)($_GET['id'] ?? 0);
    $event = com_event_by_id($eventId);
    if ($event === null || ($event['status'] ?? '') === 'hidden') {
        echo '<p class="com-empty">' . e(com_t($t, 'no_results')) . '</p>';
    } else {
        $attendees = com_event_attendees($eventId);
        $myRsvp = $member !== null ? com_member_rsvp($eventId, (int)$member['id']) : null;
        $full = (int)$event['capacity'] > 0 && (int)$event['yes_count'] >= (int)$event['capacity'];
        ?>
<p><a href="<?= e(com_url(['view' => 'events', 'lang' => $lang])) ?>">← <?= e(com_t($t, 'events')) ?></a></p>
<article class="com-card">
  <h1><?= e($event['title']) ?></h1>
  <p class="com-meta">
    <span>🗓 <?= e(date('Y-m-d H:i', strtotime((string)$event['starts_at']))) ?></span>
    <?php if (!empty($event['location'])): ?><span>· 📍 <?= e($event['location']) ?></span><?php endif; ?>
    <span>· <?= com_member_link($event, $lang) ?></span>
    <span>· <?= (int)$event['yes_count'] ?> <?= e(com_t($t, 'attendees')) ?>
      <?php if ((int)$event['capacity'] > 0): ?>/ <?= (int)$event['capacity'] ?><?php endif; ?></span>
    <span>· <?= (int)$event['maybe_count'] ?> <?= e(com_t($t, 'rsvp_maybe')) ?></span>
  </p>
  <div class="com-body"><?= nl2br(e($event['description'])) ?></div>
  <?php if ($member !== null && ($event['status'] ?? '') === 'active'): ?>
    <div class="com-actions">
      <?php foreach (['yes' => 'rsvp_yes', 'maybe' => 'rsvp_maybe', 'no' => 'rsvp_no'] as $status => $key): ?>
        <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="event_rsvp">
          <input type="hidden" name="event_id" value="<?= $eventId ?>">
          <input type="hidden" name="status" value="<?= e($status) ?>">
          <button type="submit" class="com-btn com-btn-sm <?= $myRsvp === $status ? 'com-btn-red' : 'com-btn-ghost' ?>"
                  <?= $status === 'yes' && $full && $myRsvp !== 'yes' ? 'disabled' : '' ?>>
            <?= $myRsvp === $status ? '✓ ' : '' ?><?= e(com_t($t, $key)) ?></button>
        </form>
      <?php endforeach; ?>
    </div>
  <?php elseif ($member === null): ?>
    <p><a class="com-btn com-btn-ghost com-btn-sm" href="<?= e(com_url(['view' => 'login', 'lang' => $lang])) ?>"><?= e(com_t($t, 'login')) ?></a></p>
  <?php endif; ?>
</article>
<section class="com-card">
  <h3><?= e(com_t($t, 'attendees')) ?> (<?= count($attendees) ?>)</h3>
  <ol class="com-leaders">
    <?php foreach ($attendees as $attendee): ?>
      <li><?= com_member_link($attendee, $lang) ?>
        <span class="com-tag"><?= e(com_t($t, $attendee['rsvp_status'] === 'yes' ? 'rsvp_yes' : 'rsvp_maybe')) ?></span></li>
    <?php endforeach; ?>
    <?php if ($attendees === []): ?><li class="com-muted"><?= e(com_t($t, 'no_results')) ?></li><?php endif; ?>
  </ol>
</section>
<?php
    }
}
if ($view === 'new_event') {
    if ($member === null) {
        echo '<p class="com-empty"><a href="' . e(com_url(['view' => 'login', 'lang' => $lang])) . '">'
            . e(com_t($t, 'login')) . '</a> · ' . e(com_t($t, 'login_required')) . '</p>';
    } else {
        ?>
<section class="com-card com-form-card">
  <h1><?= e(com_t($t, 'new_event')) ?></h1>
  <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="event_create">
    <label><?= e(com_t($t, 'title_field')) ?>
      <input type="text" name="title" maxlength="<?= MV_COM_MAX_TITLE ?>" required></label>
    <label><?= e(com_t($t, 'body')) ?>
      <textarea name="description" rows="5" maxlength="<?= MV_COM_MAX_BODY ?>" required data-counter></textarea>
      <small class="com-muted"><span data-counter-out><?= MV_COM_MAX_BODY ?></span> <?= e(com_t($t, 'chars_left')) ?></small>
    </label>
    <label><?= e(com_t($t, 'event_location')) ?>
      <input type="text" name="location" maxlength="190"></label>
    <label><?= e(com_t($t, 'event_date')) ?>
      <input type="datetime-local" name="starts_at" required></label>
    <label><?= e(com_t($t, 'capacity')) ?> (0 = ∞)
      <input type="number" name="capacity" min="0" max="100000" value="0"></label>
    <button type="submit" class="com-btn com-btn-red"><?= e(com_t($t, 'create')) ?> (+<?= com_points_for('event_create') ?> <?= e(com_t($t, 'points')) ?>)</button>
  </form>
</section>
<?php
    }
}
/* ---------- private messages ---------- */
if ($view === 'messages' || $view === 'thread') {
    if ($member === null) {
        echo '<p class="com-empty"><a href="' . e(com_url(['view' => 'login', 'lang' => $lang])) . '">'
            . e(com_t($t, 'login')) . '</a> · ' . e(com_t($t, 'login_required')) . '</p>';
    } elseif ($view === 'messages') {
        $conversations = com_conversations((int)$member['id']);
        ?>
<section class="com-hero small"><h1>✉ <?= e(com_t($t, 'inbox')) ?></h1></section>
<section class="com-card">
  <?php if ($conversations === []): ?><p class="com-muted"><?= e(com_t($t, 'no_results')) ?></p><?php endif; ?>
  <ul class="com-conversations">
    <?php foreach ($conversations as $conv): ?>
      <li>
        <a href="<?= e(com_url(['view' => 'thread', 'id' => (int)$conv['partner_id'], 'lang' => $lang])) ?>">
          <span class="com-avatar" style="--hue:<?= com_avatar_hue((string)$conv['username']) ?>"><?= e(com_initial((string)$conv['display_name'])) ?></span>
          <span class="com-conv-main">
            <b><?= e($conv['display_name']) ?></b>
            <small class="com-muted"><?= e(com_excerpt((string)$conv['last_body'], 80)) ?></small>
          </span>
          <span class="com-muted"><?= e(com_time_ago((string)$conv['last_at'], $lang)) ?></span>
          <?php if ((int)$conv['unread'] > 0): ?><span class="com-pill"><?= (int)$conv['unread'] ?></span><?php endif; ?>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php
    } else {
        $partnerId = (int)($_GET['id'] ?? 0);
        $partner = com_member_by_id($partnerId);
        if ($partner === null || $partnerId === (int)$member['id']) {
            echo '<p class="com-empty">' . e(com_t($t, 'no_results')) . '</p>';
        } else {
            $thread = com_thread((int)$member['id'], $partnerId);
            ?>
<p><a href="<?= e(com_url(['view' => 'messages', 'lang' => $lang])) ?>">← <?= e(com_t($t, 'inbox')) ?></a></p>
<section class="com-card">
  <h2><?= com_member_link($partner, $lang) ?>
    <small class="com-muted">@<?= e($partner['username']) ?> · <?= e(com_t($t, 'level')) ?> <?= (int)$partner['level'] ?></small></h2>
  <div class="com-thread" data-thread>
    <?php if ($thread === []): ?><p class="com-muted"><?= e(com_t($t, 'no_results')) ?></p><?php endif; ?>
    <?php foreach ($thread as $msg): ?>
      <?php $mine = (int)$msg['sender_id'] === (int)$member['id']; ?>
      <div class="com-msg <?= $mine ? 'mine' : 'theirs' ?>">
        <div class="com-body"><?= nl2br(e($msg['body'])) ?></div>
        <small class="com-muted"><?= e(date('Y-m-d H:i', strtotime((string)$msg['created_at']))) ?>
          <?php if ($mine): ?>· <?= !empty($msg['is_read']) ? '✓✓' : '✓' ?><?php endif; ?></small>
        <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-inline-form com-msg-del">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="message_delete">
          <input type="hidden" name="message_id" value="<?= (int)$msg['id'] ?>">
          <input type="hidden" name="partner_id" value="<?= $partnerId ?>">
          <button type="submit" class="com-link-btn" title="<?= e(com_t($t, 'delete')) ?>">✕</button>
        </form>
      </div>
    <?php endforeach; ?>
  </div>
  <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-form com-msg-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="message_send">
    <input type="hidden" name="recipient_id" value="<?= $partnerId ?>">
    <label><?= e(com_t($t, 'message_to')) ?> <?= e($partner['display_name']) ?>
      <textarea name="body" rows="3" maxlength="<?= MV_COM_MAX_MESSAGE ?>" required
                placeholder="<?= e(com_t($t, 'write_reply')) ?>" data-counter></textarea>
      <small class="com-muted"><span data-counter-out><?= MV_COM_MAX_MESSAGE ?></span> <?= e(com_t($t, 'chars_left')) ?></small>
    </label>
    <button type="submit" class="com-btn com-btn-red"><?= e(com_t($t, 'send')) ?></button>
  </form>
</section>
<?php
        }
    }
}
com_foot($t);
