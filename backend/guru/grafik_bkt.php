<?php
/*
|--------------------------------------------------------------------------
| Visualisasi cara kerja algoritma BKT (dashboard.php)
|--------------------------------------------------------------------------
| 1. Parameter BKT yang dipakai (tabel skill / config/bkt.php).
| 2. Keputusan BKT di setiap trap (hasil_trap.kategori): lanjut / nyawa -1.
| 3. Jumlah soal per trap: trap berhenti lebih awal bila BKT sudah Menguasai.
| SVG dibuat di server (tanpa library/CDN). Butuh config/bkt.php dan nilai_fungsi.php.
*/

function dataBKT(mysqli $conn, $kelas = '', $level = 0)
{
    $syarat = [];
    if ($kelas !== '') $syarat[] = "s.kelas = '" . mysqli_real_escape_string($conn, $kelas) . "'";

    // --- parameter per skill (kolom kosong -> default) ---
    $param = [];
    $res = mysqli_query($conn, "SELECT id_skill, p_init, p_learn, p_guess, p_slip FROM skill");
    while ($row = mysqli_fetch_assoc($res)) {
        $p = bktParamDefault();
        foreach ($p as $k => $v) {
            if ($row[$k] !== null) $p[$k] = (float) $row[$k];
        }
        $param[(int) $row['id_skill']] = $p;
    }

    // --- keputusan trap & jumlah soal per trap ---
    $syaratT = $syarat;
    if ($level > 0) $syaratT[] = "h.level_game = " . intval($level);
    $trap = ['Menguasai' => 0, 'Cukup Menguasai' => 0, 'Belum Menguasai' => 0];
    $soal = [];
    $res = mysqli_query($conn, "
        SELECT h.kategori, h.jumlah_soal, COUNT(*) AS n
        FROM hasil_trap h
        JOIN siswa s ON s.id_siswa = h.id_siswa
        " . gabungWhere($syaratT) . "
        GROUP BY h.kategori, h.jumlah_soal
    ");
    while ($row = mysqli_fetch_assoc($res)) {
        if (isset($trap[$row['kategori']])) $trap[$row['kategori']] += (int) $row['n'];
        $soal[(int) $row['jumlah_soal']] = ($soal[(int) $row['jumlah_soal']] ?? 0) + (int) $row['n'];
    }
    ksort($soal);

    return [
        'param' => bktParamDefault() + ['seragam' => count(array_unique(array_map('serialize', $param))) <= 1],
        'param_skill' => $param,
        'trap' => $trap,
        'soal' => $soal,
        'total_trap' => array_sum($trap),
        'jawaban' => array_sum($trap) > 0,
    ];
}

/** Batang horizontal sederhana: $baris = [[label, n, kelasCss, keterangan], ...] */
function svgBatangHorizontal(array $baris, $judul)
{
    $total = array_sum(array_column($baris, 1));
    if ($total === 0) return '';

    $W = 420; $kiri = 140; $kanan = 96; $tinggi = 28; $jarak = 30; $atas = 12;
    $H = $atas + count($baris) * ($tinggi + $jarak) - $jarak + 30;
    $s = '<svg class="viz-svg" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . e($judul) . '">';
    $s .= '<line class="viz-sumbu" x1="' . $kiri . '" y1="' . ($atas - 6) . '" x2="' . $kiri . '" y2="' . ($H - 24) . '"/>';
    $maks = max(array_column($baris, 1));
    foreach ($baris as $i => [$label, $n, $kelas, $ket]) {
        $yy = $atas + $i * ($tinggi + $jarak);
        $w = $maks > 0 ? round($n / $maks * ($W - $kiri - $kanan), 1) : 0;
        $s .= '<text class="viz-tick bkt-label" x="' . ($kiri - 10) . '" y="' . ($yy + $tinggi / 2 + 4) . '" text-anchor="end">' . e($label) . '</text>';
        if ($ket !== '') {
            $s .= '<text class="bkt-ket" x="' . ($kiri - 10) . '" y="' . ($yy + $tinggi + 12) . '" text-anchor="end">' . e($ket) . '</text>';
        }
        if ($w > 0) {
            $r = min(4, $w);
            $d = 'M' . $kiri . ',' . $yy . ' H' . ($kiri + $w - $r) . ' Q' . ($kiri + $w) . ',' . $yy . ' ' . ($kiri + $w) . ',' . ($yy + $r)
               . ' V' . ($yy + $tinggi - $r) . ' Q' . ($kiri + $w) . ',' . ($yy + $tinggi) . ' ' . ($kiri + $w - $r) . ',' . ($yy + $tinggi) . ' H' . $kiri . ' Z';
            $s .= '<g class="viz-batang-g"><title>' . e($label . ': ' . $n . ' trap') . '</title><path class="' . $kelas . '" d="' . $d . '"/></g>';
        }
        $s .= '<text class="viz-nilai" x="' . ($kiri + $w + 8) . '" y="' . ($yy + $tinggi / 2 + 4) . '">'
            . e($n . ' (' . angka($n / $total * 100, 0) . '%)') . '</text>';
    }

    return $s . '</svg>';
}

function svgKeputusanTrap(array $trap)
{
    return svgBatangHorizontal([
        ['Menguasai', $trap['Menguasai'], 'bkt-bar-menguasai', 'lanjut'],
        ['Cukup', $trap['Cukup Menguasai'], 'bkt-bar-cukup', 'lanjut, nyawa tetap'],
        ['Belum', $trap['Belum Menguasai'], 'bkt-bar-belum', 'nyawa −1'],
    ], 'Keputusan BKT di setiap trap');
}

function svgJumlahSoalTrap(array $soal)
{
    $baris = [];
    foreach ($soal as $jml => $n) {
        $ket = $jml <= TRAP_MIN_SOAL ? 'berhenti lebih awal' : ($jml >= TRAP_MAX_SOAL ? 'batas maksimal' : '');
        $baris[] = [$jml . ' soal', $n, 'viz-batang-post', $ket];
    }
    return svgBatangHorizontal($baris, 'Jumlah soal per trap');
}
