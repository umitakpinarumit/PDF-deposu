<?php
require_once 'config.php';
requireLogin();
require_once 'layout.php';

$db = db();
$uid = (int)($_GET['id'] ?? 0);
if (!$uid) { header('Location: users.php'); exit; }

// ── Kullanıcı temel bilgi ────────────────────────────────────────────────────
$user = $db->prepare("SELECT * FROM fb_users WHERE id=:id");
$user->execute([':id' => $uid]);
$user = $user->fetch();
if (!$user) { header('Location: users.php'); exit; }

// ── Özet istatistikler ───────────────────────────────────────────────────────
$stats = $db->prepare(
    "SELECT COALESCE(SUM(sh.duration_sec),0)       AS total_sec,
            COUNT(DISTINCT sh.document_id)          AS opened_docs,
            (SELECT COUNT(*) FROM fb_favorites WHERE user_id=:uid2) AS favorites
     FROM fb_study_history sh WHERE sh.user_id=:uid"
);
$stats->execute([':uid' => $uid, ':uid2' => $uid]);
$stats = $stats->fetch();

// ── Bugünkü çalışma ──────────────────────────────────────────────────────────
$todayRow = $db->prepare(
    "SELECT COALESCE(SUM(duration_sec),0) FROM fb_study_history
     WHERE user_id=:uid AND DATE(created_at)=CURDATE()"
);
$todayRow->execute([':uid' => $uid]);
$todaySec = (int)$todayRow->fetchColumn();

// ── Streak ──────────────────────────────────────────────────────────────────
$daysQ = $db->prepare(
    "SELECT DATE(created_at) AS d FROM fb_study_history
     WHERE user_id=:uid GROUP BY DATE(created_at) ORDER BY d DESC LIMIT 366"
);
$daysQ->execute([':uid' => $uid]);
$studyDays = $daysQ->fetchAll(PDO::FETCH_COLUMN);
$streak = 0;
if (!empty($studyDays)) {
    $today = new DateTimeImmutable('today');
    $yesterday = $today->modify('-1 day');
    $first = new DateTimeImmutable($studyDays[0]);
    if ($first->format('Y-m-d') === $today->format('Y-m-d')
        || $first->format('Y-m-d') === $yesterday->format('Y-m-d')) {
        $streak = 1; $prev = $first;
        for ($i = 1; $i < count($studyDays); $i++) {
            $cur = new DateTimeImmutable($studyDays[$i]);
            if ((int)$prev->diff($cur)->days === 1) { $streak++; $prev = $cur; } else break;
        }
    }
}

// ── Son 14 günlük çalışma ────────────────────────────────────────────────────
$weekQ = $db->prepare(
    "SELECT DATE(created_at) AS day, ROUND(SUM(duration_sec)/60) AS minutes
     FROM fb_study_history
     WHERE user_id=:uid AND created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
     GROUP BY DATE(created_at)"
);
$weekQ->execute([':uid' => $uid]);
$rawWeek = $weekQ->fetchAll(PDO::FETCH_KEY_PAIR);
$chartDays = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $chartDays[] = ['date' => $d, 'minutes' => (int)($rawWeek[$d] ?? 0)];
}
$maxMin = max(1, max(array_column($chartDays, 'minutes')));

// ── Sınav tipi dağılımı ──────────────────────────────────────────────────────
$examTypeQ = $db->prepare(
    "SELECT d.exam_type, ROUND(SUM(sh.duration_sec)/60) AS minutes
     FROM fb_study_history sh JOIN fb_documents d ON d.id=sh.document_id
     WHERE sh.user_id=:uid GROUP BY d.exam_type ORDER BY minutes DESC"
);
$examTypeQ->execute([':uid' => $uid]);
$examTypes = $examTypeQ->fetchAll();
$totalExamMin = max(1, array_sum(array_column($examTypes, 'minutes')));

// ── Zorluk dağılımı ──────────────────────────────────────────────────────────
$diffQ = $db->prepare(
    "SELECT d.difficulty, COUNT(DISTINCT sh.document_id) AS cnt
     FROM fb_study_history sh JOIN fb_documents d ON d.id=sh.document_id
     WHERE sh.user_id=:uid AND d.difficulty IS NOT NULL GROUP BY d.difficulty"
);
$diffQ->execute([':uid' => $uid]);
$diffs = $diffQ->fetchAll();
$totalDiffs = max(1, array_sum(array_column($diffs, 'cnt')));

// ── Kategori dağılımı ────────────────────────────────────────────────────────
$catQ = $db->prepare(
    "SELECT c.name AS cat_name, c.slug, COUNT(DISTINCT sh.document_id) AS cnt,
            ROUND(SUM(sh.duration_sec)/60) AS minutes
     FROM fb_study_history sh
     JOIN fb_documents d ON d.id=sh.document_id
     LEFT JOIN fb_categories c ON c.id=d.category_id
     WHERE sh.user_id=:uid GROUP BY c.id, c.name, c.slug ORDER BY minutes DESC"
);
$catQ->execute([':uid' => $uid]);
$cats = $catQ->fetchAll();

// ── Deneme sonuçları ────────────────────────────────────────────────────────
$examResults = [];
try {
    $erQ = $db->prepare(
        "SELECT er.id, er.score, er.total, er.time_spent_seconds, er.completed_at,
                e.title AS exam_title, e.exam_type
         FROM fb_exam_results er JOIN fb_exams e ON e.id=er.exam_id
         WHERE er.user_id=:uid ORDER BY er.completed_at DESC LIMIT 20"
    );
    $erQ->execute([':uid' => $uid]);
    $examResults = $erQ->fetchAll();
} catch (PDOException $e) {}

$examsTaken = count($examResults);
$bestScore  = $examsTaken ? max(array_map(fn($r) => $r['total'] ? round($r['score']/$r['total']*100) : 0, $examResults)) : null;
$avgScore   = $examsTaken ? round(array_sum(array_map(fn($r) => $r['total'] ? round($r['score']/$r['total']*100) : 0, $examResults)) / $examsTaken) : null;

// ── Son açılan dokümanlar ────────────────────────────────────────────────────
$recentQ = $db->prepare(
    "SELECT sh.document_id, MAX(sh.created_at) AS last_opened,
            SUM(sh.duration_sec) AS duration_sec, d.title, d.exam_type, d.difficulty,
            c.name AS cat_name
     FROM fb_study_history sh
     JOIN fb_documents d ON d.id=sh.document_id
     LEFT JOIN fb_categories c ON c.id=d.category_id
     WHERE sh.user_id=:uid
     GROUP BY sh.document_id, d.title, d.exam_type, d.difficulty, c.name
     ORDER BY last_opened DESC LIMIT 15"
);
$recentQ->execute([':uid' => $uid]);
$recentDocs = $recentQ->fetchAll();

$totalMin = (int)round($stats['total_sec'] / 60);

layoutStart('Kullanıcı Detayı', 'users');
?>
<style>
.bar-wrap { display:flex; align-items:flex-end; gap:4px; height:80px; margin-top:12px; }
.bar      { flex:1; border-radius:4px 4px 0 0; min-height:2px; background:linear-gradient(180deg,#6C63FF,#9B59B6); position:relative; transition:height .3s; }
.bar:hover::after { content:attr(data-tip); position:absolute; top:-26px; left:50%; transform:translateX(-50%);
  background:#1A1A2E; color:#F0F2FF; font-size:10px; padding:2px 6px; border-radius:4px; white-space:nowrap; }
.bar-label { font-size:9px; color:#6B7280; text-align:center; margin-top:4px; }
.bar-row  { flex:1; }
.prog-bar { height:8px; border-radius:4px; background:#6C63FF; margin-top:6px; }
.section-title { font-size:11px; font-weight:700; color:#6B7280; text-transform:uppercase; letter-spacing:.5px; margin:24px 0 12px; }
</style>

<div class="topbar">
  <div>
    <h1><?= htmlspecialchars($user['name']) ?></h1>
    <div class="breadcrumb">
      <a href="users.php" style="color:#6C63FF;text-decoration:none">← Kullanıcılar</a>
      · <?= htmlspecialchars($user['email']) ?>
      · Kayıt: <?= date('d.m.Y', strtotime($user['created_at'])) ?>
    </div>
  </div>
  <span class="badge <?= $user['is_active'] ? 'badge-green' : 'badge-pink' ?>" style="font-size:13px;padding:8px 16px">
    <?= $user['is_active'] ? 'Aktif' : 'Pasif' ?>
  </span>
</div>

<div class="content">

<!-- ── Özet Kartlar ─────────────────────────────────────────────────────────── -->
<div class="stat-grid" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr))">
  <div class="stat-card">
    <div class="label">Toplam Çalışma</div>
    <div class="value"><?= floor($totalMin/60) ?>sa <?= $totalMin%60 ?>dk</div>
  </div>
  <div class="stat-card">
    <div class="label">Bugün</div>
    <div class="value"><?= round($todaySec/60) ?>dk</div>
  </div>
  <div class="stat-card">
    <div class="label">Seri</div>
    <div class="value"><?= $streak ?> gün <?= $streak > 0 ? '🔥' : '' ?></div>
  </div>
  <div class="stat-card">
    <div class="label">Açılan Dok.</div>
    <div class="value"><?= $stats['opened_docs'] ?></div>
  </div>
  <div class="stat-card">
    <div class="label">Favoriler</div>
    <div class="value"><?= $stats['favorites'] ?></div>
  </div>
  <div class="stat-card">
    <div class="label">Denemeler</div>
    <div class="value"><?= $examsTaken ?></div>
  </div>
  <?php if($examsTaken > 0): ?>
  <div class="stat-card">
    <div class="label">Ort. Puan</div>
    <div class="value" style="color:<?= $avgScore >= 70 ? '#43E97B' : ($avgScore >= 50 ? '#F5A623' : '#F5576C') ?>">
      %<?= $avgScore ?>
    </div>
  </div>
  <div class="stat-card">
    <div class="label">En İyi Puan</div>
    <div class="value" style="color:#6C63FF">%<?= $bestScore ?></div>
  </div>
  <?php endif ?>
</div>

<!-- ── Son 14 Gün Çalışma Grafiği ──────────────────────────────────────────── -->
<div class="card" style="padding:20px">
  <div class="section-title">Son 14 Gün — Günlük Çalışma (dakika)</div>
  <div class="bar-wrap">
    <?php foreach($chartDays as $day): ?>
    <div class="bar-row">
      <div class="bar" style="height:<?= max(2, round($day['minutes']/$maxMin*76)) ?>px"
           data-tip="<?= $day['minutes'] ?>dk"></div>
      <div class="bar-label"><?= date('d/m', strtotime($day['date'])) ?></div>
    </div>
    <?php endforeach ?>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;margin-top:16px">

<!-- ── Sınav Tipi Dağılımı ─────────────────────────────────────────────────── -->
<div class="card" style="padding:20px">
  <div class="section-title" style="margin-top:0">Sınav Türü</div>
  <?php if(empty($examTypes)): ?>
    <p style="color:#6B7280;font-size:13px">Henüz veri yok</p>
  <?php else: ?>
    <?php foreach($examTypes as $et): $pct = round($et['minutes']/$totalExamMin*100); ?>
    <div style="margin-bottom:12px">
      <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px">
        <span style="font-weight:600;color:#F0F2FF"><?= htmlspecialchars($et['exam_type']) ?></span>
        <span style="color:#6B7280"><?= $et['minutes'] ?>dk · %<?= $pct ?></span>
      </div>
      <div style="background:#2A2A3E;border-radius:4px;height:6px">
        <div class="prog-bar" style="width:<?= $pct ?>%;background:#6C63FF"></div>
      </div>
    </div>
    <?php endforeach ?>
  <?php endif ?>
</div>

<!-- ── Zorluk Dağılımı ─────────────────────────────────────────────────────── -->
<div class="card" style="padding:20px">
  <div class="section-title" style="margin-top:0">Zorluk Seviyesi</div>
  <?php
    $diffColors = ['Başlangıç'=>'#43E97B','Orta'=>'#F5A623','İleri'=>'#F5576C'];
    if(empty($diffs)): ?>
    <p style="color:#6B7280;font-size:13px">Henüz veri yok</p>
  <?php else: ?>
    <?php foreach($diffs as $df): $pct = round($df['cnt']/$totalDiffs*100); ?>
    <div style="margin-bottom:12px">
      <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px">
        <span style="font-weight:600;color:#F0F2FF"><?= htmlspecialchars($df['difficulty']) ?></span>
        <span style="color:#6B7280"><?= $df['cnt'] ?> dok · %<?= $pct ?></span>
      </div>
      <div style="background:#2A2A3E;border-radius:4px;height:6px">
        <div class="prog-bar" style="width:<?= $pct ?>%;background:<?= $diffColors[$df['difficulty']] ?? '#6C63FF' ?>"></div>
      </div>
    </div>
    <?php endforeach ?>
  <?php endif ?>
</div>

<!-- ── Kategori Dağılımı ───────────────────────────────────────────────────── -->
<div class="card" style="padding:20px">
  <div class="section-title" style="margin-top:0">Kategoriler</div>
  <?php if(empty($cats)): ?>
    <p style="color:#6B7280;font-size:13px">Henüz veri yok</p>
  <?php else: ?>
    <?php $maxCatMin = max(1, max(array_column($cats,'minutes'))); ?>
    <?php foreach($cats as $cat): $pct = round($cat['minutes']/$maxCatMin*100); ?>
    <div style="margin-bottom:12px">
      <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px">
        <span style="font-weight:600;color:#F0F2FF"><?= htmlspecialchars($cat['cat_name'] ?? '—') ?></span>
        <span style="color:#6B7280"><?= $cat['cnt'] ?> dok · <?= $cat['minutes'] ?>dk</span>
      </div>
      <div style="background:#2A2A3E;border-radius:4px;height:6px">
        <div class="prog-bar" style="width:<?= $pct ?>%;background:#F093FB"></div>
      </div>
    </div>
    <?php endforeach ?>
  <?php endif ?>
</div>

</div><!-- /grid -->

<!-- ── Deneme Sonuçları ─────────────────────────────────────────────────────── -->
<?php if(!empty($examResults)): ?>
<div class="section-title">Deneme Sonuçları</div>
<div class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Sınav</th><th>Tür</th><th>Doğru</th><th>Puan</th><th>Süre</th><th>Tarih</th></tr>
      </thead>
      <tbody>
      <?php foreach($examResults as $er):
        $pct  = $er['total'] ? round($er['score']/$er['total']*100) : 0;
        $color = $pct >= 70 ? '#43E97B' : ($pct >= 50 ? '#F5A623' : '#F5576C');
        $spent = $er['time_spent_seconds'];
        $timeStr = $spent ? floor($spent/60).'dk '.($spent%60).'sn' : '—';
      ?>
      <tr>
        <td style="font-weight:600;font-size:13px;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
          <?= htmlspecialchars($er['exam_title']) ?>
        </td>
        <td><span class="badge badge-purple"><?= $er['exam_type'] ?></span></td>
        <td style="font-size:12px;color:#9CA3AF"><?= $er['score'] ?>/<?= $er['total'] ?></td>
        <td><span style="font-weight:700;font-size:14px;color:<?= $color ?>">%<?= $pct ?></span></td>
        <td style="font-size:12px;color:#6B7280"><?= $timeStr ?></td>
        <td style="font-size:11px;color:#6B7280"><?= date('d.m.Y H:i', strtotime($er['completed_at'])) ?></td>
      </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif ?>

<!-- ── Son Açılan Dokümanlar ────────────────────────────────────────────────── -->
<?php if(!empty($recentDocs)): ?>
<div class="section-title">Son Açılan Dokümanlar</div>
<div class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Doküman</th><th>Kategori</th><th>Sınav</th><th>Zorluk</th><th>Süre</th><th>Son Açılış</th></tr>
      </thead>
      <tbody>
      <?php foreach($recentDocs as $doc):
        $dm = round($doc['duration_sec']/60);
      ?>
      <tr>
        <td style="font-weight:600;font-size:13px;max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
          <?= htmlspecialchars($doc['title']) ?>
        </td>
        <td><span class="badge badge-teal"><?= htmlspecialchars($doc['cat_name'] ?? '—') ?></span></td>
        <td><span class="badge badge-purple"><?= $doc['exam_type'] ?></span></td>
        <td style="font-size:12px;color:#9CA3AF"><?= $doc['difficulty'] ?></td>
        <td style="font-size:12px;color:#9CA3AF">
          <?= $dm > 0 ? ($dm >= 60 ? floor($dm/60).'sa '.($dm%60).'dk' : $dm.'dk') : '—' ?>
        </td>
        <td style="font-size:11px;color:#6B7280"><?= date('d.m.Y H:i', strtotime($doc['last_opened'])) ?></td>
      </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif ?>

<?php if(empty($recentDocs) && empty($examResults)): ?>
<div class="card" style="padding:48px;text-align:center">
  <div style="font-size:32px;margin-bottom:12px">📭</div>
  <div style="color:#6B7280;font-size:14px">Bu kullanıcı henüz hiç aktivite yapmamış.</div>
</div>
<?php endif ?>

</div><!-- /content -->
<?php layoutEnd(); ?>
