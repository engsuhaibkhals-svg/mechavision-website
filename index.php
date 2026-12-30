<?php
require_once __DIR__ . '/includes/functions.php';

$lang = current_lang();
$t = load_lang($lang);

/* ---------- project-request form ---------- */
$formError = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $type    = $_POST['project_type'] ?? 'other';
    $budget  = trim($_POST['budget'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $types   = ['vision', 'robotics', 'automation', 'software', 'other'];

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $message === '' || !in_array($type, $types, true)) {
        $formError = true;
    } else {
        $stmt = db()->prepare(
            'INSERT INTO messages (name, email, phone, project_type, budget, message) VALUES (?,?,?,?,?,?)'
        );
        $stmt->execute([$name, $email, $phone, $type, $budget, $message]);
        flash('ok', $t['form_success']);
        header('Location: index.php?lang=' . $lang . '#contact');
        exit;
    }
}
$flash = take_flash();

$services = db()->query('SELECT * FROM services WHERE is_active=1 ORDER BY sort_order, id')->fetchAll();
$projects = db()->query('SELECT * FROM projects WHERE is_active=1 ORDER BY sort_order, id')->fetchAll();
$team     = db()->query('SELECT * FROM team WHERE is_active=1 ORDER BY sort_order, id')->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<section class="hero" id="home">
  <div class="wrap">
    <div class="eye-zone">
      <div class="eye-frame">
        <div class="eye" id="eye">
          <div class="iris" id="iris"><span class="glint"></span></div>
          <div class="scan"></div>
          <div class="lid top"></div>
          <div class="lid bottom"></div>
        </div>
      </div>
      <p class="eye-hint">◉ <?= e($t['hero_eye_hint']) ?></p>
    </div>
    <p class="kicker"><?= e($t['hero_kicker']) ?></p>
    <h1><?= e($t['hero_title']) ?></h1>
    <p class="sub"><?= e($t['hero_sub']) ?></p>
    <div class="hero-cta">
      <a class="btn btn-red" href="#contact"><?= e($t['hero_cta1']) ?></a>
      <a class="btn btn-ghost" href="#projects"><?= e($t['hero_cta2']) ?></a>
    </div>
  </div>
</section>

<section id="about">
  <div class="wrap reveal">
    <div class="sec-head"><p class="kicker">◉</p><h2><?= e($t['about_title']) ?></h2></div>
    <p class="about-box"><?= e($t['about_text']) ?></p>
    <div class="stats" style="margin-top:52px">
      <div class="stat"><b><?= e(setting('stat_projects', (string)count($projects))) ?></b><span><?= e($t['stats_projects']) ?></span></div>
      <div class="stat"><b><?= count($team) ?></b><span><?= e($t['stats_team']) ?></span></div>
      <div class="stat"><b><?= count($services) ?></b><span><?= e($t['stats_services']) ?></span></div>
      <div class="stat"><b>3</b><span><?= e($t['stats_languages']) ?></span></div>
    </div>
  </div>
</section>

<section id="services" style="background:var(--bg2)">
  <div class="wrap">
    <div class="sec-head reveal"><p class="kicker">⚙</p><h2><?= e($t['services_title']) ?></h2><p><?= e($t['services_sub']) ?></p></div>
    <div class="grid grid-4">
      <?php foreach ($services as $s): ?>
      <article class="card reveal">
        <div class="icon"><?= e($s['icon']) ?></div>
        <h3><?= e(field($s, 'title', $lang)) ?></h3>
        <p><?= e(field($s, 'desc', $lang)) ?></p>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section id="projects">
  <div class="wrap">
    <div class="sec-head reveal"><p class="kicker">⬡</p><h2><?= e($t['projects_title']) ?></h2><p><?= e($t['projects_sub']) ?></p></div>
    <div class="grid grid-2">
      <?php foreach ($projects as $p): ?>
      <article class="card reveal">
        <p class="cat"><?= e($p['category']) ?></p>
        <h3><?= e(field($p, 'title', $lang)) ?></h3>
        <p><?= e(field($p, 'desc', $lang)) ?></p>
        <p style="margin-top:16px"><span class="badge <?= e($p['status']) ?>"><?= e($t['status_' . $p['status']]) ?></span></p>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section id="process" style="background:var(--bg2)">
  <div class="wrap">
    <div class="sec-head reveal"><p class="kicker">◉ → ⚙</p><h2><?= e($t['process_title']) ?></h2></div>
    <div class="grid grid-4" style="grid-template-columns:repeat(auto-fit,minmax(260px,1fr))">
      <?php for ($i = 1; $i <= 3; $i++): ?>
      <article class="card reveal">
        <div class="process-num">0<?= $i ?></div>
        <h3><?= e($t['process_' . $i . '_t']) ?></h3>
        <p><?= e($t['process_' . $i . '_d']) ?></p>
      </article>
      <?php endfor; ?>
    </div>
  </div>
</section>

<section id="team">
  <div class="wrap">
    <div class="sec-head reveal"><p class="kicker">⬡</p><h2><?= e($t['team_title']) ?></h2><p><?= e($t['team_sub']) ?></p></div>
    <div class="grid grid-4">
      <?php foreach ($team as $m): ?>
      <article class="card team-card reveal">
        <div class="avatar"><?= e(function_exists('mb_substr') ? mb_substr($m['name'], 0, 1) : substr($m['name'], 0, 1)) ?></div>
        <h3><?= e($m['name']) ?></h3>
        <p class="role"><?= e(field($m, 'role', $lang)) ?></p>
        <?php if (field($m, 'bio', $lang) !== ''): ?><p><?= e(field($m, 'bio', $lang)) ?></p><?php endif; ?>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section id="faq" style="background:var(--bg2)">
  <div class="wrap" style="max-width:820px">
    <div class="sec-head reveal"><h2><?= e($t['faq_title']) ?></h2></div>
    <?php for ($i = 1; $i <= 3; $i++): ?>
    <details class="reveal"><summary><?= e($t['faq_' . $i . '_q']) ?></summary><p><?= e($t['faq_' . $i . '_a']) ?></p></details>
    <?php endfor; ?>
  </div>
</section>

<section id="contact">
  <div class="wrap">
    <div class="sec-head reveal"><p class="kicker">◉</p><h2><?= e($t['contact_title']) ?></h2><p><?= e($t['contact_sub']) ?></p></div>
    <div class="form-box reveal">
      <?php if ($flash): ?><div class="alert ok"><?= e($flash['msg']) ?></div><?php endif; ?>
      <?php if ($formError): ?><div class="alert err"><?= e($t['form_error']) ?></div><?php endif; ?>
      <form method="post" action="index.php?lang=<?= e($lang) ?>#contact">
        <?= csrf_field() ?>
        <div class="frow">
          <div class="field"><label for="name"><?= e($t['form_name']) ?> *</label>
            <input id="name" name="name" required maxlength="120" value="<?= e($_POST['name'] ?? '') ?>"></div>
          <div class="field"><label for="email"><?= e($t['form_email']) ?> *</label>
            <input id="email" name="email" type="email" required maxlength="160" value="<?= e($_POST['email'] ?? '') ?>"></div>
        </div>
        <div class="frow">
          <div class="field"><label for="phone"><?= e($t['form_phone']) ?></label>
            <input id="phone" name="phone" maxlength="40" value="<?= e($_POST['phone'] ?? '') ?>"></div>
          <div class="field"><label for="ptype"><?= e($t['form_type']) ?></label>
            <select id="ptype" name="project_type">
              <?php foreach (['vision', 'robotics', 'automation', 'software', 'other'] as $ty): ?>
              <option value="<?= $ty ?>" <?= (($_POST['project_type'] ?? '') === $ty) ? 'selected' : '' ?>><?= e($t['type_' . $ty]) ?></option>
              <?php endforeach; ?>
            </select></div>
        </div>
        <div class="field"><label for="budget"><?= e($t['form_budget']) ?></label>
          <input id="budget" name="budget" maxlength="80" value="<?= e($_POST['budget'] ?? '') ?>"></div>
        <div class="field"><label for="message"><?= e($t['form_message']) ?> *</label>
          <textarea id="message" name="message" rows="5" required><?= e($_POST['message'] ?? '') ?></textarea></div>
        <button class="btn btn-red" type="submit" style="width:100%"><?= e($t['form_send']) ?></button>
      </form>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
