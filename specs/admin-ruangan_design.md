# Pengelolaan Ruangan Admin

## Cakupan
- Admin mengelola daftar, data, foto, ketersediaan, serta aktivasi ruangan.
- `room.status` tetap menyimpan Tersedia/Tidak Tersedia/Maintenance; `room.aktif` memisahkan Nonaktif.
- Jam pemesanan tetap 08.00–17.00 tanpa pembatasan hari. Tampilan Admin menjelaskannya, bukan mengeditnya.
- Kapasitas tata letak disimpan per ruangan; kapasitas global mengikuti kapasitas layout tertinggi. Form booking User tetap memakai kapasitas global.
- Perubahan ketersediaan menampilkan booking Disetujui yang masih akan/sedang berlangsung. Admin dapat lanjut setelah membaca peringatan; tautan membuka kalender dengan filter ruangan.
- Foto maksimal enam per ruangan dan 2 MB per foto, mengikuti aturan upload proyek.
- Nilai luas/fasilitas hasil migrasi demo ditandai belum diverifikasi sampai Admin mengonfirmasi saat menyimpan.

## Data dan alur
- Migrasi aditif menambah status aktif, kapasitas layout, ketentuan vendor, waktu audit, galeri foto, dan log perubahan.
- Formulir dan endpoint hanya untuk Admin; endpoint memerlukan POST, sesi aktif, token CSRF, validasi server, dan query PDO terparameterisasi.
- Nonaktif menyembunyikan ruangan dari katalog dan mencegah booking baru tanpa mengubah booking/riwayat lama.
- Tarif baru tidak mengubah snapshot tarif booking yang sudah dibuat.
- Foto disimpan dengan helper MIME dan nama acak yang tersedia; file baru dibersihkan bila transaksi DB gagal.

## Verifikasi
- Lint seluruh PHP yang berubah, pemeriksaan migrasi, dan smoke test daftar/tambah/edit/status/aktivasi untuk Admin.
- Pastikan User tidak melihat ruangan nonaktif dan booking baru ditolak untuk ruangan nonaktif; Superadmin/User tidak dapat mengakses halaman atau endpoint pengelolaan.
