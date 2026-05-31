<?php
require_once 'config.php';
requireLogin();
require_once 'layout.php';

$db = db();

// Tablo garantileri
$db->exec("
CREATE TABLE IF NOT EXISTS `fb_push_tokens` (
    `id`         INT          NOT NULL AUTO_INCREMENT,
    `user_id`    INT          NULL DEFAULT NULL,
    `token`      VARCHAR(255) NOT NULL,
    `platform`   VARCHAR(10)  NOT NULL DEFAULT 'unknown',
    `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
$db->exec("
CREATE TABLE IF NOT EXISTS `fb_notifications_log` (
    `id`         INT          NOT NULL AUTO_INCREMENT,
    `title`      VARCHAR(200) NOT NULL,
    `body`       TEXT         NOT NULL,
    `sent`       INT          NOT NULL DEFAULT 0,
    `failed`     INT          NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$tokenCount = (int)$db->query("SELECT COUNT(*) FROM fb_push_tokens")->fetchColumn();
$logs = $db->query(
    "SELECT * FROM fb_notifications_log ORDER BY created_at DESC LIMIT 50"
)->fetchAll();

layoutStart('Bildirimler', 'notifications');
?>
<div class="topbar">
  <div>
    <h1>Push Bildirimleri</h1>
    <div class="breadcrumb"><?= $tokenCount ?> kayıtlı cihaz</div>
  </div>
</div>
<div class="content">

<!-- Gönderme formu -->
<div class="card" style="max-width:640px;margin-bottom:28px">
  <h3 style="font-size:15px;font-weight:700;margin-bottom:18px;color:#F0F2FF">Bildirim Gönder</h3>

  <div class="form-grid">
    <div class="form-group full">
      <label>Başlık *</label>
      <input type="text" id="notif-title" placeholder="Bildirim başlığı..." maxlength="100">
    </div>
    <div class="form-group full">
      <label>Mesaj *</label>
      <textarea id="notif-body" rows="3" placeholder="Bildirim içeriği..." maxlength="500"></textarea>
    </div>
    <div class="form-group full">
      <label>Ekran (isteğe bağlı)</label>
      <select id="notif-screen">
        <option value="">— Yönlendirme yok —</option>
        <option value="library">Kütüphane (Dokümanlar)</option>
        <option value="exams">Denemeler</option>
        <option value="home">Ana Sayfa</option>
      </select>
    </div>
  </div>

  <div style="display:flex;align-items:center;gap:14px;margin-top:20px">
    <button onclick="sendNotification()" class="btn btn-primary" id="send-btn">
      🔔 Bildirimi Gönder
    </button>
    <span id="send-result" style="font-size:13px"></span>
  </div>
</div>

<!-- Geçmiş -->
<div class="card" style="padding:0;overflow:hidden">
  <div style="padding:16px 20px;border-bottom:1px solid #2A2A3E;display:flex;align-items:center;justify-content:space-between">
    <span style="font-weight:700;font-size:14px">Gönderim Geçmişi</span>
    <span style="font-size:12px;color:#6B7280"><?= count($logs) ?> kayıt</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Tarih</th>
          <th>Başlık</th>
          <th>Mesaj</th>
          <th>Gönderildi</th>
          <th>Hata</th>
        </tr>
      </thead>
      <tbody>
      <?php if (empty($logs)): ?>
      <tr><td colspan="5" style="text-align:center;color:#6B7280;padding:40px">Henüz bildirim gönderilmedi.</td></tr>
      <?php else: foreach ($logs as $l): ?>
      <tr>
        <td style="color:#6B7280;font-size:12px;white-space:nowrap"><?= date('d.m.Y H:i', strtotime($l['created_at'])) ?></td>
        <td style="font-weight:600;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($l['title']) ?></td>
        <td style="color:#9CA3AF;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($l['body']) ?></td>
        <td><span class="badge badge-green"><?= (int)$l['sent'] ?> cihaz</span></td>
        <td>
          <?php if ((int)$l['failed'] > 0): ?>
            <span class="badge badge-pink"><?= (int)$l['failed'] ?></span>
          <?php else: ?>
            <span style="color:#3A3A4E;font-size:12px">—</span>
          <?php endif ?>
        </td>
      </tr>
      <?php endforeach; endif ?>
      </tbody>
    </table>
  </div>
</div>

</div><!-- /content -->

<script>
async function sendNotification() {
  const title  = document.getElementById('notif-title').value.trim();
  const body   = document.getElementById('notif-body').value.trim();
  const screen = document.getElementById('notif-screen').value;

  if (!title || !body) {
    alert('Başlık ve mesaj alanları zorunludur.');
    return;
  }

  const btn = document.getElementById('send-btn');
  const res = document.getElementById('send-result');
  btn.disabled = true;
  btn.textContent = 'Gönderiliyor...';
  res.textContent = '';

  try {
    const resp = await fetch('send_notification.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        title,
        message: body,
        data: screen ? { screen } : {},
      }),
    });
    const json = await resp.json();
    if (json.success) {
      res.style.color = '#43E97B';
      res.textContent = `✓ ${json.sent} cihaza gönderildi${json.failed ? ', ' + json.failed + ' hata' : ''}`;
      document.getElementById('notif-title').value = '';
      document.getElementById('notif-body').value  = '';
      setTimeout(() => location.reload(), 2000);
    } else {
      res.style.color = '#F5576C';
      res.textContent = '✗ ' + (json.error ?? 'Hata oluştu');
    }
  } catch (e) {
    res.style.color = '#F5576C';
    res.textContent = '✗ Bağlantı hatası';
  } finally {
    btn.disabled = false;
    btn.textContent = '🔔 Bildirimi Gönder';
  }
}
</script>

<?php layoutEnd(); ?>
