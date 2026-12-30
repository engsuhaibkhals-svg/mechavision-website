<?php
/**
 * Mechavision content module — admin.
 * Auth: platform admin session. All writes POST + CSRF + prepared.
 * Tabs: overview, posts (+editor), categories, tags, comments
 * (moderation), landing (blocks JSON), popups, banners, A/B tests
 * (+variants +significance), social links, redirects, SEO analyzer,
 * content calendar. Generic config-driven CRUD keeps every entity
 * consistent; posts/comments/SEO/calendar get dedicated screens.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';
if (empty($_SESSION['admin_id'])) {
    header('Location: ../../admin/login.php');
    exit;
}
$lang = current_lang();
$L = require __DIR__ . '/lang.php';
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$t = static fn(string $k): string => cnt_t($L, $lang, $k);
$tab = (string)($_GET['tab'] ?? 'overview');
$installed = cnt_installed();
function adm_flash(string $type, string $msg): void
{
    $_SESSION['cnt_flash'] = ['type' => $type, 'msg' => $msg];
}
function adm_redirect(string $tab, array $extra = []): void
{
    $qs = array_merge(['tab' => $tab], $extra);
    header('Location: admin.php?' . http_build_query($qs));
    exit;
}
/* Generic entity configs: table, soft-delete?, fields.
   Field: [name, type, labelKey|label, options?]
   Types: text, textarea, number, checkbox, select, datetime, date,
          color, url, mono (textarea monospace). */
function adm_entities(): array
{
    $tri = static fn(string $base, string $type, string $label): array => [
        [$base . '_ku', $type, $label . ' (KU)'],
        [$base . '_ar', $type, $label . ' (AR)'],
        [$base . '_en', $type, $label . ' (EN)'],
    ];
    return [
        'categories' => [
            'table' => 'mv_cnt_categories', 'soft' => true, 'slug_from' => 'name_en',
            'list' => ['name_ku', 'slug', 'sort_order'],
            'fields' => array_merge(
                [['slug', 'text', 'slug']],
                $tri('name', 'text', 'name'),
                $tri('desc', 'textarea', 'description'),
                [['color', 'color', 'color'],
                 ['parent_id', 'number', 'parent_category'],
                 ['sort_order', 'number', 'sort_order']]
            ),
        ],
        'tags' => [
            'table' => 'mv_cnt_tags', 'soft' => false, 'slug_from' => 'name_en',
            'list' => ['name_ku', 'slug'],
            'fields' => array_merge(
                [['slug', 'text', 'slug']],
                $tri('name', 'text', 'name')
            ),
        ],
        'landing' => [
            'table' => 'mv_cnt_landing', 'soft' => true, 'slug_from' => 'title_en',
            'list' => ['title_ku', 'slug', 'views', 'is_active'],
            'fields' => array_merge(
                [['slug', 'text', 'slug']],
                $tri('title', 'text', 'title'),
                [['blocks_json', 'mono', 'blocks_json'],
                 ['seo_title', 'text', 'seo_title'],
                 ['seo_meta', 'textarea', 'seo_meta'],
                 ['seo_keywords', 'text', 'seo_keywords'],
                 ['og_image', 'url', 'cover_image'],
                 ['is_active', 'checkbox', 'active']]
            ),
        ],
        'popups' => [
            'table' => 'mv_cnt_popups', 'soft' => true,
            'list' => ['name', 'trigger_type', 'priority', 'views', 'clicks', 'is_active'],
            'fields' => array_merge(
                [['name', 'text', 'name']],
                $tri('title', 'text', 'title'),
                $tri('body', 'textarea', 'body'),
                [['image', 'url', 'cover_image']],
                $tri('cta_label', 'text', 'cta_label'),
                [['cta_url', 'url', 'cta_url'],
                 ['trigger_type', 'select', 'trigger',
                  ['delay', 'scroll', 'exit', 'immediate']],
                 ['delay_seconds', 'number', 'delay_sec'],
                 ['scroll_percent', 'number', 'scroll %'],
                 ['frequency_days', 'number', 'frequency_days'],
                 ['page_match', 'text', 'page_match'],
                 ['priority', 'number', 'priority'],
                 ['starts_at', 'datetime', 'starts_at'],
                 ['ends_at', 'datetime', 'ends_at'],
                 ['is_active', 'checkbox', 'active']]
            ),
        ],
        'banners' => [
            'table' => 'mv_cnt_banners', 'soft' => true,
            'list' => ['name', 'position', 'views', 'clicks', 'is_active'],
            'fields' => array_merge(
                [['name', 'text', 'name']],
                $tri('title', 'text', 'title'),
                $tri('body', 'textarea', 'body'),
                [['image', 'url', 'cover_image']],
                $tri('cta_label', 'text', 'cta_label'),
                [['cta_url', 'url', 'cta_url'],
                 ['position', 'select', 'position',
                  ['top', 'bottom', 'sidebar', 'inline']],
                 ['bg_color', 'color', 'color'],
                 ['sort_order', 'number', 'sort_order'],
                 ['starts_at', 'datetime', 'starts_at'],
                 ['ends_at', 'datetime', 'ends_at'],
                 ['is_active', 'checkbox', 'active']]
            ),
        ],
        'social' => [
            'table' => 'mv_cnt_social', 'soft' => true,
            'list' => ['platform', 'label_ku', 'url', 'clicks', 'is_active'],
            'fields' => array_merge(
                [['platform', 'select', 'platform', cnt_social_platforms()]],
                $tri('label', 'text', 'label'),
                [['url', 'url', 'url'],
                 ['sort_order', 'number', 'sort_order'],
                 ['is_active', 'checkbox', 'active']]
            ),
        ],
        'redirects' => [
            'table' => 'mv_cnt_redirects', 'soft' => true,
            'list' => ['from_path', 'to_path', 'code', 'hits', 'is_active'],
            'fields' => [
                ['from_path', 'text', 'from_path'],
                ['to_path', 'text', 'to_path'],
                ['code', 'select', 'code', ['301', '302', '307', '308']],
                ['note', 'text', 'note'],
                ['is_active', 'checkbox', 'active'],
            ],
        ],
        'ab' => [
            'table' => 'mv_cnt_ab_tests', 'soft' => true,
            'list' => ['name', 'test_key', 'status'],
            'fields' => [
                ['test_key', 'text', 'ab_key'],
                ['name', 'text', 'name'],
                ['goal', 'text', 'goal'],
                ['description', 'textarea', 'description'],
                ['status', 'select', 'status', ['running', 'paused', 'finished']],
                ['starts_at', 'datetime', 'starts_at'],
                ['ends_at', 'datetime', 'ends_at'],
            ],
        ],
    ];
}
/** Coerce one posted field by type; null for empty datetime/date. */
function adm_coerce(string $type, $value)
{
    return match ($type) {
        'number' => (int)$value,
        'checkbox' => !empty($value) ? 1 : 0,
        'datetime' => trim((string)$value) === '' ? null
            : str_replace('T', ' ', trim((string)$value)) . ':00',
        'date' => trim((string)$value) === '' ? null : trim((string)$value),
        'color' => preg_match('/^#[0-9a-f]{6}$/i', trim((string)$value))
            ? trim((string)$value) : '#101013',
        default => trim((string)$value),
    };
}
/** Validate/normalise entity data before save; returns error string. */
function adm_validate(string $entity, array &$data, int $id): string
{
    $cfg = adm_entities()[$entity];
    if (isset($data['slug'])) {
        $from = (string)($data[$cfg['slug_from'] ?? ''] ?? '');
        $data['slug'] = cnt_unique_slug($cfg['table'],
            cnt_slugify((string)$data['slug'] !== '' ? (string)$data['slug'] : $from),
            $id);
    }
    if ($entity === 'redirects') {
        $err = cnt_redirect_error((string)$data['from_path'],
            (string)$data['to_path'], (int)$data['code']);
        if ($err !== '') {
            return $err;
        }
        $data['code'] = (int)$data['code'];
    }
    if ($entity === 'landing') {
        $parsed = cnt_parse_blocks((string)($data['blocks_json'] ?? ''));
        if (in_array('invalid_json', $parsed['errors'], true)) {
            return 'invalid_json';
        }
        $data['blocks_json'] = cnt_blocks_json($parsed['blocks']);
    }
    if ($entity === 'ab') {
        $data['test_key'] = cnt_slugify((string)($data['test_key'] ?: $data['name']), 80);
    }
    foreach (['cta_url', 'url', 'og_image', 'image'] as $urlField) {
        if (!empty($data[$urlField]) && !cnt_safe_url((string)$data[$urlField])) {
            return 'url';
        }
    }
    return '';
}
/** Insert/update a generic entity row from POST; returns row id or 0. */
function adm_save_entity(string $entity, int $id): array
{
    $cfg = adm_entities()[$entity];
    $data = [];
    foreach ($cfg['fields'] as $f) {
        $data[$f[0]] = adm_coerce($f[1], $_POST[$f[0]] ?? '');
    }
    $err = adm_validate($entity, $data, $id);
    if ($err !== '') {
        return [0, $err];
    }
    $cols = array_keys($data);
    if ($id > 0) {
        $set = implode(', ', array_map(static fn($c) => $c . ' = ?', $cols));
        $ok = cnt_exec('UPDATE ' . $cfg['table'] . ' SET ' . $set . ' WHERE id = ?',
            array_merge(array_values($data), [$id]));
        return [$ok >= 0 ? $id : 0, $ok >= 0 ? '' : 'db'];
    }
    $sql = 'INSERT INTO ' . $cfg['table'] . ' (' . implode(', ', $cols)
        . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    $ok = cnt_exec($sql, array_values($data));
    if ($ok < 0) {
        return [0, 'db'];
    }
    $row = cnt_query_one('SELECT LAST_INSERT_ID() AS id');
    return [(int)($row['id'] ?? 0), ''];
}
function adm_delete_entity(string $entity, int $id): void
{
    $cfg = adm_entities()[$entity];
    if (!empty($cfg['soft'])) {
        cnt_exec('UPDATE ' . $cfg['table'] . ' SET deleted_at = NOW() WHERE id = ?', [$id]);
    } else {
        cnt_exec('DELETE FROM ' . $cfg['table'] . ' WHERE id = ?', [$id]);
    }
}
/* ============================ POST ACTIONS ============================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $entity = (string)($_POST['entity'] ?? '');
    if ($action === 'save_entity' && isset(adm_entities()[$entity])) {
        [$id, $err] = adm_save_entity($entity, (int)($_POST['id'] ?? 0));
        adm_flash($err === '' ? 'ok' : 'err',
            $err === '' ? $t('saved')
                : ($err === 'invalid_json' ? $t('blocks_invalid')
                    : ($entity === 'redirects' ? $t('redirect_invalid') : $t('error'))));
        adm_redirect($entity, $id > 0 ? ['edit' => $id] : []);
    }
    if ($action === 'delete_entity' && isset(adm_entities()[$entity])) {
        adm_delete_entity($entity, (int)($_POST['id'] ?? 0));
        adm_flash('ok', $t('deleted'));
        adm_redirect($entity);
    }
    if ($action === 'save_post') {
        $id = (int)($_POST['id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['draft', 'published', 'scheduled', 'archived'], true)
            ? (string)$_POST['status'] : 'draft';
        $titleEn = trim((string)($_POST['title_en'] ?? ''));
        $titleKu = trim((string)($_POST['title_ku'] ?? ''));
        $slug = cnt_unique_slug('mv_cnt_posts',
            cnt_slugify(trim((string)($_POST['slug'] ?? '')) ?: ($titleEn ?: $titleKu)), $id);
        $data = [
            'slug' => $slug,
            'category_id' => (int)($_POST['category_id'] ?? 0) ?: null,
            'author' => trim((string)($_POST['author'] ?? 'Mechavision')) ?: 'Mechavision',
            'title_ku' => $titleKu,
            'title_ar' => trim((string)($_POST['title_ar'] ?? '')),
            'title_en' => $titleEn,
            'excerpt_ku' => trim((string)($_POST['excerpt_ku'] ?? '')),
            'excerpt_ar' => trim((string)($_POST['excerpt_ar'] ?? '')),
            'excerpt_en' => trim((string)($_POST['excerpt_en'] ?? '')),
            // Bodies stored as authored; sanitised at render time.
            'body_ku' => (string)($_POST['body_ku'] ?? ''),
            'body_ar' => (string)($_POST['body_ar'] ?? ''),
            'body_en' => (string)($_POST['body_en'] ?? ''),
            'cover_image' => trim((string)($_POST['cover_image'] ?? '')),
            'status' => $status,
            'is_featured' => !empty($_POST['is_featured']) ? 1 : 0,
            'allow_comments' => !empty($_POST['allow_comments']) ? 1 : 0,
            'seo_title' => trim((string)($_POST['seo_title'] ?? '')),
            'seo_meta' => trim((string)($_POST['seo_meta'] ?? '')),
            'seo_keywords' => trim((string)($_POST['seo_keywords'] ?? '')),
            'og_image' => trim((string)($_POST['og_image'] ?? '')),
            'published_at' => adm_coerce('datetime', $_POST['published_at'] ?? '')
                ?: ($status === 'published' ? date('Y-m-d H:i:s') : null),
            'scheduled_at' => adm_coerce('datetime', $_POST['scheduled_at'] ?? ''),
        ];
        if ($data['cover_image'] !== '' && !cnt_safe_url($data['cover_image'])) {
            $data['cover_image'] = '';
        }
        $cols = array_keys($data);
        if ($id > 0) {
            $set = implode(', ', array_map(static fn($c) => $c . ' = ?', $cols));
            $ok = cnt_exec('UPDATE mv_cnt_posts SET ' . $set . ' WHERE id = ?',
                array_merge(array_values($data), [$id]));
        } else {
            $ok = cnt_exec('INSERT INTO mv_cnt_posts (' . implode(', ', $cols)
                . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')',
                array_values($data));
            $row = cnt_query_one('SELECT LAST_INSERT_ID() AS id');
            $id = (int)($row['id'] ?? 0);
        }
        if ($ok >= 0 && $id > 0) {
            cnt_sync_post_tags($id, (string)($_POST['tags'] ?? ''));
        }
        adm_flash($ok >= 0 ? 'ok' : 'err', $ok >= 0 ? $t('saved') : $t('error'));
        adm_redirect('posts', $id > 0 ? ['edit' => $id] : []);
    }
    if ($action === 'delete_post') {
        cnt_exec('UPDATE mv_cnt_posts SET deleted_at = NOW() WHERE id = ?',
            [(int)($_POST['id'] ?? 0)]);
        adm_flash('ok', $t('deleted'));
        adm_redirect('posts');
    }
    if ($action === 'comment_status') {
        $status = in_array($_POST['status'] ?? '', ['approved', 'pending', 'spam', 'rejected'], true)
            ? (string)$_POST['status'] : 'pending';
        cnt_exec('UPDATE mv_cnt_comments SET status = ? WHERE id = ?',
            [$status, (int)($_POST['id'] ?? 0)]);
        adm_flash('ok', $t('saved'));
        adm_redirect('comments', ['filter' => (string)($_POST['filter'] ?? 'pending')]);
    }
    if ($action === 'delete_comment') {
        cnt_exec('UPDATE mv_cnt_comments SET deleted_at = NOW() WHERE id = ?',
            [(int)($_POST['id'] ?? 0)]);
        adm_flash('ok', $t('deleted'));
        adm_redirect('comments');
    }
    if ($action === 'save_variant') {
        $testId = (int)($_POST['test_id'] ?? 0);
        $variantId = (int)($_POST['variant_id'] ?? 0);
        $data = [
            'test_id' => $testId,
            'name' => trim((string)($_POST['name'] ?? 'Variant')),
            'content_ku' => (string)($_POST['content_ku'] ?? ''),
            'content_ar' => (string)($_POST['content_ar'] ?? ''),
            'content_en' => (string)($_POST['content_en'] ?? ''),
            'cta_label_ku' => trim((string)($_POST['cta_label_ku'] ?? '')),
            'cta_label_ar' => trim((string)($_POST['cta_label_ar'] ?? '')),
            'cta_label_en' => trim((string)($_POST['cta_label_en'] ?? '')),
            'cta_url' => trim((string)($_POST['cta_url'] ?? '')),
            'weight' => max(0, min(1000, (int)($_POST['weight'] ?? 50))),
        ];
        $cols = array_keys($data);
        if ($variantId > 0) {
            $set = implode(', ', array_map(static fn($c) => $c . ' = ?', $cols));
            cnt_exec('UPDATE mv_cnt_ab_variants SET ' . $set . ' WHERE id = ?',
                array_merge(array_values($data), [$variantId]));
        } elseif ($testId > 0) {
            cnt_exec('INSERT INTO mv_cnt_ab_variants (' . implode(', ', $cols)
                . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')',
                array_values($data));
        }
        adm_flash('ok', $t('saved'));
        adm_redirect('ab', ['edit' => $testId]);
    }
    if ($action === 'delete_variant') {
        cnt_exec('DELETE FROM mv_cnt_ab_variants WHERE id = ?',
            [(int)($_POST['variant_id'] ?? 0)]);
        adm_flash('ok', $t('deleted'));
        adm_redirect('ab', ['edit' => (int)($_POST['test_id'] ?? 0)]);
    }
    if ($action === 'reset_variant') {
        cnt_exec('UPDATE mv_cnt_ab_variants SET visitors = 0, conversions = 0 WHERE id = ?',
            [(int)($_POST['variant_id'] ?? 0)]);
        adm_flash('ok', $t('saved'));
        adm_redirect('ab', ['edit' => (int)($_POST['test_id'] ?? 0)]);
    }
    if ($action === 'save_calendar') {
        $id = (int)($_POST['id'] ?? 0);
        $data = [
            'title_ku' => trim((string)($_POST['title_ku'] ?? '')),
            'title_ar' => trim((string)($_POST['title_ar'] ?? '')),
            'title_en' => trim((string)($_POST['title_en'] ?? '')),
            'note_ku' => trim((string)($_POST['note_ku'] ?? '')),
            'note_ar' => trim((string)($_POST['note_ar'] ?? '')),
            'note_en' => trim((string)($_POST['note_en'] ?? '')),
            'event_date' => adm_coerce('date', $_POST['event_date'] ?? '') ?: date('Y-m-d'),
            'color' => adm_coerce('color', $_POST['color'] ?? '#e8102e'),
            'is_done' => !empty($_POST['is_done']) ? 1 : 0,
        ];
        $cols = array_keys($data);
        if ($id > 0) {
            $set = implode(', ', array_map(static fn($c) => $c . ' = ?', $cols));
            cnt_exec('UPDATE mv_cnt_calendar SET ' . $set . ' WHERE id = ?',
                array_merge(array_values($data), [$id]));
        } else {
            cnt_exec('INSERT INTO mv_cnt_calendar (' . implode(', ', $cols)
                . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')',
                array_values($data));
        }
        adm_flash('ok', $t('saved'));
        adm_redirect('calendar', [
            'y' => (int)substr((string)$data['event_date'], 0, 4),
            'm' => (int)substr((string)$data['event_date'], 5, 2),
        ]);
    }
    if ($action === 'delete_calendar') {
        cnt_exec('UPDATE mv_cnt_calendar SET deleted_at = NOW() WHERE id = ?',
            [(int)($_POST['id'] ?? 0)]);
        adm_flash('ok', $t('deleted'));
        adm_redirect('calendar');
    }
}
/* ============================ RENDER HELPERS ============================ */
/** Label for a config field (lang key, or literal with (KU) suffix). */
function adm_label(callable $t, string $label): string
{
    if (preg_match('/^([a-z_]+)( \([A-Z]{2}\))$/', $label, $m)) {
        return $t($m[1]) . $m[2];
    }
    return $t($label) !== $label ? $t($label) : $label;
}
/** One form input for a config field. */
function adm_input(callable $t, array $field, $value): string
{
    [$name, $type, $label] = $field;
    $options = $field[3] ?? [];
    $id = 'f-' . $name;
    if ($type === 'checkbox') {
        return '<label class="cnt-check"><input type="checkbox" name="' . e($name)
            . '" value="1"' . (!empty($value) ? ' checked' : '') . '> '
            . e(adm_label($t, $label)) . '</label>';
    }
    $h = '<div class="cnt-field"><label for="' . e($id) . '">'
        . e(adm_label($t, $label)) . '</label>';
    if ($type === 'textarea' || $type === 'mono') {
        $h .= '<textarea class="cnt-textarea' . ($type === 'mono' ? ' cnt-mono' : '')
            . '" id="' . e($id) . '" name="' . e($name) . '" rows="'
            . ($type === 'mono' ? 14 : 4) . '" data-counter data-chars="'
            . e($t('char_count')) . '" data-words="' . e($t('words')) . '">'
            . e((string)($value ?? '')) . '</textarea>';
    } elseif ($type === 'select') {
        $h .= '<select class="cnt-select" id="' . e($id) . '" name="' . e($name) . '">';
        foreach ($options as $opt) {
            $h .= '<option value="' . e($opt) . '"'
                . ((string)$value === (string)$opt ? ' selected' : '') . '>'
                . e($t((string)$opt) !== (string)$opt ? $t((string)$opt) : (string)$opt)
                . '</option>';
        }
        $h .= '</select>';
    } else {
        $inputType = match ($type) {
            'number' => 'number', 'datetime' => 'datetime-local',
            'date' => 'date', 'color' => 'color', 'url' => 'text',
            default => 'text',
        };
        $val = (string)($value ?? '');
        if ($type === 'datetime' && $val !== '') {
            $val = str_replace(' ', 'T', substr($val, 0, 16));
        }
        if ($type === 'color' && !preg_match('/^#[0-9a-f]{6}$/i', $val)) {
            $val = '#101013';
        }
        $counter = in_array($name, ['seo_title', 'seo_meta'], true)
            ? ' data-counter data-max="' . ($name === 'seo_title' ? 60 : 160)
              . '" data-chars="' . e($t('char_count')) . '" data-words="'
              . e($t('words')) . '"'
            : '';
        $h .= '<input class="cnt-input" type="' . $inputType . '" id="' . e($id)
            . '" name="' . e($name) . '" value="' . e($val) . '"' . $counter . '>';
    }
    return $h . '</div>';
}
/** Generic entity screen: table of rows + add/edit form. */
function adm_entity_screen(callable $t, string $entity, string $lang): void
{
    $cfg = adm_entities()[$entity];
    $editId = (int)($_GET['edit'] ?? 0);
    $where = !empty($cfg['soft']) ? ' WHERE deleted_at IS NULL' : '';
    $rows = cnt_table($cfg['table'])
        ? cnt_query('SELECT * FROM ' . $cfg['table'] . $where . ' ORDER BY id DESC LIMIT 200')
        : [];
    $editing = null;
    foreach ($rows as $r) {
        if ((int)$r['id'] === $editId) {
            $editing = $r;
            break;
        }
    }
    echo '<div class="cnt-panel"><h2>' . e($t($entity === 'ab' ? 'ab_tests'
        : ($entity === 'landing' ? 'landing_pages' : $entity))) . '</h2>';
    if ($entity === 'landing') {
        echo '<p class="cnt-excerpt">' . e($t('blocks_hint')) . '</p>';
    }
    echo '<div style="overflow-x:auto"><table class="cnt-table"><thead><tr>';
    foreach ($cfg['list'] as $col) {
        echo '<th>' . e($col) . '</th>';
    }
    echo '<th>' . e($t('actions')) . '</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr>';
        foreach ($cfg['list'] as $col) {
            $v = $r[$col] ?? '';
            echo '<td>' . ($col === 'is_active'
                ? '<span class="cnt-badge ' . (!empty($v) ? 'cnt-badge-green' : '')
                  . '">' . e(!empty($v) ? $t('active') : $t('inactive')) . '</span>'
                : e(mb_substr((string)$v, 0, 60, 'UTF-8'))) . '</td>';
        }
        echo '<td><div class="cnt-actions">'
            . '<a class="cnt-btn cnt-btn-sm cnt-btn-ghost" href="admin.php?tab='
            . e($entity) . '&edit=' . (int)$r['id'] . '">' . e($t('edit')) . '</a>';
        if ($entity === 'landing') {
            echo '<a class="cnt-btn cnt-btn-sm cnt-btn-ghost" target="_blank" '
                . 'href="index.php?view=landing&slug=' . e($r['slug'])
                . '&lang=' . e($lang) . '">' . e($t('view_site')) . '</a>';
        }
        echo '<form method="post" data-confirm="' . e($t('confirm_delete')) . '">'
            . csrf_field()
            . '<input type="hidden" name="action" value="delete_entity">'
            . '<input type="hidden" name="entity" value="' . e($entity) . '">'
            . '<input type="hidden" name="id" value="' . (int)$r['id'] . '">'
            . '<button class="cnt-btn cnt-btn-sm cnt-btn-danger" type="submit">'
            . e($t('delete')) . '</button></form></div></td></tr>';
    }
    if ($rows === []) {
        echo '<tr><td colspan="' . (count($cfg['list']) + 1) . '">'
            . e($t('no_posts')) . '</td></tr>';
    }
    echo '</tbody></table></div></div>';
    // Add / edit form.
    echo '<div class="cnt-panel"><h2>' . e($editing ? $t('edit') : $t('add'))
        . '</h2><form method="post">' . csrf_field()
        . '<input type="hidden" name="action" value="save_entity">'
        . '<input type="hidden" name="entity" value="' . e($entity) . '">'
        . '<input type="hidden" name="id" value="' . (int)($editing['id'] ?? 0) . '">'
        . '<div class="cnt-form-2">';
    foreach ($cfg['fields'] as $field) {
        $value = $editing[$field[0]] ?? ($field[1] === 'checkbox' ? 1 : '');
        if ($entity === 'landing' && $field[0] === 'blocks_json' && !$editing) {
            $value = cnt_blocks_json([
                cnt_block_default('hero') + ['title_en' => 'We build machines that see'],
                cnt_block_default('features'),
                cnt_block_default('cta'),
            ]);
        }
        echo adm_input($t, $field, $value);
    }
    echo '</div><button class="cnt-btn" type="submit">' . e($t('save')) . '</button> ';
    if ($editing) {
        echo '<a class="cnt-btn cnt-btn-ghost" href="admin.php?tab=' . e($entity)
            . '">' . e($t('cancel')) . '</a>';
    }
    echo '</form></div>';
}
/** SEO score panel (shared by post editor + SEO tool). */
function adm_seo_panel(callable $t, array $result): void
{
    $checkLabels = [
        'title_len' => 'seo_title_len', 'title_missing' => 'seo_missing_title',
        'meta_len' => 'seo_meta_len', 'meta_missing' => 'seo_missing_meta',
        'keyword_missing' => 'seo_missing_kw', 'keyword_title' => 'seo_kw_title',
        'keyword_meta' => 'seo_kw_meta', 'keyword_slug' => 'seo_kw_slug',
        'body_len' => 'seo_body_len', 'density' => 'seo_density',
        'density_stuffing' => 'seo_stuffing', 'headings' => 'seo_headings',
        'links' => 'seo_links', 'image' => 'seo_image',
        'readability' => 'seo_readability',
    ];
    echo '<div class="cnt-panel"><div class="cnt-seo-head">'
        . '<div class="cnt-seo-ring" style="--score:' . (int)$result['score'] . '">'
        . '<strong>' . (int)$result['score'] . '</strong><span>'
        . e($t('seo_grade')) . ' ' . e($result['grade']) . '</span></div>'
        . '<div><h2 style="margin:0">' . e($t('seo_score')) . '</h2>'
        . '<p class="cnt-excerpt">' . e($t('title')) . ': ' . (int)$result['title_len']
        . ' · ' . e($t('seo_meta')) . ': ' . (int)$result['meta_len']
        . ' · ' . (int)$result['words'] . ' ' . e($t('words')) . '</p>';
    foreach ($result['density'] as $kw => $d) {
        echo '<span class="cnt-badge">' . e($kw) . ' — ' . e($t('density'))
            . ' ' . e((string)$d) . '%</span> ';
    }
    echo '</div></div>';
    foreach ($result['checks'] as $c) {
        echo '<div class="cnt-check-row"><span class="cnt-dot ' . e($c['status'])
            . '"></span><span>' . e($t($checkLabels[$c['id']] ?? $c['id']))
            . ($c['detail'] !== '' ? ' <span class="cnt-excerpt">('
                . e($c['detail']) . ')</span>' : '')
            . '</span><span class="cnt-pts">' . (int)$c['points'] . '/'
            . (int)$c['max'] . ' · ' . e($t($c['status'] === 'good' ? 'good'
                : ($c['status'] === 'warn' ? 'warn' : 'bad'))) . '</span></div>';
    }
    echo '</div>';
}
/* ============================ SHELL ============================ */
$stats = cnt_stats();
$tabs = [
    'overview' => $t('overview'), 'posts' => $t('posts'),
    'categories' => $t('categories'), 'tags' => $t('tags'),
    'comments' => $t('moderation'), 'landing' => $t('landing_pages'),
    'popups' => $t('popups'), 'banners' => $t('banners'),
    'ab' => $t('ab_tests'), 'social' => $t('social_links'),
    'redirects' => $t('redirects'), 'seo' => $t('seo_tool'),
    'calendar' => $t('calendar'),
];
if (!isset($tabs[$tab])) {
    $tab = 'overview';
}
echo '<!DOCTYPE html><html lang="' . e($lang) . '" dir="' . e($dir) . '"><head>'
    . '<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    . '<title>' . e($t('admin_title')) . ' — Mechavision</title>'
    . '<link rel="stylesheet" href="module.css"></head><body class="cnt-body">'
    . '<header class="cnt-topbar"><div class="cnt-wrap cnt-topbar-in">'
    . '<a class="cnt-brand" href="../../admin/index.php"><span class="cnt-eye">◉</span> MECHA<b>VISION</b></a>'
    . '<nav class="cnt-nav"><a href="index.php?view=blog&lang=' . e($lang) . '">'
    . e($t('public_blog')) . '</a><a href="../../admin/index.php">Admin</a></nav>'
    . '<div class="cnt-langs">';
foreach (['ku' => 'KU', 'ar' => 'AR', 'en' => 'EN'] as $code => $label) {
    echo '<a href="admin.php?tab=' . e($tab) . '&lang=' . $code . '"'
        . ($lang === $code ? ' class="on"' : '') . '>' . $label . '</a>';
}
echo '</div></div></header><main class="cnt-wrap"><div class="cnt-admin">'
    . '<aside class="cnt-side">';
foreach ($tabs as $key => $label) {
    $badge = $key === 'comments' && $stats['pending'] > 0
        ? '<span class="cnt-count">' . $stats['pending'] . '</span>' : '';
    echo '<a href="admin.php?tab=' . e($key) . '"'
        . ($tab === $key ? ' class="on"' : '') . '>' . e($label) . $badge . '</a>';
}
echo '</aside><section>';
$flash = $_SESSION['cnt_flash'] ?? null;
unset($_SESSION['cnt_flash']);
if ($flash) {
    echo '<div class="cnt-flash cnt-flash-' . e($flash['type']) . '">'
        . e($flash['msg']) . '</div>';
}
if (!$installed) {
    echo '<div class="cnt-flash cnt-flash-warn">' . e($t('setup_needed'))
        . ' <span class="cnt-mono">modules/content/schema.sql</span></div>';
}
/* ============================ OVERVIEW ============================ */
if ($tab === 'overview') {
    $cards = [
        [$t('stats_posts'), $stats['posts']],
        [$t('published'), $stats['published']],
        [$t('draft'), $stats['drafts']],
        [$t('scheduled'), $stats['scheduled']],
        [$t('stats_pending'), $stats['pending']],
        [$t('spam'), $stats['spam']],
        [$t('stats_landing'), $stats['landing']],
        [$t('stats_ab'), $stats['ab_running']],
        [$t('popups'), $stats['popups']],
        [$t('banners'), $stats['banners']],
        [$t('redirects'), $stats['redirects']],
        [$t('social_links'), $stats['social']],
    ];
    echo '<div class="cnt-statgrid">';
    foreach ($cards as [$label, $n]) {
        echo '<div class="cnt-stat"><strong>' . (int)$n . '</strong><span>'
            . e($label) . '</span></div>';
    }
    echo '</div><div class="cnt-panel"><h2>' . e($t('admin_title')) . '</h2>'
        . '<p class="cnt-excerpt">' . e($t('blog_sub')) . '</p>'
        . '<p><a class="cnt-btn" href="admin.php?tab=posts&edit=0">'
        . e($t('new_post')) . '</a> '
        . '<a class="cnt-btn cnt-btn-ghost" href="admin.php?tab=seo">'
        . e($t('seo_tool')) . '</a> '
        . '<a class="cnt-btn cnt-btn-ghost" href="admin.php?tab=calendar">'
        . e($t('calendar')) . '</a></p>';
    $recent = cnt_table('mv_cnt_posts') ? cnt_query(
        'SELECT id, slug, title_ku, title_ar, title_en, status, views, created_at'
        . ' FROM mv_cnt_posts WHERE deleted_at IS NULL ORDER BY created_at DESC LIMIT 8'
    ) : [];
    if ($recent !== []) {
        echo '<table class="cnt-table"><thead><tr><th>' . e($t('title'))
            . '</th><th>' . e($t('status')) . '</th><th>' . e($t('views'))
            . '</th><th>' . e($t('date')) . '</th></tr></thead><tbody>';
        foreach ($recent as $r) {
            echo '<tr><td><a href="admin.php?tab=posts&edit=' . (int)$r['id'] . '">'
                . e(cnt_field($r, 'title', $lang)) . '</a></td><td>'
                . '<span class="cnt-badge">' . e($t((string)$r['status'])) . '</span></td>'
                . '<td>' . (int)$r['views'] . '</td><td>'
                . e(substr((string)$r['created_at'], 0, 10)) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div>';
}
/* ============================ POSTS ============================ */
if ($tab === 'posts') {
    $editId = isset($_GET['edit']) ? (int)$_GET['edit'] : -1;
    if ($editId >= 0) {
        $post = $editId > 0 && cnt_table('mv_cnt_posts')
            ? cnt_query_one('SELECT * FROM mv_cnt_posts WHERE id = ?', [$editId])
            : null;
        $p = $post ?? [];
        $tagNames = $editId > 0
            ? implode(', ', array_map(
                static fn($tg) => cnt_field($tg, 'name', 'en') ?: $tg['slug'],
                cnt_post_tags($editId)))
            : '';
        echo '<div class="cnt-panel"><h2>'
            . e($post ? $t('edit_post') : $t('new_post')) . '</h2>'
            . '<form method="post">' . csrf_field()
            . '<input type="hidden" name="action" value="save_post">'
            . '<input type="hidden" name="id" value="' . (int)($p['id'] ?? 0) . '">'
            . '<div class="cnt-langtabs">'
            . '<button type="button" data-lang="ku" class="on">' . e($t('ku')) . '</button>'
            . '<button type="button" data-lang="ar">' . e($t('ar')) . '</button>'
            . '<button type="button" data-lang="en">' . e($t('en')) . '</button></div>';
        foreach (['ku', 'ar', 'en'] as $l) {
            echo '<div class="cnt-langpane' . ($l === 'ku' ? ' on' : '')
                . '" data-pane="' . $l . '">'
                . adm_input($t, ['title_' . $l, 'text', 'title'], $p['title_' . $l] ?? '')
                . adm_input($t, ['excerpt_' . $l, 'textarea', 'excerpt'], $p['excerpt_' . $l] ?? '')
                . adm_input($t, ['body_' . $l, 'textarea', 'body'], $p['body_' . $l] ?? '')
                . '</div>';
        }
        echo '<div class="cnt-form-2">'
            . '<div class="cnt-field"><label>' . e($t('slug')) . '</label>'
            . '<input class="cnt-input cnt-mono" name="slug" data-slug-target="f-title_en" value="'
            . e((string)($p['slug'] ?? '')) . '"></div>'
            . '<div class="cnt-field"><label>' . e($t('category')) . '</label>'
            . '<select class="cnt-select" name="category_id"><option value="0">'
            . e($t('none')) . '</option>';
        foreach (cnt_categories() as $c) {
            echo '<option value="' . (int)$c['id'] . '"'
                . ((int)($p['category_id'] ?? 0) === (int)$c['id'] ? ' selected' : '')
                . '>' . e(cnt_field($c, 'name', $lang)) . '</option>';
        }
        echo '</select></div>'
            . adm_input($t, ['author', 'text', 'author'], $p['author'] ?? 'Mechavision')
            . adm_input($t, ['tags', 'text', 'tags'], $tagNames)
            . adm_input($t, ['cover_image', 'url', 'cover_image'], $p['cover_image'] ?? '')
            . adm_input($t, ['og_image', 'url', 'cover_image'], $p['og_image'] ?? '')
            . adm_input($t, ['status', 'select', 'status',
                ['draft', 'published', 'scheduled', 'archived']], $p['status'] ?? 'draft')
            . adm_input($t, ['published_at', 'datetime', 'publish_at'], $p['published_at'] ?? '')
            . adm_input($t, ['scheduled_at', 'datetime', 'schedule_at'], $p['scheduled_at'] ?? '')
            . '</div>'
            . adm_input($t, ['seo_title', 'text', 'seo_title'], $p['seo_title'] ?? '')
            . adm_input($t, ['seo_meta', 'textarea', 'seo_meta'], $p['seo_meta'] ?? '')
            . adm_input($t, ['seo_keywords', 'text', 'seo_keywords'], $p['seo_keywords'] ?? '')
            . adm_input($t, ['is_featured', 'checkbox', 'is_featured'], $p['is_featured'] ?? 0)
            . adm_input($t, ['allow_comments', 'checkbox', 'allow_comments'],
                $p['allow_comments'] ?? 1)
            . '<button class="cnt-btn" type="submit">' . e($t('save')) . '</button> '
            . '<a class="cnt-btn cnt-btn-ghost" href="admin.php?tab=posts">'
            . e($t('cancel')) . '</a></form></div>';
        if ($post) {
            adm_seo_panel($t, cnt_seo_score([
                'title' => ($p['seo_title'] ?? '') ?: cnt_field($p, 'title', $lang),
                'meta' => ($p['seo_meta'] ?? '') ?: cnt_field($p, 'excerpt', $lang),
                'keywords' => $p['seo_keywords'] ?? '',
                'body' => cnt_field($p, 'body', $lang),
                'slug' => $p['slug'] ?? '',
                'image' => ($p['og_image'] ?? '') ?: ($p['cover_image'] ?? ''),
            ]));
        }
    } else {
        $filter = (string)($_GET['filter'] ?? '');
        $rows = cnt_table('mv_cnt_posts') ? cnt_query(
            'SELECT p.*, c.name_ku AS category_ku, c.name_ar AS category_ar,'
            . ' c.name_en AS category_en FROM mv_cnt_posts p'
            . ' LEFT JOIN mv_cnt_categories c ON c.id = p.category_id'
            . ' WHERE p.deleted_at IS NULL'
            . (in_array($filter, ['draft', 'published', 'scheduled', 'archived'], true)
                ? ' AND p.status = ?' : '')
            . ' ORDER BY p.created_at DESC LIMIT 200',
            in_array($filter, ['draft', 'published', 'scheduled', 'archived'], true)
                ? [$filter] : []
        ) : [];
        echo '<div class="cnt-panel"><h2>' . e($t('posts')) . '</h2>'
            . '<p><a class="cnt-btn" href="admin.php?tab=posts&edit=0">'
            . e($t('new_post')) . '</a></p><div class="cnt-chips" style="margin-bottom:16px">';
        foreach (['', 'published', 'draft', 'scheduled', 'archived'] as $f) {
            echo '<a class="cnt-chip' . ($filter === $f ? ' on' : '')
                . '" href="admin.php?tab=posts' . ($f ? '&filter=' . $f : '') . '">'
                . e($f === '' ? $t('all') : $t($f)) . '</a>';
        }
        echo '</div><div style="overflow-x:auto"><table class="cnt-table"><thead><tr>'
            . '<th>' . e($t('title')) . '</th><th>' . e($t('category')) . '</th>'
            . '<th>' . e($t('status')) . '</th><th>' . e($t('views')) . '</th>'
            . '<th>' . e($t('date')) . '</th><th>' . e($t('actions'))
            . '</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            echo '<tr><td>' . e(cnt_field($r, 'title', $lang))
                . '<br><span class="cnt-mono cnt-excerpt">' . e($r['slug']) . '</span></td>'
                . '<td>' . e(cnt_field($r, 'category', $lang)) . '</td>'
                . '<td><span class="cnt-badge">' . e($t((string)$r['status'])) . '</span></td>'
                . '<td>' . (int)$r['views'] . '</td>'
                . '<td>' . e(substr((string)($r['published_at'] ?? $r['scheduled_at']
                    ?? $r['created_at']), 0, 10)) . '</td>'
                . '<td><div class="cnt-actions">'
                . '<a class="cnt-btn cnt-btn-sm cnt-btn-ghost" href="admin.php?tab=posts&edit='
                . (int)$r['id'] . '">' . e($t('edit')) . '</a>'
                . '<a class="cnt-btn cnt-btn-sm cnt-btn-ghost" target="_blank" '
                . 'href="index.php?view=post&slug=' . e($r['slug']) . '&lang=' . e($lang)
                . '">' . e($t('view_site')) . '</a>'
                . '<form method="post" data-confirm="' . e($t('confirm_delete')) . '">'
                . csrf_field()
                . '<input type="hidden" name="action" value="delete_post">'
                . '<input type="hidden" name="id" value="' . (int)$r['id'] . '">'
                . '<button class="cnt-btn cnt-btn-sm cnt-btn-danger" type="submit">'
                . e($t('delete')) . '</button></form></div></td></tr>';
        }
        echo '</tbody></table></div></div>';
    }
}
/* ============================ COMMENTS ============================ */
if ($tab === 'comments') {
    $filter = in_array($_GET['filter'] ?? '', ['pending', 'approved', 'spam', 'rejected', 'all'], true)
        ? (string)$_GET['filter'] : 'pending';
    $rows = cnt_table('mv_cnt_comments') ? cnt_query(
        'SELECT c.*, p.slug AS post_slug, p.title_ku, p.title_ar, p.title_en'
        . ' FROM mv_cnt_comments c JOIN mv_cnt_posts p ON p.id = c.post_id'
        . ' WHERE c.deleted_at IS NULL'
        . ($filter !== 'all' ? ' AND c.status = ?' : '')
        . ' ORDER BY c.created_at DESC LIMIT 200',
        $filter !== 'all' ? [$filter] : []
    ) : [];
    echo '<div class="cnt-panel"><h2>' . e($t('moderation')) . '</h2>'
        . '<div class="cnt-chips" style="margin-bottom:16px">';
    foreach (['pending', 'approved', 'spam', 'rejected', 'all'] as $f) {
        echo '<a class="cnt-chip' . ($filter === $f ? ' on' : '')
            . '" href="admin.php?tab=comments&filter=' . $f . '">'
            . e($f === 'all' ? $t('all') : $t($f)) . '</a>';
    }
    echo '</div>';
    if ($rows === []) {
        echo '<p class="cnt-empty">' . e($t('no_comments')) . '</p>';
    }
    foreach ($rows as $c) {
        echo '<div class="cnt-comment"><div class="cnt-comment-head">'
            . '<span class="cnt-avatar">' . e(mb_substr((string)$c['author_name'], 0, 1, 'UTF-8') ?: '◉')
            . '</span><strong>' . e($c['author_name']) . '</strong>'
            . '<span class="cnt-excerpt">' . e($c['author_email']) . '</span>'
            . '<time>' . e(substr((string)$c['created_at'], 0, 16)) . '</time>'
            . '<span class="cnt-badge">' . e($t((string)$c['status'])) . '</span>'
            . '<span class="cnt-badge ' . ((int)$c['spam_score'] >= 60 ? 'cnt-badge-red'
                : ((int)$c['spam_score'] >= 35 ? 'cnt-badge-amber' : 'cnt-badge-green'))
            . '">' . e($t('spam_score')) . ' ' . (int)$c['spam_score'] . '</span></div>'
            . '<p>' . cnt_render_comment((string)$c['body']) . '</p>'
            . '<p class="cnt-excerpt">' . e($t('posts')) . ': <a href="index.php?view=post&slug='
            . e($c['post_slug']) . '&lang=' . e($lang) . '">'
            . e(cnt_field($c, 'title', $lang)) . '</a></p>'
            . '<div class="cnt-actions">';
        foreach (['approved' => 'approve', 'rejected' => 'reject',
                  'spam' => 'mark_spam', 'pending' => 'pending'] as $st => $label) {
            if ($st === $c['status']) {
                continue;
            }
            echo '<form method="post">' . csrf_field()
                . '<input type="hidden" name="action" value="comment_status">'
                . '<input type="hidden" name="id" value="' . (int)$c['id'] . '">'
                . '<input type="hidden" name="status" value="' . $st . '">'
                . '<input type="hidden" name="filter" value="' . e($filter) . '">'
                . '<button class="cnt-btn cnt-btn-sm cnt-btn-ghost" type="submit">'
                . e($t($label)) . '</button></form>';
        }
        echo '<form method="post" data-confirm="' . e($t('confirm_delete')) . '">'
            . csrf_field()
            . '<input type="hidden" name="action" value="delete_comment">'
            . '<input type="hidden" name="id" value="' . (int)$c['id'] . '">'
            . '<button class="cnt-btn cnt-btn-sm cnt-btn-danger" type="submit">'
            . e($t('delete')) . '</button></form></div></div>';
    }
    echo '</div>';
}
/* ============================ GENERIC TABS ============================ */
if (in_array($tab, ['categories', 'tags', 'landing', 'popups', 'banners',
                    'social', 'redirects'], true)) {
    adm_entity_screen($t, $tab, $lang);
}
/* ============================ A/B TESTS ============================ */
if ($tab === 'ab') {
    adm_entity_screen($t, 'ab', $lang);
    $testId = (int)($_GET['edit'] ?? 0);
    if ($testId > 0 && cnt_table('mv_cnt_ab_tests')) {
        $test = cnt_query_one('SELECT * FROM mv_cnt_ab_tests WHERE id = ?', [$testId]);
        $variants = cnt_query(
            'SELECT * FROM mv_cnt_ab_variants WHERE test_id = ? ORDER BY id', [$testId]);
        if ($test !== null) {
            echo '<div class="cnt-panel"><h2>' . e($t('variants')) . ' — '
                . e($test['name']) . ' <span class="cnt-mono cnt-excerpt">'
                . e($test['test_key']) . '</span></h2>'
                . '<p class="cnt-excerpt">index.php?view=ab&amp;test='
                . e($test['test_key']) . '</p>'
                . '<div style="overflow-x:auto"><table class="cnt-table"><thead><tr>'
                . '<th>' . e($t('variant')) . '</th><th>' . e($t('weight')) . '</th>'
                . '<th>' . e($t('visitors')) . '</th><th>' . e($t('conversions')) . '</th>'
                . '<th>' . e($t('rate')) . '</th><th></th>'
                . '<th>' . e($t('actions')) . '</th></tr></thead><tbody>';
            $maxRate = 0.0;
            foreach ($variants as $v) {
                $maxRate = max($maxRate, cnt_ab_rate((int)$v['conversions'], (int)$v['visitors']));
            }
            foreach ($variants as $v) {
                $rate = cnt_ab_rate((int)$v['conversions'], (int)$v['visitors']);
                echo '<tr><td><strong>' . e($v['name']) . '</strong></td>'
                    . '<td>' . (int)$v['weight'] . '</td>'
                    . '<td>' . (int)$v['visitors'] . '</td>'
                    . '<td>' . (int)$v['conversions'] . '</td>'
                    . '<td>' . e((string)$rate) . '%</td>'
                    . '<td><div class="cnt-bar"><i style="width:'
                    . ($maxRate > 0 ? round($rate / $maxRate * 100) : 0)
                    . '%"></i></div></td>'
                    . '<td><div class="cnt-actions">'
                    . '<form method="post">' . csrf_field()
                    . '<input type="hidden" name="action" value="reset_variant">'
                    . '<input type="hidden" name="test_id" value="' . $testId . '">'
                    . '<input type="hidden" name="variant_id" value="' . (int)$v['id'] . '">'
                    . '<button class="cnt-btn cnt-btn-sm cnt-btn-ghost" type="submit">Reset</button></form>'
                    . '<form method="post" data-confirm="' . e($t('confirm_delete')) . '">'
                    . csrf_field()
                    . '<input type="hidden" name="action" value="delete_variant">'
                    . '<input type="hidden" name="test_id" value="' . $testId . '">'
                    . '<input type="hidden" name="variant_id" value="' . (int)$v['id'] . '">'
                    . '<button class="cnt-btn cnt-btn-sm cnt-btn-danger" type="submit">'
                    . e($t('delete')) . '</button></form></div></td></tr>';
            }
            echo '</tbody></table></div>';
            // Significance: control (first) vs each challenger.
            if (count($variants) >= 2) {
                $a = $variants[0];
                foreach (array_slice($variants, 1) as $b) {
                    $sig = cnt_ab_significance((int)$a['conversions'], (int)$a['visitors'],
                        (int)$b['conversions'], (int)$b['visitors']);
                    $uplift = cnt_ab_uplift((int)$a['conversions'], (int)$a['visitors'],
                        (int)$b['conversions'], (int)$b['visitors']);
                    echo '<p><strong>' . e($b['name']) . '</strong> vs '
                        . e($a['name']) . ': ' . e($t('uplift')) . ' '
                        . ($uplift === null ? '—' : e((string)$uplift) . '%')
                        . ' · ' . e($t('confidence')) . ' ' . e((string)$sig['confidence'])
                        . '% · <span class="cnt-badge '
                        . ($sig['significant'] ? 'cnt-badge-green' : 'cnt-badge-amber')
                        . '">' . e($sig['significant'] ? $t('significant')
                            : $t('not_significant')) . '</span>';
                    if ($sig['winner'] !== null) {
                        echo ' · ' . e($t('winner')) . ': <strong>'
                            . e($sig['winner'] === 'b' ? $b['name'] : $a['name'])
                            . '</strong>';
                    }
                    $base = max(0.1, $sig['rate_a']);
                    echo '<br><span class="cnt-excerpt">' . e($t('sample_needed'))
                        . ' (10%): ' . cnt_ab_sample_needed($base, 10) . '</span></p>';
                }
            }
            echo '</div>';
            // Add / edit variant form (edit via ?variant=id).
            $editVariant = (int)($_GET['variant'] ?? 0);
            $vv = null;
            foreach ($variants as $v) {
                if ((int)$v['id'] === $editVariant) {
                    $vv = $v;
                }
            }
            echo '<div class="cnt-panel"><h2>' . e($t('add_variant')) . '</h2>'
                . '<form method="post">' . csrf_field()
                . '<input type="hidden" name="action" value="save_variant">'
                . '<input type="hidden" name="test_id" value="' . $testId . '">'
                . '<input type="hidden" name="variant_id" value="'
                . (int)($vv['id'] ?? 0) . '"><div class="cnt-form-2">'
                . adm_input($t, ['name', 'text', 'name'], $vv['name'] ?? '')
                . adm_input($t, ['weight', 'number', 'weight'], $vv['weight'] ?? 50)
                . adm_input($t, ['content_ku', 'textarea', 'variant_content'], $vv['content_ku'] ?? '')
                . adm_input($t, ['content_ar', 'textarea', 'variant_content'], $vv['content_ar'] ?? '')
                . adm_input($t, ['content_en', 'textarea', 'variant_content'], $vv['content_en'] ?? '')
                . adm_input($t, ['cta_label_ku', 'text', 'cta_label'], $vv['cta_label_ku'] ?? '')
                . adm_input($t, ['cta_label_ar', 'text', 'cta_label'], $vv['cta_label_ar'] ?? '')
                . adm_input($t, ['cta_label_en', 'text', 'cta_label'], $vv['cta_label_en'] ?? '')
                . adm_input($t, ['cta_url', 'url', 'cta_url'], $vv['cta_url'] ?? '')
                . '</div><button class="cnt-btn" type="submit">' . e($t('save'))
                . '</button></form>';
            if ($variants !== []) {
                echo '<p class="cnt-excerpt">';
                foreach ($variants as $v) {
                    echo '<a href="admin.php?tab=ab&edit=' . $testId . '&variant='
                        . (int)$v['id'] . '">' . e($t('edit')) . ' ' . e($v['name'])
                        . '</a> · ';
                }
                echo '</p>';
            }
            echo '</div>';
        }
    }
}
/* ============================ SEO ANALYZER ============================ */
if ($tab === 'seo') {
    $loadId = (int)($_GET['post'] ?? 0);
    $loaded = $loadId > 0 && cnt_table('mv_cnt_posts')
        ? cnt_query_one('SELECT * FROM mv_cnt_posts WHERE id = ?', [$loadId])
        : null;
    $in = [
        'title' => (string)($_POST['seo_title'] ?? ($loaded
            ? (($loaded['seo_title'] ?? '') ?: cnt_field($loaded, 'title', $lang)) : '')),
        'meta' => (string)($_POST['seo_meta'] ?? ($loaded
            ? (($loaded['seo_meta'] ?? '') ?: cnt_field($loaded, 'excerpt', $lang)) : '')),
        'keywords' => (string)($_POST['seo_keywords'] ?? ($loaded['seo_keywords'] ?? '')),
        'body' => (string)($_POST['seo_body'] ?? ($loaded
            ? cnt_field($loaded, 'body', $lang) : '')),
        'slug' => (string)($_POST['seo_slug'] ?? ($loaded['slug'] ?? '')),
        'image' => (string)($_POST['seo_image'] ?? ($loaded
            ? (($loaded['og_image'] ?? '') ?: ($loaded['cover_image'] ?? '')) : '')),
    ];
    echo '<div class="cnt-panel"><h2>' . e($t('seo_tool')) . '</h2>';
    $postOptions = cnt_table('mv_cnt_posts') ? cnt_query(
        'SELECT id, title_ku, title_ar, title_en FROM mv_cnt_posts'
        . ' WHERE deleted_at IS NULL ORDER BY created_at DESC LIMIT 100') : [];
    if ($postOptions !== []) {
        echo '<form method="get" class="cnt-search" style="margin-bottom:18px">'
            . '<input type="hidden" name="tab" value="seo">'
            . '<select class="cnt-select" name="post" style="max-width:420px">';
        foreach ($postOptions as $po) {
            echo '<option value="' . (int)$po['id'] . '"'
                . ($loadId === (int)$po['id'] ? ' selected' : '') . '>'
                . e(cnt_field($po, 'title', $lang)) . '</option>';
        }
        echo '</select><button class="cnt-btn cnt-btn-sm" type="submit">'
            . e($t('edit')) . '</button></form>';
    }
    echo '<form method="post">' . csrf_field()
        . '<input type="hidden" name="action" value="seo_analyze">'
        . adm_input($t, ['seo_title', 'text', 'seo_title'], $in['title'])
        . adm_input($t, ['seo_meta', 'textarea', 'seo_meta'], $in['meta'])
        . '<div class="cnt-form-2">'
        . adm_input($t, ['seo_keywords', 'text', 'seo_keywords'], $in['keywords'])
        . adm_input($t, ['seo_slug', 'text', 'slug'], $in['slug'])
        . adm_input($t, ['seo_image', 'url', 'cover_image'], $in['image'])
        . '</div>'
        . adm_input($t, ['seo_body', 'textarea', 'body'], $in['body'])
        . '<button class="cnt-btn" type="submit">' . e($t('seo_analyze'))
        . '</button></form></div>';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || $loaded !== null) {
        adm_seo_panel($t, cnt_seo_score($in));
        if (trim($in['meta']) === '' && trim($in['body']) !== '') {
            echo '<div class="cnt-panel"><h2>' . e($t('seo_meta')) . '</h2><p>'
                . e(cnt_meta_suggest($in['body'])) . '</p></div>';
        }
    }
}
/* ============================ CALENDAR ============================ */
if ($tab === 'calendar') {
    $year = max(2000, min(2100, (int)($_GET['y'] ?? date('Y'))));
    $month = max(1, min(12, (int)($_GET['m'] ?? date('n'))));
    $nav = cnt_calendar_nav($year, $month);
    $grid = cnt_calendar_grid($year, $month);
    $items = cnt_calendar_month($year, $month);
    $dayNames = $lang === 'en'
        ? ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']
        : ($lang === 'ar'
            ? ['الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت', 'الأحد']
            : ['دووشەممە', 'سێشەممە', 'چوارشەممە', 'پێنجشەممە', 'هەینی', 'شەممە', 'یەکشەممە']);
    echo '<div class="cnt-panel"><h2>' . e($t('calendar')) . ' — '
        . e($nav['label']) . '</h2>'
        . '<p><a class="cnt-btn cnt-btn-sm cnt-btn-ghost" href="admin.php?tab=calendar&y='
        . $nav['prev'][0] . '&m=' . $nav['prev'][1] . '">' . e($t('prev_month'))
        . '</a> <a class="cnt-btn cnt-btn-sm cnt-btn-ghost" href="admin.php?tab=calendar">'
        . e($t('today')) . '</a> '
        . '<a class="cnt-btn cnt-btn-sm cnt-btn-ghost" href="admin.php?tab=calendar&y='
        . $nav['next'][0] . '&m=' . $nav['next'][1] . '">' . e($t('next_month'))
        . '</a></p>'
        . '<div style="overflow-x:auto"><table class="cnt-calendar"><thead><tr>';
    foreach ($dayNames as $d) {
        echo '<th>' . e($d) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($grid as $week) {
        echo '<tr>';
        foreach ($week as $cell) {
            echo '<td class="' . ($cell['in_month'] ? '' : 'out')
                . ($cell['is_today'] ? ' today' : '') . '">'
                . '<div class="cnt-cal-day">' . (int)$cell['day'] . '</div>';
            foreach ($items[$cell['date']] ?? [] as $item) {
                $label = cnt_field($item, 'title', $lang);
                if ($item['kind'] === 'post') {
                    echo '<a class="cnt-cal-item" href="admin.php?tab=posts&edit='
                        . (int)$item['id'] . '" title="' . e($t((string)$item['status']))
                        . '">' . e($label) . '</a>';
                } else {
                    echo '<span class="cnt-cal-item event" title="'
                        . e(cnt_field($item, 'note', $lang)) . '">'
                        . e($label) . '</span>';
                }
            }
            echo '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div></div>';
    // Add calendar event + list this month's events with delete.
    echo '<div class="cnt-panel"><h2>' . e($t('calendar_event')) . '</h2>'
        . '<form method="post">' . csrf_field()
        . '<input type="hidden" name="action" value="save_calendar">'
        . '<div class="cnt-form-2">'
        . adm_input($t, ['title_ku', 'text', 'title'], '')
        . adm_input($t, ['title_ar', 'text', 'title'], '')
        . adm_input($t, ['title_en', 'text', 'title'], '')
        . adm_input($t, ['event_date', 'date', 'event_date'], date('Y-m-d'))
        . adm_input($t, ['note_ku', 'textarea', 'note'], '')
        . adm_input($t, ['note_ar', 'textarea', 'note'], '')
        . adm_input($t, ['note_en', 'textarea', 'note'], '')
        . adm_input($t, ['color', 'color', 'color'], '#e8102e')
        . '</div>'
        . adm_input($t, ['is_done', 'checkbox', 'finished'], 0)
        . '<button class="cnt-btn" type="submit">' . e($t('add'))
        . '</button></form>';
    $events = cnt_table('mv_cnt_calendar') ? cnt_query(
        'SELECT * FROM mv_cnt_calendar WHERE deleted_at IS NULL'
        . ' AND event_date BETWEEN ? AND ? ORDER BY event_date',
        [sprintf('%04d-%02d-01', $year, $month),
         date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $month)))]) : [];
    if ($events !== []) {
        echo '<table class="cnt-table" style="margin-top:20px"><thead><tr>'
            . '<th>' . e($t('event_date')) . '</th><th>' . e($t('title')) . '</th>'
            . '<th>' . e($t('note')) . '</th><th>' . e($t('actions'))
            . '</th></tr></thead><tbody>';
        foreach ($events as $ev) {
            echo '<tr><td>' . e($ev['event_date']) . '</td><td>'
                . e(cnt_field($ev, 'title', $lang)) . '</td><td>'
                . e(cnt_field($ev, 'note', $lang)) . '</td>'
                . '<td><form method="post" data-confirm="' . e($t('confirm_delete'))
                . '">' . csrf_field()
                . '<input type="hidden" name="action" value="delete_calendar">'
                . '<input type="hidden" name="id" value="' . (int)$ev['id'] . '">'
                . '<button class="cnt-btn cnt-btn-sm cnt-btn-danger" type="submit">'
                . e($t('delete')) . '</button></form></td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div>';
}
echo '</section></div></main>'
    . '<footer class="cnt-footer">◉ Mechavision — ' . e($t('admin_title'))
    . '</footer><script src="module.js" defer></script></body></html>';
