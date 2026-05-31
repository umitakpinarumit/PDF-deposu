<?php
$vid = trim($_GET['v'] ?? '');
if (!$vid || !preg_match('/^[a-zA-Z0-9_\-]{8,15}$/', $vid)) {
    http_response_code(400); exit('Bad request');
}
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<style>
*{margin:0;padding:0;box-sizing:border-box;}
html,body{width:100%;height:100%;background:#000;overflow:hidden;}
#yt{position:fixed;inset:0;width:100%;height:100%;}
#loading{position:fixed;inset:0;display:flex;flex-direction:column;align-items:center;
  justify-content:center;gap:16px;color:#fff;font-family:sans-serif;font-size:14px;background:#111;}
.spinner{width:44px;height:44px;border:3px solid #333;border-top-color:#FF4444;
  border-radius:50%;animation:spin 0.8s linear infinite;}
@keyframes spin{to{transform:rotate(360deg);}}
</style>
</head>
<body>
<div id="loading">
  <div class="spinner"></div>
  <span>Video yükleniyor…</span>
</div>
<div id="yt"></div>

<script>
var VID = <?= json_encode($vid) ?>;

/* YouTube IFrame API — doğrudan div'e inject eder, nested iframe yok */
function onYouTubeIframeAPIReady() {
  var player = new YT.Player('yt', {
    videoId: VID,
    width:  '100%',
    height: '100%',
    playerVars: {
      autoplay:      1,
      playsinline:   1,
      rel:           0,
      modestbranding:1,
      iv_load_policy:3,
      controls:      1,
    },
    events: {
      onReady: function(e) {
        document.getElementById('loading').style.display = 'none';
        e.target.playVideo();
      },
      onError: function(e) {
        document.getElementById('loading').innerHTML =
          '<span style="color:#ff6b6b;text-align:center;padding:24px;">Video yüklenemedi (Hata ' + e.data + ')</span>';
      }
    }
  });
}

/* API'yi dinamik yükle */
var tag = document.createElement('script');
tag.src = 'https://www.youtube.com/iframe_api';
document.head.appendChild(tag);
</script>
</body>
</html>
