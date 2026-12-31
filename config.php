<?php
declare(strict_types=1);

/**
 * Secuil Frame - Konfigurasi Utama & Helper
 * Hosting target: InfinityFree (Apache + PHP 8.x + MySQL) dan localhost (XAMPP / Laragon)
 */

// Ubah ke true hanya saat melacak error di localhost. Wajib false di InfinityFree!
define('APP_DEBUG', false);

ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(APP_DEBUG ? E_ALL : (E_ALL & ~E_DEPRECATED & ~E_STRICT));

date_default_timezone_set('Asia/Jakarta');

/**
 * =====================================================================
 * KREDENSIAL DATABASE INFINITYFREE
 * Ambil dari Client Area InfinityFree -> Hosting Account -> MySQL Details
 * Jangan gunakan localhost atau 127.0.0.1 di InfinityFree!
 * =====================================================================
 */
$dbHost = 'GANTI_MYSQL_HOSTNAME';      // contoh: sql123.infinityfree.com
$dbPort = '3306';
$dbName = 'GANTI_NAMA_DATABASE';       // contoh: if0_12345678_secuilframe
$dbUser = 'GANTI_MYSQL_USERNAME';      // contoh: if0_12345678
$dbPass = 'GANTI_PASSWORD_HOSTING';    // password akun hosting / vPanel

// Maksimal ukuran upload gambar (InfinityFree membatasi ukuran file per upload)
define('MAX_UPLOAD_BYTES', 4 * 1024 * 1024); // 4 MB
define('UPLOAD_DIR', __DIR__ . '/assets/uploads');
define('UPLOAD_URL_PREFIX', 'assets/uploads/');

function is_https(): bool {
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    return false;
}

if (session_status() === PHP_SESSION_NONE) {
    session_name('SECUILFRAME_SESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Security headers tambahan (cadangan bila mod_headers tidak aktif)
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

function render_setup_error(string $title, string $message): never {
    http_response_code(503);
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $safeMsg   = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    echo "<!doctype html><html lang='id'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>{$safeTitle}</title>";
    echo "<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0c0b0a;color:#f5f1ea;font-family:system-ui,-apple-system,sans-serif;padding:24px;}";
    echo ".card{max-width:520px;width:100%;background:#1a1714;border:1px solid rgba(244,238,228,0.14);border-radius:14px;padding:32px;}";
    echo "h1{margin:0 0 12px;font-size:20px;color:#d6b27e;}p{margin:0;line-height:1.65;color:#d1c9bd;font-size:15px;}code{background:#0c0b0a;padding:2px 6px;border-radius:4px;font-size:13px;}</style></head>";
    echo "<body><main class='card'><h1>{$safeTitle}</h1><p>{$safeMsg}</p></main></body></html>";
    exit;
}

if ($dbHost === 'GANTI_MYSQL_HOSTNAME' || $dbName === 'GANTI_NAMA_DATABASE') {
    if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => 'Kredensial database di config.php belum diisi.']);
        exit;
    }
    render_setup_error(
        'Konfigurasi Database Belum Lengkap',
        'Buka file config.php di folder htdocs melalui File Manager InfinityFree, lalu isi $dbHost, $dbName, $dbUser, dan $dbPass sesuai detail MySQL Databases Anda. Setelah itu impor database.sql melalui phpMyAdmin.'
    );
}

try {
    $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    error_log('[SecuilFrame DB] ' . $e->getMessage());
    if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => 'Koneksi database sementara tidak tersedia.']);
        exit;
    }
    $detail = APP_DEBUG
        ? 'Error: ' . $e->getMessage()
        : 'Periksa kembali kredensial MySQL di config.php dan pastikan file database.sql sudah diimpor di phpMyAdmin.';
    render_setup_error('Koneksi Database Gagal', $detail);
}

/**
 * Escaping HTML aman terhadap XSS.
 */
function e(mixed $val): string {
    return htmlspecialchars((string)($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Validasi URL aman untuk href / src (mencegah skema javascript: atau data: berbahaya).
 */
function safe_url(?string $url, string $fallback = ''): string {
    $url = trim((string)$url);
    if ($url === '') {
        return $fallback;
    }
    if (preg_match('#^https?://#i', $url)) {
        return $url;
    }
    if (preg_match('#^assets/[a-zA-Z0-9/_.-]+$#', $url) && !str_contains($url, '..')) {
        return $url;
    }
    return $fallback;
}

/**
 * Prefix path untuk file statis ketika dipanggil dari dalam /admin/.
 */
function asset_src(?string $path, string $prefix = ''): string {
    $safe = safe_url($path);
    if ($safe === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $safe)) {
        return $safe;
    }
    return $prefix . ltrim($safe, '/');
}

/**
 * CSRF protection.
 */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $submitted = null): bool {
    $token = $submitted ?? ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function require_csrf_post(): void {
    if (!verify_csrf()) {
        http_response_code(403);
        exit('Sesi keamanan (CSRF) tidak valid. Muat ulang halaman lalu coba kembali.');
    }
}

/**
 * Autentikasi Admin.
 */
function current_admin(PDO $pdo): ?array {
    $adminId = (int)($_SESSION['admin_id'] ?? 0);
    if ($adminId <= 0) {
        return null;
    }
    static $cached = null;
    if ($cached !== null) {
        return $cached ?: null;
    }
    $st = $pdo->prepare('SELECT id, username, display_name FROM admins WHERE id = ? LIMIT 1');
    $st->execute([$adminId]);
    $row = $st->fetch();
    if (!$row) {
        unset($_SESSION['admin_id']);
        $cached = false;
        return null;
    }
    $cached = $row;
    return $row;
}

function require_admin(PDO $pdo): array {
    $admin = current_admin($pdo);
    if (!$admin) {
        header('Location: login.php');
        exit;
    }
    return $admin;
}

function client_ip(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return substr((string)$ip, 0, 45);
}

/**
 * Rate limit login menggunakan tabel login_attempts (maks. 5 gagal per 15 menit).
 */
function is_login_blocked(PDO $pdo, string $ip, string $username): bool {
    $st = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE (ip_address = ? OR username = ?)
           AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
    );
    $st->execute([$ip, $username]);
    return (int)$st->fetchColumn() >= 5;
}

function record_failed_login(PDO $pdo, string $ip, string $username): void {
    $st = $pdo->prepare('INSERT INTO login_attempts (ip_address, username) VALUES (?, ?)');
    $st->execute([$ip, substr($username, 0, 60)]);
}

function clear_login_attempts(PDO $pdo, string $ip, string $username): void {
    $st = $pdo->prepare('DELETE FROM login_attempts WHERE ip_address = ? OR username = ?');
    $st->execute([$ip, $username]);
    // Bersihkan percobaan lama > 24 jam agar tabel tetap ramping
    $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
}

/**
 * Pengaturan bisnis dinamis dari database.
 */
function default_settings(): array {
    return [
        'brand_name'        => 'Secuil Frame',
        'brand_tagline'     => 'Jasa foto dan penyuntingan foto',
        'default_theme'     => 'dark',
        'whatsapp_number'   => '',
        'whatsapp_greeting' => 'Halo Secuil Frame, saya ingin memesan layanan berikut:',
        'email'             => 'halo@secuilframe.id',
        'location'          => 'Tegal, Jawa Tengah',
        'open_hours'        => 'Senin - Minggu, 09.00 - 21.00 WIB',
        'instagram_handle'  => '@secuilframe',
        'instagram_url'     => '',
        'hero_title'        => 'Bingkai momen nyata, rapi hingga piksel terakhir.',
        'hero_subtitle'     => 'Jasa fotografi dan penyuntingan foto untuk potret, acara, produk, hingga retouching berstandar studio. Pesan langsung melalui WhatsApp.',
        'hero_image'        => 'assets/img/hero-default.svg',
        'about_title'       => 'Pendekatan studio yang tenang dan terukur',
        'about_text'        => 'Secuil Frame menangani dua tahap penting sekaligus: memotret momen dengan pencahayaan yang jujur dan menyempurnakan warna, detail, serta komposisi saat penyuntingan. Seluruh komunikasi hingga pengiriman file berlangsung rapi dalam satu alur.',
        'booking_note'      => 'Jadwal pemotretan dan antrean edit dikunci setelah konfirmasi ketersediaan lewat WhatsApp.',
        'footer_copyright'  => 'Secuil Frame',
    ];
}

function get_settings(PDO $pdo): array {
    $settings = default_settings();
    try {
        $rows = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        foreach ($rows as $row) {
            $k = (string)$row['setting_key'];
            if (array_key_exists($k, $settings)) {
                $settings[$k] = (string)$row['setting_value'];
            }
        }
    } catch (PDOException $e) {
        error_log('[SecuilFrame settings] ' . $e->getMessage());
    }
    return $settings;
}

function save_setting(PDO $pdo, string $key, string $value): void {
    $st = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $st->execute([$key, $value]);
}

/**
 * Normalisasi nomor WhatsApp ke format angka internasional Indonesia (62...).
 */
function normalize_whatsapp(string $phone): string {
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '0')) {
        return '62' . substr($digits, 1);
    }
    if (str_starts_with($digits, '8')) {
        return '62' . $digits;
    }
    return $digits;
}

function build_whatsapp_url(string $phone, string $message): string {
    $normalized = normalize_whatsapp($phone);
    if ($normalized === '') {
        return '';
    }
    return 'https://wa.me/' . $normalized . '?text=' . rawurlencode($message);
}

function format_rupiah(int $amount): string {
    return 'Rp' . number_format(max(0, $amount), 0, ',', '.');
}

function format_tanggal_id(?string $dateStr): string {
    if (!$dateStr) {
        return '-';
    }
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return $dateStr;
    }
    $months = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'
    ];
    return date('d', $ts) . ' ' . $months[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

function order_status_labels(): array {
    return [
        'baru'         => 'Menunggu konfirmasi',
        'dikonfirmasi' => 'Terkonfirmasi',
        'diproses'     => 'Sedang dikerjakan',
        'selesai'      => 'Selesai',
        'batal'        => 'Dibatalkan',
    ];
}

function mask_name(string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    if (empty($parts)) {
        return 'Klien';
    }
    $first = $parts[0];
    if (count($parts) === 1) {
        return $first;
    }
    return $first . ' ' . mb_strtoupper(mb_substr($parts[1], 0, 1)) . '.';
}

/**
 * Generator kode pesanan unik SF-YYMMDD-XXXX.
 */
function generate_order_code(PDO $pdo): string {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $datePart = date('ymd');
    for ($try = 0; $try < 10; $try++) {
        $rand = '';
        $bytes = random_bytes(4);
        for ($i = 0; $i < 4; $i++) {
            $rand .= $alphabet[ord($bytes[$i]) % strlen($alphabet)];
        }
        $code = "SF-{$datePart}-{$rand}";
        $st = $pdo->prepare('SELECT 1 FROM orders WHERE order_code = ? LIMIT 1');
        $st->execute([$code]);
        if (!$st->fetchColumn()) {
            return $code;
        }
    }
    return 'SF-' . $datePart . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
}

/**
 * Helper JSON response.
 */
function json_out(array $payload, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Flash message PRG untuk Admin Panel.
 */
function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array {
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

/**
 * Hapus file upload lokal secara aman (hanya di dalam assets/uploads/).
 */
function delete_local_upload(string $path): void {
    $path = trim($path);
    if (!str_starts_with($path, UPLOAD_URL_PREFIX)) {
        return;
    }
    $baseReal = realpath(UPLOAD_DIR);
    $fullReal = realpath(__DIR__ . '/' . $path);
    if ($baseReal && $fullReal && str_starts_with($fullReal, $baseReal . DIRECTORY_SEPARATOR) && is_file($fullReal)) {
        @unlink($fullReal);
    }
}

/**
 * Upload gambar aman ke assets/uploads/ (hanya JPG, PNG, WebP).
 * SVG sengaja dilarang pada upload untuk mencegah risiko XSS tersimpan.
 */
function handle_image_upload(array $file, string $oldPath = ''): array {
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'uploaded' => false, 'path' => $oldPath, 'error' => ''];
    }
    if ($err !== UPLOAD_ERR_OK) {
        $map = [
            UPLOAD_ERR_INI_SIZE   => 'Ukuran file melebihi batas server hosting.',
            UPLOAD_ERR_FORM_SIZE  => 'Ukuran file melebihi batas formulir.',
            UPLOAD_ERR_PARTIAL    => 'File hanya terunggah sebagian. Silakan coba lagi.',
            UPLOAD_ERR_CANT_WRITE => 'Folder assets/uploads gagal ditulisi.',
        ];
        return ['ok' => false, 'uploaded' => false, 'path' => $oldPath, 'error' => $map[$err] ?? 'Gagal mengunggah gambar.'];
    }

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'uploaded' => false, 'path' => $oldPath, 'error' => 'Ukuran gambar maksimal 4 MB.'];
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'uploaded' => false, 'path' => $oldPath, 'error' => 'Sumber file tidak valid.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string)$finfo->file($tmp);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'uploaded' => false, 'path' => $oldPath, 'error' => 'Format gambar wajib JPG, PNG, atau WebP.'];
    }

    $imgInfo = @getimagesize($tmp);
    if ($imgInfo === false || $imgInfo[0] <= 0 || $imgInfo[1] <= 0) {
        return ['ok' => false, 'uploaded' => false, 'path' => $oldPath, 'error' => 'File tidak terbaca sebagai gambar yang valid.'];
    }

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
        return ['ok' => false, 'uploaded' => false, 'path' => $oldPath, 'error' => 'Folder assets/uploads tidak dapat dibuat.'];
    }

    $filename = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    $dest     = UPLOAD_DIR . '/' . $filename;

    if (!move_uploaded_file($tmp, $dest)) {
        return ['ok' => false, 'uploaded' => false, 'path' => $oldPath, 'error' => 'Gagal menyimpan file ke server.'];
    }

    if ($oldPath !== '' && $oldPath !== UPLOAD_URL_PREFIX . $filename) {
        delete_local_upload($oldPath);
    }

    return ['ok' => true, 'uploaded' => true, 'path' => UPLOAD_URL_PREFIX . $filename, 'error' => ''];
}

/**
 * Koleksi ikon SVG garis tunggal seragam (1.75px stroke).
 */
function svg_icon(string $name, string $class = 'icon'): string {
    $paths = [
        'camera'    => '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/>',
        'portrait'  => '<circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/><rect x="3" y="3" width="18" height="18" rx="3" opacity=".35"/>',
        'ring'      => '<circle cx="9" cy="14" r="5"/><circle cx="15" cy="14" r="5"/><path d="M12 6l1.5-2h-3z"/>',
        'box'       => '<path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
        'sparkles'  => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z"/>',
        'sliders'   => '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
        'layers'    => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
        'wand'      => '<path d="M15 4V2"/><path d="M15 16v-2"/><path d="M8 9h2"/><path d="M20 9h2"/><path d="M17.8 11.8 19 13"/><path d="M15 9h0"/><path d="M17.8 6.2 19 5"/><path d="M3 21l9-9"/><path d="M12.2 6.2 11 5"/>',
        'sun'       => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
        'moon'      => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'menu'      => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'close'     => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        'arrow'     => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'check'     => '<polyline points="20 6 9 17 4 12"/>',
        'star'      => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
        'whatsapp'  => '<path d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/><path d="M9 10a.5.5 0 0 0 1 0V9a.5.5 0 0 0-1 0v1a5 5 0 0 0 5 5h1a.5.5 0 0 0 0-1h-1a.5.5 0 0 0 0 1"/>',
        'mail'      => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'map'       => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'clock'     => '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 15"/>',
        'instagram' => '<rect width="18" height="18" x="3" y="3" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".75" fill="currentColor" stroke="none"/>',
        'dashboard' => '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
        'orders'    => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect width="6" height="4" x="9" y="3" rx="1"/><path d="M9 12h6"/><path d="M9 16h4"/>',
        'services'  => '<path d="M12 2 2 7l10 5 10-5-10-5z"/><path d="m2 17 10 5 10-5"/><path d="m2 12 10 5 10-5"/>',
        'packages'  => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
        'portfolio' => '<rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.09-3.09a2 2 0 0 0-2.82 0L6 21"/>',
        'reviews'   => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'settings'  => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'user'      => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'plus'      => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'edit'      => '<path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>',
        'trash'     => '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'download'  => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
        'search'    => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'copy'      => '<rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
        'external'  => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/>',
        'chevron-l' => '<polyline points="15 18 9 12 15 6"/>',
        'chevron-r' => '<polyline points="9 18 15 12 9 6"/>',
        'arrows-lr' => '<polyline points="8 7 3 12 8 17"/><polyline points="16 7 21 12 16 17"/>',
        'frame-logo'=> '<path d="M4 9V5a1 1 0 0 1 1-1h4"/><path d="M15 4h4a1 1 0 0 1 1 1v4"/><path d="M20 15v4a1 1 0 0 1-1 1h-4"/><path d="M9 20H5a1 1 0 0 1-1-1v-4"/><rect x="8.5" y="8.5" width="7" height="7" rx="1"/>',
    ];
    $body = $paths[$name] ?? $paths['camera'];
    $safeClass = e($class);
    return '<svg class="' . $safeClass . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

function csv_safe(mixed $val): string {
    $str = (string)($val ?? '');
    if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
        return "'" . $str;
    }
    return $str;
}
