<?php
/**
 * Mechavision Support — admin console.
 *
 * Auth: the platform session ($_SESSION['admin_id']); unauthenticated
 * visitors are redirected to ../../admin/login.php. Every POST is CSRF
 * checked. Tabs: ticket queue · ticket detail · chat queue · departments
 * · SLA policies · canned replies · knowledge base · agents · stats.
 *
 * JSON endpoints for module.js (polling chat — NOT WebSockets):
 *   ?api=chat_poll&session=ID&since=ID
 *   ?api=chat_send (POST, csrf, session, body)
 *   ?api=chat_queue_count
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';
if (empty($_SESSION['admin_id'])) {
    header('Location: ../../admin/login.php');
    exit;
}
$lang = current_lang();
$L = require __DIR__ . '/lang.php';
$t = $L[$lang] ?? $L['en'];
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$installed = sup_installed();
$me = $installed ? sup_current_agent() : null;
$myName = $me['name'] ?? (string)($_SESSION['admin_name'] ?? 'Admin');
function sup_admin_json(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
/* =====================================================================
 * JSON API (chat polling)
 * ===================================================================== */
$api = $_GET['api'] ?? '';
if ($api !== '') {
    if (!$installed) {
        sup_admin_json(['ok' => false, 'error' => $t['tables_missing'], 'messages' => []], 503);
    }
    if ($api === 'chat_queue_count') {
        sup_admin_json(['ok' => true, 'waiting' => count(sup_chat_waiting())]);
    }
    if ($api === 'chat_poll') {
        $session = sup_chat((int)($_GET['session'] ?? 0));
        if (!$session) {
            sup_admin_json(['ok' => false, 'error' => 'no chat', 'messages' => []], 404);
        }
        $messages = [];
        foreach (sup_chat_messages((int)$session['id'], max(0, (int)($_GET['since'] ?? 0))) as $m) {
            $messages[] = [
                'id' => (int)$m['id'],
                'sender' => $m['sender'],
                'name' => $m['sender_name'],
                'body' => $m['body'],
                'at' => date('H:i', strtotime($m['created_at'])),
            ];
        }
        sup_admin_json([
            'ok' => true,
            'status' => $session['status'],
            'agent_name' => $session['agent_name'] ?? '',
            'position' => 0,
            'wait_minutes' => 0,
            'messages' => $messages,
        ]);
    }
    if ($api === 'chat_send' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
            sup_admin_json(['ok' => false, 'error' => 'CSRF'], 403);
        }
        $session = sup_chat((int)($_POST['session'] ?? 0));
        if (!$session || $session['status'] === 'ended') {
            sup_admin_json(['ok' => false, 'error' => $t['chat_ended']], 409);
        }
        // Replying to a waiting chat implicitly accepts it.
        if ($session['status'] === 'waiting' && $me) {
            sup_chat_accept((int)$session['id'], (int)$me['id']);
        }
        $body = sup_clean_body((string)($_POST['body'] ?? ''), 4000);
        if ($body === '' || !sup_chat_post((int)$session['id'], 'agent', $myName, $body)) {
            sup_admin_json(['ok' => false, 'error' => $t['invalid_input']], 422);
        }
        $messages = [];
        foreach (sup_chat_messages((int)$session['id'], 0, 500) as $m) {
            $messages[] = [
                'id' => (int)$m['id'],
                'sender' => $m['sender'],
                'name' => $m['sender_name'],
                'body' => $m['body'],
                'at' => date('H:i', strtotime($m['created_at'])),
            ];
        }
        sup_admin_json(['ok' => true, 'messages' => array_slice($messages, -20)]);
    }
    sup_admin_json(['ok' => false, 'error' => 'unknown api'], 404);
}
/* =====================================================================
 * POST actions
 * ===================================================================== */
$tab = in_array($_GET['tab'] ?? '', ['queue', 'chat', 'departments', 'sla', 'canned', 'kb', 'agents', 'stats'], true)
    ? $_GET['tab'] : 'queue';
$ticketId = (int)($_GET['ticket'] ?? 0);
$chatId = (int)($_GET['chat'] ?? 0);
$notice = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $ok = false;
    if (!$installed) {
        $notice = ['type' => 'warn', 'html' => e($t['tables_missing'])];
    } else {
        switch ($action) {
            /* ----- ticket detail actions ----- */
            case 'reply':
            case 'internal_note':
                $ticketId = (int)($_POST['ticket_id'] ?? 0);
                $internal = $action === 'internal_note';
                $ok = sup_add_message($ticketId, 'agent', $myName, (string)($_POST['body'] ?? ''), $internal);
                if ($ok && !empty($_POST['canned_id'])) {
                    sup_canned_used((int)$_POST['canned_id']);
                }
                if ($ok && !$internal && !empty($_POST['new_status'])) {
                    sup_set_status($ticketId, (string)$_POST['new_status'], $myName);
                }
                $tab = 'queue';
                break;
            case 'set_status':
                $ticketId = (int)($_POST['ticket_id'] ?? 0);
                $ok = sup_set_status($ticketId, (string)($_POST['status'] ?? ''), $myName);
                break;
            case 'assign':
                $ticketId = (int)($_POST['ticket_id'] ?? 0);
                $agentId = (int)($_POST['agent_id'] ?? 0);
                $ok = sup_assign($ticketId, $agentId > 0 ? $agentId : null, $myName);
                break;
            case 'auto_assign':
                $ticketId = (int)($_POST['ticket_id'] ?? 0);
                $ok = sup_auto_assign($ticketId, $myName) !== null;
                break;
            case 'assign_me':
                $ticketId = (int)($_POST['ticket_id'] ?? 0);
                $ok = $me !== null && sup_assign($ticketId, (int)$me['id'], $myName);
                break;
            case 'set_priority':
                $ticketId = (int)($_POST['ticket_id'] ?? 0);
                $ok = sup_set_priority($ticketId, (string)($_POST['priority'] ?? ''), $myName);
                break;
            case 'set_department':
                $ticketId = (int)($_POST['ticket_id'] ?? 0);
                $deptId = (int)($_POST['department_id'] ?? 0);
                $ok = sup_execute(
                    'UPDATE mv_sup_tickets SET department_id = ? WHERE id = ?',
                    [$deptId > 0 ? $deptId : null, $ticketId]
                ) >= 0;
                if ($ok) {
                    sup_log_event($ticketId, $myName, 'department', (string)$deptId);
                }
                break;
            case 'delete_ticket':
                $ticketId = (int)($_POST['ticket_id'] ?? 0);
                $ok = sup_execute('DELETE FROM mv_sup_tickets WHERE id = ?', [$ticketId]) >= 0;
                $ticketId = 0;
                $tab = 'queue';
                break;
            /* ----- departments ----- */
            case 'save_department':
                $tab = 'departments';
                $id = (int)($_POST['id'] ?? 0);
                $fields = [
                    sup_slug((string)($_POST['slug'] ?? $_POST['name_en'] ?? '')),
                    sup_clean((string)($_POST['name_en'] ?? ''), 120),
                    sup_clean((string)($_POST['name_ku'] ?? ''), 120),
                    sup_clean((string)($_POST['name_ar'] ?? ''), 120),
                    sup_clean((string)($_POST['desc_en'] ?? ''), 255),
                    sup_clean((string)($_POST['desc_ku'] ?? ''), 255),
                    sup_clean((string)($_POST['desc_ar'] ?? ''), 255),
                    sup_clean((string)($_POST['email'] ?? ''), 190),
                    !empty($_POST['is_active']) ? 1 : 0,
                    (int)($_POST['sort_order'] ?? 0),
                ];
                if ($fields[1] === '' && $fields[2] === '' && $fields[3] === '') {
                    $ok = false;
                    break;
                }
                if ($id > 0) {
                    $fields[] = $id;
                    $ok = sup_execute(
                        'UPDATE mv_sup_departments SET slug=?, name_en=?, name_ku=?, name_ar=?,
                                desc_en=?, desc_ku=?, desc_ar=?, email=?, is_active=?, sort_order=?
                          WHERE id=?',
                        $fields
                    ) >= 0;
                } else {
                    $ok = sup_execute(
                        'INSERT INTO mv_sup_departments
                            (slug, name_en, name_ku, name_ar, desc_en, desc_ku, desc_ar, email, is_active, sort_order)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        $fields
                    ) >= 0;
                }
                break;
            case 'delete_department':
                $tab = 'departments';
                $ok = sup_execute(
                    'DELETE FROM mv_sup_departments WHERE id = ?',
                    [(int)($_POST['id'] ?? 0)]
                ) >= 0;
                break;
            /* ----- SLA policies ----- */
            case 'save_sla':
                $tab = 'sla';
                $priority = (string)($_POST['priority'] ?? '');
                if (!in_array($priority, SUP_PRIORITIES, true)) {
                    $ok = false;
                    break;
                }
                $ok = sup_execute(
                    'INSERT INTO mv_sup_sla_policies
                        (priority, first_response_minutes, resolution_minutes, business_hours_only, is_active)
                     VALUES (?, ?, ?, ?, 1)
                     ON DUPLICATE KEY UPDATE
                        first_response_minutes = VALUES(first_response_minutes),
                        resolution_minutes = VALUES(resolution_minutes),
                        business_hours_only = VALUES(business_hours_only),
                        is_active = 1',
                    [
                        $priority,
                        max(1, (int)($_POST['first_response_minutes'] ?? 240)),
                        max(1, (int)($_POST['resolution_minutes'] ?? 1440)),
                        !empty($_POST['business_hours_only']) ? 1 : 0,
                    ]
                ) >= 0;
                break;
            /* ----- canned replies ----- */
            case 'save_canned':
                $tab = 'canned';
                $id = (int)($_POST['id'] ?? 0);
                $deptId = (int)($_POST['department_id'] ?? 0);
                $fields = [
                    $deptId > 0 ? $deptId : null,
                    sup_clean((string)($_POST['shortcut'] ?? ''), 40),
                    sup_clean((string)($_POST['title_en'] ?? ''), 160),
                    sup_clean((string)($_POST['title_ku'] ?? ''), 160),
                    sup_clean((string)($_POST['title_ar'] ?? ''), 160),
                    sup_clean_body((string)($_POST['body_en'] ?? '')),
                    sup_clean_body((string)($_POST['body_ku'] ?? '')),
                    sup_clean_body((string)($_POST['body_ar'] ?? '')),
                    !empty($_POST['is_active']) ? 1 : 0,
                ];
                if ($fields[5] === '' && $fields[6] === '' && $fields[7] === '') {
                    $ok = false;
                    break;
                }
                if ($id > 0) {
                    $fields[] = $id;
                    $ok = sup_execute(
                        'UPDATE mv_sup_canned SET department_id=?, shortcut=?, title_en=?, title_ku=?,
                                title_ar=?, body_en=?, body_ku=?, body_ar=?, is_active=? WHERE id=?',
                        $fields
                    ) >= 0;
                } else {
                    $ok = sup_execute(
                        'INSERT INTO mv_sup_canned
                            (department_id, shortcut, title_en, title_ku, title_ar, body_en, body_ku, body_ar, is_active)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        $fields
                    ) >= 0;
                }
                break;
            case 'delete_canned':
                $tab = 'canned';
                $ok = sup_execute('DELETE FROM mv_sup_canned WHERE id = ?', [(int)($_POST['id'] ?? 0)]) >= 0;
                break;
            /* ----- knowledge base ----- */
            case 'save_kb':
                $tab = 'kb';
                $id = (int)($_POST['id'] ?? 0);
                $deptId = (int)($_POST['department_id'] ?? 0);
                $fields = [
                    $deptId > 0 ? $deptId : null,
                    sup_clean((string)($_POST['question_en'] ?? ''), 255),
                    sup_clean((string)($_POST['question_ku'] ?? ''), 255),
                    sup_clean((string)($_POST['question_ar'] ?? ''), 255),
                    sup_clean_body((string)($_POST['answer_en'] ?? '')),
                    sup_clean_body((string)($_POST['answer_ku'] ?? '')),
                    sup_clean_body((string)($_POST['answer_ar'] ?? '')),
                    sup_clean((string)($_POST['keywords'] ?? ''), 255),
                    !empty($_POST['is_active']) ? 1 : 0,
                    (int)($_POST['sort_order'] ?? 0),
                ];
                if ($fields[1] === '' && $fields[2] === '' && $fields[3] === '') {
                    $ok = false;
                    break;
                }
                if ($id > 0) {
                    $fields[] = $id;
                    $ok = sup_execute(
                        'UPDATE mv_sup_kb SET department_id=?, question_en=?, question_ku=?, question_ar=?,
                                answer_en=?, answer_ku=?, answer_ar=?, keywords=?, is_active=?, sort_order=?
                          WHERE id=?',
                        $fields
                    ) >= 0;
                } else {
                    $ok = sup_execute(
                        'INSERT INTO mv_sup_kb
                            (department_id, question_en, question_ku, question_ar,
                             answer_en, answer_ku, answer_ar, keywords, is_active, sort_order)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        $fields
                    ) >= 0;
                }
                break;
            case 'delete_kb':
                $tab = 'kb';
                $ok = sup_execute('DELETE FROM mv_sup_kb WHERE id = ?', [(int)($_POST['id'] ?? 0)]) >= 0;
                break;
            /* ----- agents ----- */
            case 'save_agent':
                $tab = 'agents';
                $id = (int)($_POST['id'] ?? 0);
                if ($id <= 0) {
                    $ok = false;
                    break;
                }
                $deptId = (int)($_POST['department_id'] ?? 0);
                $ok = sup_execute(
                    'UPDATE mv_sup_agents SET name=?, email=?, department_id=?,
                            is_online=?, is_active=?, max_open=? WHERE id=?',
                    [
                        sup_clean((string)($_POST['name'] ?? ''), 120),
                        sup_clean((string)($_POST['email'] ?? ''), 190),
                        $deptId > 0 ? $deptId : null,
                        !empty($_POST['is_online']) ? 1 : 0,
                        !empty($_POST['is_active']) ? 1 : 0,
                        max(0, (int)($_POST['max_open'] ?? 10)),
                        $id,
                    ]
                ) >= 0;
                break;
            case 'toggle_online':
                $tab = $_POST['return_tab'] ?? 'queue';
                if ($me) {
                    $ok = sup_execute(
                        'UPDATE mv_sup_agents SET is_online = 1 - is_online, last_seen_at = NOW() WHERE id = ?',
                        [(int)$me['id']]
                    ) >= 0;
                    $me = sup_agent((int)$me['id']);
                }
                break;
            /* ----- chat ----- */
            case 'chat_accept':
                $tab = 'chat';
                $chatId = (int)($_POST['session_id'] ?? 0);
                $ok = $me !== null && sup_chat_accept($chatId, (int)$me['id']);
                break;
            case 'chat_end':
                $tab = 'chat';
                $chatId = (int)($_POST['session_id'] ?? 0);
                $ok = sup_chat_end($chatId, $myName);
                break;
            case 'chat_to_ticket':
                $tab = 'chat';
                $chatId = (int)($_POST['session_id'] ?? 0);
                $ticket = sup_chat_to_ticket($chatId, $myName);
                $ok = $ticket !== null;
                if ($ticket) {
                    $ticketId = (int)$ticket['id'];
                    $tab = 'queue';
                }
                break;
            default:
                $ok = false;
        }
        if ($notice === null) {
            $notice = $ok
                ? ['type' => 'ok', 'html' => '✓ ' . e($t['saved'])]
                : ['type' => 'err', 'html' => e($t['invalid_input'])];
        }
    }
}
/* =====================================================================
 * Data for the view
 * ===================================================================== */
$departments = $installed ? sup_departments(false) : [];
$agents = $installed ? sup_agents(false) : [];
$stats = $installed ? sup_stats_db() : sup_stats([]);
$chatQueue = $installed ? sup_chat_queue() : [];
$waitingChats = count(array_filter($chatQueue, static fn($s) => $s['status'] === 'waiting'));
$filters = [
    'status' => $_GET['status'] ?? '',
    'priority' => $_GET['priority'] ?? '',
    'department_id' => (int)($_GET['department_id'] ?? 0),
    'agent_id' => $_GET['agent_id'] ?? '',
    'search' => sup_clean((string)($_GET['search'] ?? ''), 120),
    'breached' => !empty($_GET['breached']),
    'open_only' => ($_GET['status'] ?? '') === '' && empty($_GET['all']),
];
$tickets = ($installed && $tab === 'queue' && $ticketId === 0) ? sup_tickets($filters) : [];
$ticket = ($installed && $ticketId > 0) ? sup_ticket($ticketId) : null;
$chatSession = ($installed && $chatId > 0) ? sup_chat($chatId) : null;
function sup_p_label(array $t, string $p): string
{
    return $t[$p] ?? $p;
}
function sup_s_label(array $t, string $s): string
{
    return $s === 'new' ? $t['new_status'] : ($t[$s] ?? $s);
}
function sup_admin_sla_cell(array $t, array $state): string
{
    $pct = min(100, max(0, $state['percent']));
    $label = $t[$state['label_key']] ?? $state['state'];
    $extra = ($state['state'] === 'breached' || $state['state'] === 'met_late')
        ? $t['overdue_by'] . ' ' . sup_format_duration($state['seconds_left'])
        : (($state['state'] === 'ok' || $state['state'] === 'warning')
            ? sup_format_duration($state['seconds_left']) . ' ' . $t['remaining'] : '');
    return '<span class="sup-badge sla-' . e($state['state']) . '">' . e($label) . '</span>'
        . ($extra !== '' ? '<div class="sup-small sup-muted">' . e($extra) . '</div>' : '')
        . '<div class="sup-sla-bar ' . e($state['state']) . '"><i style="width:' . e(number_format($pct, 0)) . '%"></i></div>';
}
function sup_bar_row(string $label, int $value, int $max): string
{
    $pct = $max > 0 ? round($value / $max * 100) : 0;
    return '<div class="sup-bar-row"><span>' . e($label) . '</span>'
        . '<span class="sup-bar"><i style="width:' . $pct . '%"></i></span>'
        . '<span>' . $value . '</span></div>';
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['admin_title']) ?> — Mechavision</title>
<link rel="stylesheet" href="module.css">
</head>
<body class="sup-body">
<div class="sup-wrap">
    <div class="sup-topbar">
        <a class="sup-brand" href="../../admin/index.php">
            <span class="sup-eye" aria-hidden="true"></span>
            <span><strong>MECHAVISION</strong><small><?= e($t['admin_title']) ?> · <?= e($myName) ?></small></span>
        </a>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
            <?php if ($me): ?>
            <form class="sup-inline-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;tab=<?= e($tab) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle_online">
                <input type="hidden" name="return_tab" value="<?= e($tab) ?>">
                <button class="sup-btn ghost small" type="submit">
                    <span class="sup-dot <?= !empty($me['is_online']) ? 'on' : '' ?>"></span>
                    <?= e(!empty($me['is_online']) ? $t['online'] : $t['offline']) ?>
                </button>
            </form>
            <?php endif; ?>
            <nav class="sup-lang" aria-label="Language">
                <?php foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'English'] as $code => $label): ?>
                    <a class="<?= $lang === $code ? 'on' : '' ?>"
                       href="admin.php?lang=<?= e($code) ?>&amp;tab=<?= e($tab) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
    </div>
    <nav class="sup-tabs">
        <?php
        $tabs = [
            'queue' => $t['queue'] . ($stats['open'] ? ' <span class="count">' . $stats['open'] . '</span>' : ''),
            'chat' => $t['chat_queue'] . ($waitingChats ? ' <span class="count">' . $waitingChats . '</span>' : ''),
            'departments' => $t['departments'],
            'sla' => $t['sla'],
            'canned' => $t['canned'],
            'kb' => $t['knowledge'],
            'agents' => $t['agents'],
            'stats' => $t['stats'],
        ];
        foreach ($tabs as $key => $label): ?>
            <a class="<?= $tab === $key ? 'on' : '' ?>"
               href="admin.php?lang=<?= e($lang) ?>&amp;tab=<?= e($key) ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </nav>
    <span data-chat-queue-count="<?= (int)$waitingChats ?>" hidden></span>
    <?php if (!$installed): ?>
        <div class="sup-notice warn"><?= e($t['tables_missing']) ?></div>
    <?php endif; ?>
    <?php if ($notice): ?>
        <div class="sup-notice <?= e($notice['type']) ?>" data-flash-toast="<?= e(strip_tags($notice['html'])) ?>"
             data-flash-toast-ok="<?= $notice['type'] === 'ok' ? '1' : '0' ?>"><?= $notice['html'] ?></div>
    <?php endif; ?>
    <?php /* ================= STAT STRIP ================= */ ?>
    <div class="sup-grid sup-grid-4" style="margin-bottom:18px">
        <div class="sup-stat"><div class="num"><?= (int)$stats['open'] ?></div>
            <div class="lbl"><?= e($t['open_tickets']) ?></div></div>
        <div class="sup-stat danger"><div class="num"><?= (int)$stats['breached'] ?></div>
            <div class="lbl"><?= e($t['breached']) ?></div></div>
        <div class="sup-stat warn"><div class="num"><?= (int)$stats['at_risk'] ?></div>
            <div class="lbl"><?= e($t['at_risk']) ?></div></div>
        <div class="sup-stat good"><div class="num"><?= e(number_format($stats['satisfaction']['csat'], 0)) ?>%</div>
            <div class="lbl"><?= e($t['satisfaction']) ?> (<?= (int)$stats['satisfaction']['count'] ?>)</div></div>
    </div>
    <?php /* ================= TICKET DETAIL ================= */ ?>
    <?php if ($ticket): $sla = sup_ticket_sla($ticket); ?>
    <section class="sup-panel">
        <p><a href="admin.php?lang=<?= e($lang) ?>&amp;tab=queue" style="color:var(--sup-silver)">← <?= e($t['back']) ?> · <?= e($t['queue']) ?></a></p>
        <h2><span class="sup-mono"><?= e($ticket['code']) ?></span> — <?= e($ticket['subject']) ?></h2>
        <div class="sup-meta-grid">
            <div><span><?= e($t['requester']) ?></span>
                <?= e($ticket['requester_name']) ?><br>
                <span class="sup-muted sup-small"><?= e($ticket['requester_email']) ?>
                <?= $ticket['requester_phone'] ? '· ' . e($ticket['requester_phone']) : '' ?></span></div>
            <div><span><?= e($t['status']) ?> / <?= e($t['priority']) ?></span>
                <span class="sup-badge s-<?= e($ticket['status']) ?>"><?= e(sup_s_label($t, $ticket['status'])) ?></span>
                <span class="sup-badge p-<?= e($ticket['priority']) ?>"><?= e(sup_p_label($t, $ticket['priority'])) ?></span>
                <div class="sup-small sup-muted"><?= e($t['impact']) ?>: <?= e($t[$ticket['impact']] ?? $ticket['impact']) ?> ·
                    <?= e($t['urgency']) ?>: <?= e($t[$ticket['urgency']] ?? $ticket['urgency']) ?></div></div>
            <div><span><?= e($t['department']) ?> / <?= e($t['agent']) ?></span>
                <?= e(sup_field($ticket, 'dept_name', $lang) ?: '—') ?> ·
                <?= e($ticket['agent_name'] ?: $t['unassigned']) ?></div>
            <div><span><?= e($t['channel']) ?> / <?= e($t['created']) ?></span>
                <?= e($ticket['channel']) ?> · <?= e($ticket['created_at']) ?>
                (<?= e(sup_ago($ticket['created_at'], $lang)) ?>)</div>
            <div><span><?= e($t['first_response_due']) ?></span>
                <?= e($ticket['first_response_due'] ?? '—') ?><?= sup_admin_sla_cell($t, $sla['first']) ?></div>
            <div><span><?= e($t['resolution_due']) ?></span>
                <?= e($ticket['resolution_due'] ?? '—') ?><?= sup_admin_sla_cell($t, $sla['resolution']) ?></div>
            <?php if (!empty($ticket['rating_score'])): ?>
            <div><span><?= e($t['satisfaction']) ?></span>
                <span class="sup-stars-static"><?= e(sup_stars((int)$ticket['rating_score'])) ?></span>
                <?= e($ticket['rating_comment'] ?? '') ?></div>
            <?php endif; ?>
        </div>
        <div class="sup-thread">
            <?php foreach (sup_ticket_messages((int)$ticket['id'], true) as $m): ?>
                <div class="sup-msg <?= e($m['author_type']) ?><?= $m['is_internal'] ? ' internal' : '' ?>">
                    <div class="who">
                        <?= e($m['author_name']) ?>
                        <?php if ($m['is_internal']): ?>
                            <span class="sup-badge internal"><?= e($t['internal_note']) ?></span>
                        <?php endif; ?>
                        <span class="when">· <?= e($m['created_at']) ?></span>
                    </div>
                    <div class="body"><?= e($m['body']) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="sup-grid sup-grid-2">
            <form class="sup-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;ticket=<?= (int)$ticket['id'] ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reply">
                <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                <input type="hidden" name="canned_id" value="">
                <h3><?= e($t['reply']) ?></h3>
                <label><span><?= e($t['canned']) ?></span> <select data-canned-select="#reply-body">
                        <option value=""><?= e($t['use_canned']) ?></option>
                        <?php foreach (sup_canned($ticket['department_id'] ? (int)$ticket['department_id'] : null) as $c): ?>
                            <?php $body = sup_render_canned(sup_field($c, 'body', $lang), [
                                'name' => $ticket['requester_name'],
                                'code' => $ticket['code'],
                                'agent' => $myName,
                                'department' => sup_field($ticket, 'dept_name', $lang),
                            ]); ?>
                            <option value="<?= (int)$c['id'] ?>" data-body="<?= e($body) ?>">
                                <?= e(sup_field($c, 'title', $lang)) ?><?= $c['shortcut'] ? ' (/' . e($c['shortcut']) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select></label>
                <label><span><?= e($t['message']) ?></span> <textarea id="reply-body" name="body" required maxlength="8000"></textarea></label>
                <label><span><?= e($t['status']) ?></span> <select name="new_status">
                        <option value="">—</option>
                        <?php foreach (sup_allowed_transitions($ticket['status']) as $s): ?>
                            <option value="<?= e($s) ?>"><?= e(sup_s_label($t, $s)) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                <button class="sup-btn" type="submit"><?= e($t['send']) ?></button>
            </form>
            <div>
                <form class="sup-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;ticket=<?= (int)$ticket['id'] ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="internal_note">
                    <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                    <h3><?= e($t['internal_note']) ?></h3>
                    <label><span><?= e($t['message']) ?></span> <textarea name="body" required maxlength="8000" style="min-height:80px"></textarea></label>
                    <button class="sup-btn ghost" type="submit"><?= e($t['save']) ?></button>
                </form>
                <hr class="sup-divider">
                <div class="sup-row">
                    <form class="sup-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;ticket=<?= (int)$ticket['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="assign">
                        <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                        <label><span><?= e($t['assign']) ?></span> <select name="agent_id">
                                <option value="0"><?= e($t['unassigned']) ?></option>
                                <?php foreach ($agents as $a): ?>
                                    <option value="<?= (int)$a['id'] ?>"
                                        <?= (int)($ticket['agent_id'] ?? 0) === (int)$a['id'] ? 'selected' : '' ?>>
                                        <?= e($a['name']) ?> (<?= (int)$a['open_count'] ?>)
                                        <?= !empty($a['is_online']) ? '●' : '○' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select></label>
                        <button class="sup-btn ghost small" type="submit"><?= e($t['assign']) ?></button>
                    </form>
                    <form class="sup-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;ticket=<?= (int)$ticket['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_priority">
                        <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                        <label><span><?= e($t['priority']) ?></span> <select name="priority">
                                <?php foreach (SUP_PRIORITIES as $p): ?>
                                    <option value="<?= e($p) ?>" <?= $ticket['priority'] === $p ? 'selected' : '' ?>>
                                        <?= e(sup_p_label($t, $p)) ?></option>
                                <?php endforeach; ?>
                            </select></label>
                        <button class="sup-btn ghost small" type="submit"><?= e($t['save']) ?></button>
                    </form>
                    <form class="sup-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;ticket=<?= (int)$ticket['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_department">
                        <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                        <label><span><?= e($t['department']) ?></span> <select name="department_id">
                                <option value="0">—</option>
                                <?php foreach ($departments as $d): ?>
                                    <option value="<?= (int)$d['id'] ?>"
                                        <?= (int)($ticket['department_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>>
                                        <?= e(sup_field($d, 'name', $lang)) ?></option>
                                <?php endforeach; ?>
                            </select></label>
                        <button class="sup-btn ghost small" type="submit"><?= e($t['save']) ?></button>
                    </form>
                    <form class="sup-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;ticket=<?= (int)$ticket['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_status">
                        <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                        <label><span><?= e($t['status']) ?></span> <select name="status">
                                <option value="<?= e($ticket['status']) ?>"><?= e(sup_s_label($t, $ticket['status'])) ?></option>
                                <?php foreach (sup_allowed_transitions($ticket['status']) as $s): ?>
                                    <option value="<?= e($s) ?>"><?= e(sup_s_label($t, $s)) ?></option>
                                <?php endforeach; ?>
                            </select></label>
                        <button class="sup-btn ghost small" type="submit"><?= e($t['save']) ?></button>
                    </form>
                </div>
                <div class="sup-actions">
                    <form class="sup-inline-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;ticket=<?= (int)$ticket['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="assign_me">
                        <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                        <button class="sup-btn ghost small" type="submit"><?= e($t['assign']) ?>: <?= e($t['you']) ?></button>
                    </form>
                    <form class="sup-inline-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;ticket=<?= (int)$ticket['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="auto_assign">
                        <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                        <button class="sup-btn ghost small" type="submit"><?= e($t['auto_assign']) ?></button>
                    </form>
                    <form class="sup-inline-form" method="post" data-confirm="<?= e($t['confirm_delete']) ?>"
                          action="admin.php?lang=<?= e($lang) ?>&amp;tab=queue">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_ticket">
                        <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                        <button class="sup-btn danger-ghost small" type="submit"><?= e($t['delete']) ?></button>
                    </form>
                </div>
                <?php $events = sup_ticket_events((int)$ticket['id']); ?>
                <?php if ($events): ?>
                <h3><?= e($t['history']) ?></h3>
                <ul class="sup-small sup-muted">
                    <?php foreach ($events as $ev): ?>
                        <li><?= e($ev['created_at']) ?> · <?= e($ev['actor']) ?> · <?= e($ev['action']) ?>
                            <?= $ev['details'] ? '— ' . e($ev['details']) : '' ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>
    <?php /* ================= QUEUE ================= */ ?>
    <?php if ($tab === 'queue' && !$ticket): ?>
    <section class="sup-panel">
        <h2><?= e($t['queue']) ?></h2>
        <form class="sup-filters" method="get" action="admin.php" data-autofilter>
            <input type="hidden" name="lang" value="<?= e($lang) ?>">
            <input type="hidden" name="tab" value="queue">
            <label><?= e($t['search']) ?>
                <input type="search" name="search" value="<?= e($filters['search']) ?>"></label>
            <label><?= e($t['status']) ?>
                <select name="status">
                    <option value=""><?= e($t['open_tickets']) ?></option>
                    <?php foreach (SUP_STATUSES as $s): ?>
                        <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>>
                            <?= e(sup_s_label($t, $s)) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <label><?= e($t['priority']) ?>
                <select name="priority">
                    <option value=""><?= e($t['all']) ?></option>
                    <?php foreach (SUP_PRIORITIES as $p): ?>
                        <option value="<?= e($p) ?>" <?= $filters['priority'] === $p ? 'selected' : '' ?>>
                            <?= e(sup_p_label($t, $p)) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <label><?= e($t['department']) ?>
                <select name="department_id">
                    <option value="0"><?= e($t['all']) ?></option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= (int)$d['id'] ?>"
                            <?= $filters['department_id'] === (int)$d['id'] ? 'selected' : '' ?>>
                            <?= e(sup_field($d, 'name', $lang)) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <label><?= e($t['agent']) ?>
                <select name="agent_id">
                    <option value=""><?= e($t['all']) ?></option>
                    <option value="unassigned" <?= $filters['agent_id'] === 'unassigned' ? 'selected' : '' ?>>
                        <?= e($t['unassigned']) ?></option>
                    <?php foreach ($agents as $a): ?>
                        <option value="<?= (int)$a['id'] ?>"
                            <?= (string)$filters['agent_id'] === (string)$a['id'] ? 'selected' : '' ?>>
                            <?= e($a['name']) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <label class="sup-check">
                <input type="checkbox" name="breached" value="1" <?= $filters['breached'] ? 'checked' : '' ?>
                       onchange="this.form.submit()"> <?= e($t['breached_only']) ?></label>
            <label class="sup-check">
                <input type="checkbox" name="all" value="1" <?= !empty($_GET['all']) ? 'checked' : '' ?>
                       onchange="this.form.submit()"> <?= e($t['all']) ?></label>
            <button class="sup-btn ghost small" type="submit"><?= e($t['filter']) ?></button>
        </form>
        <?php if ($tickets === []): ?>
            <p class="sup-empty"><?= e($t['no_tickets']) ?></p>
        <?php else: ?>
        <div class="sup-table-wrap"><table class="sup-table">
            <thead><tr>
                <th><?= e($t['ticket_code']) ?></th><th><?= e($t['subject']) ?></th>
                <th><?= e($t['requester']) ?></th><th><?= e($t['department']) ?></th>
                <th><?= e($t['priority']) ?></th><th><?= e($t['status']) ?></th>
                <th><?= e($t['agent']) ?></th><th>SLA</th><th><?= e($t['created']) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($tickets as $row): $rowSla = sup_ticket_sla($row); ?>
                <tr>
                    <td class="sup-mono"><a href="admin.php?lang=<?= e($lang) ?>&amp;ticket=<?= (int)$row['id'] ?>">
                        <?= e($row['code']) ?></a></td>
                    <td><a href="admin.php?lang=<?= e($lang) ?>&amp;ticket=<?= (int)$row['id'] ?>">
                        <?= e($row['subject']) ?></a>
                        <?php if (!empty($row['rating_score'])): ?>
                            <div class="sup-stars-static sup-small"><?= e(sup_stars((int)$row['rating_score'])) ?></div>
                        <?php endif; ?></td>
                    <td><?= e($row['requester_name']) ?>
                        <div class="sup-small sup-muted"><?= e(sup_mask_email($row['requester_email'])) ?></div></td>
                    <td><?= e(sup_field($row, 'dept_name', $lang) ?: '—') ?></td>
                    <td><span class="sup-badge p-<?= e($row['priority']) ?>"><?= e(sup_p_label($t, $row['priority'])) ?></span></td>
                    <td><span class="sup-badge s-<?= e($row['status']) ?>"><?= e(sup_s_label($t, $row['status'])) ?></span></td>
                    <td><?= e($row['agent_name'] ?: $t['unassigned']) ?></td>
                    <td><?= sup_admin_sla_cell($t, $rowSla['worst'] === $rowSla['first']['state']
                            && $rowSla['first']['state'] !== 'met' ? $rowSla['first'] : $rowSla['resolution']) ?></td>
                    <td class="sup-small"><?= e(sup_ago($row['created_at'], $lang)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php /* ================= CHAT QUEUE ================= */ ?>
    <?php if ($tab === 'chat'): ?>
    <section class="sup-panel">
        <h2><?= e($t['chat_queue']) ?></h2>
        <p class="sup-hint"><?= e($t['chat_note']) ?></p>
        <?php if ($chatQueue === []): ?>
            <p class="sup-empty"><?= e($t['no_results']) ?></p>
        <?php else: ?>
        <div class="sup-table-wrap"><table class="sup-table">
            <thead><tr>
                <th><?= e($t['visitor']) ?></th><th><?= e($t['department']) ?></th>
                <th><?= e($t['status']) ?></th><th><?= e($t['agent']) ?></th>
                <th><?= e($t['message']) ?></th><th><?= e($t['created']) ?></th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($chatQueue as $s): ?>
                <tr>
                    <td><?= e($s['visitor_name']) ?>
                        <div class="sup-small sup-muted"><?= e(sup_mask_email($s['visitor_email'])) ?></div></td>
                    <td><?= e(sup_field($s, 'dept_name', $lang) ?: '—') ?></td>
                    <td><span class="sup-badge <?= $s['status'] === 'waiting' ? 'sla-warning' : 'sla-ok' ?>">
                        <?= e($s['status'] === 'waiting' ? $t['waiting'] : $t['chat_active']) ?></span>
                        <?php if (sup_chat_is_stale($s)): ?>
                            <div class="sup-small sup-muted">stale</div>
                        <?php endif; ?></td>
                    <td><?= e($s['agent_name'] ?: $t['unassigned']) ?></td>
                    <td><?= (int)$s['msg_count'] ?></td>
                    <td class="sup-small"><?= e(sup_ago($s['created_at'], $lang)) ?></td>
                    <td style="white-space:nowrap">
                        <a class="sup-btn ghost small"
                           href="admin.php?lang=<?= e($lang) ?>&amp;tab=chat&amp;chat=<?= (int)$s['id'] ?>"><?= e($t['view']) ?></a>
                        <?php if ($s['status'] === 'waiting'): ?>
                        <form class="sup-inline-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;tab=chat">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="chat_accept">
                            <input type="hidden" name="session_id" value="<?= (int)$s['id'] ?>">
                            <button class="sup-btn small" type="submit"><?= e($t['accept_chat']) ?></button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <?php if ($chatSession): ?>
        <hr class="sup-divider">
        <h3><?= e($t['live_chat']) ?> — <?= e($chatSession['visitor_name']) ?>
            <span class="sup-muted sup-small">(<?= e($chatSession['visitor_email']) ?>)</span></h3>
        <div class="sup-chat-box" data-chat data-endpoint="admin.php" data-me="agent"
             data-session="<?= (int)$chatSession['id'] ?>" data-csrf="<?= e(csrf_token()) ?>">
            <div class="sup-chat-head">
                <span><span class="sup-dot <?= $chatSession['status'] === 'active' ? 'on' : 'wait' ?>"></span>
                    <span data-chat-status
                          data-waiting="<?= e($t['chat_waiting']) ?>"
                          data-active="<?= e($t['chat_active']) ?>"
                          data-ended="<?= e($t['chat_ended']) ?>">
                        <?= e($chatSession['status'] === 'waiting' ? $t['chat_waiting'] : $t['chat_active']) ?>
                    </span></span>
                <span>
                    <?php if (!empty($chatSession['ticket_id'])): ?>
                        <a class="sup-btn ghost small"
                           href="admin.php?lang=<?= e($lang) ?>&amp;ticket=<?= (int)$chatSession['ticket_id'] ?>">
                            <?= e($t['ticket_code']) ?> #<?= (int)$chatSession['ticket_id'] ?></a>
                    <?php else: ?>
                    <form class="sup-inline-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;tab=chat&amp;chat=<?= (int)$chatSession['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="chat_to_ticket">
                        <input type="hidden" name="session_id" value="<?= (int)$chatSession['id'] ?>">
                        <button class="sup-btn ghost small" type="submit"><?= e($t['convert_ticket']) ?></button>
                    </form>
                    <?php endif; ?>
                    <form class="sup-inline-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;tab=chat">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="chat_end">
                        <input type="hidden" name="session_id" value="<?= (int)$chatSession['id'] ?>">
                        <button class="sup-btn danger-ghost small" type="submit"><?= e($t['end_chat']) ?></button>
                    </form>
                </span>
            </div>
            <div class="sup-chat-log"></div>
            <form class="sup-chat-form">
                <input type="text" name="body" maxlength="4000" autocomplete="off"
                       placeholder="<?= e($t['chat_placeholder']) ?>">
                <button class="sup-btn" type="submit"><?= e($t['send']) ?></button>
            </form>
        </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php /* ================= DEPARTMENTS ================= */ ?>
    <?php if ($tab === 'departments'): ?>
    <section class="sup-panel">
        <h2><?= e($t['departments']) ?></h2>
        <?php $editDept = null;
        foreach ($departments as $d) {
            if ((int)$d['id'] === (int)($_GET['edit'] ?? 0)) $editDept = $d;
        } ?>
        <form class="sup-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;tab=departments">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_department">
            <input type="hidden" name="id" value="<?= (int)($editDept['id'] ?? 0) ?>">
            <div class="sup-row">
                <label><span><?= e($t['name_en']) ?></span> <input type="text" name="name_en" maxlength="120" value="<?= e($editDept['name_en'] ?? '') ?>"></label>
                <label><span><?= e($t['name_ku']) ?></span> <input type="text" name="name_ku" maxlength="120" value="<?= e($editDept['name_ku'] ?? '') ?>"></label>
                <label><span><?= e($t['name_ar']) ?></span> <input type="text" name="name_ar" maxlength="120" value="<?= e($editDept['name_ar'] ?? '') ?>"></label>
            </div>
            <div class="sup-row">
                <label><span><?= e($t['slug']) ?></span> <input type="text" name="slug" maxlength="60" class="sup-mono" value="<?= e($editDept['slug'] ?? '') ?>"></label>
                <label><span><?= e($t['email']) ?></span> <input type="email" name="email" maxlength="190" value="<?= e($editDept['email'] ?? '') ?>"></label>
                <label><span><?= e($t['sort_order']) ?></span> <input type="number" name="sort_order" value="<?= (int)($editDept['sort_order'] ?? 0) ?>"></label>
            </div>
            <div class="sup-row">
                <label><span><?= e($t['description']) ?> (EN)</span> <input type="text" name="desc_en" maxlength="255" value="<?= e($editDept['desc_en'] ?? '') ?>"></label>
                <label><span><?= e($t['description']) ?> (KU)</span> <input type="text" name="desc_ku" maxlength="255" value="<?= e($editDept['desc_ku'] ?? '') ?>"></label>
                <label><span><?= e($t['description']) ?> (AR)</span> <input type="text" name="desc_ar" maxlength="255" value="<?= e($editDept['desc_ar'] ?? '') ?>"></label>
            </div>
            <label class="sup-check"><input type="checkbox" name="is_active" value="1"
                <?= ($editDept === null || !empty($editDept['is_active'])) ? 'checked' : '' ?>> <?= e($t['active']) ?></label>
            <div class="sup-actions">
                <button class="sup-btn" type="submit"><?= e($editDept ? $t['save'] : $t['add']) ?></button>
                <?php if ($editDept): ?>
                    <a class="sup-btn ghost" href="admin.php?lang=<?= e($lang) ?>&amp;tab=departments"><?= e($t['back']) ?></a>
                <?php endif; ?>
            </div>
        </form>
        <hr class="sup-divider">
        <div class="sup-table-wrap"><table class="sup-table">
            <thead><tr><th><?= e($t['department']) ?></th><th><?= e($t['slug']) ?></th>
                <th><?= e($t['status']) ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($departments as $d): ?>
                <tr>
                    <td><?= e(sup_field($d, 'name', $lang)) ?>
                        <div class="sup-small sup-muted"><?= e(sup_field($d, 'desc', $lang)) ?></div></td>
                    <td class="sup-mono"><?= e($d['slug']) ?></td>
                    <td><span class="sup-badge <?= !empty($d['is_active']) ? 'online' : 'offline' ?>">
                        <?= e(!empty($d['is_active']) ? $t['active'] : $t['inactive']) ?></span></td>
                    <td style="white-space:nowrap">
                        <a class="sup-btn ghost small"
                           href="admin.php?lang=<?= e($lang) ?>&amp;tab=departments&amp;edit=<?= (int)$d['id'] ?>"><?= e($t['edit']) ?></a>
                        <form class="sup-inline-form" method="post" data-confirm="<?= e($t['confirm_delete']) ?>"
                              action="admin.php?lang=<?= e($lang) ?>&amp;tab=departments">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_department">
                            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                            <button class="sup-btn danger-ghost small" type="submit"><?= e($t['delete']) ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <?php endif; ?>
    <?php /* ================= SLA ================= */ ?>
    <?php if ($tab === 'sla'): ?>
    <section class="sup-panel">
        <h2><?= e($t['sla']) ?></h2>
        <p class="sup-hint"><?= e($t['business_hours']) ?>: Sun–Thu 09:00–17:00.
            <?= e($t['first_response_due']) ?> / <?= e($t['resolution_due']) ?></p>
        <div class="sup-grid sup-grid-2">
        <?php $policies = [];
        foreach (sup_sla_policies() as $p) $policies[$p['priority']] = $p;
        foreach (SUP_PRIORITIES as $priority):
            $row = $policies[$priority] ?? null;
            $def = SUP_SLA_DEFAULTS[$priority]; ?>
            <form class="sup-form sup-panel" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;tab=sla" style="margin:0">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_sla">
                <input type="hidden" name="priority" value="<?= e($priority) ?>">
                <h3><span class="sup-badge p-<?= e($priority) ?>"><?= e(sup_p_label($t, $priority)) ?></span>
                    <?php if ($row): ?><span class="sup-small sup-muted"><?= e(sup_field($row, 'name', $lang)) ?></span><?php endif; ?></h3>
                <div class="sup-row">
                    <label><span><?= e($t['first_response_min']) ?></span>
                        <input type="number" name="first_response_minutes" min="1" required
                               value="<?= (int)($row['first_response_minutes'] ?? $def['first']) ?>"></label>
                    <label><span><?= e($t['resolution_min']) ?></span>
                        <input type="number" name="resolution_minutes" min="1" required
                               value="<?= (int)($row['resolution_minutes'] ?? $def['resolution']) ?>"></label>
                </div>
                <label class="sup-check"><input type="checkbox" name="business_hours_only" value="1"
                    <?= (int)($row['business_hours_only'] ?? $def['business']) === 1 ? 'checked' : '' ?>>
                    <?= e($t['business_hours']) ?></label>
                <button class="sup-btn small" type="submit"><?= e($t['save']) ?></button>
            </form>
        <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
    <?php /* ================= CANNED ================= */ ?>
    <?php if ($tab === 'canned'): ?>
    <section class="sup-panel">
        <h2><?= e($t['canned']) ?></h2>
        <p class="sup-hint">{{name}} · {{code}} · {{agent}} · {{department}}</p>
        <?php $canned = sup_canned(null, false);
        $editC = null;
        foreach ($canned as $c) {
            if ((int)$c['id'] === (int)($_GET['edit'] ?? 0)) $editC = $c;
        } ?>
        <form class="sup-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;tab=canned">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_canned">
            <input type="hidden" name="id" value="<?= (int)($editC['id'] ?? 0) ?>">
            <div class="sup-row">
                <label><span><?= e($t['shortcut']) ?></span> <input type="text" name="shortcut" maxlength="40" class="sup-mono" value="<?= e($editC['shortcut'] ?? '') ?>"></label>
                <label><span><?= e($t['department']) ?></span> <select name="department_id">
                        <option value="0"><?= e($t['all']) ?></option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= (int)$d['id'] ?>"
                                <?= (int)($editC['department_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>>
                                <?= e(sup_field($d, 'name', $lang)) ?></option>
                        <?php endforeach; ?>
                    </select></label>
            </div>
            <div class="sup-row">
                <label><span><?= e($t['name_en']) ?></span> <input type="text" name="title_en" maxlength="160" value="<?= e($editC['title_en'] ?? '') ?>"></label>
                <label><span><?= e($t['name_ku']) ?></span> <input type="text" name="title_ku" maxlength="160" value="<?= e($editC['title_ku'] ?? '') ?>"></label>
                <label><span><?= e($t['name_ar']) ?></span> <input type="text" name="title_ar" maxlength="160" value="<?= e($editC['title_ar'] ?? '') ?>"></label>
            </div>
            <label><span><?= e($t['message']) ?> (EN)</span> <textarea name="body_en" style="min-height:70px"><?= e($editC['body_en'] ?? '') ?></textarea></label>
            <label><span><?= e($t['message']) ?> (KU)</span> <textarea name="body_ku" style="min-height:70px"><?= e($editC['body_ku'] ?? '') ?></textarea></label>
            <label><span><?= e($t['message']) ?> (AR)</span> <textarea name="body_ar" style="min-height:70px"><?= e($editC['body_ar'] ?? '') ?></textarea></label>
            <label class="sup-check"><input type="checkbox" name="is_active" value="1"
                <?= ($editC === null || !empty($editC['is_active'])) ? 'checked' : '' ?>> <?= e($t['active']) ?></label>
            <div class="sup-actions">
                <button class="sup-btn" type="submit"><?= e($editC ? $t['save'] : $t['add']) ?></button>
                <?php if ($editC): ?>
                    <a class="sup-btn ghost" href="admin.php?lang=<?= e($lang) ?>&amp;tab=canned"><?= e($t['back']) ?></a>
                <?php endif; ?>
            </div>
        </form>
        <hr class="sup-divider">
        <div class="sup-table-wrap"><table class="sup-table">
            <thead><tr><th><?= e($t['canned']) ?></th><th><?= e($t['shortcut']) ?></th>
                <th><?= e($t['views']) ?></th><th><?= e($t['status']) ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($canned as $c): ?>
                <tr>
                    <td><?= e(sup_field($c, 'title', $lang)) ?>
                        <div class="sup-small sup-muted"><?= e(mb_substr(sup_field($c, 'body', $lang), 0, 90)) ?>…</div></td>
                    <td class="sup-mono"><?= $c['shortcut'] ? '/' . e($c['shortcut']) : '—' ?></td>
                    <td><?= (int)$c['usage_count'] ?></td>
                    <td><span class="sup-badge <?= !empty($c['is_active']) ? 'online' : 'offline' ?>">
                        <?= e(!empty($c['is_active']) ? $t['active'] : $t['inactive']) ?></span></td>
                    <td style="white-space:nowrap">
                        <a class="sup-btn ghost small"
                           href="admin.php?lang=<?= e($lang) ?>&amp;tab=canned&amp;edit=<?= (int)$c['id'] ?>"><?= e($t['edit']) ?></a>
                        <form class="sup-inline-form" method="post" data-confirm="<?= e($t['confirm_delete']) ?>"
                              action="admin.php?lang=<?= e($lang) ?>&amp;tab=canned">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_canned">
                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                            <button class="sup-btn danger-ghost small" type="submit"><?= e($t['delete']) ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <?php endif; ?>
    <?php /* ================= KNOWLEDGE BASE ================= */ ?>
    <?php if ($tab === 'kb'): ?>
    <section class="sup-panel">
        <h2><?= e($t['knowledge']) ?></h2>
        <?php $articles = sup_kb_articles(false);
        $editK = null;
        foreach ($articles as $a) {
            if ((int)$a['id'] === (int)($_GET['edit'] ?? 0)) $editK = $a;
        } ?>
        <form class="sup-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;tab=kb">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_kb">
            <input type="hidden" name="id" value="<?= (int)($editK['id'] ?? 0) ?>">
            <div class="sup-row">
                <label><span><?= e($t['department']) ?></span> <select name="department_id">
                        <option value="0"><?= e($t['all']) ?></option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= (int)$d['id'] ?>"
                                <?= (int)($editK['department_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>>
                                <?= e(sup_field($d, 'name', $lang)) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                <label><span><?= e($t['keywords']) ?></span> <input type="text" name="keywords" maxlength="255" value="<?= e($editK['keywords'] ?? '') ?>"></label>
                <label><span><?= e($t['sort_order']) ?></span> <input type="number" name="sort_order" value="<?= (int)($editK['sort_order'] ?? 0) ?>"></label>
            </div>
            <label><span><?= e($t['question']) ?> (EN)</span> <input type="text" name="question_en" maxlength="255" value="<?= e($editK['question_en'] ?? '') ?>"></label>
            <label><span><?= e($t['answer']) ?> (EN)</span> <textarea name="answer_en" style="min-height:70px"><?= e($editK['answer_en'] ?? '') ?></textarea></label>
            <label><span><?= e($t['question']) ?> (KU)</span> <input type="text" name="question_ku" maxlength="255" value="<?= e($editK['question_ku'] ?? '') ?>"></label>
            <label><span><?= e($t['answer']) ?> (KU)</span> <textarea name="answer_ku" style="min-height:70px"><?= e($editK['answer_ku'] ?? '') ?></textarea></label>
            <label><span><?= e($t['question']) ?> (AR)</span> <input type="text" name="question_ar" maxlength="255" value="<?= e($editK['question_ar'] ?? '') ?>"></label>
            <label><span><?= e($t['answer']) ?> (AR)</span> <textarea name="answer_ar" style="min-height:70px"><?= e($editK['answer_ar'] ?? '') ?></textarea></label>
            <label class="sup-check"><input type="checkbox" name="is_active" value="1"
                <?= ($editK === null || !empty($editK['is_active'])) ? 'checked' : '' ?>> <?= e($t['active']) ?></label>
            <div class="sup-actions">
                <button class="sup-btn" type="submit"><?= e($editK ? $t['save'] : $t['add']) ?></button>
                <?php if ($editK): ?>
                    <a class="sup-btn ghost" href="admin.php?lang=<?= e($lang) ?>&amp;tab=kb"><?= e($t['back']) ?></a>
                <?php endif; ?>
            </div>
        </form>
        <hr class="sup-divider">
        <div class="sup-table-wrap"><table class="sup-table">
            <thead><tr><th><?= e($t['question']) ?></th><th><?= e($t['keywords']) ?></th>
                <th><?= e($t['views']) ?></th><th>👍</th><th><?= e($t['status']) ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($articles as $a): ?>
                <tr>
                    <td><?= e(sup_field($a, 'question', $lang)) ?></td>
                    <td class="sup-small sup-muted"><?= e($a['keywords']) ?></td>
                    <td><?= (int)$a['views'] ?></td>
                    <td><?= (int)$a['helpful'] ?></td>
                    <td><span class="sup-badge <?= !empty($a['is_active']) ? 'online' : 'offline' ?>">
                        <?= e(!empty($a['is_active']) ? $t['active'] : $t['inactive']) ?></span></td>
                    <td style="white-space:nowrap">
                        <a class="sup-btn ghost small"
                           href="admin.php?lang=<?= e($lang) ?>&amp;tab=kb&amp;edit=<?= (int)$a['id'] ?>"><?= e($t['edit']) ?></a>
                        <form class="sup-inline-form" method="post" data-confirm="<?= e($t['confirm_delete']) ?>"
                              action="admin.php?lang=<?= e($lang) ?>&amp;tab=kb">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_kb">
                            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                            <button class="sup-btn danger-ghost small" type="submit"><?= e($t['delete']) ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <?php endif; ?>
    <?php /* ================= AGENTS ================= */ ?>
    <?php if ($tab === 'agents'): ?>
    <section class="sup-panel">
        <h2><?= e($t['agents']) ?></h2>
        <p class="sup-hint"><?= e($t['auto_assign']) ?>: <?= e($t['department']) ?> → <?= e($t['online']) ?> → <?= e($t['open_tickets']) ?></p>
        <?php if ($agents === []): ?>
            <p class="sup-empty"><?= e($t['no_results']) ?></p>
        <?php endif; ?>
        <?php foreach ($agents as $a): ?>
        <form class="sup-form" method="post" action="admin.php?lang=<?= e($lang) ?>&amp;tab=agents"
              style="border:1px solid var(--sup-line);border-radius:12px;padding:14px;margin-bottom:12px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_agent">
            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <div class="sup-row">
                <label><span><?= e($t['agent']) ?> #<?= (int)$a['id'] ?>
                    <span class="sup-badge <?= !empty($a['is_online']) ? 'online' : 'offline' ?>">
                        <?= e(!empty($a['is_online']) ? $t['online'] : $t['offline']) ?></span>
                    · <?= (int)$a['open_count'] ?> <?= e($t['open_tickets']) ?></span>
                    <input type="text" name="name" maxlength="120" value="<?= e($a['name']) ?>"></label>
                <label><span><?= e($t['email']) ?></span> <input type="email" name="email" maxlength="190" value="<?= e($a['email']) ?>"></label>
                <label><span><?= e($t['department']) ?></span> <select name="department_id">
                        <option value="0">—</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= (int)$d['id'] ?>"
                                <?= (int)($a['department_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>>
                                <?= e(sup_field($d, 'name', $lang)) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                <label><span><?= e($t['max_open']) ?></span> <input type="number" name="max_open" min="0" value="<?= (int)$a['max_open'] ?>"></label>
            </div>
            <label class="sup-check"><input type="checkbox" name="is_online" value="1"
                <?= !empty($a['is_online']) ? 'checked' : '' ?>> <?= e($t['online']) ?></label>
            <label class="sup-check"><input type="checkbox" name="is_active" value="1"
                <?= !empty($a['is_active']) ? 'checked' : '' ?>> <?= e($t['active']) ?></label>
            <button class="sup-btn ghost small" type="submit"><?= e($t['save']) ?></button>
        </form>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>
    <?php /* ================= STATS ================= */ ?>
    <?php if ($tab === 'stats'): ?>
    <section class="sup-panel">
        <h2><?= e($t['stats']) ?></h2>
        <div class="sup-grid sup-grid-4">
            <div class="sup-stat"><div class="num"><?= (int)$stats['total'] ?></div>
                <div class="lbl"><?= e($t['queue']) ?></div></div>
            <div class="sup-stat"><div class="num"><?= (int)$stats['today'] ?></div>
                <div class="lbl"><?= e($t['today']) ?></div></div>
            <div class="sup-stat"><div class="num"><?= (int)$stats['last_7_days'] ?></div>
                <div class="lbl"><?= e($t['last_7_days']) ?></div></div>
            <div class="sup-stat good"><div class="num"><?= (int)$stats['resolved_7_days'] ?></div>
                <div class="lbl"><?= e($t['resolved']) ?> · <?= e($t['last_7_days']) ?></div></div>
            <div class="sup-stat"><div class="num"><?= e(sup_format_duration((int)round($stats['avg_first_response_minutes'] * 60))) ?></div>
                <div class="lbl"><?= e($t['avg_first_response']) ?></div></div>
            <div class="sup-stat"><div class="num"><?= e(sup_format_duration((int)round($stats['avg_resolution_minutes'] * 60))) ?></div>
                <div class="lbl"><?= e($t['avg_resolution']) ?></div></div>
            <div class="sup-stat warn"><div class="num"><?= (int)$stats['unassigned'] ?></div>
                <div class="lbl"><?= e($t['unassigned']) ?></div></div>
            <div class="sup-stat good"><div class="num"><?= e(number_format($stats['satisfaction']['avg'], 1)) ?> ★</div>
                <div class="lbl"><?= e($t['avg_score']) ?> · CSAT <?= e(number_format($stats['satisfaction']['csat'], 0)) ?>%</div></div>
        </div>
        <div class="sup-grid sup-grid-3" style="margin-top:18px">
            <div>
                <h3><?= e($t['by_status']) ?></h3>
                <?php $max = max(1, max($stats['by_status'] ?: [0]));
                foreach ($stats['by_status'] as $s => $n) {
                    echo sup_bar_row(sup_s_label($t, $s), (int)$n, (int)$max);
                } ?>
            </div>
            <div>
                <h3><?= e($t['by_priority']) ?></h3>
                <?php $max = max(1, max($stats['by_priority'] ?: [0]));
                foreach ($stats['by_priority'] as $p => $n) {
                    echo sup_bar_row(sup_p_label($t, $p), (int)$n, (int)$max);
                } ?>
            </div>
            <div>
                <h3><?= e($t['by_department']) ?></h3>
                <?php $deptNames = [0 => '—'];
                foreach ($departments as $d) $deptNames[(int)$d['id']] = sup_field($d, 'name', $lang);
                $max = max(1, max($stats['by_department'] ?: [0]));
                foreach ($stats['by_department'] as $deptId => $n) {
                    echo sup_bar_row($deptNames[$deptId] ?? ('#' . $deptId), (int)$n, (int)$max);
                } ?>
            </div>
        </div>
        <div class="sup-grid sup-grid-2" style="margin-top:18px">
            <div>
                <h3><?= e($t['ratings']) ?></h3>
                <?php $dist = $stats['satisfaction']['distribution'];
                $max = max(1, max($dist ?: [0]));
                for ($i = 5; $i >= 1; $i--) {
                    echo sup_bar_row(sup_stars($i), (int)$dist[$i], (int)$max);
                } ?>
            </div>
            <div>
                <h3><?= e($t['ratings']) ?> · <?= e($t['history']) ?></h3>
                <?php $recent = sup_recent_ratings(10); ?>
                <?php if ($recent === []): ?>
                    <p class="sup-empty"><?= e($t['no_results']) ?></p>
                <?php endif; ?>
                <ul class="sup-small">
                    <?php foreach ($recent as $r): ?>
                        <li><span class="sup-stars-static"><?= e(sup_stars((int)$r['score'])) ?></span>
                            <a href="admin.php?lang=<?= e($lang) ?>&amp;ticket=<?= (int)$r['ticket_id'] ?>"
                               style="color:var(--sup-silver)"><?= e($r['code']) ?></a>
                            <?= e($r['subject']) ?>
                            <?php if ($r['comment']): ?>— <?= e($r['comment']) ?><?php endif; ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </section>
    <?php endif; ?>
    <footer class="sup-footer">
        Mechavision Support ·
        <a href="index.php?lang=<?= e($lang) ?>" style="color:var(--sup-silver)"><?= e($t['title']) ?></a> ·
        <a href="../../admin/index.php" style="color:var(--sup-silver)"><?= e($t['admin']) ?></a>
    </footer>
</div>
<script src="module.js"></script>
</body>
</html>
