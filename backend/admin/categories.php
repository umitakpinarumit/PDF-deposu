<?php
require_once 'config.php';
requireLogin();
require_once 'layout.php';

$db = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_cat'])) {
    $id = (int)($_POST['id'] ?? 0);
    $fields = [
        ':slug'       => trim($_POST['slug'] ?? ''),
        ':name'       => trim($_POST['name'] ?? ''),
        ':subtitle'   => trim($_POST['subtitle'] ?? ''),
        ':icon'       => trim($_POST['icon'] ?? 'folder'),
        ':sort_order' => (int)($_POST['sort_order'] ?? 0),
    ];
    if ($id) {
        $sets = implode(', ', array_map(fn($k)=>substr($k,1)."=$k", array_keys($fields)));
        $fields[':id'] = $id;
        $db->prepare("UPDATE fb_categories SET $sets WHERE id=:id")->execute($fields);
    } else {
        $db->prepare(
            "INSERT INTO fb_categories (slug,name,subtitle,icon,sort_order) VALUES (:slug,:name,:subtitle,:icon,:sort_order)"
        )->execute($fields);
    }
    header('Location: categories.php?msg=saved'); exit;
}

if (isset($_GET['delete'])) {
    $db->prepare("DELETE FROM fb_categories WHERE id=:id")->execute([':id'=>(int)$_GET['delete']]);
    header('Location: categories.php?msg=deleted'); exit;
}

$cats = $db->query(
    "SELECT c.*,COUNT(d.id) AS doc_count
     FROM fb_categories c
     LEFT JOIN fb_documents d ON d.category_id=c.id AND d.is_active=1
     GROUP BY c.id ORDER BY c.sort_order"
)->fetchAll();

layoutStart('Kategoriler', 'categories');
?>
<div class="topbar">
  <div><h1>Kategoriler</h1><div class="breadcrumb"><?= count($cats) ?> kategori</div></div>
  <button class="btn btn-primary" onclick="openModal('cat-modal');resetForm()">＋ Yeni Kategori</button>
</div>
<div class="content">

<?php if(isset($_GET['msg'])): ?>
<div class="alert alert-success">✓ Kategori <?= $_GET['msg']==='deleted'?'silindi':'kaydedildi' ?>.</div>
<?php endif ?>

<div class="card">
  <div class="table-wrap">
    <table>
      <thead><tr><th>#</th><th>Slug</th><th>Ad</th><th>Alt Başlık</th><th>İkon</th><th>Sıra</th><th>Doküman</th><th>İşlem</th></tr></thead>
      <tbody>
      <?php foreach($cats as $c): ?>
      <tr>
        <td style="color:#6B7280;font-size:12px"><?= $c['id'] ?></td>
        <td><code style="background:#1A1A2E;padding:2px 8px;border-radius:5px;font-size:12px;color:#7C73FF"><?= htmlspecialchars($c['slug']) ?></code></td>
        <td style="font-weight:600"><?= htmlspecialchars($c['name']) ?></td>
        <td style="color:#6B7280;font-size:12px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($c['subtitle']) ?></td>
        <td><code style="background:#1A1A2E;padding:2px 8px;border-radius:5px;font-size:12px;color:#9CA3AF"><?= htmlspecialchars($c['icon']) ?></code></td>
        <td style="font-size:12px;color:#6B7280"><?= $c['sort_order'] ?></td>
        <td><span class="badge badge-purple"><?= $c['doc_count'] ?></span></td>
        <td>
          <div style="display:flex;gap:6px">
            <button class="btn btn-edit btn-sm" onclick="editCat(<?= htmlspecialchars(json_encode($c)) ?>)">Düzenle</button>
            <a href="?delete=<?= $c['id'] ?>" class="btn btn-delete btn-sm"
               onclick="return confirm('Kategoriyi sil? İçindeki dokümanlar etkilenir.')">Sil</a>
          </div>
        </td>
      </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
</div>
</div>

<div class="modal-overlay" id="cat-modal">
  <div class="modal" style="max-width:480px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
      <h2 id="cat-modal-title">Yeni Kategori</h2>
      <button onclick="closeModal('cat-modal')" style="background:none;border:none;color:#6B7280;font-size:20px;cursor:pointer">✕</button>
    </div>
    <form method="POST">
      <input type="hidden" name="save_cat" value="1">
      <input type="hidden" name="id" id="cf-id" value="">
      <div class="form-grid">
        <div class="form-group">
          <label>Slug (küçük harf, tire)</label>
          <input type="text" name="slug" id="cf-slug" placeholder="konu-anlatimlari" required>
        </div>
        <div class="form-group">
          <label>Sıralama</label>
          <input type="number" name="sort_order" id="cf-sort_order" value="0">
        </div>
        <div class="form-group full">
          <label>Kategori Adı</label>
          <input type="text" name="name" id="cf-name" required>
        </div>
        <div class="form-group full">
          <label>Alt Başlık</label>
          <input type="text" name="subtitle" id="cf-subtitle">
        </div>
        <div class="form-group full">
          <label>İkon (Feather icon adı)</label>
          <input type="text" name="icon" id="cf-icon" placeholder="book-open">
          <span style="font-size:11px;color:#6B7280">Feather Icons: book-open, file-text, target, list, refresh-cw, layout...</span>
        </div>
      </div>
      <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:20px">
        <button type="button" onclick="closeModal('cat-modal')" class="btn" style="background:#2A2A3E;color:#9CA3AF">İptal</button>
        <button type="submit" class="btn btn-primary">Kaydet</button>
      </div>
    </form>
  </div>
</div>

<script>
function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function resetForm() {
  document.getElementById('cat-modal-title').textContent = 'Yeni Kategori';
  ['cf-id','cf-slug','cf-name','cf-subtitle','cf-icon'].forEach(id => document.getElementById(id).value = '');
  document.getElementById('cf-sort_order').value = '0';
}
function editCat(c) {
  document.getElementById('cat-modal-title').textContent = 'Kategori Düzenle';
  document.getElementById('cf-id').value         = c.id;
  document.getElementById('cf-slug').value       = c.slug;
  document.getElementById('cf-name').value       = c.name;
  document.getElementById('cf-subtitle').value   = c.subtitle || '';
  document.getElementById('cf-icon').value       = c.icon || '';
  document.getElementById('cf-sort_order').value = c.sort_order || 0;
  openModal('cat-modal');
}
</script>
<?php layoutEnd(); ?>
