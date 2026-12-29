<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/auth.php';
require_once dirname(__DIR__) . '/app/helpers.php';
require_once dirname(__DIR__) . '/app/audit.php';
$user = require_role(['admin', 'editor']);
if (!$pdo instanceof PDO) { http_response_code(503); exit('Database belum dikonfigurasi.'); }
function valid_tv_embed_url(string $url): bool {
 $p=parse_url($url); if (!is_array($p) || strtolower((string)($p['scheme']??''))!=='https' || empty($p['host']) || isset($p['user']) || isset($p['pass'])) return false;
 $host=strtolower((string)$p['host']);
 $allowed=['youtube.com','www.youtube.com','youtube-nocookie.com','www.youtube-nocookie.com','player.twitch.tv','twitch.tv','www.twitch.tv','player.vimeo.com','rumble.com','www.rumble.com','embed.rumble.com'];
 return in_array($host,$allowed,true) && strlen($url)<=1000;
}
$error='';
$editId=(int)($_GET['edit']??0);
$editing=null;
if ($editId>0) { $q=$pdo->prepare('SELECT * FROM tv_channels WHERE id=:id'); $q->execute(['id'=>$editId]); $editing=$q->fetch() ?: null; }
if ($_SERVER['REQUEST_METHOD']==='POST') {
 if (!verify_csrf($_POST['csrf_token']??null)) { http_response_code(400); exit('Token keamanan tidak valid.'); }
 $action=(string)($_POST['action']??'');
 $id=(int)($_POST['id']??0);
 if ($action==='save') {
  $name=trim((string)($_POST['channel_name']??'')); $url=trim((string)($_POST['stream_url']??'')); $desc=trim((string)($_POST['description']??''));
  $order=filter_var($_POST['sort_order']??0,FILTER_VALIDATE_INT); $active=isset($_POST['is_active'])?1:0;
  if ($name==='' || mb_strlen($name)>190 || !valid_tv_embed_url($url) || $order===false || mb_strlen($desc)>500) $error='Periksa nama kanal, URL embed HTTPS dari penyedia yang didukung, dan urutan kanal.';
  else {
   try {
    $pdo->beginTransaction();
    if ($id>0) {
     $stmt=$pdo->prepare('UPDATE tv_channels SET channel_name=:n,stream_url=:u,description=:d,sort_order=:s,is_active=:a WHERE id=:id');
     $stmt->execute(['n'=>$name,'u'=>$url,'d'=>$desc?:null,'s'=>$order,'a'=>$active,'id'=>$id]);
     write_audit_log($pdo,(int)$user['id'],'tv_channel.updated','tv_channel',$id,['channel_name'=>$name]);
    } else {
     $stmt=$pdo->prepare('INSERT INTO tv_channels (channel_name,stream_url,description,sort_order,is_active) VALUES (:n,:u,:d,:s,:a)');
     $stmt->execute(['n'=>$name,'u'=>$url,'d'=>$desc?:null,'s'=>$order,'a'=>$active]);
     $newId=(int)$pdo->lastInsertId();
     write_audit_log($pdo,(int)$user['id'],'tv_channel.created','tv_channel',$newId,['channel_name'=>$name]);
    }
    $pdo->commit(); header('Location: tv-channels.php?saved=1'); exit;
   } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); $error='Kanal TV gagal disimpan.'; }
  }
 } elseif ($action==='toggle' && $id>0) {
  $stmt=$pdo->prepare('UPDATE tv_channels SET is_active=IF(is_active=1,0,1) WHERE id=:id'); $stmt->execute(['id'=>$id]);
  header('Location: tv-channels.php'); exit;
 } elseif ($action==='delete' && $id>0 && ($user['role']??'')==='admin') {
  $pdo->beginTransaction();
  try { $stmt=$pdo->prepare('DELETE FROM tv_channels WHERE id=:id');$stmt->execute(['id'=>$id]);write_audit_log($pdo,(int)$user['id'],'tv_channel.deleted','tv_channel',$id);$pdo->commit();header('Location: tv-channels.php');exit; }
  catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error='Kanal gagal dihapus.';}
 }
}
$rows=$pdo->query('SELECT * FROM tv_channels ORDER BY sort_order ASC,id ASC')->fetchAll();
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='save') { $editing=['id'=>$editId,'channel_name'=>$_POST['channel_name']??'','stream_url'=>$_POST['stream_url']??'','description'=>$_POST['description']??'','sort_order'=>$_POST['sort_order']??0,'is_active'=>isset($_POST['is_active'])?1:0]; }
$pageTitle='Streaming TV';$activeMenu='tv';require __DIR__ . '/_header.php';
?>
<h1>Streaming TV</h1><p class="admin-lead">Kelola kanal yang tampil di bawah pemutar utama. Masukkan URL pemutar embed resmi, bukan URL halaman biasa atau file video mentah.</p>
<?php if($error!==''):?><p class="admin-alert" role="alert"><?=h($error)?></p><?php elseif(isset($_GET['saved'])):?><p class="admin-card" role="status">Kanal berhasil disimpan.</p><?php endif;?>
<section class="admin-card"><h2><?= $editing?'Edit kanal TV':'Tambah kanal TV' ?></h2>
<form class="admin-form" method="post"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($editing['id']??0)?>">
<label>Nama kanal<input name="channel_name" maxlength="190" required value="<?=h((string)($editing['channel_name']??''))?>"></label>
<label>URL pemutar embed HTTPS<input type="url" name="stream_url" maxlength="1000" required placeholder="https://www.youtube-nocookie.com/embed/VIDEO_ID" value="<?=h((string)($editing['stream_url']??''))?>"></label>
<label>Keterangan singkat<input name="description" maxlength="500" value="<?=h((string)($editing['description']??''))?>"></label>
<label>Urutan tampil<input type="number" name="sort_order" min="0" max="99999" value="<?=h((string)($editing['sort_order']??0))?>"></label>
<label><span><input style="width:auto;min-height:auto" type="checkbox" name="is_active" value="1" <?=!isset($editing['is_active'])||(int)$editing['is_active']===1?'checked':''?>> Aktifkan kanal</span></label>
<div class="admin-inline"><button type="submit">Simpan kanal</button><?php if($editing):?><a href="tv-channels.php">Batal</a><?php endif;?></div></form></section>
<section class="admin-card"><h2>Daftar kanal</h2><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Kanal</th><th>Urutan</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach($rows as $row):?><tr><td><strong><?=h($row['channel_name'])?></strong><br><small><?=h($row['description']??'')?></small></td><td><?= (int)$row['sort_order']?></td><td><?= (int)$row['is_active']===1?'Aktif':'Nonaktif'?></td><td><div class="admin-inline"><a href="tv-channels.php?edit=<?=(int)$row['id']?>">Edit</a><form method="post"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=(int)$row['id']?>"><button><?= (int)$row['is_active']===1?'Nonaktifkan':'Aktifkan'?></button></form><?php if(($user['role']??'')==='admin'):?><form method="post" onsubmit="return confirm('Hapus kanal ini?')"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$row['id']?>"><button>Hapus</button></form><?php endif;?></div></td></tr><?php endforeach;?>
<?php if($rows===[]):?><tr><td colspan="4">Belum ada kanal TV. Tambahkan kanal pertama melalui formulir di atas.</td></tr><?php endif;?>
</tbody></table></div></section>
<?php require __DIR__ . '/_footer.php'; ?>