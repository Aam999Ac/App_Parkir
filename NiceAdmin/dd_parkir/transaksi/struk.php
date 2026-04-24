<?php
require_once __DIR__ . '/../bootstrap.php';
require_roles(['Admin', 'Petugas']);

$transaksiId = (int) ($_GET['id'] ?? 0);
if ($transaksiId <= 0) {
    set_flash('error', 'ID transaksi tidak valid.');
    redirect('transaksi/checkout.php');
}

$conn = db_connect();
$userPk = user_pk_column();
if (db_has_column('tb_transaksi', 'nomor_polisi')) {
    $sql = 'SELECT t.*, u1.nama_lengkap AS petugas_masuk, u2.nama_lengkap AS petugas_keluar
        FROM tb_transaksi t
        LEFT JOIN tb_user u1 ON u1.' . $userPk . ' = t.user_id
        LEFT JOIN tb_user u2 ON u2.' . $userPk . ' = t.user_id_checkout
        WHERE t.id = ? LIMIT 1';
} else {
    $sql = 'SELECT t.id AS id, t.plat_nomor AS nomor_polisi, t.jenis_kendaraan, t.waktu_masuk, t.waktu_keluar,
           (t.durasi_menit / 60) AS durasi_menit, t.tarif_dasar, t.denda, t.biaya_total AS total_bayar
        FROM tb_transaksi t
        WHERE t.id = ?
        LIMIT 1';
}
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $transaksiId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$trx = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$trx) {
    set_flash('error', 'Data transaksi tidak ditemukan.');
    redirect('transaksi/checkout.php');
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk Transaksi #<?= e((string) $trx['id']); ?></title>
    <link href="<?= e(asset_url('vendor/bootstrap/css/bootstrap.min.css')); ?>" rel="stylesheet">
</head>

<body class="bg-light">
    <div class="container py-4">
        <div class="card mx-auto" style="max-width: 520px;">
            <div class="card-body">
                <h5 class="text-center">STRUK PARKIR <?= APP_NAME; ?></h5>
                <hr>
                <p class="mb-1"><strong>ID Transaksi:</strong> <?= e((string) $trx['id']); ?></p>
                <p class="mb-1"><strong>No. Polisi:</strong> <?= e($trx['nomor_polisi']); ?></p>
                <p class="mb-1"><strong>Jenis Kendaraan:</strong> <?= e($trx['jenis_kendaraan']); ?></p>
                <p class="mb-1"><strong>Waktu Masuk:</strong> <?= e($trx['waktu_masuk']); ?></p>
                <p class="mb-1"><strong>Waktu Keluar:</strong> <?= e($trx['waktu_keluar'] ?? '-'); ?></p>
                <p class="mb-1"><strong>Durasi:</strong> <?= e((string) ($trx['durasi_menit'] ?? 0)); ?> menit</p>
                <p class="mb-1"><strong>Tarif Dasar:</strong> <?= e(rupiah((float) ($trx['tarif_dasar'] ?? 0))); ?></p>
                <p class="mb-1"><strong>Denda:</strong> <?= e(rupiah((float) ($trx['denda'] ?? 0))); ?></p>
                <p class="mb-1"><strong>Total Bayar:</strong> <?= e(rupiah((float) ($trx['total_bayar'] ?? 0))); ?></p>
                <p class="mb-1"><strong>Petugas Masuk:</strong> <?= e($trx['petugas_masuk'] ?? '-'); ?></p>
                <p class="mb-1"><strong>Petugas Keluar:</strong> <?= e($trx['petugas_keluar'] ?? '-'); ?></p>
                <hr>
                <div class="d-flex gap-2">
                    <button onclick="window.print()" class="btn btn-primary btn-sm">Cetak Struk</button>
                    <a href="<?= e(base_url('transaksi/checkout.php')); ?>" class="btn btn-secondary btn-sm">Kembali</a>
                </div>
            </div>
        </div>
    </div>
</body>

</html>