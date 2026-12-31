<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

if (current_admin($pdo)) {
    header('Location: index.php');
    exit;
}

$settings = get_settings($pdo);
$defaultTheme = ($settings['default_theme'] ?? 'dark') === 'light' ? 'light' : 'dark';
$error = '';
$adminCount = 0;

try {
    $adminCount = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
} catch (PDOException $e) {
    error_log('[SecuilFrame login check] ' . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Sesi keamanan kedaluwarsa. Muat ulang halaman lalu coba kembali.';
    } else {
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $ip = client_ip();

        if ($username === '' || $password === '') {
            $error = 'Username dan password wajib diisi.';
        } elseif (is_login_blocked($pdo, $ip, $username)) {
            $error = 'Terlalu banyak percobaan login gagal. Coba kembali dalam 15 menit.';
        } else {
            $st = $pdo->prepare('SELECT id, username, password, display_name FROM admins WHERE username = ? LIMIT 1');
            $st->execute([$username]);
            $row = $st->fetch();

            if ($row && password_verify($password, (string)$row['password'])) {
                clear_login_attempts($pdo, $ip, $username);
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int)$row['id'];
                header('Location: index.php');
                exit;
            }

            record_failed_login($pdo, $ip, $username);
            $error = 'Username atau password tidak sesuai.';
        }
    }
}
?>
<!doctype html>
<html lang="id" data-theme="<?= e($defaultTheme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login Admin | <?= e($settings['brand_name']) ?></title>
  <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="admin.css">
  <script>
    (function () {
      try {
        var saved = localStorage.getItem('sf_theme');
        if (saved === 'light' || saved === 'dark') {
          document.documentElement.setAttribute('data-theme', saved);
        }
      } catch (err) {}
    })();
  </script>
</head>
<body class="login-page">
  <main class="login-card">
    <a class="login-brand" href="../index.php">
      <?= svg_icon('frame-logo', 'icon icon-brand') ?>
      <span><?= e($settings['brand_name']) ?></span>
    </a>

    <h1>Masuk panel admin</h1>
    <p class="login-sub">Kelola pesanan, paket harga, portofolio, dan pengaturan studio.</p>

    <?php if ($adminCount === 0): ?>
      <div class="alert alert-warn" role="status">
        Akun admin belum dibuat. Buka <a href="../setup_admin.php"><strong>setup_admin.php</strong></a> untuk membuat akun pertama.
      </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
      <div class="alert alert-err" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" autocomplete="on">
      <?= csrf_field() ?>
      <div class="field" style="margin-bottom:14px;">
        <label for="username">Username</label>
        <input id="username" name="username" type="text" required autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>">
      </div>

      <div class="field" style="margin-bottom:20px;">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
      </div>

      <button type="submit" class="btn btn-primary btn-block">Masuk</button>
    </form>

    <div class="login-footer">
      <a href="../index.php">Kembali ke beranda</a>
      <button type="button" class="icon-btn" id="adminThemeToggle" aria-label="Ganti tema terang atau gelap">
        <span class="icon-to-light"><?= svg_icon('sun', 'icon') ?></span>
        <span class="icon-to-dark"><?= svg_icon('moon', 'icon') ?></span>
      </button>
    </div>
  </main>
  <script src="../assets/js/admin.js" defer></script>
</body>
</html>
