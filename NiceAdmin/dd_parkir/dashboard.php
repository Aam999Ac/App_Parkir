<?php
require_once __DIR__ . '/bootstrap.php';
require_login();

$conn = db_connect();
$pageTitle = 'Dashboard';
$user = current_user();

// Get today's stats
$todayDate = date('Y-m-d');
$statsQuery = "SELECT 
    COUNT(*) AS total_transaksi,
    COALESCE(SUM(biaya_total), 0) AS total_pendapatan,
    COALESCE(SUM(CASE WHEN status = 'masuk' THEN 1 ELSE 0 END), 0) AS kendaraan_masuk
FROM tb_transaksi
WHERE DATE(waktu_masuk) = ?";
$statsStmt = mysqli_prepare($conn, $statsQuery);
mysqli_stmt_bind_param($statsStmt, 's', $todayDate);
mysqli_stmt_execute($statsStmt);
$statsResult = mysqli_stmt_get_result($statsStmt);
$stats = mysqli_fetch_assoc($statsResult);
mysqli_stmt_close($statsStmt);

// Get area parking status
$areaQuery = "SELECT id, nama_area, jenis_kendaraan, total_slot, slot_terisi FROM tb_area_parkir ORDER BY id";
$areaResult = mysqli_query($conn, $areaQuery);
$areas = [];
while ($area = mysqli_fetch_assoc($areaResult)) {
    $areas[] = $area;
}

// Get monthly revenue for chart (last 12 months)
$monthlyQuery = "SELECT 
    DATE_FORMAT(waktu_masuk, '%Y-%m') AS month,
    COALESCE(SUM(biaya_total), 0) AS total
FROM tb_transaksi
WHERE waktu_masuk >= DATE_SUB(NOW(), INTERVAL 12 MONTH) AND status = 'keluar'
GROUP BY DATE_FORMAT(waktu_masuk, '%Y-%m')
ORDER BY month";
$monthlyResult = mysqli_query($conn, $monthlyQuery);
$monthlyData = [];
while ($monthly = mysqli_fetch_assoc($monthlyResult)) {
    $monthlyData[] = $monthly;
}

// Get latest transactions
$latestQuery = "SELECT 
    t.id,
    t.plat_nomor,
    t.jenis_kendaraan,
    t.waktu_masuk,
    t.waktu_keluar,
    t.biaya_total,
    t.status,
    a.nama_area
FROM tb_transaksi t
LEFT JOIN tb_area_parkir a ON a.id = t.id_area
ORDER BY t.id DESC
LIMIT 10";
$latestResult = mysqli_query($conn, $latestQuery);
$latestTransactions = [];
while ($latest = mysqli_fetch_assoc($latestResult)) {
    $latestTransactions[] = $latest;
}

require __DIR__ . '/partials/header.php';
?>
<section class="section">
    <!-- Top KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-xxl-3 col-md-6">
            <div class="card info-card sales-card">
                <div class="card-body">
                    <h5 class="card-title">Transaksi Hari Ini</h5>
                    <h6 class="fs-4"><?= e((int) $stats['total_transaksi']); ?></h6>
                </div>
            </div>
        </div>
        <div class="col-xxl-3 col-md-6">
            <div class="card info-card revenue-card">
                <div class="card-body">
                    <h5 class="card-title">Pendapatan Hari Ini</h5>
                    <h6 class="fs-4"><?= e(number_format($stats['total_pendapatan'], 0, ',', '.')); ?></h6>
                </div>
            </div>
        </div>
        <div class="col-xxl-3 col-md-6">
            <div class="card info-card customers-card">
                <div class="card-body">
                    <h5 class="card-title">Kendaraan Aktif</h5>
                    <h6 class="fs-4"><?= e((int) $stats['kendaraan_masuk']); ?></h6>
                </div>
            </div>
        </div>
        <div class="col-xxl-3 col-md-6">
            <div class="card info-card revenue-card">
                <div class="card-body">
                    <h5 class="card-title">Total Kendaraan Terdaftar</h5>
                    <h6 class="fs-4"><?php
                    $countQuery = "SELECT COUNT(*) AS total FROM tb_kendaraan";
                    $countResult = mysqli_query($conn, $countQuery);
                    $countRow = mysqli_fetch_assoc($countResult);
                    echo e((int) $countRow['total']);
                    ?></h6>
                </div>
            </div>
        </div>
    </div>

    <!-- Bar Chart - Revenue Bulanan -->
    <div class="row mb-4">
        <div class="col-lg-12">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Pendapatan Bulanan</h5>
                    <canvas id="revenueChart" height="100"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Area Parkir Status-->
    <div class="row mb-4">
        <div class="col-12">
            <h5 class="mb-3">Status Area Parkir</h5>
        </div>
        <?php foreach ($areas as $area): ?>
            <?php
            $terisi = (int) $area['slot_terisi'];
            $kapasitas = (int) $area['total_slot'];
            $sisa = $kapasitas - $terisi;
            $persentase = $kapasitas > 0 ? round(($terisi / $kapasitas) * 100) : 0;
            $statusColor = $persentase >= 80 ? 'danger' : ($persentase >= 50 ? 'warning' : 'success');
            ?>
            <div class="col-lg-4 col-md-6 mb-3">
                <div class="card">
                    <div class="card-body">
                        <h6 class="card-title"><?= e($area['nama_area']); ?></h6>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <small class="text-muted"><?= e($area['jenis_kendaraan']); ?></small>
                            <span class="badge bg-<?= e($statusColor); ?>"><?= e($persentase); ?>%</span>
                        </div>
                        <div class="progress mb-2" role="progressbar" aria-valuenow="<?= e($persentase); ?>"
                            aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar bg-<?= e($statusColor); ?>" style="width: <?= e($persentase); ?>%">
                            </div>
                        </div>
                        <small class="text-muted"><?= e($terisi); ?> / <?= e($kapasitas); ?> slot (Sisa:
                            <strong><?= e($sisa); ?></strong>)</small>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Transaksi Terbaru -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Transaksi Terbaru</h5>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Plat</th>
                                    <th>Jenis</th>
                                    <th>Area</th>
                                    <th>Waktu Masuk</th>
                                    <th>Waktu Keluar</th>
                                    <th>Biaya</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($latestTransactions) > 0): ?>
                                    <?php foreach ($latestTransactions as $trx): ?>
                                        <tr>
                                            <td><?= e((int) $trx['id']); ?></td>
                                            <td><?= e($trx['plat_nomor'] ?? '-'); ?></td>
                                            <td><small><?= e($trx['jenis_kendaraan'] ?? '-'); ?></small></td>
                                            <td><small><?= e($trx['nama_area'] ?? '-'); ?></small></td>
                                            <td><small><?= e($trx['waktu_masuk'] ? date('d/m H:i', strtotime($trx['waktu_masuk'])) : '-'); ?></small>
                                            </td>
                                            <td><small><?= e($trx['waktu_keluar'] ? date('d/m H:i', strtotime($trx['waktu_keluar'])) : '-'); ?></small>
                                            </td>
                                            <td>
                                                <strong>
                                                    <?php
                                                    $biaya = (float) ($trx['biaya_total'] ?? 0);
                                                    echo $biaya > 0 ? 'Rp ' . number_format($biaya, 0, ',', '.') : '-';
                                                    ?>
                                                </strong>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?= $trx['status'] === 'masuk' ? 'info' : 'success'; ?>">
                                                    <?= e(ucfirst($trx['status'])); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-3">Belum ada transaksi</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<script src="<?= e(asset_url('vendor/chart.js/chart.umd.js')); ?>"></script>
<script>
    // Prepare data untuk bar chart
    const monthlyLabels = [<?php
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $labels = [];
    foreach ($monthlyData as $data) {
        $date = DateTime::createFromFormat('Y-m', $data['month']);
        $labels[] = strtoupper($date->format('M'));
    }
    echo '"' . implode('", "', $labels) . '"';
    ?>];
    const monthlyValues = [<?= implode(', ', array_map(fn($m) => $m['total'], $monthlyData)); ?>];

    // Bar Chart
    const revenueCtx = document.getElementById('revenueChart').getContext('2d');
    const revenueChart = new Chart(revenueCtx, {
        type: 'bar',
        data: {
            labels: monthlyLabels,
            datasets: [{
                label: 'Pendapatan (Rp)',
                data: monthlyValues,
                backgroundColor: [
                    '#FF6B6B', '#FFA07A', '#FFB6C1', '#FFE4B5',
                    '#FFFACD', '#F0E68C', '#87CEFA', '#87CEEB',
                    '#B0E0E6', '#ADD8E6', '#E6E6FA', '#DDA0DD'
                ],
                borderColor: '#333',
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    display: false
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function (value) {
                            return 'Rp ' + value.toLocaleString('id-ID');
                        }
                    }
                }
            }
        }
    });
</script>
<?php require __DIR__ . '/partials/footer.php'; ?>