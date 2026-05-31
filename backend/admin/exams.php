<?php
require_once 'config.php';
requireLogin();
require_once 'layout.php';

$db = db();

// ── Auto-migration: exam_date kolonu ──────────────────────────────────────────
$chk = $db->query("SHOW COLUMNS FROM `fb_exams` LIKE 'exam_date'");
if ($chk->rowCount() === 0) {
    $db->exec("ALTER TABLE `fb_exams` ADD COLUMN `exam_date` DATE NULL DEFAULT NULL AFTER `description`");
}

// ── SİL ──────────────────────────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $db->prepare("DELETE FROM fb_exams WHERE id=:id")
       ->execute([':id' => (int)$_GET['delete']]);
    header('Location: exams.php?msg=deleted'); exit;
}

// ── AKTİF TOGGLE ─────────────────────────────────────────────────────────────
if (isset($_GET['toggle'])) {
    $db->prepare("UPDATE fb_exams SET is_active = 1 - is_active WHERE id=:id")
       ->execute([':id' => (int)$_GET['toggle']]);
    header('Location: exams.php?msg=updated'); exit;
}

// ── KAYDET (ekle / güncelle) ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_exam'])) {
    $id       = (int)($_POST['id'] ?? 0);
    $examDate = trim($_POST['exam_date'] ?? '');
    // YYYY-MM-DD formatını doğrula
    if ($examDate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $examDate)) {
        $examDate = null;
    }

    $fields = [
        ':title'            => trim($_POST['title']             ?? ''),
        ':description'      => trim($_POST['description']       ?? '') ?: null,
        ':exam_date'        => $examDate ?: null,
        ':exam_type'        => $_POST['exam_type']              ?? 'YÖKDİL',
        ':difficulty'       => $_POST['difficulty']             ?? 'Orta',
        ':duration_minutes' => (int)($_POST['duration_minutes'] ?? 120),
        ':sort_order'       => (int)($_POST['sort_order']        ?? 0),
        ':is_active'        => isset($_POST['is_active']) ? 1 : 0,
    ];

    if ($id) {
        $qCount = (int)$db->query("SELECT COUNT(*) FROM fb_questions WHERE exam_id=$id")->fetchColumn();
        $fields[':question_count'] = $qCount;
        $fields[':id']             = $id;
        $db->prepare(
            "UPDATE fb_exams SET
                title=:title, description=:description, exam_date=:exam_date,
                exam_type=:exam_type, difficulty=:difficulty,
                duration_minutes=:duration_minutes, sort_order=:sort_order,
                is_active=:is_active, question_count=:question_count
             WHERE id=:id"
        )->execute($fields);
    } else {
        $db->prepare(
            "INSERT INTO fb_exams
                (title, description, exam_date, exam_type, difficulty,
                 duration_minutes, sort_order, is_active)
             VALUES
                (:title, :description, :exam_date, :exam_type, :difficulty,
                 :duration_minutes, :sort_order, :is_active)"
        )->execute($fields);
        $id = (int)$db->lastInsertId();
        // Otomatik push bildirimi
        sendAutoNotification(
            $db,
            '📝 Yeni Deneme Eklendi',
            $fields[':title'],
            ['screen' => 'exams']
        );
    }

    header("Location: exams.php?edit=$id&msg=saved"); exit;
}

// ─────────────────────────────────────────────────────────────────────────────
function sendAutoNotification(PDO $db, string $title, string $body, array $data = []): void {
    try {
        $tokens = $db->query("SELECT token FROM fb_push_tokens")->fetchAll(PDO::FETCH_COLUMN);
        if (empty($tokens)) return;

        $messages = array_map(fn($tok) => [
            'to' => $tok, 'title' => $title, 'body' => $body,
            'sound' => 'default', 'data' => $data,
        ], $tokens);

        $ch = curl_init('https://exp.host/--/api/v2/push/send');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($messages),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json','Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);

        $sent = 0; $failed = 0;
        $json = json_decode($resp, true);
        foreach (($json['data'] ?? []) as $item) {
            $item['status'] === 'ok' ? $sent++ : $failed++;
        }

        $db->exec("
        CREATE TABLE IF NOT EXISTS `fb_notifications_log` (
            `id` INT NOT NULL AUTO_INCREMENT, `title` VARCHAR(200) NOT NULL,
            `body` TEXT NOT NULL, `sent` INT NOT NULL DEFAULT 0,
            `failed` INT NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->prepare("INSERT INTO fb_notifications_log (title, body, sent, failed) VALUES (:t,:b,:s,:f)")
           ->execute([':t'=>$title,':b'=>$body,':s'=>$sent,':f'=>$failed]);
    } catch (\Throwable $e) {
        // Bildirim başarısız olursa sayfayı bozma
    }
}

// ── VERİ ─────────────────────────────────────────────────────────────────────
$editExam = null;
if (isset($_GET['edit'])) {
    $s = $db->prepare("SELECT * FROM fb_exams WHERE id=:id");
    $s->execute([':id' => (int)$_GET['edit']]);
    $editExam = $s->fetch();
}

$exams = $db->query(
    "SELECT e.*, (SELECT COUNT(*) FROM fb_questions q WHERE q.exam_id=e.id) AS real_qcount
     FROM fb_exams e ORDER BY e.sort_order ASC, e.id ASC"
)->fetchAll();

// Türkçe ay adları
function formatDateTR(?string $date): string {
    if (!$date) return '—';
    $months = ['','Oca','Şub','Mar','Nis','May','Haz','Tem','Ağu','Eyl','Eki','Kas','Ara'];
    [$y, $m, $d] = explode('-', $date);
    return "$d {$months[(int)$m]} $y";
}

$examTypeColors = ['YÖKDİL'=>'badge-purple','YDS'=>'badge-pink','YDT'=>'badge-teal'];
$diffColors     = ['Başlangıç'=>'badge-green','Orta'=>'badge-orange','İleri'=>'badge-pink'];

layoutStart('Denemeler', 'exams');
?>
<style>
/* Dark-theme date picker */
input[type="date"] {
  color-scheme: dark;
  background:#1A1A2E;
  border:1px solid #2A2A3E;
  border-radius:10px;
  padding:9px 12px;
  color:#F0F2FF;
  font-size:13px;
  outline:none;
  width:100%;
  cursor:pointer;
  transition:border-color .15s;
}
input[type="date"]:focus { border-color:#6C63FF; }
input[type="date"]::-webkit-calendar-picker-indicator {
  filter:invert(1) opacity(.6);
  cursor:pointer;
}
</style>

<div class="topbar">
  <div>
    <h1>Denemeler</h1>
    <div class="breadcrumb"><?= count($exams) ?> deneme listeleniyor</div>
  </div>
  <a href="#" class="btn btn-primary" onclick="openNewModal();return false">＋ Yeni Deneme</a>
</div>
<div class="content">

<?php if (isset($_GET['msg'])): ?>
<div class="alert alert-success">
  <?= $_GET['msg'] === 'saved'   ? '✓ Deneme kaydedildi.'
    : ($_GET['msg'] === 'deleted' ? '✓ Deneme silindi.'
    : '✓ İşlem tamamlandı.') ?>
</div>
<?php endif ?>

<!-- Tablo -->
<div class="card" style="padding:0;overflow:hidden">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Başlık</th>
          <th>Sınav Tarihi</th>
          <th>Tür</th>
          <th>Zorluk</th>
          <th>Soru</th>
          <th>Süre</th>
          <th>Aktif</th>
          <th>İşlemler</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($exams as $e): ?>
      <tr>
        <td style="color:#6B7280;font-size:12px"><?= $e['id'] ?></td>
        <td style="font-weight:600;max-width:220px">
          <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($e['title']) ?></div>
          <?php if ($e['description']): ?>
          <div style="font-size:11px;color:#6B7280;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
            <?= htmlspecialchars(mb_substr($e['description'], 0, 55)) ?>…
          </div>
          <?php endif ?>
        </td>
        <td>
          <?php if ($e['exam_date']): ?>
            <span style="font-size:12px;font-weight:600;color:#F0F2FF;background:#1E1C3A;padding:4px 10px;border-radius:8px;white-space:nowrap">
              📅 <?= formatDateTR($e['exam_date']) ?>
            </span>
          <?php else: ?>
            <span style="color:#3A3A4E;font-size:12px">—</span>
          <?php endif ?>
        </td>
        <td><span class="badge <?= $examTypeColors[$e['exam_type']] ?? 'badge-purple' ?>"><?= htmlspecialchars($e['exam_type']) ?></span></td>
        <td><span class="badge <?= $diffColors[$e['difficulty']] ?? 'badge-orange' ?>"><?= htmlspecialchars($e['difficulty']) ?></span></td>
        <td style="font-weight:700;color:#7C73FF"><?= (int)$e['real_qcount'] ?></td>
        <td style="color:#9CA3AF"><?= (int)$e['duration_minutes'] ?> dk</td>
        <td>
          <a href="exams.php?toggle=<?= $e['id'] ?>" style="font-size:18px;text-decoration:none" title="Aktiflik Değiştir">
            <?= $e['is_active'] ? '🟢' : '🔴' ?>
          </a>
        </td>
        <td>
          <div style="display:flex;gap:6px;align-items:center">
            <a href="questions.php?exam_id=<?= $e['id'] ?>" class="btn btn-sm btn-upload">Sorular →</a>
            <a href="#" onclick="openEditModal(<?= htmlspecialchars(json_encode($e), ENT_QUOTES) ?>);return false"
               class="btn btn-sm btn-edit">Düzenle</a>
            <a href="exams.php?delete=<?= $e['id'] ?>" class="btn btn-sm btn-delete"
               onclick="return confirm('Bu denemeyi silmek istediğine emin misin?')">Sil</a>
          </div>
        </td>
      </tr>
      <?php endforeach ?>
      <?php if (empty($exams)): ?>
      <tr><td colspan="9" style="text-align:center;color:#6B7280;padding:40px">Henüz deneme eklenmemiş.</td></tr>
      <?php endif ?>
      </tbody>
    </table>
  </div>
</div>

</div><!-- /content -->

<!-- Modal: Ekle / Düzenle -->
<div class="modal-overlay" id="exam-modal">
  <div class="modal" style="max-width:620px">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px">
      <h2 id="modal-title">Yeni Deneme</h2>
      <button onclick="closeModal('exam-modal')" style="background:none;border:none;color:#9CA3AF;font-size:20px;cursor:pointer">✕</button>
    </div>
    <form method="POST" action="exams.php">
      <input type="hidden" name="save_exam" value="1">
      <input type="hidden" name="id" id="form-id" value="0">
      <div class="form-grid">

        <div class="form-group full">
          <label>Başlık *</label>
          <input type="text" name="title" id="form-title" required placeholder="Deneme adı...">
        </div>

        <div class="form-group full">
          <label>Açıklama</label>
          <textarea name="description" id="form-description" rows="2"
            placeholder="Kısa açıklama (isteğe bağlı)..."></textarea>
        </div>

        <!-- Sınav Tarihi -->
        <div class="form-group full">
          <label>
            Sınav Tarihi
            <span style="font-weight:400;color:#6B7280;text-transform:none;font-size:11px;margin-left:6px">
              (gerçek sınavın yapıldığı tarih — isteğe bağlı)
            </span>
          </label>
          <div style="position:relative">
            <input type="date" name="exam_date" id="form-exam-date">
            <button type="button" id="clear-date-btn"
              onclick="document.getElementById('form-exam-date').value='';this.style.display='none'"
              style="display:none;position:absolute;right:38px;top:50%;transform:translateY(-50%);
                     background:none;border:none;color:#6B7280;cursor:pointer;font-size:16px;padding:4px"
              title="Tarihi temizle">✕</button>
          </div>
        </div>

        <div class="form-group">
          <label>Sınav Türü</label>
          <select name="exam_type" id="form-exam-type">
            <option value="YÖKDİL">YÖKDİL</option>
            <option value="YDS">YDS</option>
            <option value="YDT">YDT</option>
          </select>
        </div>

        <div class="form-group">
          <label>Zorluk</label>
          <select name="difficulty" id="form-difficulty">
            <option value="Başlangıç">Başlangıç</option>
            <option value="Orta">Orta</option>
            <option value="İleri">İleri</option>
          </select>
        </div>

        <div class="form-group">
          <label>Süre (dakika)</label>
          <input type="number" name="duration_minutes" id="form-duration" min="1" max="480" value="120">
        </div>

        <div class="form-group">
          <label>Sıralama</label>
          <input type="number" name="sort_order" id="form-sort" value="0" min="0">
        </div>

        <div class="form-group" style="flex-direction:row;align-items:center;gap:10px;padding-top:20px">
          <input type="checkbox" name="is_active" id="form-active" value="1" checked
            style="width:18px;height:18px;accent-color:#6C63FF">
          <label for="form-active"
            style="text-transform:none;font-size:13px;font-weight:600;letter-spacing:0;color:#F0F2FF;cursor:pointer">
            Aktif
          </label>
        </div>

      </div>
      <div style="display:flex;gap:10px;margin-top:24px;justify-content:flex-end">
        <button type="button" onclick="closeModal('exam-modal')" class="btn" style="background:#2A2A3E;color:#9CA3AF">İptal</button>
        <button type="submit" class="btn btn-primary">Kaydet</button>
      </div>
    </form>
  </div>
</div>

<script>
const dateInput   = document.getElementById('form-exam-date');
const clearDateBtn = document.getElementById('clear-date-btn');

dateInput.addEventListener('change', function() {
  clearDateBtn.style.display = this.value ? 'block' : 'none';
});

function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

function openNewModal() {
  document.getElementById('modal-title').textContent = 'Yeni Deneme';
  document.getElementById('form-id').value           = '0';
  document.getElementById('form-title').value        = '';
  document.getElementById('form-description').value  = '';
  document.getElementById('form-exam-date').value    = '';
  document.getElementById('form-exam-type').value    = 'YÖKDİL';
  document.getElementById('form-difficulty').value   = 'Orta';
  document.getElementById('form-duration').value     = '120';
  document.getElementById('form-sort').value         = '0';
  document.getElementById('form-active').checked     = true;
  clearDateBtn.style.display = 'none';
  openModal('exam-modal');
}

function openEditModal(exam) {
  document.getElementById('modal-title').textContent  = 'Deneme Düzenle';
  document.getElementById('form-id').value            = exam.id;
  document.getElementById('form-title').value         = exam.title;
  document.getElementById('form-description').value   = exam.description || '';
  document.getElementById('form-exam-date').value     = exam.exam_date || '';
  document.getElementById('form-exam-type').value     = exam.exam_type;
  document.getElementById('form-difficulty').value    = exam.difficulty;
  document.getElementById('form-duration').value      = exam.duration_minutes;
  document.getElementById('form-sort').value          = exam.sort_order;
  document.getElementById('form-active').checked      = exam.is_active == 1;
  clearDateBtn.style.display = exam.exam_date ? 'block' : 'none';
  openModal('exam-modal');
}

<?php if ($editExam): ?>
window.addEventListener('DOMContentLoaded', function() {
  openEditModal(<?= json_encode($editExam, JSON_UNESCAPED_UNICODE) ?>);
});
<?php endif ?>
</script>

<?php layoutEnd(); ?>
