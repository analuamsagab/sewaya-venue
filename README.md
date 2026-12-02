# Sewaya Venue Program
Program Sewaya Venue merupakan program yang diciptakan untuk menyelesaikan tugas kelompok Pemrograman Web 1. Program ini diciptakan oleh Mahasiswa Universitas Bani Saleh. Dibebaskan bagi anda jika ingin merubah jika menggunakan source code ini

## Tech Stack
- PHP Native
- MySQL
- JSON
- AJAX

## Menjalankan aplikasi dengan Podman (development)

Alur ini untuk development/demo, bukan konfigurasi produksi. Jalankan dari root repository. Podman CLI dipakai langsung; `podman compose` tidak diperlukan.

```bash
bash scripts/podman-dev.sh up
```

Web tersedia di `http://<alamat-server>:8081/` (lokal: `http://localhost:8081/`). Jika tidak bisa diakses dari jaringan, izinkan port 8081 pada firewall server.

Perintah lain:

```bash
bash scripts/podman-dev.sh logs
bash scripts/podman-dev.sh down
bash scripts/podman-dev.sh seed  # menghapus dan mengisi ulang semua data demo
```

Database MySQL hanya tersedia di dalam Podman pod dan datanya disimpan pada named volume. Jangan gunakan kredensial contoh dari `.env.podman` untuk produksi. `config/config.php` dibuat lokal dari `config/config.example.php` dan tidak boleh dikomit.

## Penutup
Made With Passion by Kelompok 5
