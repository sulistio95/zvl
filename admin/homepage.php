<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/auth.php';
require_once dirname(__DIR__) . '/app/helpers.php';
require_once dirname(__DIR__) . '/app/audit.php';
$user = require_role(['admin', 'editor']);
if (!$pdo instanceof PDO) { http_response_code(503); exit('Database belum dikonfigurasi.'); }
$defaults = [
 'site_name' => 'ZVL', 'home_eyebrow' => 'SIARAN LANGSUNG', 'home_heading' => 'Saksikan siaran pilihan',
 'home_description' => 'Streaming TV dan video pilihan dalam satu tempat.', 'tv_section_title' => 'Pilih kanal siaran',
 'video_section_title' => 'Video pilihan', 'footer_text' => 'ZVL · Tayangan resmi dan konten pilihan.',
 'home_live_badge' => 'LIVE TV', 'home_live_status' => 'SEDANG TAYANG',
 'home_channel_hint' => 'Geser untuk melihat kanal lainnya',
 'home_no_channels_title' => 'Belum ada siaran aktif',
 'home_no_channels_description' => 'Kanal TV akan tampil di sini setelah ditambahkan melalui panel admin.',
 'home_no_videos_text' => 'Belum ada video yang diterbitkan.', 'home_video_count_suffix' => 'video terbaru'
];
$values = $defaults;
$rows = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
foreach ($rows as $row) { if (array_key_exists($row['setting_key'], $defaults)) { $values[$row['setting_key']] = (string) $row['setting_value']; } }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 if (!verify_csrf($_POST['csrf_token'] ?? null)) { http_response_code(400); exit('Token keamanan tidak valid.'); }
 $posted=[];
 foreach ($defaults as $key=>$default) {
   $value=trim((string)($_POST[$key] ?? ''));
   if (strlen($value) > 1000) { $error='Salah satu teks terlalu panjang.'; break; }
   $posted[$key]=$value;
 }
 if ($error === '') {
  try {
   $pdo->beginTransaction();
   $stmt=$pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
   foreach ($posted as $key=>$value) { $stmt->execute(['k'=>$key,'v'=>$value]); }
   write_audit_log($pdo,(int)$user['id'],'homepage.settings_updated','settings',0,['keys'=>array_keys($posted)]);
   $pdo->commit(); header('Location: homepage.php?saved=1'); exit;
  } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $error='Pengaturan gagal disimpan.'; }
 }
 $values=array_merge($values,$posted);
}
$pageTitle='Pengaturan halaman utama'; $activeMenu='homepage';
require __DIR__ . '/_header.php';
?>
<h1>Pengaturan halaman utama</h1><p class="admin-lead">Semua teks utama yang terlihat pengunjung dapat diubah di sini tanpa mengedit file PHP.</p>
<?php if ($error !== ''): ?><p class="admin-alert" role="alert"><?= h($error) ?></p><?php elseif (isset($_GET['saved'])): ?><p class="admin-card" role="status">Pengaturan berhasil disimpan.</p><?php endif; ?>
<section class="admin-card"><form class="admin-form" method="post">
<input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
<label>Nama situs / logo teks<input name="site_name" maxlength="100" value="<?= h($values['site_name']) ?>" required></label>
<label>Teks kecil di atas judul<input name="home_eyebrow" maxlength="160" value="<?= h($values['home_eyebrow']) ?>"></label>
<label>Judul utama<input name="home_heading" maxlength="220" value="<?= h($values['home_heading']) ?>"></label>
<label>Deskripsi halaman utama<textarea name="home_description" rows="3"><?= h($values['home_description']) ?></textarea></label>
<label>Judul bagian kanal TV<input name="tv_section_title" maxlength="160" value="<?= h($values['tv_section_title']) ?>"></label>
<label>Judul bagian video<input name="video_section_title" maxlength="160" value="<?= h($values['video_section_title']) ?>"></label>
<label>Teks footer<textarea name="footer_text" rows="2"><?= h($values['footer_text']) ?></textarea></label>
<label>Label LIVE di header<input name="home_live_badge" value="<?= h($values['home_live_badge']) ?>"></label>
<label>Status di atas pemutar<input name="home_live_status" value="<?= h($values['home_live_status']) ?>"></label>
<label>Petunjuk geser daftar kanal<input name="home_channel_hint" value="<?= h($values['home_channel_hint']) ?>"></label>
<label>Judul saat belum ada siaran<input name="home_no_channels_title" value="<?= h($values['home_no_channels_title']) ?>"></label>
<label>Deskripsi saat belum ada siaran<textarea name="home_no_channels_description"><?= h($values['home_no_channels_description']) ?></textarea></label>
<label>Pesan saat belum ada video<input name="home_no_videos_text" value="<?= h($values['home_no_videos_text']) ?>"></label>
<label>Teks jumlah video<input name="home_video_count_suffix" value="<?= h($values['home_video_count_suffix']) ?>"></label>
<button type="submit">Simpan pengaturan halaman</button></form></section>
<?php require __DIR__ . '/_footer.php'; ?>