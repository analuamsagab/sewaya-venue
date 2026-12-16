# Velora Venue
Velora adalah aplikasi reservasi venue untuk proyek akhir semester. Aplikasi dibuat dengan PHP native dan MySQL.

## Tech Stack
- PHP Native
- MySQL
- JSON
- AJAX

## Menjalankan aplikasi dengan Docker (development)

Prasyarat: Docker Desktop/Engine aktif dan external network `velora-network` tersedia. Compose menjalankan aplikasi web dan database MySQL `velora` dengan named volume `db_data`.

Jalankan web dan database:

```bash
docker compose up --env-file .env --build -d
```

Web tersedia di `http://localhost/`. Data database tersimpan di volume `db_data`; volume `uploads` menyimpan file unggahan.

Hentikan web dan database tanpa menghapus volume:

```bash
docker compose down
```

`web` membaca kredensial database dari environment di `compose.yaml`. Sesuaikan `VELORA_DB_HOST`, `VELORA_DB_NAME`, `VELORA_DB_USER`, dan `VELORA_DB_PASSWORD` jika database yang dipakai berbeda.

## Menjalankan app dengan docker dan SMTP Relay

Untuk memasang SMTP di dalam VELORA, gunakan file environment variable yang sudah tersedia di dalam folder config/. copy file `creds-example.env` menjadi `creds.env` dan masukkan beberapa variable yang dibutuhkan. copy `.env-example` menjadi `.env` untuk memasukkan beberapa environment variable yang akan digunakan sebagai koneksi database  Untuk menjalankan docker compose dengan menggunakan smtp relay jalankan dengan perintah berikut :

Windows
```powershell
docker compose --env-file "config/creds.env" --env-file ".env" --build -d
```

Linux
```bash
docker compose --env-file config/creds.env --env-file .env --build -d
```

Pastikan anda sudah generate app password pada akun email anda. kami sarankan menggunakan akun email dengan domain korporat untuk menghindari terdeteksi sebagai spam.

### SMTP untuk reset kata sandi

Atur `app.url` dan bagian `smtp` di `config/config.php` (atau berikan variabel `VELORA_APP_URL` dan `VELORA_SMTP_*` pada environment PHP). Gunakan host publik yang dapat dibuka penerima email; jangan gunakan `localhost` untuk pengguna di perangkat lain. SMTP memakai TLS port 587 secara default. Simpan password relay hanya di konfigurasi lokal/environment dan jangan pernah mengomitnya. Compose meneruskan variabel SMTP dari file environment yang dipakai saat menjalankan `docker compose`. Untuk mode demo tanpa SMTP, tautan reset tetap ditampilkan hanya saat `app.debug` aktif.

Contoh variabel yang tersedia: `VELORA_SMTP_ENABLED`, `VELORA_SMTP_HOST`, `VELORA_SMTP_PORT`, `VELORA_SMTP_ENCRYPTION` (`tls`, `ssl`, atau `none` untuk relay lokal tanpa autentikasi), `VELORA_SMTP_USERNAME`, `VELORA_SMTP_PASSWORD`, `VELORA_SMTP_FROM_EMAIL`, `VELORA_SMTP_FROM_NAME`, `VELORA_SMTP_TIMEOUT`, `VELORA_SMTP_VERIFY_PEER`, dan `VELORA_APP_URL`.

Untuk database baru, impor seluruh migrasi `database/000_base.sql` sampai `database/013_notifikasi.sql` secara berurutan. Pada database yang sudah berjalan, jalankan hanya migrasi yang belum diterapkan, tetap sesuai urutannya. Migrasi `007`–`013` bersifat aditif:

```bash
docker compose exec -T db mysql -u root -pPassword_anda velora < database/007_profil.sql
docker compose exec -T db mysql -u root -pPassword_anda velora < database/008_admin_ruangan.sql
docker compose exec -T db mysql -u root -pPassword_anda velora < database/009_admin_layanan.sql
docker compose exec -T db mysql -u root -pPassword_anda velora < database/010_admin_evaluasi.sql
docker compose exec -T db mysql -u root -pPassword_anda velora < database/011_superadmin.sql
docker compose exec -T db mysql -u root -pPassword_anda velora < database/012_perbaikan_kolom_qris.sql
docker compose exec -T db mysql -u root -pPassword_anda velora < database/013_notifikasi.sql
```

Untuk database yang sudah sampai migrasi `008`, lanjutkan dari `009_admin_layanan.sql`; sesuaikan titik awal dengan migrasi terakhir yang sudah diterapkan.

Pengaturan Profil tersedia untuk User, Admin, dan Superadmin. Foto profil opsional hanya untuk User; unggah JPG/PNG dibatasi 2 MB. Pengambilan melalui kamera memerlukan HTTPS atau `localhost`. Kata sandi baru minimal 8 karakter dengan huruf besar-kecil dan angka atau simbol; batas penyimpanan bcrypt adalah 72 byte dan aturan yang sama berlaku pada registrasi serta reset kata sandi.

Tarif per sesi dan per hari pada tiga ruangan demo sengaja dibiarkan kosong sampai nominal final dari pengelola tersedia; opsi tersebut tidak dapat diajukan sebelum tarif diisi. Add-on warisan diimpor ke katalog global sebagai data nonaktif/perlu ditinjau; harga dan stok demonya bukan spesifikasi terkonfirmasi. Paket konsumsi, vendor luar, add-on khusus, dan corkage fee yang belum memiliki harga menjadi permintaan penawaran; QRIS baru tersedia setelah penawaran diselesaikan dan pemesanan disetujui. Biaya layanan dibaca dari `app_setting.kunci = 'biaya_layanan'` dan bernilai Rp0 secara default.

Fitur Pelaporan & Denda menyediakan formulir dan tindak lanjut laporan User/Admin, daftar denda, serta pembayaran denda QRIS simulasi. Kode QR denda memakai `VELORA_APP_URL` HTTPS publik dan berlaku 15 menit. Nominal denda keterlambatan belum dihitung otomatis karena tarif final belum ditetapkan; Admin harus memeriksa bukti dan mengisi nominal serta alasan manual. File bukti laporan dibatasi 2 MB (JPG/PNG/WebP), disimpan pada volume `reports` di luar document root, dan hanya disajikan oleh endpoint yang memeriksa role/kepemilikan. Pada server PHP lokal, folder `velora-private/laporan` dibuat satu tingkat di atas folder aplikasi.

Setelah pembayaran pemesanan menjadi Lunas, VELORA membuat tiket QR acak dan mencoba mengirimkannya ke email User. Jika SMTP gagal, pembayaran tetap Lunas dan User dapat meminta pengiriman ulang dari detail pemesanan. Admin memindai tiket lewat Dashboard Admin; browser perlu HTTPS atau `localhost` untuk meminta izin kamera, sedangkan token tiket juga bisa dimasukkan manual. Scan otomatis memakai jsQR 1.4.0 yang disimpan lokal di `assets/vendor/` (lisensi Apache-2.0), tanpa CDN atau ketergantungan pada `BarcodeDetector`, sehingga mendukung Chrome dan Brave. Pemindaian tidak dibatasi waktu jadwal; QR hanya divalidasi oleh endpoint Admin VELORA, pemesanan harus Disetujui dan pembayaran Lunas, serta tiket hanya dapat dipakai sekali. Admin mencatat jam keluar aktual saat menandai pemesanan Selesai; keterlambatan dihitung jika melewati jadwal ditambah toleransi 15 menit. User dapat memberi satu rating (1–5), aspek opsional, dan ulasan maksimal 500 karakter setelah pemesanan Selesai.

Token tiket disimpan terenkripsi. Atur `VELORA_TICKET_KEY` sebagai rahasia acak stabil minimal 32 karakter pada environment aplikasi untuk pengelolaan eksplisit; jika kosong, aplikasi membuat `velora-private/ticket.key` di luar document root. Pertahankan kunci dan volume `reports` saat deploy atau pemulihan database agar tiket yang sudah dibuat tetap dapat ditampilkan dan dikirim ulang.

Untuk aplikasi yang diakses melalui internet, pastikan `VELORA_APP_URL` di konfigurasi PHP berisi domain publik **HTTPS**. QR hanya berisi tautan ke halaman simulasi VELORA; tidak ada payment gateway atau transaksi uang sungguhan. Pemesanan tetap menunggu persetujuan Admin sebelum tagihan bisa dibayar. Batas demo yang dipakai adalah 08.00–17.00, 1–8 jam, H-1 hingga 30 hari, dan maksimal 24 jam untuk pembayaran.
Seed demo bersifat opsional dan **menghapus data yang ada**. Jalankan hanya setelah semua migrasi selesai:

```bash
docker compose exec web php database/seed.php
```
Jika database masih kosong, jalankan seluruh migrasi berurutan:

```bash
docker compose exec db mysql -u root -pPassword_anda velora < database/000_base.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/001_init.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/002_katalog.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/003_pemesanan_pembayaran.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/004_pemesanan_varian.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/005_pelaporan_denda.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/006_rating_tiket.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/007_profil.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/008_admin_ruangan.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/009_admin_layanan.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/010_admin_evaluasi.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/011_superadmin.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/012_perbaikan_kolom_qris.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/013_notifikasi.sql
```

## Dokumentasi Lengkap SMTP Relay
Ikuti langkah pada link dibawah ini untuk melakukan konfigurasi SMTP Relay atau mengikuti file example yang sudah disiapkan

Dokumentasi SMTP Relay :  
[Dokumentasi SMTP Relay](./Dokum/Panduan-Setup-SMTP-Relay.md)

File .env SMTP Relay :  
[File .env SMTP Relay](./config/creds-example.env)

## Penutup
Made With Passion by Kelompok 5
