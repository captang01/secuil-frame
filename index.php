<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$settings = get_settings($pdo);
$defaultTheme = ($settings['default_theme'] ?? 'dark') === 'light' ? 'light' : 'dark';

try {
    $services = $pdo->query(
        'SELECT id, name, slug, service_type, short_desc, icon_key
         FROM services WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
    )->fetchAll();

    $packages = $pdo->query(
        'SELECT p.id, p.service_id, p.name, p.service_type, p.price, p.price_label, p.turnaround, p.revisions, p.features, p.is_featured
         FROM packages p WHERE p.is_active = 1 ORDER BY p.service_type ASC, p.sort_order ASC, p.id ASC'
    )->fetchAll();

    $portfolio = $pdo->query(
        'SELECT id, service_id, title, item_type, category_label, caption, image_url, before_image_url, is_featured
         FROM portfolio_items WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
    )->fetchAll();

    $testimonials = $pdo->query(
        'SELECT id, client_name, project_label, rating, quote
         FROM testimonials WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
    )->fetchAll();
} catch (PDOException $e) {
    error_log('[SecuilFrame index] ' . $e->getMessage());
    $services = $packages = $portfolio = $testimonials = [];
}

$comparisons = array_values(array_filter(
    $portfolio,
    static fn(array $item): bool => !empty($item['before_image_url'])
));

$waDigits   = normalize_whatsapp($settings['whatsapp_number']);
$waDirect   = $waDigits !== '' ? build_whatsapp_url($settings['whatsapp_number'], $settings['whatsapp_greeting']) : '';
$heroImg    = safe_url($settings['hero_image'], 'assets/img/hero-default.svg');
$brandName  = $settings['brand_name'] !== '' ? $settings['brand_name'] : 'Secuil Frame';
$csrfToken  = csrf_token();

$jsPackages = array_map(static fn(array $p): array => [
    'id'          => (int)$p['id'],
    'name'        => (string)$p['name'],
    'type'        => (string)$p['service_type'],
    'price'       => (int)$p['price'],
    'price_label' => (string)$p['price_label'],
    'turnaround'  => (string)$p['turnaround'],
], $packages);

$jsLightbox = array_map(static fn(array $item): array => [
    'id'       => (int)$item['id'],
    'title'    => (string)$item['title'],
    'type'     => (string)$item['item_type'],
    'category' => (string)$item['category_label'],
    'caption'  => (string)$item['caption'],
    'image'    => safe_url((string)$item['image_url']),
    'before'   => safe_url((string)($item['before_image_url'] ?? '')),
], $portfolio);

$jsComparisons = array_map(static fn(array $c): array => [
    'id'       => (int)$c['id'],
    'title'    => (string)$c['title'],
    'category' => (string)$c['category_label'],
    'caption'  => (string)$c['caption'],
    'after'    => safe_url((string)$c['image_url']),
    'before'   => safe_url((string)$c['before_image_url']),
], $comparisons);
?>
<!doctype html>
<html lang="id" data-theme="<?= e($defaultTheme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($brandName) ?> | <?= e($settings['brand_tagline']) ?></title>
  <meta name="description" content="<?= e($settings['hero_subtitle']) ?>">
  <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css">
  <link rel="stylesheet" href="assets/css/style.css">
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
  <header class="site-header" id="siteHeader">
    <div class="container nav-inner">
      <a class="brand" href="#beranda" aria-label="<?= e($brandName) ?> beranda">
        <span class="brand-mark"><?= svg_icon('frame-logo', 'icon icon-brand') ?></span>
        <span class="brand-wordmark"><?= e($brandName) ?></span>
      </a>

      <nav class="nav-links" id="navLinks" aria-label="Navigasi utama" data-lenis-prevent>
        <a href="#layanan">Layanan</a>
        <a href="#portofolio">Portofolio</a>
        <a href="#paket">Paket</a>
        <a href="#testimoni">Testimoni</a>
        <a href="#cek-pesanan">Cek pesanan</a>
      </nav>

      <div class="nav-actions">
        <button type="button" class="icon-btn theme-toggle" id="themeToggle" aria-label="Ganti tema terang atau gelap" title="Ganti tema">
          <span class="icon-to-light"><?= svg_icon('sun', 'icon') ?></span>
          <span class="icon-to-dark"><?= svg_icon('moon', 'icon') ?></span>
        </button>
        <button type="button" class="btn btn-primary nav-cta" data-open-booking="1">Pesan sekarang</button>
        <button type="button" class="icon-btn menu-toggle" id="menuToggle" aria-label="Buka menu navigasi" aria-expanded="false" aria-controls="navLinks">
          <span class="menu-open-icon"><?= svg_icon('menu', 'icon') ?></span>
          <span class="menu-close-icon"><?= svg_icon('close', 'icon') ?></span>
        </button>
      </div>
    </div>
  </header>

  <main>
    <section class="hero" id="beranda">
      <div class="hero-media" aria-hidden="true">
        <img src="<?= e($heroImg) ?>" alt="" loading="eager" fetchpriority="high">
        <div class="hero-scrim"></div>
      </div>

      <div class="container hero-content">
        <div class="hero-copy">
          <h1><?= e($settings['hero_title']) ?></h1>
          <p class="hero-subtitle"><?= e($settings['hero_subtitle']) ?></p>
          <div class="hero-action">
            <button type="button" class="btn btn-primary btn-lg" data-open-booking="1" data-magnetic>
              <?= svg_icon('whatsapp', 'icon') ?>
              <span>Pesan sesi atau edit</span>
            </button>
          </div>
        </div>
      </div>
    </section>

    <?php if (!empty($services)): ?>
    <section class="section" id="layanan" data-aos="fade-up" data-aos-duration="600" data-aos-once="true">
      <div class="container">
        <div class="section-head">
          <h2>Layanan fotografi dan penyuntingan</h2>
          <p class="section-desc">Pilih layanan pemotretan di lapangan maupun penyuntingan foto yang sudah Anda miliki.</p>
        </div>

        <div class="services-grid">
          <?php foreach ($services as $svc): ?>
            <a class="service-item" href="#paket" data-filter-target="<?= e($svc['service_type']) ?>">
              <div class="service-icon"><?= svg_icon((string)$svc['icon_key'], 'icon icon-lg') ?></div>
              <div class="service-meta">
                <h3><?= e($svc['name']) ?></h3>
                <p><?= e($svc['short_desc']) ?></p>
              </div>
              <span class="service-kind"><?= $svc['service_type'] === 'edit' ? 'Edit foto' : 'Sesi foto' ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
    <?php endif; ?>

    <?php if (!empty($portfolio)): ?>
    <section class="section section-alt" id="portofolio" data-aos="fade-up" data-aos-duration="600" data-aos-once="true">
      <div class="container">
        <div class="section-head section-head-row">
          <div>
            <h2>Karya pilihan</h2>
            <p class="section-desc">Dokumentasi pemotretan dan contoh penyuntingan warna maupun retouching.</p>
          </div>
          <div class="segmented" role="tablist" aria-label="Filter portofolio" id="portfolioFilter">
            <button type="button" role="tab" aria-selected="true" class="is-active" data-port-filter="all">Semua</button>
            <button type="button" role="tab" aria-selected="false" data-port-filter="foto">Sesi foto</button>
            <button type="button" role="tab" aria-selected="false" data-port-filter="edit">Edit foto</button>
          </div>
        </div>

        <div class="portfolio-grid" id="portfolioGrid">
          <?php foreach ($portfolio as $idx => $item): ?>
            <?php $imgSrc = safe_url((string)$item['image_url']); ?>
            <figure class="portfolio-card" data-type="<?= e($item['item_type']) ?>">
              <button type="button" class="portfolio-trigger" data-lightbox-index="<?= (int)$idx ?>" aria-label="Lihat <?= e($item['title']) ?>">
                <div class="portfolio-frame">
                  <img src="<?= e($imgSrc) ?>" alt="<?= e($item['title']) ?>" loading="lazy">
                </div>
                <figcaption class="portfolio-caption">
                  <span class="cap-title"><?= e($item['title']) ?></span>
                  <span class="cap-meta"><?= e($item['category_label'] !== '' ? $item['category_label'] : ($item['item_type'] === 'edit' ? 'Edit foto' : 'Sesi foto')) ?></span>
                </figcaption>
              </button>
            </figure>
          <?php endforeach; ?>
        </div>

        <?php if (!empty($comparisons)): ?>
        <div class="compare-block" id="perbandingan-edit">
          <div class="compare-head">
            <div>
              <h3>Perbandingan sebelum dan sesudah edit</h3>
              <p class="section-desc" id="compareCaption"><?= e($comparisons[0]['caption']) ?></p>
            </div>
            <?php if (count($comparisons) > 1): ?>
            <div class="segmented" role="tablist" aria-label="Pilih contoh sebelum dan sesudah" id="compareTabs">
              <?php foreach ($comparisons as $cIdx => $comp): ?>
                <button type="button" role="tab" aria-selected="<?= $cIdx === 0 ? 'true' : 'false' ?>" class="<?= $cIdx === 0 ? 'is-active' : '' ?>" data-compare-idx="<?= (int)$cIdx ?>">
                  <?= e($comp['category_label'] !== '' ? $comp['category_label'] : $comp['title']) ?>
                </button>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>

          <div class="ba-stage" id="baStage" style="--ba-pos: 50%;">
            <img class="ba-img ba-after" id="baAfterImg" src="<?= e(safe_url((string)$comparisons[0]['image_url'])) ?>" alt="Sesudah diedit: <?= e($comparisons[0]['title']) ?>">
            <div class="ba-before-wrap" id="baBeforeWrap">
              <img class="ba-img ba-before" id="baBeforeImg" src="<?= e(safe_url((string)$comparisons[0]['before_image_url'])) ?>" alt="Sebelum diedit: <?= e($comparisons[0]['title']) ?>">
            </div>
            <div class="ba-divider" aria-hidden="true">
              <span class="ba-handle"><?= svg_icon('arrows-lr', 'icon') ?></span>
            </div>
            <span class="ba-label ba-label-left" aria-hidden="true">Sebelum</span>
            <span class="ba-label ba-label-right" aria-hidden="true">Sesudah</span>
            <input type="range" class="ba-range" id="baRange" min="0" max="100" value="50" aria-label="Geser perbandingan foto sebelum dan sesudah edit">
          </div>
        </div>
        <?php endif; ?>
      </div>
    </section>
    <?php endif; ?>

    <?php if (!empty($packages)): ?>
    <section class="section" id="paket" data-aos="fade-up" data-aos-duration="600" data-aos-once="true">
      <div class="container">
        <div class="section-head section-head-row">
          <div>
            <h2>Paket transparan</h2>
            <p class="section-desc">Harga jelas sejak awal. Untuk kebutuhan di luar daftar, pilih opsi konsultasi kustom saat memesan.</p>
          </div>
          <div class="segmented" role="tablist" aria-label="Filter paket" id="packageFilter">
            <button type="button" role="tab" aria-selected="true" class="is-active" data-pkg-filter="all">Semua paket</button>
            <button type="button" role="tab" aria-selected="false" data-pkg-filter="foto">Sesi foto</button>
            <button type="button" role="tab" aria-selected="false" data-pkg-filter="edit">Edit foto</button>
          </div>
        </div>

        <div class="packages-grid" id="packagesGrid">
          <?php foreach ($packages as $pkg): ?>
            <?php
              $features = array_values(array_filter(
                  array_map('trim', preg_split('/\r\n|\r|\n/', (string)$pkg['features']) ?: [])
              ));
              $isFeatured = (int)$pkg['is_featured'] === 1;
            ?>
            <article class="package-card<?= $isFeatured ? ' is-featured' : '' ?>" data-pkg-type="<?= e($pkg['service_type']) ?>">
              <div class="pkg-top">
                <div class="pkg-kind"><?= $pkg['service_type'] === 'edit' ? 'Edit foto' : 'Sesi foto' ?></div>
                <h3><?= e($pkg['name']) ?></h3>
                <div class="pkg-price-wrap">
                  <?php if ($pkg['price_label'] !== ''): ?>
                    <span class="pkg-price-label"><?= e($pkg['price_label']) ?></span>
                  <?php endif; ?>
                  <strong class="pkg-price"><?= e(format_rupiah((int)$pkg['price'])) ?></strong>
                </div>
              </div>

              <div class="pkg-specs">
                <span>Estimasi: <?= e($pkg['turnaround']) ?></span>
                <span>Revisi: <?= e($pkg['revisions']) ?></span>
              </div>

              <?php if (!empty($features)): ?>
              <ul class="pkg-features">
                <?php foreach ($features as $feat): ?>
                  <li><?= svg_icon('check', 'icon icon-check') ?><span><?= e($feat) ?></span></li>
                <?php endforeach; ?>
              </ul>
              <?php endif; ?>

              <button type="button" class="btn <?= $isFeatured ? 'btn-primary' : 'btn-outline' ?> pkg-btn" data-open-booking="1" data-pkg-id="<?= (int)$pkg['id'] ?>" data-pkg-type="<?= e($pkg['service_type']) ?>"<?= $isFeatured ? ' data-magnetic' : '' ?>>
                Pilih paket
              </button>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
    <?php endif; ?>

    <section class="section section-alt" id="tentang" data-aos="fade-up" data-aos-duration="600" data-aos-once="true">
      <div class="container about-split">
        <div class="about-copy">
          <h2><?= e($settings['about_title']) ?></h2>
          <p><?= nl2br(e($settings['about_text'])) ?></p>
          <p class="about-note"><?= e($settings['booking_note']) ?></p>
        </div>

        <ol class="steps-list">
          <li>
            <span class="step-num">1</span>
            <div>
              <h3>Pilih layanan dan paket</h3>
              <p>Tentukan kebutuhan pemotretan atau jenis edit foto yang paling sesuai dengan proyek Anda.</p>
            </div>
          </li>
          <li>
            <span class="step-num">2</span>
            <div>
              <h3>Isi formulir singkat</h3>
              <p>Pesanan tercatat dengan kode pelacakan unik supaya progres pengerjaan mudah dipantau kapan saja.</p>
            </div>
          </li>
          <li>
            <span class="step-num">3</span>
            <div>
              <h3>Konfirmasi lewat WhatsApp</h3>
              <p>Diskusikan jadwal, lokasi, atau referensi warna langsung dengan admin untuk mengunci antrean.</p>
            </div>
          </li>
        </ol>
      </div>
    </section>

    <?php if (!empty($testimonials)): ?>
    <section class="section" id="testimoni" data-aos="fade-up" data-aos-duration="600" data-aos-once="true">
      <div class="container">
        <div class="section-head">
          <h2>Kata klien</h2>
          <p class="section-desc">Pengalaman klien yang telah menggunakan layanan pemotretan dan penyuntingan kami.</p>
        </div>

        <div class="testimonials-grid">
          <?php foreach ($testimonials as $t): ?>
            <?php $rating = max(1, min(5, (int)$t['rating'])); ?>
            <blockquote class="testimonial-card">
              <div class="stars" aria-label="Rating <?= $rating ?> dari 5">
                <?php for ($s = 1; $s <= 5; $s++): ?>
                  <?= svg_icon('star', 'icon icon-star' . ($s <= $rating ? ' is-filled' : '')) ?>
                <?php endfor; ?>
              </div>
              <p class="quote-text">"<?= e($t['quote']) ?>"</p>
              <footer class="quote-author">
                <strong><?= e($t['client_name']) ?></strong>
                <?php if ($t['project_label'] !== ''): ?>
                  <span><?= e($t['project_label']) ?></span>
                <?php endif; ?>
              </footer>
            </blockquote>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
    <?php endif; ?>

    <section class="section section-alt" id="cek-pesanan" data-aos="fade-up" data-aos-duration="600" data-aos-once="true">
      <div class="container track-wrap">
        <div class="track-copy">
          <h2>Cek status pesanan</h2>
          <p class="section-desc">Masukkan kode booking yang Anda terima setelah mengirim formulir pemesanan.</p>
        </div>

        <div class="track-panel">
          <form class="track-form" id="trackForm" novalidate>
            <label for="trackCode" class="sr-only">Kode pesanan</label>
            <input id="trackCode" name="code" type="text" placeholder="Contoh: SF-261231-A1B2" maxlength="20" autocomplete="off" required>
            <button type="submit" class="btn btn-primary">Periksa</button>
          </form>
          <div class="track-result" id="trackResult" hidden aria-live="polite"></div>
        </div>
      </div>
    </section>
  </main>

  <footer class="site-footer">
    <div class="container footer-grid">
      <div class="footer-brand">
        <a class="brand" href="#beranda">
          <span class="brand-mark"><?= svg_icon('frame-logo', 'icon icon-brand') ?></span>
          <span class="brand-wordmark"><?= e($brandName) ?></span>
        </a>
        <p><?= e($settings['brand_tagline']) ?></p>
      </div>

      <div class="footer-col">
        <h3>Navigasi</h3>
        <ul>
          <li><a href="#layanan">Layanan</a></li>
          <li><a href="#portofolio">Portofolio</a></li>
          <li><a href="#paket">Paket harga</a></li>
          <li><a href="#cek-pesanan">Cek pesanan</a></li>
        </ul>
      </div>

      <div class="footer-col">
        <h3>Kontak</h3>
        <ul class="contact-items">
          <?php if ($settings['location'] !== ''): ?>
            <li><?= svg_icon('map', 'icon') ?><span><?= e($settings['location']) ?></span></li>
          <?php endif; ?>
          <?php if ($settings['open_hours'] !== ''): ?>
            <li><?= svg_icon('clock', 'icon') ?><span><?= e($settings['open_hours']) ?></span></li>
          <?php endif; ?>
          <?php if ($waDirect !== ''): ?>
            <li><?= svg_icon('whatsapp', 'icon') ?><a href="<?= e($waDirect) ?>" target="_blank" rel="noopener noreferrer">+<?= e($waDigits) ?></a></li>
          <?php else: ?>
            <li><?= svg_icon('whatsapp', 'icon') ?><span>Nomor WhatsApp diatur di panel admin</span></li>
          <?php endif; ?>
          <?php if ($settings['email'] !== ''): ?>
            <li><?= svg_icon('mail', 'icon') ?><a href="mailto:<?= e($settings['email']) ?>"><?= e($settings['email']) ?></a></li>
          <?php endif; ?>
          <?php if ($settings['instagram_handle'] !== ''): ?>
            <?php $igHref = safe_url($settings['instagram_url']); ?>
            <li>
              <?= svg_icon('instagram', 'icon') ?>
              <?php if ($igHref !== ''): ?>
                <a href="<?= e($igHref) ?>" target="_blank" rel="noopener noreferrer"><?= e($settings['instagram_handle']) ?></a>
              <?php else: ?>
                <span><?= e($settings['instagram_handle']) ?></span>
              <?php endif; ?>
            </li>
          <?php endif; ?>
        </ul>
      </div>
    </div>

    <div class="container footer-bottom">
      <span>&copy; <?= date('Y') ?> <?= e($settings['footer_copyright'] !== '' ? $settings['footer_copyright'] : $brandName) ?>. Seluruh hak dilindungi.</span>
      <a href="admin/login.php" class="footer-admin-link">Panel admin</a>
    </div>
  </footer>

  <!-- Booking Modal -->
  <div class="modal" id="bookingModal" role="dialog" aria-modal="true" aria-labelledby="bookingTitle" hidden>
    <div class="modal-backdrop" data-close-modal="bookingModal"></div>
    <div class="modal-panel" data-lenis-prevent>
      <div class="modal-head">
        <div>
          <h2 id="bookingTitle">Formulir pemesanan</h2>
          <p class="modal-sub">Data tersimpan dengan kode booking lalu siap dilanjutkan ke WhatsApp.</p>
        </div>
        <button type="button" class="icon-btn" data-close-modal="bookingModal" aria-label="Tutup formulir">
          <?= svg_icon('close', 'icon') ?>
        </button>
      </div>

      <form id="bookingForm" novalidate>
        <input type="hidden" name="csrf_token" id="csrfToken" value="<?= e($csrfToken) ?>">

        <div class="form-row">
          <div class="field">
            <label for="bookType">Jenis layanan</label>
            <select id="bookType" name="service_type">
              <option value="foto">Sesi foto</option>
              <option value="edit">Edit foto</option>
            </select>
          </div>
          <div class="field">
            <label for="bookQty">Jumlah (sesi / paket / foto)</label>
            <input id="bookQty" name="qty" type="number" min="1" max="200" value="1" required>
          </div>
        </div>

        <div class="field">
          <label for="bookPackage">Pilih paket</label>
          <select id="bookPackage" name="package_id">
            <option value="0">Konsultasi kustom (tentukan di WhatsApp)</option>
          </select>
        </div>

        <div class="form-row">
          <div class="field">
            <label for="bookName">Nama lengkap</label>
            <input id="bookName" name="client_name" type="text" required minlength="2" maxlength="100" placeholder="Nama Anda" autocomplete="name">
          </div>
          <div class="field">
            <label for="bookPhone">Nomor WhatsApp aktif</label>
            <input id="bookPhone" name="client_phone" type="tel" required maxlength="20" placeholder="081234567890" autocomplete="tel">
          </div>
        </div>

        <div class="field">
          <label for="bookDate">Tanggal rencana (opsional)</label>
          <input id="bookDate" name="preferred_date" type="date">
        </div>

        <div class="field">
          <label for="bookNotes">Detail lokasi, konsep, atau catatan edit</label>
          <textarea id="bookNotes" name="notes" rows="3" maxlength="1000" placeholder="Contoh: Lokasi outdoor sore hari, atau butuh edit warna hangat untuk 5 foto."></textarea>
        </div>

        <div class="estimate-bar">
          <span>Estimasi biaya</span>
          <strong id="bookEstimate">Menunggu penawaran</strong>
        </div>

        <div class="form-alert" id="bookingError" role="alert" hidden></div>

        <button type="submit" class="btn btn-primary btn-block" id="bookingSubmit">
          Simpan pesanan dan siapkan WhatsApp
        </button>
      </form>

      <div class="booking-success" id="bookingSuccess" hidden>
        <div class="success-icon"><?= svg_icon('check', 'icon icon-lg') ?></div>
        <h3>Pesanan tercatat</h3>
        <p>Simpan kode berikut untuk memantau status pesanan Anda di halaman Cek Pesanan.</p>
        <div class="code-box">
          <strong id="successOrderCode">SF-000000-0000</strong>
          <button type="button" class="btn btn-outline btn-sm" id="copyOrderCode">
            <?= svg_icon('copy', 'icon') ?>
            <span>Salin</span>
          </button>
        </div>
        <div class="success-meta">
          <span>Paket: <strong id="successPkgName"></strong></span>
          <span>Estimasi: <strong id="successTotal"></strong></span>
        </div>
        <a id="successWaBtn" class="btn btn-primary btn-block" href="#" target="_blank" rel="noopener noreferrer" hidden>
          <?= svg_icon('whatsapp', 'icon') ?>
          <span>Lanjutkan ke WhatsApp</span>
        </a>
        <p class="wa-fallback-note" id="successWaNote" hidden>Nomor WhatsApp admin belum diatur. Pesanan Anda sudah masuk ke sistem dan segera dihubungi admin.</p>
        <button type="button" class="btn btn-outline btn-block" data-close-modal="bookingModal">Selesai</button>
      </div>
    </div>
  </div>

  <!-- Lightbox Modal -->
  <div class="modal modal-lightbox" id="lightboxModal" role="dialog" aria-modal="true" aria-labelledby="lightboxTitle" hidden>
    <div class="modal-backdrop" data-close-modal="lightboxModal"></div>
    <div class="lightbox-panel" data-lenis-prevent>
      <button type="button" class="icon-btn lb-close" data-close-modal="lightboxModal" aria-label="Tutup pratinjau">
        <?= svg_icon('close', 'icon') ?>
      </button>
      <button type="button" class="icon-btn lb-nav lb-prev" id="lbPrev" aria-label="Foto sebelumnya">
        <?= svg_icon('chevron-l', 'icon') ?>
      </button>
      <button type="button" class="icon-btn lb-nav lb-next" id="lbNext" aria-label="Foto berikutnya">
        <?= svg_icon('chevron-r', 'icon') ?>
      </button>
      <div class="lb-media">
        <img id="lbImage" src="" alt="">
      </div>
      <div class="lb-caption">
        <h3 id="lightboxTitle"></h3>
        <p id="lbDesc"></p>
      </div>
    </div>
  </div>

  <script>
    window.SF_DATA = {
      packages: <?= json_encode($jsPackages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
      lightbox: <?= json_encode($jsLightbox, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
      comparisons: <?= json_encode($jsComparisons, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>
    };
  </script>
  <script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/ScrollTrigger.min.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js" defer></script>
  <script src="assets/js/main.js" defer></script>
</body>
</html>