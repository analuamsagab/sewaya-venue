# Fitur: Pusat Pelaporan dan Denda

## Batas cakupan dan keputusan

- Mencakup User dan alur Admin minimum: membuat, membaca, menangani laporan, menetapkan denda manual, dan mencatat pembayaran denda simulasi.
- User dapat melaporkan Kerusakan, Kebersihan, Ketidaksesuaian Informasi, Pelayanan, dan Kehilangan. Admin dapat membuat laporan Kerusakan, Kehilangan, Keterlambatan, dan Pelanggaran terhadap pemesan.
- Bukti wajib untuk Kerusakan. Kerusakan, Kehilangan, dan Keterlambatan harus terhubung dengan satu pemesanan; laporan Admin selalu terhubung dengan pemesanan. Berkas bukti disimpan di `velora-private/laporan` di luar document root.
- User hanya dapat membaca laporan yang ia kirim atau laporan Admin yang ditujukan kepadanya. Admin dapat menangani seluruh laporan.
- Denda hanya dapat ditetapkan Admin pada laporan Admin setelah pelanggaran dikonfirmasi terbukti; nominal dan alasan wajib diisi. Denda keterlambatan tidak dihitung otomatis karena tarif/kebijakan final belum tersedia.
- Status laporan bergerak maju dari Menunggu ke Diproses ke Selesai. Penyelesaian mewajibkan hasil tindak lanjut.
- Pembayaran denda QRIS merupakan simulasi dan terpisah sepenuhnya dari status pembayaran/pemesanan. Denda Lunas tidak dapat dikembalikan.
- Tidak menambahkan rating, kategori laporan lain, tarif denda default, ataupun layar CMS lainnya.

## Rancangan teknis

### Antarmuka

- Halaman Pusat Pelaporan & Denda menampilkan pintasan buat laporan, daftar/tindak lanjut, dan daftar denda.
- Form User dan Admin menampilkan kategori sesuai role, pemesanan terkait, tanggal kejadian, deskripsi, dan unggah bukti.
- Daftar laporan menyediakan filter status dan akses detail/timeline. Detail User menampilkan bukti lewat endpoint terotorisasi; detail Admin menambahkan perubahan status, tindak lanjut, laporan Admin, dan penetapan denda.
- User dapat membuka rincian denda, membuat QRIS simulasi, dan melihat hasil Lunas. Admin mendapat daftar denda termasuk pengguna yang ditagih.
- Semua teks Indonesia, responsive, memakai token warna/font/radius yang ada, tanpa gambar ekspor sebagai konten UI.

### Backend dan data

- Migrasi aditif `005_pelaporan_denda.sql` menambah tabel laporan, log tindak lanjut, denda, dan log status denda.
- `api/pelaporan.php` mengelola pembuatan laporan, pembaruan Admin, penetapan denda, inisiasi QRIS, dan konfirmasi QRIS.
- Halaman baru didaftarkan lewat whitelist `index.php`; pemilihan data laporan selalu dibatasi role dan kepemilikan di server.
- Semua mutasi memerlukan CSRF dan prepared statements. Upload menggunakan pemeriksaan MIME/ukuran yang ada; file bukti hanya disajikan melalui endpoint yang memeriksa akses.
- Token QR acak 256-bit disimpan sebagai hash, berumur pendek, sekali pakai, dan konfirmasi pembayaran mengunci baris denda di dalam transaksi.
- Status/tindakan laporan dan denda memiliki log aktor, waktu, dan catatan. Pembayaran denda tidak menyentuh tabel/status booking payment.

## Rencana implementasi

- [x] Tetapkan cakupan, validasi kategori/kaitan pemesanan, transisi status, dan kontrol keamanan.
- [x] Tambahkan migrasi skema dan instruksi penerapan tanpa reset database.
- [x] Implementasikan endpoint laporan, tindak lanjut Admin, penetapan denda, dan QRIS denda.
- [x] Implementasikan Pusat Pelaporan, form, daftar/detail, denda, dan hasil QRIS.
- [x] Sambungkan sidebar, tombol pada detail pemesanan, dan tautan pascapembayaran booking.
- [x] Tambahkan styling responsif dan dukungan unggah aman di formulir AJAX.
- [x] Jalankan lint PHP/JavaScript, smoke test endpoint/role, dan verifikasi migrasi/query database.
- [ ] Uji visual responsif di browser; `agent-browser` tidak tersedia di lingkungan ini.

## Kriteria penerimaan

- Pengguna lintas akun tidak dapat membuat laporan atas pemesanan orang lain, melihat laporan orang lain, atau melihat bukti yang tidak berhak.
- Kategori dan kewajiban pemesanan/bukti divalidasi server, bukan hanya browser.
- Admin tidak dapat memundurkan status; Selesai tanpa hasil tindak lanjut ditolak.
- Denda membutuhkan bukti pelanggaran, nominal positif, dan alasan; hanya pengguna yang ditagih dapat memulai pembayaran.
- QRIS kedaluwarsa, salah, atau dipakai ulang ditolak; konfirmasi sukses mencatat Lunas sekali dan tidak mengubah status pembayaran booking.
- Seluruh halaman baru memakai route whitelist, seluruh keluaran dinamis di-escape, semua SQL parameterized.
