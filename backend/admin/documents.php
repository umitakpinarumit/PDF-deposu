<?php
require_once 'config.php';
requireLogin();
require_once 'layout.php';

$db = db();

// content_text kolonu yoksa otomatik oluştur
$chk = $db->prepare(
    "SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fb_documents' AND COLUMN_NAME = 'content_text'"
);
$chk->execute();
if ((int)$chk->fetchColumn() === 0) {
    $db->exec("ALTER TABLE `fb_documents` ADD COLUMN `content_text` MEDIUMTEXT NULL DEFAULT NULL");
}

// ── SİL ──────────────────────────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $db->prepare("UPDATE fb_documents SET is_active=0 WHERE id=:id")
       ->execute([':id' => (int)$_GET['delete']]);
    header('Location: documents.php?msg=deleted'); exit;
}

// ── TOPLU SİL ─────────────────────────────────────────────────────────────────
if (isset($_GET['delete_all']) && $_GET['delete_all'] === 'confirm') {
    $db->exec("UPDATE fb_documents SET is_active=0");
    header('Location: documents.php?msg=all_deleted'); exit;
}
if (isset($_GET['hard_delete_all']) && $_GET['hard_delete_all'] === 'confirm') {
    $db->exec("DELETE FROM fb_documents");
    $db->exec("ALTER TABLE fb_documents AUTO_INCREMENT = 1");
    header('Location: documents.php?msg=all_deleted'); exit;
}

// ── KAYDET (ekle / güncelle) ──────────────────────────────────────────────────
$saveMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_doc'])) {
    $id         = (int)($_POST['id'] ?? 0);
    $catId      = (int)($_POST['category_id'] ?? 0);
    $fields = [
        ':title'           => trim($_POST['title']       ?? ''),
        ':subtitle'        => trim($_POST['subtitle']    ?? ''),
        ':category_id'     => $catId ?: null,
        ':exam_type'       => $_POST['exam_type']        ?? 'YÖKDİL',
        ':pages'           => (int)($_POST['pages']      ?? 0),
        ':file_size'       => trim($_POST['file_size']   ?? ''),
        ':file_url'        => trim($_POST['file_url']    ?? '') ?: null,
        ':thumbnail_color' => $_POST['thumbnail_color']  ?? '#6C63FF',
        ':difficulty'      => $_POST['difficulty']       ?? 'Orta',
        ':video_url'       => trim($_POST['video_url']   ?? '') ?: null,
        ':has_video'       => empty($_POST['video_url']) ? 0 : 1,
        ':is_new'          => isset($_POST['is_new']) ? 1 : 0,
        ':is_active'       => isset($_POST['is_active']) ? 1 : 0,
        ':sort_order'      => (int)($_POST['sort_order'] ?? 0),
    ];
    if ($id) {
        $sets = implode(', ', array_map(fn($k) => substr($k,1)."=$k", array_keys($fields)));
        $fields[':id'] = $id;
        $db->prepare("UPDATE fb_documents SET $sets WHERE id=:id")->execute($fields);
        $saveMsg = 'updated';
    } else {
        $cols = implode(',', array_map(fn($k) => substr($k,1), array_keys($fields)));
        $vals = implode(',', array_keys($fields));
        $db->prepare("INSERT INTO fb_documents ($cols,is_active) VALUES ($vals,1)")->execute($fields);
        $id = (int)$db->lastInsertId();
        $saveMsg = 'created';
        // Otomatik push bildirimi
        sendAutoNotification(
            $db,
            '📄 Yeni Doküman Eklendi',
            $fields[':title'],
            ['screen' => 'library']
        );
    }
    header("Location: documents.php?edit=$id&msg=$saveMsg"); exit;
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
$editDoc  = null;
if (isset($_GET['edit'])) {
    $editDoc = $db->prepare(
        "SELECT d.*,c.slug FROM fb_documents d LEFT JOIN fb_categories c ON c.id=d.category_id WHERE d.id=:id"
    );
    $editDoc->execute([':id' => (int)$_GET['edit']]);
    $editDoc = $editDoc->fetch();
}

$categories = $db->query("SELECT id,name,slug FROM fb_categories ORDER BY sort_order")->fetchAll();

// Filtreler
$search    = trim($_GET['q'] ?? '');
$catFilter = trim($_GET['cat'] ?? '');
$where = ["d.is_active=1"];
$params = [];
if ($search)    { $where[] = "(d.title LIKE :q1 OR d.subtitle LIKE :q2)"; $params[':q1'] = "%$search%"; $params[':q2'] = "%$search%"; }
if ($catFilter) {
    $catRow = $db->prepare("SELECT id FROM fb_categories WHERE slug=:s");
    $catRow->execute([':s' => $catFilter]);
    $catId = $catRow->fetchColumn();
    if ($catId) { $where[] = "d.category_id=:catid"; $params[':catid'] = (int)$catId; }
}

$whereStr = implode(' AND ', $where);
$stmt = $db->prepare(
    "SELECT d.id,d.title,d.subtitle,d.exam_type,d.difficulty,d.pages,d.file_size,
            d.file_url,d.has_video,d.is_new,d.sort_order,d.category_id,
            IF(d.content_text IS NOT NULL AND d.content_text != '', 1, 0) AS has_index,
            c.name AS cat_name, c.slug AS cat_slug
     FROM fb_documents d LEFT JOIN fb_categories c ON c.id=d.category_id
     WHERE $whereStr ORDER BY c.sort_order,d.sort_order,d.id"
);
$stmt->execute($params);
$docs = $stmt->fetchAll();

$catColors = [
    'konu'=>'badge-purple','deneme'=>'badge-pink','strateji'=>'badge-orange',
    'kelime'=>'badge-teal','ceviri'=>'badge-green','poster'=>'badge-yellow',
];

layoutStart('Dokümanlar', 'documents');
?>
<div class="topbar">
  <div>
    <h1>Dokümanlar</h1>
    <div class="breadcrumb"><?= count($docs) ?> doküman listeleniyor</div>
  </div>
  <div style="display:flex;gap:10px">
    <button class="btn btn-sm" style="background:#2A0A0A;color:#F5576C;border:1px solid #F5576C44"
      onclick="if(confirm('Tüm örnek dokümanları kalıcı olarak silmek istediğine emin misin? Bu işlem geri alınamaz.')) location.href='?hard_delete_all=confirm'">
      🗑 Hepsini Sil
    </button>
    <a href="?action=new" class="btn btn-primary" onclick="resetDocModal();openModal('doc-modal');return false">＋ Yeni Doküman</a>
  </div>
</div>
<div class="content">

<?php if(isset($_GET['msg'])): ?>
<div class="alert alert-success">
  <?php
    $msgMap = [
      'created'     => '✓ Doküman oluşturuldu.',
      'updated'     => '✓ Doküman güncellendi.',
      'deleted'     => '✓ Doküman silindi.',
      'all_deleted' => '✓ Tüm dokümanlar silindi.',
    ];
    echo $msgMap[$_GET['msg']] ?? '✓ İşlem tamamlandı.';
  ?>
</div>
<?php endif ?>

<!-- Filtreler -->
<div style="display:flex;gap:10px;margin-bottom:20px;flex-wrap:wrap;align-items:center">
  <input id="filter-q" placeholder="Başlık ara..." autocomplete="off"
    style="background:#1A1A2E;border:1px solid #2A2A3E;border-radius:10px;padding:9px 14px;color:#F0F2FF;font-size:13px;outline:none;flex:1;min-width:200px;transition:border-color .15s"
    onfocus="this.style.borderColor='#6C63FF'" onblur="this.style.borderColor='#2A2A3E'">
  <select id="filter-cat"
    style="background:#1A1A2E;border:1px solid #2A2A3E;border-radius:10px;padding:9px 14px;color:#F0F2FF;font-size:13px;outline:none;cursor:pointer">
    <option value="">Tüm Kategoriler</option>
    <?php foreach($categories as $c): ?>
    <option value="<?= $c['slug'] ?>"><?= htmlspecialchars($c['name']) ?></option>
    <?php endforeach ?>
  </select>
  <span id="filter-count" style="font-size:12px;color:#6B7280;white-space:nowrap"></span>
</div>

<div class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th><th>Başlık</th><th>Kategori</th><th>Sınav</th>
          <th>Zorluk</th><th>Sayfa</th><th>PDF</th><th>İçerik</th><th>Video</th><th>İşlem</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach($docs as $d): ?>
      <tr class="doc-row"
          data-title="<?= htmlspecialchars(mb_strtolower($d['title'].' '.($d['subtitle']??''))) ?>"
          data-cat="<?= htmlspecialchars($d['cat_slug'] ?? '') ?>">
        <td style="color:#6B7280;font-size:12px"><?= $d['id'] ?></td>
        <td>
          <div style="font-weight:600;font-size:13px;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
            <?= htmlspecialchars($d['title']) ?>
          </div>
          <?php if($d['is_new']): ?><span style="font-size:10px;color:#F093FB;font-weight:700">YENİ</span><?php endif ?>
        </td>
        <td>
          <span class="badge <?= $catColors[$d['cat_slug']??''] ?? 'badge-purple' ?>">
            <?= htmlspecialchars($d['cat_name'] ?? '—') ?>
          </span>
        </td>
        <td><span class="badge badge-purple"><?= $d['exam_type'] ?></span></td>
        <td style="font-size:12px;color:#9CA3AF"><?= $d['difficulty'] ?></td>
        <td style="font-size:12px;color:#6B7280"><?= $d['pages'] ?></td>
        <td>
          <?php if($d['file_url']): ?>
            <span style="color:#43E97B;font-weight:700">✓</span>
          <?php else: ?>
            <button class="btn btn-upload btn-sm"
              onclick="openUpload(<?= $d['id'] ?>, '<?= htmlspecialchars(addslashes($d['title'])) ?>')">
              ↑ Yükle
            </button>
          <?php endif ?>
        </td>
        <td>
          <?php if($d['file_url']): ?>
            <?php if($d['has_index']): ?>
              <span style="color:#43E97B;font-size:12px;font-weight:700" title="Metin indekslendi">✓ İndekslendi</span>
            <?php else: ?>
              <button class="btn btn-sm" style="background:#1E1C3A;color:#6C63FF;border:1px solid #6C63FF33;font-size:11px"
                onclick="indexDoc(<?= $d['id'] ?>, this)">⟳ İndeksle</button>
            <?php endif ?>
          <?php else: ?>
            <span style="color:#2A2A3E">—</span>
          <?php endif ?>
        </td>
        <td><?= $d['has_video'] ? '<span style="color:#FF4444">▶</span>' : '<span style="color:#2A2A3E">—</span>' ?></td>
        <td>
          <div style="display:flex;gap:6px">
            <button class="btn btn-edit btn-sm" onclick="editDoc(<?= htmlspecialchars(json_encode($d)) ?>)">Düzenle</button>
            <a href="?delete=<?= $d['id'] ?>" class="btn btn-delete btn-sm"
               onclick="return confirm('Silmek istediğine emin misin?')">Sil</a>
          </div>
        </td>
      </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
</div>
</div>

<!-- Doküman Modal -->
<div class="modal-overlay" id="doc-modal">
  <div class="modal">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
      <h2 id="modal-title">Yeni Doküman</h2>
      <button onclick="closeModal('doc-modal')" style="background:none;border:none;color:#6B7280;font-size:20px;cursor:pointer">✕</button>
    </div>
    <form method="POST">
      <input type="hidden" name="save_doc" value="1">
      <input type="hidden" name="id" id="f-id" value="">
      <div class="form-grid">
        <div class="form-group full">
          <label>Başlık</label>
          <input type="text" name="title" id="f-title" required>
        </div>
        <div class="form-group full">
          <label>Alt Başlık</label>
          <input type="text" name="subtitle" id="f-subtitle">
        </div>
        <div class="form-group">
          <label>Kategori</label>
          <select name="category_id" id="f-category_id">
            <option value="">Kategori Seç</option>
            <?php foreach($categories as $c): ?>
            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
            <?php endforeach ?>
          </select>
        </div>
        <div class="form-group">
          <label>Sınav Türü</label>
          <select name="exam_type" id="f-exam_type">
            <option>YÖKDİL</option><option>YDS</option><option>YDT</option>
          </select>
        </div>
        <div class="form-group">
          <label>Zorluk</label>
          <select name="difficulty" id="f-difficulty">
            <option>Başlangıç</option><option>Orta</option><option>İleri</option>
          </select>
        </div>
        <div class="form-group">
          <label>Sayfa Sayısı</label>
          <input type="number" name="pages" id="f-pages" min="1" value="1">
        </div>
        <div class="form-group">
          <label>Renk (thumbnail)</label>
          <input type="color" name="thumbnail_color" id="f-thumbnail_color" value="#6C63FF" style="height:42px;padding:4px">
        </div>
        <div class="form-group">
          <label>Sıralama</label>
          <input type="number" name="sort_order" id="f-sort_order" value="0">
        </div>
        <div class="form-group full">
          <label>PDF URL <span style="font-weight:400;color:#6B7280;text-transform:none">(harici link — Google Drive, Dropbox vb.)</span></label>
          <input type="url" name="file_url" id="f-file_url" placeholder="https://drive.google.com/uc?export=download&id=...">
          <div style="font-size:11px;color:#6B7280;margin-top:4px">Dosya yükleme yapılırsa URL otomatik doldurulur.</div>
        </div>
        <input type="hidden" name="file_size" id="f-file_size" value="">
        <div class="form-group full">
          <label>Video URL (YouTube vb.)</label>
          <input type="url" name="video_url" id="f-video_url" placeholder="https://youtube.com/watch?v=...">
        </div>
        <div class="form-group" style="flex-direction:row;align-items:center;gap:10px">
          <input type="checkbox" name="is_new" id="f-is_new" style="width:18px;height:18px">
          <label for="f-is_new" style="text-transform:none;font-size:13px;color:#9CA3AF">Yeni olarak işaretle</label>
        </div>
        <div class="form-group" style="flex-direction:row;align-items:center;gap:10px">
          <input type="checkbox" name="is_active" id="f-is_active" checked style="width:18px;height:18px">
          <label for="f-is_active" style="text-transform:none;font-size:13px;color:#9CA3AF">Aktif</label>
        </div>
      </div>

      <!-- PDF Yükleme Bölümü - sadece düzenlemede göster -->
      <div id="f-pdf-section" style="display:none;margin-top:20px;padding-top:20px;border-top:1px solid #2A2A3E">
        <div style="font-size:11px;font-weight:700;color:#6B7280;text-transform:uppercase;letter-spacing:.5px;margin-bottom:12px">PDF Dosyası</div>
        <div id="f-pdf-current" style="display:none;background:#0E2217;border:1px solid #43E97B44;border-radius:10px;padding:10px 14px;margin-bottom:12px;font-size:13px;color:#43E97B">
          ✓ PDF mevcut — yeni dosya seçerek değiştirebilirsiniz
        </div>
        <div id="f-pdf-missing" style="display:none;background:#2A1A0E;border:1px solid #FF9A3C44;border-radius:10px;padding:10px 14px;margin-bottom:12px;font-size:13px;color:#FF9A3C">
          ⚠ PDF henüz yüklenmemiş
        </div>
        <div class="upload-area" id="f-drop-area" onclick="document.getElementById('f-pdf-input').click()">
          <div class="upload-icon">📄</div>
          <p>PDF dosyasını buraya sürükle veya tıkla</p>
          <p style="font-size:11px;margin-top:4px;color:#6B7280">Maks. 50 MB · Sadece PDF</p>
          <div class="file-name" id="f-file-name-display" style="display:none"></div>
        </div>
        <input type="file" id="f-pdf-input" accept=".pdf,application/pdf" style="display:none">
        <div id="f-upload-progress" style="display:none;margin-top:14px">
          <div style="background:#2A2A3E;border-radius:6px;height:6px;overflow:hidden">
            <div id="f-progress-bar" style="height:100%;background:linear-gradient(90deg,#6C63FF,#9B59B6);width:0%;transition:width .3s"></div>
          </div>
          <p style="font-size:12px;color:#6B7280;margin-top:8px;text-align:center" id="f-progress-text">Yükleniyor...</p>
        </div>
        <div id="f-upload-result" style="display:none;margin-top:12px"></div>
        <button id="f-upload-btn" onclick="doInlineUpload()" class="btn btn-upload btn-sm" disabled style="margin-top:12px">PDF Yükle</button>
      </div>

      <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:20px">
        <button type="button" onclick="closeModal('doc-modal')" class="btn" style="background:#2A2A3E;color:#9CA3AF">İptal</button>
        <button type="submit" class="btn btn-primary">Kaydet</button>
      </div>
    </form>
  </div>
</div>

<!-- PDF Yükleme Modal -->
<div class="modal-overlay" id="upload-modal">
  <div class="modal" style="max-width:480px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
      <h2>PDF Yükle</h2>
      <button onclick="closeModal('upload-modal')" style="background:none;border:none;color:#6B7280;font-size:20px;cursor:pointer">✕</button>
    </div>
    <p id="upload-doc-title" style="color:#9CA3AF;font-size:13px;margin-bottom:20px"></p>
    <div class="upload-area" id="drop-area" onclick="document.getElementById('pdf-input').click()">
      <div class="upload-icon">📄</div>
      <p>PDF dosyasını buraya sürükle veya tıkla</p>
      <p style="font-size:11px;margin-top:4px;color:#6B7280">Maks. 50 MB · Sadece PDF</p>
      <div class="file-name" id="file-name-display" style="display:none"></div>
    </div>
    <input type="file" id="pdf-input" accept=".pdf,application/pdf" style="display:none">
    <div id="upload-progress" style="display:none;margin-top:14px">
      <div style="background:#2A2A3E;border-radius:6px;height:6px;overflow:hidden">
        <div id="progress-bar" style="height:100%;background:linear-gradient(90deg,#6C63FF,#9B59B6);width:0%;transition:width .3s"></div>
      </div>
      <p style="font-size:12px;color:#6B7280;margin-top:8px;text-align:center" id="progress-text">Yükleniyor...</p>
    </div>
    <div id="upload-result" style="display:none;margin-top:14px"></div>
    <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:20px">
      <button onclick="closeModal('upload-modal')" class="btn" style="background:#2A2A3E;color:#9CA3AF">İptal</button>
      <button id="upload-btn" onclick="doUpload()" class="btn btn-primary" disabled>Yükle</button>
    </div>
  </div>
</div>

<script>
// ── Canlı Filtreleme ────────────────────────────────────────────────────────
(function() {
  const qInput   = document.getElementById('filter-q');
  const catSel   = document.getElementById('filter-cat');
  const countEl  = document.getElementById('filter-count');
  const allRows  = Array.from(document.querySelectorAll('tr.doc-row'));
  const total    = allRows.length;

  function applyFilter() {
    const q   = qInput.value.toLowerCase().trim();
    const cat = catSel.value;
    let visible = 0;
    allRows.forEach(row => {
      const matchQ   = !q   || row.dataset.title.includes(q);
      const matchCat = !cat || row.dataset.cat === cat;
      const show = matchQ && matchCat;
      row.style.display = show ? '' : 'none';
      if (show) visible++;
    });
    countEl.textContent = visible === total ? '' : visible + ' / ' + total + ' doküman';
  }

  let debounce;
  qInput.addEventListener('input', () => { clearTimeout(debounce); debounce = setTimeout(applyFilter, 200); });
  catSel.addEventListener('change', applyFilter);
})();

// ── Modal & Upload ───────────────────────────────────────────────────────────
let currentUploadDocId = null;
let currentInlineDocId = null;

function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

function editDoc(d) {
  document.getElementById('modal-title').textContent = 'Doküman Düzenle';
  document.getElementById('f-id').value            = d.id;
  document.getElementById('f-title').value         = d.title || '';
  document.getElementById('f-subtitle').value      = d.subtitle || '';
  document.getElementById('f-exam_type').value     = d.exam_type || 'YÖKDİL';
  document.getElementById('f-difficulty').value    = d.difficulty || 'Orta';
  document.getElementById('f-pages').value         = d.pages || 1;
  document.getElementById('f-thumbnail_color').value = d.thumbnail_color || '#6C63FF';
  document.getElementById('f-file_url').value       = d.file_url || '';
  document.getElementById('f-file_size').value      = d.file_size || '';
  document.getElementById('f-video_url').value     = d.video_url || '';
  document.getElementById('f-sort_order').value    = d.sort_order || 0;
  document.getElementById('f-is_new').checked      = !!d.is_new;
  document.getElementById('f-is_active').checked   = d.is_active == null ? true : !!d.is_active;
  const catSel = document.getElementById('f-category_id');
  for(let o of catSel.options) if(o.value == d.category_id) { o.selected = true; break; }

  // PDF bölümünü göster
  currentInlineDocId = d.id;
  document.getElementById('f-pdf-section').style.display = 'block';
  document.getElementById('f-pdf-current').style.display  = d.file_url ? 'block' : 'none';
  document.getElementById('f-pdf-missing').style.display  = d.file_url ? 'none' : 'block';
  document.getElementById('f-file-name-display').style.display = 'none';
  document.getElementById('f-upload-progress').style.display   = 'none';
  document.getElementById('f-upload-result').style.display     = 'none';
  document.getElementById('f-upload-btn').disabled = true;
  document.getElementById('f-pdf-input').value = '';

  openModal('doc-modal');
}

function resetDocModal() {
  document.getElementById('modal-title').textContent = 'Yeni Doküman';
  document.getElementById('f-id').value = '';
  ['f-title','f-subtitle','f-file_url','f-video_url'].forEach(id => document.getElementById(id).value = '');
  document.getElementById('f-pages').value = 1;
  document.getElementById('f-sort_order').value = 0;
  document.getElementById('f-thumbnail_color').value = '#6C63FF';
  document.getElementById('f-is_new').checked = false;
  document.getElementById('f-is_active').checked = true;
  document.getElementById('f-pdf-section').style.display = 'none';
  currentInlineDocId = null;
}

function openUpload(docId, title) {
  currentUploadDocId = docId;
  document.getElementById('upload-doc-title').textContent = title;
  document.getElementById('file-name-display').style.display = 'none';
  document.getElementById('upload-result').style.display = 'none';
  document.getElementById('upload-progress').style.display = 'none';
  document.getElementById('upload-btn').disabled = true;
  document.getElementById('pdf-input').value = '';
  openModal('upload-modal');
}

// Ayrı upload modalı için
document.getElementById('pdf-input').addEventListener('change', function() {
  if (this.files.length) {
    const fn = document.getElementById('file-name-display');
    fn.textContent = this.files[0].name;
    fn.style.display = 'block';
    document.getElementById('upload-btn').disabled = false;
  }
});
const dropArea = document.getElementById('drop-area');
dropArea.addEventListener('dragover', e => { e.preventDefault(); dropArea.classList.add('drag'); });
dropArea.addEventListener('dragleave', () => dropArea.classList.remove('drag'));
dropArea.addEventListener('drop', e => {
  e.preventDefault(); dropArea.classList.remove('drag');
  const file = e.dataTransfer.files[0];
  if (file && file.type === 'application/pdf') {
    const dt = new DataTransfer(); dt.items.add(file);
    document.getElementById('pdf-input').files = dt.files;
    document.getElementById('pdf-input').dispatchEvent(new Event('change'));
  }
});

// Düzenleme modalı içi inline upload
document.getElementById('f-pdf-input').addEventListener('change', function() {
  if (this.files.length) {
    const fn = document.getElementById('f-file-name-display');
    fn.textContent = this.files[0].name;
    fn.style.display = 'block';
    document.getElementById('f-upload-btn').disabled = false;
  }
});
const fDropArea = document.getElementById('f-drop-area');
fDropArea.addEventListener('dragover', e => { e.preventDefault(); fDropArea.classList.add('drag'); });
fDropArea.addEventListener('dragleave', () => fDropArea.classList.remove('drag'));
fDropArea.addEventListener('drop', e => {
  e.preventDefault(); fDropArea.classList.remove('drag');
  const file = e.dataTransfer.files[0];
  if (file && file.type === 'application/pdf') {
    const dt = new DataTransfer(); dt.items.add(file);
    document.getElementById('f-pdf-input').files = dt.files;
    document.getElementById('f-pdf-input').dispatchEvent(new Event('change'));
  }
});

function doInlineUpload() {
  const fileInput = document.getElementById('f-pdf-input');
  if (!fileInput.files.length || !currentInlineDocId) return;

  const formData = new FormData();
  formData.append('doc_id', currentInlineDocId);
  formData.append('pdf', fileInput.files[0]);

  document.getElementById('f-upload-progress').style.display = 'block';
  document.getElementById('f-upload-btn').disabled = true;
  document.getElementById('f-upload-result').style.display = 'none';

  const xhr = new XMLHttpRequest();
  xhr.upload.addEventListener('progress', e => {
    if (e.lengthComputable) {
      const pct = Math.round(e.loaded / e.total * 100);
      document.getElementById('f-progress-bar').style.width = pct + '%';
      document.getElementById('f-progress-text').textContent = pct + '% yükleniyor...';
    }
  });
  xhr.addEventListener('load', () => {
    let res; try { res = JSON.parse(xhr.responseText); } catch(e) { res = {success:false,error:'Sunucu hatası'}; }
    const resultEl = document.getElementById('f-upload-result');
    resultEl.style.display = 'block';
    if (res.success) {
      resultEl.innerHTML = '<div class="alert alert-success">✓ PDF yüklendi! (' + (res.file_size||'') + ')</div>';
      document.getElementById('f-pdf-current').style.display = 'block';
      document.getElementById('f-pdf-missing').style.display = 'none';
      document.getElementById('f-upload-btn').disabled = true;
      // URL ve boyutu forma yaz — "Kaydet" basıldığında DB'yi silmesin
      document.getElementById('f-file_url').value  = res.file_url  || '';
      document.getElementById('f-file_size').value = res.file_size || '';
    } else {
      resultEl.innerHTML = '<div class="alert alert-error">✗ ' + (res.error || 'Hata') + '</div>';
      document.getElementById('f-upload-btn').disabled = false;
    }
  });
  xhr.open('POST', 'upload_pdf.php');
  xhr.send(formData);
}

function indexDoc(docId, btn) {
  btn.disabled = true;
  btn.textContent = '⏳ İndeksleniyor...';
  fetch('../index_pdf_text.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer yokdil_setup_2025' },
    body: JSON.stringify({ document_id: docId })
  })
  .then(r => r.json())
  .then(res => {
    if (res.success) {
      btn.style.color = '#43E97B';
      btn.textContent = '✓ İndekslendi (' + res.chars + ' karakter)';
    } else {
      btn.disabled = false;
      btn.textContent = '✗ Hata: ' + (res.error || '?');
      btn.style.color = '#F5576C';
    }
  })
  .catch(() => {
    btn.disabled = false;
    btn.textContent = '✗ Bağlantı hatası';
    btn.style.color = '#F5576C';
  });
}

function doUpload() {
  const fileInput = document.getElementById('pdf-input');
  if (!fileInput.files.length || !currentUploadDocId) return;

  const formData = new FormData();
  formData.append('doc_id', currentUploadDocId);
  formData.append('pdf', fileInput.files[0]);

  document.getElementById('upload-progress').style.display = 'block';
  document.getElementById('upload-btn').disabled = true;
  document.getElementById('upload-result').style.display = 'none';

  const xhr = new XMLHttpRequest();
  xhr.upload.addEventListener('progress', e => {
    if (e.lengthComputable) {
      const pct = Math.round(e.loaded / e.total * 100);
      document.getElementById('progress-bar').style.width = pct + '%';
      document.getElementById('progress-text').textContent = pct + '% yükleniyor...';
    }
  });
  xhr.addEventListener('load', () => {
    const res = JSON.parse(xhr.responseText);
    const resultEl = document.getElementById('upload-result');
    resultEl.style.display = 'block';
    if (res.success) {
      resultEl.innerHTML = '<div class="alert alert-success">✓ PDF başarıyla yüklendi! (' + res.file_size + ')</div>';
      setTimeout(() => { closeModal('upload-modal'); location.reload(); }, 1500);
    } else {
      resultEl.innerHTML = '<div class="alert alert-error">✗ ' + (res.error || 'Hata') + '</div>';
      document.getElementById('upload-btn').disabled = false;
    }
  });
  xhr.open('POST', 'upload_pdf.php');
  xhr.send(formData);
}
</script>
<?php layoutEnd(); ?>
