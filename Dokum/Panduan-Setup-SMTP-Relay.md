# Panduan Setup SMTP Relay VELORA

Panduan ini menjelaskan cara mengatur email reset kata sandi VELORA setelah aplikasi dipublikasikan melalui Cloudflare. SMTP relay mengirim email dari server aplikasi ke alamat email pengguna.

> **Penting:** Cloudflare bukan SMTP relay. Domain Cloudflare digunakan untuk tautan reset yang dibuka pengguna. Koneksi email dibuat langsung dari mesin/container aplikasi ke penyedia SMTP melalui koneksi keluar.

## Daftar isi

- [Cara kerja](#cara-kerja)
- [Lokasi `app.url`](#lokasi-appurl)
- [Informasi yang perlu disiapkan dari penyedia relay](#informasi-yang-perlu-disiapkan-dari-penyedia-relay)
- [Setup untuk Docker Compose](#setup-untuk-docker-compose)
- [Setup PHP lokal/non-Docker](#setup-php-lokalnon-docker)
- [Pengaturan Cloudflare](#pengaturan-cloudflare)
- [Tes pengiriman](#tes-pengiriman)
- [Pemecahan masalah](#pemecahan-masalah)
- [Keamanan dan catatan operasional](#keamanan-dan-catatan-operasional)

## Cara kerja

1. Pengguna meminta reset kata sandi dari halaman **Lupa Kata Sandi**.
2. VELORA membuat token acak, menyimpan hash token di tabel `password_reset`, dan membatalkan token lama untuk email tersebut.
3. Aplikasi membuat tautan menggunakan `app.url`, lalu mengirimkannya melalui SMTP.
4. Pengguna membuka tautan dan membuat kata sandi baru. Token hanya berlaku sekali dan kedaluwarsa sesuai `app.reset_token_minutes` (default 60 menit).

Jika pengiriman email gagal, token yang baru dibuat dibatalkan dan detail kegagalan dicatat ke error log PHP. Respons ke browser tetap umum agar tidak membocorkan apakah alamat email terdaftar.

## Lokasi `app.url`

`app.url` adalah **alamat publik utama VELORA yang dibuka pengguna**, bukan alamat IP/container origin. Dengan Cloudflare, isi dengan domain HTTPS yang digunakan untuk membuka aplikasi.

Contoh:

```text
https://reservasi.domain-anda.com
```

Jangan isi dengan:

```text
http://localhost
http://velora-web:80
https://reservasi.domain-anda.com/halaman-lain
```

Isi origin saja: protokol (`https://`), hostname, dan port jika memang nonstandar. Jangan tambahkan path, query string, fragment, username, atau password. Slash terakhir boleh ada; konfigurasi akan menghapusnya.

VELORA membentuk tautan reset seperti:

```text
https://reservasi.domain-anda.com/?page=sandi-baru&token=...
```

### Jika menggunakan Docker Compose

`config/config.example.php` membaca `app.url` dari environment `VELORA_APP_URL`. Saat membangun image, `Dockerfile` menyalin file contoh menjadi `config/config.php`; karena itu konfigurasi produksi container diberikan melalui environment service `web`.

Contoh deklarasi di bagian `environment:` service `web` pada `compose.yaml`:

```yaml
      VELORA_APP_URL: "${VELORA_APP_URL}"
      VELORA_APP_DEBUG: "false"
      VELORA_SMTP_ENABLED: "${VELORA_SMTP_ENABLED}"
      VELORA_SMTP_HOST: "${VELORA_SMTP_HOST}"
      VELORA_SMTP_PORT: "${VELORA_SMTP_PORT}"
      VELORA_SMTP_ENCRYPTION: "${VELORA_SMTP_ENCRYPTION}"
      VELORA_SMTP_USERNAME: "${VELORA_SMTP_USERNAME}"
      VELORA_SMTP_PASSWORD: "${VELORA_SMTP_PASSWORD}"
      VELORA_SMTP_FROM_EMAIL: "${VELORA_SMTP_FROM_EMAIL}"
      VELORA_SMTP_FROM_NAME: "${VELORA_SMTP_FROM_NAME}"
      VELORA_SMTP_TIMEOUT: "${VELORA_SMTP_TIMEOUT}"
      VELORA_SMTP_VERIFY_PEER: "${VELORA_SMTP_VERIFY_PEER}"
```

Compose yang ada di repository belum meneruskan variabel SMTP tersebut. Tambahkan deklarasi ini secara manual atau atur environment melalui pengelola deployment/secret yang Anda pakai. Contoh di atas hanya menunjukkan tambahan pada service web; jangan mengganti pengaturan database yang sudah ada.

Compose membaca variabel `${...}` dari environment proses atau file `.env`/`--env-file`. Untuk menghindari penyimpanan rahasia di repository, simpan file environment di luar folder project, misalnya `C:\secrets\velora.env`, lalu jalankan:

```powershell
docker compose --env-file "C:\secrets\velora.env" up -d --build
```

Contoh isi file `C:\secrets\velora.env`:

```dotenv
VELORA_APP_URL=https://reservasi.domain-anda.com
VELORA_APP_DEBUG=false

VELORA_SMTP_ENABLED=true
VELORA_SMTP_HOST=host-smtp-dari-penyedia
VELORA_SMTP_PORT=587
VELORA_SMTP_ENCRYPTION=tls
VELORA_SMTP_USERNAME=username-smtp
VELORA_SMTP_PASSWORD=password-atau-api-key-smtp
VELORA_SMTP_FROM_EMAIL=no-reply@domain-anda.com
VELORA_SMTP_FROM_NAME=VELORA
VELORA_SMTP_TIMEOUT=15
VELORA_SMTP_VERIFY_PEER=true
```

Ganti semua nilai contoh dengan data dari penyedia SMTP. Pastikan file rahasia tersebut berada di luar repository, tidak diunggah ke Git, dan akses file dibatasi. `--env-file` menyediakan nilai untuk substitusi Compose; deklarasi pada `environment:` di atas yang meneruskannya ke container PHP.

Setelah environment berubah, container perlu dibuat ulang agar mendapat nilai terbaru:

```powershell
docker compose --env-file "C:\secrets\velora.env" up -d --build
```

### Jika PHP dijalankan langsung di Windows (non-Docker)

Edit file lokal `config/config.php` di bagian `app` dan `smtp`. Jangan taruh kredensial di `config/config.example.php`; file contoh digunakan sebagai template dan dapat dibagikan.

```php
'app' => [
    'name'     => 'VELORA',
    'url'      => 'https://reservasi.domain-anda.com',
    'timezone' => 'Asia/Jakarta',
    'debug'    => false,
    'session_idle_minutes' => 30,
    'reset_token_minutes'  => 60,
],
'smtp' => [
    'enabled'     => true,
    'host'        => 'host-smtp-dari-penyedia',
    'port'        => 587,
    'encryption'  => 'tls',
    'username'    => 'username-smtp',
    'password'    => 'password-atau-api-key-smtp',
    'from_email'  => 'no-reply@domain-anda.com',
    'from_name'   => 'VELORA',
    'timeout'     => 15,
    'verify_peer' => true,
],
```

`config/config.php` sudah dimasukkan ke `.gitignore`. Jangan menghapus pengecualian itu atau mengomit file yang berisi password SMTP.

## Informasi yang perlu disiapkan dari penyedia relay

Di dashboard penyedia email, cari bagian **SMTP**, **SMTP relay**, atau **transactional email**. Siapkan:

| Informasi | Dipetakan ke konfigurasi |
|---|---|
| SMTP hostname/server | `VELORA_SMTP_HOST` / `smtp.host` |
| Port | `VELORA_SMTP_PORT` / `smtp.port` |
| Jenis keamanan koneksi | `VELORA_SMTP_ENCRYPTION` / `smtp.encryption` |
| SMTP username/login | `VELORA_SMTP_USERNAME` / `smtp.username` |
| SMTP password, app password, atau SMTP key | `VELORA_SMTP_PASSWORD` / `smtp.password` |
| Alamat pengirim yang diverifikasi | `VELORA_SMTP_FROM_EMAIL` / `smtp.from_email` |
| Nama pengirim | `VELORA_SMTP_FROM_NAME` / `smtp.from_name` |

> Gunakan password khusus SMTP, app password, atau API key yang diterbitkan penyedia—bukan password utama akun email. Beberapa penyedia mensyaratkan verifikasi domain/pengirim atau konfigurasi SPF, DKIM, dan DMARC sebelum email dapat dikirim dengan baik.

### Mode koneksi yang didukung

| `encryption` | Port yang umum | Cara kerja |
|---|---:|---|
| `tls` | 587 | Koneksi SMTP biasa lalu upgrade memakai STARTTLS. Direkomendasikan jika relay menyediakan port ini. |
| `ssl` | 465 | TLS aktif sejak koneksi dibuka (implicit TLS). |
| `none` | 25 atau port lokal | Tanpa enkripsi. Hanya untuk relay lokal/private tanpa autentikasi; jangan gunakan untuk kredensial SMTP. |

Mailer native ini mendukung autentikasi SMTP **LOGIN** dan **PLAIN** jika ditawarkan server setelah EHLO. Jika relay tidak menawarkan keduanya, koneksi akan gagal dan perlu relay/metode yang kompatibel.

## Pengaturan Cloudflare

Bagian ini mengasumsikan hostname publik Cloudflare sudah diarahkan ke aplikasi, misalnya lewat Cloudflare Tunnel atau proxy DNS.

- Tetapkan `VELORA_APP_URL` ke hostname publik HTTPS yang sama persis dengan URL yang digunakan pengguna. Cloudflare Tunnel boleh meneruskan HTTPS publik ke origin lokal HTTP; `app.url` tetap menggunakan `https://` publik.
- Pastikan halaman lupa-sandi dan tautan `/?page=sandi-baru&token=...` dapat dibuka tanpa pengguna harus login terlebih dahulu.
- Jika Cloudflare Access melindungi domain, atur kebijakan agar pengguna yang belum login tetap dapat mencapai halaman reset. Jika tidak, tautan email akan berhenti di halaman autentikasi Access.
- Untuk aplikasi PHP dinamis, jangan cache halaman dan endpoint autentikasi/reset. Pastikan query string `page` dan `token` tidak dihapus atau diubah oleh Redirect Rules, Cache Rules, atau konfigurasi Tunnel.
- Cloudflare tidak mengirim email untuk aplikasi ini. Izinkan koneksi **keluar** dari host/container ke host SMTP dan port yang dipilih (biasanya TCP 587 atau 465). Tidak perlu membuka port SMTP masuk dari internet ke VELORA.
- Gunakan sertifikat valid dan mode HTTPS Cloudflare yang sesuai untuk origin. `app.url` harus tetap domain publik, bukan URL origin internal.

## Tes pengiriman

### 1. Pastikan konfigurasi masuk ke container

Jalankan dari folder yang berisi `compose.yaml`:

```powershell
docker compose exec web php -r "var_dump(extension_loaded('openssl'), getenv('VELORA_SMTP_ENABLED'), getenv('VELORA_APP_URL'), getenv('VELORA_SMTP_HOST'), getenv('VELORA_SMTP_PORT'));"
```

Hasil yang diharapkan: OpenSSL `bool(true)`, SMTP aktif (`string(4) "true"`), URL publik HTTPS, hostname relay, dan port yang benar. Perintah ini tidak menampilkan password.

Jika menggunakan PHP non-Docker, periksa modul OpenSSL menggunakan executable PHP yang dipakai web server, misalnya:

```powershell
C:\xampp\php\php.exe -m | Select-String openssl
```

### 2. Tes lewat alur aplikasi

1. Buka `https://reservasi.domain-anda.com/?page=lupa-sandi`.
2. Masukkan alamat email yang terdaftar dan aktif di database.
3. Aplikasi menampilkan respons umum bahwa instruksi reset diproses/dikirim.
4. Periksa inbox dan folder spam. Klik tautan yang domainnya harus sama dengan `VELORA_APP_URL`.
5. Buat password baru. Coba gunakan kembali tautan yang sama; token harus sudah tidak berlaku.

Untuk memantau error:

```powershell
docker compose logs --tail=100 web
```

Untuk PHP non-Docker, periksa error log PHP/Apache sesuai konfigurasi server.

## Pemecahan masalah

| Gejala | Kemungkinan penyebab dan tindakan |
|---|---|
| Endpoint memberi 503 tentang konfigurasi tautan reset | `VELORA_SMTP_ENABLED=true`, tetapi `VELORA_APP_URL` kosong atau bukan URL absolut `http://`/`https://`. Isi URL domain publik tanpa path/query. |
| `getenv(...)` kosong di container | Variabel ada di file env tetapi belum ditambahkan di `environment:` service `web`, atau container belum dibuat ulang. Jalankan ulang `docker compose ... up -d --build`. |
| `Koneksi SMTP gagal` / timeout | Host/port salah, DNS container bermasalah, port keluar diblokir provider/firewall/hosting, atau alamat relay tidak dapat dijangkau. |
| `Negosiasi TLS SMTP gagal` | Port dan mode keamanan tidak cocok. Coba pasangan sesuai dashboard relay: umumnya 587 + `tls`, atau 465 + `ssl`. |
| SMTP menolak permintaan, misalnya kode 535 | Username/password salah, password akun utama digunakan, SMTP belum diaktifkan, atau penyedia mensyaratkan API key/app password. |
| Server tidak menawarkan autentikasi yang didukung | Relay tidak mengiklankan AUTH LOGIN/PLAIN. Periksa pengaturan penyedia atau gunakan relay yang mendukung metode tersebut. |
| Pengirim ditolak | `from_email` belum diverifikasi/diizinkan pada akun SMTP atau domain belum diverifikasi. |
| Email tidak terlihat | Periksa spam, log aplikasi, dashboard aktivitas relay, batas kuota, SPF/DKIM/DMARC, dan apakah provider menerima pesan. |
| Tautan mengarah ke localhost/origin internal | Nilai `VELORA_APP_URL` yang berjalan di container belum diganti menjadi domain HTTPS publik Cloudflare. |
| Tautan menampilkan halaman Cloudflare Access | Izinkan akses anonim pada rute reset atau sesuaikan kebijakan Access agar penerima email dapat memakai tautan. |

## Keamanan dan catatan operasional

- Aktifkan SMTP dengan `VELORA_SMTP_ENABLED=true` hanya setelah host, port, kredensial, `from_email`, dan `app.url` valid.
- Pada deployment online, set `VELORA_APP_DEBUG=false`. Dalam mode debug tanpa SMTP, aplikasi dapat mengembalikan tautan reset langsung ke browser untuk demo; jangan mengandalkan mode tersebut di produksi.
- Pertahankan `VELORA_SMTP_VERIFY_PEER=true`. Jangan mematikan verifikasi sertifikat kecuali untuk diagnosis sementara pada relay self-signed yang Anda kendalikan.
- Lindungi file environment/kredensial. Jangan commit password, SMTP key, atau app password ke Git dan jangan menaruhnya di dokumentasi.
- Pengiriman SMTP perlu koneksi keluar dari runtime PHP. Cloudflare Tunnel bukan proxy SMTP untuk konfigurasi ini.
- Nilai relay di panduan adalah contoh format. Ambil host dan kredensial aktual dari dashboard penyedia email Anda.

## Implementasi terkait

- `config/config.example.php`: pemetaan `VELORA_APP_URL` dan `VELORA_SMTP_*`.
- `config/config.php`: konfigurasi lokal non-Docker (tidak dikomit).
- `includes/mail.php`: transport SMTP native PHP dan email reset.
- `includes/helpers.php`: validasi dan pembentukan URL absolut dari `app.url`.
- `api/auth.php`: pembuatan token, invalidasi token lama, pengiriman email, dan pencatatan error.
