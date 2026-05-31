<?php
require_once 'config.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim($_POST['username'] ?? '');
    $pass = trim($_POST['password'] ?? '');
    if ($user === ADMIN_USER && $pass === ADMIN_PASS) {
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_user'] = $user;
        header('Location: dashboard.php'); exit;
    }
    $error = 'Kullanıcı adı veya şifre hatalı.';
}
if (!empty($_SESSION['admin_logged_in'])) {
    header('Location: dashboard.php'); exit;
}
?><!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>YÖKDİL Admin — Giriş</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{background:#0A0A14;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif}
.card{background:#13131F;border:1px solid #2A2A3E;border-radius:20px;padding:48px 40px;width:100%;max-width:400px;box-shadow:0 24px 64px rgba(0,0,0,.5)}
.logo{text-align:center;margin-bottom:32px}
.logo-icon{width:64px;height:64px;background:linear-gradient(135deg,#6C63FF,#9B59B6);border-radius:18px;display:inline-flex;align-items:center;justify-content:center;font-size:28px;margin-bottom:12px}
.logo h1{color:#F0F2FF;font-size:22px;font-weight:800;letter-spacing:-.3px}
.logo p{color:#6B7280;font-size:13px;margin-top:4px}
.form-group{margin-bottom:18px}
label{display:block;color:#9CA3AF;font-size:12px;font-weight:600;margin-bottom:8px;text-transform:uppercase;letter-spacing:.5px}
input{width:100%;background:#1A1A2E;border:1px solid #2A2A3E;border-radius:12px;padding:13px 16px;color:#F0F2FF;font-size:14px;outline:none;transition:border-color .2s}
input:focus{border-color:#6C63FF}
.btn{width:100%;background:linear-gradient(135deg,#6C63FF,#9B59B6);color:#fff;border:none;border-radius:12px;padding:14px;font-size:15px;font-weight:700;cursor:pointer;margin-top:8px;transition:opacity .2s}
.btn:hover{opacity:.9}
.error{background:#2A1A1E;border:1px solid #F5576C44;color:#F5576C;border-radius:10px;padding:12px 16px;font-size:13px;margin-bottom:18px;text-align:center}
</style>
</head>
<body>
<div class="card">
  <div class="logo">
    <div class="logo-icon">🎓</div>
    <h1>YÖKDİL Admin</h1>
    <p>İçerik Yönetim Paneli</p>
  </div>
  <?php if($error): ?>
  <div class="error"><?= htmlspecialchars($error) ?></div>
  <?php endif ?>
  <form method="POST">
    <div class="form-group">
      <label>Kullanıcı Adı</label>
      <input type="text" name="username" autofocus autocomplete="username">
    </div>
    <div class="form-group">
      <label>Şifre</label>
      <input type="password" name="password" autocomplete="current-password">
    </div>
    <button class="btn" type="submit">Giriş Yap</button>
  </form>
</div>
</body>
</html>
