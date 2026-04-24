<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();

$successMessage = '';
$errorMessage = '';
$transactionResult = null;

// Ambil data area parkir 
$conn = db_connect();
$areaSQL = "SELECT id, nama_area, jenis_kendaraan, total_slot, slot_terisi FROM tb_area_parkir ORDER BY jenis_kendaraan ASC";
$areaResult = mysqli_query($conn, $areaSQL);
$parkingAreas = mysqli_fetch_all($areaResult, MYSQLI_ASSOC);

// Ambil riwayat transaksi hari ini
$todaySQL = "SELECT t.id, t.plat_nomor, t.jenis_kendaraan, a.nama_area, t.waktu_masuk, t.waktu_keluar, t.status, t.biaya_total
             FROM tb_transaksi t
             LEFT JOIN tb_area_parkir a ON t.id_area = a.id
             WHERE DATE(t.waktu_masuk) = CURDATE()
             ORDER BY t.waktu_masuk DESC
             LIMIT 10";
$todayResult = mysqli_query($conn, $todaySQL);
$todayTransactions = mysqli_fetch_all($todayResult, MYSQLI_ASSOC);

if (is_post() && isset($_POST['plat_nomor'])) {
    $platNomor = strtoupper(trim($_POST['plat_nomor']));

    if ($platNomor === '') {
        $errorMessage = 'Plat nomor wajib diisi.';
    } else {
        // Cek apakah plat terdaftar
        $vehicleSQL = "SELECT id, jenis_kendaraan FROM tb_kendaraan WHERE plat_nomor = ? LIMIT 1";
        $stmt = mysqli_prepare($conn, $vehicleSQL);
        mysqli_stmt_bind_param($stmt, 's', $platNomor);
        mysqli_stmt_execute($stmt);
        $vehicleResult = mysqli_stmt_get_result($stmt);
        $vehicle = mysqli_fetch_assoc($vehicleResult);
        mysqli_stmt_close($stmt);

        if (!$vehicle) {
            $errorMessage = 'Plat nomor <strong>' . e($platNomor) . '</strong> tidak terdaftar! <a href="' . e(base_url('master/kendaraan_tambah.php')) . '" class="alert-link">Tambah kendaraan</a>';
        } else {
            // Cek transaksi aktif
            $activeSQL = "SELECT id, id_area, waktu_masuk FROM tb_transaksi 
                          WHERE plat_nomor = ? AND status = 'masuk' 
                          ORDER BY waktu_masuk DESC LIMIT 1";
            $stmt = mysqli_prepare($conn, $activeSQL);
            mysqli_stmt_bind_param($stmt, 's', $platNomor);
            mysqli_stmt_execute($stmt);
            $activeResult = mysqli_stmt_get_result($stmt);
            $activeTransaction = mysqli_fetch_assoc($activeResult);
            mysqli_stmt_close($stmt);

            if ($activeTransaction) {
                // CHECKOUT LOGIC
                $transactionId = $activeTransaction['id'];
                $areaId = $activeTransaction['id_area'];
                $waktuMasuk = $activeTransaction['waktu_masuk'];
                $waktuKeluar = date('Y-m-d H:i:s');

                // Hitung durasi
                $durasiDetik = strtotime($waktuKeluar) - strtotime($waktuMasuk);
                $durasiMenit = ceil($durasiDetik / 60);

                // Ambil tarif
                $tarifSQL = "SELECT tarif_dasar, durasi_dasar_jam, tarif_per_jam_tambahan 
                             FROM tb_tarif WHERE jenis_kendaraan = ? LIMIT 1";
                $stmt = mysqli_prepare($conn, $tarifSQL);
                mysqli_stmt_bind_param($stmt, 's', $vehicle['jenis_kendaraan']);
                mysqli_stmt_execute($stmt);
                $tarifResult = mysqli_stmt_get_result($stmt);
                $tarif = mysqli_fetch_assoc($tarifResult);
                mysqli_stmt_close($stmt);

                // Hitung biaya
                $tarifDasar = $tarif['tarif_dasar'] ?? 0;
                $durasiDasarJam = $tarif['durasi_dasar_jam'] ?? 1;
                $tarifPerJamTambahan = $tarif['tarif_per_jam_tambahan'] ?? 0;

                $durasiJam = $durasiMenit / 60;
                $biayaTambahan = 0;

                if ($durasiJam > $durasiDasarJam) {
                    $jamTambahan = ceil($durasiJam - $durasiDasarJam);
                    $biayaTambahan = $jamTambahan * $tarifPerJamTambahan;
                }

                $biayaTotal = $tarifDasar + $biayaTambahan;

                // UPDATE transaksi
                $updateSQL = "UPDATE tb_transaksi 
                              SET waktu_keluar = ?, durasi_menit = ?, tarif_dasar = ?, biaya_total = ?, status = 'keluar', id_user_keluar = ?, updated_at = NOW()
                              WHERE id = ?";
                $stmt = mysqli_prepare($conn, $updateSQL);
                $userId = $_SESSION['user']['id'];
                mysqli_stmt_bind_param($stmt, 'sdddii', $waktuKeluar, $durasiMenit, $tarifDasar, $biayaTotal, $userId, $transactionId);

                if (mysqli_stmt_execute($stmt)) {
                    // Decrement area slot
                    $decrementSQL = "UPDATE tb_area_parkir SET slot_terisi = slot_terisi - 1 WHERE id = ? AND slot_terisi > 0";
                    $stmtDecrement = mysqli_prepare($conn, $decrementSQL);
                    mysqli_stmt_bind_param($stmtDecrement, 'i', $areaId);
                    mysqli_stmt_execute($stmtDecrement);
                    mysqli_stmt_close($stmtDecrement);

                    log_activity($userId, 'CHECKOUT', 'Plat: ' . $platNomor);

                    $transactionResult = [
                        'type' => 'checkout',
                        'plat_nomor' => $platNomor,
                        'jenis' => $vehicle['jenis_kendaraan'],
                        'waktu_masuk' => $waktuMasuk,
                        'waktu_keluar' => $waktuKeluar,
                        'durasi_menit' => $durasiMenit,
                        'tarif_dasar' => $tarifDasar,
                        'biaya_tambahan' => $biayaTambahan,
                        'biaya_total' => $biayaTotal
                    ];
                    $successMessage = 'Checkout berhasil!';
                }
                mysqli_stmt_close($stmt);

            } else {
                // CHECKIN LOGIC

                // Cari area tersedia
                $areaSQL = "SELECT id FROM tb_area_parkir 
                            WHERE jenis_kendaraan = ? AND slot_terisi < total_slot 
                            ORDER BY id ASC LIMIT 1";
                $stmt = mysqli_prepare($conn, $areaSQL);
                mysqli_stmt_bind_param($stmt, 's', $vehicle['jenis_kendaraan']);
                mysqli_stmt_execute($stmt);
                $areaResult = mysqli_stmt_get_result($stmt);
                $selectedArea = mysqli_fetch_assoc($areaResult);
                mysqli_stmt_close($stmt);

                if (!$selectedArea) {
                    $errorMessage = 'Tidak ada area parkir yang tersedia untuk jenis ' . e($vehicle['jenis_kendaraan']);
                } else {
                    $areaId = $selectedArea['id'];
                    $waktuMasuk = date('Y-m-d H:i:s');
                    $userId = $_SESSION['user']['id'];

                    // INSERT transaksi baru
                    $insertSQL = "INSERT INTO tb_transaksi 
                                  (plat_nomor, id_kendaraan, id_area, jenis_kendaraan, waktu_masuk, status, id_user_masuk, created_at, updated_at)
                                  VALUES (?, ?, ?, ?, ?, 'masuk', ?, NOW(), NOW())";
                    $stmt = mysqli_prepare($conn, $insertSQL);
                    mysqli_stmt_bind_param($stmt, 'siissi', $platNomor, $vehicle['id'], $areaId, $vehicle['jenis_kendaraan'], $waktuMasuk, $userId);

                    if (mysqli_stmt_execute($stmt)) {
                        // Increment area slot
                        $incrementSQL = "UPDATE tb_area_parkir SET slot_terisi = slot_terisi + 1 WHERE id = ?";
                        $stmtIncrement = mysqli_prepare($conn, $incrementSQL);
                        mysqli_stmt_bind_param($stmtIncrement, 'i', $areaId);
                        mysqli_stmt_execute($stmtIncrement);
                        mysqli_stmt_close($stmtIncrement);

                        // Get area name
                        $areaNameSQL = "SELECT nama_area FROM tb_area_parkir WHERE id = ? LIMIT 1";
                        $stmtAreaName = mysqli_prepare($conn, $areaNameSQL);
                        mysqli_stmt_bind_param($stmtAreaName, 'i', $areaId);
                        mysqli_stmt_execute($stmtAreaName);
                        $areaNameResult = mysqli_stmt_get_result($stmtAreaName);
                        $areaName = mysqli_fetch_assoc($areaNameResult);
                        mysqli_stmt_close($stmtAreaName);

                        log_activity($userId, 'CHECKIN', 'Plat: ' . $platNomor);

                        $transactionResult = [
                            'type' => 'checkin',
                            'plat_nomor' => $platNomor,
                            'jenis' => $vehicle['jenis_kendaraan'],
                            'area' => $areaName['nama_area'] ?? 'Unknown',
                            'waktu_masuk' => $waktuMasuk
                        ];
                        $successMessage = 'Checkin berhasil!';
                    }
                    mysqli_stmt_close($stmt);
                }
            }
        }
    }

    if ($transactionResult) {
        $_POST['plat_nomor'] = '';
    }
}

require __DIR__ . '/../partials/header.php';
?>

<section class="section">
    <div class="row">
        <!-- Input Form (Left) -->
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0"><i class="bi bi-qr-code me-2"></i> Scan / Input Plat</h5>
                </div>
                <div class="card-body">
                    <form method="POST" action="">
                        <div class="mb-3">
                            <label for="plat_nomor" class="form-label">Plat Nomor</label>
                            <input type="text" class="form-control form-control-lg" id="plat_nomor" name="plat_nomor"
                                placeholder="Scan atau ketik plat nomor..."
                                value="<?= e($_POST['plat_nomor'] ?? ''); ?>" autofocus
                                style="text-transform: uppercase; font-size: 1.2em; font-weight: bold;">
                        </div>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="bi bi-arrow-repeat me-2"></i> Proses
                            </button>
                        </div>
                    </form>

                    <?php if ($successMessage): ?>
                        <div class="alert alert-success alert-dismissible fade show mt-3" role="alert">
                            <i class="bi bi-check-circle me-2"></i> <?= e($successMessage); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if ($errorMessage): ?>
                        <div class="alert alert-danger alert-dismissible fade show mt-3" role="alert">
                            <i class="bi bi-exclamation-triangle me-2"></i> <?= $errorMessage; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <!-- Result -->
                    <?php if ($transactionResult): ?>
                        <div class="alert alert-info mt-4">
                            <h6 class="alert-heading">
                                <?php if ($transactionResult['type'] === 'checkin'): ?>
                                    <i class="bi bi-box-arrow-in-right text-success"></i> CHECKIN BERHASIL
                                <?php else: ?>
                                    <i class="bi bi-box-arrow-right text-warning"></i> CHECKOUT BERHASIL
                                <?php endif; ?>
                            </h6>

                            <hr>

                            <table class="table table-sm table-borderless mb-0">
                                <tr>
                                    <td width="50%"><strong>Plat:</strong></td>
                                    <td><span
                                            class="badge bg-info text-dark"><?= e($transactionResult['plat_nomor']); ?></span>
                                    </td>
                                </tr>
                                <tr>
                                    <td><strong>Jenis:</strong></td>
                                    <td><?= e($transactionResult['jenis']); ?></td>
                                </tr>
                                <?php if ($transactionResult['type'] === 'checkin'): ?>
                                    <tr>
                                        <td><strong>Area:</strong></td>
                                        <td><?= e($transactionResult['area']); ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Waktu Masuk:</strong></td>
                                        <td><?= date('d/m/Y H:i:s', strtotime($transactionResult['waktu_masuk'])); ?></td>
                                    </tr>
                                <?php else: ?>
                                    <tr>
                                        <td><strong>Waktu Masuk:</strong></td>
                                        <td><?= date('d/m/Y H:i:s', strtotime($transactionResult['waktu_masuk'])); ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Waktu Keluar:</strong></td>
                                        <td><?= date('d/m/Y H:i:s', strtotime($transactionResult['waktu_keluar'])); ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Durasi:</strong></td>
                                        <td><?= floor($transactionResult['durasi_menit'] / 60); ?> jam
                                            <?= $transactionResult['durasi_menit'] % 60; ?> menit</td>
                                    </tr>
                                    <tr class="table-success">
                                        <td><strong>Tarif Dasar:</strong></td>
                                        <td><strong>Rp
                                                <?= number_format($transactionResult['tarif_dasar'], 0, ',', '.'); ?></strong>
                                        </td>
                                    </tr>
                                    <?php if ($transactionResult['biaya_tambahan'] > 0): ?>
                                        <tr>
                                            <td><strong>Biaya Tambahan:</strong></td>
                                            <td>Rp <?= number_format($transactionResult['biaya_tambahan'], 0, ',', '.'); ?></td>
                                        </tr>
                                    <?php endif; ?>
                                    <tr class="table-warning" style="font-size: 1.1em;">
                                        <td><strong>Total Biaya:</strong></td>
                                        <td><strong>Rp
                                                <?= number_format($transactionResult['biaya_total'], 0, ',', '.'); ?></strong>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Area Status (Right) -->
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0"><i class="bi bi-layout-wtf me-2"></i> Status Area Parkir</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <?php foreach ($parkingAreas as $area): ?>
                            <?php
                            $persentase = ($area['total_slot'] > 0) ? ($area['slot_terisi'] / $area['total_slot'] * 100) : 0;
                            $statusClass = $area['slot_terisi'] >= $area['total_slot'] ? 'bg-danger' : ($persentase > 75 ? 'bg-warning' : 'bg-success');
                            ?>
                            <div class="col-12 col-sm-6">
                                <div class="card h-100">
                                    <div class="card-body">
                                        <h6 class="card-title small mb-2">
                                            <i class="bi bi-pin-map"></i> <?= e($area['nama_area']); ?>
                                        </h6>
                                        <div class="mb-2">
                                            <?php if ($area['slot_terisi'] >= $area['total_slot']): ?>
                                                <span class="badge bg-danger">PENUH</span>
                                            <?php else: ?>
                                                <span
                                                    class="badge bg-success"><?= $area['total_slot'] - $area['slot_terisi']; ?>
                                                    TERSEDIA</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="progress mb-2" style="height: 20px;">
                                            <div class="progress-bar <?= $statusClass; ?>" role="progressbar"
                                                style="width: <?= min(100, $persentase); ?>%">
                                                <?= floor($persentase); ?>%
                                            </div>
                                        </div>
                                        <small class="text-muted">
                                            <strong><?= $area['slot_terisi']; ?> / <?= $area['total_slot']; ?></strong> slot
                                        </small>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Riwayat Transaksi Hari Ini -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0"><i class="bi bi-clock-history me-2"></i> Riwayat Transaksi Hari Ini</h5>
                </div>
                <div class="card-body">
                    <?php if (count($todayTransactions) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover table-sm">
                                <thead class="table-light">
                                    <tr>
                                        <th>Plat</th>
                                        <th>Jenis</th>
                                        <th>Area</th>
                                        <th>Waktu Masuk</th>
                                        <th>Waktu Keluar</th>
                                        <th>Status</th>
                                        <th>Biaya</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($todayTransactions as $trans): ?>
                                        <tr>
                                            <td>
                                                <span class="badge bg-info text-dark">
                                                    <?= e($trans['plat_nomor']); ?>
                                                </span>
                                            </td>
                                            <td><?= e($trans['jenis_kendaraan']); ?></td>
                                            <td><small><?= e($trans['nama_area'] ?? '-'); ?></small></td>
                                            <td><small><?= date('H:i:s', strtotime($trans['waktu_masuk'])); ?></small></td>
                                            <td>
                                                <?php if ($trans['waktu_keluar']): ?>
                                                    <small><?= date('H:i:s', strtotime($trans['waktu_keluar'])); ?></small>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($trans['status'] === 'masuk'): ?>
                                                    <span class="badge bg-success">MASUK</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">KELUAR</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($trans['biaya_total']): ?>
                                                    <strong>Rp <?= number_format($trans['biaya_total'], 0, ',', '.'); ?></strong>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info mb-0">
                            <i class="bi bi-info-circle me-2"></i> Belum ada transaksi hari ini
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
    // Auto-focus input dan uppercase
    const platInput = document.getElementById('plat_nomor');
    platInput.addEventListener('input', function () {
        this.value = this.value.toUpperCase();
    });
    platInput.focus();
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>