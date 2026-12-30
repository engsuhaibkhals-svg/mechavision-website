<?php
require_once __DIR__ . '/includes/functions.php';
$lang = current_lang(); $t = load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang, $t, 'index.php');

$formError = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['form_action'] ?? 'request';
    if ($action === 'booking') {
        $name=trim($_POST['name']??''); $email=trim($_POST['email']??'');
        $date=$_POST['book_date']??''; $time=$_POST['book_time']??'10:00'; $topic=trim($_POST['topic']??'');
        if ($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)) { $formError=true; }
        else {
            db()->prepare('INSERT INTO bookings (name,email,phone,book_date,book_time,topic) VALUES (?,?,?,?,?,?)')
                ->execute([$name,$email,trim($_POST['phone']??''),$date,$time,$topic]);
            fire_webhook('booking.new',['name'=>$name,'email'=>$email,'date'=>$date,'time'=>$time]);
            flash('ok',$t['booking_ok']); header('Location: index.php?lang='.$lang.'#booking'); exit;
        }
    } elseif ($action === 'referral') {
        $name=trim($_POST['name']??''); $friend=trim($_POST['friend_name']??''); $contact=trim($_POST['friend_contact']??'');
        if ($name===''||$friend===''||$contact==='') $formError=true;
        else { db()->prepare('INSERT INTO referrals (name,email,friend_name,friend_contact,note) VALUES (?,?,?,?,?)')
                ->execute([$name,trim($_POST['email']??''),$friend,$contact,trim($_POST['note']??'')]);
            flash('ok',$t['referral_ok']); header('Location: index.php?lang='.$lang.'#referral'); exit; }
    } elseif ($action === 'survey') {
        db()->prepare('INSERT INTO survey_responses (q1,q2,rating,comment) VALUES (?,?,?,?)')
            ->execute([trim($_POST['q1']??''),trim($_POST['q2']??''),max(1,min(5,(int)($_POST['rating']??5))),trim($_POST['comment']??'')]);
        flash('ok',$t['survey_ok']); header('Location: index.php?lang='.$lang.'#survey'); exit;
    } else {
        $name=trim($_POST['name']??''); $email=trim($_POST['email']??''); $phone=trim($_POST['phone']??'');
        $type=$_POST['project_type']??'other'; $budget=trim($_POST['budget']??''); $message=trim($_POST['message']??'');
        $types=['vision','robotics','automation','software','other'];
        if ($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||$message===''||!in_array($type,$types,true)) $formError=true;
        else {
            db()->prepare('INSERT INTO messages (user_id,name,email,phone,project_type,budget,message) VALUES (?,?,?,?,?,?,?)')
                ->execute([$_SESSION['client_id']??null,$name,$email,$phone,$type,$budget,$message]);
            fire_webhook('message.new',['name'=>$name,'email'=>$email,'type'=>$type]);
            flash('ok',$t['form_success']); header('Location: index.php?lang='.$lang.'#contact'); exit;
        }
    }
}
$flash = take_flash();
$q = fn($sql) => table_exists(explode(' ',trim(preg_replace('/^SELECT \* FROM /','',$sql)))[0]) ? db()->query($sql)->fetchAll() : [];
$services=$q('SELECT * FROM services WHERE is_active=1 AND deleted_at IS NULL ORDER BY sort_order,id');
$projects=$q('SELECT * FROM projects WHERE is_active=1 AND deleted_at IS NULL ORDER BY sort_order,id');
$team=$q('SELECT * FROM team WHERE is_active=1 AND deleted_at IS NULL ORDER BY sort_order,id');
$posts=table_exists('posts')?db()->query('SELECT * FROM posts WHERE is_published=1 AND deleted_at IS NULL ORDER BY published_at DESC LIMIT 3')->fetchAll():[];
$testimonials=$q('SELECT * FROM testimonials WHERE is_active=1 AND deleted_at IS NULL ORDER BY sort_order,id');
$partners=$q('SELECT * FROM partners WHERE is_active=1 AND deleted_at IS NULL ORDER BY sort_order,id');
$gallery=$q('SELECT * FROM gallery WHERE is_active=1 AND deleted_at IS NULL ORDER BY sort_order,id');
$awards=$q('SELECT * FROM awards WHERE is_active=1 AND deleted_at IS NULL ORDER BY sort_order,id');
$plans=$q('SELECT * FROM pricing_plans WHERE is_active=1 AND deleted_at IS NULL ORDER BY sort_order,id');
$coupons=[];
if (table_exists('coupons')) foreach (db()->query('SELECT code,percent FROM coupons WHERE is_active=1 AND deleted_at IS NULL') as $c) $coupons[strtoupper($c['code'])]=(int)$c['percent'];
$categories=array_values(array_unique(array_filter(array_column($projects,'category'))));

$sections=[];

$sections['hero']=function() use($lang,$t){ ?>
<section class="hero" id="home"><div class="wrap">
<div class="eye-zone"><div class="eye-frame"><div class="eye" id="eye"><div class="iris" id="iris"><span class="glint"></span></div><div class="scan"></div><div class="lid top"></div><div class="lid bottom"></div></div></div>
<p class="eye-hint">◉ <?= e(cf('hero_eye_hint',$lang)) ?></p></div>
<p class="kicker"><?= e(cf('hero_kicker',$lang)) ?></p>
<h1><?= e(cf('hero_title',$lang)) ?></h1>
<p class="sub"><?= e(cf('hero_sub',$lang)) ?></p>
<div class="hero-cta"><a class="btn btn-red" href="#contact"><?= e(cf('hero_cta1',$lang)) ?></a>
<a class="btn btn-ghost" href="#projects"><?= e(cf('hero_cta2',$lang)) ?></a></div>
</div></section>
<?php };

$sections['marquee']=function() use($lang,$t){ ?>
<div class="marquee" aria-hidden="true"><div class="marquee-track"><span><?= e($t['tech_marquee']) ?></span><span><?= e($t['tech_marquee']) ?></span></div></div>
<?php };

$sections['about']=function() use($lang,$t,$projects,$team,$services){ ?>
<section id="about"><div class="wrap reveal">
<div class="sec-head"><p class="kicker">◉</p><h2><?= e(cf('about_title',$lang)) ?></h2></div>
<p class="about-box"><?= e(cf('about_text',$lang)) ?></p>
<div class="stats" style="margin-top:52px">
<div class="stat"><b data-count="<?= e(cf('stat_projects_num','en','12')) ?>" data-suffix="+">0</b><span><?= e(cf('stats_projects_label',$lang)) ?></span></div>
<div class="stat"><b data-count="<?= count($team) ?>">0</b><span><?= e(cf('stats_team_label',$lang)) ?></span></div>
<div class="stat"><b data-count="<?= count($services) ?>">0</b><span><?= e(cf('stats_services_label',$lang)) ?></span></div>
<div class="stat"><b data-count="3">0</b><span><?= e(cf('stats_languages_label',$lang)) ?></span></div>
</div></div></section>
<?php };

$sections['services']=function() use($lang,$t,$services){ ?>
<section id="services" style="background:var(--bg2)"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">⚙</p><h2><?= e(cf('services_title',$lang)) ?></h2><p><?= e(cf('services_sub',$lang)) ?></p></div>
<div class="grid grid-4"><?php foreach($services as $s): ?>
<article class="card reveal"><?php if(!empty($s['image'])): ?><img class="project-img" src="<?= e($s['image']) ?>" alt=""><?php endif; ?>
<div class="icon"><?= e($s['icon']) ?></div><h3><?= e(field($s,'title',$lang)) ?></h3><p><?= e(field($s,'desc',$lang)) ?></p></article>
<?php endforeach; ?></div></div></section>
<?php };

$sections['vision']=function() use($lang,$t){ ?>
<section id="vision"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">◉ LIVE</p><h2><?= e(cf('vision_demo_title',$lang)) ?></h2><p><?= e(cf('vision_demo_sub',$lang)) ?></p></div>
<div class="vision-stage reveal"><video id="visionVideo" playsinline muted hidden></video><canvas id="visionCanvas"></canvas>
<div class="vision-bar"><button class="btn btn-red" id="visionCameraBtn" data-start="<?= e($t['vision_camera']) ?>" data-stop="<?= e($t['vision_stop']) ?>"><?= e($t['vision_camera']) ?></button>
<span style="color:var(--muted)"><?= e($t['vision_demo_note']) ?></span></div></div>
</div></section>
<?php };

$sections['projects']=function() use($lang,$t,$projects,$categories){ ?>
<section id="projects" style="background:var(--bg2)"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">⬡</p><h2><?= e(cf('projects_title',$lang)) ?></h2><p><?= e(cf('projects_sub',$lang)) ?></p></div>
<div class="filter-bar">
<button class="chip on" data-filter="all"><?= e($t['filter_all']) ?></button>
<?php foreach($categories as $c): ?><button class="chip" data-filter="<?= e($c) ?>"><?= e($c) ?></button><?php endforeach; ?>
<input id="projectSearch" placeholder="<?= e($t['search_projects']) ?>" style="max-width:260px">
</div>
<div class="grid grid-2"><?php foreach($projects as $p):
 $payload=json_encode(['id'=>(int)$p['id'],'title'=>field($p,'title',$lang),'desc'=>field($p,'desc',$lang),'category'=>$p['category'],'image'=>$p['image']??'','status'=>$t['status_'.$p['status']],'statusClass'=>$p['status'],'details'=>$t['view_details'],'print'=>$t['print_sheet']],JSON_UNESCAPED_UNICODE); ?>
<article class="card project-card reveal" data-category="<?= e($p['category']) ?>">
<?php if(!empty($p['image'])): ?><img class="project-img" src="<?= e($p['image']) ?>" alt=""><?php endif; ?>
<p class="cat"><?= e($p['category']) ?></p><h3><?= e(field($p,'title',$lang)) ?></h3><p><?= e(field($p,'desc',$lang)) ?></p>
<p style="margin-top:16px;display:flex;gap:10px;align-items:center;flex-wrap:wrap"><span class="badge <?= e($p['status']) ?>"><?= e($t['status_'.$p['status']]) ?></span>
<button class="chip" data-project="<?= e($payload) ?>"><?= e($t['view_details']) ?></button>
<a class="chip" href="project.php?id=<?= (int)$p['id'] ?>&lang=<?= e($lang) ?>"><?= e($t['case_study']) ?></a></p></article>
<?php endforeach; ?></div></div></section>
<?php };

$sections['process']=function() use($lang,$t){ ?>
<section id="process"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">◉ → ⚙</p><h2><?= e(cf('process_title',$lang)) ?></h2></div>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(260px,1fr))">
<?php for($i=1;$i<=3;$i++): ?><article class="card reveal"><div class="process-num">0<?= $i ?></div>
<h3><?= e(cf('process_'.$i.'_t',$lang)) ?></h3><p><?= e(cf('process_'.$i.'_d',$lang)) ?></p></article><?php endfor; ?>
</div></div></section>
<?php };

$sections['pricing']=function() use($lang,$t,$plans){ if(!$plans) return; ?>
<section id="pricing" style="background:var(--bg2)"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">◆</p><h2><?= e(cf('pricing_title',$lang)) ?></h2><p><?= e(cf('pricing_sub',$lang)) ?></p></div>
<div class="grid grid-4" style="grid-template-columns:repeat(auto-fit,minmax(260px,1fr))">
<?php foreach($plans as $pl): ?><article class="card price-card reveal <?= $pl['is_popular']?'gold':'' ?>">
<?php if($pl['is_popular']): ?><span class="popular-tag"><?= e($t['popular']) ?></span><?php endif; ?>
<h3><?= e(field($pl,'name',$lang)) ?></h3><p class="price"><?= e($pl['price']) ?></p><p><?= e($t['per_project']) ?></p>
<ul><?php foreach(explode('|',field($pl,'features',$lang)) as $f): if(trim($f)!==''): ?><li>◉ <?= e(trim($f)) ?></li><?php endif; endforeach; ?></ul>
<a class="btn <?= $pl['is_popular']?'btn-red':'btn-ghost' ?>" href="#contact"><?= e($t['choose_plan']) ?></a></article><?php endforeach; ?>
</div><p style="text-align:center;margin-top:22px"><a href="pricing.php?lang=<?= e($lang) ?>"><?= e($t['view_details']) ?> ←</a></p>
</div></section>
<?php };

$sections['testimonials']=function() use($lang,$t,$testimonials){ if(!$testimonials) return; ?>
<section id="testimonials"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">★</p><h2><?= e(cf('testimonials_title',$lang)) ?></h2></div>
<div class="slider reveal"><?php foreach($testimonials as $tm): ?>
<div class="slide"><p class="stars"><?= str_repeat('★',max(1,min(5,(int)$tm['rating']))) ?></p>
<p style="font-size:1.25rem;margin:16px 0">“<?= e(field($tm,'text',$lang)) ?>”</p>
<b><?= e($tm['name']) ?></b><?php if($tm['company']!==''): ?> <span style="color:var(--muted)">· <?= e($tm['company']) ?></span><?php endif; ?></div>
<?php endforeach; ?><div class="slider-dots" id="sliderDots"></div></div>
</div></section>
<?php };

$sections['partners']=function() use($lang,$t,$partners){ if(!$partners) return; ?>
<section id="partners" style="padding:56px 0"><div class="wrap">
<div class="sec-head reveal" style="margin-bottom:28px"><h2 style="font-size:1.5rem"><?= e(cf('partners_title',$lang)) ?></h2></div>
<div class="partners reveal"><?php foreach($partners as $pa): ?>
<?php if($pa['url']!==''): ?><a class="partner" href="<?= e($pa['url']) ?>" target="_blank" rel="noopener"><?php else: ?><span class="partner"><?php endif; ?>
<?php if(!empty($pa['logo'])): ?><img src="<?= e($pa['logo']) ?>" alt="<?= e($pa['name']) ?>"><?php else: ?><?= e($pa['name']) ?><?php endif; ?>
<?= $pa['url']!==''?'</a>':'</span>' ?><?php endforeach; ?></div></div></section>
<?php };

$sections['gallery']=function() use($lang,$t,$gallery){ if(!$gallery) return; ?>
<section id="gallery" style="background:var(--bg2)"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">⬡</p><h2><?= e(cf('gallery_title',$lang)) ?></h2></div>
<div class="grid grid-4"><?php foreach($gallery as $g): ?>
<article class="card reveal" style="padding:14px"><img class="gallery-img" src="<?= e($g['image']) ?>" alt="<?= e(field($g,'caption',$lang)) ?>" data-lightbox="<?= e($g['image']) ?>" data-caption="<?= e(field($g,'caption',$lang)) ?>" style="cursor:zoom-in;margin:0">
<p style="margin-top:10px"><?= e(field($g,'caption',$lang)) ?></p></article><?php endforeach; ?>
</div></div></section>
<?php };

$sections['roadmap']=function() use($lang,$t){ ?>
<section id="roadmap"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">◉ →</p><h2><?= e(cf('roadmap_title',$lang)) ?></h2></div>
<div class="timeline reveal">
<div class="timeline-item"><b>2026 — LENS / Shidat AI</b><p><?= e(field(['desc_ku'=>'چاوی زیرەک لە گیرفانتدا.','desc_ar'=>'عين ذكية في جيبك.','desc_en'=>'A smart eye in your pocket.'],'desc',$lang)) ?></p></div>
<div class="timeline-item"><b>2026 — Smart Factory</b><p><?= e(field(['desc_ku'=>'هێڵی بەرهەمهێنان کە هەڵە دەبینێت.','desc_ar'=>'خط إنتاج يرى الأخطاء.','desc_en'=>'A production line that sees defects.'],'desc',$lang)) ?></p></div>
<div class="timeline-item"><b>2027 — Robotics</b><p><?= e(field(['desc_ku'=>'قۆڵی ڕۆبۆت بە چاوی زیندوو.','desc_ar'=>'ذراع روبوتية بعين حية.','desc_en'=>'A robot arm with a living eye.'],'desc',$lang)) ?></p></div>
</div></div></section>
<?php };

$sections['awards']=function() use($lang,$t,$awards){ if(!$awards) return; ?>
<section id="awards" style="background:var(--bg2)"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">★</p><h2><?= e(cf('awards_title',$lang)) ?></h2></div>
<div class="grid grid-4"><?php foreach($awards as $a): ?><article class="card gold reveal">
<p class="cat"><?= e($a['year']) ?></p><h3><?= e(field($a,'title',$lang)) ?></h3><p><?= e(field($a,'desc',$lang)) ?></p></article><?php endforeach; ?>
</div></div></section>
<?php };

$sections['blog']=function() use($lang,$t,$posts){ if(!$posts) return; ?>
<section id="blog"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">✎</p><h2><?= e(cf('blog_title',$lang)) ?></h2><p><?= e(cf('blog_sub',$lang)) ?></p></div>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr))">
<?php foreach($posts as $po): ?><article class="card reveal">
<?php if(!empty($po['image'])): ?><img class="post-img" src="<?= e($po['image']) ?>" alt=""><?php endif; ?>
<p class="cat"><?= e(date('Y-m-d',strtotime($po['published_at']))) ?></p>
<h3><?= e(field($po,'title',$lang)) ?></h3><p><?= e(field($po,'excerpt',$lang) ?: excerpt(field($po,'body',$lang))) ?></p>
<p style="margin-top:14px"><a href="post.php?slug=<?= e($po['slug']) ?>&lang=<?= e($lang) ?>"><?= e($t['read_more']) ?> ←</a></p></article><?php endforeach; ?>
</div><p style="text-align:center;margin-top:24px"><a class="btn btn-ghost" href="blog.php?lang=<?= e($lang) ?>"><?= e($t['nav_blog']) ?></a></p>
</div></section>
<?php };

$sections['events']=function() use($lang,$t){ ?>
<section id="events" style="background:var(--bg2)"><div class="wrap" style="text-align:center">
<div class="sec-head reveal"><p class="kicker">◉</p><h2><?= e(cf('events_title',$lang)) ?></h2><p><?= e(cf('events_sub',$lang)) ?></p></div>
<a class="btn btn-red reveal" href="events.php?lang=<?= e($lang) ?>"><?= e($t['nav_events']) ?></a>
<a class="btn btn-ghost reveal" href="courses.php?lang=<?= e($lang) ?>"><?= e($t['nav_courses']) ?></a>
</div></section>
<?php };
$sections['courses']=$sections['events'];

$sections['estimator']=function() use($lang,$t,$coupons){ ?>
<section id="estimator"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">$</p><h2><?= e(cf('estimator_title',$lang)) ?></h2><p><?= e(cf('estimator_sub',$lang)) ?></p></div>
<form class="form-box reveal" id="estimatorForm" data-coupons="<?= e(json_encode($coupons)) ?>" onsubmit="return false">
<div class="frow">
<div class="field"><label><?= e($t['est_type']) ?></label><select id="estType">
<?php foreach(['vision','robotics','automation','software','other'] as $ty): ?><option value="<?= $ty ?>"><?= e($t['type_'.$ty]) ?></option><?php endforeach; ?></select></div>
<div class="field"><label><?= e($t['est_cameras']) ?></label><input id="estCameras" type="number" min="1" max="50" value="1"></div></div>
<div class="frow">
<div class="field"><label><?= e($t['est_complexity']) ?></label><select id="estComplexity">
<option value="1"><?= e($t['est_simple']) ?></option><option value="1.6" selected><?= e($t['est_medium']) ?></option><option value="2.4"><?= e($t['est_advanced']) ?></option></select></div>
<div class="field"><label><?= e($t['est_timeline']) ?></label><select id="estTimeline">
<option value="1" selected><?= e($t['est_normal']) ?></option><option value="1.2"><?= e($t['est_fast']) ?></option><option value="1.45"><?= e($t['est_urgent']) ?></option></select></div></div>
<div class="field"><label><?= e($t['est_coupon']) ?></label><input id="estCoupon" placeholder="MECHA10"></div>
<p class="est-result" id="estResult">$0</p>
<p style="text-align:center;color:var(--muted)"><?= e($t['est_note']) ?></p>
<button class="btn btn-red" id="estUse" type="button" style="width:100%;margin-top:14px"><?= e($t['est_use']) ?></button>
</form></div></section>
<?php };

$sections['booking']=function() use($lang,$t,$flash,$formError){ ?>
<section id="booking" style="background:var(--bg2)"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">◷</p><h2><?= e(cf('booking_title',$lang)) ?></h2><p><?= e(cf('booking_sub',$lang)) ?></p></div>
<div class="form-box reveal">
<?php if($flash && str_contains($_SERVER['REQUEST_URI']??'','#booking')): ?><div class="alert ok"><?= e($flash['msg']) ?></div><?php endif; ?>
<form method="post" action="index.php?lang=<?= e($lang) ?>#booking"><?= csrf_field() ?><input type="hidden" name="form_action" value="booking">
<div class="frow"><div class="field"><label><?= e($t['form_name']) ?> *</label><input name="name" required maxlength="120"></div>
<div class="field"><label><?= e($t['form_email']) ?> *</label><input name="email" type="email" required maxlength="160"></div></div>
<div class="frow"><div class="field"><label><?= e($t['booking_date']) ?> *</label><input name="book_date" type="date" required min="<?= date('Y-m-d') ?>"></div>
<div class="field"><label><?= e($t['booking_time']) ?></label><select name="book_time">
<?php foreach(['09:00','10:00','11:00','12:00','14:00','15:00','16:00','17:00'] as $tm): ?><option><?= $tm ?></option><?php endforeach; ?></select></div></div>
<div class="field"><label><?= e($t['booking_topic']) ?></label><input name="topic" maxlength="190"></div>
<button class="btn btn-red" type="submit" style="width:100%"><?= e($t['booking_btn']) ?></button></form>
</div></div></section>
<?php };

$sections['team']=function() use($lang,$t,$team){ ?>
<section id="team"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">⬡</p><h2><?= e(cf('team_title',$lang)) ?></h2><p><?= e(cf('team_sub',$lang)) ?></p></div>
<div class="grid grid-4"><?php foreach($team as $m): ?>
<article class="card team-card reveal">
<?php if(!empty($m['image'])): ?><img class="team-photo" src="<?= e($m['image']) ?>" alt="<?= e($m['name']) ?>">
<?php else: ?><div class="avatar"><?= e(function_exists('mb_substr')?mb_substr($m['name'],0,1):substr($m['name'],0,1)) ?></div><?php endif; ?>
<h3><?= e($m['name']) ?></h3><p class="role"><?= e(field($m,'role',$lang)) ?></p>
<?php if(field($m,'bio',$lang)!==''): ?><p><?= e(field($m,'bio',$lang)) ?></p><?php endif; ?>
<?php if(!empty($m['social_url'])): ?><p style="margin-top:10px"><a href="<?= e($m['social_url']) ?>" target="_blank" rel="noopener">↗</a></p><?php endif; ?>
</article><?php endforeach; ?></div></div></section>
<?php };

$sections['faq']=function() use($lang,$t){ ?>
<section id="faq" style="background:var(--bg2)"><div class="wrap" style="max-width:820px">
<div class="sec-head reveal"><h2><?= e(cf('faq_title',$lang)) ?></h2></div>
<?php for($i=1;$i<=3;$i++): ?><details class="reveal"><summary><?= e(cf('faq_'.$i.'_q',$lang)) ?></summary><p><?= e(cf('faq_'.$i.'_a',$lang)) ?></p></details><?php endfor; ?>
<p style="text-align:center;margin-top:18px"><a href="kb.php?lang=<?= e($lang) ?>"><?= e($t['faq_more']) ?> ←</a></p>
</div></section>
<?php };

$sections['referral']=function() use($lang,$t){ ?>
<section id="referral"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">♥</p><h2><?= e(cf('referral_title',$lang)) ?></h2><p><?= e(cf('referral_sub',$lang)) ?></p></div>
<form class="form-box reveal" method="post" action="index.php?lang=<?= e($lang) ?>#referral"><?= csrf_field() ?><input type="hidden" name="form_action" value="referral">
<div class="frow"><div class="field"><label><?= e($t['form_name']) ?> *</label><input name="name" required maxlength="120"></div>
<div class="field"><label><?= e($t['form_email']) ?></label><input name="email" type="email" maxlength="160"></div></div>
<div class="frow"><div class="field"><label><?= e($t['referral_friend']) ?> *</label><input name="friend_name" required maxlength="120"></div>
<div class="field"><label><?= e($t['referral_contact']) ?> *</label><input name="friend_contact" required maxlength="190"></div></div>
<div class="field"><label><?= e($t['form_message']) ?></label><textarea name="note" rows="3"></textarea></div>
<button class="btn btn-red" type="submit" style="width:100%"><?= e($t['referral_btn']) ?></button></form>
</div></section>
<?php };

$sections['survey']=function() use($lang,$t){ ?>
<section id="survey" style="background:var(--bg2)"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">★</p><h2><?= e(cf('survey_title',$lang)) ?></h2><p><?= e(cf('survey_sub',$lang)) ?></p></div>
<form class="form-box reveal" method="post" action="index.php?lang=<?= e($lang) ?>#survey"><?= csrf_field() ?><input type="hidden" name="form_action" value="survey">
<div class="field"><label><?= e($t['survey_q1']) ?></label><select name="q1"><option>Google</option><option>Instagram</option><option>Friend</option><option>University</option><option>Other</option></select></div>
<div class="field"><label><?= e($t['survey_q2']) ?></label><select name="q2">
<?php foreach(['vision','robotics','automation','software','other'] as $ty): ?><option value="<?= $ty ?>"><?= e($t['type_'.$ty]) ?></option><?php endforeach; ?></select></div>
<div class="field"><label>★ 1–5</label><select name="rating"><?php for($i=5;$i>=1;$i--): ?><option value="<?= $i ?>"><?= str_repeat('★',$i) ?></option><?php endfor; ?></select></div>
<div class="field"><label><?= e($t['form_message']) ?></label><textarea name="comment" rows="3"></textarea></div>
<button class="btn btn-red" type="submit" style="width:100%"><?= e($t['survey_btn']) ?></button></form>
</div></section>
<?php };

$sections['newsletter']=function() use($lang,$t){ ?>
<section id="newsletter"><div class="wrap" style="text-align:center">
<div class="sec-head reveal"><p class="kicker">✉</p><h2><?= e(cf('newsletter_title',$lang)) ?></h2><p><?= e(cf('newsletter_sub',$lang)) ?></p></div>
<form class="news-form reveal" method="post" action="subscribe.php?lang=<?= e($lang) ?>" style="max-width:520px;margin:0 auto"><?= csrf_field() ?>
<input type="email" name="email" required placeholder="email@example.com"><button class="btn btn-red" type="submit"><?= e($t['newsletter_btn']) ?></button></form>
</div></section>
<?php };

$sections['contact']=function() use($lang,$t,$flash,$formError){ ?>
<section id="contact" style="background:var(--bg2)"><div class="wrap">
<div class="sec-head reveal"><p class="kicker">◉</p><h2><?= e(cf('contact_title',$lang)) ?></h2><p><?= e(cf('contact_sub',$lang)) ?></p></div>
<div class="form-box reveal">
<?php if($flash): ?><div class="alert ok"><?= e($flash['msg']) ?></div><?php endif; ?>
<?php if($formError): ?><div class="alert err"><?= e($t['form_error']) ?></div><?php endif; ?>
<form method="post" action="index.php?lang=<?= e($lang) ?>#contact"><?= csrf_field() ?>
<div class="steps-bar"><span><?= e($t['step']) ?> 1 · <?= e($t['form_name']) ?></span><span><?= e($t['step']) ?> 2 · <?= e($t['form_type']) ?></span><span><?= e($t['step']) ?> 3 · <?= e($t['form_message']) ?></span></div>
<div class="form-step on">
<div class="frow"><div class="field"><label><?= e($t['form_name']) ?> *</label><input name="name" required maxlength="120" value="<?= e($_POST['name']??'') ?>"></div>
<div class="field"><label><?= e($t['form_email']) ?> *</label><input name="email" type="email" required maxlength="160" value="<?= e($_POST['email']??'') ?>"></div></div>
<div class="field"><label><?= e($t['form_phone']) ?></label><input name="phone" maxlength="40" value="<?= e($_POST['phone']??'') ?>"></div>
<button class="btn btn-red" type="button" data-next style="width:100%"><?= e($t['next']) ?> ←</button></div>
<div class="form-step">
<div class="frow"><div class="field"><label><?= e($t['form_type']) ?></label><select id="ptype" name="project_type">
<?php foreach(['vision','robotics','automation','software','other'] as $ty): ?><option value="<?= $ty ?>" <?= (($_POST['project_type']??'')===$ty)?'selected':'' ?>><?= e($t['type_'.$ty]) ?></option><?php endforeach; ?></select></div>
<div class="field"><label><?= e($t['budget_select']) ?></label><select id="budgetSelect">
<option value="">—</option><option>$500 – $1,000</option><option>$1,000 – $3,000</option><option>$3,000 – $10,000</option><option>$10,000+</option></select></div></div>
<div class="field"><label><?= e($t['form_budget']) ?></label><input id="budget" name="budget" maxlength="80" value="<?= e($_POST['budget']??'') ?>"></div>
<div style="display:flex;gap:10px"><button class="btn btn-ghost" type="button" data-prev><?= e($t['back']) ?></button>
<button class="btn btn-red" type="button" data-next style="flex:1"><?= e($t['next']) ?> ←</button></div></div>
<div class="form-step">
<div class="field"><label><?= e($t['form_message']) ?> *</label><textarea name="message" rows="5" required><?= e($_POST['message']??'') ?></textarea></div>
<div style="display:flex;gap:10px"><button class="btn btn-ghost" type="button" data-prev><?= e($t['back']) ?></button>
<button class="btn btn-red" type="submit" style="flex:1"><?= e($t['form_send']) ?></button></div></div>
</form>
<script>document.getElementById('budgetSelect').addEventListener('change',function(){if(this.value)document.getElementById('budget').value=this.value});</script>
</div></div></section>
<?php };

require __DIR__ . '/includes/header.php';
$order=array_keys($sections);
usort($order, fn($a,$b)=>cf_num('section_'.$a.'_order',99)<=>cf_num('section_'.$b.'_order',99));
$renderedEvents=false;
foreach ($order as $name) {
    if ($name==='courses') continue; // combined with events section
    if (!cf_bool('section_'.$name.'_visible',true)) continue;
    $sections[$name]();
}
require __DIR__ . '/includes/footer.php';
