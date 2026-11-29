<?php
require_once 'cek_login.php';
require_once '../config/database.php';
require_once '../config/bkt.php';
require_once 'nilai_fungsi.php';
require_once 'grafik_tes.php';
require_once 'grafik_bkt.php';

/** @var mysqli $conn */

// Padatkan spasi template supaya halaman ringan (isi teks tidak berubah).
ob_start(function ($html) {
    return preg_replace('/\s{2,}/', ' ', $html);
});

$total_siswa = intval(mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM siswa"))[0]);

/*
|--------------------------------------------------------------------------
| Filter: kelas, level, urutan rekap
|--------------------------------------------------------------------------
*/
$daftar_kelas = [];
$res = mysqli_query($conn, "SELECT DISTINCT kelas FROM siswa WHERE kelas IS NOT NULL AND kelas <> '' ORDER BY kelas");
while ($row = mysqli_fetch_assoc($res)) {
    $daftar_kelas[] = $row['kelas'];
}

$filter_siswa = 0;
$filter_level = isset($_GET['level']) ? intval($_GET['level']) : 0;
$filter_kelas = (isset($_GET['kelas']) && in_array($_GET['kelas'], $daftar_kelas, true)) ? $_GET['kelas'] : '';
$urut = (isset($_GET['urut']) && $_GET['urut'] === 'perhatian') ? 'perhatian' : 'nama';

function urlDashboard($level, $kelas, $urut = 'nama')
{
    $param = [];
    if ($level > 0) $param['level'] = $level;
    if ($kelas !== '') $param['kelas'] = $kelas;
    if ($urut !== 'nama') $param['urut'] = $urut;

    return 'dashboard.php' . ($param ? '?' . http_build_query($param) : '');
}

$daftar_level = ambilLevel($conn);
$skill_tampil = ambilSkill($conn, $filter_level);

$syarat_siswa = [];
if ($filter_kelas !== '') {
    $syarat_siswa[] = "s.kelas = '" . mysqli_real_escape_string($conn, $filter_kelas) . "'";
}
$where_siswa = gabungWhere($syarat_siswa);
$where_nilai = gabungWhere($syarat_siswa, $filter_level > 0 ? ["nq.level_game = " . $filter_level] : []);

/*
|--------------------------------------------------------------------------
| REKAP PENGUASAAN: 1 baris = 1 siswa, kolom = skill
|--------------------------------------------------------------------------
*/
$siswa_rekap = mysqli_fetch_all(mysqli_query($conn, "
    SELECT s.id_siswa, s.nama_siswa, s.nis, s.kelas
    FROM siswa s
    $where_siswa
    ORDER BY s.nama_siswa ASC
"), MYSQLI_ASSOC);

// P(L), nilai, dan kategori per siswa-skill (kategori = P-Know DAN nilai, config/bkt.php).
$peta_bkt = [];
$res = mysqli_query($conn, "
    SELECT b.id_siswa, b.id_skill, b.p_know, b.jumlah_jawab, b.jumlah_benar
    FROM bkt_siswa b
    JOIN siswa s ON b.id_siswa = s.id_siswa
    $where_siswa
");
while ($row = mysqli_fetch_assoc($res)) {
    $p = (float) $row['p_know'];
    $peta_bkt[(int) $row['id_siswa']][(int) $row['id_skill']] = [
        'p' => $p,
        'jawab' => (int) $row['jumlah_jawab'],
        'benar' => (int) $row['jumlah_benar'],
        'nilai' => nilaiBenar((int) $row['jumlah_benar'], (int) $row['jumlah_jawab']),
        'kategori' => statusSkill($p, $row['jumlah_benar'], $row['jumlah_jawab']),
    ];
}

// Ringkasan nilai per siswa-level.
$peta_level = [];
$res = mysqli_query($conn, "
    SELECT nq.id_siswa, nq.level_game,
           SUM(nq.status = 'Selesai') AS selesai,
           SUM(nq.status = 'Game Over') AS game_over
    FROM nilai_quiz nq
    JOIN siswa s ON nq.id_siswa = s.id_siswa
    $where_nilai
    GROUP BY nq.id_siswa, nq.level_game
");
while ($row = mysqli_fetch_assoc($res)) {
    $peta_level[(int) $row['id_siswa']][(int) $row['level_game']] = [
        'selesai' => (int) $row['selesai'],
        'game_over' => (int) $row['game_over'],
    ];
}

$level_tampil = $filter_level > 0 ? [$filter_level => $daftar_level[$filter_level] ?? ''] : $daftar_level;
$jumlah_skill = count($skill_tampil);

$rekap = [];
$footer = [];
foreach ($skill_tampil as $idSkill => $sk) {
    $footer[$idSkill] = ['menguasai' => 0, 'main' => 0, 'total_p' => 0.0, 'total_nilai' => 0.0];
}

foreach ($siswa_rekap as $s) {
    $id = (int) $s['id_siswa'];
    $baris = $s + ['sel' => [], 'dikuasai' => 0, 'dimainkan' => 0, 'p_min' => 1.0,
                   'belum' => [], 'cukup' => [], 'level_selesai' => 0, 'game_over' => 0];

    foreach ($skill_tampil as $idSkill => $sk) {
        $d = $peta_bkt[$id][$idSkill] ?? null;
        $baris['sel'][$idSkill] = $d;

        if ($d === null) {
            continue;
        }

        $p = $d['p'];
        $baris['dimainkan']++;
        $baris['p_min'] = min($baris['p_min'], $p);
        $footer[$idSkill]['main']++;
        $footer[$idSkill]['total_p'] += $p;
        $footer[$idSkill]['total_nilai'] += (float) $d['nilai'];

        $teks = $sk['kode'] . ' ' . $sk['nama_skill'] . ' (nilai ' . round((float) $d['nilai']) . ', ' . $d['benar'] . '/' . $d['jawab'] . ' benar)';

        if ($d['kategori'] === 'Menguasai') {
            $baris['dikuasai']++;
            $footer[$idSkill]['menguasai']++;
        } elseif ($d['kategori'] === 'Cukup Menguasai') {
            $baris['cukup'][] = $teks;
        } else {
            $baris['belum'][] = $teks;
        }
    }

    foreach ($level_tampil as $lv => $materi) {
        $info = $peta_level[$id][$lv] ?? null;
        if ($info) {
            if ($info['selesai'] > 0) $baris['level_selesai']++;
            $baris['game_over'] += $info['game_over'];
        }
    }

    $rekap[] = $baris;
}

if ($urut === 'perhatian') {
    // Yang paling perlu dibantu di atas: skill dikuasai paling sedikit,
    // lalu P-Know terendah, lalu game over terbanyak. Yang belum main di bawah.
    usort($rekap, function ($a, $b) {
        if (($a['dimainkan'] === 0) !== ($b['dimainkan'] === 0)) {
            return $a['dimainkan'] === 0 ? 1 : -1;
        }
        return [$a['dikuasai'], $a['p_min'], -$a['game_over']] <=> [$b['dikuasai'], $b['p_min'], -$b['game_over']];
    });
}

$siswa_main = 0;
$siswa_kuasai_semua = 0;
foreach ($rekap as $r) {
    if ($r['dimainkan'] > 0) $siswa_main++;
    if ($jumlah_skill > 0 && $r['dikuasai'] === $jumlah_skill) $siswa_kuasai_semua++;
}

/*
|--------------------------------------------------------------------------
| PERLU PERHATIAN
|--------------------------------------------------------------------------
| - ada skill Belum Menguasai (kategori P-Know + nilai, config/bkt.php), atau
| - game over 2 kali atau lebih, atau
| - nilai posttest di bawah NILAI_ACUAN (tes tertulis, tabel tes_siswa).
| Skill "Cukup" tidak dimasukkan supaya daftar hanya berisi siswa yang benar-benar perlu dibantu.
*/
$data_tes = ambilDataTes($conn, $filter_kelas);
$post_siswa = [];
foreach ($data_tes as $d) {
    $post_siswa[(int) $d['id_siswa']] = $d['nilai_post'];
}

$perhatian = [];
foreach ($rekap as $r) {
    $prioritas = 0;
    $r['post'] = $post_siswa[(int) $r['id_siswa']] ?? null;
    $r['post_rendah'] = $r['post'] !== null && $r['post'] < NILAI_ACUAN;
    if ($r['post_rendah']) $prioritas += 80 + (NILAI_ACUAN - $r['post']);
    if ($r['belum']) $prioritas += 100 + 10 * count($r['belum']);
    if ($r['game_over'] >= 2) $prioritas += 50 + $r['game_over'];

    if ($prioritas > 0) {
        $r['prioritas'] = $prioritas;
        $perhatian[] = $r;
    }
}
usort($perhatian, fn($a, $b) => $b['prioritas'] <=> $a['prioritas']);

/*
|--------------------------------------------------------------------------
| PERBANDINGAN PRETEST & POSTTEST (mengikuti filter kelas)
|--------------------------------------------------------------------------
*/
$viz_tes = grafikRingkasTes($data_tes);
$ringkas_tes = $viz_tes['ringkas'];

/*
|--------------------------------------------------------------------------
| CARA KERJA BKT (mengikuti filter kelas & level)
|--------------------------------------------------------------------------
*/
$bkt = dataBKT($conn, $filter_kelas, $filter_level);
$prm = $bkt['param_skill'] ? reset($bkt['param_skill']) : bktParamDefault();
$soal_awal = 0;
foreach ($bkt['soal'] as $jml => $n) {
    if ($jml < TRAP_MAX_SOAL) $soal_awal += $n;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Guru - Health & Sympathy</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="../assets/css/style.css?v=<?= time(); ?>">
    <link rel="stylesheet" href="../assets/css/nilai.css?v=<?= time(); ?>">
</head>
<body class="dashboard-body">

<div class="dashboard-container">
    <aside class="sidebar">
        <div class="brand">
            <small>ADMIN PANEL</small>
            <h2>Health &<br>Sympathy</h2>
        </div>

        <nav>
            <a href="dashboard.php" class="active">Dashboard</a>
            <a href="soal.php">Kelola Soal</a>
            <a href="siswa.php">Kelola Siswa</a>
            <a href="nilai.php">Nilai Siswa</a>
            <a href="pretest.php">Pretest &amp; Posttest</a>
            <a href="../logout.php" class="logout-link">Logout</a>
        </nav>
    </aside>

    <main class="main-content">
        <section class="topbar">
            <div>
                <h1>Dashboard Guru</h1>
                <p>Hasil pretest &amp; posttest dan penguasaan skill siswa menurut algoritma Bayesian Knowledge Tracing (BKT).</p>
            </div>

            <div class="user-pill">Halo, <?= e($_SESSION['nama_guru'] ?? 'Guru'); ?></div>
        </section>

        <section class="stats-grid stats-grid-4">
            <div class="stat-card">
                <p>Rata-rata Pretest &rarr; Posttest</p>
                <h3><?= e(angka($ringkas_tes['rata_pre'], 1)); ?> &rarr; <?= e(angka($ringkas_tes['rata_post'], 1)); ?></h3>
            </div>

            <div class="stat-card">
                <p>Siswa Sudah Bermain</p>
                <h3><?= e($siswa_main); ?> / <?= e(count($rekap)); ?></h3>
            </div>

            <div class="stat-card">
                <p>Menguasai Semua Skill (BKT)<?= $filter_level > 0 ? ' Level ' . e($filter_level) : ''; ?></p>
                <h3><?= e($siswa_kuasai_semua); ?> siswa</h3>
            </div>

            <div class="stat-card">
                <p>Perlu Dibantu</p>
                <h3><?= e(count($perhatian)); ?> siswa</h3>
            </div>
        </section>

        <section class="card section-gap">
            <form method="GET" action="dashboard.php" class="filter-inline">
                <div>
                    <label for="kelas">Kelas</label>
                    <select name="kelas" id="kelas">
                        <option value="">Semua Kelas</option>
                        <?php foreach ($daftar_kelas as $k): ?>
                            <option value="<?= e($k); ?>" <?= $filter_kelas === $k ? 'selected' : ''; ?>>Kelas <?= e($k); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="level">Level</label>
                    <select name="level" id="level">
                        <option value="0">Semua Level</option>
                        <?php foreach ($daftar_level as $lv => $materi): ?>
                            <option value="<?= e($lv); ?>" <?= $filter_level == $lv ? 'selected' : ''; ?>>
                                Level <?= e($lv); ?> - <?= e($materi); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($urut !== 'nama'): ?>
                    <input type="hidden" name="urut" value="<?= e($urut); ?>">
                <?php endif; ?>

                <div class="filter-inline-aksi">
                    <button type="submit" class="btn-primary">Terapkan</button>
                    <a href="dashboard.php" class="btn-secondary">Reset</a>
                </div>

                <a class="filter-inline-link" href="nilai.php">Analisis soal &amp; nilai lengkap &rarr;</a>
            </form>
        </section>

        <!-- ============================ CARA KERJA BKT ============================ -->
        <section class="card section-gap viz-card" id="bkt">
            <div class="section-header">
                <div>
                    <h2>Cara Kerja Algoritma BKT</h2>
                    <p>
                        <strong>Bayesian Knowledge Tracing (BKT)</strong> memperkirakan peluang siswa sudah menguasai suatu skill,
                        disebut <strong>P-Know</strong>, dan memperbaruinya setiap kali siswa menjawab soal di game.
                        Hasilnya dipakai game untuk menentukan kapan trap selesai dan apakah nyawa berkurang.
                    </p>
                </div>
            </div>

            <div class="bkt-param">
                <div><span>P(L0) &middot; awal</span><strong><?= e(angka($prm['p_init'])); ?></strong><small>peluang sudah menguasai sebelum bermain</small></div>
                <div><span>P(T) &middot; belajar</span><strong><?= e(angka($prm['p_learn'])); ?></strong><small>peluang menjadi menguasai setelah 1 soal</small></div>
                <div><span>P(G) &middot; menebak</span><strong><?= e(angka($prm['p_guess'])); ?></strong><small>peluang benar padahal belum menguasai</small></div>
                <div><span>P(S) &middot; keliru</span><strong><?= e(angka($prm['p_slip'])); ?></strong><small>peluang salah padahal sudah menguasai</small></div>
                <div><span>Batas Menguasai</span><strong>P-Know &ge; <?= e(angka(BKT_MASTERY)); ?></strong><small>dan nilai &ge; <?= e(NILAI_MENGUASAI); ?></small></div>
                <div><span>Batas Cukup</span><strong>P-Know &ge; <?= e(angka(BKT_CUKUP)); ?></strong><small>dan nilai &ge; <?= e(NILAI_CUKUP); ?></small></div>
            </div>

            <?php if ($bkt['jawaban']): ?>
                <div class="viz-grid viz-grid-dalam viz-grid-2 bkt-grid">
                    <div class="viz-panel">
                        <h3 class="viz-judul">Keputusan BKT di Setiap Trap</h3>
                        <p class="bkt-sub">Dari <?= e($bkt['total_trap']); ?> trap yang dimainkan siswa.</p>
                        <?= svgKeputusanTrap($bkt['trap']); ?>
                    </div>
                    <div class="viz-panel">
                        <h3 class="viz-judul">Jumlah Soal per Trap</h3>
                        <p class="bkt-sub"><?= e($soal_awal); ?> trap berhenti sebelum <?= e(TRAP_MAX_SOAL); ?> soal karena BKT sudah menilai siswa Menguasai.</p>
                        <?= svgJumlahSoalTrap($bkt['soal']); ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="empty-state">Belum ada jawaban siswa di game<?= $filter_kelas !== '' ? ' untuk Kelas ' . e($filter_kelas) : ''; ?>.</div>
            <?php endif; ?>

            <details class="cara-baca">
                <summary>Cara membaca &amp; rumus BKT</summary>
                <ul>
                    <li>Setiap kali siswa menjawab, P-Know diperbarui. Jika <strong>benar</strong>: P = P(L)&middot;(1&minus;S) &divide; [P(L)&middot;(1&minus;S) + (1&minus;P(L))&middot;G]. Jika <strong>salah</strong>: P = P(L)&middot;S &divide; [P(L)&middot;S + (1&minus;P(L))&middot;(1&minus;G)]. Lalu P-Know baru = P + (1&minus;P)&middot;T.</li>
                    <li>P-Know setiap skill dimulai dari P(L0) = <?= e(angka($prm['p_init'])); ?>, lalu naik saat jawaban benar dan turun saat jawaban salah.</li>
                    <li><strong>Keputusan trap</strong>: di akhir setiap trap BKT menentukan hasil. Menguasai dan Cukup &rarr; siswa lanjut; Belum &rarr; nyawa berkurang 1.</li>
                    <li><strong>Jumlah soal per trap</strong>: trap berisi <?= e(TRAP_MIN_SOAL); ?>&ndash;<?= e(TRAP_MAX_SOAL); ?> soal. Trap berhenti lebih awal begitu BKT menilai siswa Menguasai; jika belum, soal ditambah sampai <?= e(TRAP_MAX_SOAL); ?>.</li>
                    <li>Klik nama siswa pada tabel <em>Hasil BKT</em> di bawah untuk melihat perubahan P-Know siswa itu di setiap trap.</li>
                </ul>
            </details>
        </section>

        <!-- ============================ REKAP PENGUASAAN ============================ -->
        <section class="card section-gap" id="rekap">
            <div class="section-header">
                <div>
                    <h2>Hasil BKT: Penguasaan Skill Siswa</h2>
                    <p>
                        Di setiap sel: angka besar = <strong>nilai skill</strong> (% jawaban benar), angka kecil =
                        <strong>P-Know</strong> hasil BKT. Warna = status penguasaan. Klik nama siswa untuk melihat
                        perubahan P-Know di setiap trap.
                    </p>
                </div>
                <div class="urut-pilihan">
                    Urutkan:
                    <a class="<?= $urut === 'nama' ? 'aktif' : ''; ?>" href="<?= e(urlDashboard($filter_level, $filter_kelas, 'nama')); ?>#rekap">Nama</a>
                    <a class="<?= $urut === 'perhatian' ? 'aktif' : ''; ?>" href="<?= e(urlDashboard($filter_level, $filter_kelas, 'perhatian')); ?>#rekap">Paling perlu dibantu</a>
                </div>
            </div>

            <div class="legenda">
                <?php $syarat = teksSyaratKategori(); ?>
                <span><i class="sel-menguasai"></i> Menguasai (<?= e($syarat['Menguasai']); ?>)</span>
                <span><i class="sel-cukup"></i> Cukup (<?= e($syarat['Cukup Menguasai']); ?>)</span>
                <span><i class="sel-belum"></i> Belum (<?= e($syarat['Belum Menguasai']); ?>)</span>
                <span><i class="sel-kosong"></i> Belum dimainkan</span>
            </div>

            <div class="table-responsive">
                <table class="rekap-table">
                    <thead>
                        <tr>
                            <th rowspan="2" class="kolom-nama">Siswa</th>
                            <th rowspan="2">Kelas</th>
                            <?php foreach ($level_tampil as $lv => $materi): ?>
                                <?php $n = count(array_filter($skill_tampil, fn($sk) => (int) $sk['level_game'] === $lv)); ?>
                                <?php if ($n > 0): ?>
                                    <th colspan="<?= e($n); ?>" class="kolom-level" title="<?= e($materi); ?>">
                                        Level <?= e($lv); ?><span class="student-meta"><?= e($materi); ?></span>
                                    </th>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <th rowspan="2">Skill<br>Dikuasai</th>
                        </tr>
                        <tr>
                            <?php foreach ($skill_tampil as $sk): ?>
                                <th class="kolom-skill" title="<?= e($sk['nama_skill']); ?>"><?= e($sk['kode']); ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($rekap): ?>
                            <?php foreach ($rekap as $r): ?>
                                <tr>
                                    <td class="kolom-nama">
                                        <?= linkSiswa($r['id_siswa'], $r['nama_siswa']); ?>
                                        <span class="student-meta">NIS: <?= e($r['nis']); ?></span>
                                    </td>
                                    <td><?= e($r['kelas']); ?></td>
                                    <?php foreach ($skill_tampil as $idSkill => $sk): ?>
                                        <?php $d = $r['sel'][$idSkill]; ?>
                                        <td class="sel <?= e(kelasKategori($d ? $d['kategori'] : null)); ?>"
                                            title="<?= e($sk['nama_skill'] . ': ' . ($d === null ? 'belum dimainkan'
                                                : $d['kategori'] . ' | nilai ' . round((float) $d['nilai'], 1) . ' (' . $d['benar'] . '/' . $d['jawab'] . ' benar) | P-Know ' . number_format($d['p'], 4))); ?>">
                                            <?php if ($d === null): ?>
                                                &ndash;
                                            <?php else: ?>
                                                <?= e(round((float) $d['nilai'])); ?>
                                                <small class="sel-pknow">P-Know <?= e(angka($d['p'], 4)); ?></small>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td>
                                        <strong class="<?= $jumlah_skill > 0 && $r['dikuasai'] === $jumlah_skill ? 'teks-hijau' : ''; ?>">
                                            <?= e($r['dikuasai']); ?>/<?= e($jumlah_skill); ?>
                                        </strong>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?= e($jumlah_skill + 3); ?>" class="empty-state">Tidak ada siswa untuk filter ini.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>

                    <?php if ($rekap): ?>
                        <tfoot>
                            <tr>
                                <td class="kolom-nama"><strong>Siswa yang menguasai</strong></td>
                                <td></td>
                                <?php foreach ($skill_tampil as $idSkill => $sk): ?>
                                    <?php $f = $footer[$idSkill]; ?>
                                    <td title="<?= e($sk['nama_skill']); ?>">
                                        <strong><?= e($f['menguasai']); ?>/<?= e($f['main']); ?></strong>
                                    </td>
                                <?php endforeach; ?>
                                <td></td>
                            </tr>
                            <tr>
                                <td class="kolom-nama"><strong>Rata-rata P-Know</strong></td>
                                <td></td>
                                <?php foreach ($skill_tampil as $idSkill => $sk): ?>
                                    <?php $f = $footer[$idSkill]; $rata = $f['main'] > 0 ? $f['total_p'] / $f['main'] : null; ?>
                                    <td class="sel <?= e(kelasSel($rata)); ?>" title="<?= e($sk['nama_skill']); ?>"><?= $rata === null ? '&ndash;' : e(angka($rata, 4)); ?></td>
                                <?php endforeach; ?>
                                <td></td>
                            </tr>
                        </tfoot>
                    <?php endif; ?>
                </table>
            </div>

            <details class="cara-baca">
                <summary>Cara membaca</summary>
                <ul>
                    <li>Setiap jawaban siswa di game diolah algoritma <strong>BKT</strong> menjadi <strong>P-Know</strong>, yaitu peluang siswa sudah menguasai skill, dari 0 sampai 1 (1 = pasti menguasai). P-Know setiap skill mulai dari P(L0) = <?= e(angka($prm['p_init'])); ?> dan <strong>berlanjut</strong> dari trap ke trap pada skill yang sama, jadi wajar bila di akhir permainan mendekati 100%.</li>
                    <li>Status memakai P-Know <strong>dan</strong> nilai: <span class="badge badge-success">Menguasai</span> P-Know &ge; <?= e(angka(BKT_MASTERY)); ?> dan nilai &ge; <?= e(NILAI_MENGUASAI); ?>; <span class="badge badge-warning">Cukup</span> P-Know &ge; <?= e(angka(BKT_CUKUP)); ?> dan nilai &ge; <?= e(NILAI_CUKUP); ?>; <span class="badge badge-danger">Belum</span> selain itu.</li>
                    <li>Nilai ikut dipakai karena P-Know bisa tinggi walau beberapa jawaban salah, sehingga P-Know saja tidak cukup membedakan siswa.</li>
                    <li><strong>Rata-rata P-Know</strong> (baris paling bawah) = rata-rata P-Know akhir semua siswa pada skill tersebut.</li>
                    <li><strong>Skill Dikuasai</strong> = banyak skill berwarna hijau dari seluruh skill. Baris paling bawah = banyak siswa yang menguasai skill tersebut.</li>
                </ul>
            </details>

            <div class="kode-skill">
                <?php foreach ($skill_tampil as $sk): ?>
                    <span><strong><?= e($sk['kode']); ?></strong> = <?= e($sk['nama_skill']); ?> <em>(Level <?= e($sk['level_game']); ?>)</em></span>
                <?php endforeach; ?>
            </div>
        </section>
        <!-- ============================ PERLU PERHATIAN ============================ -->
        <section class="card section-gap" id="perhatian">
            <h2>Perlu Dibantu</h2>
            <p>
                Siswa yang menurut BKT masih punya skill <strong>Belum Menguasai</strong>, sering game over,
                atau nilai <strong>posttest</strong>-nya di bawah <?= e(NILAI_ACUAN); ?>. Klik nama untuk melihat detail.
            </p>

            <?php if ($perhatian): ?>
                <div class="perhatian-list">
                    <?php foreach ($perhatian as $r): ?>
                        <div class="perhatian-item <?= ($r['belum'] || $r['post_rendah']) ? 'perhatian-merah' : ($r['game_over'] >= 2 ? 'perhatian-oranye' : 'perhatian-kuning'); ?>">
                            <div class="perhatian-nama">
                                <?= linkSiswa($r['id_siswa'], $r['nama_siswa']); ?>
                                <span class="student-meta">Kelas <?= e($r['kelas']); ?> &middot; <?= e($r['dikuasai']); ?>/<?= e($jumlah_skill); ?> skill dikuasai</span>
                            </div>
                            <div class="perhatian-alasan">
                                <?php if ($r['post_rendah']): ?>
                                    <span class="badge badge-danger">Posttest <?= e(angka($r['post'])); ?> (di bawah <?= e(NILAI_ACUAN); ?>)</span>
                                <?php endif; ?>
                                <?php foreach ($r['belum'] as $t): ?>
                                    <span class="badge badge-danger">Belum: <?= e($t); ?></span>
                                <?php endforeach; ?>
                                <?php if ($r['game_over'] >= 2): ?>
                                    <span class="badge badge-orange">Game over <?= e($r['game_over']); ?>&times;</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php elseif ($siswa_main > 0): ?>
                <div class="empty-state">Tidak ada siswa yang perlu dibantu.</div>
            <?php else: ?>
                <div class="empty-state">Belum ada siswa yang bermain.</div>
            <?php endif; ?>

            <details class="cara-baca">
                <summary>Cara membaca</summary>
                <ul>
                    <li>Label merah <strong>Belum: S2 &hellip; (nilai 58, 14/24 benar)</strong> artinya pada skill S2 siswa baru menjawab benar 14 dari 24 soal, sehingga BKT menilai skill itu belum dikuasai.</li>
                    <li>Label oranye <strong>Game over</strong> muncul bila siswa kehabisan nyawa 2 kali atau lebih.</li>
                    <li>Label <strong>Posttest &hellip; (di bawah <?= e(NILAI_ACUAN); ?>)</strong> berasal dari tes tertulis sesudah bermain: siswa belum mencapai nilai acuan.</li>
                </ul>
            </details>
        </section>

        <!-- ======================= PERBANDINGAN PRETEST & POSTTEST ======================= -->
        <section class="card section-gap viz-card" id="pretest-posttest">
            <div class="section-header">
                <div>
                    <h2>Perbandingan Pretest &amp; Posttest</h2>
                    <p>
                        Hasil tes tertulis sebelum dan sesudah bermain<?= $filter_kelas !== '' ? ' &middot; Kelas ' . e($filter_kelas) : ''; ?>.
                        <a class="filter-inline-link" href="pretest.php<?= $filter_kelas !== '' ? '?kelas=' . e(urlencode($filter_kelas)) : ''; ?>">Input &amp; tabel lengkap &rarr;</a>
                    </p>
                </div>
                <?= legendaTes(); ?>
            </div>

            <?php if ($ringkas_tes['pre'] || $ringkas_tes['post']): ?>
                <div class="viz-ringkas viz-ringkas-2">
                    <div><span>Rata-rata N-Gain</span><strong><?= e(angka($ringkas_tes['rata_gain'])); ?><?= $ringkas_tes['rata_gain'] !== null ? ' (' . e(kategoriNGain($ringkas_tes['rata_gain'])) . ')' : ''; ?></strong></div>
                    <div><span>Siswa mencapai nilai <?= e(NILAI_ACUAN); ?></span><strong><?= e($ringkas_tes['acuan_pre']); ?> &rarr; <?= e($ringkas_tes['acuan_post']); ?> siswa</strong></div>
                </div>

                <div class="viz-grid viz-grid-dalam viz-grid-2">
                    <div class="viz-panel">
                        <h3 class="viz-judul">Rata-rata Nilai</h3>
                        <?= $viz_tes['rata']; ?>
                    </div>
                    <div class="viz-panel">
                        <h3 class="viz-judul">Kategori N-Gain</h3>
                        <?= $viz_tes['gain']; ?>
                    </div>
                </div>

                <details class="cara-baca">
                    <summary>Cara membaca</summary>
                    <ul>
                        <li><strong>Rata-rata Nilai</strong>: rata-rata nilai seluruh siswa pada pretest (sebelum bermain) dan posttest (sesudah bermain). Nilai = jumlah benar &divide; jumlah soal &times; 100.</li>
                        <li><strong>N-Gain</strong> = (posttest &minus; pretest) &divide; (100 &minus; pretest): besar kenaikan dibanding kenaikan maksimal yang masih mungkin. Tinggi &ge; 0,7; Sedang 0,3&ndash;0,7; Rendah &lt; 0,3 (Hake, 1998).</li>
                        <li><strong>Siswa mencapai nilai <?= e(NILAI_ACUAN); ?></strong>: banyak siswa yang nilainya &ge; <?= e(NILAI_ACUAN); ?> pada pretest &rarr; posttest.</li>
                    </ul>
                </details>

            <?php else: ?>
                <div class="empty-state">
                    Belum ada nilai pretest/posttest<?= $filter_kelas !== '' ? ' untuk Kelas ' . e($filter_kelas) : ''; ?>.
                    Masukkan di menu <a href="pretest.php">Pretest &amp; Posttest</a>.
                </div>
            <?php endif; ?>
        </section>

    </main>
</div>

</body>
</html>
