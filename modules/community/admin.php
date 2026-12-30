<?php
/**
 * Mechavision Community — admin / moderation panel.
 *
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';
if (empty($_SESSION['admin_id'])) {
    header('Location: ../../admin/login.php');
    exit;
}
[$lang, $t] = com_lang();
$ready = com_tables_ready();
$tab = (string)($_GET['tab'] ?? 'dashboard');
$allowedTabs = ['dashboard', 'topics', 'posts', 'members', 'badges',
                'groups', 'polls', 'events', 'categories', 'reports'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'dashboard';
}
function com_admin_redirect(string $tab, string $lang): void
{
    header('Location: admin.php?tab=' . urlencode($tab) . '&lang=' . urlencode($lang));
    exit;
}
function com_admin_action_form(string $action, int $id, string $label, string $lang, string $tab, bool $danger = false): void
{
    ?>
<form method="post" action="admin.php?tab=<?= e($tab) ?>&lang=<?= e($lang) ?>" class="com-inline-form"
      <?= $danger ? 'onsubmit="return confirm(\'Are you sure?\')"' : '' ?>>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="<?= e($action) ?>">
  <input type="hidden" name="id" value="<?= $id ?>">
  <button type="submit" class="com-btn com-btn-sm <?= $danger ? 'com-btn-danger' : 'com-btn-ghost' ?>"><?= e($label) ?></button>
</form>
<?php
}
/* POST actions                                                        */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$ready) {
        flash('error', com_t($t, 'install_text'));
        com_admin_redirect('dashboard', $lang);
    }
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    switch ($action) {
        /* ---- topics ---- */
        case 'topic_pin':
            com_exec('UPDATE mv_com_topics SET is_pinned = 1 - is_pinned WHERE id = ?', [$id]);
            break;
        case 'topic_lock':
            com_exec(
                "UPDATE mv_com_topics SET status = CASE WHEN status = 'locked' THEN 'open' ELSE 'locked' END WHERE id = ?",
                [$id]
            );
            break;
        case 'topic_hide':
            com_exec(
                "UPDATE mv_com_topics SET status = CASE WHEN status = 'hidden' THEN 'open' ELSE 'hidden' END WHERE id = ?",
                [$id]
            );
            break;
        case 'topic_delete':
            com_exec('DELETE FROM mv_com_topics WHERE id = ?', [$id]);
            break;
        /* ---- posts / replies ---- */
        case 'post_hide':
            com_exec(
                "UPDATE mv_com_posts SET status = CASE WHEN status = 'hidden' THEN 'visible' ELSE 'hidden' END WHERE id = ?",
                [$id]
            );
            break;
        case 'post_delete':
            com_exec('DELETE FROM mv_com_posts WHERE id = ?', [$id]);
            break;
        case 'group_post_hide':
            com_exec(
                "UPDATE mv_com_group_posts SET status = CASE WHEN status = 'hidden' THEN 'visible' ELSE 'hidden' END WHERE id = ?",
                [$id]
            );
            break;
        case 'group_post_delete':
            com_exec('DELETE FROM mv_com_group_posts WHERE id = ?', [$id]);
            break;
        /* ---- members ---- */
        case 'member_ban':
            com_exec(
                "UPDATE mv_com_members SET status = CASE WHEN status = 'banned' THEN 'active' ELSE 'banned' END WHERE id = ?",
                [$id]
            );
            break;
        case 'member_mute':
            $hours = max(1, min(24 * 30, (int)($_POST['hours'] ?? 24)));
            com_exec(
                'UPDATE mv_com_members SET muted_until = NOW() + INTERVAL ? HOUR WHERE id = ?',
                [$hours, $id]
            );
            break;
        case 'member_unmute':
            com_exec('UPDATE mv_com_members SET muted_until = NULL WHERE id = ?', [$id]);
            break;
        case 'member_role':
            $role = (string)($_POST['role'] ?? 'member');
            if (in_array($role, ['member', 'moderator'], true)) {
                com_exec('UPDATE mv_com_members SET role = ? WHERE id = ?', [$role, $id]);
            }
            break;
        case 'member_points':
            $delta = max(-10000, min(10000, (int)($_POST['delta'] ?? 0)));
            $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 190);
            if ($delta !== 0) {
                com_award_points($id, 'admin_adjust', $delta, $note);
            }
            break;
        case 'member_delete':
            com_exec('DELETE FROM mv_com_members WHERE id = ?', [$id]);
            break;
        case 'member_sync_badges':
            com_sync_badges($id);
            break;
        /* ---- badges ---- */
        case 'badge_save':
            $code = strtolower(trim((string)($_POST['code'] ?? '')));
            $code = preg_replace('/[^a-z0-9_]+/', '_', $code);
            $fields = [
                'name_ku' => mb_substr(trim((string)($_POST['name_ku'] ?? '')), 0, 120),
                'name_ar' => mb_substr(trim((string)($_POST['name_ar'] ?? '')), 0, 120),
                'name_en' => mb_substr(trim((string)($_POST['name_en'] ?? '')), 0, 120),
                'description_ku' => mb_substr(trim((string)($_POST['description_ku'] ?? '')), 0, 300),
                'description_ar' => mb_substr(trim((string)($_POST['description_ar'] ?? '')), 0, 300),
                'description_en' => mb_substr(trim((string)($_POST['description_en'] ?? '')), 0, 300),
                'icon' => mb_substr(trim((string)($_POST['icon'] ?? '◉')), 0, 16) ?: '◉',
                'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            ];
            if ($id > 0) {
                com_exec(
                    'UPDATE mv_com_badges SET name_ku=?, name_ar=?, name_en=?,
                        description_ku=?, description_ar=?, description_en=?, icon=?, is_active=?
                     WHERE id = ?',
                    [...array_values($fields), $id]
                );
            } elseif ($code !== '') {
                com_exec(
                    'INSERT IGNORE INTO mv_com_badges
                        (code, name_ku, name_ar, name_en, description_ku, description_ar, description_en, icon, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$code, ...array_values($fields)]
                );
            }
            break;
        case 'badge_award':
            $memberId = (int)($_POST['member_id'] ?? 0);
            if ($memberId > 0 && $id > 0) {
                com_exec(
                    'INSERT IGNORE INTO mv_com_member_badges (member_id, badge_id, awarded_at) VALUES (?, ?, NOW())',
                    [$memberId, $id]
                );
            }
            break;
        case 'badge_revoke':
            $memberId = (int)($_POST['member_id'] ?? 0);
            com_exec(
                'DELETE FROM mv_com_member_badges WHERE member_id = ? AND badge_id = ?',
                [$memberId, $id]
            );
            break;
        case 'badge_delete':
            com_exec('DELETE FROM mv_com_badges WHERE id = ?', [$id]);
            break;
        /* ---- groups ---- */
        case 'group_hide':
            com_exec(
                "UPDATE mv_com_groups SET status = CASE WHEN status = 'hidden' THEN 'active' ELSE 'hidden' END WHERE id = ?",
                [$id]
            );
            break;
        case 'group_delete':
            com_exec('DELETE FROM mv_com_groups WHERE id = ?', [$id]);
            break;
        /* ---- polls ---- */
        case 'poll_close':
            com_exec(
                "UPDATE mv_com_polls SET status = CASE WHEN status = 'closed' THEN 'open' ELSE 'closed' END WHERE id = ?",
                [$id]
            );
            break;
        case 'poll_hide':
            com_exec(
                "UPDATE mv_com_polls SET status = CASE WHEN status = 'hidden' THEN 'closed' ELSE 'hidden' END WHERE id = ?",
                [$id]
            );
            break;
        case 'poll_delete':
            com_exec('DELETE FROM mv_com_polls WHERE id = ?', [$id]);
            break;
        /* ---- events ---- */
        case 'event_cancel':
            com_exec(
                "UPDATE mv_com_events SET status = CASE WHEN status = 'cancelled' THEN 'active' ELSE 'cancelled' END WHERE id = ?",
                [$id]
            );
            break;
        case 'event_hide':
            com_exec(
                "UPDATE mv_com_events SET status = CASE WHEN status = 'hidden' THEN 'active' ELSE 'hidden' END WHERE id = ?",
                [$id]
            );
            break;
        case 'event_delete':
            com_exec('DELETE FROM mv_com_events WHERE id = ?', [$id]);
            break;
        /* ---- categories ---- */
        case 'category_save':
            $fields = [
                mb_substr(trim((string)($_POST['name_ku'] ?? '')), 0, 190),
                mb_substr(trim((string)($_POST['name_ar'] ?? '')), 0, 190),
                mb_substr(trim((string)($_POST['name_en'] ?? '')), 0, 190),
                mb_substr(trim((string)($_POST['description_ku'] ?? '')), 0, 500),
                mb_substr(trim((string)($_POST['description_ar'] ?? '')), 0, 500),
                mb_substr(trim((string)($_POST['description_en'] ?? '')), 0, 500),
                mb_substr(trim((string)($_POST['icon'] ?? '◉')), 0, 16) ?: '◉',
                (int)($_POST['sort_order'] ?? 0),
                !empty($_POST['is_active']) ? 1 : 0,
            ];
            if ($id > 0) {
                com_exec(
                    'UPDATE mv_com_categories SET name_ku=?, name_ar=?, name_en=?,
                        description_ku=?, description_ar=?, description_en=?,
                        icon=?, sort_order=?, is_active=? WHERE id = ?',
                    [...$fields, $id]
                );
            } else {
                $slug = com_slug((string)($_POST['name_en'] ?? 'category'));
                if (com_scalar('SELECT COUNT(*) FROM mv_com_categories WHERE slug = ?', [$slug]) > 0) {
                    $slug .= '-' . substr(bin2hex(random_bytes(3)), 0, 6);
                }
                com_exec(
                    'INSERT INTO mv_com_categories
                        (slug, name_ku, name_ar, name_en, description_ku, description_ar,
                         description_en, icon, sort_order, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$slug, ...$fields]
                );
            }
            break;
        case 'category_delete':
            com_exec('DELETE FROM mv_com_categories WHERE id = ?', [$id]);
            break;
        /* ---- reports ---- */
        case 'report_resolve':
            com_exec(
                "UPDATE mv_com_reports SET status = 'resolved', resolved_at = NOW() WHERE id = ?",
                [$id]
            );
            break;
        case 'report_dismiss':
            com_exec(
                "UPDATE mv_com_reports SET status = 'dismissed', resolved_at = NOW() WHERE id = ?",
                [$id]
            );
            break;
        case 'report_hide_target':
            $report = com_one('SELECT * FROM mv_com_reports WHERE id = ?', [$id]);
            if ($report !== null) {
                $targetId = (int)$report['target_id'];
                match ((string)$report['target_type']) {
                    'topic' => com_exec("UPDATE mv_com_topics SET status = 'hidden' WHERE id = ?", [$targetId]),
                    'post' => com_exec("UPDATE mv_com_posts SET status = 'hidden' WHERE id = ?", [$targetId]),
                    'group_post' => com_exec("UPDATE mv_com_group_posts SET status = 'hidden' WHERE id = ?", [$targetId]),
                    'message' => com_exec(
                        'UPDATE mv_com_messages SET deleted_by_sender = 1, deleted_by_recipient = 1 WHERE id = ?',
                        [$targetId]
                    ),
                    default => 0,
                };
                com_exec(
                    "UPDATE mv_com_reports SET status = 'resolved', resolved_at = NOW() WHERE id = ?",
                    [$id]
                );
            }
            break;
    }
    if (function_exists('log_activity')) {
        log_activity('community_' . $action, 'id=' . $id);
    }
    flash('success', 'OK');
    com_admin_redirect($tab, $lang);
}
/* Render                                                              */
$member = null; // admin panel does not use the member session
com_head(com_t($t, 'admin') . ' · ' . com_t($t, 'title'), $lang, $t, $member, 0);
?>
<section class="com-hero small">
  <p class="com-kicker">◉ MECHAVISION · <?= e(com_t($t, 'moderation')) ?></p>
  <h1><?= e(com_t($t, 'admin')) ?> — <?= e(com_t($t, 'title')) ?></h1>
  <p class="com-muted"><?= e($_SESSION['admin_name'] ?? '') ?>
    · <a href="index.php?lang=<?= e($lang) ?>"><?= e(com_t($t, 'forum')) ?></a>
    · <a href="../../admin/index.php"><?= e(com_t($t, 'admin')) ?></a></p>
</section>
<nav class="com-tabs" aria-label="Admin">
  <?php foreach ($allowedTabs as $name): ?>
    <a href="admin.php?tab=<?= e($name) ?>&lang=<?= e($lang) ?>"
       class="<?= $tab === $name ? 'on' : '' ?>"><?= e(ucfirst($name)) ?></a>
  <?php endforeach; ?>
</nav>
<?php
if (!$ready) {
    ?>
<section class="com-card com-install">
  <h2><?= e(com_t($t, 'install_title')) ?></h2>
  <p><?= e(com_t($t, 'install_text')) ?></p>
  <p><code>modules/community/schema.sql</code></p>
  <ul class="com-table-list">
    <?php foreach (com_table_names() as $name): ?>
      <li><code><?= e($name) ?></code> — <?= table_exists($name) ? '✓' : '✗' ?></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php
    com_foot($t);
    exit;
}
/* ---------- dashboard ---------- */
if ($tab === 'dashboard') {
    $stats = com_community_stats();
    $extra = [
        'badges_awarded' => com_scalar('SELECT COUNT(*) FROM mv_com_member_badges'),
        'open_reports' => com_scalar("SELECT COUNT(*) FROM mv_com_reports WHERE status = 'open'"),
        'messages' => com_scalar('SELECT COUNT(*) FROM mv_com_messages'),
        'votes' => com_scalar('SELECT COUNT(*) FROM mv_com_poll_votes'),
        'rsvps_yes' => com_scalar("SELECT COUNT(*) FROM mv_com_event_rsvps WHERE status = 'yes'"),
        'likes' => com_scalar('SELECT COUNT(*) FROM mv_com_likes'),
        'points_total' => com_scalar('SELECT COALESCE(SUM(points),0) FROM mv_com_members'),
        'banned' => com_scalar("SELECT COUNT(*) FROM mv_com_members WHERE status = 'banned'"),
    ];
    $recentMembers = com_all(
        'SELECT id, username, display_name, points, level, created_at
         FROM mv_com_members ORDER BY id DESC LIMIT 8'
    );
    $recentTopics = com_topics(null, 8);
    $leaders = com_leaderboard(8);
    $openReports = com_all(
        "SELECT r.*, m.username AS reporter FROM mv_com_reports r
         JOIN mv_com_members m ON m.id = r.reporter_id
         WHERE r.status = 'open' ORDER BY r.id DESC LIMIT 8"
    );
    ?>
<div class="com-stats big">
  <span><b><?= (int)$stats['members'] ?></b><small><?= e(com_t($t, 'total_members')) ?></small></span>
  <span><b><?= (int)$stats['topics'] ?></b><small><?= e(com_t($t, 'total_topics')) ?></small></span>
  <span><b><?= (int)$stats['posts'] ?></b><small><?= e(com_t($t, 'total_posts')) ?></small></span>
  <span><b><?= (int)$stats['groups'] ?></b><small><?= e(com_t($t, 'groups')) ?></small></span>
  <span><b><?= (int)$stats['polls'] ?></b><small><?= e(com_t($t, 'polls')) ?></small></span>
  <span><b><?= (int)$stats['events'] ?></b><small><?= e(com_t($t, 'events')) ?></small></span>
  <span><b><?= (int)$stats['active_24h'] ?></b><small><?= e(com_t($t, 'online_hint')) ?></small></span>
  <span><b><?= (int)$extra['open_reports'] ?></b><small><?= e(com_t($t, 'reported')) ?></small></span>
</div>
<div class="com-stats">
  <span><b><?= (int)$extra['badges_awarded'] ?></b><small><?= e(com_t($t, 'badges')) ?></small></span>
  <span><b><?= (int)$extra['messages'] ?></b><small><?= e(com_t($t, 'messages')) ?></small></span>
  <span><b><?= (int)$extra['votes'] ?></b><small><?= e(com_t($t, 'votes')) ?></small></span>
  <span><b><?= (int)$extra['rsvps_yes'] ?></b><small>RSVP ✓</small></span>
  <span><b><?= (int)$extra['likes'] ?></b><small><?= e(com_t($t, 'likes')) ?></small></span>
  <span><b><?= number_format((int)$extra['points_total']) ?></b><small><?= e(com_t($t, 'points')) ?></small></span>
  <span><b><?= (int)$extra['banned'] ?></b><small><?= e(com_t($t, 'banned_role')) ?></small></span>
</div>
<div class="com-grid com-grid-3">
  <section class="com-card">
    <h3><?= e(com_t($t, 'members')) ?></h3>
    <ol class="com-leaders">
      <?php foreach ($recentMembers as $row): ?>
        <li><?= com_member_link($row, $lang) ?><b><?= number_format((int)$row['points']) ?></b>
          <small class="com-muted"><?= e(com_time_ago((string)$row['created_at'], $lang)) ?></small></li>
      <?php endforeach; ?>
    </ol>
  </section>
  <section class="com-card">
    <h3>🏆 <?= e(com_t($t, 'leaderboard')) ?></h3>
    <ol class="com-leaders" data-leaderboard>
      <?php foreach ($leaders as $i => $row): ?>
        <li><span class="com-rank"><?= e(com_rank_label($i + 1)) ?></span>
          <?= com_member_link($row, $lang) ?><b><?= number_format((int)$row['points']) ?></b></li>
      <?php endforeach; ?>
    </ol>
  </section>
  <section class="com-card">
    <h3>⚑ <?= e(com_t($t, 'reported')) ?> (<?= (int)$extra['open_reports'] ?>)</h3>
    <?php if ($openReports === []): ?><p class="com-muted"><?= e(com_t($t, 'no_results')) ?></p><?php endif; ?>
    <ul class="com-points-log">
      <?php foreach ($openReports as $report): ?>
        <li><span><?= e($report['target_type']) ?> #<?= (int)$report['target_id'] ?>
          · @<?= e($report['reporter']) ?></span>
          <small class="com-muted"><?= e(com_excerpt((string)$report['reason'], 60)) ?></small></li>
      <?php endforeach; ?>
    </ul>
    <a href="admin.php?tab=reports&lang=<?= e($lang) ?>"><?= e(com_t($t, 'moderation')) ?> ←</a>
  </section>
</div>
<h2 class="com-section-title"><?= e(com_t($t, 'recent_topics')) ?></h2>
<?php foreach ($recentTopics as $topic) { com_topic_card($topic, $lang, $t); } ?>
<?php
}
/* ---------- topics ---------- */
if ($tab === 'topics') {
    $filter = (string)($_GET['status'] ?? 'all');
    $where = '1=1';
    $params = [];
    if (in_array($filter, ['open', 'locked', 'hidden'], true)) {
        $where = 't.status = ?';
        $params[] = $filter;
    }
    $rows = com_all(
        "SELECT t.*, m.username, m.display_name, c.name_en AS category_name,
            (SELECT COUNT(*) FROM mv_com_posts p WHERE p.topic_id = t.id) AS reply_count
         FROM mv_com_topics t
         JOIN mv_com_members m ON m.id = t.member_id
         JOIN mv_com_categories c ON c.id = t.category_id
         WHERE {$where} ORDER BY t.is_pinned DESC, t.id DESC LIMIT 100",
        $params
    );
    ?>
<p class="com-filter">
  <?php foreach (['all', 'open', 'locked', 'hidden'] as $name): ?>
    <a class="com-tag <?= $filter === $name ? 'pin' : '' ?>"
       href="admin.php?tab=topics&status=<?= e($name) ?>&lang=<?= e($lang) ?>"><?= e($name) ?></a>
  <?php endforeach; ?>
</p>
<section class="com-card"><div class="com-table-wrap">
<table class="com-table">
  <thead><tr><th>#</th><th><?= e(com_t($t, 'topic')) ?></th><th><?= e(com_t($t, 'member')) ?></th>
    <th><?= e(com_t($t, 'category')) ?></th><th><?= e(com_t($t, 'status')) ?></th>
    <th><?= e(com_t($t, 'replies')) ?>/<?= e(com_t($t, 'views')) ?></th>
    <th><?= e(com_t($t, 'actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $row): ?>
    <tr>
      <td><?= (int)$row['id'] ?></td>
      <td><a href="index.php?view=topic&id=<?= (int)$row['id'] ?>&lang=<?= e($lang) ?>"><?= e($row['title']) ?></a>
        <br><small class="com-muted"><?= e(com_excerpt((string)$row['body'], 90)) ?></small></td>
      <td><?= com_member_link($row, $lang) ?></td>
      <td><?= e($row['category_name']) ?></td>
      <td><span class="com-tag"><?= e($row['status']) ?></span>
        <?php if (!empty($row['is_pinned'])): ?><span class="com-tag pin">📌</span><?php endif; ?></td>
      <td><?= (int)$row['reply_count'] ?> / <?= (int)$row['views'] ?></td>
      <td class="com-row-actions">
        <?php com_admin_action_form('topic_pin', (int)$row['id'], '📌', $lang, $tab); ?>
        <?php com_admin_action_form('topic_lock', (int)$row['id'], '🔒', $lang, $tab); ?>
        <?php com_admin_action_form('topic_hide', (int)$row['id'], com_t($t, 'hidden'), $lang, $tab); ?>
        <?php com_admin_action_form('topic_delete', (int)$row['id'], com_t($t, 'delete'), $lang, $tab, true); ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="7" class="com-muted"><?= e(com_t($t, 'no_results')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div></section>
<?php
}
/* ---------- posts ---------- */
if ($tab === 'posts') {
    $rows = com_all(
        'SELECT p.*, m.username, m.display_name, t.title AS topic_title
         FROM mv_com_posts p
         JOIN mv_com_members m ON m.id = p.member_id
         JOIN mv_com_topics t ON t.id = p.topic_id
         ORDER BY p.id DESC LIMIT 100'
    );
    $groupPosts = com_all(
        'SELECT gp.*, m.username, m.display_name, g.name AS group_name
         FROM mv_com_group_posts gp
         JOIN mv_com_members m ON m.id = gp.member_id
         JOIN mv_com_groups g ON g.id = gp.group_id
         ORDER BY gp.id DESC LIMIT 50'
    );
    ?>
<h2 class="com-section-title"><?= e(com_t($t, 'replies')) ?></h2>
<section class="com-card"><div class="com-table-wrap">
<table class="com-table">
  <thead><tr><th>#</th><th><?= e(com_t($t, 'body')) ?></th><th><?= e(com_t($t, 'member')) ?></th>
    <th><?= e(com_t($t, 'topic')) ?></th><th><?= e(com_t($t, 'status')) ?></th>
    <th><?= e(com_t($t, 'actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $row): ?>
    <tr>
      <td><?= (int)$row['id'] ?></td>
      <td><?= e(com_excerpt((string)$row['body'], 140)) ?>
        <br><small class="com-muted"><?= e(com_time_ago((string)$row['created_at'], $lang)) ?></small></td>
      <td><?= com_member_link($row, $lang) ?></td>
      <td><a href="index.php?view=topic&id=<?= (int)$row['topic_id'] ?>&lang=<?= e($lang) ?>"><?= e(com_excerpt((string)$row['topic_title'], 50)) ?></a></td>
      <td><span class="com-tag"><?= e($row['status']) ?></span></td>
      <td class="com-row-actions">
        <?php com_admin_action_form('post_hide', (int)$row['id'], com_t($t, 'hidden'), $lang, $tab); ?>
        <?php com_admin_action_form('post_delete', (int)$row['id'], com_t($t, 'delete'), $lang, $tab, true); ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="com-muted"><?= e(com_t($t, 'no_results')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div></section>
<h2 class="com-section-title"><?= e(com_t($t, 'group_posts')) ?></h2>
<section class="com-card"><div class="com-table-wrap">
<table class="com-table">
  <thead><tr><th>#</th><th><?= e(com_t($t, 'body')) ?></th><th><?= e(com_t($t, 'member')) ?></th>
    <th><?= e(com_t($t, 'group')) ?></th><th><?= e(com_t($t, 'status')) ?></th>
    <th><?= e(com_t($t, 'actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($groupPosts as $row): ?>
    <tr>
      <td><?= (int)$row['id'] ?></td>
      <td><?= e(com_excerpt((string)$row['body'], 140)) ?></td>
      <td><?= com_member_link($row, $lang) ?></td>
      <td><?= e($row['group_name']) ?></td>
      <td><span class="com-tag"><?= e($row['status']) ?></span></td>
      <td class="com-row-actions">
        <?php com_admin_action_form('group_post_hide', (int)$row['id'], com_t($t, 'hidden'), $lang, $tab); ?>
        <?php com_admin_action_form('group_post_delete', (int)$row['id'], com_t($t, 'delete'), $lang, $tab, true); ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if ($groupPosts === []): ?><tr><td colspan="6" class="com-muted"><?= e(com_t($t, 'no_results')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div></section>
<?php
}
/* ---------- members ---------- */
if ($tab === 'members') {
    $search = trim((string)($_GET['q'] ?? ''));
    $params = [];
    $where = '1=1';
    if ($search !== '') {
        $where = '(username LIKE ? OR display_name LIKE ? OR email LIKE ?)';
        $like = '%' . $search . '%';
        $params = [$like, $like, $like];
    }
    $rows = com_all(
        "SELECT * FROM mv_com_members WHERE {$where} ORDER BY points DESC, id ASC LIMIT 100",
        $params
    );
    ?>
<form method="get" action="admin.php" class="com-search">
  <input type="hidden" name="tab" value="members">
  <input type="hidden" name="lang" value="<?= e($lang) ?>">
  <input type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e(com_t($t, 'search_placeholder')) ?>">
  <button type="submit" class="com-btn com-btn-red"><?= e(com_t($t, 'search')) ?></button>
</form>
<section class="com-card"><div class="com-table-wrap">
<table class="com-table">
  <thead><tr><th>#</th><th><?= e(com_t($t, 'member')) ?></th><th><?= e(com_t($t, 'email')) ?></th>
    <th><?= e(com_t($t, 'points')) ?>/<?= e(com_t($t, 'level')) ?></th>
    <th><?= e(com_t($t, 'role')) ?>/<?= e(com_t($t, 'status')) ?></th>
    <th><?= e(com_t($t, 'actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $row): ?>
    <tr>
      <td><?= (int)$row['id'] ?></td>
      <td><?= com_member_link($row, $lang) ?><br><small class="com-muted">@<?= e($row['username']) ?>
        · <?= e(com_t($t, 'joined')) ?> <?= e(date('Y-m-d', strtotime((string)$row['created_at']))) ?></small></td>
      <td><small><?= e($row['email']) ?></small></td>
      <td><b><?= number_format((int)$row['points']) ?></b> · Lv <?= (int)$row['level'] ?>
        <div class="com-bar slim"><span style="width:<?= com_level_progress((int)$row['points']) ?>%"></span></div></td>
      <td><span class="com-tag"><?= e($row['role']) ?></span>
        <span class="com-tag <?= $row['status'] === 'banned' ? 'lock' : '' ?>"><?= e($row['status']) ?></span>
        <?php if (!empty($row['muted_until']) && strtotime((string)$row['muted_until']) > time()): ?>
          <br><small class="com-muted">🔇 <?= e($row['muted_until']) ?></small>
        <?php endif; ?></td>
      <td class="com-row-actions">
        <?php com_admin_action_form('member_ban', (int)$row['id'],
            $row['status'] === 'banned' ? com_t($t, 'active') : com_t($t, 'banned_role'), $lang, $tab, true); ?>
        <form method="post" action="admin.php?tab=members&lang=<?= e($lang) ?>" class="com-inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="member_mute">
          <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
          <input type="number" name="hours" value="24" min="1" max="720" class="com-num" title="hours">
          <button type="submit" class="com-btn com-btn-sm com-btn-ghost">🔇</button>
        </form>
        <?php com_admin_action_form('member_unmute', (int)$row['id'], '🔊', $lang, $tab); ?>
        <form method="post" action="admin.php?tab=members&lang=<?= e($lang) ?>" class="com-inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="member_role">
          <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
          <select name="role" class="com-num">
            <option value="member" <?= $row['role'] === 'member' ? 'selected' : '' ?>><?= e(com_t($t, 'member_role')) ?></option>
            <option value="moderator" <?= $row['role'] === 'moderator' ? 'selected' : '' ?>><?= e(com_t($t, 'moderator_role')) ?></option>
          </select>
          <button type="submit" class="com-btn com-btn-sm com-btn-ghost"><?= e(com_t($t, 'save')) ?></button>
        </form>
        <form method="post" action="admin.php?tab=members&lang=<?= e($lang) ?>" class="com-inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="member_points">
          <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
          <input type="number" name="delta" value="10" min="-10000" max="10000" class="com-num">
          <input type="text" name="note" maxlength="190" placeholder="note" class="com-num wide">
          <button type="submit" class="com-btn com-btn-sm com-btn-ghost">± <?= e(com_t($t, 'points')) ?></button>
        </form>
        <?php com_admin_action_form('member_sync_badges', (int)$row['id'], '🏅', $lang, $tab); ?>
        <?php com_admin_action_form('member_delete', (int)$row['id'], com_t($t, 'delete'), $lang, $tab, true); ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="com-muted"><?= e(com_t($t, 'no_results')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div></section>
<?php
}
/* ---------- badges ---------- */
if ($tab === 'badges') {
    $badges = com_all(
        'SELECT b.*, (SELECT COUNT(*) FROM mv_com_member_badges mb WHERE mb.badge_id = b.id) AS holders
         FROM mv_com_badges b ORDER BY b.id ASC'
    );
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId > 0 ? com_one('SELECT * FROM mv_com_badges WHERE id = ?', [$editId]) : null;
    $rules = com_badge_rules();
    ?>
<section class="com-card com-form-card">
  <h2><?= e(com_t($t, 'badge')) ?> — <?= $edit ? e(com_t($t, 'edit')) : e(com_t($t, 'create')) ?></h2>
  <form method="post" action="admin.php?tab=badges&lang=<?= e($lang) ?>" class="com-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="badge_save">
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <?php if ($edit === null): ?>
      <label>code <input type="text" name="code" required pattern="[a-z0-9_]+" placeholder="first_topic"></label>
    <?php else: ?>
      <p class="com-muted"><code><?= e($edit['code']) ?></code>
        <?php if (isset($rules[$edit['code']])): ?>
          · <?= e($rules[$edit['code']]['metric']) ?> ≥ <?= (int)$rules[$edit['code']]['threshold'] ?>
        <?php endif; ?></p>
    <?php endif; ?>
    <div class="com-grid com-grid-3">
      <label>name_ku <input type="text" name="name_ku" maxlength="120" value="<?= e($edit['name_ku'] ?? '') ?>"></label>
      <label>name_ar <input type="text" name="name_ar" maxlength="120" value="<?= e($edit['name_ar'] ?? '') ?>"></label>
      <label>name_en <input type="text" name="name_en" maxlength="120" value="<?= e($edit['name_en'] ?? '') ?>"></label>
      <label>description_ku <input type="text" name="description_ku" maxlength="300" value="<?= e($edit['description_ku'] ?? '') ?>"></label>
      <label>description_ar <input type="text" name="description_ar" maxlength="300" value="<?= e($edit['description_ar'] ?? '') ?>"></label>
      <label>description_en <input type="text" name="description_en" maxlength="300" value="<?= e($edit['description_en'] ?? '') ?>"></label>
    </div>
    <label>icon <input type="text" name="icon" maxlength="16" value="<?= e($edit['icon'] ?? '◉') ?>"></label>
    <label class="com-check"><input type="checkbox" name="is_active" value="1"
      <?= ($edit === null || !empty($edit['is_active'])) ? 'checked' : '' ?>> <?= e(com_t($t, 'active')) ?></label>
    <button type="submit" class="com-btn com-btn-red"><?= e(com_t($t, 'save')) ?></button>
  </form>
</section>
<section class="com-card"><div class="com-table-wrap">
<table class="com-table">
  <thead><tr><th>#</th><th>code</th><th><?= e(com_t($t, 'badge')) ?></th><th>rule</th>
    <th><?= e(com_t($t, 'members')) ?></th><th><?= e(com_t($t, 'status')) ?></th>
    <th><?= e(com_t($t, 'actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($badges as $badge): ?>
    <tr>
      <td><?= (int)$badge['id'] ?></td>
      <td><code><?= e($badge['code']) ?></code></td>
      <td><?= e($badge['icon']) ?> <?= e(com_local($badge, 'name', $lang)) ?>
        <br><small class="com-muted"><?= e(com_local($badge, 'description', $lang)) ?></small></td>
      <td><small><?= isset($rules[$badge['code']])
          ? e($rules[$badge['code']]['metric']) . ' ≥ ' . (int)$rules[$badge['code']]['threshold']
          : 'manual' ?></small></td>
      <td><?= (int)$badge['holders'] ?></td>
      <td><?= !empty($badge['is_active']) ? e(com_t($t, 'active')) : e(com_t($t, 'hidden')) ?></td>
      <td class="com-row-actions">
        <a class="com-btn com-btn-sm com-btn-ghost"
           href="admin.php?tab=badges&edit=<?= (int)$badge['id'] ?>&lang=<?= e($lang) ?>"><?= e(com_t($t, 'edit')) ?></a>
        <form method="post" action="admin.php?tab=badges&lang=<?= e($lang) ?>" class="com-inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="badge_award">
          <input type="hidden" name="id" value="<?= (int)$badge['id'] ?>">
          <input type="number" name="member_id" min="1" class="com-num" placeholder="member #">
          <button type="submit" class="com-btn com-btn-sm com-btn-ghost">🏅+</button>
        </form>
        <form method="post" action="admin.php?tab=badges&lang=<?= e($lang) ?>" class="com-inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="badge_revoke">
          <input type="hidden" name="id" value="<?= (int)$badge['id'] ?>">
          <input type="number" name="member_id" min="1" class="com-num" placeholder="member #">
          <button type="submit" class="com-btn com-btn-sm com-btn-ghost">🏅−</button>
        </form>
        <?php com_admin_action_form('badge_delete', (int)$badge['id'], com_t($t, 'delete'), $lang, $tab, true); ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div></section>
<?php
}
/* ---------- groups ---------- */
if ($tab === 'groups') {
    $rows = com_all(
        'SELECT g.*, m.username, m.display_name,
            (SELECT COUNT(*) FROM mv_com_group_members gm WHERE gm.group_id = g.id) AS member_count,
            (SELECT COUNT(*) FROM mv_com_group_posts gp WHERE gp.group_id = g.id) AS post_count
         FROM mv_com_groups g JOIN mv_com_members m ON m.id = g.owner_id
         ORDER BY g.id DESC LIMIT 100'
    );
    ?>
<section class="com-card"><div class="com-table-wrap">
<table class="com-table">
  <thead><tr><th>#</th><th><?= e(com_t($t, 'group')) ?></th><th><?= e(com_t($t, 'member')) ?></th>
    <th><?= e(com_t($t, 'members')) ?>/<?= e(com_t($t, 'posts')) ?></th>
    <th><?= e(com_t($t, 'status')) ?></th><th><?= e(com_t($t, 'actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $row): ?>
    <tr>
      <td><?= (int)$row['id'] ?></td>
      <td><a href="index.php?view=group&id=<?= (int)$row['id'] ?>&lang=<?= e($lang) ?>"><?= e($row['name']) ?></a>
        <br><small class="com-muted"><?= e(com_excerpt((string)$row['description'], 90)) ?></small></td>
      <td><?= com_member_link($row, $lang) ?></td>
      <td><?= (int)$row['member_count'] ?> / <?= (int)$row['post_count'] ?></td>
      <td><span class="com-tag"><?= e($row['status']) ?></span></td>
      <td class="com-row-actions">
        <?php com_admin_action_form('group_hide', (int)$row['id'], com_t($t, 'hidden'), $lang, $tab); ?>
        <?php com_admin_action_form('group_delete', (int)$row['id'], com_t($t, 'delete'), $lang, $tab, true); ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="com-muted"><?= e(com_t($t, 'no_results')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div></section>
<?php
}
/* ---------- polls ---------- */
if ($tab === 'polls') {
    $rows = com_all(
        'SELECT p.*, m.username, m.display_name,
            (SELECT COUNT(*) FROM mv_com_poll_votes v WHERE v.poll_id = p.id) AS vote_count
         FROM mv_com_polls p JOIN mv_com_members m ON m.id = p.member_id
         ORDER BY p.id DESC LIMIT 100'
    );
    ?>
<?php foreach ($rows as $row): ?>
  <?php com_poll_block($row, null, $lang, $t, true); ?>
  <p class="com-row-actions">
    <?php com_admin_action_form('poll_close', (int)$row['id'], com_t($t, 'closed') . '/' . com_t($t, 'open'), $lang, $tab); ?>
    <?php com_admin_action_form('poll_hide', (int)$row['id'], com_t($t, 'hidden'), $lang, $tab); ?>
    <?php com_admin_action_form('poll_delete', (int)$row['id'], com_t($t, 'delete'), $lang, $tab, true); ?>
  </p>
<?php endforeach; ?>
<?php if ($rows === []): ?><p class="com-empty"><?= e(com_t($t, 'no_results')) ?></p><?php endif; ?>
<?php
}
/* ---------- events ---------- */
if ($tab === 'events') {
    $rows = com_all(
        "SELECT e.*, m.username, m.display_name,
            (SELECT COUNT(*) FROM mv_com_event_rsvps r WHERE r.event_id = e.id AND r.status='yes') AS yes_count,
            (SELECT COUNT(*) FROM mv_com_event_rsvps r WHERE r.event_id = e.id AND r.status='maybe') AS maybe_count
         FROM mv_com_events e JOIN mv_com_members m ON m.id = e.member_id
         ORDER BY e.starts_at DESC LIMIT 100"
    );
    ?>
<section class="com-card"><div class="com-table-wrap">
<table class="com-table">
  <thead><tr><th>#</th><th><?= e(com_t($t, 'event')) ?></th><th><?= e(com_t($t, 'event_date')) ?></th>
    <th>RSVP</th><th><?= e(com_t($t, 'status')) ?></th><th><?= e(com_t($t, 'actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $row): ?>
    <tr>
      <td><?= (int)$row['id'] ?></td>
      <td><a href="index.php?view=event&id=<?= (int)$row['id'] ?>&lang=<?= e($lang) ?>"><?= e($row['title']) ?></a>
        <br><small class="com-muted"><?= e($row['location']) ?> · <?= e($row['display_name']) ?></small></td>
      <td><?= e(date('Y-m-d H:i', strtotime((string)$row['starts_at']))) ?></td>
      <td>✓ <?= (int)$row['yes_count'] ?><?= (int)$row['capacity'] > 0 ? '/' . (int)$row['capacity'] : '' ?>
        · ? <?= (int)$row['maybe_count'] ?></td>
      <td><span class="com-tag"><?= e($row['status']) ?></span></td>
      <td class="com-row-actions">
        <?php com_admin_action_form('event_cancel', (int)$row['id'], com_t($t, 'cancel'), $lang, $tab); ?>
        <?php com_admin_action_form('event_hide', (int)$row['id'], com_t($t, 'hidden'), $lang, $tab); ?>
        <?php com_admin_action_form('event_delete', (int)$row['id'], com_t($t, 'delete'), $lang, $tab, true); ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="com-muted"><?= e(com_t($t, 'no_results')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div></section>
<?php
}
/* ---------- categories ---------- */
if ($tab === 'categories') {
    $rows = com_all('SELECT * FROM mv_com_categories ORDER BY sort_order ASC, id ASC');
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId > 0 ? com_category_by_id($editId) : null;
    ?>
<section class="com-card com-form-card">
  <h2><?= e(com_t($t, 'category')) ?> — <?= $edit ? e(com_t($t, 'edit')) : e(com_t($t, 'create')) ?></h2>
  <form method="post" action="admin.php?tab=categories&lang=<?= e($lang) ?>" class="com-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="category_save">
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="com-grid com-grid-3">
      <label>name_ku <input type="text" name="name_ku" maxlength="190" value="<?= e($edit['name_ku'] ?? '') ?>"></label>
      <label>name_ar <input type="text" name="name_ar" maxlength="190" value="<?= e($edit['name_ar'] ?? '') ?>"></label>
      <label>name_en <input type="text" name="name_en" maxlength="190" value="<?= e($edit['name_en'] ?? '') ?>"></label>
      <label>description_ku <input type="text" name="description_ku" maxlength="500" value="<?= e($edit['description_ku'] ?? '') ?>"></label>
      <label>description_ar <input type="text" name="description_ar" maxlength="500" value="<?= e($edit['description_ar'] ?? '') ?>"></label>
      <label>description_en <input type="text" name="description_en" maxlength="500" value="<?= e($edit['description_en'] ?? '') ?>"></label>
    </div>
    <div class="com-grid com-grid-3">
      <label>icon <input type="text" name="icon" maxlength="16" value="<?= e($edit['icon'] ?? '◉') ?>"></label>
      <label>sort_order <input type="number" name="sort_order" value="<?= (int)($edit['sort_order'] ?? 0) ?>"></label>
      <label class="com-check"><input type="checkbox" name="is_active" value="1"
        <?= ($edit === null || !empty($edit['is_active'])) ? 'checked' : '' ?>> <?= e(com_t($t, 'active')) ?></label>
    </div>
    <button type="submit" class="com-btn com-btn-red"><?= e(com_t($t, 'save')) ?></button>
  </form>
</section>
<section class="com-card"><div class="com-table-wrap">
<table class="com-table">
  <thead><tr><th>#</th><th><?= e(com_t($t, 'category')) ?></th><th>slug</th>
    <th><?= e(com_t($t, 'status')) ?></th><th><?= e(com_t($t, 'actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $row): ?>
    <tr>
      <td><?= (int)$row['id'] ?></td>
      <td><?= e($row['icon']) ?> <?= e(com_local($row, 'name', $lang)) ?>
        <br><small class="com-muted"><?= e(com_local($row, 'description', $lang)) ?></small></td>
      <td><code><?= e($row['slug']) ?></code></td>
      <td><?= !empty($row['is_active']) ? e(com_t($t, 'active')) : e(com_t($t, 'hidden')) ?></td>
      <td class="com-row-actions">
        <a class="com-btn com-btn-sm com-btn-ghost"
           href="admin.php?tab=categories&edit=<?= (int)$row['id'] ?>&lang=<?= e($lang) ?>"><?= e(com_t($t, 'edit')) ?></a>
        <?php com_admin_action_form('category_delete', (int)$row['id'], com_t($t, 'delete'), $lang, $tab, true); ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div></section>
<?php
}
/* ---------- reports ---------- */
if ($tab === 'reports') {
    $filter = (string)($_GET['status'] ?? 'open');
    $where = '1=1';
    $params = [];
    if (in_array($filter, ['open', 'resolved', 'dismissed'], true)) {
        $where = 'r.status = ?';
        $params[] = $filter;
    }
    $rows = com_all(
        "SELECT r.*, m.username AS reporter, m.display_name AS reporter_name
         FROM mv_com_reports r JOIN mv_com_members m ON m.id = r.reporter_id
         WHERE {$where} ORDER BY r.id DESC LIMIT 100",
        $params
    );
    ?>
<p class="com-filter">
  <?php foreach (['open', 'resolved', 'dismissed', 'all'] as $name): ?>
    <a class="com-tag <?= $filter === $name ? 'pin' : '' ?>"
       href="admin.php?tab=reports&status=<?= e($name) ?>&lang=<?= e($lang) ?>"><?= e($name) ?></a>
  <?php endforeach; ?>
</p>
<section class="com-card"><div class="com-table-wrap">
<table class="com-table">
  <thead><tr><th>#</th><th><?= e(com_t($t, 'reported')) ?></th><th><?= e(com_t($t, 'member')) ?></th>
    <th><?= e(com_t($t, 'body')) ?></th><th><?= e(com_t($t, 'status')) ?></th>
    <th><?= e(com_t($t, 'actions')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $row): ?>
    <?php
    // Resolve a short preview of the reported content.
    $preview = '';
    $targetId = (int)$row['target_id'];
    if ($row['target_type'] === 'topic') {
        $found = com_one('SELECT title, body FROM mv_com_topics WHERE id = ?', [$targetId]);
        $preview = $found ? $found['title'] . ' — ' . com_excerpt((string)$found['body'], 80) : '';
    } elseif ($row['target_type'] === 'post') {
        $found = com_one('SELECT body FROM mv_com_posts WHERE id = ?', [$targetId]);
        $preview = $found ? com_excerpt((string)$found['body'], 120) : '';
    } elseif ($row['target_type'] === 'group_post') {
        $found = com_one('SELECT body FROM mv_com_group_posts WHERE id = ?', [$targetId]);
        $preview = $found ? com_excerpt((string)$found['body'], 120) : '';
    } elseif ($row['target_type'] === 'message') {
        $found = com_one('SELECT body FROM mv_com_messages WHERE id = ?', [$targetId]);
        $preview = $found ? com_excerpt((string)$found['body'], 120) : '';
    }
    ?>
    <tr>
      <td><?= (int)$row['id'] ?></td>
      <td><?= e($row['target_type']) ?> #<?= $targetId ?>
        <br><small class="com-muted"><?= e(com_time_ago((string)$row['created_at'], $lang)) ?></small></td>
      <td>@<?= e($row['reporter']) ?></td>
      <td><?= e($preview) ?>
        <?php if ($row['reason'] !== ''): ?><br><small class="com-muted">⚑ <?= e($row['reason']) ?></small><?php endif; ?></td>
      <td><span class="com-tag"><?= e($row['status']) ?></span></td>
      <td class="com-row-actions">
        <?php if ($row['status'] === 'open'): ?>
          <?php com_admin_action_form('report_hide_target', (int)$row['id'], com_t($t, 'hidden'), $lang, $tab, true); ?>
          <?php com_admin_action_form('report_resolve', (int)$row['id'], '✓', $lang, $tab); ?>
          <?php com_admin_action_form('report_dismiss', (int)$row['id'], '✕', $lang, $tab); ?>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="com-muted"><?= e(com_t($t, 'no_results')) ?></td></tr><?php endif; ?>
  </tbody>
</table></div></section>
<?php
}
com_foot($t);
