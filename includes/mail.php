<?php
declare(strict_types=1);

/** @return array{0: int, 1: string} */
function velora_smtp_baca_respons(mixed $socket): array
{
    $barisRespons = [];

    for ($jumlahBaris = 0; $jumlahBaris < 50; $jumlahBaris++) {
        $baris = fgets($socket, 515);
        if ($baris === false) {
            $meta = stream_get_meta_data($socket);
            $detail = !empty($meta['timed_out']) ? 'waktu koneksi habis' : 'koneksi terputus';
            throw new RuntimeException('SMTP gagal membaca respons: ' . $detail . '.');
        }

        $baris = rtrim($baris, "\r\n");
        if (preg_match('/^(\d{3})([ -])/', $baris, $cocok) !== 1) {
            throw new RuntimeException('SMTP mengirim respons yang tidak valid.');
        }

        $barisRespons[] = $baris;
        if ($cocok[2] === ' ') {
            return [(int) $cocok[1], implode("\n", $barisRespons)];
        }
    }

    throw new RuntimeException('SMTP mengirim terlalu banyak baris respons.');
}

/** @param list<int> $kodeDiharapkan */
function velora_smtp_tunggu(mixed $socket, array $kodeDiharapkan): array
{
    [$kode, $respons] = velora_smtp_baca_respons($socket);
    if (!in_array($kode, $kodeDiharapkan, true)) {
        throw new RuntimeException('SMTP menolak permintaan (kode ' . $kode . ').');
    }

    return [$kode, $respons];
}

/** @param list<int> $kodeDiharapkan */
function velora_smtp_kirim_perintah(mixed $socket, string $perintah, array $kodeDiharapkan): array
{
    if (str_contains($perintah, "\r") || str_contains($perintah, "\n")) {
        throw new RuntimeException('Perintah SMTP mengandung karakter yang tidak diizinkan.');
    }

    velora_smtp_tulis($socket, $perintah . "\r\n");

    return velora_smtp_tunggu($socket, $kodeDiharapkan);
}

function velora_smtp_tulis(mixed $socket, string $data): void
{
    $sisa = $data;
    while ($sisa !== '') {
        $tertulis = fwrite($socket, $sisa);
        if ($tertulis === false || $tertulis === 0) {
            throw new RuntimeException('SMTP gagal mengirim data.');
        }
        $sisa = substr($sisa, $tertulis);
    }
}

/**
 * Kirim email multipart melalui SMTP tanpa library eksternal.
 *
 * @param array<string, mixed> $smtp
 * @param list<array{cid:string, filename:string, mime:string, content:string}> $inlineImages
 */
function velora_smtp_kirim(
    array $smtp,
    string $penerima,
    string $subjek,
    string $teks,
    string $html,
    array $inlineImages = []
): void
{
    $host = trim((string) ($smtp['host'] ?? ''));
    $port = (int) ($smtp['port'] ?? 587);
    $enkripsi = strtolower((string) ($smtp['encryption'] ?? 'tls'));
    $timeout = max(1, min(60, (int) ($smtp['timeout'] ?? 15)));
    $username = (string) ($smtp['username'] ?? '');
    $password = (string) ($smtp['password'] ?? '');
    $fromEmail = trim((string) ($smtp['from_email'] ?? ''));
    $fromName = trim((string) ($smtp['from_name'] ?? 'VELORA'));

    if ($host === '' || $port < 1 || $port > 65535) {
        throw new RuntimeException('Host atau port SMTP belum dikonfigurasi.');
    }
    if (!in_array($enkripsi, ['tls', 'ssl', 'none'], true)) {
        throw new RuntimeException('Jenis enkripsi SMTP tidak valid.');
    }
    if (filter_var($penerima, FILTER_VALIDATE_EMAIL) === false
        || filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('Alamat email SMTP tidak valid.');
    }
    if (($username === '') !== ($password === '')) {
        throw new RuntimeException('Username dan password SMTP harus diisi bersamaan.');
    }
    if ($username !== '' && $enkripsi === 'none') {
        throw new RuntimeException('SMTP dengan autentikasi harus menggunakan TLS atau SSL.');
    }

    $verifyPeer = (bool) ($smtp['verify_peer'] ?? true);
    $sslContext = stream_context_create([
        'socket' => [
            'tcp_nodelay' => true,
        ],
        'ssl' => [
            'verify_peer'      => $verifyPeer,
            'verify_peer_name' => $verifyPeer,
            'allow_self_signed' => !$verifyPeer,
            'peer_name'        => $host,
            'SNI_enabled'      => true,
        ],
    ]);

    // Jika hostname memiliki record IPv4, sambungkan langsung ke alamatnya
    // untuk menghindari jeda percobaan IPv6 pada host/container tanpa rute IPv6.
    // peer_name tetap hostname SMTP agar SNI dan pemeriksaan sertifikat TLS benar.
    $hostKoneksi = $host;
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false
        && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
        $alamatIpv4 = @gethostbynamel($host);
        if (is_array($alamatIpv4) && $alamatIpv4 !== []) {
            $hostKoneksi = $alamatIpv4[0];
        }
    }

    $hostUntukEndpoint = filter_var($hostKoneksi, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
        ? '[' . $hostKoneksi . ']'
        : $hostKoneksi;
    $endpoint = ($enkripsi === 'ssl' ? 'ssl://' : '') . $hostUntukEndpoint . ':' . $port;
    $kodeError = 0;
    $pesanError = '';
    $socket = @stream_socket_client(
        $endpoint,
        $kodeError,
        $pesanError,
        $timeout,
        STREAM_CLIENT_CONNECT,
        $sslContext
    );

    if ($socket === false) {
        throw new RuntimeException('Koneksi SMTP gagal (' . $kodeError . ').');
    }

    stream_set_timeout($socket, $timeout);

    try {
        velora_smtp_tunggu($socket, [220]);
        [, $kapabilitas] = velora_smtp_kirim_perintah($socket, 'EHLO localhost', [250]);

        if ($enkripsi === 'tls') {
            velora_smtp_kirim_perintah($socket, 'STARTTLS', [220]);
            $aktif = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($aktif !== true) {
                throw new RuntimeException('Negosiasi TLS SMTP gagal.');
            }
            [, $kapabilitas] = velora_smtp_kirim_perintah($socket, 'EHLO localhost', [250]);
        }

        if ($username !== '') {
            // AUTH PLAIN dengan initial response biasanya membutuhkan satu
            // round-trip; LOGIN memerlukan tiga.
            if (preg_match('/^250[ -]AUTH(?:=|\s+)[^\r\n]*\bPLAIN\b/im', $kapabilitas) === 1) {
                $kredensial = base64_encode("\0" . $username . "\0" . $password);
                [$kodeAuth] = velora_smtp_kirim_perintah($socket, 'AUTH PLAIN ' . $kredensial, [235, 334]);
                if ($kodeAuth === 334) {
                    velora_smtp_kirim_perintah($socket, $kredensial, [235]);
                }
            } elseif (preg_match('/^250[ -]AUTH(?:=|\s+)[^\r\n]*\bLOGIN\b/im', $kapabilitas) === 1) {
                velora_smtp_kirim_perintah($socket, 'AUTH LOGIN', [334]);
                velora_smtp_kirim_perintah($socket, base64_encode($username), [334]);
                velora_smtp_kirim_perintah($socket, base64_encode($password), [235]);
            } else {
                throw new RuntimeException('Server SMTP tidak menawarkan autentikasi yang didukung.');
            }
        }

        velora_smtp_kirim_perintah($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        velora_smtp_kirim_perintah($socket, 'RCPT TO:<' . $penerima . '>', [250, 251]);
        velora_smtp_kirim_perintah($socket, 'DATA', [354]);

        $namaAman = preg_replace('/[\r\n]+/', ' ', $fromName) ?? 'VELORA';
        $subjekAman = preg_replace('/[\r\n]+/', ' ', $subjek) ?? 'Atur ulang kata sandi';
        $boundary = 'velora_' . bin2hex(random_bytes(12));
        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: =?UTF-8?B?' . base64_encode($namaAman) . '?= <' . $fromEmail . '>',
            'To: <' . $penerima . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subjekAman) . '?=',
            'MIME-Version: 1.0',
        ];

        $teks = str_replace(["\r\n", "\r"], "\n", $teks);
        $html = str_replace(["\r\n", "\r"], "\n", $html);
        $kontenAlternatif = '--' . $boundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . str_replace("\n", "\r\n", $teks) . "\r\n"
            . '--' . $boundary . "\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . str_replace("\n", "\r\n", $html) . "\r\n"
            . '--' . $boundary . "--\r\n";

        if ($inlineImages === []) {
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
            $isi = implode("\r\n", $headers) . "\r\n\r\n" . $kontenAlternatif;
        } else {
            $relatedBoundary = $boundary . '_related';
            $headers[] = 'Content-Type: multipart/related; boundary="' . $relatedBoundary
                . '"; type="multipart/alternative"';
            $isi = implode("\r\n", $headers) . "\r\n\r\n"
                . '--' . $relatedBoundary . "\r\n"
                . 'Content-Type: multipart/alternative; boundary="' . $boundary . "\"\r\n\r\n"
                . $kontenAlternatif;

            foreach ($inlineImages as $gambar) {
                $cid = preg_match('/^[A-Za-z0-9._@-]{1,100}$/', $gambar['cid']) === 1
                    ? $gambar['cid']
                    : '';
                $namaFile = preg_replace('/[^A-Za-z0-9._-]/', '-', $gambar['filename']) ?? 'tiket.png';
                $mime = in_array($gambar['mime'], ['image/svg+xml', 'image/png'], true)
                    ? $gambar['mime']
                    : 'application/octet-stream';
                if ($cid === '') {
                    throw new RuntimeException('Content-ID gambar email tidak valid.');
                }
                $isi .= '--' . $relatedBoundary . "\r\n"
                    . 'Content-Type: ' . $mime . '; name="' . $namaFile . "\"\r\n"
                    . "Content-Transfer-Encoding: base64\r\n"
                    . 'Content-ID: <' . $cid . ">\r\n"
                    . 'Content-Disposition: inline; filename="' . $namaFile . "\"\r\n\r\n"
                    . chunk_split(base64_encode($gambar['content']), 76, "\r\n");
            }
            $isi .= '--' . $relatedBoundary . "--\r\n";
        }
        $isi = preg_replace('/^\./m', '..', $isi) ?? $isi;

        velora_smtp_tulis($socket, $isi . ".\r\n");
        velora_smtp_tunggu($socket, [250]);

        // Pesan sudah diterima (250). Tidak perlu menunggu round-trip QUIT;
        // tutup socket setelah mengirim perintah penutup.
        try {
            velora_smtp_tulis($socket, "QUIT\r\n");
        } catch (Throwable) {
            // Kegagalan QUIT tidak membatalkan pesan yang sudah diterima relay.
        }
    } finally {
        fclose($socket);
    }
}

function kirim_email_reset(string $email, string $token): void
{
    $smtp = config('smtp', []);
    if (!is_array($smtp) || empty($smtp['enabled'])) {
        throw new RuntimeException('SMTP belum diaktifkan.');
    }

    $tautan = url_absolut('sandi-baru', ['token' => $token]);
    $namaAplikasi = nama_aplikasi();
    $menit = max(1, (int) config('app.reset_token_minutes', 60));
    $tautanHtml = htmlspecialchars($tautan, ENT_QUOTES, 'UTF-8');
    $namaHtml = htmlspecialchars($namaAplikasi, ENT_QUOTES, 'UTF-8');

    $teks = "Kami menerima permintaan untuk mengatur ulang kata sandi akun {$namaAplikasi}.\n\n"
        . "Buka tautan berikut dalam {$menit} menit:\n{$tautan}\n\n"
        . "Jika Anda tidak meminta perubahan ini, abaikan email ini.";
    $html = '<!doctype html><html lang="id"><body>'
        . '<h1>Atur ulang kata sandi ' . $namaHtml . '</h1>'
        . '<p>Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda.</p>'
        . '<p><a href="' . $tautanHtml . '">Buat kata sandi baru</a></p>'
        . '<p>Tautan berlaku selama ' . $menit . ' menit. Jika Anda tidak meminta perubahan ini, abaikan email ini.</p>'
        . '</body></html>';

    velora_smtp_kirim(
        $smtp,
        $email,
        'Atur ulang kata sandi ' . $namaAplikasi,
        $teks,
        $html
    );
}

/**
 * @param array{id_ticket:int, id_booking:int, kode:string, nama_ruangan:string, nama_lengkap:string, email:string, mulai:string, selesai:string} $data
 */
function kirim_email_tiket(array $data, string $qrPng): void
{
    $smtp = config('smtp', []);
    if (!is_array($smtp) || empty($smtp['enabled'])) {
        throw new RuntimeException('SMTP belum diaktifkan.');
    }

    $namaAplikasi = nama_aplikasi();
    $nama = $data['nama_lengkap'];
    $kode = $data['kode'];
    $tautan = url_absolut('detail-pemesanan', ['id' => $data['id_booking']]);
    $tanggal = rentang_jadwal($data['mulai'], $data['selesai']);
    $cid = 'velora-ticket-' . $data['id_ticket'] . '@velora.local';
    $namaHtml = htmlspecialchars($namaAplikasi, ENT_QUOTES, 'UTF-8');
    $userHtml = htmlspecialchars($nama, ENT_QUOTES, 'UTF-8');
    $kodeHtml = htmlspecialchars($kode, ENT_QUOTES, 'UTF-8');
    $ruanganHtml = htmlspecialchars($data['nama_ruangan'], ENT_QUOTES, 'UTF-8');
    $jadwalHtml = htmlspecialchars($tanggal, ENT_QUOTES, 'UTF-8');
    $tautanHtml = htmlspecialchars($tautan, ENT_QUOTES, 'UTF-8');
    $cidHtml = htmlspecialchars($cid, ENT_QUOTES, 'UTF-8');

    $teks = "Halo {$nama}, pembayaran pemesanan #{$kode} telah Lunas.\n\n"
        . "Tiket masuk untuk Ruang {$data['nama_ruangan']}\nJadwal: {$tanggal}\n\n"
        . "Tampilkan QR tiket terlampir kepada Admin VELORA. Tiket dapat dipindai kapan saja selama pemesanan Disetujui dan pembayaran Lunas, tanpa batas waktu jadwal. Tiket hanya dapat digunakan satu kali."
        . "\n\nDetail pemesanan: {$tautan}\n\n"
        . "QR hanya dapat divalidasi melalui scanner Admin di aplikasi VELORA.";
    $html = '<!doctype html><html lang="id"><body>'
        . '<h1>Tiket masuk ' . $namaHtml . '</h1>'
        . '<p>Halo ' . $userHtml . ', pembayaran untuk pemesanan <strong>#' . $kodeHtml . '</strong> telah Lunas.</p>'
        . '<p><strong>Ruang ' . $ruanganHtml . '</strong><br>' . $jadwalHtml . '</p>'
        . '<p><img src="cid:' . $cidHtml . '" width="240" height="240" alt="QR tiket masuk VELORA"></p>'
        . '<p>Tiket dapat dipindai kapan saja selama pemesanan Disetujui dan pembayaran Lunas, tanpa batas waktu jadwal. Tiket hanya dapat digunakan satu kali.</p>'
        . '<p><a href="' . $tautanHtml . '">Buka detail pemesanan</a></p>'
        . '<p>QR hanya dapat divalidasi melalui scanner Admin di aplikasi VELORA.</p>'
        . '</body></html>';

    velora_smtp_kirim(
        $smtp,
        $data['email'],
        'Tiket masuk VELORA · Pemesanan #' . $kode,
        $teks,
        $html,
        [[
            'cid' => $cid,
            'filename' => 'tiket-' . (preg_replace('/[^A-Za-z0-9_-]/', '-', $kode) ?? 'velora') . '.png',
            'mime' => 'image/png',
            'content' => $qrPng,
        ]]
    );
}
