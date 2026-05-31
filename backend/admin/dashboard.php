<?php
require_once 'config.php';
requireLogin();
require_once 'layout.php';

$db = db();

$totalDocs   = $db->query("SELECT COUNT(*) FROM fb_documents WHERE is_active=1")->fetchColumn();
$totalCats   = $db->query("SELECT COUNT(*) FROM fb_categories")->fetchColumn();
$totalUsers  = $db->query("SELECT COUNT(*) FROM fb_users WHERE is_active=1")->fetchColumn();
$withPdf     = $db->query("SELECT COUNT(*) FROM fb_documents WHERE file_url IS NOT NULL AND is_active=1")->fetchColumn();
$withVideo   = $db->query("SELECT COUNT(*) FROM fb_documents WHERE has_video=1 AND is_active=1")->fetchColumn();
$totalStudy  = $db->query("SELECT COUNT(*) FROM fb_study_history")->fetchColumn();

try {
    $totalExams     = $db->query("SELECT COUNT(*) FROM fb_exams WHERE is_active=1")->fetchColumn() ?? 0;
    $totalQuestions = $db->query("SELECT COUNT(*) FROM fb_questions")->fetchColumn() ?? 0;
} catch (Exception $e) {
    $totalExams     = 0;
    $totalQuestions = 0;
}

$recentDocs = $db->query(
    "SELECT d.id,d.title,d.exam_type,d.difficulty,c.name AS cat,d.file_url,d.created_at
     FROM fb_documents d LEFT JOIN fb_categories c ON c.id=d.category_id
     WHERE d.is_active=1 ORDER BY d.id DESC LIMIT 8"
)->fetchAll();

$recentUsers = $db->query(
    "SELECT id,name,email,created_at FROM fb_users ORDER BY created_at DESC LIMIT 6"
)->fetchAll();

layoutStart('Dashboard', 'dashboard');
?>
<div class="topbar">
  <div>
    <h1>Dashboard</h1>
    <div class="breadcrumb">Genel bakış</div>
  </div>
  <a href="documents.php?action=new" class="btn btn-primary">＋ Yeni Doküman</a>
</div>
<div class="content">

  <div class="stat-grid">
    <div class="stat-card">
      <div class="label">Toplam Doküman</div>
      <div class="value"><?= $totalDocs ?></div>
      <div class="sub"><?= $withPdf ?> PDF yüklü · <?= $withVideo ?> videolu</div>
    </div>
    <div class="stat-card">
      <div class="label">Kategoriler</div>
      <div class="value"><?= $totalCats ?></div>
      <div class="sub">aktif kategori</div>
    </div>
    <div class="stat-card">
      <div class="label">Kullanıcılar</div>
      <div class="value"><?= $totalUsers ?></div>
      <div class="sub">kayıtlı hesap</div>
    </div>
    <div class="stat-card">
      <div class="label">PDF Eksik</div>
      <div class="value" style="color:#F5576C"><?= $totalDocs - $withPdf ?></div>
      <div class="sub">PDF henüz yüklenmedi</div>
    </div>
    <div class="stat-card">
      <div class="label">Çalışma Oturumu</div>
      <div class="value"><?= $totalStudy ?></div>
      <div class="sub">toplam kayıt</div>
    </div>
    <div class="stat-card">
      <div class="label">Aktif Denemeler</div>
      <div class="value"><?= $totalExams ?></div>
      <div class="sub"><?= $totalQuestions ?> soru toplam</div>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">
    <div class="card">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px">
        <h3 style="font-size:14px;font-weight:700">Son Eklenen Dokümanlar</h3>
        <a href="documents.php" style="font-size:12px;color:#7C73FF">Tümü →</a>
      </div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Başlık</th><th>Sınav</th><th>PDF</th></tr></thead>
          <tbody>
          <?php foreach($recentDocs as $d): ?>
          <tr>
            <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
              <a href="documents.php?edit=<?= $d['id'] ?>" style="color:#7C73FF"><?= htmlspecialchars($d['title']) ?></a>
            </td>
            <td><span class="badge badge-purple"><?= $d['exam_type'] ?></span></td>
            <td><?= $d['file_url'] ? '<span style="color:#43E97B">✓</span>' : '<span style="color:#F5576C">✗</span>' ?></td>
          </tr>
          <?php endforeach ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px">
        <h3 style="font-size:14px;font-weight:700">Son Kayıt Olan Kullanıcılar</h3>
        <a href="users.php" style="font-size:12px;color:#7C73FF">Tümü →</a>
      </div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Ad</th><th>E-posta</th><th>Tarih</th></tr></thead>
          <tbody>
          <?php foreach($recentUsers as $u): ?>
          <tr>
            <td><?= htmlspecialchars($u['name']) ?></td>
            <td style="color:#6B7280;font-size:12px"><?= htmlspecialchars($u['email']) ?></td>
            <td style="color:#6B7280;font-size:11px"><?= date('d.m.Y', strtotime($u['created_at'])) ?></td>
          </tr>
          <?php endforeach ?>
          <?php if(empty($recentUsers)): ?>
          <tr><td colspan="3" style="color:#6B7280;text-align:center;padding:20px">Henüz kullanıcı yok</td></tr>
          <?php endif ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>
<?php layoutEnd(); ?>
