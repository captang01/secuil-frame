# Secuil Frame (PHP + MySQL untuk InfinityFree)

Website jasa foto dan penyuntingan foto dengan dua tema (Light dan Dark), slider perbandingan sebelum/sesudah edit, pemesanan otomatis tersimpan ke database plus tautan WhatsApp terisi otomatis, pelacakan kode pesanan, serta panel admin lengkap.

## Struktur Folder
- `index.php` : Halaman utama publik
- `api/order.php` : Endpoint JSON untuk menyimpan pesanan (`action=create`) dan melacak status (`action=track`)
- `config.php` : Kredensial MySQL, sesi, CSRF, upload gambar aman, dan helper
- `database.sql` : Skema tabel `InnoDB` (`utf8mb4_unicode_ci`) beserta data contoh awal
- `setup_admin.php` : Pembuatan akun admin pertama (hapus otomatis setelah selesai)
- `admin/` : Panel admin (`login.php`, `index.php`, `logout.php`, `admin.css`)
- `assets/uploads/` : Folder penyimpanan gambar lokal yang diunggah dari panel admin (dilindungi `.htaccess`)

## Cara Pasang di InfinityFree

1. **Buat Database MySQL**
   - Masuk ke **Client Area InfinityFree** -> pilih akun hosting -> buka **MySQL Databases**.
   - Buat database baru (contoh hasil: `if0_12345678_secuilframe`).
   - Catat **MySQL Hostname** (contoh: `sql123.infinityfree.com`), **MySQL Username**, **MySQL Password**, dan **Database Name**.

2. **Impor `database.sql`**
   - Klik tombol **phpMyAdmin** pada database yang baru dibuat.
   - Pastikan nama database Anda sudah terpilih di bilah kiri.
   - Buka tab **Import** -> pilih file `database.sql` -> klik **Go**.

3. **Isi Kredensial di `config.php`**
   - Buka file `config.php` lalu ganti 4 baris berikut:
     - `$dbHost` -> isi dengan MySQL Hostname InfinityFree (bukan `localhost` atau `127.0.0.1`)
     - `$dbName` -> nama database lengkap
     - `$dbUser` -> username MySQL
     - `$dbPass` -> password akun hosting

4. **Upload Seluruh File ke `htdocs/`**
   - Ekstrak zip ini, lalu unggah **isi folder `secuil-frame/`** langsung ke dalam folder **`htdocs/`** di File Manager InfinityFree (atau menggunakan FTP FileZilla).
   - Pastikan folder `assets/uploads/` ada di dalam `htdocs/assets/uploads/`.

5. **Buat Akun Admin Pertama**
   - Buka `https://domain-anda/setup_admin.php` di browser.
   - Isi nama tampilan, username, dan password (minimal 8 karakter).
   - Setelah berhasil, cek kembali File Manager untuk memastikan `setup_admin.php` dan `database.sql` sudah terhapus dari `htdocs/`.

6. **Lengkapi Pengaturan Studio**
   - Masuk ke `https://domain-anda/admin/login.php`.
   - Buka menu **Pengaturan** untuk mengisi nomor WhatsApp, kota layanan, jam operasional, Instagram, serta upload foto hero.
   - Buka menu **Paket Harga** dan **Portofolio** untuk mengganti data contoh dengan layanan dan karya asli Anda.

## Catatan Keamanan
- Upload file hanya menerima format JPG, PNG, dan WebP maksimal 4 MB, dan terverifikasi lewat `finfo` serta `getimagesize()`.
- Folder `assets/uploads/` dilengkapi `.htaccess` tanpa `php_flag` agar aman pada konfigurasi InfinityFree dan memblokir eksekusi skrip.
- Seluruh query database menggunakan PDO prepared statements, form menggunakan token CSRF, dan login dilindungi pembatasan percobaan gagal (`login_attempts`).
