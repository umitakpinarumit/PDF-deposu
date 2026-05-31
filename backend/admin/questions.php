<?php
require_once 'config.php';
requireLogin();
require_once 'layout.php';

$db = db();

$examId = (int)($_GET['exam_id'] ?? 0);
if ($examId <= 0) {
    header('Location: exams.php'); exit;
}

// Fetch exam info
$examStmt = $db->prepare("SELECT id, title, exam_type FROM fb_exams WHERE id=:id");
$examStmt->execute([':id' => $examId]);
$exam = $examStmt->fetch();
if (!$exam) { header('Location: exams.php'); exit; }

// Helper: update question_count on fb_exams
function syncQuestionCount(PDO $db, int $examId): void {
    $cnt = (int)$db->query("SELECT COUNT(*) FROM fb_questions WHERE exam_id=$examId")->fetchColumn();
    $db->prepare("UPDATE fb_exams SET question_count=:cnt WHERE id=:id")
       ->execute([':cnt' => $cnt, ':id' => $examId]);
}

// ── SİL ──────────────────────────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $db->prepare("DELETE FROM fb_questions WHERE id=:id AND exam_id=:eid")
       ->execute([':id' => (int)$_GET['delete'], ':eid' => $examId]);
    syncQuestionCount($db, $examId);
    header("Location: questions.php?exam_id=$examId&msg=deleted"); exit;
}

// ── KAYDET ────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_question'])) {
    $qid    = (int)($_POST['id'] ?? 0);
    $fields = [
        ':exam_id'        => $examId,
        ':question_text'  => trim($_POST['question_text']  ?? ''),
        ':option_a'       => trim($_POST['option_a']       ?? ''),
        ':option_b'       => trim($_POST['option_b']       ?? ''),
        ':option_c'       => trim($_POST['option_c']       ?? ''),
        ':option_d'       => trim($_POST['option_d']       ?? ''),
        ':option_e'       => trim($_POST['option_e']       ?? '') ?: null,
        ':correct_answer' => strtoupper(trim($_POST['correct_answer'] ?? 'A')),
        ':explanation'    => trim($_POST['explanation']    ?? '') ?: null,
        ':video_url'      => trim($_POST['video_url']      ?? '') ?: null,
        ':sort_order'     => (int)($_POST['sort_order']    ?? 0),
    ];

    if ($qid) {
        $fields[':id'] = $qid;
        $db->prepare(
            "UPDATE fb_questions SET
                question_text=:question_text, option_a=:option_a, option_b=:option_b,
                option_c=:option_c, option_d=:option_d, option_e=:option_e,
                correct_answer=:correct_answer, explanation=:explanation,
                video_url=:video_url, sort_order=:sort_order
             WHERE id=:id AND exam_id=:exam_id"
        )->execute($fields);
    } else {
        $db->prepare(
            "INSERT INTO fb_questions
                (exam_id, question_text, option_a, option_b, option_c, option_d,
                 option_e, correct_answer, explanation, video_url, sort_order)
             VALUES
                (:exam_id, :question_text, :option_a, :option_b, :option_c, :option_d,
                 :option_e, :correct_answer, :explanation, :video_url, :sort_order)"
        )->execute($fields);
    }

    syncQuestionCount($db, $examId);
    header("Location: questions.php?exam_id=$examId&msg=saved"); exit;
}

// ── VERİ ─────────────────────────────────────────────────────────────────────
$editQ = null;
if (isset($_GET['edit'])) {
    $s = $db->prepare("SELECT * FROM fb_questions WHERE id=:id AND exam_id=:eid");
    $s->execute([':id' => (int)$_GET['edit'], ':eid' => $examId]);
    $editQ = $s->fetch();
}

$questions = $db->prepare(
    "SELECT id, question_text, correct_answer, explanation, video_url, sort_order
     FROM fb_questions WHERE exam_id=:eid ORDER BY sort_order ASC, id ASC"
);
$questions->execute([':eid' => $examId]);
$questions = $questions->fetchAll();

layoutStart('Sorular', 'exams');
?>
<div class="topbar">
  <div>
    <h1>Sorular</h1>
    <div class="breadcrumb">
      <a href="exams.php" style="color:#7C73FF">← Denemelere Dön</a>
      &nbsp;·&nbsp;
      <span style="color:#9CA3AF"><?= htmlspecialchars($exam['title']) ?></span>
      &nbsp;
      <span class="badge badge-purple" style="font-size:10px"><?= htmlspecialchars($exam['exam_type']) ?></span>
    </div>
  </div>
  <div style="display:flex;gap:10px">
    <a href="#" class="btn btn-sm" style="background:#1E1C3A;color:#6C63FF;border:1px solid #6C63FF44"
       onclick="openModal('import-modal');return false">↑ İçe Aktar</a>
    <a href="#" class="btn btn-primary" onclick="openModal('q-modal');return false">＋ Yeni Soru</a>
  </div>
</div>
<div class="content">

<?php if (isset($_GET['msg'])): ?>
<div class="alert alert-success">
  <?= $_GET['msg'] === 'saved'   ? '✓ Soru kaydedildi.'
    : ($_GET['msg'] === 'deleted' ? '✓ Soru silindi.'
    : '✓ İşlem tamamlandı.') ?>
</div>
<?php endif ?>

<div class="card" style="padding:0;overflow:hidden">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Soru Metni</th>
          <th>Doğru</th>
          <th>Açıklama</th>
          <th>Video</th>
          <th>Sıra</th>
          <th>İşlemler</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($questions as $idx => $q): ?>
      <tr>
        <td style="color:#6B7280;font-size:12px"><?= $q['id'] ?></td>
        <td style="max-width:300px">
          <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:13px">
            <?= htmlspecialchars(mb_substr($q['question_text'], 0, 80)) ?>…
          </div>
        </td>
        <td><span class="badge badge-green" style="font-size:14px;font-weight:800"><?= htmlspecialchars($q['correct_answer']) ?></span></td>
        <td><?= $q['explanation'] ? '<span class="badge badge-teal">✓</span>' : '<span style="color:#6B7280;font-size:12px">—</span>' ?></td>
        <td><?= $q['video_url']   ? '<span class="badge badge-orange">▶</span>' : '<span style="color:#6B7280;font-size:12px">—</span>' ?></td>
        <td style="color:#6B7280"><?= (int)$q['sort_order'] ?></td>
        <td>
          <div style="display:flex;gap:6px">
            <a href="questions.php?exam_id=<?= $examId ?>&edit=<?= $q['id'] ?>" class="btn btn-sm btn-edit" onclick="loadQuestion(<?= $q['id'] ?>);openModal('q-modal');return false">Düzenle</a>
            <a href="questions.php?exam_id=<?= $examId ?>&delete=<?= $q['id'] ?>" class="btn btn-sm btn-delete" onclick="return confirm('Bu soruyu silmek istediğine emin misin?')">Sil</a>
          </div>
        </td>
      </tr>
      <?php endforeach ?>
      <?php if (empty($questions)): ?>
      <tr><td colspan="7" style="text-align:center;color:#6B7280;padding:40px">Henüz soru eklenmemiş.</td></tr>
      <?php endif ?>
      </tbody>
    </table>
  </div>
</div>

</div><!-- /content -->

<!-- Modal: Ekle / Düzenle -->
<div class="modal-overlay" id="q-modal">
  <div class="modal" style="max-width:700px">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px">
      <h2 id="q-modal-title">Yeni Soru</h2>
      <button onclick="closeModal('q-modal')" style="background:none;border:none;color:#9CA3AF;font-size:20px;cursor:pointer">✕</button>
    </div>
    <form method="POST" action="questions.php?exam_id=<?= $examId ?>">
      <input type="hidden" name="save_question" value="1">
      <input type="hidden" name="id" id="q-id" value="0">

      <div class="form-grid">

        <div class="form-group full">
          <label>Soru Metni *</label>
          <textarea name="question_text" id="q-text" rows="5" required placeholder="Soruyu buraya yazın..."></textarea>
        </div>

        <div class="form-group full">
          <label>Seçenek A *</label>
          <textarea name="option_a" id="q-oa" rows="2" required placeholder="A şıkkı..."></textarea>
        </div>
        <div class="form-group full">
          <label>Seçenek B *</label>
          <textarea name="option_b" id="q-ob" rows="2" required placeholder="B şıkkı..."></textarea>
        </div>
        <div class="form-group full">
          <label>Seçenek C *</label>
          <textarea name="option_c" id="q-oc" rows="2" required placeholder="C şıkkı..."></textarea>
        </div>
        <div class="form-group full">
          <label>Seçenek D *</label>
          <textarea name="option_d" id="q-od" rows="2" required placeholder="D şıkkı..."></textarea>
        </div>
        <div class="form-group full">
          <label>Seçenek E <span style="color:#6B7280">(isteğe bağlı)</span></label>
          <textarea name="option_e" id="q-oe" rows="2" placeholder="E şıkkı (5 seçenekli soru için)..."></textarea>
        </div>

        <div class="form-group">
          <label>Doğru Cevap *</label>
          <select name="correct_answer" id="q-correct">
            <option value="A">A</option>
            <option value="B">B</option>
            <option value="C">C</option>
            <option value="D">D</option>
            <option value="E">E</option>
          </select>
        </div>

        <div class="form-group">
          <label>Sıralama</label>
          <input type="number" name="sort_order" id="q-sort" value="0" min="0">
        </div>

        <div class="form-group full">
          <label>Açıklama <span style="color:#6B7280">(isteğe bağlı)</span></label>
          <textarea name="explanation" id="q-expl" rows="4" placeholder="Doğru cevabın neden doğru olduğunu açıklayın..."></textarea>
        </div>

        <div class="form-group full">
          <label>Video URL <span style="color:#6B7280">(isteğe bağlı — YouTube linki)</span></label>
          <input type="url" name="video_url" id="q-video" placeholder="https://www.youtube.com/watch?v=...">
        </div>

      </div>

      <div style="display:flex;gap:10px;margin-top:24px;justify-content:flex-end">
        <button type="button" onclick="closeModal('q-modal')" class="btn" style="background:#2A2A3E;color:#9CA3AF">İptal</button>
        <button type="submit" class="btn btn-primary">Kaydet</button>
      </div>
    </form>
  </div>
</div>

<?php
// Embed all questions data for JS edit fill
$questionsData = [];
$fullQ = $db->prepare("SELECT * FROM fb_questions WHERE exam_id=:eid");
$fullQ->execute([':eid' => $examId]);
foreach ($fullQ->fetchAll() as $fq) { $questionsData[(int)$fq['id']] = $fq; }
?>
<script>
var questionsData = <?= json_encode($questionsData, JSON_UNESCAPED_UNICODE) ?>;

function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

function resetForm() {
  document.getElementById('q-modal-title').textContent = 'Yeni Soru';
  document.getElementById('q-id').value      = '0';
  document.getElementById('q-text').value    = '';
  document.getElementById('q-oa').value      = '';
  document.getElementById('q-ob').value      = '';
  document.getElementById('q-oc').value      = '';
  document.getElementById('q-od').value      = '';
  document.getElementById('q-oe').value      = '';
  document.getElementById('q-correct').value = 'A';
  document.getElementById('q-sort').value    = '0';
  document.getElementById('q-expl').value    = '';
  document.getElementById('q-video').value   = '';
}

function loadQuestion(id) {
  var q = questionsData[id];
  if (!q) return;
  document.getElementById('q-modal-title').textContent = 'Soruyu Düzenle';
  document.getElementById('q-id').value      = q.id;
  document.getElementById('q-text').value    = q.question_text   || '';
  document.getElementById('q-oa').value      = q.option_a        || '';
  document.getElementById('q-ob').value      = q.option_b        || '';
  document.getElementById('q-oc').value      = q.option_c        || '';
  document.getElementById('q-od').value      = q.option_d        || '';
  document.getElementById('q-oe').value      = q.option_e        || '';
  document.getElementById('q-correct').value = q.correct_answer  || 'A';
  document.getElementById('q-sort').value    = q.sort_order      || '0';
  document.getElementById('q-expl').value    = q.explanation     || '';
  document.getElementById('q-video').value   = q.video_url       || '';
}

<?php if ($editQ): ?>
window.addEventListener('DOMContentLoaded', function() {
  loadQuestion(<?= (int)$editQ['id'] ?>);
  openModal('q-modal');
});
<?php endif ?>
</script>

<!-- ── İçe Aktarma Modalı ──────────────────────────────────────────────────── -->
<div class="modal-overlay" id="import-modal">
  <div class="modal" style="max-width:780px">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px">
      <h2>Soruları İçe Aktar</h2>
      <button onclick="closeModal('import-modal')" style="background:none;border:none;color:#9CA3AF;font-size:20px;cursor:pointer">✕</button>
    </div>

    <!-- Format açıklaması -->
    <div style="background:#0E0E1A;border:1px solid #2A2A3E;border-radius:12px;padding:16px;margin-bottom:16px;font-size:12px;color:#9CA3AF;line-height:1.7">
      <div style="display:flex;gap:24px;flex-wrap:wrap">
        <div>
          <div style="color:#6C63FF;font-weight:700;margin-bottom:6px">CSV formatı</div>
          <code style="color:#F0F2FF;font-size:11px">question_text, option_a, option_b, option_c, option_d, option_e*, correct_answer, explanation*, video_url*</code>
          <div style="margin-top:4px">* isteğe bağlı — boş bırakılabilir</div>
        </div>
        <div>
          <div style="color:#F093FB;font-weight:700;margin-bottom:6px">JSON formatı</div>
          <code style="color:#F0F2FF;font-size:11px">[{"question_text":"...","option_a":"...","correct_answer":"A"}]</code>
        </div>
      </div>
      <div style="display:flex;gap:10px;margin-top:12px">
        <button onclick="downloadTemplate('csv')" class="btn btn-sm" style="background:#1A2A1E;color:#43E97B;border:1px solid #43E97B44;font-size:11px">↓ CSV Şablon</button>
        <button onclick="downloadTemplate('json')" class="btn btn-sm" style="background:#1A1A2E;color:#F093FB;border:1px solid #F093FB44;font-size:11px">↓ JSON Şablon</button>
      </div>
    </div>

    <!-- Dosya yükleme -->
    <div id="import-drop" onclick="document.getElementById('import-file').click()"
      style="border:2px dashed #2A2A3E;border-radius:12px;padding:32px;text-align:center;cursor:pointer;transition:border-color .2s;margin-bottom:16px">
      <div style="font-size:28px;margin-bottom:8px">📂</div>
      <div style="color:#9CA3AF;font-size:13px">CSV veya JSON dosyasını buraya sürükle ya da tıkla</div>
      <div id="import-file-name" style="margin-top:8px;font-size:12px;color:#6C63FF;font-weight:600"></div>
    </div>
    <input type="file" id="import-file" accept=".csv,.json,text/csv,application/json" style="display:none">

    <!-- Önizleme -->
    <div id="import-preview" style="display:none">
      <div style="font-size:11px;font-weight:700;color:#6B7280;text-transform:uppercase;letter-spacing:.5px;margin-bottom:10px">
        Önizleme — <span id="preview-count">0</span> soru
      </div>
      <div style="max-height:280px;overflow-y:auto;border:1px solid #2A2A3E;border-radius:10px">
        <table style="width:100%;border-collapse:collapse;font-size:12px">
          <thead style="position:sticky;top:0;background:#1A1A2E">
            <tr style="color:#6B7280">
              <th style="padding:8px 12px;text-align:left;width:36px">#</th>
              <th style="padding:8px 12px;text-align:left">Soru</th>
              <th style="padding:8px 12px;text-align:left;width:180px">A şıkkı</th>
              <th style="padding:8px 12px;text-align:left;width:60px">Doğru</th>
              <th style="padding:8px 12px;text-align:left;width:60px">Açıkl.</th>
            </tr>
          </thead>
          <tbody id="preview-tbody"></tbody>
        </table>
      </div>
      <div id="import-errors" style="display:none;margin-top:10px;background:#2A0A0A;border:1px solid #F5576C44;border-radius:8px;padding:10px;font-size:12px;color:#F5576C"></div>
    </div>

    <div style="display:flex;gap:10px;margin-top:20px;justify-content:flex-end;align-items:center">
      <span id="import-status" style="font-size:12px;color:#6B7280;flex:1"></span>
      <button type="button" onclick="closeModal('import-modal')" class="btn" style="background:#2A2A3E;color:#9CA3AF">İptal</button>
      <button id="do-import-btn" onclick="doImport()" class="btn btn-primary" disabled style="min-width:160px">Soruları İçe Aktar</button>
    </div>
  </div>
</div>

<script>
// ── Şablon indirme ───────────────────────────────────────────────────────────
function downloadTemplate(type) {
  if (type === 'csv') {
    const header = 'question_text,option_a,option_b,option_c,option_d,option_e,correct_answer,explanation,video_url';
    const example = '"The word \\"ephemeral\\" most closely means","Temporary","Permanent","Beautiful","Dangerous","","A","Ephemeral means lasting a very short time.",""';
    const blob = new Blob([header + '\n' + example], { type: 'text/csv;charset=utf-8;' });
    const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: 'sorular_sablonu.csv' });
    a.click();
  } else {
    const data = JSON.stringify([{
      "question_text": "The word 'ephemeral' most closely means",
      "option_a": "Temporary", "option_b": "Permanent",
      "option_c": "Beautiful", "option_d": "Dangerous",
      "option_e": "", "correct_answer": "A",
      "explanation": "Ephemeral means lasting a very short time.",
      "video_url": ""
    }], null, 2);
    const blob = new Blob([data], { type: 'application/json' });
    const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: 'sorular_sablonu.json' });
    a.click();
  }
}

// ── CSV parser ───────────────────────────────────────────────────────────────
function parseCSV(text) {
  const lines = text.trim().split(/\r?\n/);
  if (lines.length < 2) return [];
  const headers = splitCSVLine(lines[0]).map(h => h.toLowerCase().replace(/\s+/g,'_'));
  const COLS = ['question_text','option_a','option_b','option_c','option_d','option_e','correct_answer','explanation','video_url'];
  return lines.slice(1).filter(l => l.trim()).map(line => {
    const cells = splitCSVLine(line);
    const obj = {};
    COLS.forEach((col, i) => { obj[col] = (cells[i] || '').trim(); });
    return obj;
  });
}

function splitCSVLine(line) {
  const result = []; let cur = ''; let inQ = false;
  for (let i = 0; i < line.length; i++) {
    const ch = line[i];
    if (ch === '"') {
      if (inQ && line[i+1] === '"') { cur += '"'; i++; }
      else { inQ = !inQ; }
    } else if (ch === ',' && !inQ) { result.push(cur); cur = ''; }
    else { cur += ch; }
  }
  result.push(cur);
  return result;
}

// ── State ────────────────────────────────────────────────────────────────────
let parsedQuestions = [];

// ── File input ───────────────────────────────────────────────────────────────
const importFile = document.getElementById('import-file');
const importDrop = document.getElementById('import-drop');

importDrop.addEventListener('dragover', e => { e.preventDefault(); importDrop.style.borderColor='#6C63FF'; });
importDrop.addEventListener('dragleave', () => { importDrop.style.borderColor='#2A2A3E'; });
importDrop.addEventListener('drop', e => {
  e.preventDefault(); importDrop.style.borderColor='#2A2A3E';
  const file = e.dataTransfer.files[0];
  if (file) handleFile(file);
});
importFile.addEventListener('change', function() { if (this.files[0]) handleFile(this.files[0]); });

function handleFile(file) {
  document.getElementById('import-file-name').textContent = '📄 ' + file.name;
  const reader = new FileReader();
  reader.onload = e => {
    const text = e.target.result;
    try {
      if (file.name.endsWith('.json')) {
        parsedQuestions = JSON.parse(text);
        if (!Array.isArray(parsedQuestions)) throw new Error('JSON dizisi olmalı');
      } else {
        parsedQuestions = parseCSV(text);
      }
      showPreview(parsedQuestions);
    } catch(err) {
      document.getElementById('import-status').textContent = '✗ Parse hatası: ' + err.message;
      document.getElementById('import-status').style.color = '#F5576C';
      parsedQuestions = [];
      document.getElementById('do-import-btn').disabled = true;
    }
  };
  reader.readAsText(file, 'UTF-8');
}

function showPreview(rows) {
  const tbody = document.getElementById('preview-tbody');
  tbody.innerHTML = '';
  rows.slice(0, 50).forEach((r, i) => {
    const tr = document.createElement('tr');
    tr.style.cssText = 'border-top:1px solid #1A1A2E';
    const ca = (r.correct_answer || '').toUpperCase();
    const ok = ['A','B','C','D','E'].includes(ca);
    tr.innerHTML = `
      <td style="padding:7px 12px;color:#6B7280">${i+1}</td>
      <td style="padding:7px 12px;color:#F0F2FF;max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(r.question_text||'')}</td>
      <td style="padding:7px 12px;color:#9CA3AF;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(r.option_a||'')}</td>
      <td style="padding:7px 12px"><span style="font-weight:700;color:${ok?'#43E97B':'#F5576C'}">${esc(ca||'—')}</span></td>
      <td style="padding:7px 12px;color:#6B7280">${r.explanation ? '✓' : '—'}</td>`;
    tbody.appendChild(tr);
  });
  if (rows.length > 50) {
    const tr = document.createElement('tr');
    tr.innerHTML = `<td colspan="5" style="padding:8px 12px;color:#6B7280;font-style:italic;text-align:center">... ve ${rows.length-50} soru daha</td>`;
    tbody.appendChild(tr);
  }
  document.getElementById('preview-count').textContent = rows.length;
  document.getElementById('import-preview').style.display = 'block';
  document.getElementById('import-status').textContent = rows.length > 0 ? `${rows.length} soru yüklenmeye hazır` : 'Soru bulunamadı';
  document.getElementById('import-status').style.color = rows.length > 0 ? '#43E97B' : '#F5576C';
  document.getElementById('do-import-btn').disabled = rows.length === 0;
}

function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

// ── İçe Aktar ────────────────────────────────────────────────────────────────
function doImport() {
  if (parsedQuestions.length === 0) return;
  const btn = document.getElementById('do-import-btn');
  btn.disabled = true;
  btn.textContent = 'Ekleniyor...';
  document.getElementById('import-status').textContent = '';

  fetch('import_questions.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ exam_id: <?= $examId ?>, questions: parsedQuestions })
  })
  .then(r => r.json())
  .then(res => {
    if (res.success) {
      const errBox = document.getElementById('import-errors');
      if (res.errors && res.errors.length > 0) {
        errBox.style.display = 'block';
        errBox.innerHTML = '<b>Uyarılar:</b><br>' + res.errors.map(esc).join('<br>');
      }
      document.getElementById('import-status').textContent = `✓ ${res.inserted} soru eklendi!`;
      document.getElementById('import-status').style.color = '#43E97B';
      btn.textContent = '✓ Tamamlandı';
      setTimeout(() => location.reload(), 1200);
    } else {
      document.getElementById('import-status').textContent = '✗ ' + (res.error || 'Hata');
      document.getElementById('import-status').style.color = '#F5576C';
      btn.disabled = false;
      btn.textContent = 'Soruları İçe Aktar';
    }
  })
  .catch(() => {
    document.getElementById('import-status').textContent = '✗ Bağlantı hatası';
    document.getElementById('import-status').style.color = '#F5576C';
    btn.disabled = false;
    btn.textContent = 'Soruları İçe Aktar';
  });
}
</script>

<?php layoutEnd(); ?>
