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

Atur `app.url` dan bagian `smtp` di `config/config.php` (atau berikan variabel `VELORA_APP_URL` dan `VELORA_SMTP_*` pada environment PHP). Gunakan host publik yang dapat dibuka penerima email; jangan gunakan `localhost` untuk pengguna di perangkat lain. SMTP memakai TLS port 587 secara default. Simpan password relay hanya di konfigurasi lokal/environment dan jangan pernah mengomitnya. Compose saat ini tidak meneruskan variabel SMTP; bila memakai Docker, konfigurasi environment container dikelola terpisah. Untuk mode demo tanpa SMTP, tautan reset tetap ditampilkan hanya saat `app.debug` aktif.

Contoh variabel yang tersedia: `VELORA_SMTP_ENABLED`, `VELORA_SMTP_HOST`, `VELORA_SMTP_PORT`, `VELORA_SMTP_ENCRYPTION` (`tls`, `ssl`, atau `none` untuk relay lokal tanpa autentikasi), `VELORA_SMTP_USERNAME`, `VELORA_SMTP_PASSWORD`, `VELORA_SMTP_FROM_EMAIL`, `VELORA_SMTP_FROM_NAME`, `VELORA_SMTP_TIMEOUT`, `VELORA_SMTP_VERIFY_PEER`, dan `VELORA_APP_URL`.

Jika database lama belum berisi tabel, impor `database/000_base.sql`, `database/001_init.sql`, dan `database/002_katalog.sql` terlebih dahulu. Seed demo bersifat opsional dan **menghapus data yang ada**:

```bash
docker compose exec web php database/seed.php
```
Jika belum ada tabel dan database yang dibutuhkan import terlebih dahulu file `.sql` ke dalam database `velora` ikuti langkah berikut untuk memasukkan tabel ke dalam database

```bash
docker compose exec db mysql -u root -pPassword_anda velora < database/000_base.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/001_init.sql
docker compose exec db mysql -u root -pPassword_anda velora < database/002_katalog.sql
```

## Dokumentasi Lengkap SMTP Relay
Ikuti langkah pada link dibawah ini untuk melakukan konfigurasi SMTP Relay atau mengikuti file example yang sudah disiapkan

Dokumentasi SMTP Relay :  
[Dokumentasi SMTP Relay](./Dokum/Panduan-Setup-SMTP-Relay.md)

File .env SMTP Relay :  
[File .env SMTP Relay](./config/creds-example.env)

## Penutup
Made With Passion by Kelompok 5
