<?php
require_once 'config.php';
requireLogin();
require_once 'layout.php';

$db = db();

$users = $db->query(
    "SELECT u.id, u.name, u.email, u.created_at, u.last_login, u.is_active,
            COUNT(DISTINCT sh.document_id)                                AS opened_docs,
            COALESCE(SUM(sh.duration_sec), 0)                            AS total_sec,
            COUNT(DISTINCT f.document_id)                                AS favorites,
            COUNT(DISTINCT er.id)                                        AS exams_taken,
            MAX(ROUND(er.score / NULLIF(er.total,0) * 100))             AS best_score,
            ROUND(AVG(ROUND(er.score / NULLIF(er.total,0) * 100)))      AS avg_score
     FROM fb_users u
     LEFT JOIN fb_study_history sh ON sh.user_id = u.id
     LEFT JOIN fb_favorites     f  ON f.user_id  = u.id
     LEFT JOIN fb_exam_results  er ON er.user_id = u.id
     GROUP BY u.id, u.name, u.email, u.created_at, u.last_login, u.is_active
     ORDER BY u.created_at DESC"
)->fetchAll();

$totalUsers   = count($users);
$activeUsers  = count(array_filter($users, fn($u) => $u['is_active']));
$totalSec     = array_sum(array_column($users, 'total_sec'));
$totalExams   = array_sum(array_column($users, 'exams_taken'));

layoutStart('Kullanıcılar', 'users');
?>
<div class="topbar">
  <div><h1>Kullanıcılar</h1><div class="breadcrumb"><?= $totalUsers ?> kayıtlı kullanıcı</div></div>
</div>
<div class="content">

  <div class="stat-grid">
    <div class="stat-card">
      <div class="label">Toplam Kullanıcı</div>
      <div class="value"><?= $totalUsers ?></div>
    </div>
    <div class="stat-card">
      <div class="label">Aktif Hesap</div>
      <div class="value"><?= $activeUsers ?></div>
    </div>
    <div class="stat-card">
      <div class="label">Toplam Çalışma</div>
      <div class="value"><?= round($totalSec/3600, 1) ?>sa</div>
      <div class="sub">tüm kullanıcılar</div>
    </div>
    <div class="stat-card">
      <div class="label">Toplam Deneme</div>
      <div class="value"><?= $totalExams ?></div>
      <div class="sub">çözülen sınav</div>
    </div>
  </div>

  <!-- Canlı arama -->
  <div style="margin-bottom:16px">
    <input id="user-search" placeholder="İsim veya e-posta ara..." autocomplete="off"
      style="background:#1A1A2E;border:1px solid #2A2A3E;border-radius:10px;padding:9px 14px;color:#F0F2FF;font-size:13px;outline:none;width:300px;transition:border-color .15s"
      onfocus="this.style.borderColor='#6C63FF'" onblur="this.style.borderColor='#2A2A3E'">
    <span id="user-count" style="font-size:12px;color:#6B7280;margin-left:12px"></span>
  </div>

  <div class="card">
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Ad Soyad</th>
            <th>E-posta</th>
            <th>Çalışma</th>
            <th>Açılan Doc</th>
            <th>Favori</th>
            <th>Deneme</th>
            <th>Ort. Puan</th>
            <th>En İyi</th>
            <th>Kayıt</th>
            <th>Son Giriş</th>
            <th>Detay</th>
          </tr>
        </thead>
        <tbody id="user-tbody">
        <?php foreach($users as $u): ?>
        <tr class="user-row" data-search="<?= htmlspecialchars(mb_strtolower($u['name'].' '.$u['email'])) ?>">
          <td style="color:#6B7280;font-size:12px"><?= $u['id'] ?></td>
          <td>
            <div style="font-weight:600;font-size:13px"><?= htmlspecialchars($u['name']) ?></div>
            <span class="badge <?= $u['is_active'] ? 'badge-green' : 'badge-pink' ?>" style="font-size:10px">
              <?= $u['is_active'] ? 'Aktif' : 'Pasif' ?>
            </span>
          </td>
          <td style="color:#6B7280;font-size:12px"><?= htmlspecialchars($u['email']) ?></td>
          <td style="font-size:12px;color:#9CA3AF">
            <?php $m = (int)($u['total_sec']/60); echo $m > 0 ? floor($m/60).'sa '.($m%60).'dk' : '—'; ?>
          </td>
          <td><span class="badge badge-purple"><?= $u['opened_docs'] ?: '0' ?></span></td>
          <td style="font-size:12px;color:#F5576C"><?= $u['favorites'] ?: '—' ?></td>
          <td style="font-size:12px;color:#9CA3AF"><?= $u['exams_taken'] ?: '—' ?></td>
          <td>
            <?php if($u['avg_score'] !== null && $u['exams_taken'] > 0): ?>
              <span style="font-size:13px;font-weight:700;color:<?= $u['avg_score'] >= 70 ? '#43E97B' : ($u['avg_score'] >= 50 ? '#F5A623' : '#F5576C') ?>">
                %<?= $u['avg_score'] ?>
              </span>
            <?php else: ?>
              <span style="color:#2A2A3E">—</span>
            <?php endif ?>
          </td>
          <td>
            <?php if($u['best_score'] !== null && $u['exams_taken'] > 0): ?>
              <span style="font-size:13px;font-weight:700;color:#6C63FF">%<?= $u['best_score'] ?></span>
            <?php else: ?>
              <span style="color:#2A2A3E">—</span>
            <?php endif ?>
          </td>
          <td style="font-size:11px;color:#6B7280"><?= date('d.m.Y', strtotime($u['created_at'])) ?></td>
          <td style="font-size:11px;color:#6B7280"><?= $u['last_login'] ? date('d.m.Y', strtotime($u['last_login'])) : '—' ?></td>
          <td>
            <a href="user_detail.php?id=<?= $u['id'] ?>" class="btn btn-edit btn-sm">Detay</a>
          </td>
        </tr>
        <?php endforeach ?>
        <?php if(empty($users)): ?>
        <tr><td colspan="12" style="text-align:center;padding:32px;color:#6B7280">Henüz kullanıcı yok</td></tr>
        <?php endif ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
(function() {
  const input  = document.getElementById('user-search');
  const rows   = Array.from(document.querySelectorAll('tr.user-row'));
  const countEl= document.getElementById('user-count');
  const total  = rows.length;
  let debounce;
  input.addEventListener('input', function() {
    clearTimeout(debounce);
    debounce = setTimeout(() => {
      const q = this.value.toLowerCase().trim();
      let visible = 0;
      rows.forEach(r => {
        const show = !q || r.dataset.search.includes(q);
        r.style.display = show ? '' : 'none';
        if (show) visible++;
      });
      countEl.textContent = q ? visible + ' / ' + total + ' kullanıcı' : '';
    }, 200);
  });
})();
</script>
<?php layoutEnd(); ?>
