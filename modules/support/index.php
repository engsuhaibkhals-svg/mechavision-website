<?php
/**
 * Mechavision Support — public page.
 *
 * Tabs: submit ticket · track ticket (code + email) · live chat · FAQ.
 * JSON endpoints (used by module.js):
 *   ?api=kb&q=...            knowledge suggestions / FAQ search
 *   ?api=chat_poll&since=ID  polling chat messages (NOT WebSockets)
 *   ?api=chat_send (POST)    send a chat message, CSRF protected
 *
 * Own layout (Living Eye black/red/silver), RTL for ku/ar, escaped output,
 * prepared statements via lib.php, graceful notice when tables missing.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';
$lang = current_lang();
$L = require __DIR__ . '/lang.php';
$t = $L[$lang] ?? $L['en'];
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$installed = sup_installed();
function sup_json(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function sup_csrf_ok(): bool
{
    return hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '');
}
/** Session sliding-window limiter; returns false when over the limit. */
function sup_limit(string $bucket, int $max, int $window): bool
{
    $now = time();
    $hits = $_SESSION['sup_limits'][$bucket] ?? [];
    $hits = array_values(array_filter($hits, static fn($ts) => (int)$ts > $now - $window));
    if (!sup_rate_allowed($hits, $max, $window, $now)) {
        $_SESSION['sup_limits'][$bucket] = $hits;
        return false;
    }
    $hits[] = $now;
    $_SESSION['sup_limits'][$bucket] = $hits;
    return true;
}
/* =====================================================================
 * JSON API
 * ===================================================================== */
$api = $_GET['api'] ?? '';
if ($api !== '') {
    if (!$installed) {
        sup_json(['ok' => false, 'error' => $t['tables_missing'], 'items' => [], 'messages' => []], 503);
    }
    if ($api === 'kb') {
        $q = sup_clean((string)($_GET['q'] ?? ''), 120);
        $limit = max(1, min(20, (int)($_GET['limit'] ?? 5)));
        $items = [];
        foreach (sup_kb_search($q, $lang, $limit) as $row) {
            $items[] = [
                'id' => (int)$row['id'],
                'q' => sup_field($row, 'question', $lang),
                'a' => sup_field($row, 'answer', $lang),
            ];
        }
        sup_json(['ok' => true, 'items' => $items, 'label' => $t['suggestions'], 'empty' => $t['no_results']]);
    }
    if ($api === 'chat_poll') {
        $code = (string)($_SESSION['sup_chat_code'] ?? '');
        $session = $code !== '' ? sup_chat_by_code($code) : null;
        if (!$session) {
            sup_json(['ok' => false, 'error' => 'no chat', 'messages' => []], 404);
        }
        $since = max(0, (int)($_GET['since'] ?? 0));
        $messages = [];
        foreach (sup_chat_messages((int)$session['id'], $since) as $m) {
            $messages[] = [
                'id' => (int)$m['id'],
                'sender' => $m['sender'],
                'name' => $m['sender_name'],
                'body' => $m['body'],
                'at' => date('H:i', strtotime($m['created_at'])),
            ];
        }
        $info = ['position' => 0, 'wait_minutes' => 0];
        if ($session['status'] === 'waiting') {
            $info = sup_chat_queue_info(
                sup_chat_waiting(),
                (int)$session['id'],
                max(1, sup_online_agent_count())
            );
        }
        sup_json([
            'ok' => true,
            'status' => $session['status'],
            'agent_name' => $session['agent_name'] ?? '',
            'position' => $info['position'],
            'wait_minutes' => $info['wait_minutes'],
            'messages' => $messages,
        ]);
    }
    if ($api === 'chat_send' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!sup_csrf_ok()) {
            sup_json(['ok' => false, 'error' => 'CSRF'], 403);
        }
        $code = (string)($_SESSION['sup_chat_code'] ?? '');
        $session = $code !== '' ? sup_chat_by_code($code) : null;
        if (!$session || $session['status'] === 'ended') {
            sup_json(['ok' => false, 'error' => $t['chat_ended']], 409);
        }
        if (!sup_limit('chat_send', 30, 60)) {
            sup_json(['ok' => false, 'error' => $t['rate_limited']], 429);
        }
        $body = sup_clean_body((string)($_POST['body'] ?? ''), 4000);
        if ($body === '' || !sup_chat_post((int)$session['id'], 'visitor', (string)$session['visitor_name'], $body)) {
            sup_json(['ok' => false, 'error' => $t['invalid_input']], 422);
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
        // Client de-duplicates by id, so returning the tail is safe.
        sup_json(['ok' => true, 'messages' => array_slice($messages, -20)]);
    }
    sup_json(['ok' => false, 'error' => 'unknown api'], 404);
}
/* =====================================================================
 * Form handling
 * ===================================================================== */
$tab = in_array($_GET['tab'] ?? '', ['submit', 'track', 'chat', 'faq'], true)
    ? $_GET['tab'] : 'submit';
$notice = null;   // ['type' => ok|err|warn, 'html' => string]
$createdCode = null;
$tracked = null;  // ticket row when tracking succeeded
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if (!$installed) {
        $notice = ['type' => 'warn', 'html' => e($t['tables_missing'])];
    } elseif ($action === 'submit_ticket') {
        $tab = 'submit';
        // Honeypot: real visitors never fill this hidden field.
        if (trim((string)($_POST['website'] ?? '')) !== '') {
            $notice = ['type' => 'err', 'html' => e($t['invalid_input'])];
        } elseif (!sup_limit('ticket', 5, 3600)) {
            $notice = ['type' => 'err', 'html' => e($t['rate_limited'])];
        } else {
            $name = sup_clean((string)($_POST['name'] ?? ''), 120);
            $email = sup_clean((string)($_POST['email'] ?? ''), 190);
            $phone = sup_clean((string)($_POST['phone'] ?? ''), 40);
            $subject = sup_clean((string)($_POST['subject'] ?? ''), 255);
            $body = sup_clean_body((string)($_POST['body'] ?? ''));
            $deptId = (int)($_POST['department_id'] ?? 0);
            $deptOk = $deptId > 0 && sup_department($deptId) !== null;
            if ($name === '' || !sup_valid_email($email) || !sup_valid_phone($phone)
                || $subject === '' || $body === '' || !$deptOk) {
                $notice = ['type' => 'err', 'html' => e($t['invalid_input'])];
            } else {
                $ticket = sup_create_ticket([
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone,
                    'department_id' => $deptId,
                    'subject' => $subject,
                    'body' => $body,
                    'impact' => $_POST['impact'] ?? 'medium',
                    'urgency' => $_POST['urgency'] ?? 'medium',
                    'lang' => $lang,
                    'channel' => 'web',
                ]);
                if ($ticket) {
                    $createdCode = $ticket['code'];
                    $_SESSION['sup_track'] = ['code' => $ticket['code'], 'email' => $email];
                    // Best-effort: hand it to the least-loaded agent now.
                    sup_auto_assign((int)$ticket['id']);
                    $notice = ['type' => 'ok', 'html' => e($t['ticket_created'])];
                } else {
                    $notice = ['type' => 'err', 'html' => e($t['invalid_input'])];
                }
            }
        }
    } elseif ($action === 'track') {
        $tab = 'track';
        if (!sup_limit('track', 20, 600)) {
            $notice = ['type' => 'err', 'html' => e($t['rate_limited'])];
        } else {
            $code = sup_normalise_code((string)($_POST['code'] ?? ''));
            $email = sup_clean((string)($_POST['email'] ?? ''), 190);
            $tracked = sup_ticket_for_requester($code, $email);
            if ($tracked) {
                $_SESSION['sup_track'] = ['code' => $code, 'email' => $email];
            } else {
                unset($_SESSION['sup_track']);
                $notice = ['type' => 'err', 'html' => e($t['ticket_not_found'])];
            }
        }
    } elseif ($action === 'ticket_reply' || $action === 'rate') {
        $tab = 'track';
        $saved = $_SESSION['sup_track'] ?? null;
        $ticket = $saved ? sup_ticket_for_requester($saved['code'], $saved['email']) : null;
        if (!$ticket) {
            $notice = ['type' => 'err', 'html' => e($t['ticket_not_found'])];
        } elseif ($action === 'ticket_reply') {
            if (!sup_limit('reply', 20, 600)) {
                $notice = ['type' => 'err', 'html' => e($t['rate_limited'])];
            } elseif (sup_add_message((int)$ticket['id'], 'requester', (string)$ticket['requester_name'], (string)($_POST['body'] ?? ''))) {
                $notice = ['type' => 'ok', 'html' => e($t['reply_sent'])];
            } else {
                $notice = ['type' => 'err', 'html' => e($t['invalid_input'])];
            }
            $tracked = sup_ticket((int)$ticket['id']);
        } else { // rate
            $score = (int)($_POST['score'] ?? 0);
            if (sup_rate_ticket((int)$ticket['id'], $score, (string)($_POST['comment'] ?? ''))) {
                $notice = ['type' => 'ok', 'html' => e($t['rating_saved'])];
            } else {
                $notice = ['type' => 'err', 'html' => e($t['invalid_input'])];
            }
            $tracked = sup_ticket((int)$ticket['id']);
        }
    } elseif ($action === 'chat_start') {
        $tab = 'chat';
        if (!sup_limit('chat_start', 5, 3600)) {
            $notice = ['type' => 'err', 'html' => e($t['rate_limited'])];
        } else {
            $name = sup_clean((string)($_POST['name'] ?? ''), 120);
            $email = sup_clean((string)($_POST['email'] ?? ''), 190);
            $deptId = (int)($_POST['department_id'] ?? 0);
            $first = sup_clean_body((string)($_POST['body'] ?? ''), 4000);
            if ($name === '' || !sup_valid_email($email) || $first === ''
                || ($deptId > 0 && sup_department($deptId) === null)) {
                $notice = ['type' => 'err', 'html' => e($t['invalid_input'])];
            } else {
                $session = sup_chat_start($name, $email, $deptId > 0 ? $deptId : null, $lang, $first);
                if ($session) {
                    $_SESSION['sup_chat_code'] = $session['code'];
                } else {
                    $notice = ['type' => 'err', 'html' => e($t['invalid_input'])];
                }
            }
        }
    } elseif ($action === 'chat_end') {
        $tab = 'chat';
        $code = (string)($_SESSION['sup_chat_code'] ?? '');
        $session = $code !== '' ? sup_chat_by_code($code) : null;
        if ($session) {
            sup_chat_end((int)$session['id'], (string)$session['visitor_name']);
        }
        unset($_SESSION['sup_chat_code']);
        $notice = ['type' => 'ok', 'html' => e($t['chat_ended'])];
    } elseif ($action === 'kb_helpful') {
        $tab = 'faq';
        sup_kb_helpful((int)($_POST['id'] ?? 0));
        $notice = ['type' => 'ok', 'html' => '✓ ' . e($t['helpful'])];
    }
}
// Returning visitor with a tracked ticket in session: show it directly.
if ($tab === 'track' && $tracked === null && !empty($_SESSION['sup_track']) && $installed) {
    $tracked = sup_ticket_for_requester(
        $_SESSION['sup_track']['code'],
        $_SESSION['sup_track']['email']
    );
}
$departments = $installed ? sup_departments(true) : [];
$faqQuery = sup_clean((string)($_GET['q'] ?? ''), 120);
$faqItems = $installed ? sup_kb_search($faqQuery, $lang, 20) : [];
$chatSession = null;
if ($installed && !empty($_SESSION['sup_chat_code'])) {
    $chatSession = sup_chat_by_code((string)$_SESSION['sup_chat_code']);
    if ($chatSession && $chatSession['status'] === 'ended') {
        unset($_SESSION['sup_chat_code']);
        $chatSession = null;
    }
}
$onlineAgents = $installed ? sup_online_agent_count() : 0;
function sup_priority_label(array $t, string $p): string
{
    return $t[$p] ?? $p;
}
function sup_status_label(array $t, string $s): string
{
    return $s === 'new' ? $t['new_status'] : ($t[$s] ?? $s);
}
function sup_sla_badge(array $t, array $state): string
{
    $label = $t[$state['label_key']] ?? $state['state'];
    $extra = '';
    if ($state['state'] === 'breached' || $state['state'] === 'met_late') {
        $extra = ' · ' . $t['overdue_by'] . ' ' . sup_format_duration($state['seconds_left']);
    } elseif ($state['state'] === 'ok' || $state['state'] === 'warning') {
        $extra = ' · ' . sup_format_duration($state['seconds_left']) . ' ' . $t['remaining'];
    }
    return '<span class="sup-badge sla-' . e($state['state']) . '">' . e($label . $extra) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['title']) ?> — Mechavision</title>
<link rel="stylesheet" href="module.css">
</head>
<body class="sup-body">
<div class="sup-wrap">
    <div class="sup-topbar">
        <a class="sup-brand" href="../../index.php?lang=<?= e($lang) ?>">
            <span class="sup-eye" aria-hidden="true"></span>
            <span><strong>MECHAVISION</strong><small><?= e($t['title']) ?></small></span>
        </a>
        <nav class="sup-lang" aria-label="Language">
            <?php foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'English'] as $code => $label): ?>
                <a class="<?= $lang === $code ? 'on' : '' ?>"
                   href="index.php?lang=<?= e($code) ?>&amp;tab=<?= e($tab) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
    <header class="sup-hero">
        <p class="sup-kicker">◉ <?= e($t['title']) ?></p>
        <h1>Mecha<span class="accent">vision</span> <?= e($t['title']) ?></h1>
        <p><?= e($t['subtitle']) ?></p>
        <p class="sup-hint">
            <span class="sup-dot <?= $onlineAgents > 0 ? 'on' : '' ?>"></span>
            <?= e($t['agents']) ?>: <?= (int)$onlineAgents ?> <?= e($t['online']) ?>
        </p>
    </header>
    <nav class="sup-tabs">
        <?php foreach (['submit' => $t['submit_ticket'], 'track' => $t['track_ticket'],
                        'chat' => $t['live_chat'], 'faq' => $t['faq']] as $key => $label): ?>
            <a class="<?= $tab === $key ? 'on' : '' ?>"
               href="index.php?lang=<?= e($lang) ?>&amp;tab=<?= e($key) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$installed): ?>
        <div class="sup-notice warn"><?= e($t['tables_missing']) ?></div>
    <?php endif; ?>
    <?php if ($notice): ?>
        <div class="sup-notice <?= e($notice['type']) ?>" data-flash-toast="<?= e(strip_tags($notice['html'])) ?>"
             data-flash-toast-ok="<?= $notice['type'] === 'ok' ? '1' : '0' ?>">
            <?= $notice['html'] ?>
            <?php if ($createdCode): ?>
                <div style="margin-top:10px">
                    <span class="sup-code"><?= e($createdCode) ?></span>
                    <button type="button" class="sup-btn ghost small" data-copy="<?= e($createdCode) ?>"
                            data-copied="<?= e($t['copied']) ?>"><?= e($t['copy_code']) ?></button>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($tab === 'submit'): ?>
    <section class="sup-panel">
        <h2><?= e($t['submit_ticket']) ?></h2>
        <form class="sup-form" method="post" action="index.php?lang=<?= e($lang) ?>&amp;tab=submit">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="submit_ticket">
            <div class="sup-honeypot" aria-hidden="true">
                <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>
            <div class="sup-row">
                <label><span><?= e($t['your_name']) ?> *</span>
                    <input type="text" name="name" required maxlength="120"
                           value="<?= e($_POST['name'] ?? '') ?>"></label>
                <label><span><?= e($t['email']) ?> *</span>
                    <input type="email" name="email" required maxlength="190"
                           value="<?= e($_POST['email'] ?? '') ?>"></label>
                <label><span><?= e($t['phone']) ?></span>
                    <input type="tel" name="phone" maxlength="40"
                           value="<?= e($_POST['phone'] ?? '') ?>"></label>
            </div>
            <div class="sup-row">
                <label><span><?= e($t['department']) ?> *</span> <select name="department_id" required>
                        <option value=""><?= e($t['select_department']) ?></option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= (int)$d['id'] ?>"
                                <?= (int)($_POST['department_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>>
                                <?= e(sup_field($d, 'name', $lang)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select></label>
                <label><span><?= e($t['impact']) ?></span> <select name="impact">
                        <?php foreach (SUP_LEVELS as $lvl): ?>
                            <option value="<?= e($lvl) ?>" <?= ($_POST['impact'] ?? 'medium') === $lvl ? 'selected' : '' ?>>
                                <?= e($t[$lvl]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select></label>
                <label><span><?= e($t['urgency']) ?></span> <select name="urgency">
                        <?php foreach (SUP_LEVELS as $lvl): ?>
                            <option value="<?= e($lvl) ?>" <?= ($_POST['urgency'] ?? 'medium') === $lvl ? 'selected' : '' ?>>
                                <?= e($t[$lvl]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select></label>
            </div>
            <p class="sup-hint"><?= e($t['priority']) ?> = <?= e($t['impact']) ?> × <?= e($t['urgency']) ?></p>
            <label><span><?= e($t['subject']) ?> *</span>
                <input type="text" name="subject" required maxlength="255" data-kb-suggest="#kb-suggest"
                       value="<?= e($_POST['subject'] ?? '') ?>"></label>
            <div id="kb-suggest" class="sup-suggest"></div>
            <label><span><?= e($t['message']) ?> *</span> <textarea name="body" required maxlength="8000" data-charcount="#body-count"><?= e($_POST['body'] ?? '') ?></textarea></label>
            <div class="sup-charcount"><span id="body-count">0</span> / 8000 <?= e($t['chars']) ?></div>
            <div class="sup-actions">
                <button class="sup-btn" type="submit" <?= $installed ? '' : 'disabled' ?>><?= e($t['send']) ?></button>
            </div>
        </form>
    </section>
    <?php endif; ?>
    <?php if ($tab === 'track'): ?>
    <section class="sup-panel">
        <h2><?= e($t['track_ticket']) ?></h2>
        <form class="sup-form" method="post" action="index.php?lang=<?= e($lang) ?>&amp;tab=track">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="track">
            <div class="sup-row">
                <label><span><?= e($t['ticket_code']) ?> *</span>
                    <input type="text" name="code" required maxlength="24" class="sup-mono"
                           placeholder="MV-2026-XXXXXX-0"
                           value="<?= e($_SESSION['sup_track']['code'] ?? '') ?>"></label>
                <label><span><?= e($t['email']) ?> *</span>
                    <input type="email" name="email" required maxlength="190"
                           value="<?= e($_SESSION['sup_track']['email'] ?? '') ?>"></label>
            </div>
            <button class="sup-btn" type="submit"><?= e($t['track']) ?></button>
        </form>
        <?php if ($tracked): $sla = sup_ticket_sla($tracked); ?>
        <hr class="sup-divider">
        <h3>
            <span class="sup-mono"><?= e($tracked['code']) ?></span> — <?= e($tracked['subject']) ?>
        </h3>
        <div class="sup-meta-grid">
            <div><span><?= e($t['status']) ?></span>
                <span class="sup-badge s-<?= e($tracked['status']) ?>"><?= e(sup_status_label($t, $tracked['status'])) ?></span></div>
            <div><span><?= e($t['priority']) ?></span>
                <span class="sup-badge p-<?= e($tracked['priority']) ?>"><?= e(sup_priority_label($t, $tracked['priority'])) ?></span></div>
            <div><span><?= e($t['department']) ?></span>
                <?= e(sup_field($tracked, 'dept_name', $lang) ?: '—') ?></div>
            <div><span><?= e($t['agent']) ?></span>
                <?= e($tracked['agent_name'] ?: $t['unassigned']) ?></div>
            <div><span><?= e($t['created']) ?></span>
                <?= e($tracked['created_at']) ?> (<?= e(sup_ago($tracked['created_at'], $lang)) ?>)</div>
            <div><span><?= e($t['first_response_due']) ?></span>
                <?= e($tracked['first_response_due'] ?? '—') ?><br><?= sup_sla_badge($t, $sla['first']) ?></div>
            <div><span><?= e($t['resolution_due']) ?></span>
                <?= e($tracked['resolution_due'] ?? '—') ?><br><?= sup_sla_badge($t, $sla['resolution']) ?></div>
        </div>
        <div class="sup-thread">
            <?php foreach (sup_ticket_messages((int)$tracked['id'], false) as $m): ?>
                <div class="sup-msg <?= e($m['author_type']) ?>">
                    <div class="who">
                        <?= e($m['author_type'] === 'agent' ? ($m['author_name'] ?: 'Mechavision') : $m['author_name']) ?>
                        <span class="when">· <?= e($m['created_at']) ?></span>
                    </div>
                    <div class="body"><?= e($m['body']) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <form class="sup-form" method="post" action="index.php?lang=<?= e($lang) ?>&amp;tab=track">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="ticket_reply">
            <label><span><?= e($t['your_reply']) ?></span> <textarea name="body" required maxlength="8000"></textarea></label>
            <button class="sup-btn" type="submit"><?= e($t['reply']) ?></button>
        </form>
        <?php if (in_array($tracked['status'], ['resolved', 'closed'], true) || !empty($tracked['rating_score'])): ?>
        <hr class="sup-divider">
        <h3><?= e($t['rate_us']) ?></h3>
        <?php if (!empty($tracked['rating_score'])): ?>
            <p><span class="sup-stars-static"><?= e(sup_stars((int)$tracked['rating_score'])) ?></span>
               <?= e($tracked['rating_comment'] ?? '') ?></p>
        <?php endif; ?>
        <form class="sup-form" method="post" action="index.php?lang=<?= e($lang) ?>&amp;tab=track">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="rate">
            <input type="hidden" name="score" value="<?= (int)($tracked['rating_score'] ?? 5) ?>">
            <div class="sup-stars" role="radiogroup" aria-label="<?= e($t['rate_us']) ?>">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <button type="button" data-score="<?= $i ?>" aria-label="<?= $i ?>">★</button>
                <?php endfor; ?>
            </div>
            <label><span><?= e($t['comment']) ?></span>
                <input type="text" name="comment" maxlength="500"
                       value="<?= e($tracked['rating_comment'] ?? '') ?>"></label>
            <button class="sup-btn ghost" type="submit"><?= e($t['rate_submit']) ?></button>
        </form>
        <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if ($tab === 'chat'): ?>
    <section class="sup-panel">
        <h2><?= e($t['live_chat']) ?></h2>
        <p class="sup-hint"><?= e($t['chat_note']) ?></p>
        <?php if ($chatSession): ?>
            <div class="sup-chat-box" data-chat data-endpoint="index.php" data-me="visitor"
                 data-csrf="<?= e(csrf_token()) ?>">
                <div class="sup-chat-head">
                    <span><span class="sup-dot wait"></span>
                        <span data-chat-status
                              data-waiting="<?= e($t['chat_waiting']) ?>"
                              data-active="<?= e($t['chat_active']) ?>"
                              data-ended="<?= e($t['chat_ended']) ?>"><?= e($t['chat_waiting']) ?></span>
                    </span>
                    <form class="sup-inline-form" method="post"
                          action="index.php?lang=<?= e($lang) ?>&amp;tab=chat">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="chat_end">
                        <button class="sup-btn ghost small" type="submit"><?= e($t['end_chat']) ?></button>
                    </form>
                </div>
                <div class="sup-chat-log"></div>
                <form class="sup-chat-form">
                    <input type="text" name="body" maxlength="4000" autocomplete="off"
                           placeholder="<?= e($t['chat_placeholder']) ?>">
                    <button class="sup-btn" type="submit"><?= e($t['send']) ?></button>
                </form>
            </div>
            <p class="sup-hint"><?= e($t['queue_position']) ?> / <?= e($t['estimated_wait']) ?>
                — <?= e($t['minutes']) ?></p>
        <?php else: ?>
            <form class="sup-form" method="post" action="index.php?lang=<?= e($lang) ?>&amp;tab=chat">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="chat_start">
                <div class="sup-row">
                    <label><span><?= e($t['your_name']) ?> *</span> <input type="text" name="name" required maxlength="120"></label>
                    <label><span><?= e($t['email']) ?> *</span> <input type="email" name="email" required maxlength="190"></label>
                    <label><span><?= e($t['department']) ?></span> <select name="department_id">
                            <option value="0"><?= e($t['select_department']) ?></option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= (int)$d['id'] ?>"><?= e(sup_field($d, 'name', $lang)) ?></option>
                            <?php endforeach; ?>
                        </select></label>
                </div>
                <label><span><?= e($t['message']) ?> *</span> <textarea name="body" required maxlength="4000"></textarea></label>
                <button class="sup-btn" type="submit" <?= $installed ? '' : 'disabled' ?>>
                    <?= e($t['chat_start']) ?></button>
            </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if ($tab === 'faq'): ?>
    <section class="sup-panel">
        <h2><?= e($t['faq']) ?></h2>
        <form class="sup-form" method="get" action="index.php">
            <input type="hidden" name="lang" value="<?= e($lang) ?>">
            <input type="hidden" name="tab" value="faq">
            <label><span><?= e($t['search']) ?></span> <input type="search" name="q" value="<?= e($faqQuery) ?>"
                       placeholder="<?= e($t['faq_search']) ?>" data-faq-search="#faq-list"></label>
        </form>
        <div id="faq-list">
            <?php if ($faqItems === []): ?>
                <p class="sup-empty"><?= e($t['no_results']) ?></p>
            <?php endif; ?>
            <?php foreach ($faqItems as $row): ?>
                <details class="sup-faq-item">
                    <summary><?= e(sup_field($row, 'question', $lang)) ?></summary>
                    <div class="ans"><?= e(sup_field($row, 'answer', $lang)) ?>
                        <form class="sup-inline-form" method="post"
                              action="index.php?lang=<?= e($lang) ?>&amp;tab=faq">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="kb_helpful">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <button class="sup-btn ghost small" type="submit">👍 <?= e($t['helpful']) ?>
                                (<?= (int)$row['helpful'] ?>)</button>
                        </form>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
    <footer class="sup-footer">
        Mechavision — We build machines that see ·
        <a href="../../index.php?lang=<?= e($lang) ?>" style="color:var(--sup-silver)"><?= e($t['home']) ?></a> ·
        <a href="admin.php?lang=<?= e($lang) ?>" style="color:var(--sup-silver)"><?= e($t['admin']) ?></a>
    </footer>
</div>
<script src="module.js"></script>
</body>
</html>
