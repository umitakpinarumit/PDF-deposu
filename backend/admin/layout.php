<?php
function layoutStart(string $pageTitle, string $active): void {
    $pages = [
        'dashboard'  => ['icon'=>'📊', 'label'=>'Dashboard',    'href'=>'dashboard.php'],
        'documents'  => ['icon'=>'📄', 'label'=>'Dokümanlar',   'href'=>'documents.php'],
        'categories' => ['icon'=>'📁', 'label'=>'Kategoriler',  'href'=>'categories.php'],
        'exams'      => ['icon'=>'📝', 'label'=>'Denemeler',    'href'=>'exams.php'],
        'users'         => ['icon'=>'👥', 'label'=>'Kullanıcılar',  'href'=>'users.php'],
        'notifications' => ['icon'=>'🔔', 'label'=>'Bildirimler',   'href'=>'notifications.php'],
    ];
    $admin = htmlspecialchars($_SESSION['admin_user'] ?? 'admin');
    $esc   = htmlspecialchars($pageTitle);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo $esc; ?> — YÖKDİL Admin</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{background:#0A0A14;color:#F0F2FF;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;display:flex;min-height:100vh}
a{color:inherit;text-decoration:none}
.sidebar{width:220px;background:#13131F;border-right:1px solid #2A2A3E;display:flex;flex-direction:column;position:fixed;top:0;left:0;height:100vh;z-index:100}
.sb-logo{padding:24px 20px 20px;border-bottom:1px solid #2A2A3E}
.sb-logo .icon{width:42px;height:42px;background:linear-gradient(135deg,#6C63FF,#9B59B6);border-radius:12px;display:inline-flex;align-items:center;justify-content:center;font-size:20px;margin-bottom:8px}
.sb-logo h2{font-size:15px;font-weight:800;color:#F0F2FF}
.sb-logo p{font-size:11px;color:#6B7280;margin-top:2px}
.sb-nav{flex:1;padding:12px 0}
.sb-nav a{display:flex;align-items:center;gap:10px;padding:11px 20px;font-size:13px;font-weight:500;color:#9CA3AF;transition:all .15s}
.sb-nav a:hover{color:#F0F2FF;background:#1A1A2E}
.sb-nav a.active{color:#7C73FF;background:#1E1C3A;font-weight:700}
.sb-nav a .nav-icon{font-size:16px;width:20px;text-align:center}
.sb-footer{padding:16px 20px;border-top:1px solid #2A2A3E}
.sb-footer .user{font-size:12px;color:#6B7280;margin-bottom:10px}
.sb-footer .user strong{display:block;color:#9CA3AF;font-size:13px}
.sb-footer a{display:block;background:#2A2A3E;color:#9CA3AF;border-radius:8px;padding:8px 14px;font-size:12px;font-weight:600;text-align:center;transition:background .15s}
.sb-footer a:hover{background:#F5576C22;color:#F5576C}
.main{margin-left:220px;flex:1;min-height:100vh;display:flex;flex-direction:column}
.topbar{padding:20px 28px;border-bottom:1px solid #2A2A3E;background:#13131F;display:flex;align-items:center;justify-content:space-between}
.topbar h1{font-size:20px;font-weight:800;letter-spacing:-.3px}
.topbar .breadcrumb{font-size:12px;color:#6B7280;margin-top:3px}
.content{padding:28px;flex:1}
.card{background:#13131F;border:1px solid #2A2A3E;border-radius:16px;padding:20px}
.stat-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:16px;margin-bottom:28px}
.stat-card{background:#13131F;border:1px solid #2A2A3E;border-radius:14px;padding:20px}
.stat-card .label{font-size:11px;font-weight:600;color:#6B7280;text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px}
.stat-card .value{font-size:28px;font-weight:800;color:#F0F2FF}
.stat-card .sub{font-size:11px;color:#6B7280;margin-top:4px}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:13px}
th{padding:10px 14px;text-align:left;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#6B7280;border-bottom:1px solid #2A2A3E;white-space:nowrap}
td{padding:12px 14px;border-bottom:1px solid #1E1E30;vertical-align:middle}
tr:last-child td{border-bottom:none}
tr:hover td{background:#1A1A2E}
.badge{display:inline-block;padding:3px 8px;border-radius:6px;font-size:10px;font-weight:700;letter-spacing:.3px}
.badge-purple{background:#1E1C3A;color:#7C73FF}
.badge-pink{background:#2A1A1E;color:#F5576C}
.badge-teal{background:#0E2220;color:#4ECDC4}
.badge-orange{background:#2A1A0E;color:#FF9A3C}
.badge-green{background:#0E2217;color:#43E97B}
.badge-yellow{background:#221A0E;color:#FFD200}
.btn{display:inline-flex;align-items:center;gap:6px;padding:9px 16px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;border:none;transition:opacity .15s}
.btn:hover{opacity:.85}
.btn-primary{background:linear-gradient(135deg,#6C63FF,#9B59B6);color:#fff}
.btn-sm{padding:6px 12px;font-size:12px;border-radius:8px}
.btn-edit{background:#1E1C3A;color:#7C73FF}
.btn-delete{background:#2A1A1E;color:#F5576C}
.btn-upload{background:#0E2220;color:#4ECDC4}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.form-group{display:flex;flex-direction:column;gap:6px}
.form-group.full{grid-column:1/-1}
.form-group label{font-size:11px;font-weight:700;color:#6B7280;text-transform:uppercase;letter-spacing:.5px}
.form-group input,.form-group select,.form-group textarea{background:#1A1A2E;border:1px solid #2A2A3E;border-radius:10px;padding:10px 14px;color:#F0F2FF;font-size:13px;outline:none;transition:border-color .2s;font-family:inherit}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{border-color:#6C63FF}
.form-group select option{background:#1A1A2E}
.form-group textarea{resize:vertical;min-height:80px}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:1000;align-items:center;justify-content:center;padding:20px}
.modal-overlay.open{display:flex}
.modal{background:#13131F;border:1px solid #2A2A3E;border-radius:20px;padding:28px;width:100%;max-width:640px;max-height:90vh;overflow-y:auto}
.modal h2{font-size:17px;font-weight:800;margin-bottom:20px}
.upload-area{border:2px dashed #2A2A3E;border-radius:14px;padding:32px;text-align:center;cursor:pointer;transition:border-color .2s}
.upload-area:hover,.upload-area.drag{border-color:#6C63FF;background:#1E1C3A22}
.upload-area .upload-icon{font-size:36px;margin-bottom:8px}
.upload-area p{color:#9CA3AF;font-size:13px}
.upload-area .file-name{color:#7C73FF;font-weight:600;margin-top:8px;font-size:13px}
.alert{padding:12px 16px;border-radius:10px;font-size:13px;margin-bottom:20px}
.alert-success{background:#0E2217;border:1px solid #43E97B44;color:#43E97B}
.alert-error{background:#2A1A1E;border:1px solid #F5576C44;color:#F5576C}
</style>
</head>
<body>
<div class="sidebar">
  <div class="sb-logo">
    <div class="icon">🎓</div>
    <h2>YÖKDİL Admin</h2>
    <p>İçerik Yönetim Paneli</p>
  </div>
  <nav class="sb-nav">
<?php
    foreach ($pages as $key => $p) {
        $cls = ($key === $active) ? ' class="active"' : '';
        echo '    <a href="' . $p['href'] . '"' . $cls . '>';
        echo '<span class="nav-icon">' . $p['icon'] . '</span>';
        echo $p['label'] . '</a>' . "\n";
    }
?>
  </nav>
  <div class="sb-footer">
    <div class="user"><strong><?php echo $admin; ?></strong>Yönetici</div>
    <a href="logout.php">&#9211; Çıkış Yap</a>
  </div>
</div>
<div class="main">
<?php
}

function layoutEnd(): void {
    echo '</div></body></html>';
}
