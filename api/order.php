<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

$action = (string)($_GET['action'] ?? 'create');

if ($action === 'track') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        json_out(['ok' => false, 'message' => 'Metode permintaan tidak didukung.'], 405);
    }
    $code = strtoupper(trim((string)($_GET['code'] ?? '')));
    if (!preg_match('/^SF-[0-9]{6}-[A-Z0-9]{4,5}$/', $code)) {
        json_out(['ok' => false, 'message' => 'Format kode pesanan tidak valid. Contoh: SF-261231-A1B2.'], 400);
    }
    try {
        $st = $pdo->prepare(
            'SELECT order_code, client_name, service_type, package_name_snapshot, qty, total_price, preferred_date, status, admin_note, created_at, updated_at
             FROM orders WHERE order_code = ? LIMIT 1'
        );
        $st->execute([$code]);
        $row = $st->fetch();
        if (!$row) {
            json_out(['ok' => false, 'message' => 'Kode pesanan tidak ditemukan. Periksa kembali kode Anda.'], 404);
        }
        $labels = order_status_labels();
        $total  = (int)$row['total_price'];
        json_out([
            'ok' => true,
            'order' => [
                'order_code'     => $row['order_code'],
                'client_name'    => mask_name((string)$row['client_name']),
                'service_type'   => $row['service_type'] === 'edit' ? 'Edit foto' : 'Sesi foto',
                'package_name'   => $row['package_name_snapshot'],
                'qty'            => (int)$row['qty'],
                'total_label'    => $total > 0 ? format_rupiah($total) : 'Menunggu penawaran',
                'preferred_date' => $row['preferred_date'] ? format_tanggal_id((string)$row['preferred_date']) : 'Belum ditentukan',
                'status'         => $row['status'],
                'status_label'   => $labels[$row['status']] ?? $row['status'],
                'admin_note'     => (string)$row['admin_note'],
                'created_at'     => format_tanggal_id((string)$row['created_at']),
                'updated_at'     => format_tanggal_id((string)$row['updated_at']),
            ],
        ]);
    } catch (PDOException $e) {
        error_log('[SecuilFrame track] ' . $e->getMessage());
        json_out(['ok' => false, 'message' => 'Gagal memeriksa pesanan. Coba beberapa saat lagi.'], 500);
    }
}

if ($action === 'create') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_out(['ok' => false, 'message' => 'Metode permintaan tidak didukung.'], 405);
    }

    $raw  = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    $csrf = isset($data['csrf_token']) ? (string)$data['csrf_token'] : null;
    if (!verify_csrf($csrf)) {
        json_out(['ok' => false, 'message' => 'Sesi halaman kedaluwarsa. Muat ulang halaman lalu coba kembali.'], 403);
    }

    $clientName  = trim((string)($data['client_name'] ?? ''));
    $clientPhone = trim((string)($data['client_phone'] ?? ''));
    $serviceType = ($data['service_type'] ?? 'foto') === 'edit' ? 'edit' : 'foto';
    $packageId   = (int)($data['package_id'] ?? 0);
    $qty         = (int)($data['qty'] ?? 1);
    $prefDate    = trim((string)($data['preferred_date'] ?? ''));
    $notes       = trim((string)($data['notes'] ?? ''));

    if ($clientName === '' || mb_strlen($clientName) < 2 || mb_strlen($clientName) > 100) {
        json_out(['ok' => false, 'message' => 'Nama lengkap wajib diisi (2-100 karakter).'], 400);
    }

    $normPhone = normalize_whatsapp($clientPhone);
    if ($normPhone === '' || strlen($normPhone) < 9 || strlen($normPhone) > 16) {
        json_out(['ok' => false, 'message' => 'Nomor WhatsApp tidak valid. Masukkan angka aktif (contoh: 081234567890).'], 400);
    }

    if ($qty < 1 || $qty > 200) {
        json_out(['ok' => false, 'message' => 'Jumlah pesanan harus antara 1 sampai 200.'], 400);
    }

    $validDate = null;
    if ($prefDate !== '') {
        $dt = DateTime::createFromFormat('Y-m-d', $prefDate);
        if (!$dt || $dt->format('Y-m-d') !== $prefDate) {
            json_out(['ok' => false, 'message' => 'Format tanggal tidak valid.'], 400);
        }
        $validDate = $prefDate;
    }

    if (mb_strlen($notes) > 1000) {
        $notes = mb_substr($notes, 0, 1000);
    }

    try {
        // Ambil harga otoritatif langsung dari tabel packages (anti manipulasi client)
        $pkgSnapshot = $serviceType === 'edit' ? 'Konsultasi edit foto kustom' : 'Konsultasi sesi foto kustom';
        $quotedPrice = 0;
        $dbPackageId = null;

        if ($packageId > 0) {
            $stPkg = $pdo->prepare('SELECT id, name, service_type, price FROM packages WHERE id = ? AND is_active = 1 LIMIT 1');
            $stPkg->execute([$packageId]);
            $pkg = $stPkg->fetch();
            if (!$pkg) {
                json_out(['ok' => false, 'message' => 'Paket yang dipilih tidak tersedia. Silakan muat ulang halaman.'], 400);
            }
            $dbPackageId = (int)$pkg['id'];
            $serviceType = (string)$pkg['service_type'];
            $pkgSnapshot = (string)$pkg['name'];
            $quotedPrice = (int)$pkg['price'];
        }

        $totalPrice = $quotedPrice * $qty;
        $orderCode  = generate_order_code($pdo);

        $stIns = $pdo->prepare(
            'INSERT INTO orders (order_code, client_name, client_phone, package_id, service_type, package_name_snapshot, quoted_price, qty, total_price, preferred_date, notes, status, admin_note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stIns->execute([
            $orderCode,
            $clientName,
            $normPhone,
            $dbPackageId,
            $serviceType,
            $pkgSnapshot,
            $quotedPrice,
            $qty,
            $totalPrice,
            $validDate,
            $notes,
            'baru',
            '',
        ]);

        $settings = get_settings($pdo);
        $typeLabel = $serviceType === 'edit' ? 'Edit foto' : 'Sesi foto';
        $totalText = $totalPrice > 0 ? format_rupiah($totalPrice) : 'Menunggu penawaran';
        $greeting  = trim($settings['whatsapp_greeting']) !== ''
            ? $settings['whatsapp_greeting']
            : 'Halo Secuil Frame, saya ingin memesan layanan berikut:';

        $lines = [
            $greeting,
            '',
            'Kode Pesanan: ' . $orderCode,
            'Nama: ' . $clientName,
            'Nomor WA: ' . $clientPhone,
            'Jenis Layanan: ' . $typeLabel,
            'Paket: ' . $pkgSnapshot,
            'Jumlah: ' . $qty,
            'Estimasi Total: ' . $totalText,
        ];
        if ($validDate !== null) {
            $lines[] = 'Tanggal Rencana: ' . format_tanggal_id($validDate);
        }
        if ($notes !== '') {
            $lines[] = 'Catatan: ' . $notes;
        }

        $waUrl = build_whatsapp_url($settings['whatsapp_number'], implode("\n", $lines));

        json_out([
            'ok'            => true,
            'order_code'    => $orderCode,
            'package_name'  => $pkgSnapshot,
            'total_label'   => $totalText,
            'whatsapp_url'  => $waUrl,
            'wa_configured' => $waUrl !== '',
        ], 201);
    } catch (PDOException $e) {
        error_log('[SecuilFrame order create] ' . $e->getMessage());
        json_out(['ok' => false, 'message' => 'Pesanan belum dapat disimpan. Silakan coba lagi.'], 500);
    }
}

json_out(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 404);
