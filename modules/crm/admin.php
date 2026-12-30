<?php
/**
 * Mechavision CRM — admin: pipeline board, leads/deals CRUD,
 * activities + client timeline, quotation builder + print view,
 * campaigns/lists/segments/tags, follow-up reminders, funnel reports.
 * Auth: platform admin session. CSRF on every POST. Prepared only.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: ../../admin/login.php');
    exit;
}
$actor = (string)($_SESSION['admin_name'] ?? 'admin');
$lang = current_lang();
$all = require __DIR__ . '/lang.php';
$t = $all[$lang] ?? $all['ku'];
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$ready = false;
try {
    $ready = crm_tables_ready();
} catch (Throwable $ex) {
    $ready = false;
}
$tab = (string)($_GET['tab'] ?? 'board');
$tabs = ['board', 'leads', 'deals', 'activities', 'quotes', 'campaigns', 'segments', 'reports'];
if (!in_array($tab, $tabs, true)) {
    $tab = 'board';
}
$stageLabel = static fn(string $s): string => $t['stage_' . $s] ?? $s;

function crm_flash(string $type, string $msg): void
{
    $_SESSION['crm_flash'] = [$type, $msg];
}
function crm_back(string $tab): void
{
    header('Location: admin.php?tab=' . urlencode($tab));
    exit;
}
function crm_fetch(string $sql, array $params = []): array
{
    if (!function_exists('table_exists')) {
        return [];
    }
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}
function crm_fetch_one(string $sql, array $params = []): ?array
{
    $rows = crm_fetch($sql, $params);
    return $rows[0] ?? null;
}

/* ---------------- POST actions ---------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    if (!$ready) {
        crm_flash('err', $t['no_tables']);
        crm_back($tab);
    }
    try {
        switch ($action) {
            case 'move_deal':
                $ok = crm_move_deal((int)$_POST['deal_id'], (string)$_POST['stage'], $actor);
                if (($_POST['ajax'] ?? '') === '1') {
                    header('Content-Type: application/json; charset=UTF-8');
                    echo json_encode(['ok' => $ok, 'message' => $ok ? $t['moved'] : 'Error']);
                    exit;
                }
                crm_flash($ok ? 'ok' : 'err', $ok ? $t['moved'] : 'Error');
                crm_back('board');

            case 'lead_save':
                [$clean, $errors] = crm_validate_lead(array_merge($_POST, [
                    'lang' => $lang, 'consent' => 1,
                ]));
                if ($errors) {
                    crm_flash('err', $t['err_required']);
                    crm_back('leads');
                }
                $score = crm_score_lead($clean);
                $id = (int)($_POST['id'] ?? 0);
                if ($id > 0) {
                    db()->prepare(
                        'UPDATE mv_crm_leads SET name=?,email=?,phone=?,company=?,city=?,
                         project_type=?,budget=?,timeline=?,employees=?,message=?,source=?,
                         score=?,owner=?,follow_up_at=? WHERE id=?'
                    )->execute([
                        $clean['name'], $clean['email'], $clean['phone'], $clean['company'],
                        $clean['city'], $clean['project_type'], $clean['budget'],
                        $clean['timeline'], $clean['employees'], $clean['message'],
                        $clean['source'], $score, (string)($_POST['owner'] ?? ''),
                        ($_POST['follow_up_at'] ?? '') ?: null, $id,
                    ]);
                    crm_add_activity($id, 'note', 'Lead updated', 'Score ' . $score, $actor);
                } else {
                    $id = crm_create_lead($clean, (string)($_POST['owner'] ?? ''));
                }
                if ($id > 0 && trim((string)($_POST['tags'] ?? '')) !== '') {
                    crm_attach_tags($id, crm_parse_tags((string)$_POST['tags']));
                }
                crm_flash('ok', $t['saved']);
                crm_back('leads');

            case 'lead_delete':
                db()->prepare('DELETE FROM mv_crm_leads WHERE id = ?')
                    ->execute([(int)$_POST['id']]);
                crm_flash('ok', $t['deleted']);
                crm_back('leads');

            case 'deal_save':
                $stage = crm_is_stage((string)$_POST['stage']) ? (string)$_POST['stage'] : 'new';
                $id = (int)($_POST['id'] ?? 0);
                $params = [
                    (int)$_POST['lead_id'],
                    mb_substr(trim((string)$_POST['title']), 0, 200) ?: 'Deal',
                    $stage, max(0.0, (float)$_POST['value']),
                    (int)crm_clamp((float)($_POST['probability'] ?? crm_stage_probability($stage)), 0, 100),
                    (string)($_POST['owner'] ?? ''),
                    ($_POST['expected_close'] ?? '') ?: null,
                    mb_substr((string)($_POST['lost_reason'] ?? ''), 0, 255),
                ];
                if ($id > 0) {
                    $params[] = $id;
                    db()->prepare(
                        'UPDATE mv_crm_deals SET lead_id=?,title=?,stage=?,value=?,
                         probability=?,owner=?,expected_close=?,lost_reason=? WHERE id=?'
                    )->execute($params);
                } else {
                    db()->prepare(
                        'INSERT INTO mv_crm_deals
                         (lead_id,title,stage,value,probability,owner,expected_close,lost_reason)
                         VALUES (?,?,?,?,?,?,?,?)'
                    )->execute($params);
                }
                crm_flash('ok', $t['saved']);
                crm_back('deals');

            case 'deal_delete':
                db()->prepare('DELETE FROM mv_crm_deals WHERE id = ?')
                    ->execute([(int)$_POST['id']]);
                crm_flash('ok', $t['deleted']);
                crm_back('deals');

            case 'activity_add':
                $due = trim((string)($_POST['due_at'] ?? ''));
                crm_add_activity(
                    (int)$_POST['lead_id'], (string)$_POST['type'],
                    trim((string)$_POST['title']) ?: 'Note',
                    (string)($_POST['body'] ?? ''), $actor,
                    $due !== '' ? $due : null
                );
                crm_flash('ok', $t['saved']);
                crm_back('activities');

            case 'activity_done':
                db()->prepare(
                    "UPDATE mv_crm_activities SET status='done', done_at=NOW() WHERE id=?"
                )->execute([(int)$_POST['id']]);
                crm_flash('ok', $t['done']);
                crm_back('activities');

            case 'reminder_add':
                db()->prepare(
                    'INSERT INTO mv_crm_reminders (lead_id,title,due_at,owner) VALUES (?,?,?,?)'
                )->execute([(int)$_POST['lead_id'],
                    mb_substr(trim((string)$_POST['title']), 0, 200) ?: 'Follow up',
                    (string)$_POST['due_at'], (string)($_POST['owner'] ?? $actor)]);
                crm_flash('ok', $t['saved']);
                crm_back('activities');

            case 'reminder_done':
                db()->prepare(
                    "UPDATE mv_crm_reminders SET status='done', done_at=NOW() WHERE id=?"
                )->execute([(int)$_POST['id']]);
                crm_flash('ok', $t['done']);
                crm_back('activities');

            case 'reminder_snooze':
                $days = max(1, min(30, (int)($_POST['days'] ?? 3)));
                db()->prepare(
                    'UPDATE mv_crm_reminders SET due_at = DATE_ADD(CURDATE(), INTERVAL ? DAY),
                     snoozed_to = DATE_ADD(CURDATE(), INTERVAL ? DAY) WHERE id = ?'
                )->execute([$days, $days, (int)$_POST['id']]);
                crm_flash('ok', $t['saved']);
                crm_back('activities');

            case 'quote_save':
                $items = crm_items_from_post($_POST);
                if (!$items) {
                    crm_flash('err', $t['err_required']);
                    crm_back('quotes');
                }
                $id = crm_save_quotation([
                    'lead_id' => (int)($_POST['lead_id'] ?? 0),
                    'deal_id' => (int)($_POST['deal_id'] ?? 0),
                    'title' => (string)($_POST['title'] ?? 'Quotation'),
                    'currency' => (string)($_POST['currency'] ?? 'USD'),
                    'status' => (string)($_POST['status'] ?? 'draft'),
                    'discount_pct' => (float)($_POST['discount_pct'] ?? 0),
                    'tax_pct' => (float)($_POST['tax_pct'] ?? 0),
                    'valid_until' => (string)($_POST['valid_until'] ?? ''),
                    'notes' => (string)($_POST['notes'] ?? ''),
                ], $items);
                crm_flash('ok', $t['saved'] . ' ' . crm_quote_number($id));
                crm_back('quotes');

            case 'quote_status':
                $status = in_array($_POST['status'] ?? '', crm_quote_statuses(), true)
                    ? (string)$_POST['status'] : 'draft';
                db()->prepare('UPDATE mv_crm_quotations SET status = ? WHERE id = ?')
                    ->execute([$status, (int)$_POST['id']]);
                crm_flash('ok', $t['saved']);
                crm_back('quotes');

            case 'quote_delete':
                db()->prepare('DELETE FROM mv_crm_quotations WHERE id = ?')
                    ->execute([(int)$_POST['id']]);
                crm_flash('ok', $t['deleted']);
                crm_back('quotes');

            case 'campaign_save':
                db()->prepare(
                    'INSERT INTO mv_crm_campaigns
                     (list_id,segment_id,name,subject_ku,subject_ar,subject_en,
                      body_ku,body_ar,body_en,status,scheduled_at)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([
                    (int)($_POST['list_id'] ?? 0) ?: null,
                    (int)($_POST['segment_id'] ?? 0) ?: null,
                    mb_substr(trim((string)$_POST['name']), 0, 160) ?: 'Campaign',
                    (string)($_POST['subject_ku'] ?? ''), (string)($_POST['subject_ar'] ?? ''),
                    (string)($_POST['subject_en'] ?? ''),
                    (string)($_POST['body_ku'] ?? ''), (string)($_POST['body_ar'] ?? ''),
                    (string)($_POST['body_en'] ?? ''), 'draft',
                    ($_POST['scheduled_at'] ?? '') ?: null,
                ]);
                crm_flash('ok', $t['saved']);
                crm_back('campaigns');

            case 'campaign_queue':
                $n = crm_queue_campaign((int)$_POST['id']);
                crm_flash('ok', $t['send_queue'] . ': ' . $n);
                crm_back('campaigns');

            case 'campaign_delete':
                db()->prepare('DELETE FROM mv_crm_campaigns WHERE id = ?')
                    ->execute([(int)$_POST['id']]);
                crm_flash('ok', $t['deleted']);
                crm_back('campaigns');

            case 'list_save':
                $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower(trim((string)$_POST['slug'])));
                db()->prepare(
                    'INSERT INTO mv_crm_lists (slug,name_ku,name_ar,name_en,is_public)
                     VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE
                     name_ku=VALUES(name_ku),name_ar=VALUES(name_ar),name_en=VALUES(name_en)'
                )->execute([trim((string)$slug, '-') ?: 'list-' . time(),
                    (string)($_POST['name_ku'] ?? ''), (string)($_POST['name_ar'] ?? ''),
                    (string)($_POST['name_en'] ?? ''), !empty($_POST['is_public']) ? 1 : 0]);
                crm_flash('ok', $t['saved']);
                crm_back('segments');

            case 'segment_save':
                $rule = crm_rule_from_input(
                    (string)$_POST['field'], (string)$_POST['op'], (string)($_POST['value'] ?? '')
                );
                $existing = (int)($_POST['id'] ?? 0)
                    ? crm_fetch_one('SELECT * FROM mv_crm_segments WHERE id = ?', [(int)$_POST['id']])
                    : null;
                $rules = $existing ? crm_segment_rules($existing['rules_json'] ?? null) : [];
                if ($rule) {
                    $rules[] = $rule;
                }
                if ($existing) {
                    db()->prepare('UPDATE mv_crm_segments SET rules_json = ? WHERE id = ?')
                        ->execute([json_encode($rules, JSON_UNESCAPED_UNICODE), (int)$existing['id']]);
                } else {
                    db()->prepare(
                        'INSERT INTO mv_crm_segments (name_ku,name_ar,name_en,description,rules_json)
                         VALUES (?,?,?,?,?)'
                    )->execute([(string)($_POST['name_ku'] ?? ''), (string)($_POST['name_ar'] ?? ''),
                        (string)($_POST['name_en'] ?? ''), (string)($_POST['description'] ?? ''),
                        json_encode($rules, JSON_UNESCAPED_UNICODE)]);
                }
                crm_flash('ok', $t['saved']);
                crm_back('segments');

            case 'segment_delete':
                db()->prepare('DELETE FROM mv_crm_segments WHERE id = ?')
                    ->execute([(int)$_POST['id']]);
                crm_flash('ok', $t['deleted']);
                crm_back('segments');

            case 'tag_save':
                foreach (crm_parse_tags((string)($_POST['tags'] ?? '')) as $tag) {
                    db()->prepare('INSERT IGNORE INTO mv_crm_tags (name) VALUES (?)')->execute([$tag]);
                }
                crm_flash('ok', $t['saved']);
                crm_back('segments');

            case 'subscriber_add':
                if (!crm_valid_email((string)$_POST['email'])) {
                    crm_flash('err', $t['err_email']);
                    crm_back('campaigns');
                }
                crm_upsert_subscriber((string)$_POST['email'], (string)($_POST['name'] ?? ''),
                    $lang, array_filter([(string)($_POST['list_slug'] ?? '')]));
                crm_flash('ok', $t['saved']);
                crm_back('campaigns');

            case 'subscriber_status':
                $status = ($_POST['status'] ?? '') === 'unsubscribed' ? 'unsubscribed' : 'subscribed';
                db()->prepare(
                    'UPDATE mv_crm_subscribers SET status = ?,
                     unsubscribed_at = IF(? = \'unsubscribed\', NOW(), NULL) WHERE id = ?'
                )->execute([$status, $status, (int)$_POST['id']]);
                crm_flash('ok', $t['saved']);
                crm_back('campaigns');

            default:
                crm_flash('err', 'Unknown action');
                crm_back($tab);
        }
    } catch (Throwable $ex) {
        crm_flash('err', 'Error: ' . $ex->getMessage());
        crm_back($tab);
    }
}

/* ---------------- data ---------------- */
$leads = $deals = $activities = $reminders = $quotes = $campaigns = [];
$segments = $lists = $subscribers = $tags = [];
if ($ready) {
    $leads = crm_fetch('SELECT * FROM mv_crm_leads ORDER BY score DESC, created_at DESC LIMIT 500');
    $deals = crm_fetch(
        'SELECT d.*, l.name AS lead_name, l.company AS lead_company, l.score AS lead_score
         FROM mv_crm_deals d JOIN mv_crm_leads l ON l.id = d.lead_id
         ORDER BY d.updated_at DESC LIMIT 500'
    );
    $activities = crm_fetch(
        'SELECT a.*, l.name AS lead_name FROM mv_crm_activities a
         JOIN mv_crm_leads l ON l.id = a.lead_id ORDER BY a.created_at DESC LIMIT 200'
    );
    $reminders = table_exists('mv_crm_reminders') ? crm_fetch(
        'SELECT r.*, l.name AS lead_name FROM mv_crm_reminders r
         JOIN mv_crm_leads l ON l.id = r.lead_id
         WHERE r.status = \'open\' ORDER BY r.due_at ASC LIMIT 200'
    ) : [];
    $quotes = table_exists('mv_crm_quotations') ? crm_fetch(
        'SELECT q.*, l.name AS lead_name FROM mv_crm_quotations q
         LEFT JOIN mv_crm_leads l ON l.id = q.lead_id ORDER BY q.id DESC LIMIT 200'
    ) : [];
    $campaigns = table_exists('mv_crm_campaigns') ? crm_fetch(
        'SELECT c.*,
           (SELECT COUNT(*) FROM mv_crm_campaign_sends s WHERE s.campaign_id = c.id) AS sends,
           (SELECT COUNT(*) FROM mv_crm_campaign_sends s WHERE s.campaign_id = c.id AND s.opened_at IS NOT NULL) AS opened,
           (SELECT COUNT(*) FROM mv_crm_campaign_sends s WHERE s.campaign_id = c.id AND s.clicked_at IS NOT NULL) AS clicked,
           (SELECT COUNT(*) FROM mv_crm_campaign_sends s WHERE s.campaign_id = c.id AND s.bounced_at IS NOT NULL) AS bounced
         FROM mv_crm_campaigns c ORDER BY c.id DESC LIMIT 100'
    ) : [];
    $segments = table_exists('mv_crm_segments')
        ? crm_fetch('SELECT * FROM mv_crm_segments ORDER BY id') : [];
    $lists = table_exists('mv_crm_lists') ? crm_fetch(
        'SELECT li.*, (SELECT COUNT(*) FROM mv_crm_list_members m WHERE m.list_id = li.id) AS members
         FROM mv_crm_lists li ORDER BY li.id'
    ) : [];
    $subscribers = table_exists('mv_crm_subscribers')
        ? crm_fetch('SELECT * FROM mv_crm_subscribers ORDER BY id DESC LIMIT 300') : [];
    $tags = table_exists('mv_crm_tags') ? crm_fetch(
        'SELECT tg.*, (SELECT COUNT(*) FROM mv_crm_lead_tags lt WHERE lt.tag_id = tg.id) AS uses
         FROM mv_crm_tags tg ORDER BY tg.name'
    ) : [];
    // Attach tag names to leads for segment matching + display.
    if (table_exists('mv_crm_lead_tags')) {
        $tagRows = crm_fetch(
            'SELECT lt.lead_id, tg.name FROM mv_crm_lead_tags lt
             JOIN mv_crm_tags tg ON tg.id = lt.tag_id'
        );
        $byLead = [];
        foreach ($tagRows as $r) {
            $byLead[(int)$r['lead_id']][] = $r['name'];
        }
        foreach ($leads as &$lead) {
            $lead['tags'] = $byLead[(int)$lead['id']] ?? [];
        }
        unset($lead);
    }
}
$pipe = crm_pipeline_math($deals);
$counts = [];
foreach ($deals as $d) {
    $counts[$d['stage']] = ($counts[$d['stage']] ?? 0) + 1;
}
$funnel = crm_funnel($counts);
$dist = crm_score_distribution($leads);
$overdue = array_filter($reminders, static fn($r) => crm_is_overdue($r['due_at']));
$flash = $_SESSION['crm_flash'] ?? null;
unset($_SESSION['crm_flash']);

/* ---------------- quotation print view ---------------- */
if (isset($_GET['print_quote']) && $ready) {
    $quote = crm_fetch_one(
        'SELECT q.*, l.name AS lead_name, l.company AS lead_company, l.email AS lead_email
         FROM mv_crm_quotations q LEFT JOIN mv_crm_leads l ON l.id = q.lead_id WHERE q.id = ?',
        [(int)$_GET['print_quote']]
    );
    if ($quote) {
        $items = crm_fetch(
            'SELECT * FROM mv_crm_quotation_items WHERE quotation_id = ? ORDER BY sort_order, id',
            [(int)$quote['id']]
        );
        ?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e(crm_quote_number((int)$quote['id'])) ?> — Mechavision</title>
<link rel="stylesheet" href="../../assets/css/style.css">
<link rel="stylesheet" href="module.css"></head>
<body><main><section class="crm-admin"><div class="wrap">
<p class="no-print" style="margin-bottom:18px">
  <button class="btn btn-red small" onclick="window.print()"><?= e($t['print']) ?></button>
  <a class="btn btn-ghost small" href="admin.php?tab=quotes"><?= e($t['quotations']) ?></a></p>
<div class="crm-quote-doc">
  <div class="brandline">
    <div><h1>◉ MECHAVISION</h1><p class="muted">We build machines that see</p></div>
    <div><strong><?= e($t['quote_no']) ?> <?= e(crm_quote_number((int)$quote['id'])) ?></strong><br>
      <span class="muted"><?= e(date('Y-m-d', strtotime((string)$quote['created_at']))) ?></span><br>
      <span class="muted"><?= e($t['valid_until']) ?>: <?= e($quote['valid_until'] ?? '—') ?></span></div>
  </div>
  <p><strong><?= e($quote['title']) ?></strong></p>
  <p class="muted"><?= e($quote['lead_name'] ?? '') ?>
    <?= !empty($quote['lead_company']) ? '· ' . e($quote['lead_company']) : '' ?>
    <?= !empty($quote['lead_email']) ? '· ' . e($quote['lead_email']) : '' ?></p>
  <table><thead><tr><th>#</th><th><?= e($t['item']) ?></th><th><?= e($t['qty']) ?></th>
    <th><?= e($t['unit_price']) ?></th><th><?= e($t['discount']) ?></th><th><?= e($t['total']) ?></th></tr></thead>
  <tbody>
  <?php foreach ($items as $i => $it): ?>
    <tr><td><?= $i + 1 ?></td><td><?= e($it['description']) ?></td>
      <td><?= e(rtrim(rtrim((string)$it['qty'], '0'), '.')) ?></td>
      <td><?= e(crm_money((float)$it['unit_price'], (string)$quote['currency'])) ?></td>
      <td><?= e($it['discount_pct']) ?>%</td>
      <td><?= e(crm_money((float)$it['line_total'], (string)$quote['currency'])) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <div class="totals">
    <div><span><?= e($t['subtotal']) ?></span><span><?= e(crm_money((float)$quote['subtotal'], (string)$quote['currency'])) ?></span></div>
    <div><span><?= e($t['discount']) ?> (<?= e($quote['discount_pct']) ?>%)</span><span>−<?= e(crm_money((float)$quote['discount'], (string)$quote['currency'])) ?></span></div>
    <div><span><?= e($t['tax']) ?> (<?= e($quote['tax_pct']) ?>%)</span><span><?= e(crm_money((float)$quote['tax'], (string)$quote['currency'])) ?></span></div>
    <div class="grand"><span><?= e($t['total']) ?></span><span><?= e(crm_money((float)$quote['total'], (string)$quote['currency'])) ?></span></div>
  </div>
  <?php if (!empty($quote['notes'])): ?><p class="muted" style="margin-top:22px"><?= nl2br(e($quote['notes'])) ?></p><?php endif; ?>
</div>
</div></section></main></body></html>
        <?php
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="crm-csrf" content="<?= e(csrf_token()) ?>">
<title><?= e($t['admin_title']) ?> — Mechavision</title>
<link rel="stylesheet" href="../../assets/css/style.css">
<link rel="stylesheet" href="module.css">
</head>
<body>
<main><section class="crm-admin"><div class="wrap">
  <div class="crm-admin-head">
    <h1>◉ <?= e($t['admin_title']) ?></h1>
    <div class="crm-inline">
      <nav class="crm-lang" style="margin:0">
        <?php foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'English'] as $code => $label): ?>
        <a href="?tab=<?= e($tab) ?>&lang=<?= e($code) ?>" class="<?= $code === $lang ? 'on' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <a class="btn btn-ghost small" href="index.php?lang=<?= e($lang) ?>"><?= e($t['tab_lead']) ?></a>
      <a class="btn btn-ghost small" href="../../admin/index.php">Admin</a>
    </div>
  </div>

  <?php if ($flash): ?>
  <div class="alert <?= $flash[0] === 'ok' ? 'ok' : 'err' ?>"
       data-crm-flash="<?= e($flash[0]) ?>"><?= e($flash[1]) ?></div>
  <?php endif; ?>
  <?php if (!$ready): ?>
  <div class="alert err"><?= e($t['no_tables']) ?></div>
  <?php endif; ?>

  <nav class="crm-nav">
    <?php foreach (['board' => $t['board'], 'leads' => $t['leads'], 'deals' => $t['deals'],
        'activities' => $t['activities'], 'quotes' => $t['quotations'],
        'campaigns' => $t['campaigns'], 'segments' => $t['segments'],
        'reports' => $t['reports']] as $key => $label): ?>
    <a href="?tab=<?= e($key) ?>" class="<?= $tab === $key ? 'on' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>

  <div class="crm-cards">
    <div class="crm-card"><b><?= count($leads) ?></b><span><?= e($t['leads']) ?> · 🔥 <?= (int)$dist['hot'] ?></span></div>
    <div class="crm-card gold"><b><?= e(crm_money($pipe['open_value'])) ?></b><span><?= e($t['board']) ?> (<?= (int)$pipe['open_count'] ?>)</span></div>
    <div class="crm-card"><b><?= e(crm_money($pipe['weighted'])) ?></b><span><?= e($t['weighted']) ?></span></div>
    <div class="crm-card green"><b><?= e($pipe['win_rate']) ?>%</b><span><?= e($t['win_rate']) ?> · <?= (int)$pipe['won_count'] ?> <?= e($t['stage_won']) ?></span></div>
    <div class="crm-card"><b><?= count($overdue) ?></b><span><?= e($t['overdue']) ?> · <?= e($t['follow_up']) ?></span></div>
    <div class="crm-card gold"><b><?= e(crm_money($pipe['avg_deal'])) ?></b><span><?= e($t['avg_deal']) ?></span></div>
  </div>

<?php if ($tab === 'board'): ?>
  <div class="crm-toolbar">
    <input type="search" placeholder="<?= e($t['search']) ?>" data-crm-filter=".crm-board">
  </div>
  <div class="crm-board">
    <?php foreach (crm_stages() as $stage => $meta): ?>
    <?php $colDeals = array_filter($deals, static fn($d) => $d['stage'] === $stage); ?>
    <div class="crm-col" data-stage="<?= e($stage) ?>">
      <div class="crm-col-head">
        <h3><span class="crm-dot" style="background:<?= e($meta['color']) ?>"></span><?= e($stageLabel($stage)) ?></h3>
        <span class="crm-badge"><?= e($meta['prob']) ?>%</span>
      </div>
      <p class="crm-col-total"><?= count($colDeals) ?> · <?= e(crm_money($pipe['stages'][$stage]['value'])) ?></p>
      <?php if (!$colDeals): ?><div class="crm-empty">—</div><?php endif; ?>
      <?php foreach ($colDeals as $d): ?>
      <article class="crm-deal" draggable="true" data-deal-id="<?= (int)$d['id'] ?>"
               data-stage="<?= e($stage) ?>" data-value="<?= e($d['value']) ?>">
        <h4><?= e($d['title']) ?></h4>
        <p class="meta"><?= e($d['lead_name']) ?> · <?= e($t['score']) ?> <?= (int)$d['lead_score'] ?>
          <?php if (!empty($d['owner'])): ?>· <?= e($d['owner']) ?><?php endif; ?></p>
        <?php if (!empty($d['expected_close'])): ?>
        <p class="meta"><?= e($t['expected_close']) ?>: <?= e($d['expected_close']) ?></p>
        <?php endif; ?>
        <p class="val"><?= e(crm_money((float)$d['value'], (string)($d['currency'] ?? 'USD'))) ?></p>
        <form method="post" class="crm-inline">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="move_deal">
          <input type="hidden" name="deal_id" value="<?= (int)$d['id'] ?>">
          <select name="stage" aria-label="<?= e($t['status']) ?>">
            <?php foreach (crm_stage_keys() as $s): ?>
            <option value="<?= e($s) ?>" <?= $s === $stage ? 'selected' : '' ?>><?= e($stageLabel($s)) ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn btn-ghost small" type="submit">→</button>
        </form>
      </article>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
  </div>

<?php elseif ($tab === 'leads'): ?>
  <?php $editLead = isset($_GET['edit'])
      ? crm_fetch_one('SELECT * FROM mv_crm_leads WHERE id = ?', [(int)$_GET['edit']]) : null; ?>
  <div class="crm-box">
    <h2><?= $editLead ? e($t['edit']) : e($t['add']) ?> · <?= e($t['leads']) ?></h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="lead_save">
      <input type="hidden" name="id" value="<?= (int)($editLead['id'] ?? 0) ?>">
      <div class="crm-grid2">
        <div class="field"><label><?= e($t['name']) ?> *</label>
          <input name="name" required value="<?= e($editLead['name'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['email']) ?> *</label>
          <input name="email" type="email" required value="<?= e($editLead['email'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['phone']) ?></label>
          <input name="phone" value="<?= e($editLead['phone'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['company']) ?></label>
          <input name="company" value="<?= e($editLead['company'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['city']) ?></label>
          <input name="city" value="<?= e($editLead['city'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['project_type']) ?></label>
          <select name="project_type">
            <?php foreach (crm_project_types() as $v): ?>
            <option value="<?= e($v) ?>" <?= ($editLead['project_type'] ?? '') === $v ? 'selected' : '' ?>><?= e($t['type_' . $v] ?? $v) ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label><?= e($t['budget']) ?></label>
          <input name="budget" type="number" min="0" step="100" value="<?= e($editLead['budget'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['timeline']) ?></label>
          <select name="timeline">
            <?php foreach (crm_timelines() as $v): ?>
            <option value="<?= e($v) ?>" <?= ($editLead['timeline'] ?? '') === $v ? 'selected' : '' ?>><?= e($t['tl_' . $v] ?? $v) ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label><?= e($t['employees']) ?></label>
          <input name="employees" type="number" min="0" value="<?= e($editLead['employees'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['source']) ?></label>
          <select name="source">
            <?php foreach (crm_sources() as $v): ?>
            <option value="<?= e($v) ?>" <?= ($editLead['source'] ?? '') === $v ? 'selected' : '' ?>><?= e($t['src_' . $v] ?? $v) ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label><?= e($t['owner']) ?></label>
          <input name="owner" value="<?= e($editLead['owner'] ?? $actor) ?>"></div>
        <div class="field"><label><?= e($t['follow_up']) ?></label>
          <input name="follow_up_at" type="date" value="<?= e($editLead['follow_up_at'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['tags']) ?></label>
          <input name="tags" placeholder="vip, factory"></div>
      </div>
      <div class="field"><label><?= e($t['message']) ?></label>
        <textarea name="message" rows="3"><?= e($editLead['message'] ?? '') ?></textarea></div>
      <button class="btn btn-red small" type="submit"><?= e($t['save']) ?></button>
    </form>
  </div>

  <div class="crm-toolbar">
    <input type="search" placeholder="<?= e($t['search']) ?>" data-crm-filter="#leads-table">
    <a class="btn btn-ghost small" href="?tab=leads"><?= e($t['filter_all']) ?></a>
    <?php foreach (crm_stage_keys() as $s): ?>
    <a class="btn btn-ghost small" href="?tab=leads&stage=<?= e($s) ?>"><?= e($stageLabel($s)) ?></a>
    <?php endforeach; ?>
  </div>
  <?php $stageFilter = (string)($_GET['stage'] ?? ''); ?>
  <div class="crm-table-wrap"><table class="crm-table" id="leads-table">
    <thead><tr><th><?= e($t['score']) ?></th><th><?= e($t['name']) ?></th><th><?= e($t['company']) ?></th>
      <th><?= e($t['budget']) ?></th><th><?= e($t['status']) ?></th><th><?= e($t['owner']) ?></th>
      <th><?= e($t['follow_up']) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($leads as $lead): ?>
      <?php if ($stageFilter !== '' && $lead['stage'] !== $stageFilter) continue; ?>
      <?php $grade = crm_score_grade((int)$lead['score']);
            $bucket = crm_followup_bucket($lead['follow_up_at'] ?? null); ?>
      <tr>
        <td><span class="crm-score <?= e($grade) ?>"><?= (int)$lead['score'] ?></span><br>
          <span class="crm-badge <?= e($grade) ?>"><?= e($t[$grade]) ?></span></td>
        <td><strong><?= e($lead['name']) ?></strong><br>
          <a href="mailto:<?= e($lead['email']) ?>"><?= e($lead['email']) ?></a>
          <?php if (!empty($lead['phone'])): ?><br>
            <a href="<?= e(crm_whatsapp_link((string)$lead['phone'])) ?>" target="_blank" rel="noopener"><?= e($lead['phone']) ?></a>
          <?php endif; ?>
          <?php foreach ((array)($lead['tags'] ?? []) as $tag): ?>
            <span class="crm-tag"><?= e($tag) ?></span>
          <?php endforeach; ?></td>
        <td><?= e($lead['company']) ?><br><span style="color:var(--muted)"><?= e($lead['city']) ?> · <?= e($lead['project_type']) ?></span></td>
        <td><?= e(crm_money((float)$lead['budget'])) ?></td>
        <td><span class="crm-badge <?= e($lead['stage']) ?>"><?= e($stageLabel((string)$lead['stage'])) ?></span><br>
          <span style="color:var(--muted)"><?= e($lead['source']) ?></span></td>
        <td><?= e($lead['owner']) ?></td>
        <td><?= e($lead['follow_up_at'] ?? '—') ?>
          <?php if ($bucket === 'overdue'): ?><span class="crm-badge overdue"><?= e($t['overdue']) ?></span>
          <?php elseif ($bucket === 'today'): ?><span class="crm-badge today"><?= e($t['due_today']) ?></span><?php endif; ?></td>
        <td><div class="crm-inline">
          <a class="btn btn-ghost small" href="?tab=leads&lead=<?= (int)$lead['id'] ?>"><?= e($t['timeline_title']) ?></a>
          <a class="btn btn-ghost small" href="?tab=leads&edit=<?= (int)$lead['id'] ?>"><?= e($t['edit']) ?></a>
          <form method="post" data-confirm="<?= e($t['delete']) ?>?">
            <?= csrf_field() ?><input type="hidden" name="action" value="lead_delete">
            <input type="hidden" name="id" value="<?= (int)$lead['id'] ?>">
            <button class="btn danger small" type="submit"><?= e($t['delete']) ?></button>
          </form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>

  <?php if (isset($_GET['lead']) && $ready): ?>
    <?php $focus = crm_fetch_one('SELECT * FROM mv_crm_leads WHERE id = ?', [(int)$_GET['lead']]); ?>
    <?php if ($focus): ?>
    <div class="crm-box" style="margin-top:24px">
      <h2><?= e($t['timeline_title']) ?> — <?= e($focus['name']) ?>
        <span class="crm-score <?= e(crm_score_grade((int)$focus['score'])) ?>"><?= (int)$focus['score'] ?></span></h2>
      <p style="color:var(--muted);margin-bottom:16px">
        <?php foreach (crm_score_breakdown($focus) as $signal => $points): ?>
          <?= e($signal) ?>: <strong><?= (int)$points ?></strong> ·
        <?php endforeach; ?>
      </p>
      <div class="crm-timeline">
        <?php foreach (crm_lead_timeline((int)$focus['id']) as $event): ?>
        <div class="crm-event">
          <span class="crm-badge"><?= e($event['type']) ?></span>
          <span class="when"><?= e($event['at']) ?><?= $event['actor'] ? ' · ' . e($event['actor']) : '' ?></span>
          <h4><?= e($event['title']) ?></h4>
          <?php if ($event['body'] !== ''): ?><p><?= nl2br(e($event['body'])) ?></p><?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  <?php endif; ?>

<?php elseif ($tab === 'deals'): ?>
  <div class="crm-box">
    <h2><?= e($t['add']) ?> · <?= e($t['deals']) ?></h2>
    <form method="post"><div class="crm-grid2">
      <?= csrf_field() ?><input type="hidden" name="action" value="deal_save">
      <div class="field"><label><?= e($t['leads']) ?></label>
        <select name="lead_id" required>
          <?php foreach ($leads as $lead): ?>
          <option value="<?= (int)$lead['id'] ?>"><?= e($lead['name']) ?> — <?= e($lead['company']) ?></option>
          <?php endforeach; ?></select></div>
      <div class="field"><label><?= e($t['item']) ?></label><input name="title" required></div>
      <div class="field"><label><?= e($t['status']) ?></label>
        <select name="stage">
          <?php foreach (crm_stage_keys() as $s): ?>
          <option value="<?= e($s) ?>"><?= e($stageLabel($s)) ?></option>
          <?php endforeach; ?></select></div>
      <div class="field"><label><?= e($t['value']) ?> (USD)</label>
        <input name="value" type="number" min="0" step="100"></div>
      <div class="field"><label><?= e($t['probability']) ?></label>
        <input name="probability" type="number" min="0" max="100" placeholder="auto"></div>
      <div class="field"><label><?= e($t['owner']) ?></label>
        <input name="owner" value="<?= e($actor) ?>"></div>
      <div class="field"><label><?= e($t['expected_close']) ?></label>
        <input name="expected_close" type="date"></div>
      <div class="field"><label><?= e($t['stage_lost']) ?> / reason</label>
        <input name="lost_reason"></div>
    </div><button class="btn btn-red small" type="submit"><?= e($t['save']) ?></button></form>
  </div>
  <div class="crm-toolbar">
    <input type="search" placeholder="<?= e($t['search']) ?>" data-crm-filter="#deals-table">
  </div>
  <div class="crm-table-wrap"><table class="crm-table" id="deals-table">
    <thead><tr><th><?= e($t['item']) ?></th><th><?= e($t['leads']) ?></th><th><?= e($t['status']) ?></th>
      <th><?= e($t['value']) ?></th><th><?= e($t['probability']) ?></th><th><?= e($t['weighted']) ?></th>
      <th><?= e($t['owner']) ?></th><th><?= e($t['expected_close']) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($deals as $d): ?>
      <tr><td><strong><?= e($d['title']) ?></strong></td>
        <td><?= e($d['lead_name']) ?></td>
        <td><span class="crm-badge <?= e($d['stage']) ?>"><?= e($stageLabel((string)$d['stage'])) ?></span></td>
        <td><?= e(crm_money((float)$d['value'])) ?></td>
        <td><?= (int)$d['probability'] ?>%</td>
        <td><?= e(crm_money((float)$d['value'] * (int)$d['probability'] / 100)) ?></td>
        <td><?= e($d['owner']) ?></td>
        <td><?= e($d['expected_close'] ?? '—') ?></td>
        <td><form method="post" data-confirm="<?= e($t['delete']) ?>?">
          <?= csrf_field() ?><input type="hidden" name="action" value="deal_delete">
          <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
          <button class="btn danger small" type="submit"><?= e($t['delete']) ?></button>
        </form></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>

<?php elseif ($tab === 'activities'): ?>
  <div class="crm-two">
    <div class="crm-box">
      <h2><?= e($t['add']) ?> · <?= e($t['activities']) ?></h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="activity_add">
        <div class="field"><label><?= e($t['leads']) ?></label>
          <select name="lead_id" required>
            <?php foreach ($leads as $lead): ?>
            <option value="<?= (int)$lead['id'] ?>"><?= e($lead['name']) ?></option>
            <?php endforeach; ?></select></div>
        <div class="crm-grid2">
          <div class="field"><label><?= e($t['status']) ?></label>
            <select name="type">
              <?php foreach (['note', 'call', 'meeting', 'email', 'task'] as $v): ?>
              <option value="<?= e($v) ?>"><?= e($t[$v === 'email' ? 'email_act' : $v] ?? $v) ?></option>
              <?php endforeach; ?></select></div>
          <div class="field"><label><?= e($t['follow_up']) ?></label>
            <input name="due_at" type="datetime-local"></div>
        </div>
        <div class="field"><label><?= e($t['item']) ?></label><input name="title" required></div>
        <div class="field"><label><?= e($t['note']) ?></label><textarea name="body" rows="3"></textarea></div>
        <button class="btn btn-red small" type="submit"><?= e($t['save']) ?></button>
      </form>
      <h3><?= e($t['add']) ?> · <?= e($t['follow_up']) ?></h3>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="reminder_add">
        <div class="crm-grid2">
          <div class="field"><label><?= e($t['leads']) ?></label>
            <select name="lead_id" required>
              <?php foreach ($leads as $lead): ?>
              <option value="<?= (int)$lead['id'] ?>"><?= e($lead['name']) ?></option>
              <?php endforeach; ?></select></div>
          <div class="field"><label><?= e($t['follow_up']) ?></label>
            <input name="due_at" type="date" required value="<?= e(date('Y-m-d', time() + 86400)) ?>"></div>
        </div>
        <div class="field"><label><?= e($t['item']) ?></label><input name="title" required></div>
        <input type="hidden" name="owner" value="<?= e($actor) ?>">
        <button class="btn btn-ghost small" type="submit"><?= e($t['save']) ?></button>
      </form>
    </div>
    <div class="crm-box">
      <h2><?= e($t['follow_up']) ?> (<?= count($reminders) ?>)</h2>
      <?php foreach (crm_sort_by_due($reminders) as $r): ?>
        <?php $bucket = crm_followup_bucket($r['due_at']); ?>
        <div class="crm-event" style="margin-inline-start:32px">
          <span class="crm-badge <?= $bucket === 'overdue' ? 'overdue' : ($bucket === 'today' ? 'today' : '') ?>">
            <?= e($r['due_at']) ?><?= $bucket === 'overdue' ? ' · ' . e($t['overdue']) : '' ?></span>
          <h4><?= e($r['title']) ?></h4>
          <p><?= e($r['lead_name']) ?><?= $r['owner'] ? ' · ' . e($r['owner']) : '' ?></p>
          <div class="crm-inline" style="margin-top:8px">
            <form method="post"><?= csrf_field() ?>
              <input type="hidden" name="action" value="reminder_done">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-red small" type="submit">✓ <?= e($t['done']) ?></button></form>
            <form method="post" class="crm-inline"><?= csrf_field() ?>
              <input type="hidden" name="action" value="reminder_snooze">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <select name="days"><option value="1">+1d</option><option value="3" selected>+3d</option>
                <option value="7">+7d</option></select>
              <button class="btn btn-ghost small" type="submit">Snooze</button></form>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$reminders): ?><p class="crm-empty">—</p><?php endif; ?>
    </div>
  </div>
  <div class="crm-box">
    <h2><?= e($t['timeline_title']) ?></h2>
    <div class="crm-timeline">
      <?php foreach ($activities as $a): ?>
      <div class="crm-event">
        <span class="crm-badge"><?= e($a['type']) ?></span>
        <span class="when"><?= e($a['created_at']) ?> · <?= e($a['lead_name']) ?>
          <?= $a['actor'] ? '· ' . e($a['actor']) : '' ?></span>
        <h4><?= e($a['title']) ?></h4>
        <?php if (!empty($a['body'])): ?><p><?= nl2br(e($a['body'])) ?></p><?php endif; ?>
        <?php if ($a['status'] === 'open'): ?>
        <p style="margin-top:8px"><span class="crm-badge today"><?= e($t['open']) ?> · <?= e($a['due_at'] ?? '') ?></span></p>
        <form method="post" style="margin-top:8px"><?= csrf_field() ?>
          <input type="hidden" name="action" value="activity_done">
          <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
          <button class="btn btn-ghost small" type="submit">✓ <?= e($t['done']) ?></button></form>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

<?php elseif ($tab === 'quotes'): ?>
  <div class="crm-box">
    <h2><?= e($t['add']) ?> · <?= e($t['quotations']) ?></h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="quote_save">
      <div class="crm-grid2">
        <div class="field"><label><?= e($t['item']) ?></label>
          <input name="title" required placeholder="Vision inspection line"></div>
        <div class="field"><label><?= e($t['leads']) ?></label>
          <select name="lead_id"><option value="0">—</option>
            <?php foreach ($leads as $lead): ?>
            <option value="<?= (int)$lead['id'] ?>"><?= e($lead['name']) ?> — <?= e($lead['company']) ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label><?= e($t['deals']) ?></label>
          <select name="deal_id"><option value="0">—</option>
            <?php foreach ($deals as $d): ?>
            <option value="<?= (int)$d['id'] ?>"><?= e($d['title']) ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label><?= e($t['status']) ?></label>
          <select name="status">
            <?php foreach (crm_quote_statuses() as $v): ?>
            <option value="<?= e($v) ?>"><?= e($v) ?></option>
            <?php endforeach; ?></select></div>
        <div class="field"><label><?= e($t['valid_until']) ?></label>
          <input name="valid_until" type="date" value="<?= e(date('Y-m-d', time() + 21 * 86400)) ?>"></div>
        <div class="field"><label>Currency</label>
          <select name="currency">
            <?php foreach (crm_currencies() as $v): ?>
            <option value="<?= e($v) ?>"><?= e($v) ?></option>
            <?php endforeach; ?></select></div>
      </div>
      <table class="crm-items" data-quote-items>
        <thead><tr><th><?= e($t['item']) ?></th><th><?= e($t['qty']) ?></th>
          <th><?= e($t['unit_price']) ?></th><th><?= e($t['discount']) ?></th>
          <th><?= e($t['total']) ?></th><th></th></tr></thead>
        <tbody>
          <?php for ($i = 0; $i < 3; $i++): ?>
          <tr>
            <td><input name="item_desc[]" placeholder="Industrial camera + lens"></td>
            <td class="num"><input name="item_qty[]" type="number" min="0" step="0.5" value="1"></td>
            <td class="num"><input name="item_price[]" type="number" min="0" step="10"></td>
            <td class="num"><input name="item_disc[]" type="number" min="0" max="100" value="0"></td>
            <td data-line-total>$0.00</td>
            <td><button type="button" class="btn danger small" data-remove-item>✕</button></td>
          </tr>
          <?php endfor; ?>
        </tbody>
      </table>
      <button type="button" class="btn btn-ghost small" data-add-item>+ <?= e($t['item']) ?></button>
      <div class="crm-grid2" style="margin-top:16px">
        <div class="field"><label><?= e($t['discount']) ?></label>
          <input name="discount_pct" type="number" min="0" max="100" step="0.5" value="0"></div>
        <div class="field"><label><?= e($t['tax']) ?></label>
          <input name="tax_pct" type="number" min="0" max="100" step="0.5" value="0"></div>
      </div>
      <div class="crm-totals">
        <div><span><?= e($t['subtotal']) ?></span><span data-total="subtotal">$0.00</span></div>
        <div><span><?= e($t['discount']) ?></span><span data-total="discount">$0.00</span></div>
        <div><span><?= e($t['tax']) ?></span><span data-total="tax">$0.00</span></div>
        <div class="grand"><span><?= e($t['total']) ?></span><span data-total="total">$0.00</span></div>
      </div>
      <div class="field"><label><?= e($t['note']) ?></label>
        <textarea name="notes" rows="2"></textarea></div>
      <button class="btn btn-red small" type="submit"><?= e($t['save']) ?></button>
    </form>
  </div>
  <div class="crm-table-wrap"><table class="crm-table">
    <thead><tr><th><?= e($t['quote_no']) ?></th><th><?= e($t['item']) ?></th><th><?= e($t['leads']) ?></th>
      <th><?= e($t['status']) ?></th><th><?= e($t['total']) ?></th><th><?= e($t['valid_until']) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($quotes as $q): ?>
      <tr><td><?= e(crm_quote_number((int)$q['id'])) ?></td>
        <td><strong><?= e($q['title']) ?></strong></td>
        <td><?= e($q['lead_name'] ?? '—') ?></td>
        <td><span class="crm-badge <?= crm_quote_effective_status($q) === 'accepted' ? 'won' : '' ?>">
          <?= e(crm_quote_effective_status($q)) ?></span></td>
        <td><?= e(crm_money((float)$q['total'], (string)$q['currency'])) ?></td>
        <td><?= e($q['valid_until'] ?? '—') ?></td>
        <td><div class="crm-inline">
          <a class="btn btn-ghost small" href="?print_quote=<?= (int)$q['id'] ?>"><?= e($t['print']) ?></a>
          <form method="post" class="crm-inline"><?= csrf_field() ?>
            <input type="hidden" name="action" value="quote_status">
            <input type="hidden" name="id" value="<?= (int)$q['id'] ?>">
            <select name="status">
              <?php foreach (crm_quote_statuses() as $v): ?>
              <option value="<?= e($v) ?>" <?= $q['status'] === $v ? 'selected' : '' ?>><?= e($v) ?></option>
              <?php endforeach; ?></select>
            <button class="btn btn-ghost small" type="submit">→</button></form>
          <form method="post" data-confirm="<?= e($t['delete']) ?>?"><?= csrf_field() ?>
            <input type="hidden" name="action" value="quote_delete">
            <input type="hidden" name="id" value="<?= (int)$q['id'] ?>">
            <button class="btn danger small" type="submit"><?= e($t['delete']) ?></button></form>
        </div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>

<?php elseif ($tab === 'campaigns'): ?>
  <div class="crm-two">
    <div class="crm-box">
      <h2><?= e($t['add']) ?> · <?= e($t['campaigns']) ?></h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="campaign_save">
        <div class="field"><label><?= e($t['item']) ?></label><input name="name" required></div>
        <div class="crm-grid2">
          <div class="field"><label><?= e($t['segments']) ?> / list</label>
            <select name="list_id"><option value="0"><?= e($t['subscribers']) ?> (<?= e($t['filter_all']) ?>)</option>
              <?php foreach ($lists as $list): ?>
              <option value="<?= (int)$list['id'] ?>"><?= e($list['name_' . $lang] ?? $list['slug']) ?> (<?= (int)$list['members'] ?>)</option>
              <?php endforeach; ?></select></div>
          <div class="field"><label><?= e($t['follow_up']) ?></label>
            <input name="scheduled_at" type="datetime-local"></div>
        </div>
        <?php foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'English'] as $code => $label): ?>
        <div class="field"><label><?= e($t['campaign_subject']) ?> — <?= e($label) ?></label>
          <input name="subject_<?= e($code) ?>"></div>
        <div class="field"><label><?= e($label) ?></label>
          <textarea name="body_<?= e($code) ?>" rows="3"></textarea></div>
        <?php endforeach; ?>
        <button class="btn btn-red small" type="submit"><?= e($t['save']) ?></button>
      </form>
    </div>
    <div class="crm-box">
      <h2><?= e($t['add']) ?> · <?= e($t['subscribers']) ?></h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="subscriber_add">
        <div class="field"><label><?= e($t['name']) ?></label><input name="name"></div>
        <div class="field"><label><?= e($t['email']) ?> *</label>
          <input name="email" type="email" required></div>
        <div class="field"><label>List</label>
          <select name="list_slug"><option value="">—</option>
            <?php foreach ($lists as $list): ?>
            <option value="<?= e($list['slug']) ?>"><?= e($list['name_' . $lang] ?? $list['slug']) ?></option>
            <?php endforeach; ?></select></div>
        <button class="btn btn-ghost small" type="submit"><?= e($t['save']) ?></button>
      </form>
      <h3><?= e($t['subscribers']) ?> (<?= count($subscribers) ?>)</h3>
      <div class="crm-toolbar">
        <input type="search" placeholder="<?= e($t['search']) ?>" data-crm-filter="#subs-table">
      </div>
      <div class="crm-table-wrap"><table class="crm-table" id="subs-table">
        <thead><tr><th><?= e($t['email']) ?></th><th><?= e($t['lang_label']) ?></th>
          <th><?= e($t['status']) ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($subscribers as $s): ?>
          <tr><td><?= e($s['name']) ?><br><?= e($s['email']) ?></td>
            <td><?= e($s['lang']) ?></td>
            <td><span class="crm-badge <?= $s['status'] === 'subscribed' ? 'won' : 'lost' ?>"><?= e($s['status']) ?></span></td>
            <td><form method="post"><?= csrf_field() ?>
              <input type="hidden" name="action" value="subscriber_status">
              <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
              <input type="hidden" name="status"
                     value="<?= $s['status'] === 'subscribed' ? 'unsubscribed' : 'subscribed' ?>">
              <button class="btn btn-ghost small" type="submit">
                <?= $s['status'] === 'subscribed' ? 'Unsubscribe' : 'Re-subscribe' ?></button></form></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </div>
  </div>
  <div class="crm-table-wrap"><table class="crm-table">
    <thead><tr><th><?= e($t['campaigns']) ?></th><th><?= e($t['campaign_subject']) ?></th>
      <th><?= e($t['status']) ?></th><th>Sends</th><th>Open %</th><th>Click %</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($campaigns as $c): ?>
      <?php $stats = crm_campaign_stats((int)$c['sends'], (int)$c['opened'],
          (int)$c['clicked'], (int)$c['bounced'], 0); ?>
      <tr><td><strong><?= e($c['name']) ?></strong></td>
        <td><?= e($c['subject_' . $lang] ?? $c['subject_en']) ?></td>
        <td><span class="crm-badge"><?= e($c['status']) ?></span></td>
        <td><?= (int)$c['sends'] ?></td>
        <td><?= e($stats['open_rate']) ?>%</td>
        <td><?= e($stats['click_rate']) ?>%</td>
        <td><div class="crm-inline">
          <form method="post"><?= csrf_field() ?>
            <input type="hidden" name="action" value="campaign_queue">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button class="btn btn-red small" type="submit"><?= e($t['send_queue']) ?></button></form>
          <form method="post" data-confirm="<?= e($t['delete']) ?>?"><?= csrf_field() ?>
            <input type="hidden" name="action" value="campaign_delete">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button class="btn danger small" type="submit"><?= e($t['delete']) ?></button></form>
        </div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>

<?php elseif ($tab === 'segments'): ?>
  <div class="crm-two">
    <div class="crm-box">
      <h2><?= e($t['add']) ?> · <?= e($t['segments']) ?></h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="segment_save">
        <div class="crm-grid2">
          <div class="field"><label>کوردی</label><input name="name_ku"></div>
          <div class="field"><label>العربية</label><input name="name_ar"></div>
          <div class="field"><label>English</label><input name="name_en"></div>
          <div class="field"><label><?= e($t['note']) ?></label><input name="description"></div>
          <div class="field"><label>Field</label>
            <select name="field">
              <?php foreach (['stage', 'source', 'project_type', 'lang', 'city',
                  'company', 'score', 'budget', 'tags', 'owner'] as $f): ?>
              <option value="<?= e($f) ?>"><?= e($f) ?></option>
              <?php endforeach; ?></select></div>
          <div class="field"><label>Operator</label>
            <select name="op">
              <?php foreach (['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'contains',
                  'in', 'has_tag', 'not_has_tag', 'empty', 'not_empty'] as $op): ?>
              <option value="<?= e($op) ?>"><?= e($op) ?></option>
              <?php endforeach; ?></select></div>
        </div>
        <div class="field"><label><?= e($t['value']) ?></label>
          <input name="value" placeholder="70 / vision / factory"></div>
        <button class="btn btn-red small" type="submit"><?= e($t['save']) ?></button>
      </form>
      <h3><?= e($t['tags']) ?></h3>
      <p><?php foreach ($tags as $tag): ?>
        <span class="crm-tag"><?= e($tag['name']) ?> · <?= (int)$tag['uses'] ?></span>
      <?php endforeach; ?></p>
      <form method="post" class="crm-inline" style="margin-top:12px">
        <?= csrf_field() ?><input type="hidden" name="action" value="tag_save">
        <input name="tags" placeholder="vip, factory" style="min-width:220px">
        <button class="btn btn-ghost small" type="submit">+ <?= e($t['tags']) ?></button>
      </form>
    </div>
    <div class="crm-box">
      <h2><?= e($t['add']) ?> · List</h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="list_save">
        <div class="crm-grid2">
          <div class="field"><label>Slug</label><input name="slug" required placeholder="vision-news"></div>
          <div class="field"><label>کوردی</label><input name="name_ku"></div>
          <div class="field"><label>العربية</label><input name="name_ar"></div>
          <div class="field"><label>English</label><input name="name_en"></div>
        </div>
        <label class="crm-consent"><input type="checkbox" name="is_public" value="1" checked>
          <span>Public signup</span></label>
        <button class="btn btn-ghost small" type="submit"><?= e($t['save']) ?></button>
      </form>
      <h3>Lists</h3>
      <div class="crm-table-wrap"><table class="crm-table">
        <thead><tr><th>Slug</th><th><?= e($t['item']) ?></th><th><?= e($t['subscribers']) ?></th></tr></thead>
        <tbody>
        <?php foreach ($lists as $list): ?>
          <tr><td><?= e($list['slug']) ?></td>
            <td><?= e($list['name_' . $lang] ?? $list['name_en']) ?></td>
            <td><?= (int)$list['members'] ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </div>
  </div>
  <div class="crm-table-wrap"><table class="crm-table">
    <thead><tr><th><?= e($t['segments']) ?></th><th>Rules</th>
      <th><?= e($t['leads']) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($segments as $seg): ?>
      <?php $rules = crm_segment_rules($seg['rules_json'] ?? null);
            $members = crm_segment_filter($leads, $rules); ?>
      <tr><td><strong><?= e($seg['name_' . $lang] ?? $seg['name_en']) ?></strong><br>
          <span style="color:var(--muted)"><?= e($seg['description']) ?></span></td>
        <td><?php foreach ($rules as $rule): ?>
          <span class="crm-badge"><?= e($rule['field']) ?> <?= e($rule['op']) ?> <?= e($rule['value'] ?? '') ?></span>
        <?php endforeach; ?></td>
        <td><strong><?= count($members) ?></strong>
          <span style="color:var(--muted)">/ <?= count($leads) ?></span><br>
          <?= e(implode(', ', array_slice(array_column($members, 'name'), 0, 5))) ?></td>
        <td><div class="crm-inline">
          <form method="post" class="crm-inline"><?= csrf_field() ?>
            <input type="hidden" name="action" value="segment_save">
            <input type="hidden" name="id" value="<?= (int)$seg['id'] ?>">
            <select name="field"><option value="score">score</option><option value="tags">tags</option>
              <option value="stage">stage</option><option value="city">city</option></select>
            <select name="op"><option value="gte">gte</option><option value="eq">eq</option>
              <option value="has_tag">has_tag</option><option value="contains">contains</option></select>
            <input name="value" placeholder="+ rule" style="width:110px">
            <button class="btn btn-ghost small" type="submit">+</button></form>
          <form method="post" data-confirm="<?= e($t['delete']) ?>?"><?= csrf_field() ?>
            <input type="hidden" name="action" value="segment_delete">
            <input type="hidden" name="id" value="<?= (int)$seg['id'] ?>">
            <button class="btn danger small" type="submit"><?= e($t['delete']) ?></button></form>
        </div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>

<?php elseif ($tab === 'reports'): ?>
  <?php $funnelJson = json_encode(array_map(static fn($r) => [
      'stage' => $r['stage'], 'label' => $stageLabel($r['stage']),
      'reached' => $r['reached'], 'overall' => $r['overall'],
  ], $funnel['rows']), JSON_UNESCAPED_UNICODE); ?>
  <div class="crm-cards">
    <div class="crm-card"><b><?= e($funnel['overall']) ?>%</b><span><?= e($t['conversion']) ?> · <?= e($t['funnel']) ?></span></div>
    <div class="crm-card gold"><b><?= e(crm_money($pipe['forecast'])) ?></b><span>Forecast</span></div>
    <div class="crm-card green"><b><?= e(crm_money($pipe['won_value'])) ?></b><span><?= e($t['stage_won']) ?></span></div>
    <div class="crm-card"><b><?= e(crm_avg_cycle_days($deals)) ?>d</b><span>Avg cycle</span></div>
    <div class="crm-card"><b><?= e($dist['avg']) ?></b><span><?= e($t['score']) ?> avg · 🔥<?= (int)$dist['hot'] ?> · <?= (int)$dist['warm'] ?> · <?= (int)$dist['cold'] ?></span></div>
    <div class="crm-card"><b><?= $funnel['weakest'] ? e($stageLabel($funnel['weakest'])) : '—' ?></b><span>Weakest step</span></div>
  </div>
  <div class="crm-funnel-wrap">
    <div class="crm-box">
      <h2><?= e($t['funnel']) ?></h2>
      <canvas data-funnel='<?= e($funnelJson) ?>' width="640" height="330"></canvas>
    </div>
    <div class="crm-box">
      <h2><?= e($t['conversion']) ?></h2>
      <?php foreach ($funnel['rows'] as $row): ?>
      <div class="crm-bar-row">
        <span><?= e($stageLabel($row['stage'])) ?></span>
        <div class="crm-bar-track"><div class="crm-bar-fill"
          style="width:<?= e($row['overall']) ?>%"></div></div>
        <span><?= (int)$row['reached'] ?> · <?= e($row['step']) ?>%</span>
      </div>
      <?php endforeach; ?>
      <p style="color:var(--muted)"><?= e($t['stage_lost']) ?>: <?= (int)$funnel['lost'] ?></p>
    </div>
  </div>
  <div class="crm-two">
    <div class="crm-box">
      <h2><?= e($t['source']) ?></h2>
      <div class="crm-table-wrap"><table class="crm-table">
        <thead><tr><th><?= e($t['source']) ?></th><th><?= e($t['leads']) ?></th>
          <th>Share</th><th><?= e($t['budget']) ?></th></tr></thead>
        <tbody>
        <?php foreach (crm_source_stats($leads) as $g): ?>
          <tr><td><?= e($t['src_' . $g['key']] ?? $g['key']) ?></td>
            <td><?= (int)$g['count'] ?></td><td><?= e($g['share']) ?>%</td>
            <td><?= e(crm_money($g['value'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </div>
    <div class="crm-box">
      <h2><?= e($t['owner']) ?></h2>
      <div class="crm-table-wrap"><table class="crm-table">
        <thead><tr><th><?= e($t['owner']) ?></th><th><?= e($t['deals']) ?></th>
          <th><?= e($t['value']) ?></th><th><?= e($t['win_rate']) ?></th></tr></thead>
        <tbody>
        <?php foreach (crm_owner_stats($deals) as $g): ?>
          <tr><td><?= e($g['key']) ?></td><td><?= (int)$g['count'] ?></td>
            <td><?= e(crm_money($g['value'])) ?></td><td><?= e($g['win_rate']) ?>%</td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <h3><?= e($t['project_type']) ?></h3>
      <div class="crm-table-wrap"><table class="crm-table">
        <thead><tr><th><?= e($t['project_type']) ?></th><th><?= e($t['leads']) ?></th>
          <th><?= e($t['budget']) ?></th></tr></thead>
        <tbody>
        <?php foreach (crm_group_stats($leads, 'project_type') as $g): ?>
          <tr><td><?= e($t['type_' . $g['key']] ?? $g['key']) ?></td>
            <td><?= (int)$g['count'] ?></td><td><?= e(crm_money($g['value'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </div>
  </div>
<?php endif; ?>
</div></section></main>
<script src="module.js" defer></script>
</body>
</html>
