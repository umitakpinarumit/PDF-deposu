<?php
// Paylaşım linki görüntüleyici — s.php?t=TOKEN
require_once 'config.php';

$t  = trim($_GET['t'] ?? '');
if (!$t || strlen($t) !== 40) {
    showError('Geçersiz link.');
    exit;
}

$db   = getDB();
$stmt = $db->prepare(
    "SELECT sl.document_id, sl.expires_at, sl.click_count,
            d.title, d.subtitle, d.file_url, d.thumbnail_color, d.exam_type, d.difficulty, d.pages
     FROM `fb_share_links` sl
     JOIN `fb_documents`   d  ON d.id = sl.document_id AND d.is_active = 1
     WHERE sl.token = :t"
);
$stmt->execute([':t' => $t]);
$row = $stmt->fetch();

if (!$row) {
    showError('Link bulunamadı veya silinmiş.');
    exit;
}

if (strtotime($row['expires_at']) < time()) {
    showError('Bu linkin süresi dolmuş. Yeni bir link talep edin.');
    exit;
}

if (!$row['file_url']) {
    showError('Bu dokümana ait PDF henüz yüklenmemiş.');
    exit;
}

// Tıklama sayısını artır
$db->prepare("UPDATE `fb_share_links` SET click_count = click_count + 1 WHERE token = :t")
   ->execute([':t' => $t]);

// Dosyayı viewer üzerinden göster (gerçek URL'yi kullanıcıya sızdırmadan)
$viewerUrl = 'https://euprathessoft.com/yokdil-api/viewer.php?file=' . urlencode($row['file_url']);
$color     = htmlspecialchars($row['thumbnail_color'] ?? '#6C63FF');
$title     = htmlspecialchars($row['title']);
$subtitle  = htmlspecialchars($row['subtitle'] ?? '');
$exam      = htmlspecialchars($row['exam_type'] ?? '');
$diff      = htmlspecialchars($row['difficulty'] ?? '');
$pages     = (int)$row['pages'];
$expires   = date('d.m.Y H:i', strtotime($row['expires_at']));

header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $title ?> — YÖKDİL Çalışma</title>
<meta property="og:title"       content="<?= $title ?>">
<meta property="og:description" content="<?= $subtitle ?: $exam . ' ' . $diff ?>">
<meta property="og:type"        content="website">
<style>
*{margin:0;padding:0;box-sizing:border-box;}
html,body{height:100%;background:#0F0F1A;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;color:#fff;}
.bar{
  background:linear-gradient(135deg,#1A1A3E,#0F0F1A);
  padding:14px 18px;
  display:flex;align-items:center;gap:14px;
  border-bottom:1px solid #2A2A3E;
  flex-shrink:0;
}
.bar-color{width:42px;height:42px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:18px;}
.bar-info{flex:1;min-width:0;}
.bar-title{font-size:14px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.bar-meta{font-size:11px;color:rgba(255,255,255,.5);margin-top:3px;}
.badge{display:inline-block;padding:2px 8px;border-radius:6px;font-size:10px;font-weight:700;
       background:rgba(108,99,255,.25);color:#9B8FFF;margin-right:4px;}
iframe{width:100%;flex:1;border:none;display:block;}
body{display:flex;flex-direction:column;height:100vh;}
.exp{font-size:10px;color:rgba(255,255,255,.3);margin-top:2px;}
</style>
</head>
<body>
<div class="bar">
  <div class="bar-color" style="background:<?= $color ?>22;color:<?= $color ?>">📄</div>
  <div class="bar-info">
    <div class="bar-title"><?= $title ?></div>
    <div class="bar-meta">
      <span class="badge"><?= $exam ?></span>
      <?php if($diff): ?><span class="badge"><?= $diff ?></span><?php endif ?>
      <?php if($pages): ?><span><?= $pages ?> sayfa</span><?php endif ?>
    </div>
    <div class="exp">🔗 <?= $expires ?> tarihine kadar geçerli</div>
  </div>
</div>
<iframe src="<?= $viewerUrl ?>" allowfullscreen></iframe>
</body>
</html>
<?php

function showError(string $msg): void {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Link Geçersiz</title>
<style>*{margin:0;padding:0;box-sizing:border-box;}
body{background:#0F0F1A;color:#fff;font-family:sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;text-align:center;padding:32px;}
.card{background:#1A1A2E;border-radius:20px;padding:36px;max-width:360px;}
.icon{font-size:48px;margin-bottom:16px;}
h2{font-size:18px;font-weight:700;margin-bottom:10px;}
p{font-size:13px;color:rgba(255,255,255,.55);line-height:1.6;}
</style></head><body>
<div class="card">
  <div class="icon">🔒</div>
  <h2>Link Geçersiz</h2>
  <p>' . htmlspecialchars($msg) . '</p>
</div></body></html>';
}
