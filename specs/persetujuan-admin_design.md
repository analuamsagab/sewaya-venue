# Persetujuan Pemesanan Admin

## Cakupan dan keputusan

- Admin dan Superadmin masuk ke dashboard khusus role masing-masing. Dashboard Admin merangkum operasional pemesanan; Dashboard Superadmin merangkum akun dan aktivitas yang sudah tercatat. Dashboard User tidak berubah.
- Modul pengelolaan Admin/Superadmin yang belum tersedia tetap nonaktif; Dashboard hanya menampilkan ringkasan dari data yang benar-benar ada.
- Admin dapat melihat daftar, detail, riwayat keputusan, memeriksa jadwal, menyetujui, atau menolak pemesanan. Kalender jadwal bersifat baca-saja.
- Permintaan yang memuat add-on tetap Menunggu sampai Admin meninjau/menetapkan harga semua add-on yang dipilih. Admin dapat menetapkan harga per unit pada detail persetujuan, termasuk mengoreksi nilai katalog demo.
- Paket konsumsi yang dipilih tetapi belum bertarif wajib diberi harga per porsi; corkage wajib ditetapkan jika vendor luar dipilih dan tarif ruangan belum tersedia. Biaya jasa vendor luar dibayar User langsung kepada vendor dan tidak masuk tagihan VELORA.
- Penetapan harga dan persetujuan dilakukan dalam satu tindakan Admin. Harga item dan total final disimpan sebagai snapshot saat persetujuan; User melihat jumlah tersebut sebelum memulai QRIS. Tidak ada langkah penawaran/penerimaan terpisah.
- Sewa, diskon, dan komponen yang sudah memiliki snapshot tetap dipertahankan. Tagihan `booking_payment` hanya terbentuk sesudah status Disetujui dan seluruh opsi billable final.
- Saat persetujuan, sistem memeriksa ulang status ruangan, jadwal tumpang tindih (termasuk multi-hari), peserta/porsi, izin vendor luar, dan stok add-on. Pemesanan Menunggu tidak mengunci jadwal atau stok. Pemesanan Menunggu lain yang bentrok setelah persetujuan otomatis Ditolak dengan aktor Sistem.
- Penolakan mewajibkan alasan. Persetujuan diblokir tetap dapat ditolak. Tidak mencakup pembatalan Admin atas pemesanan yang sudah Disetujui, penjadwalan ulang, atau pengelolaan katalog.

## Rancangan teknis

### Antarmuka

- Tambahkan area kerja Admin responsif mengikuti tokens.css dan layout VELORA; screenshot ekspor hanya referensi, bukan aset/brand aplikasi.
- Daftar menampilkan ringkasan status, tab/filter, informasi pemesan/ruangan/jadwal/total/status ganda, indikator persetujuan diblokir, dan tautan detail.
- Detail menampilkan pemeriksaan kelayakan dan alasan blocker, data pesanan, snapshot harga, serta input harga per item yang wajib ditinjau. Nilai katalog lama ditandai sebagai referensi, bukan harga final. Tombol Setujui nonaktif secara semantik bila pemeriksaan gagal; Tolak tetap tersedia.
- Form penolakan menyediakan alasan cepat dan catatan wajib. Detail juga melayani pemesanan yang sudah Disetujui, Lunas, Ditolak, atau Dibatalkan secara baca-saja.
- Riwayat menggabungkan perubahan status pemesanan dan pembayaran dalam urutan waktu. Kalender sederhana menampilkan pemesanan Disetujui berdasarkan rentang tanggal dan ruangan; tidak ada drag/drop atau perubahan jadwal.
- Ganti pemberitahuan User pada konfirmasi dan detail: opsi tambahan belum final sebelum persetujuan; layanan vendor luar dibayar langsung ke vendor; hanya corkage bila berlaku masuk tagihan. Detail setelah persetujuan menunjukkan harga final dan invoice biasa.
- Modul Admin selain Pemesanan & Jadwal serta modul Superadmin yang belum diimplementasikan ditandai `aria-disabled="true"` dan tooltip “Belum tersedia”.
- Dashboard Admin menampilkan ringkasan booking, pembayaran, ketersediaan ruangan, laporan aktif, pemesanan terbaru, dan jadwal hari ini. Status Selesai serta rating tidak ditampilkan sampai skema/fiturnya tersedia.
- Dashboard Superadmin menampilkan jumlah akun/role, aktivitas dari log yang tersedia, dan menjelaskan bahwa pengelolaan akun, konfigurasi, backup, serta recovery belum tersedia.

### Backend dan data

- Route halaman tetap memakai whitelist `index.php`; Admin dan Superadmin diarahkan ke dashboard role masing-masing, sedangkan User tetap menuju dashboard User.
- Endpoint Admin terpisah memverifikasi sesi aktif, role Admin, metode POST, CSRF, dan validasi nominal pada server. Semua query memakai prepared statements.
- Persetujuan mengunci ruangan dan baris booking di transaksi, memuat ulang item, memvalidasi blocker, memvalidasi seluruh harga wajib, menghitung ulang komponen total dari snapshot sewa/diskon/biaya layanan dan item billable, lalu menyimpan snapshot item/booking dan status Disetujui secara atomik.
- Baris `vendor_luar` adalah informasi validasi nonbillable; nilai jasa vendor tidak dimasukkan ke total. Baris `corkage` hanya billable jika berlaku. Paket konsumsi tanpa harga dan semua add-on memerlukan snapshot harga final.
- Trigger `booking_after_disetujui` yang sudah ada dipakai untuk membuat pembayaran dan log pembayaran sesudah total final tersedia. Log status Admin dan penolakan otomatis Sistem ditulis dalam transaksi yang sama.
- Cek stok hanya menghitung booking Disetujui yang periodenya tumpang tindih; baris booking Menunggu tidak mengurangi stok.
- Rencanakan tanpa migrasi skema baru dengan menggunakan `booking`, `booking_item`, `booking_status_log`, dan trigger pembayaran yang sudah ada. Jika audit skema aktual menemukan kolom/trigger berbeda, buat migrasi aditif dan jangan reset/seed database.

## Keamanan dan keandalan

- Hanya role Admin yang boleh membaca area Admin dan memanggil mutasi; perubahan peran database disinkronkan melalui alur autentikasi yang sudah ada.
- Seluruh mutasi menggunakan CSRF, transaksi, `SELECT ... FOR UPDATE` sesuai kebutuhan, nilai allowlist, dan nominal rupiah nonnegatif dengan batas kolom database.
- Output database di-escape; pesan blocker/penolakan tidak dipercaya dari browser. Tidak mengekspos data pribadi yang tidak diperlukan.
- Penolakan berulang, status bukan Menunggu, harga kurang/salah, ruangan tidak tersedia, tabrakan, stok kurang, atau pembayaran yang sudah terbentuk ditangani sebagai konflik tanpa perubahan parsial.

## Kriteria penerimaan

- Login Admin dan Superadmin diarahkan ke dashboard role masing-masing; User dashboard dan riwayat tetap berfungsi.
- User tidak dapat melihat atau mengubah halaman/API persetujuan Admin.
- Admin tidak dapat menyetujui booking yang tidak Menunggu, berbenturan, ruangannya tidak tersedia, kapasitas/porsi tidak valid, vendor tidak diizinkan, atau stok add-on tidak cukup.
- Semua harga add-on yang dipilih, harga paket konsumsi yang kosong, dan corkage yang belum ditentukan harus lengkap sebelum persetujuan. Jasa vendor luar tidak menambah total.
- Persetujuan menyimpan total final, membuat tagihan persis sekali, dan menambah log aktor Admin. Pembayaran QRIS booking tetap bekerja dengan nominal final tersebut.
- Pemesanan Menunggu lain yang berbenturan otomatis Ditolak dan dicatat sebagai Sistem. Pemesanan Menunggu tidak dihitung sebagai stok terpakai.
- Penolakan mewajibkan alasan; status final lain hanya dapat dilihat.
- Kalender hanya menampilkan pemesanan Disetujui untuk rentang dan ruangan yang diminta, termasuk booking multi-hari.
- Semua halaman mengikuti route whitelist, escaping, CSRF untuk mutasi, dan responsif.

## Checklist implementasi

- [ ] Tambah halaman daftar, detail, penolakan, riwayat, dan jadwal; sambungkan whitelist dan role-aware redirects.
- [ ] Ganti menu Admin dengan Pemesanan & Jadwal aktif dan menu lain nonaktif.
- [ ] Buat endpoint persetujuan/penolakan aman; hitung ulang harga dan total dalam transaksi.
- [ ] Revalidasi jadwal, stok, ruangan, peserta/porsi, dan kebijakan vendor saat persetujuan.
- [ ] Tampilkan pemberitahuan harga yang jelas pada konfirmasi/detail User; perlakukan vendor luar sebagai nonbillable selain corkage.
- [ ] Tambahkan CSS responsif dengan token yang ada dan validasi interaksi formulir.
- [ ] Jalankan lint PHP/JS, smoke test role, blocker, snapshot/tagihan, history, dan kalender; jangan menjalankan seeder.
