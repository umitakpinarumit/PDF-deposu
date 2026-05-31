<?php
$file = trim($_GET['file'] ?? '');
if (!$file) { http_response_code(400); exit; }

$parsed  = parse_url($file);
$scheme  = strtolower($parsed['scheme'] ?? '');
if (!in_array($scheme, ['http', 'https'], true)) {
    http_response_code(403); exit;
}

header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');
?><!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,user-scalable=yes,minimum-scale=0.5,maximum-scale=5">
<style>
*{margin:0;padding:0;box-sizing:border-box;}
html,body{width:100%;height:100%;background:#1A1A2E;font-family:sans-serif;}
#scroll{position:fixed;inset:0;overflow:auto;-webkit-overflow-scrolling:touch;}
#container{padding:4px 0;display:flex;flex-direction:column;align-items:center;}
.pw{position:relative;margin:3px auto;background:#fff;display:block;overflow:hidden;}
canvas{display:block;}
.tl{position:absolute;inset:0;overflow:hidden;pointer-events:none;}
.tl span{position:absolute;color:transparent;white-space:pre;cursor:text;transform-origin:left bottom;pointer-events:all;}
mark.hl{background:rgba(255,180,0,.55);color:transparent;border-radius:2px;padding:0;}
mark.hl.first{background:rgba(255,80,0,.7);}
#loading{position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);color:#fff;font-size:15px;text-align:center;line-height:2;}
#err{position:fixed;inset:0;background:#1A1A2E;color:#ff6b6b;display:none;align-items:center;justify-content:center;font-size:14px;text-align:center;padding:32px;}
</style>
</head>
<body>
<div id="scroll"><div id="container"></div></div>
<div id="loading">PDF yükleniyor…<br><small style="opacity:.5;font-size:12px">Lütfen bekleyin</small></div>
<div id="err"></div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
pdfjsLib.GlobalWorkerOptions.workerSrc =
  'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

var PDF_URL  = <?= json_encode($file) ?>;
var DPR      = Math.min(window.devicePixelRatio || 1, 2);
var allSpans = [];
var matchIdx = 0;

function rn(obj) {
  try { window.ReactNativeWebView.postMessage(JSON.stringify(obj)); } catch(e) {}
}

/* ── Tek sayfayı render et ── */
async function renderPage(pdf, num, baseScale) {
  var page   = await pdf.getPage(num);

  /* CSS viewport: sayfa boyutunu ve metin koordinatlarını belirler */
  var vpCSS  = page.getViewport({ scale: baseScale });
  /* Fiziksel viewport: canvas'ı keskin çizmek için (DPR x) */
  var vpPhys = page.getViewport({ scale: baseScale * DPR });

  var wrap = document.createElement('div');
  wrap.className = 'pw';
  wrap.style.width  = Math.round(vpCSS.width)  + 'px';
  wrap.style.height = Math.round(vpCSS.height) + 'px';

  /* Canvas – fiziksel piksel, CSS ile küçültülmüş gösterim */
  var canvas = document.createElement('canvas');
  canvas.width         = vpPhys.width;
  canvas.height        = vpPhys.height;
  canvas.style.width   = Math.round(vpCSS.width)  + 'px';
  canvas.style.height  = Math.round(vpCSS.height) + 'px';
  await page.render({ canvasContext: canvas.getContext('2d'), viewport: vpPhys }).promise;
  wrap.appendChild(canvas);

  /* Metin katmanı – arama için şeffaf spanlar (CSS koordinatlarıyla) */
  var tc = await page.getTextContent();
  var tl = document.createElement('div');
  tl.className = 'tl';

  tc.items.forEach(function(item) {
    if (!item.str) return;
    /* CSS viewport transform ile CSS piksel koordinatları */
    var tx    = pdfjsLib.Util.transform(vpCSS.transform, item.transform);
    var angle = Math.atan2(tx[1], tx[0]);
    var fontH = Math.hypot(tx[2], tx[3]);
    if (fontH < 1) return;

    var span = document.createElement('span');
    span.textContent  = item.str + (item.hasEOL ? ' ' : '');
    span.style.left   = tx[4] + 'px';
    span.style.top    = (tx[5] - fontH) + 'px';
    span.style.fontSize = fontH + 'px';
    if (angle) span.style.transform = 'rotate(' + (-angle) + 'rad)';

    tl.appendChild(span);
    allSpans.push({ el: span, text: (item.str + (item.hasEOL ? ' ' : '')).toLowerCase() });
  });

  wrap.appendChild(tl);
  document.getElementById('container').appendChild(wrap);
  page.cleanup();
}

/* ── PDF yükle ── */
async function loadPDF() {
  try {
    var pdf = await pdfjsLib.getDocument({
      url:        PDF_URL,
      cMapUrl:    'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/cmaps/',
      cMapPacked: true,
    }).promise;

    /* Ekrana tam sığacak scale'i ilk sayfadan hesapla */
    var firstPage   = await pdf.getPage(1);
    var naturalVP   = firstPage.getViewport({ scale: 1 });
    firstPage.cleanup();

    var availW    = window.innerWidth - 8;   /* 4px kenar boşluğu her iki yanda */
    var baseScale = availW / naturalVP.width; /* ekrana tam sığdır */

    document.getElementById('loading').style.display = 'none';

    for (var i = 1; i <= pdf.numPages; i++) {
      await renderPage(pdf, i, baseScale);
    }

    rn({ type: 'ready', pages: pdf.numPages });
  } catch(e) {
    document.getElementById('loading').style.display = 'none';
    var errEl = document.getElementById('err');
    errEl.style.display = 'flex';
    errEl.textContent   = 'PDF yüklenemedi: ' + e.message;
    rn({ type: 'error', message: e.message });
  }
}

/* ── Arama ── */
function clearHighlights() {
  allSpans.forEach(function(s) {
    if (s.el.querySelector('mark')) s.el.textContent = s.text;
  });
  matchIdx = 0;
}

function searchInPDF(q) {
  clearHighlights();
  if (!q || !q.trim()) { rn({ type: 'search-result', count: 0 }); return; }

  var ql  = q.toLowerCase();
  var cnt = 0;

  allSpans.forEach(function(s) {
    if (s.text.indexOf(ql) === -1) return;
    var orig = s.el.textContent;
    var html = '';
    var lo   = orig.toLowerCase();
    var idx  = 0;
    while (true) {
      var found = lo.indexOf(ql, idx);
      if (found === -1) { html += orig.slice(idx); break; }
      html += orig.slice(idx, found);
      html += '<mark class="hl">' + orig.slice(found, found + q.length) + '</mark>';
      cnt++;
      idx = found + q.length;
    }
    s.el.innerHTML = html;
  });

  var marks = document.querySelectorAll('mark.hl');
  if (marks.length) {
    marks[0].classList.add('first');
    marks[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
    matchIdx = 0;
  }

  rn({ type: 'search-result', count: cnt });
}

function searchNext() {
  var marks = document.querySelectorAll('mark.hl');
  if (!marks.length) return;
  marks[matchIdx].classList.remove('first');
  matchIdx = (matchIdx + 1) % marks.length;
  marks[matchIdx].classList.add('first');
  marks[matchIdx].scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function searchPrev() {
  var marks = document.querySelectorAll('mark.hl');
  if (!marks.length) return;
  marks[matchIdx].classList.remove('first');
  matchIdx = (matchIdx - 1 + marks.length) % marks.length;
  marks[matchIdx].classList.add('first');
  marks[matchIdx].scrollIntoView({ behavior: 'smooth', block: 'center' });
}

/* ── React Native mesajları ── */
function handleMsg(raw) {
  try {
    var msg = JSON.parse(raw);
    if (msg.type === 'search')       searchInPDF(msg.query);
    if (msg.type === 'search-next')  searchNext();
    if (msg.type === 'search-prev')  searchPrev();
    if (msg.type === 'search-clear') clearHighlights();
  } catch(e) {}
}
window.addEventListener('message',   function(e) { handleMsg(e.data); });
document.addEventListener('message', function(e) { handleMsg(e.data); });

loadPDF();
</script>
</body>
</html>
