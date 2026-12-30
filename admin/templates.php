<?php
require_once __DIR__ . '/includes/auth.php'; require_admin();
$templates=[
 ['داواکاری پڕۆژە وەرگیرا','سڵاو {name}، سوپاس بۆ داواکارییەکەت لە Mechavision. بەم زوانە وەڵامت دەدەینەوە. — تیمی Mechavision ◉',
  'مرحباً {name}، شكراً لطلبك في Mechavision. سنرد قريباً. — فريق Mechavision ◉',
  'Hello {name}, thank you for your request to Mechavision. We will reply soon. — Mechavision team ◉'],
 ['کۆبوونەوە پشتڕاستکرا','سڵاو {name}، کۆبوونەوەکەت لە {date} کاتژمێر {time} پشتڕاستکرا. — Mechavision',
  'مرحباً {name}، تم تأكيد اجتماعك في {date} الساعة {time}. — Mechavision',
  'Hello {name}, your meeting on {date} at {time} is confirmed. — Mechavision'],
 ['داواکاری کار وەرگیرا','سڵاو {name}، داواکاری کارەکەت گەیشت. ئەگەر گونجاو بیت پەیوەندیت پێوە دەکەین. — Mechavision',
  'مرحباً {name}، وصل طلب عملك. سنتواصل إن كنت مناسباً. — Mechavision',
  'Hello {name}, your application arrived. We will contact you if you are a fit. — Mechavision'],
 ['پسوڵە نێردرا','سڵاو {name}، پسوڵەی {number} بە بڕی {total} نێردرا. سوپاس. — Mechavision',
  'مرحباً {name}، أُرسلت الفاتورة {number} بمبلغ {total}. شكراً. — Mechavision',
  'Hello {name}, invoice {number} for {total} was sent. Thank you. — Mechavision'],
];
admin_header('تێمپلەیتی ئیمەیڵەکان'); ?>
<p style="color:var(--muted)">پێشبینینی تێمپلەیتەکان بە هەر سێ زمانەکە — دەقەکە کۆپی بکە و لە ئیمەیڵەکەتدا بەکاری بهێنە. {name} و هاوشێوەکانی بە زانیاری ڕاستەقینە بگۆڕە.</p>
<?php foreach($templates as [$title,$ku,$ar,$en]): ?>
<div class="card" style="margin-bottom:20px"><h2 style="margin-top:0"><?= e($title) ?></h2>
<?php foreach([['کوردی',$ku],['العربية',$ar],['English',$en]] as [$l,$body]): ?>
<p style="margin:12px 0"><b><?= $l ?>:</b></p>
<textarea readonly rows="3" onclick="this.select()"><?= e($body) ?></textarea>
<?php endforeach; ?></div><?php endforeach; ?>
<?php admin_footer(); ?>