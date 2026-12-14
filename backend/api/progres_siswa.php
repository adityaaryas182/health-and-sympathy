<?php

/*
|--------------------------------------------------------------------------
| Progres pemahaman (BKT) seorang siswa untuk ditampilkan di game
|--------------------------------------------------------------------------
| Game mengirim: id_siswa (GET atau POST).
| Data sama dengan halaman Detail Siswa di dashboard guru:
|   - pemahaman  = P-Know terakhir (bkt_siswa.p_know), null bila belum dimainkan
|   - status     = kategoriPenguasaan(P-Know, nilai) dari config/bkt.php
|   - riwayat    = P-Know di awal trap pertama skill itu, lalu setelah setiap
|                  trap (hasil_trap, urut waktu, termasuk remedial & ulang level)
*/

header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

require_once '../config/database.php';
require_once '../config/bkt.php';

/** @var mysqli $conn */

function sendJson($data)
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function tolak($pesan)
{
    sendJson(["success" => false, "message" => $pesan, "data" => null]);
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$id_siswa = intval($_POST['id_siswa'] ?? $_GET['id_siswa'] ?? 0);
if ($id_siswa <= 0) {
    tolak("id_siswa tidak valid.");
}

function ambil(mysqli $conn, $sql, $id)
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        error_log("progres_siswa: " . mysqli_error($conn));
        tolak("Gagal membaca data progres.");
    }
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

$siswa = ambil($conn, "SELECT id_siswa, nama_siswa FROM siswa WHERE id_siswa = ?", $id_siswa);
if (!$siswa) {
    tolak("Siswa tidak ditemukan.");
}

$bkt = [];
foreach (ambil($conn, "SELECT id_skill, p_know, jumlah_jawab, jumlah_benar FROM bkt_siswa WHERE id_siswa = ?", $id_siswa) as $row) {
    $bkt[(int) $row['id_skill']] = $row;
}

$riwayat = [];
foreach (ambil($conn, "SELECT id_skill, p_awal, p_akhir FROM hasil_trap WHERE id_siswa = ? ORDER BY id_hasil ASC", $id_siswa) as $t) {
    $sk = (int) $t['id_skill'];
    if (!isset($riwayat[$sk])) {
        $riwayat[$sk] = [round((float) $t['p_awal'], 4)];
    }
    $riwayat[$sk][] = round((float) $t['p_akhir'], 4);
}

// Kode S1..Sn mengikuti urutan level (sama dengan dashboard guru).
$skills = [];
$i = 1;
$res = mysqli_query($conn, "SELECT id_skill, nama_skill, materi, level_game FROM skill ORDER BY level_game ASC, id_skill ASC");
while ($row = mysqli_fetch_assoc($res)) {
    $id = (int) $row['id_skill'];
    $b = $bkt[$id] ?? null;
    $jawab = $b ? (int) $b['jumlah_jawab'] : 0;
    $benar = $b ? (int) $b['jumlah_benar'] : 0;
    $dimainkan = $b !== null && $jawab > 0;
    $pKnow = $dimainkan ? (float) $b['p_know'] : null;
    $nilai = nilaiBenar($benar, $jawab);

    $skills[] = [
        "id_skill" => $id,
        "kode" => 'S' . $i++,
        "nama_skill" => $row['nama_skill'],
        "materi" => $row['materi'] ?? '',
        "level_game" => (int) $row['level_game'],
        "dimainkan" => $dimainkan,
        "pemahaman" => $dimainkan ? round($pKnow, 4) : 0,
        "jumlah_jawab" => $jawab,
        "jumlah_benar" => $benar,
        "nilai" => $nilai === null ? 0 : (float) $nilai,
        "status" => $dimainkan ? kategoriPenguasaan($pKnow, $nilai) : 'Belum Dimainkan',
        "riwayat" => $riwayat[$id] ?? [],
    ];
}

sendJson([
    "success" => true,
    "message" => "OK",
    "data" => [
        "nama_siswa" => $siswa[0]['nama_siswa'],
        "batas_menguasai" => BKT_MASTERY,
        "batas_cukup" => BKT_CUKUP,
        "skills" => $skills,
    ],
]);
