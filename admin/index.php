<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

$admin = require_admin($pdo);
$settings = get_settings($pdo);
$defaultTheme = ($settings['default_theme'] ?? 'dark') === 'light' ? 'light' : 'dark';

$allowedTabs = ['dashboard', 'orders', 'services', 'packages', 'portfolio', 'testimonials', 'settings', 'account'];
$tab = (string)($_GET['tab'] ?? 'dashboard');
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'dashboard';
}

$statusLabels = order_status_labels();
$iconOptions = [
    'camera'   => 'Kamera',
    'portrait' => 'Potret',
    'ring'     => 'Acara / Cincin',
    'box'      => 'Produk',
    'sparkles' => 'Retouching',
    'sliders'  => 'Color Grading',
    'layers'   => 'Ganti Latar',
    'wand'     => 'Manipulasi',
];

// Export handlers (GET, authenticated admin)
if (isset($_GET['export'])) {
    $exportType = (string)$_GET['export'];
    if ($exportType === 'orders_csv') {
        $rows = $pdo->query('SELECT order_code, client_name, client_phone, service_type, package_name_snapshot, qty, total_price, preferred_date, status, notes, admin_note, created_at FROM orders ORDER BY id DESC')->fetchAll();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="secuil-frame-pesanan-' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Kode Pesanan', 'Nama Klien', 'WhatsApp', 'Jenis', 'Paket', 'Jumlah', 'Total (Rp)', 'Tanggal Rencana', 'Status', 'Catatan Klien', 'Catatan Admin', 'Dibuat']);
        foreach ($rows as $r) {
            fputcsv($out, [
                csv_safe($r['order_code']),
                csv_safe($r['client_name']),
                csv_safe($r['client_phone']),
                csv_safe($r['service_type']),
                csv_safe($r['package_name_snapshot']),
                (int)$r['qty'],
                (int)$r['total_price'],
                csv_safe($r['preferred_date'] ?? ''),
                csv_safe($r['status']),
                csv_safe($r['notes']),
                csv_safe($r['admin_note']),
                csv_safe($r['created_at']),
            ]);
        }
        fclose($out);
        exit;
    }

    if ($exportType === 'backup_json') {
        $backup = [
            'exported_at'  => date('c'),
            'settings'     => get_settings($pdo),
            'services'     => $pdo->query('SELECT * FROM services ORDER BY id ASC')->fetchAll(),
            'packages'     => $pdo->query('SELECT * FROM packages ORDER BY id ASC')->fetchAll(),
            'portfolio'    => $pdo->query('SELECT * FROM portfolio_items ORDER BY id ASC')->fetchAll(),
            'testimonials' => $pdo->query('SELECT * FROM testimonials ORDER BY id ASC')->fetchAll(),
            'orders'       => $pdo->query('SELECT * FROM orders ORDER BY id ASC')->fetchAll(),
        ];
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="secuil-frame-backup-' . date('Ymd-His') . '.json"');
        echo json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

function redirect_tab(string $targetTab): never {
    header('Location: index.php?tab=' . urlencode($targetTab));
    exit;
}

function make_slug(string $text): string {
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    return $slug !== '' ? substr($slug, 0, 90) : 'layanan-' . substr(bin2hex(random_bytes(3)), 0, 6);
}

// Handle POST Actions (PRG + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_post();
    $action = (string)($_POST['action'] ?? '');

    try {
        // --- ORDERS ---
        if ($action === 'order_update') {
            $id = (int)($_POST['id'] ?? 0);
            $status = (string)($_POST['status'] ?? 'baru');
            $adminNote = trim((string)($_POST['admin_note'] ?? ''));
            if (!array_key_exists($status, $statusLabels)) {
                $status = 'baru';
            }
            $st = $pdo->prepare('UPDATE orders SET status = ?, admin_note = ? WHERE id = ?');
            $st->execute([$status, mb_substr($adminNote, 0, 500), $id]);
            set_flash('ok', 'Status pesanan berhasil diperbarui.');
            redirect_tab('orders');
        }

        if ($action === 'order_delete') {
            $id = (int)($_POST['id'] ?? 0);
            $st = $pdo->prepare('DELETE FROM orders WHERE id = ?');
            $st->execute([$id]);
            set_flash('ok', 'Data pesanan telah dihapus.');
            redirect_tab('orders');
        }

        // --- SERVICES ---
        if ($action === 'service_save') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $type = ($_POST['service_type'] ?? 'foto') === 'edit' ? 'edit' : 'foto';
            $desc = trim((string)($_POST['short_desc'] ?? ''));
            $icon = (string)($_POST['icon_key'] ?? 'camera');
            if (!array_key_exists($icon, $iconOptions)) $icon = 'camera';
            $sort = (int)($_POST['sort_order'] ?? 10);
            $active = isset($_POST['is_active']) ? 1 : 0;

            if ($name === '') {
                set_flash('err', 'Nama layanan wajib diisi.');
                redirect_tab('services');
            }

            $baseSlug = make_slug($name);
            $slug = $baseSlug;
            for ($i = 2; $i <= 50; $i++) {
                $chk = $pdo->prepare('SELECT id FROM services WHERE slug = ? AND id <> ? LIMIT 1');
                $chk->execute([$slug, $id]);
                if (!$chk->fetchColumn()) break;
                $slug = $baseSlug . '-' . $i;
            }

            if ($id > 0) {
                $st = $pdo->prepare('UPDATE services SET name=?, slug=?, service_type=?, short_desc=?, icon_key=?, sort_order=?, is_active=? WHERE id=?');
                $st->execute([mb_substr($name, 0, 100), $slug, $type, mb_substr($desc, 0, 220), $icon, $sort, $active, $id]);
                set_flash('ok', 'Layanan berhasil diperbarui.');
            } else {
                $st = $pdo->prepare('INSERT INTO services (name, slug, service_type, short_desc, icon_key, sort_order, is_active) VALUES (?,?,?,?,?,?,?)');
                $st->execute([mb_substr($name, 0, 100), $slug, $type, mb_substr($desc, 0, 220), $icon, $sort, $active]);
                set_flash('ok', 'Layanan baru berhasil ditambahkan.');
            }
            redirect_tab('services');
        }

        if ($action === 'service_delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('DELETE FROM services WHERE id = ?')->execute([$id]);
            set_flash('ok', 'Layanan telah dihapus.');
            redirect_tab('services');
        }

        // --- PACKAGES ---
        if ($action === 'package_save') {
            $id = (int)($_POST['id'] ?? 0);
            $serviceId = (int)($_POST['service_id'] ?? 0) ?: null;
            $name = trim((string)($_POST['name'] ?? ''));
            $type = ($_POST['service_type'] ?? 'foto') === 'edit' ? 'edit' : 'foto';
            $price = max(0, (int)preg_replace('/\D+/', '', (string)($_POST['price'] ?? '0')));
            $priceLabel = trim((string)($_POST['price_label'] ?? 'Mulai dari'));
            $turnaround = trim((string)($_POST['turnaround'] ?? '3 hari kerja'));
            $revisions = trim((string)($_POST['revisions'] ?? '2 kali revisi'));
            $features = trim((string)($_POST['features'] ?? ''));
            $featured = isset($_POST['is_featured']) ? 1 : 0;
            $active = isset($_POST['is_active']) ? 1 : 0;
            $sort = (int)($_POST['sort_order'] ?? 10);

            if ($name === '') {
                set_flash('err', 'Nama paket wajib diisi.');
                redirect_tab('packages');
            }

            if ($id > 0) {
                $st = $pdo->prepare('UPDATE packages SET service_id=?, name=?, service_type=?, price=?, price_label=?, turnaround=?, revisions=?, features=?, is_featured=?, sort_order=?, is_active=? WHERE id=?');
                $st->execute([$serviceId, mb_substr($name, 0, 120), $type, $price, mb_substr($priceLabel, 0, 60), mb_substr($turnaround, 0, 80), mb_substr($revisions, 0, 60), $features, $featured, $sort, $active, $id]);
                set_flash('ok', 'Paket berhasil diperbarui.');
            } else {
                $st = $pdo->prepare('INSERT INTO packages (service_id, name, service_type, price, price_label, turnaround, revisions, features, is_featured, sort_order, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                $st->execute([$serviceId, mb_substr($name, 0, 120), $type, $price, mb_substr($priceLabel, 0, 60), mb_substr($turnaround, 0, 80), mb_substr($revisions, 0, 60), $features, $featured, $sort, $active]);
                set_flash('ok', 'Paket baru berhasil ditambahkan.');
            }
            redirect_tab('packages');
        }

        if ($action === 'package_delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('DELETE FROM packages WHERE id = ?')->execute([$id]);
            set_flash('ok', 'Paket telah dihapus.');
            redirect_tab('packages');
        }

        // --- PORTFOLIO ---
        if ($action === 'portfolio_save') {
            $id = (int)($_POST['id'] ?? 0);
            $serviceId = (int)($_POST['service_id'] ?? 0) ?: null;
            $title = trim((string)($_POST['title'] ?? ''));
            $type = ($_POST['item_type'] ?? 'foto') === 'edit' ? 'edit' : 'foto';
            $category = trim((string)($_POST['category_label'] ?? ''));
            $caption = trim((string)($_POST['caption'] ?? ''));
            $featured = isset($_POST['is_featured']) ? 1 : 0;
            $active = isset($_POST['is_active']) ? 1 : 0;
            $sort = (int)($_POST['sort_order'] ?? 10);
            $clearBefore = isset($_POST['clear_before']);

            if ($title === '') {
                set_flash('err', 'Judul portofolio wajib diisi.');
                redirect_tab('portfolio');
            }

            $oldImg = '';
            $oldBefore = '';
            if ($id > 0) {
                $stOld = $pdo->prepare('SELECT image_url, before_image_url FROM portfolio_items WHERE id = ? LIMIT 1');
                $stOld->execute([$id]);
                $oldRow = $stOld->fetch();
                if ($oldRow) {
                    $oldImg = (string)$oldRow['image_url'];
                    $oldBefore = (string)($oldRow['before_image_url'] ?? '');
                }
            }

            $imgPathInput = trim((string)($_POST['image_url_text'] ?? ''));
            $finalImg = $imgPathInput !== '' ? safe_url($imgPathInput, $oldImg) : $oldImg;
            if (!empty($_FILES['image_file']['name'])) {
                $up = handle_image_upload($_FILES['image_file'], $oldImg);
                if (!$up['ok']) {
                    set_flash('err', 'Gambar utama: ' . $up['error']);
                    redirect_tab('portfolio');
                }
                if ($up['uploaded']) {
                    $finalImg = $up['path'];
                }
            }
            if ($finalImg === '') {
                set_flash('err', 'Wajib unggah gambar utama atau isi URL gambar.');
                redirect_tab('portfolio');
            }

            $beforeText = trim((string)($_POST['before_url_text'] ?? ''));
            $finalBefore = $clearBefore ? '' : ($beforeText !== '' ? safe_url($beforeText, $oldBefore) : $oldBefore);
            if ($clearBefore && $oldBefore !== '') {
                delete_local_upload($oldBefore);
            }
            if (!empty($_FILES['before_file']['name'])) {
                $upB = handle_image_upload($_FILES['before_file'], $oldBefore);
                if (!$upB['ok']) {
                    set_flash('err', 'Gambar sebelum edit: ' . $upB['error']);
                    redirect_tab('portfolio');
                }
                if ($upB['uploaded']) {
                    $finalBefore = $upB['path'];
                }
            }
            $beforeDb = $finalBefore !== '' ? $finalBefore : null;

            if ($id > 0) {
                $st = $pdo->prepare('UPDATE portfolio_items SET service_id=?, title=?, item_type=?, category_label=?, caption=?, image_url=?, before_image_url=?, is_featured=?, sort_order=?, is_active=? WHERE id=?');
                $st->execute([$serviceId, mb_substr($title, 0, 120), $type, mb_substr($category, 0, 60), mb_substr($caption, 0, 255), $finalImg, $beforeDb, $featured, $sort, $active, $id]);
                set_flash('ok', 'Item portofolio berhasil diperbarui.');
            } else {
                $st = $pdo->prepare('INSERT INTO portfolio_items (service_id, title, item_type, category_label, caption, image_url, before_image_url, is_featured, sort_order, is_active) VALUES (?,?,?,?,?,?,?,?,?,?)');
                $st->execute([$serviceId, mb_substr($title, 0, 120), $type, mb_substr($category, 0, 60), mb_substr($caption, 0, 255), $finalImg, $beforeDb, $featured, $sort, $active]);
                set_flash('ok', 'Karya portofolio baru berhasil ditambahkan.');
            }
            redirect_tab('portfolio');
        }

        if ($action === 'portfolio_delete') {
            $id = (int)($_POST['id'] ?? 0);
            $stOld = $pdo->prepare('SELECT image_url, before_image_url FROM portfolio_items WHERE id = ? LIMIT 1');
            $stOld->execute([$id]);
            $oldRow = $stOld->fetch();
            if ($oldRow) {
                delete_local_upload((string)$oldRow['image_url']);
                if (!empty($oldRow['before_image_url'])) {
                    delete_local_upload((string)$oldRow['before_image_url']);
                }
            }
            $pdo->prepare('DELETE FROM portfolio_items WHERE id = ?')->execute([$id]);
            set_flash('ok', 'Item portofolio telah dihapus.');
            redirect_tab('portfolio');
        }

        // --- TESTIMONIALS ---
        if ($action === 'testimonial_save') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['client_name'] ?? ''));
            $label = trim((string)($_POST['project_label'] ?? ''));
            $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
            $quote = trim((string)($_POST['quote'] ?? ''));
            $sort = (int)($_POST['sort_order'] ?? 10);
            $active = isset($_POST['is_active']) ? 1 : 0;

            if ($name === '' || $quote === '') {
                set_flash('err', 'Nama klien dan isi testimoni wajib diisi.');
                redirect_tab('testimonials');
            }

            if ($id > 0) {
                $st = $pdo->prepare('UPDATE testimonials SET client_name=?, project_label=?, rating=?, quote=?, sort_order=?, is_active=? WHERE id=?');
                $st->execute([mb_substr($name, 0, 100), mb_substr($label, 0, 100), $rating, $quote, $sort, $active, $id]);
                set_flash('ok', 'Testimoni berhasil diperbarui.');
            } else {
                $st = $pdo->prepare('INSERT INTO testimonials (client_name, project_label, rating, quote, sort_order, is_active) VALUES (?,?,?,?,?,?)');
                $st->execute([mb_substr($name, 0, 100), mb_substr($label, 0, 100), $rating, $quote, $sort, $active]);
                set_flash('ok', 'Testimoni baru berhasil ditambahkan.');
            }
            redirect_tab('testimonials');
        }

        if ($action === 'testimonial_delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('DELETE FROM testimonials WHERE id = ?')->execute([$id]);
            set_flash('ok', 'Testimoni telah dihapus.');
            redirect_tab('testimonials');
        }

        // --- SETTINGS ---
        if ($action === 'settings_save') {
            $current = get_settings($pdo);
            $fields = [
                'brand_name', 'brand_tagline', 'whatsapp_greeting', 'email', 'location',
                'open_hours', 'instagram_handle', 'hero_title', 'hero_subtitle',
                'about_title', 'about_text', 'booking_note', 'footer_copyright',
            ];
            foreach ($fields as $f) {
                save_setting($pdo, $f, trim((string)($_POST[$f] ?? '')));
            }

            $themeChoice = ($_POST['default_theme'] ?? 'dark') === 'light' ? 'light' : 'dark';
            save_setting($pdo, 'default_theme', $themeChoice);

            $waNorm = normalize_whatsapp((string)($_POST['whatsapp_number'] ?? ''));
            save_setting($pdo, 'whatsapp_number', $waNorm);

            $igUrl = trim((string)($_POST['instagram_url'] ?? ''));
            save_setting($pdo, 'instagram_url', $igUrl !== '' ? safe_url($igUrl) : '');

            $heroText = trim((string)($_POST['hero_image_text'] ?? ''));
            $heroFinal = $heroText !== '' ? safe_url($heroText, $current['hero_image']) : $current['hero_image'];
            if (!empty($_FILES['hero_image_file']['name'])) {
                $upHero = handle_image_upload($_FILES['hero_image_file'], $current['hero_image']);
                if (!$upHero['ok']) {
                    set_flash('err', 'Foto hero: ' . $upHero['error']);
                    redirect_tab('settings');
                }
                if ($upHero['uploaded']) {
                    $heroFinal = $upHero['path'];
                }
            }
            save_setting($pdo, 'hero_image', $heroFinal);

            set_flash('ok', 'Seluruh pengaturan studio berhasil disimpan.');
            redirect_tab('settings');
        }

        // --- ACCOUNT ---
        if ($action === 'account_save') {
            $displayName = trim((string)($_POST['display_name'] ?? ''));
            $username = strtolower(trim((string)($_POST['username'] ?? '')));
            $currentPw = (string)($_POST['current_password'] ?? '');
            $newPw = (string)($_POST['new_password'] ?? '');
            $confirmPw = (string)($_POST['confirm_password'] ?? '');

            $stCur = $pdo->prepare('SELECT * FROM admins WHERE id = ? LIMIT 1');
            $stCur->execute([$admin['id']]);
            $curRow = $stCur->fetch();

            if (!$curRow || !password_verify($currentPw, (string)$curRow['password'])) {
                set_flash('err', 'Password saat ini tidak sesuai.');
                redirect_tab('account');
            }

            if ($username === '' || !preg_match('/^[a-z0-9_.-]{3,60}$/', $username)) {
                set_flash('err', 'Username 3-60 karakter (huruf kecil, angka, titik, garis bawah, strip).');
                redirect_tab('account');
            }

            $chk = $pdo->prepare('SELECT id FROM admins WHERE username = ? AND id <> ? LIMIT 1');
            $chk->execute([$username, $admin['id']]);
            if ($chk->fetchColumn()) {
                set_flash('err', 'Username tersebut sudah dipakai.');
                redirect_tab('account');
            }

            if ($newPw !== '') {
                if (strlen($newPw) < 8) {
                    set_flash('err', 'Password baru minimal 8 karakter.');
                    redirect_tab('account');
                }
                if ($newPw !== $confirmPw) {
                    set_flash('err', 'Konfirmasi password baru tidak cocok.');
                    redirect_tab('account');
                }
                $hash = password_hash($newPw, PASSWORD_DEFAULT);
                $pdo->prepare('UPDATE admins SET display_name=?, username=?, password=? WHERE id=?')
                    ->execute([mb_substr($displayName, 0, 80), $username, $hash, $admin['id']]);
            } else {
                $pdo->prepare('UPDATE admins SET display_name=?, username=? WHERE id=?')
                    ->execute([mb_substr($displayName, 0, 80), $username, $admin['id']]);
            }
            set_flash('ok', 'Data akun admin berhasil diperbarui.');
            redirect_tab('account');
        }
    } catch (PDOException $e) {
        error_log('[SecuilFrame admin POST] ' . $e->getMessage());
        set_flash('err', 'Terjadi kesalahan database saat menyimpan perubahan.');
        redirect_tab($tab);
    }
}

$flash = get_flash();
$newOrdersCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'baru'")->fetchColumn();
$allServices = $pdo->query('SELECT * FROM services ORDER BY sort_order ASC, id ASC')->fetchAll();
$serviceMap = [];
foreach ($allServices as $sv) {
    $serviceMap[(int)$sv['id']] = (string)$sv['name'];
}

$navItems = [
    'dashboard'    => ['Ringkasan', 'dashboard'],
    'orders'       => ['Pesanan', 'orders'],
    'services'     => ['Layanan', 'services'],
    'packages'     => ['Paket Harga', 'packages'],
    'portfolio'    => ['Portofolio', 'portfolio'],
    'testimonials' => ['Testimoni', 'reviews'],
    'settings'     => ['Pengaturan', 'settings'],
    'account'      => ['Akun Admin', 'user'],
];
?>
<!doctype html>
<html lang="id" data-theme="<?= e($defaultTheme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Panel Admin | <?= e($settings['brand_name']) ?></title>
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
<body>
  <div class="admin-shell">
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <aside class="sidebar" id="adminSidebar" aria-label="Menu admin">
      <div class="sidebar-head">
        <a class="brand-link" href="index.php?tab=dashboard">
          <?= svg_icon('frame-logo', 'icon icon-brand') ?>
          <span><?= e($settings['brand_name']) ?></span>
        </a>
        <button type="button" class="icon-btn sidebar-close-btn" id="sidebarCloseBtn" aria-label="Tutup menu">
          <?= svg_icon('close', 'icon') ?>
        </button>
      </div>

      <nav class="sidebar-nav">
        <?php foreach ($navItems as $key => [$label, $iconName]): ?>
          <a class="nav-item<?= $tab === $key ? ' is-active' : '' ?>" href="index.php?tab=<?= e($key) ?>">
            <?= svg_icon($iconName, 'icon') ?>
            <span><?= e($label) ?></span>
            <?php if ($key === 'orders' && $newOrdersCount > 0): ?>
              <span class="nav-count"><?= $newOrdersCount ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>

      <div class="sidebar-foot">
        <div class="admin-user">
          <strong><?= e($admin['display_name']) ?></strong>
          @<?= e($admin['username']) ?>
        </div>
        <form method="post" action="logout.php">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-outline btn-block">
            <?= svg_icon('logout', 'icon') ?>
            <span>Keluar</span>
          </button>
        </form>
      </div>
    </aside>

    <div class="main-area">
      <header class="topbar">
        <div class="topbar-left">
          <button type="button" class="icon-btn mobile-menu-btn" id="mobileMenuBtn" aria-label="Buka menu">
            <?= svg_icon('menu', 'icon') ?>
          </button>
          <span class="muted">Panel pengelolaan</span>
        </div>

        <div class="topbar-right">
          <a class="btn btn-outline btn-sm" href="../index.php" target="_blank" rel="noopener noreferrer">
            <?= svg_icon('external', 'icon') ?>
            <span>Lihat website</span>
          </a>
          <button type="button" class="icon-btn" id="adminThemeToggle" aria-label="Ganti tema terang atau gelap" title="Ganti tema">
            <span class="icon-to-light"><?= svg_icon('sun', 'icon') ?></span>
            <span class="icon-to-dark"><?= svg_icon('moon', 'icon') ?></span>
          </button>
        </div>
      </header>

      <main class="content">
        <?php if ($flash): ?>
          <div class="alert <?= $flash['type'] === 'ok' ? 'alert-ok' : 'alert-err' ?>" role="status">
            <span><?= e($flash['message']) ?></span>
          </div>
        <?php endif; ?>

        <?php if (normalize_whatsapp($settings['whatsapp_number']) === '' && in_array($tab, ['dashboard', 'orders'], true)): ?>
          <div class="alert alert-warn" role="status">
            <span>Nomor WhatsApp studio belum diisi. Klien belum dapat diarahkan langsung ke chat WhatsApp setelah memesan.</span>
            <a class="btn btn-outline btn-sm" href="index.php?tab=settings">Atur di Pengaturan</a>
          </div>
        <?php endif; ?>

        <?php if ($tab === 'dashboard'): ?>
          <?php
            $cntNew = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'baru'")->fetchColumn();
            $cntProc = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('dikonfirmasi','diproses')")->fetchColumn();
            $cntDone = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'selesai'")->fetchColumn();
            $sumRev = (int)$pdo->query("SELECT COALESCE(SUM(total_price), 0) FROM orders WHERE status = 'selesai'")->fetchColumn();
            $recentOrders = $pdo->query('SELECT * FROM orders ORDER BY id DESC LIMIT 6')->fetchAll();
          ?>
          <div class="page-head">
            <div>
              <h1>Ringkasan</h1>
              <p>Pantau pesanan terbaru dan status produksi Secuil Frame.</p>
            </div>
            <a class="btn btn-primary" href="index.php?tab=orders">Kelola pesanan</a>
          </div>

          <div class="kpi-grid">
            <div class="kpi-card is-accent">
              <div class="kpi-label">Menunggu konfirmasi</div>
              <div class="kpi-value"><?= $cntNew ?></div>
            </div>
            <div class="kpi-card">
              <div class="kpi-label">Terkonfirmasi / diproses</div>
              <div class="kpi-value"><?= $cntProc ?></div>
            </div>
            <div class="kpi-card">
              <div class="kpi-label">Pesanan selesai</div>
              <div class="kpi-value"><?= $cntDone ?></div>
            </div>
            <div class="kpi-card">
              <div class="kpi-label">Total nilai selesai</div>
              <div class="kpi-value"><?= e(format_rupiah($sumRev)) ?></div>
            </div>
          </div>

          <div class="card">
            <div class="card-head">
              <h2>Pesanan terbaru</h2>
              <a class="btn btn-outline btn-sm" href="index.php?tab=orders">Lihat semua</a>
            </div>
            <?php if (empty($recentOrders)): ?>
              <p class="empty-state">Belum ada pesanan masuk. Pesanan dari formulir website akan langsung muncul di sini.</p>
            <?php else: ?>
              <div class="table-wrap">
                <table>
                  <thead>
                    <tr>
                      <th>Kode</th>
                      <th>Pemesan</th>
                      <th>Paket</th>
                      <th>Total</th>
                      <th>Status</th>
                      <th>Tanggal</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($recentOrders as $o): ?>
                      <tr>
                        <td class="num"><strong><?= e($o['order_code']) ?></strong></td>
                        <td><?= e($o['client_name']) ?></td>
                        <td><?= e($o['package_name_snapshot']) ?> <span class="muted">(x<?= (int)$o['qty'] ?>)</span></td>
                        <td class="num"><?= (int)$o['total_price'] > 0 ? e(format_rupiah((int)$o['total_price'])) : 'Kustom' ?></td>
                        <td><span class="status-badge status-<?= e($o['status']) ?>"><?= e($statusLabels[$o['status']] ?? $o['status']) ?></span></td>
                        <td class="num muted"><?= e(format_tanggal_id((string)$o['created_at'])) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>

        <?php elseif ($tab === 'orders'): ?>
          <?php
            $q = trim((string)($_GET['q'] ?? ''));
            $fStatus = (string)($_GET['status'] ?? '');
            $sql = 'SELECT * FROM orders WHERE 1=1';
            $params = [];
            if ($q !== '') {
                $sql .= ' AND (order_code LIKE ? OR client_name LIKE ? OR client_phone LIKE ? OR package_name_snapshot LIKE ?)';
                $like = '%' . $q . '%';
                array_push($params, $like, $like, $like, $like);
            }
            if ($fStatus !== '' && array_key_exists($fStatus, $statusLabels)) {
                $sql .= ' AND status = ?';
                $params[] = $fStatus;
            }
            $sql .= ' ORDER BY id DESC LIMIT 200';
            $stOrd = $pdo->prepare($sql);
            $stOrd->execute($params);
            $orders = $stOrd->fetchAll();
          ?>
          <div class="page-head">
            <div>
              <h1>Pesanan</h1>
              <p>Perbarui status pesanan, kirim tindak lanjut WhatsApp, atau ekspor CSV.</p>
            </div>
            <a class="btn btn-outline" href="index.php?export=orders_csv">
              <?= svg_icon('download', 'icon') ?>
              <span>Ekspor CSV</span>
            </a>
          </div>

          <form class="filter-bar" method="get" action="index.php">
            <input type="hidden" name="tab" value="orders">
            <input type="search" name="q" placeholder="Cari kode, nama, atau paket..." value="<?= e($q) ?>">
            <select name="status">
              <option value="">Semua status</option>
              <?php foreach ($statusLabels as $sk => $sl): ?>
                <option value="<?= e($sk) ?>"<?= $fStatus === $sk ? ' selected' : '' ?>><?= e($sl) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
            <?php if ($q !== '' || $fStatus !== ''): ?>
              <a class="btn btn-outline btn-sm" href="index.php?tab=orders">Reset</a>
            <?php endif; ?>
          </form>

          <div class="card">
            <?php if (empty($orders)): ?>
              <p class="empty-state">Tidak ada pesanan yang cocok dengan filter saat ini.</p>
            <?php else: ?>
              <div class="table-wrap">
                <table>
                  <thead>
                    <tr>
                      <th>Kode & Tanggal</th>
                      <th>Klien</th>
                      <th>Rincian & Catatan</th>
                      <th>Estimasi</th>
                      <th>Status</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($orders as $o): ?>
                      <?php
                        $replyText = 'Halo ' . $o['client_name'] . ', terkait pesanan ' . $o['order_code'] . ' (' . $o['package_name_snapshot'] . ') di ' . $settings['brand_name'] . '. Status saat ini: ' . ($statusLabels[$o['status']] ?? $o['status']) . '.';
                        $replyWa = build_whatsapp_url((string)$o['client_phone'], $replyText);
                      ?>
                      <tr>
                        <td class="num">
                          <strong><?= e($o['order_code']) ?></strong>
                          <div class="muted"><?= e(format_tanggal_id((string)$o['created_at'])) ?></div>
                          <?php if (!empty($o['preferred_date'])): ?>
                            <div class="muted">Rencana: <?= e(format_tanggal_id((string)$o['preferred_date'])) ?></div>
                          <?php endif; ?>
                        </td>
                        <td>
                          <strong><?= e($o['client_name']) ?></strong>
                          <div class="num muted">+<?= e($o['client_phone']) ?></div>
                          <?php if ($replyWa !== ''): ?>
                            <a class="btn btn-outline btn-sm" style="margin-top:6px;" href="<?= e($replyWa) ?>" target="_blank" rel="noopener noreferrer">
                              <?= svg_icon('whatsapp', 'icon') ?>
                              <span>Chat WA</span>
                            </a>
                          <?php endif; ?>
                        </td>
                        <td>
                          <div><strong><?= e($o['package_name_snapshot']) ?></strong> <span class="muted">(<?= $o['service_type'] === 'edit' ? 'Edit' : 'Foto' ?>, x<?= (int)$o['qty'] ?>)</span></div>
                          <?php if ($o['notes'] !== ''): ?>
                            <div class="muted" style="margin-top:4px;max-width:340px;"><?= e($o['notes']) ?></div>
                          <?php endif; ?>
                          <form class="order-edit-box" method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="order_update">
                            <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                            <select name="status" aria-label="Status pesanan">
                              <?php foreach ($statusLabels as $sk => $sl): ?>
                                <option value="<?= e($sk) ?>"<?= $o['status'] === $sk ? ' selected' : '' ?>><?= e($sl) ?></option>
                              <?php endforeach; ?>
                            </select>
                            <input type="text" name="admin_note" placeholder="Catatan progres untuk klien..." value="<?= e($o['admin_note']) ?>">
                            <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                          </form>
                        </td>
                        <td class="num">
                          <strong><?= (int)$o['total_price'] > 0 ? e(format_rupiah((int)$o['total_price'])) : 'Kustom' ?></strong>
                        </td>
                        <td>
                          <span class="status-badge status-<?= e($o['status']) ?>"><?= e($statusLabels[$o['status']] ?? $o['status']) ?></span>
                          <form method="post" style="margin-top:10px;" data-confirm="Hapus pesanan <?= e($o['order_code']) ?> secara permanen?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="order_delete">
                            <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>

        <?php elseif ($tab === 'services'): ?>
          <?php
            $editId = (int)($_GET['edit'] ?? 0);
            $editSvc = null;
            if ($editId > 0) {
                foreach ($allServices as $sv) {
                    if ((int)$sv['id'] === $editId) { $editSvc = $sv; break; }
                }
            }
          ?>
          <div class="page-head">
            <div>
              <h1>Layanan</h1>
              <p>Atur kategori jasa sesi foto dan edit foto yang tampil di beranda.</p>
            </div>
          </div>

          <div class="card">
            <div class="card-head">
              <h2><?= $editSvc ? 'Ubah layanan' : 'Tambah layanan baru' ?></h2>
              <?php if ($editSvc): ?><a class="btn btn-outline btn-sm" href="index.php?tab=services">Batal ubah</a><?php endif; ?>
            </div>
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="service_save">
              <input type="hidden" name="id" value="<?= (int)($editSvc['id'] ?? 0) ?>">
              <div class="form-grid">
                <div class="field">
                  <label for="svc_name">Nama layanan</label>
                  <input id="svc_name" name="name" type="text" required maxlength="100" value="<?= e($editSvc['name'] ?? '') ?>">
                </div>
                <div class="field">
                  <label for="svc_type">Kategori</label>
                  <select id="svc_type" name="service_type">
                    <option value="foto"<?= ($editSvc['service_type'] ?? 'foto') === 'foto' ? ' selected' : '' ?>>Sesi foto</option>
                    <option value="edit"<?= ($editSvc['service_type'] ?? '') === 'edit' ? ' selected' : '' ?>>Edit foto</option>
                  </select>
                </div>
                <div class="field">
                  <label for="svc_icon">Ikon</label>
                  <select id="svc_icon" name="icon_key">
                    <?php foreach ($iconOptions as $ik => $il): ?>
                      <option value="<?= e($ik) ?>"<?= ($editSvc['icon_key'] ?? 'camera') === $ik ? ' selected' : '' ?>><?= e($il) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="field">
                  <label for="svc_sort">Urutan tampil</label>
                  <input id="svc_sort" name="sort_order" type="number" value="<?= (int)($editSvc['sort_order'] ?? 10) ?>">
                </div>
                <div class="field span-2">
                  <label for="svc_desc">Deskripsi singkat</label>
                  <input id="svc_desc" name="short_desc" type="text" maxlength="220" value="<?= e($editSvc['short_desc'] ?? '') ?>">
                </div>
                <div class="field span-2">
                  <label class="check-line">
                    <input type="checkbox" name="is_active" value="1"<?= (int)($editSvc['is_active'] ?? 1) === 1 ? ' checked' : '' ?>>
                    <span>Tampilkan di website</span>
                  </label>
                </div>
              </div>
              <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editSvc ? 'Simpan perubahan' : 'Tambah layanan' ?></button>
              </div>
            </form>
          </div>

          <div class="card">
            <div class="table-wrap">
              <table>
                <thead>
                  <tr><th>Urut</th><th>Layanan</th><th>Jenis</th><th>Status</th><th>Aksi</th></tr>
                </thead>
                <tbody>
                  <?php foreach ($allServices as $sv): ?>
                    <tr>
                      <td class="num"><?= (int)$sv['sort_order'] ?></td>
                      <td>
                        <strong><?= e($sv['name']) ?></strong>
                        <div class="muted"><?= e($sv['short_desc']) ?></div>
                      </td>
                      <td><?= $sv['service_type'] === 'edit' ? 'Edit foto' : 'Sesi foto' ?></td>
                      <td><span class="status-badge <?= (int)$sv['is_active'] === 1 ? 'status-selesai' : 'status-off' ?>"><?= (int)$sv['is_active'] === 1 ? 'Aktif' : 'Disembunyikan' ?></span></td>
                      <td>
                        <div class="row-actions">
                          <a class="btn btn-outline btn-sm" href="index.php?tab=services&edit=<?= (int)$sv['id'] ?>">Edit</a>
                          <form method="post" data-confirm="Hapus layanan <?= e($sv['name']) ?>?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="service_delete">
                            <input type="hidden" name="id" value="<?= (int)$sv['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                          </form>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>

        <?php elseif ($tab === 'packages'): ?>
          <?php
            $allPackages = $pdo->query('SELECT * FROM packages ORDER BY service_type ASC, sort_order ASC, id ASC')->fetchAll();
            $editId = (int)($_GET['edit'] ?? 0);
            $editPkg = null;
            if ($editId > 0) {
                foreach ($allPackages as $pk) {
                    if ((int)$pk['id'] === $editId) { $editPkg = $pk; break; }
                }
            }
          ?>
          <div class="page-head">
            <div>
              <h1>Paket Harga</h1>
              <p>Harga di halaman utama dan perhitungan pesanan mengikuti data di sini secara otomatis.</p>
            </div>
          </div>

          <div class="card">
            <div class="card-head">
              <h2><?= $editPkg ? 'Ubah paket' : 'Tambah paket baru' ?></h2>
              <?php if ($editPkg): ?><a class="btn btn-outline btn-sm" href="index.php?tab=packages">Batal ubah</a><?php endif; ?>
            </div>
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="package_save">
              <input type="hidden" name="id" value="<?= (int)($editPkg['id'] ?? 0) ?>">
              <div class="form-grid">
                <div class="field">
                  <label for="pkg_name">Nama paket</label>
                  <input id="pkg_name" name="name" type="text" required maxlength="120" value="<?= e($editPkg['name'] ?? '') ?>">
                </div>
                <div class="field">
                  <label for="pkg_type">Jenis layanan</label>
                  <select id="pkg_type" name="service_type">
                    <option value="foto"<?= ($editPkg['service_type'] ?? 'foto') === 'foto' ? ' selected' : '' ?>>Sesi foto</option>
                    <option value="edit"<?= ($editPkg['service_type'] ?? '') === 'edit' ? ' selected' : '' ?>>Edit foto</option>
                  </select>
                </div>
                <div class="field">
                  <label for="pkg_service">Terkait layanan (opsional)</label>
                  <select id="pkg_service" name="service_id">
                    <option value="0">Tanpa kategori spesifik</option>
                    <?php foreach ($allServices as $sv): ?>
                      <option value="<?= (int)$sv['id'] ?>"<?= (int)($editPkg['service_id'] ?? 0) === (int)$sv['id'] ? ' selected' : '' ?>><?= e($sv['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="field">
                  <label for="pkg_price">Harga (Rupiah, angka saja)</label>
                  <input id="pkg_price" name="price" type="number" min="0" required value="<?= (int)($editPkg['price'] ?? 0) ?>">
                </div>
                <div class="field">
                  <label for="pkg_label">Label harga</label>
                  <input id="pkg_label" name="price_label" type="text" placeholder="Contoh: Per sesi / Per 10 foto / Mulai dari" value="<?= e($editPkg['price_label'] ?? 'Mulai dari') ?>">
                </div>
                <div class="field">
                  <label for="pkg_turn">Estimasi pengerjaan</label>
                  <input id="pkg_turn" name="turnaround" type="text" value="<?= e($editPkg['turnaround'] ?? '3 hari kerja') ?>">
                </div>
                <div class="field">
                  <label for="pkg_rev">Batas revisi</label>
                  <input id="pkg_rev" name="revisions" type="text" value="<?= e($editPkg['revisions'] ?? '2 kali revisi') ?>">
                </div>
                <div class="field">
                  <label for="pkg_sort">Urutan tampil</label>
                  <input id="pkg_sort" name="sort_order" type="number" value="<?= (int)($editPkg['sort_order'] ?? 10) ?>">
                </div>
                <div class="field span-2">
                  <label for="pkg_feat">Fitur yang didapat (satu baris per poin)</label>
                  <textarea id="pkg_feat" name="features" rows="4" placeholder="Durasi pemotretan 60 menit&#10;20 foto pilihan diedit rapi"><?= e($editPkg['features'] ?? '') ?></textarea>
                </div>
                <div class="field span-2" style="flex-direction:row;gap:20px;flex-wrap:wrap;">
                  <label class="check-line">
                    <input type="checkbox" name="is_featured" value="1"<?= (int)($editPkg['is_featured'] ?? 0) === 1 ? ' checked' : '' ?>>
                    <span>Tandai sebagai paket unggulan</span>
                  </label>
                  <label class="check-line">
                    <input type="checkbox" name="is_active" value="1"<?= (int)($editPkg['is_active'] ?? 1) === 1 ? ' checked' : '' ?>>
                    <span>Aktif ditampilkan</span>
                  </label>
                </div>
              </div>
              <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editPkg ? 'Simpan perubahan' : 'Tambah paket' ?></button>
              </div>
            </form>
          </div>

          <div class="card">
            <div class="table-wrap">
              <table>
                <thead>
                  <tr><th>Paket</th><th>Jenis</th><th>Harga</th><th>Estimasi</th><th>Status</th><th>Aksi</th></tr>
                </thead>
                <tbody>
                  <?php foreach ($allPackages as $pk): ?>
                    <tr>
                      <td>
                        <strong><?= e($pk['name']) ?></strong><?= (int)$pk['is_featured'] === 1 ? ' <span class="muted">(Unggulan)</span>' : '' ?>
                        <div class="muted"><?= e($serviceMap[(int)($pk['service_id'] ?? 0)] ?? 'Umum') ?></div>
                      </td>
                      <td><?= $pk['service_type'] === 'edit' ? 'Edit foto' : 'Sesi foto' ?></td>
                      <td class="num"><strong><?= e(format_rupiah((int)$pk['price'])) ?></strong><div class="muted"><?= e($pk['price_label']) ?></div></td>
                      <td class="muted"><?= e($pk['turnaround']) ?> | <?= e($pk['revisions']) ?></td>
                      <td><span class="status-badge <?= (int)$pk['is_active'] === 1 ? 'status-selesai' : 'status-off' ?>"><?= (int)$pk['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
                      <td>
                        <div class="row-actions">
                          <a class="btn btn-outline btn-sm" href="index.php?tab=packages&edit=<?= (int)$pk['id'] ?>">Edit</a>
                          <form method="post" data-confirm="Hapus paket <?= e($pk['name']) ?>?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="package_delete">
                            <input type="hidden" name="id" value="<?= (int)$pk['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                          </form>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>

        <?php elseif ($tab === 'portfolio'): ?>
          <?php
            $allPortfolio = $pdo->query('SELECT * FROM portfolio_items ORDER BY sort_order ASC, id ASC')->fetchAll();
            $editId = (int)($_GET['edit'] ?? 0);
            $editPort = null;
            if ($editId > 0) {
                foreach ($allPortfolio as $pi) {
                    if ((int)$pi['id'] === $editId) { $editPort = $pi; break; }
                }
            }
          ?>
          <div class="page-head">
            <div>
              <h1>Portofolio</h1>
              <p>Unggah file JPG, PNG, atau WebP (maks. 4 MB) langsung ke hosting InfinityFree, atau tempel URL gambar eksternal.</p>
            </div>
          </div>

          <div class="card">
            <div class="card-head">
              <h2><?= $editPort ? 'Ubah karya portofolio' : 'Tambah karya baru' ?></h2>
              <?php if ($editPort): ?><a class="btn btn-outline btn-sm" href="index.php?tab=portfolio">Batal ubah</a><?php endif; ?>
            </div>
            <form method="post" enctype="multipart/form-data">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="portfolio_save">
              <input type="hidden" name="id" value="<?= (int)($editPort['id'] ?? 0) ?>">
              <div class="form-grid">
                <div class="field">
                  <label for="pt_title">Judul karya</label>
                  <input id="pt_title" name="title" type="text" required maxlength="120" value="<?= e($editPort['title'] ?? '') ?>">
                </div>
                <div class="field">
                  <label for="pt_type">Jenis karya</label>
                  <select id="pt_type" name="item_type">
                    <option value="foto"<?= ($editPort['item_type'] ?? 'foto') === 'foto' ? ' selected' : '' ?>>Sesi foto</option>
                    <option value="edit"<?= ($editPort['item_type'] ?? '') === 'edit' ? ' selected' : '' ?>>Edit foto</option>
                  </select>
                </div>
                <div class="field">
                  <label for="pt_cat">Label singkat kategori</label>
                  <input id="pt_cat" name="category_label" type="text" maxlength="60" placeholder="Contoh: Potret / Produk / Retouching" value="<?= e($editPort['category_label'] ?? '') ?>">
                </div>
                <div class="field">
                  <label for="pt_service">Terkait layanan (opsional)</label>
                  <select id="pt_service" name="service_id">
                    <option value="0">Tanpa kategori spesifik</option>
                    <?php foreach ($allServices as $sv): ?>
                      <option value="<?= (int)$sv['id'] ?>"<?= (int)($editPort['service_id'] ?? 0) === (int)$sv['id'] ? ' selected' : '' ?>><?= e($sv['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="field span-2">
                  <label for="pt_cap">Keterangan singkat</label>
                  <input id="pt_cap" name="caption" type="text" maxlength="255" value="<?= e($editPort['caption'] ?? '') ?>">
                </div>

                <div class="field">
                  <label for="pt_img_file">Upload foto utama / hasil sesudah edit</label>
                  <input id="pt_img_file" name="image_file" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-preview="prevMainImg">
                  <small>Atau isi URL/path di bawah:</small>
                  <input name="image_url_text" type="text" placeholder="https://... atau assets/uploads/..." value="<?= e($editPort['image_url'] ?? '') ?>">
                  <img id="prevMainImg" class="preview-img" src="<?= e(asset_src($editPort['image_url'] ?? '', '../')) ?>" alt="Pratinjau foto utama"<?= empty($editPort['image_url']) ? ' hidden' : '' ?>>
                </div>

                <div class="field">
                  <label for="pt_bef_file">Upload foto sebelum edit (opsional, untuk slider)</label>
                  <input id="pt_bef_file" name="before_file" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-preview="prevBeforeImg">
                  <small>Atau isi URL/path foto sebelum edit:</small>
                  <input name="before_url_text" type="text" placeholder="Kosongkan jika bukan perbandingan sebelum/sesudah" value="<?= e($editPort['before_image_url'] ?? '') ?>">
                  <img id="prevBeforeImg" class="preview-img" src="<?= e(asset_src($editPort['before_image_url'] ?? '', '../')) ?>" alt="Pratinjau foto sebelum edit"<?= empty($editPort['before_image_url']) ? ' hidden' : '' ?>>
                  <?php if (!empty($editPort['before_image_url'])): ?>
                    <label class="check-line"><input type="checkbox" name="clear_before" value="1"><span>Hapus foto sebelum edit</span></label>
                  <?php endif; ?>
                </div>

                <div class="field">
                  <label for="pt_sort">Urutan tampil</label>
                  <input id="pt_sort" name="sort_order" type="number" value="<?= (int)($editPort['sort_order'] ?? 10) ?>">
                </div>
                <div class="field" style="justify-content:flex-end;">
                  <label class="check-line"><input type="checkbox" name="is_active" value="1"<?= (int)($editPort['is_active'] ?? 1) === 1 ? ' checked' : '' ?>><span>Tampilkan di website</span></label>
                  <label class="check-line"><input type="checkbox" name="is_featured" value="1"<?= (int)($editPort['is_featured'] ?? 0) === 1 ? ' checked' : '' ?>><span>Tandai unggulan</span></label>
                </div>
              </div>
              <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editPort ? 'Simpan perubahan' : 'Simpan karya' ?></button>
              </div>
            </form>
          </div>

          <div class="card">
            <div class="table-wrap">
              <table>
                <thead>
                  <tr><th>Foto</th><th>Judul</th><th>Jenis</th><th>Slider</th><th>Status</th><th>Aksi</th></tr>
                </thead>
                <tbody>
                  <?php foreach ($allPortfolio as $pi): ?>
                    <tr>
                      <td><img class="preview-thumb" src="<?= e(asset_src((string)$pi['image_url'], '../')) ?>" alt=""></td>
                      <td>
                        <strong><?= e($pi['title']) ?></strong>
                        <div class="muted"><?= e($pi['category_label']) ?></div>
                      </td>
                      <td><?= $pi['item_type'] === 'edit' ? 'Edit foto' : 'Sesi foto' ?></td>
                      <td><?= !empty($pi['before_image_url']) ? 'Sebelum/Sesudah' : '-' ?></td>
                      <td><span class="status-badge <?= (int)$pi['is_active'] === 1 ? 'status-selesai' : 'status-off' ?>"><?= (int)$pi['is_active'] === 1 ? 'Aktif' : 'Sembunyi' ?></span></td>
                      <td>
                        <div class="row-actions">
                          <a class="btn btn-outline btn-sm" href="index.php?tab=portfolio&edit=<?= (int)$pi['id'] ?>">Edit</a>
                          <form method="post" data-confirm="Hapus karya <?= e($pi['title']) ?>?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="portfolio_delete">
                            <input type="hidden" name="id" value="<?= (int)$pi['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                          </form>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>

        <?php elseif ($tab === 'testimonials'): ?>
          <?php
            $allTests = $pdo->query('SELECT * FROM testimonials ORDER BY sort_order ASC, id ASC')->fetchAll();
            $editId = (int)($_GET['edit'] ?? 0);
            $editTest = null;
            if ($editId > 0) {
                foreach ($allTests as $tt) {
                    if ((int)$tt['id'] === $editId) { $editTest = $tt; break; }
                }
            }
          ?>
          <div class="page-head">
            <div>
              <h1>Testimoni</h1>
              <p>Ulasan klien yang ditampilkan pada halaman utama.</p>
            </div>
          </div>

          <div class="card">
            <div class="card-head">
              <h2><?= $editTest ? 'Ubah testimoni' : 'Tambah testimoni baru' ?></h2>
              <?php if ($editTest): ?><a class="btn btn-outline btn-sm" href="index.php?tab=testimonials">Batal ubah</a><?php endif; ?>
            </div>
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="testimonial_save">
              <input type="hidden" name="id" value="<?= (int)($editTest['id'] ?? 0) ?>">
              <div class="form-grid-3">
                <div class="field">
                  <label for="t_name">Nama klien</label>
                  <input id="t_name" name="client_name" type="text" required maxlength="100" value="<?= e($editTest['client_name'] ?? '') ?>">
                </div>
                <div class="field">
                  <label for="t_proj">Jenis proyek</label>
                  <input id="t_proj" name="project_label" type="text" maxlength="100" placeholder="Contoh: Sesi Potret Wisuda" value="<?= e($editTest['project_label'] ?? '') ?>">
                </div>
                <div class="field">
                  <label for="t_rate">Rating (1 sampai 5)</label>
                  <select id="t_rate" name="rating">
                    <?php for ($r = 5; $r >= 1; $r--): ?>
                      <option value="<?= $r ?>"<?= (int)($editTest['rating'] ?? 5) === $r ? ' selected' : '' ?>><?= $r ?> bintang</option>
                    <?php endfor; ?>
                  </select>
                </div>
                <div class="field span-2" style="grid-column:1 / -1;">
                  <label for="t_quote">Ulasan klien</label>
                  <textarea id="t_quote" name="quote" rows="3" required><?= e($editTest['quote'] ?? '') ?></textarea>
                </div>
                <div class="field">
                  <label for="t_sort">Urutan tampil</label>
                  <input id="t_sort" name="sort_order" type="number" value="<?= (int)($editTest['sort_order'] ?? 10) ?>">
                </div>
                <div class="field" style="justify-content:flex-end;">
                  <label class="check-line"><input type="checkbox" name="is_active" value="1"<?= (int)($editTest['is_active'] ?? 1) === 1 ? ' checked' : '' ?>><span>Tampilkan di website</span></label>
                </div>
              </div>
              <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editTest ? 'Simpan perubahan' : 'Tambah testimoni' ?></button>
              </div>
            </form>
          </div>

          <div class="card">
            <div class="table-wrap">
              <table>
                <thead>
                  <tr><th>Klien</th><th>Ulasan</th><th>Rating</th><th>Status</th><th>Aksi</th></tr>
                </thead>
                <tbody>
                  <?php foreach ($allTests as $tt): ?>
                    <tr>
                      <td><strong><?= e($tt['client_name']) ?></strong><div class="muted"><?= e($tt['project_label']) ?></div></td>
                      <td style="max-width:400px;"><?= e($tt['quote']) ?></td>
                      <td class="num"><?= (int)$tt['rating'] ?>/5</td>
                      <td><span class="status-badge <?= (int)$tt['is_active'] === 1 ? 'status-selesai' : 'status-off' ?>"><?= (int)$tt['is_active'] === 1 ? 'Aktif' : 'Sembunyi' ?></span></td>
                      <td>
                        <div class="row-actions">
                          <a class="btn btn-outline btn-sm" href="index.php?tab=testimonials&edit=<?= (int)$tt['id'] ?>">Edit</a>
                          <form method="post" data-confirm="Hapus testimoni dari <?= e($tt['client_name']) ?>?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="testimonial_delete">
                            <input type="hidden" name="id" value="<?= (int)$tt['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                          </form>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>

        <?php elseif ($tab === 'settings'): ?>
          <div class="page-head">
            <div>
              <h1>Pengaturan Studio</h1>
              <p>Seluruh identitas, nomor WhatsApp, kota layanan, jam operasional, dan konten utama diatur dari halaman ini.</p>
            </div>
          </div>

          <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="settings_save">

            <div class="card">
              <div class="card-head"><h2>Identitas & Kontak WhatsApp</h2></div>
              <div class="form-grid">
                <div class="field">
                  <label for="s_brand">Nama brand</label>
                  <input id="s_brand" name="brand_name" type="text" required value="<?= e($settings['brand_name']) ?>">
                </div>
                <div class="field">
                  <label for="s_tagline">Tagline singkat</label>
                  <input id="s_tagline" name="brand_tagline" type="text" value="<?= e($settings['brand_tagline']) ?>">
                </div>
                <div class="field">
                  <label for="s_wa">Nomor WhatsApp admin</label>
                  <input id="s_wa" name="whatsapp_number" type="tel" placeholder="Contoh: 081234567890 atau 6281234567890" value="<?= e($settings['whatsapp_number']) ?>">
                  <small>Otomatis dikonversi ke format internasional 62... saat disimpan.</small>
                </div>
                <div class="field">
                  <label for="s_theme">Tema default pengunjung baru</label>
                  <select id="s_theme" name="default_theme">
                    <option value="dark"<?= $settings['default_theme'] === 'dark' ? ' selected' : '' ?>>Dark (Obsidian & Champagne)</option>
                    <option value="light"<?= $settings['default_theme'] === 'light' ? ' selected' : '' ?>>Light (Alabaster & Bronze)</option>
                  </select>
                </div>
                <div class="field span-2">
                  <label for="s_greet">Kalimat pembuka pesan WhatsApp</label>
                  <input id="s_greet" name="whatsapp_greeting" type="text" value="<?= e($settings['whatsapp_greeting']) ?>">
                </div>
                <div class="field">
                  <label for="s_loc">Area / kota layanan</label>
                  <input id="s_loc" name="location" type="text" value="<?= e($settings['location']) ?>">
                </div>
                <div class="field">
                  <label for="s_hours">Jam operasional</label>
                  <input id="s_hours" name="open_hours" type="text" value="<?= e($settings['open_hours']) ?>">
                </div>
                <div class="field">
                  <label for="s_email">Email studio</label>
                  <input id="s_email" name="email" type="email" value="<?= e($settings['email']) ?>">
                </div>
                <div class="field">
                  <label for="s_igh">Username Instagram</label>
                  <input id="s_igh" name="instagram_handle" type="text" value="<?= e($settings['instagram_handle']) ?>">
                </div>
                <div class="field">
                  <label for="s_igu">Link Instagram lengkap</label>
                  <input id="s_igu" name="instagram_url" type="url" placeholder="https://instagram.com/..." value="<?= e($settings['instagram_url']) ?>">
                </div>
                <div class="field">
                  <label for="s_copy">Nama pemilik hak cipta footer</label>
                  <input id="s_copy" name="footer_copyright" type="text" value="<?= e($settings['footer_copyright']) ?>">
                </div>
              </div>
            </div>

            <div class="card">
              <div class="card-head"><h2>Konten Halaman Depan</h2></div>
              <div class="form-grid">
                <div class="field span-2">
                  <label for="s_ht">Judul utama hero</label>
                  <input id="s_ht" name="hero_title" type="text" value="<?= e($settings['hero_title']) ?>">
                </div>
                <div class="field span-2">
                  <label for="s_hs">Subjudul hero</label>
                  <textarea id="s_hs" name="hero_subtitle" rows="2"><?= e($settings['hero_subtitle']) ?></textarea>
                </div>
                <div class="field span-2">
                  <label for="s_himg">Foto latar hero (upload JPG/PNG/WebP maks. 4 MB)</label>
                  <input id="s_himg" name="hero_image_file" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-preview="prevHeroImg">
                  <small>Atau isi URL/path gambar hero:</small>
                  <input name="hero_image_text" type="text" value="<?= e($settings['hero_image']) ?>">
                  <img id="prevHeroImg" class="preview-img" src="<?= e(asset_src($settings['hero_image'], '../')) ?>" alt="Pratinjau hero">
                </div>
                <div class="field span-2">
                  <label for="s_at">Judul bagian Tentang Studio</label>
                  <input id="s_at" name="about_title" type="text" value="<?= e($settings['about_title']) ?>">
                </div>
                <div class="field span-2">
                  <label for="s_ax">Paragraf Tentang Studio</label>
                  <textarea id="s_ax" name="about_text" rows="4"><?= e($settings['about_text']) ?></textarea>
                </div>
                <div class="field span-2">
                  <label for="s_bn">Catatan alur booking</label>
                  <input id="s_bn" name="booking_note" type="text" value="<?= e($settings['booking_note']) ?>">
                </div>
              </div>
              <div class="form-actions">
                <button type="submit" class="btn btn-primary">Simpan semua pengaturan</button>
              </div>
            </div>
          </form>

        <?php elseif ($tab === 'account'): ?>
          <div class="page-head">
            <div>
              <h1>Akun Admin & Backup</h1>
              <p>Ubah username, password login, atau unduh salinan data website.</p>
            </div>
            <a class="btn btn-outline" href="index.php?export=backup_json">
              <?= svg_icon('download', 'icon') ?>
              <span>Unduh Backup JSON</span>
            </a>
          </div>

          <div class="card">
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="account_save">
              <div class="form-grid">
                <div class="field">
                  <label for="ac_name">Nama tampilan</label>
                  <input id="ac_name" name="display_name" type="text" required maxlength="80" value="<?= e($admin['display_name']) ?>">
                </div>
                <div class="field">
                  <label for="ac_user">Username login</label>
                  <input id="ac_user" name="username" type="text" required minlength="3" maxlength="60" value="<?= e($admin['username']) ?>">
                </div>
                <div class="field span-2">
                  <label for="ac_cur">Password saat ini (wajib diisi untuk menyimpan perubahan)</label>
                  <input id="ac_cur" name="current_password" type="password" required autocomplete="current-password">
                </div>
                <div class="field">
                  <label for="ac_new">Password baru (kosongkan jika tidak diganti)</label>
                  <input id="ac_new" name="new_password" type="password" minlength="8" autocomplete="new-password">
                </div>
                <div class="field">
                  <label for="ac_conf">Ulangi password baru</label>
                  <input id="ac_conf" name="confirm_password" type="password" minlength="8" autocomplete="new-password">
                </div>
              </div>
              <div class="form-actions">
                <button type="submit" class="btn btn-primary">Simpan perubahan akun</button>
              </div>
            </form>
          </div>
        <?php endif; ?>
      </main>
    </div>
  </div>
  <script src="../assets/js/admin.js" defer></script>
</body>
</html>
