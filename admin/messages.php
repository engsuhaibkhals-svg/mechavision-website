<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();
if (($_GET['export']??'')==='csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="mechavision-messages.csv"');
    echo "\xEF\xBB\xBF"; $out=fopen('php://output','w');
    fputcsv($out,['id','name','email','phone','type','budget','status','message','created_at']);
    foreach(db()->query('SELECT * FROM messages WHERE deleted_at IS NULL ORDER BY id DESC') as $r)
        fputcsv($out,[$r['id'],$r['name'],$r['email'],$r['phone'],$r['project_type'],$r['budget'],$r['status'],$r['message'],$r['created_at']]);
    fclose($out); exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check(); $a=$_POST['action']??'';
    if($a==='delete'){db()->prepare('UPDATE messages SET deleted_at=NOW() WHERE id=?')->execute([(int)$_POST['id']]);log_activity('message_delete',(string)$_POST['id']);flash('ok','سڕایەوە.');}
    elseif($a==='bulk_delete'){foreach(array_map('intval',$_POST['ids']??[]) as $id)db()->prepare('UPDATE messages SET deleted_at=NOW() WHERE id=?')->execute([$id]);flash('ok','هەڵبژێردراوەکان سڕانەوە.');}
    elseif($a==='status'){
        $status=in_array($_POST['status']??'',['new','reviewing','accepted','in_progress','done','rejected'],true)?$_POST['status']:'new';
        db()->prepare('UPDATE messages SET status=?,is_read=1 WHERE id=?')->execute([$status,(int)$_POST['id']]);
        log_activity('message_status',$_POST['id'].': '.$status); flash('ok','دۆخەکە گۆڕدرا — کڕیارەکە لە پۆرتاڵەکەیدا دەیبینێت.');
        header('Location: messages.php?id='.(int)$_POST['id']); exit;
    } elseif($a==='reply'){
        $body=trim($_POST['body']??'');
        if($body!==''){db()->prepare("INSERT INTO client_messages (message_id,sender,body) VALUES (?,'admin',?)")->execute([(int)$_POST['id'],$body]);
        log_activity('message_reply',(string)$_POST['id']);flash('ok','وەڵامەکە نێردرا بۆ پۆرتاڵی کڕیار.');}
        header('Location: messages.php?id='.(int)$_POST['id']); exit;
    }
    header('Location: messages.php'); exit;
}
$view=null;
if(isset($_GET['id'])){$st=db()->prepare('SELECT * FROM messages WHERE id=?');$st->execute([(int)$_GET['id']]);$view=$st->fetch()?:null;
 if($view&&!$view['is_read']){db()->prepare('UPDATE messages SET is_read=1 WHERE id=?')->execute([(int)$view['id']]);$view['is_read']=1;}}
$filter=$_GET['status']??'';
$sql='SELECT * FROM messages WHERE deleted_at IS NULL'.($filter?' AND status='.db()->quote($filter):'').' ORDER BY id DESC';
$rows=db()->query($sql)->fetchAll();
admin_header('داواکاری پڕۆژەکان — پایپلاین');
?>
<p style="margin-bottom:16px">
<a class="btn small ghost" href="messages.php">هەمووی</a>
<?php foreach(['new'=>'نوێ','reviewing'=>'پێداچوونەوە','accepted'=>'قبوڵکراو','in_progress'=>'جێبەجێکردن','done'=>'تەواو'] as $k=>$l): ?>
<a class="btn small <?= $filter===$k?'':'ghost' ?>" href="messages.php?status=<?= $k ?>"><?= $l ?></a><?php endforeach; ?>
<a class="btn small" href="messages.php?export=csv">⬇ CSV</a></p>
<?php if($view): $thread=db()->prepare('SELECT * FROM client_messages WHERE message_id=? ORDER BY id');$thread->execute([(int)$view['id']]);$thread=$thread->fetchAll(); ?>
<div class="card" style="margin-bottom:26px">
<h2 style="margin-top:0">#<?= (int)$view['id'] ?> <?= e($view['name']) ?></h2>
<p><b>ئیمەیڵ:</b> <a href="mailto:<?= e($view['email']) ?>"><?= e($view['email']) ?></a>
<?php if($view['phone']!==''): ?> · <b>تەلەفۆن:</b> <?= e($view['phone']) ?><?php endif; ?>
· <b>جۆر:</b> <?= e($view['project_type']) ?><?php if($view['budget']!==''): ?> · <b>بودجە:</b> <?= e($view['budget']) ?><?php endif; ?>
· <?= e($view['created_at']) ?><?= $view['user_id']?' · کڕیاری تۆمارکراو':'' ?></p>
<div class="bar-track" style="margin:14px 0"><div class="bar-fill" style="width:<?= progress_for_status($view['status']) ?>%"></div></div>
<p style="white-space:pre-wrap"><?= e($view['message']) ?></p>
<form method="post" style="display:flex;gap:10px;margin-top:18px;flex-wrap:wrap"><?= csrf_field() ?>
<input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
<select name="status" style="width:auto"><?php foreach(['new'=>'نوێ','reviewing'=>'لە پێداچوونەوەدا','accepted'=>'قبوڵکراو','in_progress'=>'لە جێبەجێکردندا','done'=>'تەواو','rejected'=>'داخراو'] as $k=>$l): ?>
<option value="<?= $k ?>" <?= $view['status']===$k?'selected':'' ?>><?= $l ?></option><?php endforeach; ?></select>
<button class="btn" type="submit">دۆخەکە بگۆڕە</button>
<a class="btn ghost" href="invoices.php?client=<?= urlencode($view['name']) ?>&email=<?= urlencode($view['email']) ?>">پسوڵە دروست بکە</a></form>
<h3>نامەکان لەگەڵ کڕیار</h3>
<?php foreach($thread as $m): ?><p style="margin:10px 0;padding:12px;border:1px solid var(--line);border-radius:12px">
<b><?= $m['sender']==='admin'?'تۆ':'کڕیار' ?></b> <small style="color:var(--muted)"><?= e($m['created_at']) ?></small><br><?= nl2br(e($m['body'])) ?></p><?php endforeach; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reply"><input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
<div class="field"><textarea name="body" rows="3" required placeholder="وەڵامەکەت بۆ کڕیار…"></textarea></div>
<button class="btn" type="submit">وەڵام بنێرە</button></form>
</div><?php endif; ?>
<form method="post" onsubmit="return confirm('هەڵبژێردراوەکان بسڕمەوە؟')"><?= csrf_field() ?><input type="hidden" name="action" value="bulk_delete">
<div class="bulk-bar"><button class="btn small danger" type="submit">سڕینەوەی هەڵبژێردراوەکان</button></div>
<table><tr><th></th><th>ناو</th><th>ئیمەیڵ</th><th>جۆر</th><th>دۆخ</th><th>بەروار</th><th>کردار</th></tr>
<?php foreach($rows as $r): ?><tr class="<?= $r['is_read']?'':'unread' ?>">
<td><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" style="width:auto"></td>
<td><?= e($r['name']) ?></td><td><?= e($r['email']) ?></td><td><?= e($r['project_type']) ?></td><td><?= e($r['status']) ?></td><td><?= e($r['created_at']) ?></td>
<td><a class="btn small ghost" href="messages.php?id=<?= (int)$r['id'] ?>">بکەرەوە</a></td></tr><?php endforeach; ?></table></form>
<?php admin_footer(); ?>