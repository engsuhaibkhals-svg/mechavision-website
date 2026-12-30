<?php
/** Mechavision Admin — Modules dashboard: counts + links for every platform module. */
require_once __DIR__ . '/includes/auth.php';
require_admin();

$defs = [
    // slug, icon, label ku, main table (for count), count label
    ['commerce','🛒','فرۆشگا','mv_shop_products','بەرهەم'],
    ['crm','🎯','CRM و فرۆشتن','mv_crm_leads','لید'],
    ['projects','🗂️','بەڕێوەبردنی پڕۆژە','mv_pm_projects','پڕۆژە'],
    ['hr','👥','سەرچاوە مرۆییەکان','mv_hr_employees','کارمەند'],
    ['finance','💰','دارایی','mv_fin_accounts','حیساب'],
    ['support','🎧','پشتیوانی','mv_sup_tickets','تیکێت'],
    ['lms','🎓','فێربوون LMS','mv_lms_courses','کۆرس'],
    ['content','✍️','ناوەڕۆک','mv_cnt_posts','پۆست'],
    ['lab','👁️','تاقیگەی بینین','mv_lab_models','مۆدێل'],
    ['system','⚙️','سیستەم','mv_sys_roles','ڕۆڵ'],
    ['community','🌐','کۆمەڵگا','mv_com_topics','بابەت'],
    ['tools','🧰','ئامرازەکان','mv_tool_tools','ئامراز'],
];
function mod_count(string $table): ?int
{
    if (!table_exists($table)) return null;
    try {
        return (int)db()->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
    } catch (Throwable $e) {
        return null;
    }
}
admin_header('مۆدیولەکانی پلاتفۆرم');
?>
<p style="color:var(--muted,#9a9da8)">هەموو سیستەمەکانی Mechavision لە یەک شوێن. ئەگەر ژمارەکە «—» بوو، خشتەکانی ئەو مۆدیولە هێشتا هاوردە نەکراون (database.sql / upgrade2.sql هاوردە بکە).</p>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-top:18px">
<?php foreach ($defs as [$slug,$icon,$label,$table,$countLabel]):
    $count = mod_count($table);
    $exists = is_file(__DIR__ . '/../modules/' . $slug . '/admin.php');
?>
  <div style="background:#101013;border:1px solid #232328;border-radius:18px;padding:22px">
    <div style="font-size:1.8rem"><?= $icon ?></div>
    <h3 style="margin:10px 0 4px"><?= e($label) ?></h3>
    <p style="color:#9a9da8;margin:0 0 14px">
      <?= $count === null ? '—' : number_format($count) ?> <?= e($countLabel) ?>
    </p>
    <?php if ($exists): ?>
      <a class="btn" href="../modules/<?= e($slug) ?>/admin.php">بەڕێوەبردن</a>
      <a class="btn" href="../modules/<?= e($slug) ?>/index.php" target="_blank" rel="noopener">بینین ↗</a>
    <?php else: ?>
      <span style="color:#f5a623">هێشتا ئامادە نییە</span>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<p style="margin-top:22px"><a class="btn" href="../modules/index.php" target="_blank" rel="noopener">ناوەندی مۆدیولەکان (گشتی) ↗</a></p>
<?php admin_footer(); ?>
