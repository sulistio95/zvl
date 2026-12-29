<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/helpers.php';

$name = app_name($appConfig);
$copy = [
 'site_name' => $name,
 'home_eyebrow' => 'SIARAN LANGSUNG',
 'home_heading' => 'Saksikan siaran pilihan',
 'home_description' => 'Streaming TV dan video pilihan dalam satu tempat.',
 'tv_section_title' => 'Pilih kanal siaran',
 'video_section_title' => 'Video pilihan',
 'footer_text' => $name . ' · Tayangan resmi dan konten pilihan.',
 'home_live_badge' => 'LIVE TV', 'home_live_status' => 'SEDANG TAYANG',
 'home_channel_hint' => 'Geser untuk melihat kanal lainnya',
 'home_no_channels_title' => 'Belum ada siaran aktif',
 'home_no_channels_description' => 'Kanal TV akan tampil di sini setelah ditambahkan melalui panel admin.',
 'home_no_videos_text' => 'Belum ada video yang diterbitkan.', 'home_video_count_suffix' => 'video terbaru',
 'tv_player_size' => 'large', 'home_text_alignment' => 'center',
 'home_section_alignment' => 'center', 'home_list_alignment' => 'center'
];
$channels = [];
$videos = [];
if ($pdo instanceof PDO) {
 try {
  $stmt=$pdo->query("SELECT setting_key,setting_value FROM settings");
  foreach($stmt->fetchAll() as $setting) {
   if(array_key_exists($setting['setting_key'],$copy)) $copy[$setting['setting_key']]=(string)$setting['setting_value'];
  }
 } catch(Throwable $e) {}
 try {
  $channels=$pdo->query('SELECT id,channel_name,stream_url,description FROM tv_channels WHERE is_active=1 ORDER BY sort_order ASC,id ASC')->fetchAll();
 } catch(Throwable $e) { $channels=[]; }
 try {
  $videos=$pdo->query("SELECT v.title,v.slug,v.description,v.youtube_video_id,c.channel_name
   FROM videos v LEFT JOIN channels c ON c.id=v.channel_id
   WHERE v.publication_status='published' AND v.rights_status='approved'
   ORDER BY v.published_at DESC,v.id DESC LIMIT 15")->fetchAll();
 } catch(Throwable $e) { $videos=[]; }
}
$activeChannel=$channels[0]??null;
$playerWidthOptions = ['medium'=>'900px','large'=>'1100px','wide'=>'1300px','full'=>'1600px'];
$playerWidth = $playerWidthOptions[$copy['tv_player_size'] ?? 'large'] ?? '1100px';
$textAlignOptions = ['left'=>'left','center'=>'center','right'=>'right'];
$textAlign = $textAlignOptions[$copy['home_text_alignment'] ?? 'center'] ?? 'center';
$sectionAlign = $textAlignOptions[$copy['home_section_alignment'] ?? 'center'] ?? 'center';
$listAlign = ['left'=>'flex-start','center'=>'center'];
$listJustify = $listAlign[$copy['home_list_alignment'] ?? 'center'] ?? 'center';
$sectionJustify = $sectionAlign === 'left' ? 'flex-start' : ($sectionAlign === 'right' ? 'flex-end' : 'center');
$layoutStyle = '--tv-container-max-width:' . $playerWidth . ';--tv-player-max-width:' . $playerWidth . ';--home-text-align:' . $textAlign . ';--home-section-align:' . $sectionAlign . ';--home-section-justify:' . $sectionJustify . ';--home-list-justify:' . $listJustify . ';';
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="<?=h($copy['home_description'])?>">
<title><?=h($copy['site_name'])?> - <?=h($copy['home_heading'])?></title>
<link rel="stylesheet" href="assets/site.css">
</head>
<body class="tv-home" style="<?=h($layoutStyle)?>">
<header class="site-header tv-header"><a class="brand" href="index.php"><?=h($copy['site_name'])?></a><span class="header-live"><i></i> <?=h($copy['home_live_badge'])?></span></header>
<main class="tv-container">
<section class="tv-intro"><p class="eyebrow"><?=h($copy['home_eyebrow'])?></p><h1><?=h($copy['home_heading'])?></h1><p><?=h($copy['home_description'])?></p></section>
<section class="live-section" aria-label="Pemutar siaran langsung">
<div class="live-player-heading"><div><span class="live-indicator"><i></i> <?=h($copy['home_live_status'])?></span><h2 id="current-channel"><?=h($activeChannel['channel_name']??'Siaran TV')?></h2></div></div>
<div class="live-player">
<?php if($activeChannel):?>
<iframe id="tv-player" src="<?=h($activeChannel['stream_url'])?>" title="<?=h($activeChannel['channel_name'])?>" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen loading="eager" referrerpolicy="strict-origin-when-cross-origin"></iframe>
<?php else:?>
<div class="player-empty"><span>▣</span><strong> <?=h($copy['home_no_channels_title'])?></strong><p><?=h($copy['home_no_channels_description'])?></p></div>
<?php endif;?>
</div>
</section>
<section class="channel-section"><div class="section-heading"><h2><?=h($copy['tv_section_title'])?></h2><span> <?=h($copy['home_channel_hint'])?></span></div>
<?php if($channels!==[]):?><div class="channel-strip" aria-label="Daftar kanal TV">
<?php foreach($channels as $i=>$channel):?><button type="button" class="channel-tile <?=$i===0?'selected':''?>" data-stream="<?=h($channel['stream_url'])?>" data-name="<?=h($channel['channel_name'])?>" aria-pressed="<?=$i===0?'true':'false'?>"><span class="channel-icon">▶</span><span class="channel-name"><?=h($channel['channel_name'])?></span><?php if(!empty($channel['description'])):?><small><?=h($channel['description'])?></small><?php endif;?></button><?php endforeach;?>
</div><?php else:?><p class="empty-state channel-empty">Belum ada kanal TV yang diaktifkan.</p><?php endif;?>
</section>
<section class="video-section"><div class="section-heading"><h2><?=h($copy['video_section_title'])?></h2><span><?=count($videos)?> <?=h($copy['home_video_count_suffix'])?></span></div>
<?php if($videos!==[]):?><div class="video-grid tv-video-grid">
<?php foreach($videos as $video):?><article class="video-card tv-video-card"><a class="tv-video-thumb" href="watch.php?slug=<?=rawurlencode($video['slug'])?>" aria-label="Tonton <?=h($video['title'])?>"><img src="https://i.ytimg.com/vi/<?=h($video['youtube_video_id'])?>/mqdefault.jpg" alt="" loading="lazy"><span class="play-mark" aria-hidden="true">▶</span></a><div class="video-card-body"><h2><a href="watch.php?slug=<?=rawurlencode($video['slug'])?>"><?=h($video['title'])?></a></h2><p class="muted"><?=h($video['channel_name']??'YouTube')?></p></div></article><?php endforeach;?>
</div><?php else:?><p class="empty-state"><?=h($copy['home_no_videos_text'])?></p><?php endif;?>
</section>
</main>
<footer class="site-footer"><p><?=h($copy['footer_text'])?></p></footer>
<script>
document.querySelectorAll('.channel-tile').forEach(function(button){
 button.addEventListener('click',function(){
  var player=document.getElementById('tv-player');
  if(!player)return;
  player.src=button.dataset.stream;
  player.title=button.dataset.name;
  document.getElementById('current-channel').textContent=button.dataset.name;
  document.querySelectorAll('.channel-tile').forEach(function(item){item.classList.remove('selected');item.setAttribute('aria-pressed','false');});
  button.classList.add('selected');button.setAttribute('aria-pressed','true');
 });
});
</script>
</body></html>
