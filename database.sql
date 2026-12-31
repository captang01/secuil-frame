-- Skema Database Secuil Frame (MySQL / MariaDB InfinityFree & Localhost)
-- Pilih database Anda di phpMyAdmin terlebih dahulu, lalu impor file ini.

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  display_name VARCHAR(80) NOT NULL DEFAULT 'Administrator',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_address VARCHAR(45) NOT NULL,
  username VARCHAR(60) NOT NULL DEFAULT '',
  attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_attempt_ip_time (ip_address, attempted_at),
  INDEX idx_attempt_user_time (username, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(80) PRIMARY KEY,
  setting_value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  slug VARCHAR(100) NOT NULL UNIQUE,
  service_type ENUM('foto', 'edit') NOT NULL DEFAULT 'foto',
  short_desc VARCHAR(220) NOT NULL DEFAULT '',
  icon_key VARCHAR(40) NOT NULL DEFAULT 'camera',
  sort_order INT NOT NULL DEFAULT 10,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS packages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_id INT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL,
  service_type ENUM('foto', 'edit') NOT NULL DEFAULT 'foto',
  price INT UNSIGNED NOT NULL DEFAULT 0,
  price_label VARCHAR(60) NOT NULL DEFAULT 'Mulai dari',
  turnaround VARCHAR(80) NOT NULL DEFAULT '3-5 hari kerja',
  revisions VARCHAR(60) NOT NULL DEFAULT '2 kali revisi',
  features TEXT NOT NULL,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 10,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_packages_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portfolio_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_id INT UNSIGNED NULL,
  title VARCHAR(120) NOT NULL,
  item_type ENUM('foto', 'edit') NOT NULL DEFAULT 'foto',
  category_label VARCHAR(60) NOT NULL DEFAULT '',
  caption VARCHAR(255) NOT NULL DEFAULT '',
  image_url VARCHAR(255) NOT NULL,
  before_image_url VARCHAR(255) NULL,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 10,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_portfolio_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS testimonials (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_name VARCHAR(100) NOT NULL,
  project_label VARCHAR(100) NOT NULL DEFAULT '',
  rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
  quote TEXT NOT NULL,
  sort_order INT NOT NULL DEFAULT 10,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_code VARCHAR(32) NOT NULL UNIQUE,
  client_name VARCHAR(100) NOT NULL,
  client_phone VARCHAR(30) NOT NULL,
  package_id INT UNSIGNED NULL,
  service_type ENUM('foto', 'edit') NOT NULL DEFAULT 'foto',
  package_name_snapshot VARCHAR(120) NOT NULL,
  quoted_price INT UNSIGNED NOT NULL DEFAULT 0,
  qty SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  total_price INT UNSIGNED NOT NULL DEFAULT 0,
  preferred_date DATE NULL,
  notes TEXT NOT NULL,
  status ENUM('baru', 'dikonfirmasi', 'diproses', 'selesai', 'batal') NOT NULL DEFAULT 'baru',
  admin_note TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_orders_status (status),
  INDEX idx_orders_created (created_at),
  CONSTRAINT fk_orders_package FOREIGN KEY (package_id) REFERENCES packages(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data awal pengaturan (ubah semua dari menu Pengaturan di Admin Panel)
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
  ('brand_name', 'Secuil Frame'),
  ('brand_tagline', 'Jasa foto dan penyuntingan foto'),
  ('default_theme', 'dark'),
  ('whatsapp_number', ''),
  ('whatsapp_greeting', 'Halo Secuil Frame, saya ingin memesan layanan berikut:'),
  ('email', 'halo@secuilframe.id'),
  ('location', 'Tegal, Jawa Tengah'),
  ('open_hours', 'Senin - Minggu, 09.00 - 21.00 WIB'),
  ('instagram_handle', '@secuilframe'),
  ('instagram_url', ''),
  ('hero_title', 'Bingkai momen nyata, rapi hingga piksel terakhir.'),
  ('hero_subtitle', 'Jasa fotografi dan penyuntingan foto untuk potret, acara, produk, hingga retouching berstandar studio. Pesan langsung melalui WhatsApp.'),
  ('hero_image', 'assets/img/hero-default.svg'),
  ('about_title', 'Pendekatan studio yang tenang dan terukur'),
  ('about_text', 'Secuil Frame menangani dua tahap penting sekaligus: memotret momen dengan pencahayaan yang jujur dan menyempurnakan warna, detail, serta komposisi saat penyuntingan. Seluruh komunikasi hingga pengiriman file berlangsung rapi dalam satu alur.'),
  ('booking_note', 'Jadwal pemotretan dan antrean edit dikunci setelah konfirmasi ketersediaan lewat WhatsApp.'),
  ('footer_copyright', 'Secuil Frame');

-- Data contoh layanan (dapat diubah/dihapus dari Admin Panel)
INSERT IGNORE INTO services (id, name, slug, service_type, short_desc, icon_key, sort_order, is_active) VALUES
  (1, 'Potret & Wisuda', 'potret-wisuda', 'foto', 'Sesi potret individu, pasangan, dan dokumentasi wisuda outdoor maupun studio.', 'portrait', 1, 1),
  (2, 'Acara & Momen Intim', 'acara-intim', 'foto', 'Liputan lamaran, akad sederhana, ulang tahun, serta gathering komunitas.', 'ring', 2, 1),
  (3, 'Produk & Katalog', 'produk-katalog', 'foto', 'Foto komersial bersih untuk UMKM, kuliner, skincare, dan etalase toko online.', 'box', 3, 1),
  (4, 'Retouching Halus', 'retouching-halus', 'edit', 'Perbaikan pencahayaan, tekstur kulit natural, serta pembersihan objek mengganggu.', 'sparkles', 4, 1),
  (5, 'Color Grading', 'color-grading', 'edit', 'Penyesuaian tone warna konsisten dan sinematik sesuai karakter brand atau koleksi.', 'sliders', 5, 1),
  (6, 'Ganti Latar & Manipulasi', 'ganti-latar', 'edit', 'Pemotongan subjek presisi, penyesuaian bayangan, dan penggabungan elemen visual.', 'layers', 6, 1);

-- Data contoh paket harga (ubah nominal & fitur lewat Admin Panel)
INSERT INTO packages (service_id, name, service_type, price, price_label, turnaround, revisions, features, is_featured, sort_order, is_active)
SELECT * FROM (
  SELECT 1 AS service_id, 'Potret Ringkas' AS name, 'foto' AS service_type, 250000 AS price, 'Per sesi' AS price_label, '3 hari kerja' AS turnaround, '2 kali revisi' AS revisions,
         CONCAT('Durasi pemotretan 60 menit', CHAR(10), '1 lokasi pilihan klien', CHAR(10), '20 foto pilihan diedit rapi', CHAR(10), 'Seluruh file mentah dikirim via link') AS features,
         0 AS is_featured, 1 AS sort_order, 1 AS is_active
  UNION ALL
  SELECT 2, 'Liputan Momen Intim', 'foto', 650000, 'Mulai dari', '5 hari kerja', '2 kali revisi',
         CONCAT('Durasi liputan hingga 4 jam', CHAR(10), 'Foto dokumenter & potret keluarga', CHAR(10), '60 foto pilihan melalui color grading', CHAR(10), 'Galeri unduhan resolusi penuh'),
         1, 2, 1
  UNION ALL
  SELECT 3, 'Katalog Produk UMKM', 'foto', 350000, 'Per 10 foto', '4 hari kerja', '2 kali revisi',
         CONCAT('Penataan pencahayaan studio bersih', CHAR(10), '10 foto siap pasang marketplace', CHAR(10), 'Opsi latar netral atau properti ringan', CHAR(10), 'Rasio sesuai kebutuhan katalog'),
         0, 3, 1
  UNION ALL
  SELECT 4, 'Retouching Satuan', 'edit', 35000, 'Per foto', '1-2 hari kerja', '2 kali revisi',
         CONCAT('Pembersihan noda & objek kecil', CHAR(10), 'Perbaikan eksposur & keseimbangan warna', CHAR(10), 'Tekstur kulit tetap natural', CHAR(10), 'Output JPEG kualitas tinggi'),
         0, 4, 1
  UNION ALL
  SELECT 5, 'Paket Color Grading', 'edit', 120000, 'Per 10 foto', '2 hari kerja', '2 kali revisi',
         CONCAT('Penyeragaman warna 10 foto seri', CHAR(10), 'Koreksi kontras dan dinamika cahaya', CHAR(10), 'Cocok untuk feed atau katalog', CHAR(10), 'Konsultasi referensi tone'),
         1, 5, 1
  UNION ALL
  SELECT 6, 'Ganti Latar Presisi', 'edit', 55000, 'Per foto', '2 hari kerja', '3 kali revisi',
         CONCAT('Seleksi rambut dan tepian presisi', CHAR(10), 'Penyesuaian bayangan & arah cahaya', CHAR(10), 'Cocok untuk pasfoto, produk, & poster', CHAR(10), 'Opsi file PNG transparan'),
         0, 6, 1
) AS seed_pkg
WHERE NOT EXISTS (SELECT 1 FROM packages LIMIT 1);

-- Data contoh portofolio (ganti dengan karya asli lewat Admin Panel)
INSERT INTO portfolio_items (service_id, title, item_type, category_label, caption, image_url, before_image_url, is_featured, sort_order, is_active)
SELECT * FROM (
  SELECT 1 AS service_id, 'Potret Senja di Teras' AS title, 'foto' AS item_type, 'Potret' AS category_label,
         'Pemanfaatan cahaya samping sore hari untuk menonjolkan kontras wajah yang lembut.' AS caption,
         'assets/img/portfolio-portrait.svg' AS image_url, NULL AS before_image_url, 1 AS is_featured, 1 AS sort_order, 1 AS is_active
  UNION ALL
  SELECT 2, 'Makan Malam Pertunangan', 'foto', 'Acara',
         'Dokumentasi suasana hangat lampu gantung tanpa flash berlebih agar atmosfer tetap utuh.',
         'assets/img/portfolio-event.svg', NULL, 1, 2, 1
  UNION ALL
  SELECT 3, 'Seri Jam Tangan & Kulit', 'foto', 'Produk',
         'Pencahayaan terarah untuk menampilkan tekstur permukaan dan pantulan kaca secara terkendali.',
         'assets/img/portfolio-product.svg', NULL, 1, 3, 1
  UNION ALL
  SELECT 4, 'Retouching & Pemulihan Cahaya', 'edit', 'Retouching',
         'Pengangkatan bayangan, pembersihan elemen pengganggu, dan penyeimbangan rona hangat.',
         'assets/img/edit-retouch-after.svg', 'assets/img/edit-retouch-before.svg', 1, 4, 1
  UNION ALL
  SELECT 5, 'Color Grading Sinematik Senja', 'edit', 'Color Grading',
         'Transformasi file mentah yang datar menjadi palet hangat dan berdimensi.',
         'assets/img/edit-grade-after.svg', 'assets/img/edit-grade-before.svg', 1, 5, 1
  UNION ALL
  SELECT 6, 'Komposisi Latar Minimalis', 'edit', 'Ganti Latar',
         'Pemisahan subjek dan pembangunan latar studio bersih dengan bayangan jatuh natural.',
         'assets/img/portfolio-bg.svg', NULL, 0, 6, 1
) AS seed_port
WHERE NOT EXISTS (SELECT 1 FROM portfolio_items LIMIT 1);

-- Data contoh testimoni (ganti dengan ulasan klien asli lewat Admin Panel)
INSERT INTO testimonials (client_name, project_label, rating, quote, sort_order, is_active)
SELECT * FROM (
  SELECT 'Raka Pratama' AS client_name, 'Sesi Potret Wisuda' AS project_label, 5 AS rating,
         'Arahan posenya santai jadi hasil fotonya tidak terasa kaku. Proses pilih dan revisi juga cepat selesai sesuai jadwal.' AS quote, 1 AS sort_order, 1 AS is_active
  UNION ALL
  SELECT 'Nadia & Fajar', 'Liputan Lamaran', 5,
         'Warna fotonya hangat dan natural, semua momen keluarga tertangkap rapi. Komunikasi lewat WhatsApp sangat jelas sejak awal.', 2, 1
  UNION ALL
  SELECT 'Sari Wulandari', 'Foto Produk & Editing', 5,
         'Foto produk lama yang awalnya redup berhasil diedit jadi bersih dan seragam. Langsung dipakai untuk etalase toko online.', 3, 1
) AS seed_test
WHERE NOT EXISTS (SELECT 1 FROM testimonials LIMIT 1);
