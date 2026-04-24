<?php
require_once __DIR__ . '/../bootstrap.php';
require_roles(['Admin', 'Petugas']);

$conn = db_connect();
$user = current_user();
$pageTitle = 'Transaksi Otomatis';

$result = null;
$alertType = '';
$alertMessage = '';
$warningMessage = ''; // For overstay & other warnings

// Get dynamic column names for different schemas
$areaColumnId = area_pk_column();
$transactionColumnId = transaksi_pk_column();

/**
 * IMPLEMENTATION: Computational Thinking Improvements
 * ===================================================================
 * - Edge Case Handling: Duplicate check-in, overstay detection
 * - Algorithm Design: Balanced load area assignment
 * - Error Handling: Proper logging & user-friendly messages
 * - Performance: Caching tarif data
 */

if (is_post()) {
    try {
        // ✅ Edge Case 1: CSRF Token Validation
        if (!verify_csrf_token($_POST['_csrf'] ?? null)) {
            throw new Exception('Token keamanan tidak valid.', 403);
        }

        $platNomor = strtoupper(trim($_POST['plat_nomor'] ?? ''));

        // ✅ Edge Case 2: Empty Input Validation
        if (empty($platNomor) || !is_valid_nomor_polisi($platNomor)) {
            throw new Exception('Plat nomor tidak valid atau kosong.', 400);
        }

        // ✅ Vehicle Existence Check
        $vehicleSQL = "SELECT id, jenis_kendaraan FROM tb_kendaraan WHERE plat_nomor = ?";
        $stmt = mysqli_prepare($conn, $vehicleSQL);
        if (!$stmt) {
            throw new Exception('Database error: ' . mysqli_error($conn), 500);
        }
        mysqli_stmt_bind_param($stmt, 's', $platNomor);
        mysqli_stmt_execute($stmt);
        $vehicleResult = mysqli_stmt_get_result($stmt);
        $vehicle = mysqli_fetch_assoc($vehicleResult);
        mysqli_stmt_close($stmt);

        if (!$vehicle) {
            $alertType = 'danger';
            $alertMessage = 'Plat nomor "' . e($platNomor) . '" tidak terdaftar. <a href="' . base_url('master/kendaraan_tambah.php') . '" class="alert-link">Daftar kendaraan baru</a>';
            log_message('WARNING', 'Unregistered vehicle plat attempt', ['plat' => $platNomor, 'user_id' => $user['id']]);
        } else {
            // ✅ Check for active transaction
            $activeSQL = "SELECT " . $transactionColumnId . ", waktu_masuk, id_area FROM tb_transaksi 
                          WHERE plat_nomor = ? AND status = 'masuk' LIMIT 1";
            $stmt = mysqli_prepare($conn, $activeSQL);
            mysqli_stmt_bind_param($stmt, 's', $platNomor);
            mysqli_stmt_execute($stmt);
            $activeResult = mysqli_stmt_get_result($stmt);
            $activeTransaction = mysqli_fetch_assoc($activeResult);
            mysqli_stmt_close($stmt);

            if ($activeTransaction) {
                // ========================================
                // CHECKOUT PROCESS (dengan edge cases)
                // ========================================
                $now = date('Y-m-d H:i:s');

                // ✅ Edge Case 3: Overstay Detection
                if (is_overstay($platNomor, 24)) {
                    $parking = get_active_parking($platNomor);
                    $hours = $parking['durasi_menit'] / 60;
                    $warningMessage = "⚠️ Peringatan: Kendaraan ini sudah parkir {$hours} jam!";
                    log_message('WARNING', 'Overstay detected', ['plat' => $platNomor, 'hours' => $hours]);
                }

                // ✅ Performance: Use cached tarif
                $tarif = cache_get_tarif($vehicle['jenis_kendaraan']);
                if (!$tarif) {
                    throw new Exception('Tarif untuk ' . e($vehicle['jenis_kendaraan']) . ' belum dikonfigurasi.', 422);
                }

                $costCalc = calculate_parking_cost($activeTransaction['waktu_masuk'], $now, $tarif);

                // ✅ Update transaction
                $updateSQL = "UPDATE tb_transaksi 
                             SET waktu_keluar = ?, durasi_menit = ?, tarif_dasar = ?, 
                                 biaya_total = ?, status = 'keluar', id_user_keluar = ?
                             WHERE " . $transactionColumnId . " = ?";
                $stmt = mysqli_prepare($conn, $updateSQL);
                if (!$stmt) {
                    throw new Exception('Database error: ' . mysqli_error($conn), 500);
                }

                $transactionId = $activeTransaction[$transactionColumnId];
                $userId = $user['id'];
                mysqli_stmt_bind_param(
                    $stmt,
                    'sidiii',
                    $now,
                    $costCalc['durasi_menit'],
                    $costCalc['tarif_dasar'],
                    $costCalc['total_bayar'],
                    $userId,
                    $transactionId
                );

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception('Gagal update transaksi: ' . mysqli_error($conn), 500);
                }
                mysqli_stmt_close($stmt);

                // ✅ Decrement area slot
                $decrementSQL = "UPDATE tb_area_parkir SET slot_terisi = slot_terisi - 1 
                                WHERE " . $areaColumnId . " = ? AND slot_terisi > 0";
                $stmt = mysqli_prepare($conn, $decrementSQL);
                $areaId = $activeTransaction['id_area'];
                mysqli_stmt_bind_param($stmt, 'i', $areaId);
                if (!mysqli_stmt_execute($stmt)) {
                    log_message('ERROR', 'Failed to decrement area slot', ['area_id' => $areaId]);
                }
                mysqli_stmt_close($stmt);

                // Invalidate area cache after update
                cache_invalidate('area');

                // ✅ Log activity
                log_activity($user['id'], 'CHECKOUT', 'Plat: ' . $platNomor . ' | Biaya: Rp' . $costCalc['total_bayar']);

                $alertType = 'success';
                $alertMessage = 'Checkout berhasil! Total biaya: Rp ' . number_format($costCalc['total_bayar'], 0, ',', '.');
                $result = [
                    'action' => 'checkout',
                    'plat_nomor' => $platNomor,
                    'jenis_kendaraan' => $vehicle['jenis_kendaraan'],
                    'waktu_masuk' => $activeTransaction['waktu_masuk'],
                    'waktu_keluar' => $now,
                    'durasi_menit' => $costCalc['durasi_menit'],
                    'tarif_dasar' => $costCalc['tarif_dasar'],
                    'biaya_tambahan' => $costCalc['denda'],
                    'total_bayar' => $costCalc['total_bayar']
                ];
            } else {
                // ========================================
                // CHECKIN PROCESS (dengan optimasi)
                // ========================================

                // ✅ Edge Case 4: Duplicate Check-in Prevention
                if (has_active_checkin($platNomor)) {
                    throw new Exception('DUPLIKAT: Kendaraan ini sudah check-in. Lakukan checkout terlebih dahulu!', 422);
                }

                // ✅ Algorithm: Use BALANCED LOAD area assignment
                $area = assign_area($vehicle['jenis_kendaraan'], 'balanced');

                if (!$area) {
                    throw new Exception('Tidak ada area parkir yang tersedia untuk ' . e($vehicle['jenis_kendaraan']), 422);
                }

                $now = date('Y-m-d H:i:s');

                // ✅ Insert new transaction
                $insertSQL = "INSERT INTO tb_transaksi 
                             (plat_nomor, id_kendaraan, id_area, jenis_kendaraan, 
                              waktu_masuk, status, id_user_masuk, created_at)
                             VALUES (?, ?, ?, ?, ?, 'masuk', ?, NOW())";
                $stmt = mysqli_prepare($conn, $insertSQL);
                if (!$stmt) {
                    throw new Exception('Database error: ' . mysqli_error($conn), 500);
                }

                $vehicleId = $vehicle['id'];
                $areaId = $area['id'];
                $userId = $user['id'];
                mysqli_stmt_bind_param(
                    $stmt,
                    'siissi',
                    $platNomor,
                    $vehicleId,
                    $areaId,
                    $vehicle['jenis_kendaraan'],
                    $now,
                    $userId
                );

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception('Gagal insert transaksi: ' . mysqli_error($conn), 500);
                }
                mysqli_stmt_close($stmt);

                // ✅ Increment area slot
                $incrementSQL = "UPDATE tb_area_parkir SET slot_terisi = slot_terisi + 1 
                                WHERE " . $areaColumnId . " = ?";
                $stmt = mysqli_prepare($conn, $incrementSQL);
                $areaId = $area['id'];
                mysqli_stmt_bind_param($stmt, 'i', $areaId);
                if (!mysqli_stmt_execute($stmt)) {
                    log_message('ERROR', 'Failed to increment area slot', ['area_id' => $areaId]);
                }
                mysqli_stmt_close($stmt);

                // Invalidate area cache after update
                cache_invalidate('area');

                // ✅ Log activity
                log_activity($user['id'], 'CHECKIN', 'Plat: ' . $platNomor . ' | Area: ' . $area['nama_area']);

                $alertType = 'success';
                $alertMessage = 'Check-in berhasil! Area: <strong>' . e($area['nama_area']) . '</strong> | Slot kosong: ' . $area['slot_kosong'];
                $result = [
                    'action' => 'checkin',
                    'plat_nomor' => $platNomor,
                    'jenis_kendaraan' => $vehicle['jenis_kendaraan'],
                    'area' => $area['nama_area'],
                    'slot_kosong' => $area['slot_kosong'],
                    'waktu_masuk' => $now
                ];
            }
        }
    } catch (Exception $e) {
        log_exception($e, (string) $user['id']);

        // Determine alert type from HTTP code
        $code = (int) $e->getCode();
        $alertType = match (true) {
            $code >= 500 => 'danger',
            $code >= 400 => 'warning',
            default => 'info',
        };

        $alertMessage = $e->getMessage();
    }
}

// ✅ Performance: Use cached area status
$areaStatus = cache_get_area_status();
if (empty($areaStatus)) {
    // Fallback jika cache belum ada
    $areaSQL = "SELECT " . $areaColumnId . ", nama_area, jenis_kendaraan, total_slot, slot_terisi,
                (total_slot - slot_terisi) AS slot_kosong
                FROM tb_area_parkir ORDER BY nama_area ASC";
    $areasResult = mysqli_query($conn, $areaSQL);
    $areaStatus = mysqli_fetch_all($areasResult, MYSQLI_ASSOC);
}

// Get today's transactions
$todaySQL = "SELECT t.id, t.plat_nomor, t.jenis_kendaraan, a.nama_area, t.waktu_masuk, t.waktu_keluar, 
                    t.status, t.biaya_total, TIMESTAMPDIFF(MINUTE, t.waktu_masuk, COALESCE(t.waktu_keluar, NOW())) AS durasi
             FROM tb_transaksi t
             LEFT JOIN tb_area_parkir a ON t.id_area = a." . $areaColumnId . "
             WHERE DATE(t.waktu_masuk) = CURDATE()
             ORDER BY t.waktu_masuk DESC LIMIT 20";
$todayResult = mysqli_query($conn, $todaySQL);
if (!$todayResult) {
    log_message('ERROR', 'Failed to fetch today transactions: ' . mysqli_error($conn));
    $todayTransactions = [];
} else {
    $todayTransactions = mysqli_fetch_all($todayResult, MYSQLI_ASSOC);
}

require __DIR__ . '/../partials/header.php';
?>

<div class="container-fluid">
    <div class="row mb-4">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Input Plat Nomor</h5>

                    <?php if ($alertMessage): ?>
                        <div class="alert alert-<?= e($alertType); ?> alert-dismissible fade show" role="alert">
                            <?= $alertMessage; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if ($warningMessage): ?>
                        <div class="alert alert-warning alert-dismissible fade show" role="alert">
                            <?= $warningMessage; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST" class="row g-3">
                        <?= csrf_field(); ?>

                        <div class="col-12">
                            <label class="form-label">Plat Nomor Kendaraan</label>
                            <input type="text" class="form-control form-control-lg" name="plat_nomor" id="platInput"
                                placeholder="Masukkan plat nomor..." style="font-size: 1.2em; font-weight: bold;">
                        </div>

                        <div class="col-12">
                            <button type="submit" class="btn btn-primary btn-lg w-100">Proses</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Area Status -->
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Status Area</h5>
                    <?php foreach ($areaStatus as $area): ?>
                        <?php
                        $persentase = ($area['total_slot'] > 0) ? ($area['slot_terisi'] / $area['total_slot'] * 100) : 0;
                        $isFull = $area['slot_terisi'] >= $area['total_slot'];
                        $congestionLevel = get_area_congestion_level($area['id']);
                        $bgColor = match ($congestionLevel) {
                            1, 2 => 'success',
                            3 => 'info',
                            4 => 'warning',
                            5 => 'danger',
                            default => 'secondary'
                        };
                        ?>

                        <div class="mb-3">
                            <div class="d-flex justify-content-between mb-1">
                                <small class="fw-bold"><?= e($area['nama_area']); ?></small>
                                <small class="<?= $isFull ? 'text-danger fw-bold' : ''; ?>">
                                    <?php if ($isFull): ?>
                                        <span class="badge bg-danger">PENUH</span>
                                    <?php else: ?>
                                        <span><?= ($area['slot_kosong'] ?? 0); ?> tersedia</span>
                                    <?php endif; ?>
                                </small>
                            </div>
                            <div class="progress" style="height: 12px;">
                                <div class="progress-bar bg-<?= $bgColor; ?>" style="width: <?= min(100, $persentase); ?>%">
                                </div>
                            </div>
                            <small class="text-muted"><?= $area['slot_terisi']; ?>/<?= $area['total_slot']; ?> |
                                <?= round($persentase, 0); ?>%</small>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Result Display -->
    <?php if ($result): ?>
        <div class="row mb-4">
            <div class="col-12">
                <div class="card border-success">
                    <div class="card-body">
                        <h5 class="card-title">
                            <?= $result['action'] === 'checkin' ? 'Hasil Check-In' : 'Hasil Check-Out'; ?>
                        </h5>

                        <div class="row">
                            <div class="col-md-6">
                                <p><strong>Plat Nomor:</strong> <span
                                        class="badge bg-info text-dark"><?= e($result['plat_nomor']); ?></span></p>
                                <p><strong>Jenis Kendaraan:</strong> <?= e($result['jenis_kendaraan']); ?></p>
                                <p><strong>Waktu Masuk:</strong>
                                    <?= date('d/m/Y H:i:s', strtotime($result['waktu_masuk'])); ?></p>
                            </div>

                            <div class="col-md-6">
                                <?php if ($result['action'] === 'checkin'): ?>
                                    <p><strong>Area Parkir:</strong> <?= e($result['area']); ?></p>
                                <?php else: ?>
                                    <p><strong>Waktu Keluar:</strong>
                                        <?= date('d/m/Y H:i:s', strtotime($result['waktu_keluar'])); ?></p>
                                    <p><strong>Durasi:</strong> <?= $result['durasi_menit']; ?> menit</p>
                                    <p><strong>Tarif Dasar:</strong> Rp
                                        <?= number_format($result['tarif_dasar'], 0, ',', '.'); ?>
                                    </p>
                                    <p><strong>Biaya Tambahan:</strong> Rp
                                        <?= number_format($result['biaya_tambahan'], 0, ',', '.'); ?>
                                    </p>
                                    <p><strong style="font-size: 1.1em;">Total Biaya: Rp
                                            <?= number_format($result['total_bayar'], 0, ',', '.'); ?></strong></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Today's Transactions History -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Riwayat Transaksi Hari Ini</h5>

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
                                <?php if (count($todayTransactions) > 0): ?>
                                    <?php foreach ($todayTransactions as $trans): ?>
                                        <tr>
                                            <td><span class="badge bg-info text-dark"><?= e($trans['plat_nomor']); ?></span>
                                            </td>
                                            <td><?= e($trans['jenis_kendaraan']); ?></td>
                                            <td><?= e($trans['nama_area'] ?? '-'); ?></td>
                                            <td><small><?= date('H:i', strtotime($trans['waktu_masuk'])); ?></small></td>
                                            <td>
                                                <?php if ($trans['waktu_keluar']): ?>
                                                    <small><?= date('H:i', strtotime($trans['waktu_keluar'])); ?></small>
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
                                                    Rp <?= number_format($trans['biaya_total'], 0, ',', '.'); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-3">Belum ada transaksi hari ini
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    const platInput = document.getElementById('platInput');
    platInput?.focus();
    platInput?.addEventListener('input', function () {
        this.value = this.value.toUpperCase();
    });
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>