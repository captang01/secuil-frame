<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$adminCount = 0;
$error = '';
$created = false;
$selfDeleted = false;

try {
    $adminCount = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
} catch (PDOException $e) {
    error_log('[SecuilFrame setup_admin] ' . $e->getMessage());
    $error = 'Tabel admins belum tersedia. Pastikan database.sql sudah diimpor di phpMyAdmin.';
}

if ($adminCount > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
}

if ($error === '' && $adminCount === 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $displayName = trim((string)($_POST['display_name'] ?? 'Pemilik Secuil Frame'));
        $username    = strtolower(trim((string)($_POST['username'] ?? '')));
        $password    = (string)($_POST['password'] ?? '');
        $confirm     = (string)($_POST['confirm_password'] ?? '');

        if ($username === '' || !preg_match('/^[a-z0-9_.-]{3,60}$/', $username)) {
            $error = 'Username 3-60 karakter (huruf kecil, angka, titik, garis bawah, atau strip).';
        } elseif ($displayName === '' || mb_strlen($displayName) > 80) {
            $error = 'Nama tampilan wajib diisi (maksimal 80 karakter).';
        } elseif (strlen($password) < 8) {
            $error = 'Password minimal 8 karakter (disarankan kombinasi huruf, angka, dan simbol).';
        } elseif ($password !== $confirm) {
            $error = 'Konfirmasi password tidak cocok.';
        } else {
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $st = $pdo->prepare('INSERT INTO admins (username, password, display_name) VALUES (?, ?, ?)');
                $st->execute([$username, $hash, $displayName]);
                $created = true;
                $selfDeleted = @unlink(__FILE__);
            } catch (PDOException $e) {
                error_log('[SecuilFrame setup_admin insert] ' . $e->getMessage());
                $error = 'Gagal membuat akun admin. Periksa log atau pastikan tabel admins kosong.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="id" data-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Setup Akun Admin | Secuil Frame</title>
  <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
  <style>
    :root { --bg:#0c0b0a; --surface:#1a1714; --line:rgba(244,238,228,.14); --ink:#f5f1ea; --muted:#b6aea2; --accent:#d6b27e; --accent-ink:#120f0c; --err:#f87171; --ok:#4ade80; }
    * { box-sizing:border-box; }
    body { margin:0; min-height:100vh; display:grid; place-items:center; padding:24px; background:var(--bg); color:var(--ink); font-family:'Plus Jakarta Sans',system-ui,-apple-system,sans-serif; font-size:15px; line-height:1.6; }
    .card { width:100%; max-width:440px; background:var(--surface); border:1px solid var(--line); border-radius:14px; padding:32px; }
    h1 { margin:0 0 8px; font-size:24px; letter-spacing:-0.02em; }
    p.sub { margin:0 0 24px; color:var(--muted); font-size:14px; }
    label { display:block; font-size:13px; font-weight:600; margin:16px 0 6px; color:var(--ink); }
    input { width:100%; padding:12px 14px; border-radius:8px; border:1px solid var(--line); background:#11100e; color:var(--ink); font:inherit; }
    input:focus-visible { outline:2px solid var(--accent); outline-offset:2px; border-color:var(--accent); }
    button, .btn { display:inline-flex; align-items:center; justify-content:center; width:100%; margin-top:24px; padding:13px 18px; border:0; border-radius:8px; background:var(--accent); color:var(--accent-ink); font:600 15px/1 inherit; text-decoration:none; cursor:pointer; }
    button:active, .btn:active { transform:scale(0.97); }
    .alert { padding:14px 16px; border-radius:8px; font-size:14px; margin-bottom:18px; border:1px solid transparent; }
    .alert-err { background:rgba(248,113,113,.1); border-color:rgba(248,113,113,.35); color:#fecaca; }
    .alert-ok { background:rgba(74,222,128,.1); border-color:rgba(74,222,128,.35); color:#bbf7d0; }
    .note { margin-top:16px; font-size:13px; color:var(--muted); }
  </style>
</head>
<body>
  <main class="card">
    <h1>Setup Admin Pertama</h1>
    <p class="sub">Halaman satu kali untuk membuat akun pengelola panel Secuil Frame.</p>

    <?php if ($error !== ''): ?>
      <div class="alert alert-err" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($created): ?>
      <div class="alert alert-ok" role="status">
        Akun admin berhasil dibuat.
        <?php if ($selfDeleted): ?>
          File <strong>setup_admin.php</strong> telah dihapus otomatis dari server.
        <?php else: ?>
          Segera hapus file <strong>setup_admin.php</strong> secara manual lewat File Manager InfinityFree.
        <?php endif; ?>
      </div>
      <a class="btn" href="admin/login.php">Lanjut ke Login Admin</a>
    <?php elseif ($adminCount > 0): ?>
      <div class="alert alert-err" role="alert">
        Akun admin sudah terdaftar. Demi keamanan, segera hapus file <strong>setup_admin.php</strong> dari folder htdocs di File Manager InfinityFree.
      </div>
      <a class="btn" href="admin/login.php">Buka Login Admin</a>
    <?php else: ?>
      <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <label for="display_name">Nama tampilan</label>
        <input id="display_name" name="display_name" required maxlength="80" value="<?= e($_POST['display_name'] ?? 'Owner Secuil Frame') ?>">

        <label for="username">Username login</label>
        <input id="username" name="username" required minlength="3" maxlength="60" pattern="[a-z0-9_.-]+" placeholder="admin_secuil" value="<?= e($_POST['username'] ?? '') ?>">

        <label for="password">Password (minimal 8 karakter)</label>
        <input id="password" type="password" name="password" required minlength="8" autocomplete="new-password">

        <label for="confirm_password">Ulangi password</label>
        <input id="confirm_password" type="password" name="confirm_password" required minlength="8" autocomplete="new-password">

        <button type="submit">Buat Akun Admin</button>
        <p class="note">Password akan dienkripsi menggunakan bcrypt. Setelah akun dibuat, file ini otomatis mencoba menghapus dirinya sendiri.</p>
      </form>
    <?php endif; ?>
  </main>
</body>
</html>
