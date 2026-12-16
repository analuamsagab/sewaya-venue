# Fitur: Pengaturan Profil

## Persyaratan

- Saat akun User/Admin/Superadmin aktif, sistem menampilkan informasi akun milik sesi tersebut.
- User dapat mengubah nama, email, nomor telepon, serta mengelola foto profil opsional.
- User dapat memilih foto dari perangkat, mengambil foto melalui pratinjau kamera, mengulang pengambilan, atau menghapus foto.
- Semua role dapat mengubah informasi akun dan kata sandi, serta mengonfirmasi logout.
- Kata sandi baru maksimal 72 byte, minimal 8 karakter, memuat huruf besar dan kecil, serta angka atau simbol. Aturan yang sama berlaku saat registrasi dan reset kata sandi.
- Perubahan profil Admin/Superadmin dicatat sebagai aktivitas tanpa menyimpan kata sandi, hash, atau konten foto.

## Keputusan dan batas cakupan

- Foto profil hanya tersedia bagi User karena hanya FR-038 dan desain Profil User yang mensyaratkannya; Admin/Superadmin tetap mendapat inisial/avatar fallback.
- Unggahan foto mengikuti batas aplikasi maksimal 2 MB, bukan keterangan 5 MB pada ekspor desain. MIME yang diterima untuk foto profil adalah JPEG dan PNG.
- Kamera memakai `getUserMedia()` setelah tindakan eksplisit pengguna; gambar hasil capture dikirim melalui alur upload yang sama.
- Logout tetap memakai endpoint CSRF yang ada, tetapi dipicu setelah konfirmasi.
- Audit log backend baru mencatat perubahan data/kata sandi oleh Admin/Superadmin. Antarmuka Activity Log umum tetap di luar cakupan.
- Tidak ada verifikasi email, penghapusan akun, pengelolaan sesi perangkat lain, atau penggunaan foto demo pada ekspor.

## Arsitektur

### Antarmuka

- Tambahkan halaman Profil, Ubah Informasi, Ubah Kata Sandi, dan konfirmasi berhasil melalui whitelist `index.php`.
- Tambahkan dialog kelola foto dengan pemilih berkas, pratinjau kamera langsung, capture/ulang, hapus, serta status izin/gagal kamera.
- Tambahkan dialog konfirmasi logout pada tombol sesi; tautan akun di sidebar/topbar membuka Profil.
- Avatar menggunakan foto tersimpan bagi User atau inisial dinamis; seluruh UI berbahasa Indonesia, responsif, dan memakai token CSS.

### Backend dan database

- Migrasi aditif menambahkan `users.foto_profil` nullable dan tabel `activity_log`; tidak menghapus/mengubah riwayat akun.
- `api/profil.php` memproses perubahan informasi, kata sandi, upload foto, dan hapus foto. Semua aksi memakai POST, sesi aktif, CSRF, prepared statement, dan ID akun dari sesi.
- Perubahan email/telepon memvalidasi format, batas panjang, normalisasi nomor, dan duplikasi selain akun sendiri.
- Foto hanya menerima MIME JPEG/PNG terverifikasi oleh `finfo` dan gambar valid; nama acak dan ekstensi berasal dari MIME. Foto lama dihapus setelah update database berhasil.
- Perubahan profil Admin/Superadmin dicatat atomik bersama perubahan data. Log menyimpan aktor, aksi, waktu, dan field yang berubah; tidak menyimpan rahasia.
- Validasi kekuatan kata sandi dipakai bersama oleh endpoint registrasi, reset, dan profil; UI memberi umpan balik tanpa menggantikan validasi server.

### Keamanan

- Seluruh endpoint membatasi aksi ke akun sesi sendiri; role selain User ditolak untuk endpoint foto.
- Semua perubahan memakai CSRF; data teks di-escape saat dirender; SQL memakai prepared statement.
- Kata sandi diverifikasi dengan `password_verify()` dan disimpan dengan `password_hash()`; kata sandi saat ini tidak pernah ditulis ke log.
- Upload membatasi ukuran, MIME aktual, format, nama berkas, serta lokasi penghapusan ke folder profil yang diizinkan.
- Kamera hanya aktif setelah klik, berhenti saat dialog ditutup/halaman ditinggalkan, dan galat izin/perangkat dijelaskan.

## Rencana implementasi

- [x] Tambahkan migrasi `007_profil.sql` dan catatan urutan migrasi.
- [x] Tambahkan helper profil, avatar/inisial, kebijakan kata sandi bersama, dan audit Admin/Superadmin.
- [x] Tambahkan endpoint profil dengan validasi data, perubahan sandi, upload/hapus foto, dan autentikasi.
- [x] Tambahkan halaman profil serta halaman informasi, sandi, dan keberhasilan.
- [x] Sambungkan sidebar/topbar, dialog logout, pengelolaan foto, dan capture kamera.
- [x] Samakan validasi UI/server pada registrasi, reset, dan ubah sandi.
- [x] Terapkan migrasi aditif tanpa reset data; lint PHP/JavaScript dan smoke test halaman untuk ketiga role.

## Pemeriksaan penerimaan

- Ketiga role hanya melihat dan mengubah data akun sendiri; nama/email baru langsung tercermin di sesi dan navigasi.
- Email/telepon duplikat, invalid, atau terlalu panjang ditolak dengan pesan terkait.
- Kata sandi salah, tidak sesuai kebijakan, atau konfirmasi berbeda ditolak; sandi valid dapat dipakai login.
- User dapat mengunggah JPEG/PNG valid maksimal 2 MB, mengganti, menghapus, dan mengambil foto lewat kamera; berkas palsu, tipe lain, dan ukuran berlebih ditolak.
- Admin/Superadmin menghasilkan audit untuk perubahan profil tanpa menyimpan kata sandi atau isi foto.
- Logout dapat dibatalkan; logout yang dikonfirmasi memakai endpoint lama dan mengakhiri sesi.
- Migrasi dapat dijalankan berulang dan tidak menghapus data.
