<?php
require_once __DIR__ . '/includes/auth.php'; require_admin();
if(isset($_GET['print'])){
 $st=db()->prepare('SELECT * FROM invoices WHERE id=?');$st->execute([(int)$_GET['print']]);$inv=$st->fetch();
 if(!$inv)die('404'); $items=json_decode($inv['items'],true)?:[]; ?>
<!DOCTYPE html><html lang="ku" dir="rtl"><head><meta charset="UTF-8"><title><?= e($inv['number']) ?></title>
<style>body{font-family:Tahoma,Arial,sans-serif;color:#111;max-width:800px;margin:40px auto;padding:0 24px;line-height:1.8}
h1{border-bottom:4px solid #e8102e;padding-bottom:12px}table{width:100%;border-collapse:collapse}
th,td{border-bottom:1px solid #ddd;padding:10px;text-align:start}.total{font-size:1.4rem;font-weight:900}
@media print{button{display:none}}</style></head><body>
<p><b>MECHAVISION</b> — We build machines that see · <?= e(cf('contact_email','en',setting('email'))) ?></p>
<h1><?= $inv['kind']==='invoice'?'پسوڵە':'نرخنامە' ?> <?= e($inv['number']) ?></h1>
<p><b>کڕیار:</b> <?= e($inv['client_name']) ?> <?= e($inv['client_email']) ?><br>
<b>بەروار:</b> <?= e(date('Y-m-d',strtotime($inv['created_at']))) ?> · <b>دۆخ:</b> <?= e($inv['status']) ?></p>
<table><tr><th>بەند</th><th>ژمارە</th><th>نرخ</th><th>کۆ</th></tr>
<?php foreach($items as $it): ?><tr><td><?= e($it['name']) ?></td><td><?= e($it['qty']) ?></td>
<td><?= number_format((float)$it['price'],2) ?></td><td><?= number_format((float)$it['qty']*(float)$it['price'],2) ?></td></tr><?php endforeach; ?></table>
<p>کۆی سەرەتایی: <?= number_format((float)$inv['subtotal'],2) ?> <?= e($inv['currency']) ?><br>
داشکاندن: <?= (int)$inv['discount_percent'] ?>%</p>
<p class="total">کۆی گشتی: <?= number_format((float)$inv['total'],2) ?> <?= e($inv['currency']) ?></p>
<?php if($inv['notes']): ?><p><?= nl2br(e($inv['notes'])) ?></p><?php endif; ?>
<button onclick="window.print()">چاپ بکە</button></body></html>
<?php exit; }
if($_SERVER['REQUEST_METHOD']==='POST'){csrf_check();$a=$_POST['action']??'';
 if($a==='delete'){db()->prepare('DELETE FROM invoices WHERE id=?')->execute([(int)$_POST['id']]);flash('ok','سڕایەوە.');}
 elseif($a==='status'){db()->prepare('UPDATE invoices SET status=? WHERE id=?')->execute([$_POST['status']??'draft',(int)$_POST['id']]);flash('ok','دۆخەکە گۆڕدرا.');}
 else{
  $items=[];$sub=0;
  foreach($_POST['item_name']??[] as $i=>$name){$name=trim($name);if($name==='')continue;
   $qty=max(1,(float)($_POST['item_qty'][$i]??1));$price=max(0,(float)($_POST['item_price'][$i]??0));
   $items[]=['name'=>$name,'qty'=>$qty,'price'=>$price];$sub+=$qty*$price;}
  $disc=max(0,min(100,(int)($_POST['discount_percent']??0)));$total=$sub*(1-$disc/100);
  $kind=in_array($_POST['kind']??'',['invoice','quotation'],true)?$_POST['kind']:'invoice';
  $number=($kind==='invoice'?'INV-':'QT-').date('Ymd').'-'.strtoupper(substr(bin2hex(random_bytes(3)),0,6));
  if(trim($_POST['client_name']??'')===''||!$items)flash('err','ناوی کڕیار و لانیکەم یەک بەند پێویستە.');
  else{db()->prepare('INSERT INTO invoices (number,kind,client_name,client_email,items,subtotal,discount_percent,total,currency,notes) VALUES (?,?,?,?,?,?,?,?,?,?)')
   ->execute([$number,$kind,trim($_POST['client_name']),trim($_POST['client_email']??''),json_encode($items,JSON_UNESCAPED_UNICODE),$sub,$disc,$total,trim($_POST['currency']??'USD'),trim($_POST['notes']??'')]);
   log_activity('invoice_create',$number);flash('ok','دروست کرا: '.$number);}
 }
 header('Location: invoices.php');exit;}
$rows=db()->query('SELECT * FROM invoices ORDER BY id DESC')->fetchAll();
admin_header('پسوڵە و نرخنامەکان'); ?>
<form class="box" method="post"><?= csrf_field() ?>
<h2 style="margin-top:0">پسوڵە / نرخنامەی نوێ</h2>
<div class="frow">
<div class="field"><label>جۆر</label><select name="kind"><option value="invoice">پسوڵە</option><option value="quotation">نرخنامە</option></select></div>
<div class="field"><label>ناوی کڕیار *</label><input name="client_name" required value="<?= e($_GET['client']??'') ?>"></div>
<div class="field"><label>ئیمەیڵی کڕیار</label><input name="client_email" type="email" value="<?= e($_GET['email']??'') ?>"></div></div>
<div id="items">
<?php for($i=0;$i<3;$i++): ?><div class="frow item-row">
<div class="field"><label>بەند</label><input name="item_name[]" placeholder="سیستەمی بینین"></div>
<div class="field"><label>ژمارە</label><input name="item_qty[]" type="number" step="0.01" value="1"></div>
<div class="field"><label>نرخ</label><input name="item_price[]" type="number" step="0.01" value="0"></div></div><?php endfor; ?>
</div>
<button class="btn small ghost" type="button" onclick="var r=document.querySelector('.item-row').cloneNode(true);r.querySelectorAll('input').forEach(function(i){i.value=i.name==='item_qty[]'?'1':''});document.getElementById('items').appendChild(r)">+ بەندی تر</button>
<div class="frow" style="margin-top:16px">
<div class="field"><label>داشکاندن %</label><input name="discount_percent" type="number" min="0" max="100" value="0"></div>
<div class="field"><label>دراو</label><select name="currency"><option>USD</option><option>IQD</option></select></div>
<div class="field"><label>تێبینی</label><input name="notes"></div></div>
<button class="btn" type="submit">دروست بکە</button></form>
<table><tr><th>ژمارە</th><th>جۆر</th><th>کڕیار</th><th>کۆ</th><th>دۆخ</th><th>بەروار</th><th>کردار</th></tr>
<?php foreach($rows as $r): ?><tr><td><?= e($r['number']) ?></td><td><?= $r['kind']==='invoice'?'پسوڵە':'نرخنامە' ?></td>
<td><?= e($r['client_name']) ?></td><td><?= number_format((float)$r['total'],2) ?> <?= e($r['currency']) ?></td>
<td><form method="post" style="display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="action" value="status">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><select name="status" style="width:auto">
<?php foreach(['draft'=>'ڕەشنووس','sent'=>'نێردراو','paid'=>'پارەدراو','cancelled'=>'هەڵوەشاوە'] as $k=>$l): ?>
<option value="<?= $k ?>" <?= $r['status']===$k?'selected':'' ?>><?= $l ?></option><?php endforeach; ?></select>
<button class="btn small" type="submit">هەڵبگرە</button></form></td>
<td><?= e(date('Y-m-d',strtotime($r['created_at']))) ?></td>
<td style="white-space:nowrap"><a class="btn small" href="invoices.php?print=<?= (int)$r['id'] ?>" target="_blank">چاپ</a>
<form method="post" style="display:inline" onsubmit="return confirm('بسڕمەوە؟')"><?= csrf_field() ?>
<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<button class="btn small danger">بسڕەوە</button></form></td></tr><?php endforeach; ?></table>
<?php admin_footer(); ?>