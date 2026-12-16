# Implementasi Fitur Evaluasi Admin

## Cakupan

- Kelola laporan, tindak lanjut, penetapan denda, dan pencatatan pembayaran denda.
- Tampilkan tagihan pemesanan beserta status dan riwayat secara baca-saja.
- Kelola nama merchant/gambar QRIS; transaksi pemesanan tetap berupa simulasi.
- Tampilkan ringkasan, riwayat, dan detail rating tanpa mengubah ulasan.
- Gabungkan log Admin dan Sistem dari tabel aktivitas serta log domain yang sudah ada.
- Gunakan alur profil dan keamanan akun yang sudah tersedia.

## Keputusan produk

- Kategori laporan Kehilangan hanya tersedia bagi Admin.
- Pembayaran denda dicatat Admin setelah diterima; User tidak menyelesaikan simulasi denda.
- Denda keterlambatan memakai `harga_per_jam_snapshot`; durasi setelah toleransi 15 menit dibulatkan ke atas. Data lama tanpa snapshot tidak dihitung memakai tarif ruangan terkini.
- QRIS yang diunggah tampil sebagai gambar; aksi simulasi pembayaran pemesanan tetap terpisah dan tidak mengubah alur QR dinamis.

## Data dan keamanan

- `app_setting` menyimpan merchant dan path gambar; tagihan baru menyimpan snapshot gambar QRIS dan merchant.
- Log status yang ada tetap menjadi sumber riwayat pembayaran/pemesanan/laporan/denda; tidak menghapus atau menulis ulang log lama.
- Semua mutasi Admin memerlukan sesi Admin dan CSRF; query memakai prepared statements dan keluaran di-escape.
- Gambar QRIS divalidasi MIME/ukuran 2 MB dan diberi nama acak.
- Status pembayaran tagihan pemesanan tidak dapat diubah dari layar Admin.
