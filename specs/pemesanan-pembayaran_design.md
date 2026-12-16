# Fitur: Pemesanan Multi-Durasi dan Pembayaran QRIS Simulasi

## Keputusan dan batas cakupan

- Pengguna mengajukan pemesanan berstatus `Menunggu`; pembayaran hanya dapat dimulai setelah Admin mengubah status menjadi `Disetujui`.
- Layar Admin/CMS tidak ditambahkan. Persetujuan berasal dari proses Admin di luar fitur ini.
- Tarif Per Jam memakai `harga_per_jam × jumlah jam`; Half-Day memakai tarif per sesi; Full-Day dan Multi-Hari memakai tarif per hari. Nilai yang belum disediakan pengelola tetap `NULL` dan tidak ditebak.
- Diskon Revisi 4 hanya mengurangi sewa: Per Jam minimal 4 jam 5%, Full-Day 10%, Multi-Hari 3–6 hari 10%, dan Multi-Hari 7 hari 15%. Diskon tidak bertumpuk.
- Add-on bertarif dan opsi yang belum memiliki harga final disimpan sebagai snapshot; opsi tanpa harga final menunggu penawaran Admin. Biaya layanan berasal dari `app_setting` dan bernilai Rp0 secara default.
- Aturan sementara untuk demo: jam operasional 08.00–17.00, durasi 1–8 jam, pemesanan H-1 sampai 30 hari, tenggat pembayaran 24 jam sejak disetujui atau waktu mulai (mana yang lebih awal).
- QRIS sepenuhnya simulasi: kode QR membuka URL HTTPS publik aplikasi dan tidak memindahkan uang.

## Persyaratan

- Pengunjung yang mengirim pemesanan tanpa login diminta masuk; draf disimpan di sesi dan setelah login pengunjung kembali ke detail ruangan untuk melanjutkan.
- Pengguna aktif hanya dapat mengirim permintaan setelah memeriksa ringkasan jadwal dan biaya.
- Untuk permintaan valid, server menghitung harga dari database, menyimpan snapshot tarif dan total, lalu membuat pemesanan berstatus `Menunggu`.
- Daftar dan detail pemesanan hanya menampilkan data milik pengguna yang sedang masuk.
- Pembayaran QRIS tersedia hanya untuk pemesanan berstatus `Disetujui` dan belum lunas.
- Saat pembayaran dimulai, sistem membuat token QR acak dan menampilkan halaman QRIS tersendiri.
- Token valid yang dikonfirmasi sebelum tenggat mengubah status pembayaran menjadi `Lunas` secara atomik.
- Setelah tenggat tanpa pembayaran, sistem membatalkan pemesanan dan menolak pembayaran berikutnya.
- Invoice yang dicetak menampilkan snapshot harga, status terkini, kode pemesanan, dan durasi.

## Arsitektur

### Antarmuka

- Form Per Jam, Half-Day, Full-Day, dan Multi-Hari tersedia di halaman detail ruangan. Tarif yang belum tersedia ditampilkan nonaktif; pratinjau hanya informatif dan server menghitung ulang harga akhir.
- Multi-Hari berdurasi 2–7 hari kalender inklusif. Semua tanggal mulai/akhir wajib berada dalam jendela H-1 hingga H+30.
- Add-on, paket konsumsi, vendor luar, permintaan add-on khusus, dan corkage fee disimpan sebagai item pemesanan; item tanpa tarif final menahan pembuatan tagihan.
- Dashboard menyediakan daftar pemesanan, filter sederhana, status pembayaran, detail, dan pembatalan yang memenuhi aturan.
- Halaman QRIS tersendiri menyediakan hitung mundur, simulasi pembayaran, pembaruan status otomatis, dan cetak invoice.
- QR dibuat secara lokal tanpa layanan pihak ketiga. Kamera perangkat lain dapat membuka halaman simulasi melalui tautan HTTPS publik.
- Seluruh teks antarmuka berbahasa Indonesia; layout responsif, menggunakan token CSS yang ada, serta menyediakan kondisi kosong dan galat.

### Backend dan database

- Semua halaman baru didaftarkan melalui daftar putih route di `index.php`.
- `api/pemesanan.php` menangani pembuatan dan pembatalan pemesanan, inisiasi pembayaran, pembacaan status, serta simulasi pembayaran.
- Migrasi SQL aditif menambahkan snapshot tarif/diskon/biaya, katalog add-on dan konsumsi, konfigurasi biaya layanan, waktu persetujuan, data pembayaran, hash token QR, dan log perubahan status.
- Server memvalidasi biaya, kepemilikan, kapasitas, waktu, status ruangan, benturan dengan pemesanan `Disetujui`, dan tenggat pembayaran.
- Perubahan status pembayaran dan pemesanan berlangsung dalam transaksi dengan penguncian baris terkait. Nominal tidak pernah diterima dari browser.
- Kedaluwarsa diperiksa pada setiap pembacaan atau aksi terkait dan selama polling halaman aktif. Tanpa worker/cron, status tidak diperbarui sampai ada request berikutnya.

### Keamanan

- Perubahan melalui akun memerlukan sesi aktif dan CSRF. Simulasi QR publik memerlukan token acak dan CSRF, tetapi tidak memerlukan login.
- Halaman dan endpoint data pengguna memeriksa kepemilikan pemesanan.
- Token QR memiliki entropi tinggi; database hanya menyimpan hash. Token berumur pendek, sekali pakai, dan tidak menggunakan ID berurutan sebagai otorisasi.
- GET tidak mengubah status pembayaran. Konfirmasi simulasi menggunakan POST dan memeriksa token, tenggat, serta status pemesanan secara atomik.
- Tujuan setelah login dibentuk ulang oleh server dari ID ruangan pada draf sesi; tidak menerima URL redirect dari browser.
- Seluruh output dinamis di-escape, seluruh SQL memakai prepared statement, dan respons galat tidak mengekspos token atau detail internal.

## Rencana implementasi

- [x] Tambahkan migrasi skema pembayaran/varian dan dokumentasikan cara menjalankannya tanpa reset database.
- [x] Tambahkan helper validasi durasi, tanggal, harga, stok add-on, permintaan penawaran, snapshot, status/tenggat, dan transaksi pembayaran.
- [x] Tambahkan endpoint ber-CSRF untuk membuat atau membatalkan pemesanan, memulai pembayaran, membaca status, dan menyimulasikan pembayaran.
- [x] Tambahkan halaman daftar, detail, konfirmasi pemesanan, QRIS, dan simulasi QR melalui daftar putih route.
- [x] Sambungkan CTA detail ruangan, alur kembali setelah login, sidebar, dan dashboard.
- [x] Tambahkan QR lokal, invoice cetak, tampilan responsif, dan aksesibilitas.
- [x] Jalankan lint PHP dan pemeriksaan whitespace/diff.
- [ ] Masukkan tarif sesi/harian yang disetujui pengelola; tarif saat ini belum tersedia untuk ruangan demo.
- [ ] Jalankan migrasi dan uji alur Per Jam, sesi/harian, stok, penawaran, pembayaran, kedaluwarsa, serta akses lintas pengguna pada database demo. QR perlu dipindai dengan perangkat nyata sebelum dinyatakan tervalidasi.

## Pemeriksaan penerimaan

- Pengunjung kembali ke detail ruangan setelah login dengan draf yang sama; pemesanan baru dibuat setelah ringkasan dikonfirmasi.
- Harga yang dihitung server tidak dapat dimanipulasi dengan mengubah request browser.
- Pemesanan berstatus `Menunggu`, `Ditolak`, `Dibatalkan`, atau pembayaran `Lunas` tidak dapat dibayar ulang atau diubah melalui aksi pembayaran yang tidak sah.
- Pengguna lain tidak dapat membaca, membatalkan, atau membayar pemesanan tersebut.
- Konfirmasi QR yang kedaluwarsa, digunakan ulang, atau terkait pemesanan tidak valid ditolak.
- Invoice mencetak total snapshot, status, kode pemesanan, dan rincian durasi dengan benar.
