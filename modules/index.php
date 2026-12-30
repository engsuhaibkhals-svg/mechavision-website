<?php
/**
 * Mechavision Platform — Modules Hub
 * ناوەندی مۆدیولەکان: هەموو سیستەمەکان لە یەک شوێن
 */
require_once __DIR__ . '/../includes/functions.php';
$lang = current_lang();
$t = load_lang($lang);
$dir = is_rtl($lang) ? 'rtl' : 'ltr';

$modules = [
    // slug, icon, ku, ar, en, desc ku, desc ar, desc en, badge
    ['commerce','🛒','فرۆشگا','المتجر','Commerce','بەرهەم، سەبەتە، داواکاری، کوپۆن و گەڕاندنەوە','منتجات وسلة وطلبات وكوبونات وإرجاع','Products, cart, checkout, orders, coupons, returns','Shop'],
    ['crm','🎯','CRM و فرۆشتن','CRM والمبيعات','CRM & Sales','لید، پایپلاین، گرێبەست، نرخنامە و کەمپەین','عملاء محتملون وصفقات وعروض وحملات','Leads, pipeline, deals, quotations, campaigns','Sales'],
    ['projects','🗂️','بەڕێوەبردنی پڕۆژە','إدارة المشاريع','Project Management','ئەرک، کانبان، مایلستۆن، کات و گانت','مهام وكانبان ومراحل وتتبع وقت','Tasks, kanban, milestones, time, Gantt','PM'],
    ['hr','👥','سەرچاوە مرۆییەکان','الموارد البشرية','Human Resources','کارمەند، ئامادەبوون، مۆڵەت، مووچە و هەڵسەنگاندن','موظفون وحضور وإجازات ورواتب وتقييم','Employees, attendance, leave, payroll, reviews','HR'],
    ['finance','💰','دارایی و ژمێریاری','المالية والمحاسبة','Finance & Accounting','حیساب، ژورناڵ، پسوڵە، بودجە و دراو','حسابات وقيود وفواتير وميزانيات وعملات','Accounts, journal, invoices, budgets, currency','Finance'],
    ['support','🎧','پشتیوانی','الدعم الفني','Support Helpdesk','تیکێت، SLA، چاتی زیندوو و ڕەزامەندی','تذاكر وSLA ودردشة ورضا العملاء','Tickets, SLA, live chat queue, satisfaction','Support'],
    ['lms','🎓','فێربوون LMS','التعلم LMS','Learning LMS','کۆرس، وانە، تاقیکردنەوە و بڕوانامە','دورات ودروس واختبارات وشهادات','Courses, lessons, quizzes, certificates','LMS'],
    ['content','✍️','ناوەڕۆک و مارکێتینگ','المحتوى والتسويق','Content & Marketing','بلۆگ، SEO، لاندینگ، A/B و بانەر','مدونة وSEO وصفحات هبوط واختبارات','Blog, SEO tools, landing pages, A/B tests','Content'],
    ['lab','👁️','تاقیگەی بینین و ڕۆبۆت','مختبر الرؤية والروبوت','Vision & Robotics Lab','مۆدێل، داتاسێت، ئەنۆتەیشن، قۆڵی ڕۆبۆت و سێنسەر','نماذج وبيانات وتعليق وذراع روبوت وحساسات','Model zoo, datasets, annotation, arm sim, sensors','Lab'],
    ['system','⚙️','سیستەم و پلاتفۆرم','النظام والمنصة','System & Platform','ڕۆڵ، فیچەر فلاگ، API v2، وێبهوک و تەندروستی','أدوار وأعلام ميزات وAPI وويبهوك','Roles, feature flags, API v2, webhooks, health','System'],
    ['community','🌐','کۆمەڵگا','المجتمع','Community','فۆڕەم، گرووپ، خاڵ، باچ و ڕاپرسی','منتدى ومجموعات ونقاط وشارات واستطلاعات','Forum, groups, points, badges, polls','Community'],
    ['tools','🧰','ئامرازەکان','الأدوات','Engineering Tools','حاسیبەی ئەندازیاری، QR، PID و ئامرازی گەشەپێدەر','حاسبات هندسية وQR وPID وأدوات مطور','Engineering calculators, QR, PID, dev tools','Tools'],
];
$ui = [
    'ku' => ['title'=>'پلاتفۆرمی Mechavision','sub'=>'هەموو سیستەمەکان لە یەک شوێن — فرۆشگا، CRM، پڕۆژە، HR، دارایی، پشتیوانی، فێربوون، تاقیگەی بینین و زیاتر. بە هەمان دیزاینی Living Eye.','open'=>'بیکەرەوە','admin'=>'ئەدمین','home'=>'سەرەکی','search'=>'گەڕان لە مۆدیولەکان…','all'=>'هەمووی'],
    'ar' => ['title'=>'منصة Mechavision','sub'=>'كل الأنظمة في مكان واحد — متجر وCRM ومشاريع وموارد بشرية ومالية ودعم وتعلم ومختبر رؤية والمزيد. بنفس تصميم Living Eye.','open'=>'افتح','admin'=>'الإدارة','home'=>'الرئيسية','search'=>'ابحث في الوحدات…','all'=>'الكل'],
    'en' => ['title'=>'Mechavision Platform','sub'=>'Every system in one place — commerce, CRM, projects, HR, finance, support, learning, vision lab and more. Same Living Eye design.','open'=>'Open','admin'=>'Admin','home'=>'Home','search'=>'Search modules…','all'=>'All'],
][$lang];
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($ui['title']) ?> — Mechavision</title>
<meta name="description" content="<?= e($ui['sub']) ?>">
<link rel="icon" href="../assets/img/logo.webp">
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="../assets/css/design-system.css">
</head>
<body>
<div class="mv-hero">
  <div class="mv-wrap">
    <div class="mv-kicker">Mechavision · We build machines that see</div>
    <h1 class="mv-title"><?= e($ui['title']) ?> <span class="red">◉</span></h1>
    <p class="mv-sub"><?= e($ui['sub']) ?></p>
    <div class="mv-flex-wrap" style="justify-content:center;margin-top:24px">
      <a class="mv-btn mv-btn-red" href="../index.php?lang=<?= e($lang) ?>"><?= e($ui['home']) ?></a>
      <?php foreach (['ku'=>'کوردی','ar'=>'العربية','en'=>'English'] as $code=>$label): ?>
        <a class="mv-btn mv-btn-ghost mv-btn-sm <?= $code===$lang?'mv-btn-red':'' ?>" href="?lang=<?= $code ?>"><?= $label ?></a>
      <?php endforeach; ?>
    </div>
    <div class="mv-grid mv-grid-4" style="margin-top:40px;text-align:start">
      <div class="mv-stat"><div class="v red" data-count="12">0</div><div class="l">Modules / مۆدیول</div></div>
      <div class="mv-stat"><div class="v" data-count="3">0</div><div class="l">Languages / زمان</div></div>
      <div class="mv-stat"><div class="v" data-count="100">0</div><div class="l">+ Features / فیچەر</div></div>
      <div class="mv-stat"><div class="v red">◉</div><div class="l">Living Eye</div></div>
    </div>
  </div>
</div>
<div class="mv-section">
  <div class="mv-wrap">
    <div class="mv-toolbar">
      <div class="mv-search"><input class="mv-input" id="modSearch" type="search" placeholder="<?= e($ui['search']) ?>"></div>
    </div>
    <div class="mv-grid mv-grid-3" id="modGrid">
      <?php foreach ($modules as $m):
        [$slug,$icon,$ku,$ar,$en,$dku,$dar,$den,$badge] = $m;
        $name = $lang==='ku'?$ku:($lang==='ar'?$ar:$en);
        $desc = $lang==='ku'?$dku:($lang==='ar'?$dar:$den);
        $exists = is_file(__DIR__.'/'.$slug.'/index.php');
      ?>
      <article class="mv-card" data-search="<?= e(strtolower($slug.' '.$ku.' '.$ar.' '.$en)) ?>">
        <div class="mv-between">
          <div class="mv-icon"><?= $icon ?></div>
          <span class="mv-badge red"><?= e($badge) ?></span>
        </div>
        <h3><?= e($name) ?></h3>
        <p><?= e($desc) ?></p>
        <div class="mv-flex-wrap" style="margin-top:18px">
          <?php if ($exists): ?>
            <a class="mv-btn mv-btn-red mv-btn-sm" href="<?= e($slug) ?>/index.php?lang=<?= e($lang) ?>"><?= e($ui['open']) ?> ←</a>
            <a class="mv-btn mv-btn-ghost mv-btn-sm" href="<?= e($slug) ?>/admin.php?lang=<?= e($lang) ?>"><?= e($ui['admin']) ?></a>
          <?php else: ?>
            <span class="mv-badge amber">…</span>
          <?php endif; ?>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<script src="../assets/js/platform.js"></script>
<script>
document.getElementById('modSearch').addEventListener('input', MV.debounce(function (e) {
  var q = e.target.value.trim().toLowerCase();
  MV.$$('#modGrid .mv-card').forEach(function (card) {
    card.style.display = !q || card.getAttribute('data-search').indexOf(q) !== -1 ? '' : 'none';
  });
}, 150));
</script>
</body>
</html>
