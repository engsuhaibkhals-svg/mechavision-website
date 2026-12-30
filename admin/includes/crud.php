<?php
require_once __DIR__ . '/auth.php';
require_admin();

/** Generic CRUD. $cfg: table,title,fields[[name,label,type,options?]],list[[col,label]],soft(bool),slug_from? */
function run_crud(array $cfg): void
{
    $table=$cfg['table']; $fields=$cfg['fields']; $soft=$cfg['soft']??true;
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        csrf_check(); $action=$_POST['action']??'';
        if ($action==='bulk_delete') {
            $ids=array_map('intval',$_POST['ids']??[]);
            foreach($ids as $id){
                if($soft&&column_exists($table,'deleted_at')) db()->prepare("UPDATE $table SET deleted_at=NOW() WHERE id=?")->execute([$id]);
                else db()->prepare("DELETE FROM $table WHERE id=?")->execute([$id]);
            }
            log_activity('bulk_delete',"$table: ".implode(',',$ids));
            flash('ok',count($ids).' تۆمار سڕایەوە (لە سەبەتەدایە).');
        } elseif ($action==='delete') {
            $id=(int)$_POST['id'];
            $st=db()->prepare("SELECT * FROM $table WHERE id=?");$st->execute([$id]);$row=$st->fetch();
            if($soft&&column_exists($table,'deleted_at')) db()->prepare("UPDATE $table SET deleted_at=NOW() WHERE id=?")->execute([$id]);
            else { foreach($fields as $f) if($f[2]==='image'&&$row) delete_uploaded_image($row[$f[0]]??'');
                   db()->prepare("DELETE FROM $table WHERE id=?")->execute([$id]); }
            log_activity('delete',"$table #$id"); flash('ok','سڕایەوە.');
        } else {
            $data=[];$err=null;$existing=[];
            if($action==='update'){ $st=db()->prepare("SELECT * FROM $table WHERE id=?");$st->execute([(int)$_POST['id']]);$existing=$st->fetch()?:[]; }
            foreach($fields as $f){
                [$name,$label,$type]=$f;
                if($type==='checkbox') $data[$name]=isset($_POST[$name])?1:0;
                elseif($type==='number') $data[$name]=(int)($_POST[$name]??0);
                elseif($type==='image'){ $data[$name]=handle_image_upload($name,$existing[$name]??'',$err); }
                else $data[$name]=trim($_POST[$name]??'');
            }
            if(!empty($cfg['slug_from'])&&column_exists($table,'slug')){
                $base=$data[$cfg['slug_from']]??''; if(($data['slug']??'')==='') $data['slug']=slugify($base);
                $slug=$data['slug'];$i=2;
                while(true){$st=db()->prepare("SELECT id FROM $table WHERE slug=?".($action==='update'?' AND id<>?':''));
                    $st->execute($action==='update'?[$slug,(int)$_POST['id']]:[$slug]);
                    if(!$st->fetch())break; $slug=$data['slug'].'-'.$i++;}
                $data['slug']=$slug;
            }
            $required=$cfg['required']??[];
            foreach($required as $r) if(($data[$r]??'')===''&&($data[str_replace('_ku','_en',$r)]??'')==='') $err=$err?:'خانە پێویستەکان پڕ بکەرەوە.';
            if($err){ flash('err',$err); }
            elseif($action==='update'){
                $sets=implode(',',array_map(fn($k)=>"$k=?",array_keys($data)));
                db()->prepare("UPDATE $table SET $sets WHERE id=?")->execute([...array_values($data),(int)$_POST['id']]);
                log_activity('update',"$table #".(int)$_POST['id']); flash('ok','نوێکرایەوە.');
            } else {
                $cols=implode(',',array_keys($data));$ph=implode(',',array_fill(0,count($data),'?'));
                db()->prepare("INSERT INTO $table ($cols) VALUES ($ph)")->execute(array_values($data));
                log_activity('create',"$table #".db()->lastInsertId()); flash('ok','زیاد کرا.');
            }
        }
        header('Location: '.basename($_SERVER['SCRIPT_NAME'])); exit;
    }
    $edit=null;
    if(isset($_GET['edit'])){$st=db()->prepare("SELECT * FROM $table WHERE id=?");$st->execute([(int)$_GET['edit']]);$edit=$st->fetch()?:null;}
    $where=($soft&&column_exists($table,'deleted_at'))?'WHERE deleted_at IS NULL':'';
    $order=column_exists($table,'sort_order')?'ORDER BY sort_order,id':'ORDER BY id DESC';
    $rows=db()->query("SELECT * FROM $table $where $order")->fetchAll();
    admin_header($cfg['title']);
    ?>
<form class="box" method="post" enctype="multipart/form-data"><?= csrf_field() ?>
<input type="hidden" name="action" value="<?= $edit?'update':'create' ?>">
<?php if($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
<h2 style="margin-top:0"><?= $edit?'دەستکاری':'نوێ زیاد بکە' ?> — <?= e($cfg['title']) ?></h2>
<?php
    // group trilingual fields in rows of 3
    $i=0;
    while($i<count($fields)){
        $f=$fields[$i];
        if(preg_match('/_(ku|ar|en)$/',$f[0]) && $i+2<count($fields)+1 && isset($fields[$i+2]) && preg_match('/_(ku|ar|en)$/',$fields[$i+2][0])){
            echo '<div class="frow">';
            for($j=0;$j<3;$j++) render_field($fields[$i+$j],$edit);
            echo '</div>'; $i+=3;
        } else { render_field($f,$edit); $i++; }
    }
?>
<button class="btn" type="submit"><?= $edit?'هەڵبگرە':'زیاد بکە' ?></button>
<?php if($edit): ?><a class="btn ghost" href="<?= e(basename($_SERVER['SCRIPT_NAME'])) ?>">پاشگەزبوونەوە</a><?php endif; ?>
</form>
<form method="post" onsubmit="return confirm('هەڵبژێردراوەکان بسڕمەوە؟')"><?= csrf_field() ?>
<input type="hidden" name="action" value="bulk_delete">
<div class="bulk-bar"><button class="btn small danger" type="submit">سڕینەوەی هەڵبژێردراوەکان</button>
<span style="color:var(--muted)"><?= count($rows) ?> تۆمار</span></div>
<table><tr><th></th><?php foreach($cfg['list'] as $c): ?><th><?= e($c[1]) ?></th><?php endforeach; ?><th>کردار</th></tr>
<?php foreach($rows as $r): ?><tr>
<td><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" style="width:auto"></td>
<?php foreach($cfg['list'] as $c): $v=$r[$c[0]]??''; ?>
<td><?php if(($c[2]??'')==='image'&&$v!==''): ?><img class="thumb" src="../<?= e($v) ?>" alt="">
<?php else: ?><?= e(excerpt((string)$v,60)) ?><?php endif; ?></td><?php endforeach; ?>
<td style="white-space:nowrap"><a class="btn small ghost" href="?edit=<?= (int)$r['id'] ?>">دەستکاری</a></td></tr>
<?php endforeach; ?></table></form>
<?php foreach($rows as $r): ?>
<form method="post" style="display:none" id="del<?= (int)$r['id'] ?>"><?= csrf_field() ?>
<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"></form>
<?php endforeach; ?>
<script>
document.querySelectorAll('table tr').forEach(function(tr){var cb=tr.querySelector('input[name="ids[]"]');if(!cb)return;
 var td=tr.lastElementChild,b=document.createElement('button');b.type='button';b.className='btn small danger';b.textContent='بسڕەوە';
 b.onclick=function(){if(confirm('دڵنیایت لە سڕینەوە؟'))document.getElementById('del'+cb.value).submit()};td.appendChild(document.createTextNode(' '));td.appendChild(b);});
</script>
<?php admin_footer();
}
function render_field(array $f, ?array $edit): void
{
    [$name,$label,$type]=$f; $opts=$f[3]??[]; $v=$edit[$name]??'';
    echo '<div class="field"><label>'.e($label).'</label>';
    if($type==='textarea') echo '<textarea name="'.e($name).'" rows="4">'.e($v).'</textarea>';
    elseif($type==='checkbox') echo '<label class="switch"><input type="checkbox" name="'.e($name).'" style="width:auto" '.((!$edit||$v)?'checked':'').'> بەڵێ</label>';
    elseif($type==='select'){ echo '<select name="'.e($name).'">';
        foreach($opts as $ov=>$ol) echo '<option value="'.e($ov).'" '.((string)$v===(string)$ov?'selected':'').'>'.e($ol).'</option>';
        echo '</select>'; }
    elseif($type==='image'){ if($v!=='') echo '<img class="thumb" src="../'.e($v).'" alt=""><br>';
        echo '<input type="file" name="'.e($name).'" accept="image/jpeg,image/png,image/webp,image/gif">'; }
    elseif($type==='datetime') echo '<input type="datetime-local" name="'.e($name).'" value="'.e($v?date('Y-m-d\TH:i',strtotime($v)):'').'">';
    elseif($type==='date') echo '<input type="date" name="'.e($name).'" value="'.e($v).'">';
    elseif($type==='number') echo '<input type="number" name="'.e($name).'" value="'.e($v!==''?$v:0).'">';
    else echo '<input name="'.e($name).'" value="'.e($v).'">';
    echo '</div>';
}
function tri(string $base,string $label,string $type='text'): array
{
    return [[$base.'_ku',$label.' (کوردی)',$type],[$base.'_ar',$label.' (عربي)',$type],[$base.'_en',$label.' (English)',$type]];
}
