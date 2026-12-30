<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $action = $_POST['action'] ?? 'save';
    if ($action === 'add_field') {
        $key = preg_replace('/[^a-z0-9_]/', '_', strtolower(trim($_POST['new_key'] ?? '')));
        $type = in_array($_POST['new_type'] ?? '', ['text','textarea','number','color','image','url','boolean','select'], true) ? $_POST['new_type'] : 'text';
        if ($key === '') flash('err','کلیل (key) پێویستە — تەنها پیتی ئینگلیزی بچووک و _');
        else {
            try {
                db()->prepare('INSERT INTO custom_fields (field_key,group_name,field_type,label,value_ku,value_ar,value_en,options,sort_order,is_system) VALUES (?,?,?,?,?,?,?,?,?,0)')
                    ->execute([$key, trim($_POST['new_group'] ?? 'general') ?: 'general', $type,
                        trim($_POST['new_label'] ?? $key), trim($_POST['new_ku'] ?? ''), trim($_POST['new_ar'] ?? ''),
                        trim($_POST['new_en'] ?? ''), trim($_POST['new_options'] ?? ''), 999]);
                log_activity('custom_field_add', $key); flash('ok','فیڵدەکە زیاد کرا: '.$key.' — لە تێمپلەیتدا بە cf(\''.$key.'\') بەکاری بهێنە.');
            } catch (Throwable $ex) { flash('err','ئەم کلیلە هەیە یان هەڵەیەک ڕوویدا.'); }
        }
    } elseif ($action === 'delete_field') {
        $id = (int)$_POST['id'];
        $st = db()->prepare('SELECT * FROM custom_fields WHERE id=?'); $st->execute([$id]); $f = $st->fetch();
        if ($f && !$f['is_system']) {
            if ($f['field_type'] === 'image') delete_uploaded_image($f['value_en'] ?? '');
            db()->prepare('DELETE FROM custom_fields WHERE id=?')->execute([$id]);
            log_activity('custom_field_delete', $f['field_key']); flash('ok','فیڵدەکە سڕایەوە.');
        } else flash('err','فیڵدی سیستەم ناسڕدرێتەوە.');
    } else {
        $fields = db()->query('SELECT * FROM custom_fields')->fetchAll();
        $upd = db()->prepare('UPDATE custom_fields SET value_ku=?,value_ar=?,value_en=? WHERE id=?');
        foreach ($fields as $f) {
            $id = (int)$f['id'];
            if ($f['field_type'] === 'boolean') {
                $v = isset($_POST['f_'.$id.'_en']) ? '1' : '0';
                $upd->execute([$v,$v,$v,$id]);
            } elseif ($f['field_type'] === 'image') {
                $err = null;
                $path = handle_image_upload('f_'.$id.'_file', $f['value_en'] ?? '', $err);
                $typed = trim($_POST['f_'.$id.'_en'] ?? '');
                if ($typed !== '' && $typed !== ($f['value_en'] ?? '')) $path = $typed;
                if ($err) flash('err', $f['field_key'].': '.$err);
                $upd->execute([$path,$path,$path,$id]);
            } elseif (in_array($f['field_type'], ['color','number','url','select'], true) && !isset($_POST['f_'.$id.'_ku'])) {
                $v = trim($_POST['f_'.$id.'_en'] ?? '');
                $upd->execute([$v,$v,$v,$id]);
            } else {
                $upd->execute([trim($_POST['f_'.$id.'_ku'] ?? ''), trim($_POST['f_'.$id.'_ar'] ?? ''), trim($_POST['f_'.$id.'_en'] ?? ''), $id]);
            }
        }
        log_activity('site_editor_save', count($fields).' fields');
        if (!isset($_SESSION['flash'])) flash('ok','هەموو گۆڕانکارییەکان هەڵگیران — وێبسایتەکە نوێ بووەوە.');
    }
    header('Location: site-editor.php' . (isset($_GET['q']) ? '?q='.urlencode($_GET['q']) : '')); exit;
}

$q = trim($_GET['q'] ?? '');
$fields = db()->query('SELECT * FROM custom_fields ORDER BY group_name, sort_order, id')->fetchAll();
if ($q !== '') $fields = array_values(array_filter($fields, fn($f) =>
    stripos($f['field_key'],$q)!==false || stripos($f['label'],$q)!==false || stripos($f['group_name'],$q)!==false ||
    stripos($f['value_ku']??'',$q)!==false || stripos($f['value_en']??'',$q)!==false));
$groups = [];
foreach ($fields as $f) $groups[$f['group_name']][] = $f;
$groupLabels = ['brand'=>'براند','design'=>'دیزاین و ڕەنگ','announcement'=>'شریتی ئاگاداری','hero'=>'بەشی سەرەکی (Hero)',
 'about'=>'دەربارە','stats'=>'ئامارەکان','sections'=>'ناونیشانی بەشەکان','process'=>'ڕێبازەکەمان','faq'=>'پرسیارە باوەکان',
 'contact'=>'پەیوەندی','social'=>'سۆشیال میدیا','footer'=>'فووتەر','seo'=>'SEO','section_visibility'=>'بینینی بەشەکان (پیشاندان/شاردنەوە)',
 'section_order'=>'ڕیزبەندی بەشەکان','general'=>'گشتی'];
admin_header('🎨 دەستکاری سایت — هەموو شتێک لە ئێرە');
?>
<p style="color:var(--muted);margin-bottom:18px">هەر دەق و ڕەنگ و وێنەیەکی سایتەکە لێرە دەستکاری بکە بە هەر سێ زمانەکە. دوای هەڵگرتن،
<a href="../index.php" target="_blank">وێبسایتەکە بکەرەوە ↗</a> و گۆڕانکارییەکە ببینە.</p>
<form method="get" style="display:flex;gap:10px;margin-bottom:22px">
<input name="q" value="<?= e($q) ?>" placeholder="گەڕان لە فیڵدەکاندا… (hero, color, footer)">
<button class="btn" type="submit">بگەڕێ</button>
<?php if($q!==''): ?><a class="btn ghost" href="site-editor.php">هەمووی پیشان بدە</a><?php endif; ?>
</form>

<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<?php foreach ($groups as $gname => $gfields): ?>
<div class="group-box"><h2><?= e($groupLabels[$gname] ?? $gname) ?> <small style="color:var(--muted)">(<?= count($gfields) ?>)</small></h2>
<?php foreach ($gfields as $f): $id=(int)$f['id']; ?>
<div class="cf-row">
<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
<span class="cf-label"><?= e($f['label']) ?></span>
<span class="cf-key"><?= e($f['field_key']) ?> · <?= e($f['field_type']) ?><?= $f['is_system']?' · system':' · custom' ?></span>
</div>
<?php if ($f['field_type']==='boolean'): ?>
<label class="switch" style="margin-top:10px"><input type="checkbox" name="f_<?= $id ?>_en" style="width:auto" <?= in_array(strtolower((string)$f['value_en']),['1','true','yes','on'],true)?'checked':'' ?>> چالاک / پیشان بدرێت</label>
<?php elseif ($f['field_type']==='color'): ?>
<div style="display:flex;gap:12px;align-items:center;margin-top:10px">
<input type="color" name="f_<?= $id ?>_en" value="<?= e(preg_match('/^#[0-9a-fA-F]{6}$/',$f['value_en']??'')?$f['value_en']:'#e8102e') ?>" style="width:90px">
<span style="direction:ltr"><?= e($f['value_en']) ?></span></div>
<?php elseif ($f['field_type']==='image'): ?>
<div style="margin-top:10px"><?php if(!empty($f['value_en'])): ?><img class="thumb" src="../<?= e($f['value_en']) ?>" alt=""><br><?php endif; ?>
<input type="file" name="f_<?= $id ?>_file" accept="image/jpeg,image/png,image/webp,image/gif">
<input name="f_<?= $id ?>_en" value="<?= e($f['value_en']) ?>" placeholder="یان ڕێڕەوی وێنە بنووسە" style="margin-top:8px;direction:ltr;text-align:left"></div>
<?php elseif (in_array($f['field_type'],['number','url','select'],true)): ?>
<div style="margin-top:10px"><?php if($f['field_type']==='select'&&$f['options']!==''): ?>
<select name="f_<?= $id ?>_en"><?php foreach(explode('|',$f['options']) as $opt): ?>
<option value="<?= e(trim($opt)) ?>" <?= trim($opt)===$f['value_en']?'selected':'' ?>><?= e(trim($opt)) ?></option><?php endforeach; ?></select>
<?php else: ?><input type="<?= $f['field_type']==='number'?'number':'text' ?>" name="f_<?= $id ?>_en" value="<?= e($f['value_en']) ?>"><?php endif; ?></div>
<?php else: ?>
<div class="field-grid" style="margin-top:10px">
<?php foreach([['ku','کوردی'],['ar','العربية'],['en','English']] as [$lc,$ll]): ?>
<div class="field" style="margin:0"><label><?= $ll ?></label>
<?php if($f['field_type']==='textarea'): ?><textarea name="f_<?= $id ?>_<?= $lc ?>" rows="3"><?= e($f['value_'.$lc]) ?></textarea>
<?php else: ?><input name="f_<?= $id ?>_<?= $lc ?>" value="<?= e($f['value_'.$lc]) ?>"><?php endif; ?></div>
<?php endforeach; ?></div>
<?php endif; ?>
<?php if(!$f['is_system']): ?>
<button class="btn small danger" type="submit" form="delfield<?= $id ?>" style="margin-top:10px">ئەم فیڵدە بسڕەوە</button>
<?php endif; ?>
</div>
<?php endforeach; ?></div>
<?php endforeach; ?>
<button class="btn" type="submit" style="position:sticky;bottom:18px;padding:14px 42px;font-size:1.05rem">💾 هەمووی هەڵبگرە</button>
</form>
<?php foreach($fields as $f): if(!$f['is_system']): ?>
<form method="post" id="delfield<?= (int)$f['id'] ?>" onsubmit="return confirm('فیڵدەکە بسڕمەوە؟')"><?= csrf_field() ?>
<input type="hidden" name="action" value="delete_field"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"></form>
<?php endif; endforeach; ?>

<form class="box" method="post" style="margin-top:30px"><?= csrf_field() ?><input type="hidden" name="action" value="add_field">
<h2 style="margin-top:0">➕ فیڵدی نوێی خۆت زیاد بکە</h2>
<p style="color:var(--muted)">دوای زیادکردن، لە هەر تێمپلەیتێکدا بە <code style="direction:ltr">&lt;?= e(cf('my_key')) ?&gt;</code> یان <code style="direction:ltr">&lt;?= e(field('my_key')) ?&gt;</code> بەکاری بهێنە.</p>
<div class="frow">
<div class="field"><label>کلیل (key) — ئینگلیزی</label><input name="new_key" required placeholder="my_banner_text" style="direction:ltr;text-align:left"></div>
<div class="field"><label>گرووپ</label><input name="new_group" value="general"></div>
<div class="field"><label>جۆر</label><select name="new_type">
<option value="text">دەق</option><option value="textarea">دەقی درێژ</option><option value="number">ژمارە</option>
<option value="color">ڕەنگ</option><option value="image">وێنە</option><option value="url">لینک</option>
<option value="boolean">بەڵێ/نا</option><option value="select">هەڵبژاردن</option></select></div></div>
<div class="field"><label>ناونیشان (label)</label><input name="new_label"></div>
<div class="field-grid">
<div class="field"><label>بەها (کوردی)</label><input name="new_ku"></div>
<div class="field"><label>القيمة (عربي)</label><input name="new_ar"></div>
<div class="field"><label>Value (English)</label><input name="new_en"></div></div>
<div class="field"><label>هەڵبژاردنەکان بۆ select (بە | جیابکەرەوە)</label><input name="new_options" placeholder="a|b|c"></div>
<button class="btn" type="submit">فیڵدەکە زیاد بکە</button>
</form>
<?php admin_footer(); ?>
