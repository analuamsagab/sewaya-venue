<?php
declare(strict_types=1);

/** @return array{total: int, per_halaman: string, batas: ?int, halaman: int, jumlah_halaman: int, offset: int} */
function pagination_state(int $total, int $default = 10): array
{
    $perHalaman = $_GET['per_halaman'] ?? (string) $default;
    if (!is_string($perHalaman) || !in_array($perHalaman, ['10', '20', '30', 'semua'], true)) {
        $perHalaman = in_array($default, [10, 20, 30], true) ? (string) $default : '10';
    }

    $batas = $perHalaman === 'semua' ? null : (int) $perHalaman;
    $total = max(0, $total);
    $jumlahHalaman = $batas === null ? 1 : max(1, (int) ceil($total / $batas));

    $halaman = filter_var($_GET['halaman'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $halaman = is_int($halaman) ? $halaman : 1;
    $halaman = min($halaman, $jumlahHalaman);

    return [
        'total' => $total,
        'per_halaman' => $perHalaman,
        'batas' => $batas,
        'halaman' => $halaman,
        'jumlah_halaman' => $jumlahHalaman,
        'offset' => $batas === null ? 0 : ($halaman - 1) * $batas,
    ];
}

function pagination_render(array $state, string $route, array $params = [], string $anchor = ''): string
{
    $total = (int) ($state['total'] ?? 0);
    if ($total <= 10) {
        return '';
    }

    $perHalaman = (string) ($state['per_halaman'] ?? '10');
    $batas = $state['batas'] ?? null;
    $halaman = (int) ($state['halaman'] ?? 1);
    $jumlahHalaman = (int) ($state['jumlah_halaman'] ?? 1);
    $params = array_filter($params, static fn (mixed $nilai): bool => $nilai !== null && $nilai !== '');
    $anchorSuffix = $anchor !== '' ? '#' . rawurlencode($anchor) : '';

    $buatUrl = static function (array $tambahan) use ($route, $params, $anchorSuffix): string {
        return url($route, array_merge($params, $tambahan)) . $anchorSuffix;
    };

    $mulai = $batas === null ? 1 : ($halaman - 1) * $batas + 1;
    $selesai = $batas === null ? $total : min($total, $halaman * $batas);

    ob_start();
    ?>
    <nav class="pagination" aria-label="Navigasi halaman data">
        <span class="pagination__info">
            Menampilkan <?= (int) $mulai ?>&ndash;<?= (int) $selesai ?> dari <?= (int) $total ?> data
        </span>
        <div class="pagination__controls">
            <div class="pagination__sizes" role="group" aria-label="Jumlah data per halaman">
                <span class="pagination__label">Per halaman</span>
                <?php foreach (['10' => '10', '20' => '20', '30' => '30', 'semua' => 'Semua'] as $opsi => $label): ?>
                    <a class="pagination__size<?= $perHalaman === $opsi ? ' is-active' : '' ?>"
                       href="<?= e($buatUrl(['per_halaman' => $opsi, 'halaman' => 1])) ?>"
                       <?= $perHalaman === $opsi ? 'aria-current="true"' : '' ?>><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>
            <?php if ($jumlahHalaman > 1): ?>
                <div class="pagination__pages" role="group" aria-label="Halaman">
                    <?php if ($halaman > 1): ?>
                        <a class="pagination__nav" href="<?= e($buatUrl(['per_halaman' => $perHalaman, 'halaman' => $halaman - 1])) ?>"
                           aria-label="Halaman sebelumnya">Sebelumnya</a>
                    <?php else: ?>
                        <span class="pagination__nav pagination__nav--disabled" aria-disabled="true">Sebelumnya</span>
                    <?php endif; ?>

                    <?php
                    $nomor = [1, $jumlahHalaman, $halaman - 1, $halaman, $halaman + 1];
                    $nomor = array_values(array_unique(array_filter(
                        $nomor,
                        static fn (int $n): bool => $n >= 1 && $n <= $jumlahHalaman
                    )));
                    sort($nomor);
                    $sebelumnya = 0;
                    foreach ($nomor as $n):
                        if ($sebelumnya > 0 && $n - $sebelumnya > 1): ?>
                            <span class="pagination__ellipsis" aria-hidden="true">&hellip;</span>
                        <?php endif; ?>
                        <a class="pagination__page<?= $n === $halaman ? ' is-active' : '' ?>"
                           href="<?= e($buatUrl(['per_halaman' => $perHalaman, 'halaman' => $n])) ?>"
                           <?= $n === $halaman ? 'aria-current="page"' : '' ?>><?= (int) $n ?></a>
                        <?php $sebelumnya = $n; ?>
                    <?php endforeach; ?>

                    <?php if ($halaman < $jumlahHalaman): ?>
                        <a class="pagination__nav" href="<?= e($buatUrl(['per_halaman' => $perHalaman, 'halaman' => $halaman + 1])) ?>"
                           aria-label="Halaman berikutnya">Berikutnya</a>
                    <?php else: ?>
                        <span class="pagination__nav pagination__nav--disabled" aria-disabled="true">Berikutnya</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </nav>
    <?php

    return (string) ob_get_clean();
}
