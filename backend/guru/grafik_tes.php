<?php
/*
|--------------------------------------------------------------------------
| Grafik perbandingan pretest & posttest
|--------------------------------------------------------------------------
| Dipakai dashboard.php dan pretest.php. Perbandingan keseluruhan (bukan per
| siswa/per kelas): rata-rata pretest vs posttest dst. Semua grafik berupa SVG yang dibuat
| di server (tanpa library/CDN), sehingga tetap jalan di hosting dan bisa
| di-screenshot untuk naskah.
|
| Warna (CSS di nilai.css, blok "Visualisasi pretest & posttest"): satu hue
| teal dua gradasi. Pretest = terang / lingkaran kosong, posttest = gelap /
| lingkaran penuh, jadi identitas tidak hanya dibedakan lewat warna.
|
| Butuh: nilai_fungsi.php (e, angka, nilaiTes, hitungNGain, kategoriNGain, NILAI_ACUAN).
*/

/** Data tes per siswa (opsional difilter kelas) + nilai, N-Gain. */
function ambilDataTes(mysqli $conn, $kelas = '')
{
    $where = $kelas !== '' ? "WHERE s.kelas = '" . mysqli_real_escape_string($conn, $kelas) . "'" : '';
    $data = mysqli_fetch_all(mysqli_query($conn, "
        SELECT s.id_siswa, s.nama_siswa, s.nis, s.kelas,
               t.pretest_benar, t.pretest_soal, t.posttest_benar, t.posttest_soal
        FROM siswa s
        LEFT JOIN tes_siswa t ON t.id_siswa = s.id_siswa
        $where
        ORDER BY s.nama_siswa ASC
    "), MYSQLI_ASSOC);

    foreach ($data as &$d) {
        $d['nilai_pre'] = nilaiTes($d['pretest_benar'], $d['pretest_soal']);
        $d['nilai_post'] = nilaiTes($d['posttest_benar'], $d['posttest_soal']);
        $d['gain'] = hitungNGain($d['nilai_pre'], $d['nilai_post']);
    }
    unset($d);

    return $data;
}

function rataTes(array $arr)
{
    return $arr ? array_sum($arr) / count($arr) : null;
}

/**
 * Ringkasan untuk sekumpulan siswa. Rata-rata dan persentase acuan dihitung dari
 * siswa yang punya nilai pada tes itu; N-Gain hanya dari siswa yang punya keduanya.
 */
function ringkasTes(array $data)
{
    $r = ['n' => count($data), 'pre' => [], 'post' => [], 'gain' => [], 'lengkap' => 0,
          'acuan_pre' => 0, 'acuan_post' => 0, 'Tinggi' => 0, 'Sedang' => 0, 'Rendah' => 0];

    foreach ($data as $d) {
        if ($d['nilai_pre'] !== null) {
            $r['pre'][] = $d['nilai_pre'];
            if ($d['nilai_pre'] >= NILAI_ACUAN) $r['acuan_pre']++;
        }
        if ($d['nilai_post'] !== null) {
            $r['post'][] = $d['nilai_post'];
            if ($d['nilai_post'] >= NILAI_ACUAN) $r['acuan_post']++;
        }
        if ($d['nilai_pre'] !== null && $d['nilai_post'] !== null) $r['lengkap']++;
        if ($d['gain'] !== null) {
            $r['gain'][] = $d['gain'];
            $r[kategoriNGain($d['gain'])]++;
        }
    }

    $r['rata_pre'] = rataTes($r['pre']);
    $r['rata_post'] = rataTes($r['post']);
    $r['rata_gain'] = rataTes($r['gain']);
    $r['persen_acuan_pre'] = $r['pre'] ? $r['acuan_pre'] / count($r['pre']) * 100 : null;
    $r['persen_acuan_post'] = $r['post'] ? $r['acuan_post'] / count($r['post']) * 100 : null;

    return $r;
}

/** Legenda bersama (dipakai di header kartu). */
function legendaTes()
{
    return '<div class="viz-legend" aria-hidden="true">'
         . '<span><svg width="16" height="16"><circle class="viz-pre" cx="8" cy="8" r="5.5"/></svg> Pretest</span>'
         . '<span><svg width="16" height="16"><circle class="viz-post" cx="8" cy="8" r="6"/></svg> Posttest</span>'
         . '</div>';
}

/** Path batang vertikal dengan ujung atas membulat 4px, menempel di garis dasar. */
function pathBatang($x, $yDasar, $lebar, $tinggi)
{
    $y = $yDasar - $tinggi;
    $r = min(4, $tinggi, $lebar / 2);
    return 'M' . $x . ',' . $yDasar . ' V' . ($y + $r) . ' Q' . $x . ',' . $y . ' ' . ($x + $r) . ',' . $y
         . ' H' . ($x + $lebar - $r) . ' Q' . ($x + $lebar) . ',' . $y . ' ' . ($x + $lebar) . ',' . ($y + $r)
         . ' V' . $yDasar . ' Z';
}

/**
 * Dua batang: pretest vs posttest keseluruhan (satu ukuran). Skala mulai dari 0.
 * $tip = ['pre' => teks, 'post' => teks] untuk tooltip (opsional).
 */
function svgPrePost($pre, $post, $maks, callable $format, $label, array $tip = [])
{
    if ($pre === null && $post === null) return '';

    $W = 360; $H = 240; $atas = 30; $bawah = 40; $lebar = 72; $celah = 28;
    $yDasar = $H - $bawah;
    $tinggiPlot = $yDasar - $atas;
    $tengah = $W / 2;

    $s = '<svg class="viz-svg" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . e($label) . '">';
    $s .= '<line class="viz-sumbu" x1="40" y1="' . $yDasar . '" x2="' . ($W - 40) . '" y2="' . $yDasar . '"/>';

    foreach ([['pre', $pre, $tengah - $celah / 2 - $lebar, 'viz-batang-pre', 'Pretest'],
              ['post', $post, $tengah + $celah / 2, 'viz-batang-post', 'Posttest']] as [$kunci, $v, $bx, $kelas, $judul]) {
        $s .= '<text class="viz-tick viz-tick-kelompok" x="' . ($bx + $lebar / 2) . '" y="' . ($yDasar + 22) . '" text-anchor="middle">' . $judul . '</text>';
        if ($v === null) continue;
        $h = max(1, round($v / $maks * $tinggiPlot, 1));
        $s .= '<g class="viz-batang-g"><title>' . e($judul . ': ' . ($tip[$kunci] ?? $format($v))) . '</title>'
            . '<path class="' . $kelas . '" d="' . pathBatang($bx, $yDasar, $lebar, $h) . '"/></g>';
        $s .= '<text class="viz-nilai viz-nilai-besar" x="' . ($bx + $lebar / 2) . '" y="' . ($yDasar - $h - 8) . '" text-anchor="middle">' . e($format($v)) . '</text>';
    }

    return $s . '</svg>';
}

/** Sebaran kategori N-Gain: satu seri, batang horizontal. */
function svgKategoriGain(array $ringkas)
{
    $total = $ringkas['Tinggi'] + $ringkas['Sedang'] + $ringkas['Rendah'];
    if ($total === 0) return '';

    $W = 360; $H = 240; $kiri = 70; $kanan = 80; $tinggiBatang = 30; $jarak = 24; $atas = 40;
    $s = '<svg class="viz-svg" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Sebaran kategori N-Gain">';
    $s .= '<line class="viz-sumbu" x1="' . $kiri . '" y1="' . ($atas - 10) . '" x2="' . $kiri . '" y2="' . ($atas + 3 * ($tinggiBatang + $jarak) - $jarak + 10) . '"/>';

    foreach (['Tinggi', 'Sedang', 'Rendah'] as $i => $k) {
        $n = $ringkas[$k];
        $y = $atas + $i * ($tinggiBatang + $jarak);
        $w = round($n / $total * ($W - $kiri - $kanan), 1);
        $s .= '<text class="viz-tick" x="' . ($kiri - 10) . '" y="' . ($y + $tinggiBatang / 2 + 4) . '" text-anchor="end">' . $k . '</text>';
        if ($w > 0) {
            $r = min(4, $w);
            $d = 'M' . $kiri . ',' . $y . ' H' . ($kiri + $w - $r) . ' Q' . ($kiri + $w) . ',' . $y . ' ' . ($kiri + $w) . ',' . ($y + $r)
               . ' V' . ($y + $tinggiBatang - $r) . ' Q' . ($kiri + $w) . ',' . ($y + $tinggiBatang) . ' ' . ($kiri + $w - $r) . ',' . ($y + $tinggiBatang)
               . ' H' . $kiri . ' Z';
            $s .= '<g class="viz-batang-g"><title>' . e($k . ': ' . $n . ' siswa') . '</title><path class="viz-batang-post" d="' . $d . '"/></g>';
        }
        $s .= '<text class="viz-nilai" x="' . ($kiri + $w + 8) . '" y="' . ($y + $tinggiBatang / 2 + 4) . '">'
            . e($n . ' (' . angka($n / $total * 100, 0) . '%)') . '</text>';
    }

    return $s . '</svg>';
}

/** Tiga grafik ringkas keseluruhan: rata-rata, siswa mencapai acuan, kategori N-Gain. */
function grafikRingkasTes(array $data)
{
    $r = ringkasTes($data);
    $tipAcuan = function ($jumlah, $dari) {
        return $jumlah . ' dari ' . $dari . ' siswa (' . angka($dari ? $jumlah / $dari * 100 : 0, 1) . '%)';
    };

    return [
        'rata' => svgPrePost($r['rata_pre'], $r['rata_post'], 100, function ($v) { return angka($v, 2); },
                             'Rata-rata nilai pretest dan posttest'),
        'acuan' => svgPrePost($r['pre'] ? $r['acuan_pre'] : null, $r['post'] ? $r['acuan_post'] : null,
                              max(1, $r['n']), function ($v) { return $v . ' siswa'; },
                              'Siswa mencapai nilai acuan',
                              ['pre' => $tipAcuan($r['acuan_pre'], count($r['pre'])), 'post' => $tipAcuan($r['acuan_post'], count($r['post']))]),
        'gain' => svgKategoriGain($r),
        'ringkas' => $r,
    ];
}
