<?php
require_once __DIR__ . '/../bootstrap.php';
require_roles(['Admin', 'Petugas']);

header('Content-Type: application/json');

if (!is_post()) {
    echo json_encode(['success' => false, 'message' => 'Metode request tidak valid.']);
    exit;
}

if (!verify_csrf_token($_POST['_csrf'] ?? null)) {
    echo json_encode(['success' => false, 'message' => 'Token keamanan tidak valid.']);
    exit;
}

$transaksiId = (int) ($_POST['transaksi_id'] ?? 0);
$waktuKeluar = trim($_POST['waktu_keluar'] ?? '');

if ($transaksiId <= 0 || $waktuKeluar === '') {
    echo json_encode(['success' => false, 'message' => 'Parameter belum lengkap.']);
    exit;
}

$conn = db_connect();
$transaksiPk = transaksi_pk_column();
if (db_has_column('tb_transaksi', 'nomor_polisi')) {
    $sql = "SELECT {$transaksiPk} AS id, nomor_polisi, jenis_kendaraan, waktu_masuk FROM tb_transaksi WHERE {$transaksiPk} = ? AND waktu_keluar IS NULL LIMIT 1";
} else {
    $sql = 'SELECT t.id AS id, t.plat_nomor AS nomor_polisi, t.jenis_kendaraan, t.waktu_masuk
            FROM tb_transaksi t
            WHERE t.id = ? AND t.waktu_keluar IS NULL
            LIMIT 1';
}
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $transaksiId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$transaksi = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$transaksi) {
    echo json_encode(['success' => false, 'message' => 'Transaksi aktif tidak ditemukan.']);
    exit;
}

$tarif = get_tarif_by_kendaraan($transaksi['jenis_kendaraan']);
if (!$tarif) {
    echo json_encode(['success' => false, 'message' => 'Tarif untuk jenis kendaraan belum diatur.']);
    exit;
}

$calc = calculate_parking_cost($transaksi['waktu_masuk'], $waktuKeluar, $tarif);

echo json_encode([
    'success' => true,
    'data' => [
        'nomor_polisi' => $transaksi['nomor_polisi'],
        'jenis_kendaraan' => $transaksi['jenis_kendaraan'],
        'waktu_masuk' => $transaksi['waktu_masuk'],
        'durasi_jam' => $calc['durasi_jam'],
        'durasi_menit' => $calc['durasi_menit'],
        'jam_tambahan' => $calc['jam_tambahan'],
        'tarif_dasar' => $calc['tarif_dasar'],
        'denda' => $calc['denda'],
        'total_bayar' => $calc['total_bayar'],
    ],
]);
