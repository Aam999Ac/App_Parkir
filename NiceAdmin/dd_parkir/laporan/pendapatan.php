<?php
require_once __DIR__ . '/../bootstrap.php';
require_roles(['Admin', 'Owner']);

$conn = db_connect();
$pageTitle = 'Laporan Pendapatan';

$tanggalMulai = $_GET['tanggal_mulai'] ?? date('Y-m-01');
$tanggalSelesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$isExportCsv = ($_GET['export'] ?? '') === 'csv';

$totalColumn = db_has_column('tb_transaksi', 'total_bayar') ? 'total_bayar' : 'biaya_total';

$sql = "SELECT DATE(waktu_keluar) AS tanggal, COUNT(*) AS total_transaksi, COALESCE(SUM({$totalColumn}), 0) AS total_pendapatan
        FROM tb_transaksi
        WHERE waktu_keluar IS NOT NULL
          AND DATE(waktu_keluar) BETWEEN ? AND ?
        GROUP BY DATE(waktu_keluar)
    ORDER BY DATE(waktu_keluar) DESC";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'ss', $tanggalMulai, $tanggalSelesai);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$totalAll = 0;
$rows = [];
while ($row = mysqli_fetch_assoc($result)) {
    $rows[] = $row;
    $totalAll += (float) $row['total_pendapatan'];
}
mysqli_stmt_close($stmt);

if ($isExportCsv) {
    $filename = 'laporan_pendapatan_' . $tanggalMulai . '_sd_' . $tanggalSelesai . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Tanggal', 'Total Transaksi', 'Total Pendapatan']);
    foreach ($rows as $row) {
        fputcsv($output, [
            $row['tanggal'],
            (int) $row['total_transaksi'],
            (float) $row['total_pendapatan'],
        ]);
    }
    fputcsv($output, []);
    fputcsv($output, ['TOTAL', '', (float) $totalAll]);
    fclose($output);
    exit;
}

require __DIR__ . '/../partials/header.php';
?>
<section class="section">
    <div class="card">
        <div class="card-body pt-3">
            <form method="GET" class="row g-2 mb-3">
                <div class="col-md-3">
                    <label class="form-label">Tanggal Mulai</label>
                    <input type="date" name="tanggal_mulai" class="form-control" value="<?= e($tanggalMulai); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tanggal Selesai</label>
                    <input type="date" name="tanggal_selesai" class="form-control" value="<?= e($tanggalSelesai); ?>">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary">Filter</button>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <a class="btn btn-success"
                        href="<?= e(base_url('laporan/pendapatan.php?tanggal_mulai=' . urlencode($tanggalMulai) . '&tanggal_selesai=' . urlencode($tanggalSelesai) . '&export=csv')); ?>">Export
                        CSV (Excel)</a>
                </div>
            </form>

            <h5>Total Pendapatan: <span class="text-success"><?= e(rupiah((float) $totalAll)); ?></span></h5>

            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Total Transaksi</th>
                            <th>Total Pendapatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><?= e($row['tanggal']); ?></td>
                                <td><?= e((string) $row['total_transaksi']); ?></td>
                                <td><?= e(rupiah((float) $row['total_pendapatan'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (count($rows) === 0): ?>
                            <tr>
                                <td colspan="3" class="text-center">Data tidak ditemukan.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>