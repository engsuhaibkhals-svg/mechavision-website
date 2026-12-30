</main>
<?php $logoF=cf('logo','en','assets/img/logo.webp'); $wa=preg_replace('/\D/','',cf('whatsapp_number','en',setting('whatsapp',''))); ?>
<footer><div class="wrap footer-grid">
<div>
<a class="brand" href="index.php?lang=<?= e($lang) ?>"><img src="<?= e($logoF) ?>" alt="">MECHA<b>VISION</b></a>
<p><?= e(cf('footer_text',$lang)) ?></p>
<div class="socials">
<?php foreach (['github'=>'GitHub','instagram'=>'Instagram','linkedin'=>'LinkedIn','youtube'=>'YouTube','telegram'=>'Telegram'] as $k=>$label): $u=cf('social_'.$k,'en',setting('social_'.$k,'')); if($u!==''): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener"><?= $label ?></a><?php endif; endforeach; ?>
</div></div>
<div><h4><?= e(cf('footer_col2_title',$lang)) ?></h4>
<a href="blog.php?lang=<?= e($lang) ?>"><?= e($t['nav_blog']) ?></a>
<a href="events.php?lang=<?= e($lang) ?>"><?= e($t['nav_events']) ?></a>
<a href="courses.php?lang=<?= e($lang) ?>"><?= e($t['nav_courses']) ?></a>
<a href="careers.php?lang=<?= e($lang) ?>"><?= e($t['nav_careers']) ?></a>
<a href="resources.php?lang=<?= e($lang) ?>"><?= e($t['nav_resources']) ?></a>
<a href="press.php?lang=<?= e($lang) ?>"><?= e($t['nav_press']) ?></a></div>
<div><h4><?= e(cf('footer_col3_title',$lang)) ?></h4>
<?php if (cf('contact_email','en',setting('email'))!==''): ?><p><?= e(cf('contact_email','en',setting('email'))) ?></p><?php endif; ?>
<?php if (cf('contact_phone','en',setting('phone'))!==''): ?><p><?= e(cf('contact_phone','en',setting('phone'))) ?></p><?php endif; ?>
<p><?= e(cf('contact_city',$lang)) ?></p>
<a href="portal.php?lang=<?= e($lang) ?>"><?= e($t['nav_portal']) ?></a>
<a href="kb.php?lang=<?= e($lang) ?>"><?= e($t['nav_kb']) ?></a></div>
<div><h4><?= e(cf('newsletter_title',$lang)) ?></h4><p><?= e(cf('newsletter_sub',$lang)) ?></p>
<form class="news-form" method="post" action="subscribe.php?lang=<?= e($lang) ?>"><?= csrf_field() ?>
<input type="email" name="email" required placeholder="email@example.com"><button class="btn btn-red" type="submit"><?= e($t['newsletter_btn']) ?></button></form>
<?php if (!empty($_SESSION['news_flash'])): ?><p class="news-ok"><?= e($_SESSION['news_flash']) ?></p><?php unset($_SESSION['news_flash']); endif; ?>
</div></div>
<div class="wrap footer-bottom"><p>© <?= date('Y') ?> <?= e(cf('site_name','en','Mechavision')) ?> — <?= e(cf('footer_rights',$lang)) ?> · <a href="admin/login.php"><?= e($t['admin']) ?></a> · <a href="sitemap.php">Sitemap</a></p>
<?php if (setting('footer_note','')!==''): ?><p><?= e(setting('footer_note')) ?></p><?php endif; ?></div>
</footer>
<?php if ($wa!==''): ?><a class="wa-float" href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener" aria-label="WhatsApp">✆</a><?php endif; ?>
<button id="backTop" aria-label="<?= e($t['back_top']) ?>">↑</button>
<div class="a11y" id="a11yBox">
<button id="a11yToggle" aria-label="<?= e($t['accessibility']) ?>">♿</button>
<div class="a11y-panel" hidden>
<button data-a11y="bigger"><?= e($t['font_bigger']) ?> A+</button>
<button data-a11y="smaller"><?= e($t['font_smaller']) ?> A−</button>
<button data-a11y="contrast"><?= e($t['contrast']) ?></button>
<button data-a11y="shortcuts"><?= e($t['shortcuts']) ?> ?</button>
</div></div>
<div class="chat-widget" id="chatWidget">
<button id="chatToggle" aria-label="<?= e($t['chat_title']) ?>">◉</button>
<div class="chat-panel" hidden>
<div class="chat-head"><b><?= e($t['chat_title']) ?></b><button id="chatClose">×</button></div>
<div class="chat-body" id="chatBody"><p class="chat-bot"><?= e($t['chat_hello']) ?></p></div>
<form id="chatForm"><input id="chatInput" placeholder="<?= e($t['chat_placeholder']) ?>" autocomplete="off"><button type="submit"><?= e($t['chat_send']) ?></button></form>
</div></div>
<div id="cookieBar" hidden><p><?= e($t['cookie_text']) ?></p><div><button id="cookieAccept" class="btn btn-red"><?= e($t['cookie_accept']) ?></button><button id="cookieDecline" class="btn btn-ghost"><?= e($t['cookie_decline']) ?></button></div></div>
<div id="shortcutModal" class="modal" hidden><div class="modal-card"><button class="modal-x" data-close>×</button><h3><?= e($t['shortcuts']) ?></h3><p><?= e($t['shortcuts_text']) ?></p></div></div>
<div id="projectModal" class="modal" hidden><div class="modal-card"><button class="modal-x" data-close>×</button><div id="projectModalBody"></div></div></div>
<div id="lightbox" class="modal" hidden><div class="modal-card lightbox-card"><button class="modal-x" data-close>×</button><img id="lightboxImg" alt=""><p id="lightboxCap"></p></div></div>
<script>window.MV_LANG=<?= json_encode($lang) ?>;window.MV_T=<?= json_encode(['chat_fallback'=>['ku'=>'تێنەگەیشتم برا — دەربارەی خزمەتگوزاری، نرخ، پڕۆژە، حیجز یان کار بپرسە.','ar'=>'لم أفهم — اسأل عن الخدمات أو الأسعار أو المشاريع أو الحجز أو الوظائف.','en'=>'I did not catch that — ask about services, prices, projects, booking or jobs.'][$lang]], JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="assets/js/main.js"></script>
</body></html>
