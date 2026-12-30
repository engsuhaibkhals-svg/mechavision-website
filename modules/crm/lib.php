<?php
/**
 * Mechavision CRM — pure logic + DB helpers.
 *
 * Pure functions (scoring, pipeline math, funnel, quotation totals,
 * segment rules, campaign rates, follow-up buckets) take plain arrays
 * and never touch the database, so tests.php can assert them in CLI.
 * DB helpers use db() + prepared statements only and check
 * table_exists() first, so pages degrade gracefully before schema.sql
 * is imported. No passwords are handled anywhere in this module.
 */
declare(strict_types=1);

/* ------------------------------------------------------------------ */
/* Vocabularies                                                        */
/* ------------------------------------------------------------------ */

/** Pipeline stages in order, with default win probability (%). */
function crm_stages(): array
{
    return [
        'new'         => ['prob' => 10, 'color' => '#9a9da8', 'open' => true],
        'contacted'   => ['prob' => 25, 'color' => '#c9ccd4', 'open' => true],
        'qualified'   => ['prob' => 45, 'color' => '#ffb02e', 'open' => true],
        'proposal'    => ['prob' => 65, 'color' => '#ff2b47', 'open' => true],
        'negotiation' => ['prob' => 85, 'color' => '#e8102e', 'open' => true],
        'won'         => ['prob' => 100, 'color' => '#3ddc84', 'open' => false],
        'lost'        => ['prob' => 0,   'color' => '#55565f', 'open' => false],
    ];
}

function crm_stage_keys(): array
{
    return array_keys(crm_stages());
}

function crm_is_stage(string $stage): bool
{
    return isset(crm_stages()[$stage]);
}

function crm_stage_probability(string $stage): int
{
    return crm_stages()[$stage]['prob'] ?? 0;
}

function crm_stage_is_open(string $stage): bool
{
    return crm_stages()[$stage]['open'] ?? false;
}

/** Next open stage after $stage, or null at the end of the open pipeline. */
function crm_next_stage(string $stage): ?string
{
    $open = array_values(array_filter(crm_stage_keys(), 'crm_stage_is_open'));
    $i = array_search($stage, $open, true);
    if ($i === false || $i === count($open) - 1) {
        return null;
    }
    return $open[$i + 1];
}

function crm_project_types(): array
{
    return ['vision', 'robotics', 'automation', 'software', 'course', 'other'];
}

function crm_sources(): array
{
    return ['website', 'referral', 'social', 'event', 'walkin', 'other'];
}

function crm_timelines(): array
{
    return ['now', 'month', 'quarter', 'later'];
}

function crm_activity_types(): array
{
    return ['note', 'call', 'meeting', 'email', 'task', 'quote', 'stage', 'system'];
}

function crm_quote_statuses(): array
{
    return ['draft', 'sent', 'accepted', 'rejected', 'expired'];
}

function crm_campaign_statuses(): array
{
    return ['draft', 'queued', 'sending', 'sent', 'paused'];
}

function crm_currencies(): array
{
    return ['USD', 'IQD', 'EUR'];
}

/* ------------------------------------------------------------------ */
/* Normalisation & validation (pure)                                   */
/* ------------------------------------------------------------------ */

function crm_normalize_email(string $email): string
{
    return strtolower(trim($email));
}

function crm_valid_email(string $email): bool
{
    $email = crm_normalize_email($email);
    return $email !== '' && strlen($email) <= 190
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/** Keep digits and a leading +, drop spaces/dashes/brackets. */
function crm_normalize_phone(string $phone): string
{
    $phone = trim($phone);
    $plus = str_starts_with($phone, '+') ? '+' : '';
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    // Iraqi local 07xx… -> +9647xx… so WhatsApp links work.
    if ($plus === '' && str_starts_with($digits, '07') && strlen($digits) === 11) {
        return '+964' . substr($digits, 1);
    }
    return $plus . $digits;
}

function crm_valid_phone(string $phone): bool
{
    if (trim($phone) === '') {
        return true; // phone is optional on the public form
    }
    $n = crm_normalize_phone($phone);
    $digits = preg_replace('/\D+/', '', $n) ?? '';
    return strlen($digits) >= 7 && strlen($digits) <= 15;
}

function crm_whatsapp_link(string $phone, string $text = ''): string
{
    $digits = preg_replace('/\D+/', '', crm_normalize_phone($phone)) ?? '';
    if ($digits === '') {
        return '';
    }
    $url = 'https://wa.me/' . $digits;
    return $text === '' ? $url : $url . '?text=' . rawurlencode($text);
}

/** "Vision, VIP , vision" -> ['vision','vip'] */
function crm_parse_tags(string $raw): array
{
    $out = [];
    foreach (preg_split('/[,;|]+/u', $raw) ?: [] as $part) {
        $tag = strtolower(trim($part));
        $tag = preg_replace('/\s+/u', '-', $tag) ?? $tag;
        if ($tag !== '' && !in_array($tag, $out, true)) {
            $out[] = mb_substr($tag, 0, 60);
        }
    }
    return $out;
}

function crm_clamp(float $v, float $min, float $max): float
{
    return max($min, min($max, $v));
}

function crm_money(float $amount, string $currency = 'USD'): string
{
    $symbol = ['USD' => '$', 'EUR' => '€', 'IQD' => 'د.ع '][$currency] ?? ($currency . ' ');
    $decimals = $currency === 'IQD' ? 0 : 2;
    return $symbol . number_format($amount, $decimals);
}

function crm_quote_number(int $id, ?int $year = null): string
{
    return sprintf('MV-Q-%d-%04d', $year ?? (int)date('Y'), $id);
}

/**
 * Validate a public lead payload. Returns [cleanArray, errorKeys[]].
 * Unknown enum values fall back to safe defaults instead of failing.
 */
function crm_validate_lead(array $in): array
{
    $clean = [
        'name'         => mb_substr(trim((string)($in['name'] ?? '')), 0, 120),
        'email'        => crm_normalize_email((string)($in['email'] ?? '')),
        'phone'        => crm_normalize_phone((string)($in['phone'] ?? '')),
        'company'      => mb_substr(trim((string)($in['company'] ?? '')), 0, 160),
        'city'         => mb_substr(trim((string)($in['city'] ?? '')), 0, 80),
        'project_type' => in_array($in['project_type'] ?? '', crm_project_types(), true)
            ? (string)$in['project_type'] : 'other',
        'budget'       => max(0.0, (float)($in['budget'] ?? 0)),
        'timeline'     => in_array($in['timeline'] ?? '', crm_timelines(), true)
            ? (string)$in['timeline'] : 'later',
        'employees'    => max(0, min(100000, (int)($in['employees'] ?? 0))),
        'message'      => mb_substr(trim((string)($in['message'] ?? '')), 0, 4000),
        'source'       => in_array($in['source'] ?? '', crm_sources(), true)
            ? (string)$in['source'] : 'website',
        'lang'         => in_array($in['lang'] ?? '', ['ku', 'ar', 'en'], true)
            ? (string)$in['lang'] : 'ku',
        'consent'      => !empty($in['consent']) ? 1 : 0,
    ];
    $errors = [];
    if ($clean['name'] === '') {
        $errors[] = 'name';
    }
    if (!crm_valid_email($clean['email'])) {
        $errors[] = 'email';
    }
    if (!crm_valid_phone((string)($in['phone'] ?? ''))) {
        $errors[] = 'phone';
    }
    if ($clean['consent'] !== 1) {
        $errors[] = 'consent';
    }
    return [$clean, $errors];
}

/* ------------------------------------------------------------------ */
/* Lead scoring (pure, explainable)                                    */
/* ------------------------------------------------------------------ */

/**
 * Score a lead 0–100 with a per-signal breakdown so the admin can see
 * *why*. Signals: budget, timeline, company, phone, message depth,
 * team size, project type, source quality, returning contact.
 */
function crm_score_breakdown(array $lead): array
{
    $b = [];
    $budget = (float)($lead['budget'] ?? 0);
    $b['budget'] = match (true) {
        $budget >= 20000 => 30,
        $budget >= 10000 => 26,
        $budget >= 5000  => 21,
        $budget >= 2000  => 15,
        $budget >= 500   => 9,
        $budget > 0      => 4,
        default          => 0,
    };
    $b['timeline'] = ['now' => 20, 'month' => 15, 'quarter' => 8, 'later' => 2]
        [$lead['timeline'] ?? 'later'] ?? 2;
    $b['company'] = trim((string)($lead['company'] ?? '')) !== '' ? 10 : 0;
    $b['phone'] = trim((string)($lead['phone'] ?? '')) !== '' ? 8 : 0;
    $len = mb_strlen(trim((string)($lead['message'] ?? '')));
    $b['message'] = match (true) {
        $len >= 400 => 12,
        $len >= 150 => 9,
        $len >= 50  => 5,
        $len > 0    => 2,
        default     => 0,
    };
    $emp = (int)($lead['employees'] ?? 0);
    $b['team'] = match (true) {
        $emp >= 100 => 8,
        $emp >= 25  => 6,
        $emp >= 5   => 4,
        $emp > 0    => 2,
        default     => 0,
    };
    $b['type'] = ['vision' => 6, 'robotics' => 6, 'automation' => 5,
                  'software' => 4, 'course' => 2, 'other' => 1]
        [$lead['project_type'] ?? 'other'] ?? 1;
    $b['source'] = ['referral' => 6, 'event' => 5, 'walkin' => 5,
                    'website' => 3, 'social' => 2, 'other' => 1]
        [$lead['source'] ?? 'website'] ?? 1;
    $b['returning'] = !empty($lead['returning']) ? 5 : 0;
    return $b;
}

function crm_score_lead(array $lead): int
{
    return (int)crm_clamp(array_sum(crm_score_breakdown($lead)), 0, 100);
}

/** hot >= 70, warm >= 40, else cold. */
function crm_score_grade(int $score): string
{
    return $score >= 70 ? 'hot' : ($score >= 40 ? 'warm' : 'cold');
}

/** Suggested first-response window in working hours, by grade. */
function crm_response_hours(int $score): int
{
    return ['hot' => 8, 'warm' => 16, 'cold' => 40][crm_score_grade($score)];
}

/** Suggested follow-up date (Y-m-d) from a base timestamp, by grade. */
function crm_suggest_follow_up(int $score, ?int $from = null): string
{
    $days = ['hot' => 1, 'warm' => 3, 'cold' => 7][crm_score_grade($score)];
    return date('Y-m-d', ($from ?? time()) + $days * 86400);
}

/**
 * Decay: an untouched lead cools. −2 points per full week since last
 * activity, floored at 0; won/lost leads keep their score.
 */
function crm_decayed_score(int $score, ?string $lastActivity, string $stage = 'new', ?int $now = null): int
{
    if (!crm_stage_is_open($stage) || $lastActivity === null || $lastActivity === '') {
        return $score;
    }
    $ts = strtotime($lastActivity);
    if ($ts === false) {
        return $score;
    }
    $weeks = intdiv(max(0, ($now ?? time()) - $ts), 7 * 86400);
    return max(0, $score - 2 * $weeks);
}

/* ------------------------------------------------------------------ */
/* Pipeline & funnel math (pure)                                       */
/* ------------------------------------------------------------------ */

/**
 * Aggregate deals (each: stage, value, probability?) into per-stage
 * count / value / weighted value plus pipeline totals. A deal's own
 * probability wins over the stage default when present.
 */
function crm_pipeline_math(array $deals): array
{
    $stages = [];
    foreach (crm_stage_keys() as $s) {
        $stages[$s] = ['count' => 0, 'value' => 0.0, 'weighted' => 0.0];
    }
    $openValue = $weighted = $wonValue = $lostValue = 0.0;
    $won = $lost = $open = 0;
    foreach ($deals as $d) {
        $stage = crm_is_stage((string)($d['stage'] ?? '')) ? (string)$d['stage'] : 'new';
        $value = max(0.0, (float)($d['value'] ?? 0));
        $prob = isset($d['probability']) && $d['probability'] !== null && $d['probability'] !== ''
            ? crm_clamp((float)$d['probability'], 0, 100)
            : (float)crm_stage_probability($stage);
        $stages[$stage]['count']++;
        $stages[$stage]['value'] += $value;
        $stages[$stage]['weighted'] += $value * $prob / 100;
        if ($stage === 'won') {
            $won++; $wonValue += $value;
        } elseif ($stage === 'lost') {
            $lost++; $lostValue += $value;
        } else {
            $open++; $openValue += $value; $weighted += $value * $prob / 100;
        }
    }
    $closed = $won + $lost;
    return [
        'stages'       => $stages,
        'open_count'   => $open,
        'open_value'   => round($openValue, 2),
        'weighted'     => round($weighted, 2),
        'won_count'    => $won,
        'won_value'    => round($wonValue, 2),
        'lost_count'   => $lost,
        'lost_value'   => round($lostValue, 2),
        'win_rate'     => $closed > 0 ? round($won / $closed * 100, 1) : 0.0,
        'avg_deal'     => ($open + $closed) > 0
            ? round(($openValue + $wonValue + $lostValue) / ($open + $closed), 2) : 0.0,
        'avg_won'      => $won > 0 ? round($wonValue / $won, 2) : 0.0,
        'forecast'     => round($weighted + $wonValue, 2),
    ];
}

/**
 * Funnel from stage counts. Input may be counts per *current* stage;
 * "reached" a stage = currently there or beyond it (lost excluded
 * from beyond, counted separately). Returns rows with reached,
 * step conversion % and overall conversion % from the first stage.
 */
function crm_funnel(array $countsByStage): array
{
    $order = ['new', 'contacted', 'qualified', 'proposal', 'negotiation', 'won'];
    $reached = [];
    $running = 0;
    foreach (array_reverse($order) as $s) {
        $running += max(0, (int)($countsByStage[$s] ?? 0));
        $reached[$s] = $running;
    }
    $top = max(1, $reached['new']);
    $rows = [];
    $prev = null;
    foreach ($order as $s) {
        $rows[] = [
            'stage'   => $s,
            'reached' => $reached[$s],
            'current' => max(0, (int)($countsByStage[$s] ?? 0)),
            'step'    => $prev === null ? 100.0
                : ($prev > 0 ? round($reached[$s] / $prev * 100, 1) : 0.0),
            'overall' => round($reached[$s] / $top * 100, 1),
            'drop'    => $prev === null ? 0 : max(0, $prev - $reached[$s]),
        ];
        $prev = $reached[$s];
    }
    return [
        'rows'       => $rows,
        'lost'       => max(0, (int)($countsByStage['lost'] ?? 0)),
        'overall'    => $rows[count($rows) - 1]['overall'],
        'weakest'    => crm_weakest_step($rows),
    ];
}

/** Stage with the lowest step conversion (excluding the first row). */
function crm_weakest_step(array $funnelRows): ?string
{
    $weak = null;
    $min = 101.0;
    foreach (array_slice($funnelRows, 1) as $r) {
        if ($r['step'] < $min) {
            $min = $r['step'];
            $weak = $r['stage'];
        }
    }
    return $weak;
}

/** Group rows by a key: count, value sum, won count, win rate. */
function crm_group_stats(array $rows, string $key): array
{
    $out = [];
    foreach ($rows as $r) {
        $k = (string)($r[$key] ?? '');
        $k = $k === '' ? '—' : $k;
        $out[$k] ??= ['key' => $k, 'count' => 0, 'value' => 0.0, 'won' => 0, 'lost' => 0];
        $out[$k]['count']++;
        $out[$k]['value'] += max(0.0, (float)($r['value'] ?? $r['budget'] ?? 0));
        if (($r['stage'] ?? '') === 'won') {
            $out[$k]['won']++;
        }
        if (($r['stage'] ?? '') === 'lost') {
            $out[$k]['lost']++;
        }
    }
    foreach ($out as &$g) {
        $closed = $g['won'] + $g['lost'];
        $g['value'] = round($g['value'], 2);
        $g['win_rate'] = $closed > 0 ? round($g['won'] / $closed * 100, 1) : 0.0;
        $g['share'] = 0.0;
    }
    unset($g);
    $total = array_sum(array_column($out, 'count'));
    if ($total > 0) {
        foreach ($out as &$g) {
            $g['share'] = round($g['count'] / $total * 100, 1);
        }
        unset($g);
    }
    uasort($out, static fn($a, $b) => $b['count'] <=> $a['count']);
    return array_values($out);
}

function crm_source_stats(array $leads): array
{
    return crm_group_stats($leads, 'source');
}

function crm_owner_stats(array $deals): array
{
    return crm_group_stats($deals, 'owner');
}

function crm_score_distribution(array $leads): array
{
    $d = ['hot' => 0, 'warm' => 0, 'cold' => 0, 'avg' => 0.0];
    $sum = 0;
    foreach ($leads as $l) {
        $s = (int)($l['score'] ?? 0);
        $d[crm_score_grade($s)]++;
        $sum += $s;
    }
    $d['avg'] = $leads ? round($sum / count($leads), 1) : 0.0;
    return $d;
}

/** Average days from created_at to closed_at for closed deals. */
function crm_avg_cycle_days(array $deals): float
{
    $days = [];
    foreach ($deals as $d) {
        if (!in_array($d['stage'] ?? '', ['won', 'lost'], true)) {
            continue;
        }
        $a = strtotime((string)($d['created_at'] ?? ''));
        $b = strtotime((string)($d['closed_at'] ?? ''));
        if ($a !== false && $b !== false && $b >= $a) {
            $days[] = ($b - $a) / 86400;
        }
    }
    return $days ? round(array_sum($days) / count($days), 1) : 0.0;
}

/* ------------------------------------------------------------------ */
/* Quotations (pure)                                                   */
/* ------------------------------------------------------------------ */

/**
 * Totals for quotation items. Each item: qty, unit_price,
 * discount_pct? (per line). Then quote-level discount % and tax %.
 * Money is rounded half-up to 2dp at each documented step.
 */
function crm_quotation_totals(array $items, float $discountPct = 0, float $taxPct = 0): array
{
    $lines = [];
    $subtotal = 0.0;
    foreach ($items as $it) {
        $qty = max(0.0, (float)($it['qty'] ?? 0));
        $price = max(0.0, (float)($it['unit_price'] ?? 0));
        $lineDisc = crm_clamp((float)($it['discount_pct'] ?? 0), 0, 100);
        $gross = round($qty * $price, 2);
        $net = round($gross * (1 - $lineDisc / 100), 2);
        $lines[] = [
            'description'  => (string)($it['description'] ?? ''),
            'qty'          => $qty,
            'unit_price'   => $price,
            'discount_pct' => $lineDisc,
            'gross'        => $gross,
            'net'          => $net,
        ];
        $subtotal += $net;
    }
    $subtotal = round($subtotal, 2);
    $discountPct = crm_clamp($discountPct, 0, 100);
    $taxPct = crm_clamp($taxPct, 0, 100);
    $discount = round($subtotal * $discountPct / 100, 2);
    $taxable = round($subtotal - $discount, 2);
    $tax = round($taxable * $taxPct / 100, 2);
    return [
        'lines'        => $lines,
        'subtotal'     => $subtotal,
        'discount_pct' => $discountPct,
        'discount'     => $discount,
        'taxable'      => $taxable,
        'tax_pct'      => $taxPct,
        'tax'          => $tax,
        'total'        => round($taxable + $tax, 2),
        'item_count'   => count($lines),
        'unit_count'   => array_sum(array_column($lines, 'qty')),
    ];
}

/** Parse builder POST arrays (desc[], qty[], price[], disc[]) to items. */
function crm_items_from_post(array $post): array
{
    $items = [];
    $descs = (array)($post['item_desc'] ?? []);
    foreach ($descs as $i => $desc) {
        $desc = mb_substr(trim((string)$desc), 0, 255);
        $qty = (float)(($post['item_qty'] ?? [])[$i] ?? 0);
        $price = (float)(($post['item_price'] ?? [])[$i] ?? 0);
        if ($desc === '' && $price <= 0) {
            continue; // blank builder row
        }
        $items[] = [
            'description'  => $desc === '' ? 'Item' : $desc,
            'qty'          => max(0.0, $qty),
            'unit_price'   => max(0.0, $price),
            'discount_pct' => crm_clamp((float)(($post['item_disc'] ?? [])[$i] ?? 0), 0, 100),
        ];
    }
    return $items;
}

function crm_quote_is_expired(array $quote, ?int $now = null): bool
{
    if (in_array($quote['status'] ?? '', ['accepted', 'rejected'], true)) {
        return false;
    }
    $until = strtotime((string)($quote['valid_until'] ?? ''));
    return $until !== false && $until < ($now ?? time());
}

function crm_quote_effective_status(array $quote, ?int $now = null): string
{
    return crm_quote_is_expired($quote, $now) ? 'expired' : (string)($quote['status'] ?? 'draft');
}

/* ------------------------------------------------------------------ */
/* Segments (pure rules)                                               */
/* ------------------------------------------------------------------ */

/**
 * One rule: ['field'=>..., 'op'=>..., 'value'=>...]
 * ops: eq ne gt gte lt lte contains in has_tag not_has_tag empty not_empty
 * Fields read straight off the contact/lead array; 'tags' may be an
 * array or a comma string.
 */
function crm_rule_match(array $contact, array $rule): bool
{
    $field = (string)($rule['field'] ?? '');
    $op = (string)($rule['op'] ?? 'eq');
    $want = $rule['value'] ?? '';
    if ($op === 'has_tag' || $op === 'not_has_tag') {
        $tags = $contact['tags'] ?? [];
        if (is_string($tags)) {
            $tags = crm_parse_tags($tags);
        }
        $has = in_array(strtolower(trim((string)$want)), array_map(
            static fn($t) => strtolower((string)$t), (array)$tags
        ), true);
        return $op === 'has_tag' ? $has : !$has;
    }
    $have = $contact[$field] ?? null;
    switch ($op) {
        case 'empty':
            return $have === null || trim((string)$have) === '';
        case 'not_empty':
            return $have !== null && trim((string)$have) !== '';
        case 'contains':
            return $have !== null
                && mb_stripos((string)$have, (string)$want) !== false;
        case 'in':
            $list = is_array($want) ? $want : crm_parse_tags((string)$want);
            return in_array(strtolower((string)$have), array_map(
                static fn($v) => strtolower((string)$v), $list
            ), true);
        case 'gt':  return is_numeric($have) && (float)$have > (float)$want;
        case 'gte': return is_numeric($have) && (float)$have >= (float)$want;
        case 'lt':  return is_numeric($have) && (float)$have < (float)$want;
        case 'lte': return is_numeric($have) && (float)$have <= (float)$want;
        case 'ne':  return strtolower((string)$have) !== strtolower((string)$want);
        case 'eq':
        default:
            if (is_numeric($have) && is_numeric($want)) {
                return (float)$have === (float)$want;
            }
            return strtolower((string)$have) === strtolower((string)$want);
    }
}

/** All rules must match (AND). Empty rule set matches everyone. */
function crm_segment_match(array $contact, array $rules): bool
{
    foreach ($rules as $rule) {
        if (!crm_rule_match($contact, (array)$rule)) {
            return false;
        }
    }
    return true;
}

function crm_segment_filter(array $contacts, array $rules): array
{
    return array_values(array_filter(
        $contacts,
        static fn($c) => crm_segment_match((array)$c, $rules)
    ));
}

/** Decode rules_json from the DB; tolerant of bad JSON. */
function crm_segment_rules(?string $json): array
{
    if ($json === null || trim($json) === '') {
        return [];
    }
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) {
        return [];
    }
    return array_values(array_filter($decoded, static fn($r) =>
        is_array($r) && isset($r['field'], $r['op'])));
}

/** Build one rule from the admin segment form; null when incomplete. */
function crm_rule_from_input(string $field, string $op, string $value): ?array
{
    $fields = ['stage', 'source', 'project_type', 'lang', 'city', 'company',
               'score', 'budget', 'status', 'tags', 'email', 'owner'];
    $ops = ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'contains', 'in',
            'has_tag', 'not_has_tag', 'empty', 'not_empty'];
    if (!in_array($field, $fields, true) || !in_array($op, $ops, true)) {
        return null;
    }
    if (!in_array($op, ['empty', 'not_empty'], true) && trim($value) === '') {
        return null;
    }
    return ['field' => $field, 'op' => $op, 'value' => trim($value)];
}

/* ------------------------------------------------------------------ */
/* Campaigns & follow-ups (pure)                                       */
/* ------------------------------------------------------------------ */

function crm_campaign_stats(int $sent, int $opened, int $clicked, int $bounced, int $unsubscribed): array
{
    $delivered = max(0, $sent - $bounced);
    $pct = static fn(int $n, int $d): float => $d > 0 ? round($n / $d * 100, 1) : 0.0;
    return [
        'sent'        => $sent,
        'delivered'   => $delivered,
        'opened'      => $opened,
        'clicked'     => $clicked,
        'bounced'     => $bounced,
        'unsubscribed' => $unsubscribed,
        'open_rate'   => $pct($opened, $delivered),
        'click_rate'  => $pct($clicked, $delivered),
        'click_to_open' => $pct($clicked, $opened),
        'bounce_rate' => $pct($bounced, $sent),
        'unsub_rate'  => $pct($unsubscribed, $delivered),
    ];
}

/** overdue | today | tomorrow | week | later | none */
function crm_followup_bucket(?string $due, ?int $now = null): string
{
    if ($due === null || trim($due) === '') {
        return 'none';
    }
    $ts = strtotime($due);
    if ($ts === false) {
        return 'none';
    }
    $today = strtotime(date('Y-m-d', $now ?? time()));
    $day = strtotime(date('Y-m-d', $ts));
    $diff = intdiv($day - $today, 86400);
    return match (true) {
        $diff < 0   => 'overdue',
        $diff === 0 => 'today',
        $diff === 1 => 'tomorrow',
        $diff <= 7  => 'week',
        default     => 'later',
    };
}

function crm_is_overdue(?string $due, string $status = 'open', ?int $now = null): bool
{
    return $status === 'open' && crm_followup_bucket($due, $now) === 'overdue';
}

/** Sort reminders/activities: overdue first, then by due date. */
function crm_sort_by_due(array $rows, ?int $now = null): array
{
    $rank = ['overdue' => 0, 'today' => 1, 'tomorrow' => 2, 'week' => 3, 'later' => 4, 'none' => 5];
    usort($rows, static function ($a, $b) use ($rank, $now) {
        $ra = $rank[crm_followup_bucket($a['due_at'] ?? $a['follow_up_at'] ?? null, $now)];
        $rb = $rank[crm_followup_bucket($b['due_at'] ?? $b['follow_up_at'] ?? null, $now)];
        if ($ra !== $rb) {
            return $ra <=> $rb;
        }
        return strcmp(
            (string)($a['due_at'] ?? $a['follow_up_at'] ?? '9999'),
            (string)($b['due_at'] ?? $b['follow_up_at'] ?? '9999')
        );
    });
    return $rows;
}

function crm_days_between(?string $a, ?string $b): ?int
{
    $ta = $a ? strtotime($a) : false;
    $tb = $b ? strtotime($b) : false;
    if ($ta === false || $tb === false) {
        return null;
    }
    return (int)floor(($tb - $ta) / 86400);
}

/** fresh <=2d, active <=14d, stale <=45d, dormant beyond. */
function crm_lead_age_bucket(?string $createdAt, ?int $now = null): string
{
    $days = crm_days_between($createdAt, date('Y-m-d H:i:s', $now ?? time()));
    if ($days === null) {
        return 'dormant';
    }
    return match (true) {
        $days <= 2  => 'fresh',
        $days <= 14 => 'active',
        $days <= 45 => 'stale',
        default     => 'dormant',
    };
}

/** Merge a timeline from activities + stage changes + quotes, newest first. */
function crm_merge_timeline(array $activities, array $quotes = [], array $deals = []): array
{
    $events = [];
    foreach ($activities as $a) {
        $events[] = [
            'at'    => (string)($a['created_at'] ?? ''),
            'type'  => (string)($a['type'] ?? 'note'),
            'title' => (string)($a['title'] ?? ''),
            'body'  => (string)($a['body'] ?? ''),
            'actor' => (string)($a['actor'] ?? ''),
        ];
    }
    foreach ($quotes as $q) {
        $events[] = [
            'at'    => (string)($q['created_at'] ?? ''),
            'type'  => 'quote',
            'title' => crm_quote_number((int)($q['id'] ?? 0)) . ' — '
                . crm_money((float)($q['total'] ?? 0), (string)($q['currency'] ?? 'USD')),
            'body'  => (string)($q['status'] ?? ''),
            'actor' => '',
        ];
    }
    foreach ($deals as $d) {
        $events[] = [
            'at'    => (string)($d['created_at'] ?? ''),
            'type'  => 'stage',
            'title' => (string)($d['title'] ?? ''),
            'body'  => (string)($d['stage'] ?? ''),
            'actor' => (string)($d['owner'] ?? ''),
        ];
    }
    usort($events, static fn($a, $b) => strcmp($b['at'], $a['at']));
    return $events;
}

/* ------------------------------------------------------------------ */
/* DB helpers (prepared only, graceful when tables are missing)        */
/* ------------------------------------------------------------------ */

function crm_tables(): array
{
    return ['mv_crm_stages', 'mv_crm_leads', 'mv_crm_deals', 'mv_crm_activities',
        'mv_crm_quotations', 'mv_crm_quotation_items', 'mv_crm_tags', 'mv_crm_lead_tags',
        'mv_crm_segments', 'mv_crm_lists', 'mv_crm_subscribers', 'mv_crm_list_members',
        'mv_crm_campaigns', 'mv_crm_campaign_sends', 'mv_crm_reminders'];
}


/** True when MySQL answers; lets pages render (with a notice) even
 *  before schema.sql is imported or while the DB is down, instead of
 *  db()'s hard failure. Credentials come from platform constants. */
function crm_db_available(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    if (!defined('DB_HOST') || !defined('DB_NAME')) {
        return $ok = false;
    }
    try {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            defined('DB_USER') ? DB_USER : '',
            defined('DB_PASS') ? DB_PASS : '',
            [PDO::ATTR_TIMEOUT => 2, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $pdo = null;
        return $ok = true;
    } catch (Throwable $ex) {
        return $ok = false;
    }
}

function crm_tables_ready(): bool
{
    if (!crm_db_available() || !function_exists('table_exists')) {
        return false;
    }
    foreach (['mv_crm_leads', 'mv_crm_deals', 'mv_crm_activities'] as $t) {
        if (!table_exists($t)) {
            return false;
        }
    }
    return true;
}

function crm_find_lead_by_email(string $email): ?array
{
    if (!crm_tables_ready()) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM mv_crm_leads WHERE email = ? ORDER BY id DESC LIMIT 1');
    $st->execute([crm_normalize_email($email)]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * Insert a lead (scored), open its first deal, log a system activity
 * and schedule the first follow-up reminder. Returns lead id or 0.
 */
function crm_create_lead(array $clean, string $owner = ''): int
{
    if (!crm_tables_ready()) {
        return 0;
    }
    $existing = crm_find_lead_by_email($clean['email']);
    $clean['returning'] = $existing !== null;
    $score = crm_score_lead($clean);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            'INSERT INTO mv_crm_leads
             (name,email,phone,company,city,project_type,budget,timeline,employees,
              message,source,lang,stage,score,owner,consent,follow_up_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        $st->execute([
            $clean['name'], $clean['email'], $clean['phone'], $clean['company'],
            $clean['city'], $clean['project_type'], $clean['budget'], $clean['timeline'],
            $clean['employees'], $clean['message'], $clean['source'], $clean['lang'],
            'new', $score, $owner, $clean['consent'], crm_suggest_follow_up($score),
        ]);
        $leadId = (int)$pdo->lastInsertId();
        if (table_exists('mv_crm_deals')) {
            $pdo->prepare(
                'INSERT INTO mv_crm_deals (lead_id,title,stage,value,probability,owner)
                 VALUES (?,?,?,?,?,?)'
            )->execute([
                $leadId,
                $clean['company'] !== '' ? $clean['company'] : $clean['name'],
                'new', $clean['budget'], crm_stage_probability('new'), $owner,
            ]);
        }
        crm_add_activity($leadId, 'system', 'Lead captured (' . $clean['source'] . ')',
            'Score ' . $score . ' (' . crm_score_grade($score) . ')', $owner, null, $pdo);
        if (table_exists('mv_crm_reminders')) {
            $pdo->prepare(
                'INSERT INTO mv_crm_reminders (lead_id,title,due_at,owner) VALUES (?,?,?,?)'
            )->execute([$leadId, 'First follow-up: ' . $clean['name'],
                        crm_suggest_follow_up($score), $owner]);
        }
        $pdo->commit();
        return $leadId;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function crm_add_activity(
    int $leadId, string $type, string $title, string $body = '',
    string $actor = '', ?string $dueAt = null, ?PDO $pdo = null
): int {
    if (!crm_db_available() || !function_exists('table_exists') || !table_exists('mv_crm_activities')) {
        return 0;
    }
    if (!in_array($type, crm_activity_types(), true)) {
        $type = 'note';
    }
    $pdo = $pdo ?? db();
    $pdo->prepare(
        'INSERT INTO mv_crm_activities (lead_id,type,title,body,actor,due_at,status)
         VALUES (?,?,?,?,?,?,?)'
    )->execute([$leadId, $type, mb_substr($title, 0, 200), $body, $actor,
                $dueAt, $dueAt ? 'open' : 'done']);
    $id = (int)$pdo->lastInsertId();
    if (table_exists('mv_crm_leads')) {
        $pdo->prepare('UPDATE mv_crm_leads SET last_activity_at = NOW() WHERE id = ?')
            ->execute([$leadId]);
    }
    return $id;
}

/** Move a deal, sync the lead stage, stamp closed_at, log timeline. */
function crm_move_deal(int $dealId, string $stage, string $actor = ''): bool
{
    if (!crm_tables_ready() || !crm_is_stage($stage)) {
        return false;
    }
    $st = db()->prepare('SELECT * FROM mv_crm_deals WHERE id = ?');
    $st->execute([$dealId]);
    $deal = $st->fetch();
    if (!$deal) {
        return false;
    }
    $closed = in_array($stage, ['won', 'lost'], true) ? date('Y-m-d H:i:s') : null;
    db()->prepare(
        'UPDATE mv_crm_deals SET stage = ?, probability = ?, closed_at = ? WHERE id = ?'
    )->execute([$stage, crm_stage_probability($stage), $closed, $dealId]);
    db()->prepare('UPDATE mv_crm_leads SET stage = ? WHERE id = ?')
        ->execute([$stage, (int)$deal['lead_id']]);
    crm_add_activity((int)$deal['lead_id'], 'stage',
        'Deal "' . $deal['title'] . '" → ' . $stage, '', $actor);
    return true;
}

function crm_lead_timeline(int $leadId): array
{
    if (!crm_tables_ready()) {
        return [];
    }
    $q = static function (string $sql) use ($leadId): array {
        $st = db()->prepare($sql);
        $st->execute([$leadId]);
        return $st->fetchAll();
    };
    $acts = $q('SELECT * FROM mv_crm_activities WHERE lead_id = ? ORDER BY created_at DESC, id DESC');
    $quotes = table_exists('mv_crm_quotations')
        ? $q('SELECT * FROM mv_crm_quotations WHERE lead_id = ? ORDER BY created_at DESC') : [];
    $deals = $q('SELECT * FROM mv_crm_deals WHERE lead_id = ? ORDER BY created_at DESC');
    return crm_merge_timeline($acts, $quotes, $deals);
}

/** Attach tags (creating them) to a lead. */
function crm_attach_tags(int $leadId, array $tags): void
{
    if (!crm_db_available() || !function_exists('table_exists') || !table_exists('mv_crm_tags')
        || !table_exists('mv_crm_lead_tags')) {
        return;
    }
    foreach ($tags as $tag) {
        db()->prepare('INSERT IGNORE INTO mv_crm_tags (name) VALUES (?)')->execute([$tag]);
        $st = db()->prepare('SELECT id FROM mv_crm_tags WHERE name = ?');
        $st->execute([$tag]);
        $tagId = (int)$st->fetchColumn();
        if ($tagId > 0) {
            db()->prepare('INSERT IGNORE INTO mv_crm_lead_tags (lead_id, tag_id) VALUES (?,?)')
                ->execute([$leadId, $tagId]);
        }
    }
}

function crm_lead_tags(int $leadId): array
{
    if (!crm_db_available() || !function_exists('table_exists') || !table_exists('mv_crm_lead_tags')) {
        return [];
    }
    $st = db()->prepare(
        'SELECT t.name FROM mv_crm_tags t
         JOIN mv_crm_lead_tags lt ON lt.tag_id = t.id WHERE lt.lead_id = ? ORDER BY t.name'
    );
    $st->execute([$leadId]);
    return array_column($st->fetchAll(), 'name');
}

/** Upsert a subscriber and (optionally) join lists by slug. */
function crm_upsert_subscriber(string $email, string $name, string $lang, array $listSlugs = []): int
{
    if (!crm_db_available() || !function_exists('table_exists') || !table_exists('mv_crm_subscribers')) {
        return 0;
    }
    $email = crm_normalize_email($email);
    db()->prepare(
        'INSERT INTO mv_crm_subscribers (email,name,lang,status,token)
         VALUES (?,?,?,\'subscribed\',?)
         ON DUPLICATE KEY UPDATE name = VALUES(name), lang = VALUES(lang),
                                 status = \'subscribed\', unsubscribed_at = NULL'
    )->execute([$email, mb_substr($name, 0, 120), $lang, bin2hex(random_bytes(16))]);
    $st = db()->prepare('SELECT id FROM mv_crm_subscribers WHERE email = ?');
    $st->execute([$email]);
    $id = (int)$st->fetchColumn();
    if ($id > 0 && table_exists('mv_crm_lists') && table_exists('mv_crm_list_members')) {
        foreach ($listSlugs as $slug) {
            $ls = db()->prepare('SELECT id FROM mv_crm_lists WHERE slug = ?');
            $ls->execute([preg_replace('/[^a-z0-9-]/', '', strtolower((string)$slug))]);
            $listId = (int)$ls->fetchColumn();
            if ($listId > 0) {
                db()->prepare(
                    'INSERT IGNORE INTO mv_crm_list_members (list_id, subscriber_id) VALUES (?,?)'
                )->execute([$listId, $id]);
            }
        }
    }
    return $id;
}

/**
 * Queue a campaign: one send row per subscribed member of its list
 * (or all subscribers when no list). Actual SMTP delivery is the
 * host mailer's job; rows start as 'queued' with a tracking token.
 */
function crm_queue_campaign(int $campaignId): int
{
    if (!crm_db_available() || !function_exists('table_exists') || !table_exists('mv_crm_campaigns')
        || !table_exists('mv_crm_campaign_sends')) {
        return 0;
    }
    $st = db()->prepare('SELECT * FROM mv_crm_campaigns WHERE id = ?');
    $st->execute([$campaignId]);
    $campaign = $st->fetch();
    if (!$campaign) {
        return 0;
    }
    if (!empty($campaign['list_id'])) {
        $q = db()->prepare(
            'SELECT s.id FROM mv_crm_subscribers s
             JOIN mv_crm_list_members m ON m.subscriber_id = s.id
             WHERE m.list_id = ? AND s.status = \'subscribed\''
        );
        $q->execute([(int)$campaign['list_id']]);
    } else {
        $q = db()->prepare("SELECT id FROM mv_crm_subscribers WHERE status = 'subscribed'");
        $q->execute();
    }
    $ins = db()->prepare(
        'INSERT IGNORE INTO mv_crm_campaign_sends (campaign_id, subscriber_id, status, token)
         VALUES (?,?,\'queued\',?)'
    );
    $n = 0;
    foreach ($q->fetchAll() as $row) {
        $ins->execute([$campaignId, (int)$row['id'], bin2hex(random_bytes(16))]);
        $n += $ins->rowCount();
    }
    db()->prepare("UPDATE mv_crm_campaigns SET status = 'queued', queued_at = NOW() WHERE id = ?")
        ->execute([$campaignId]);
    return $n;
}

/** Save a quotation + items with recomputed totals. Returns id or 0. */
function crm_save_quotation(array $quote, array $items): int
{
    if (!crm_db_available() || !function_exists('table_exists') || !table_exists('mv_crm_quotations')) {
        return 0;
    }
    $totals = crm_quotation_totals(
        $items, (float)($quote['discount_pct'] ?? 0), (float)($quote['tax_pct'] ?? 0)
    );
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO mv_crm_quotations
             (lead_id,deal_id,title,currency,status,subtotal,discount_pct,discount,
              tax_pct,tax,total,valid_until,notes)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $quote['lead_id'] ?: null, $quote['deal_id'] ?: null,
            mb_substr((string)($quote['title'] ?? 'Quotation'), 0, 200),
            in_array($quote['currency'] ?? '', crm_currencies(), true) ? $quote['currency'] : 'USD',
            in_array($quote['status'] ?? '', crm_quote_statuses(), true) ? $quote['status'] : 'draft',
            $totals['subtotal'], $totals['discount_pct'], $totals['discount'],
            $totals['tax_pct'], $totals['tax'], $totals['total'],
            $quote['valid_until'] ?: null, (string)($quote['notes'] ?? ''),
        ]);
        $id = (int)$pdo->lastInsertId();
        if (table_exists('mv_crm_quotation_items')) {
            $ins = $pdo->prepare(
                'INSERT INTO mv_crm_quotation_items
                 (quotation_id,description,qty,unit_price,discount_pct,line_total,sort_order)
                 VALUES (?,?,?,?,?,?,?)'
            );
            foreach ($totals['lines'] as $i => $line) {
                $ins->execute([$id, $line['description'], $line['qty'], $line['unit_price'],
                               $line['discount_pct'], $line['net'], $i]);
            }
        }
        if (!empty($quote['lead_id'])) {
            crm_add_activity((int)$quote['lead_id'], 'quote',
                crm_quote_number($id) . ' created',
                crm_money($totals['total'], (string)($quote['currency'] ?? 'USD')), '', null, $pdo);
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}
