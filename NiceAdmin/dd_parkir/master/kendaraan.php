<?php
require_once __DIR__ . '/../bootstrap.php';

require_login();

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$conn = db_connect();

// Get total records
$totalSQL = "SELECT COUNT(*) as total FROM tb_kendaraan";
$totalResult = mysqli_query($conn, $totalSQL);
$totalRow = mysqli_fetch_assoc($totalResult);
$totalRecords = (int) $totalRow['total'];
$totalPages = ceil($totalRecords / $perPage);

// Get kendaraan data
$sql = "SELECT k.id, k.plat_nomor, k.jenis_kendaraan, k.warna, u.nama_lengkap, k.pemilik, k.created_at 
        FROM tb_kendaraan k 
        LEFT JOIN tb_user u ON k.id_owner = u.id 
        ORDER BY k.created_at DESC 
        LIMIT ? OFFSET ?";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'ii', $perPage, $offset);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$kendaraanList = mysqli_fetch_all($result, MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

// Handle delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int) $_GET['delete'];

    // Get plat nomor for logging
    $platSQL = "SELECT plat_nomor FROM tb_kendaraan WHERE id = ? LIMIT 1";
    $stmt = mysqli_prepare($conn, $platSQL);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $platResult = mysqli_stmt_get_result($stmt);
    $platRow = mysqli_fetch_assoc($platResult);
    mysqli_stmt_close($stmt);

    if ($platRow) {
        $deleteSQL = "DELETE FROM tb_kendaraan WHERE id = ?";
        $stmt = mysqli_prepare($conn, $deleteSQL);
        mysqli_stmt_bind_param($stmt, 'i', $id);

        if (mysqli_stmt_execute($stmt)) {
            log_activity($_SESSION['user']['id'], 'HAPUS_KENDARAAN', 'Plat: ' . $platRow['plat_nomor']);
            set_flash('success', 'Kendaraan ' . e($platRow['plat_nomor']) . ' berhasil dihapus!');
        } else {
            set_flash('error', 'Gagal menghapus kendaraan.');
        }
        mysqli_stmt_close($stmt);
    }

    redirect('master/kendaraan.php?page=' . $page);
}

$successMessage = get_flash('success');
$errorMessage = get_flash('error');
$pageTitle = 'Data Kendaraan';

require __DIR__ . '/../partials/header.php';
?>

<div class="pagetitle d-flex justify-content-between align-items-center">
    <div>
        <!-- <h1><?= e($pageTitle); ?></h1> -->
        <nav>
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= e(base_url('dashboard.php')); ?>">Dashboard</a></li>
                <li class="breadcrumb-item active">Data Kendaraan</li>
            </ol>
        </nav>
    </div>
    <a href="<?= e(base_url('master/kendaraan_tambah.php')); ?>" class="btn btn-primary">
        <i class="bi bi-plus-circle me-2"></i> Tambah Kendaraan
    </a>
</div>

<section class="section">
    <?php if ($successMessage): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle me-2"></i> <?= e($successMessage); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle me-2"></i> <?= e($errorMessage); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body">
            <h5 class="card-title">
                <i class="bi bi-table me-2"></i> Daftar Kendaraan
                <span class="badge bg-primary ms-2"><?= $totalRecords; ?></span>
            </h5>

            <?php if (count($kendaraanList) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover table-sm">
                        <thead class="table-light">
                            <tr>
                                <th width="15%">Plat Nomor</th>
                                <th width="12%">Jenis</th>
                                <th width="12%">Warna</th>
                                <th width="20%">Owner</th>
                                <th width="15%">Pemilik</th>
                                <th width="15%">Tanggal</th>
                                <th width="11%">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($kendaraanList as $kendaraan): ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-info text-dark">
                                            <i class="bi bi-car-front me-1"></i><?= e($kendaraan['plat_nomor']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php
                                        $badgeClass = match ($kendaraan['jenis_kendaraan']) {
                                            'Motor' => 'bg-success',
                                            'Mobil' => 'bg-primary',
                                            'Truk' => 'bg-warning text-dark',
                                            'Bus' => 'bg-danger',
                                            default => 'bg-secondary'
                                        };
                                        ?>
                                        <span class="badge <?= $badgeClass; ?>">
                                            <?= e($kendaraan['jenis_kendaraan']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <small><?= e($kendaraan['warna']); ?></small>
                                    </td>
                                    <td>
                                        <small><?= e($kendaraan['nama_lengkap'] ?? '-'); ?></small>
                                    </td>
                                    <td>
                                        <small><?= e($kendaraan['pemilik'] ?? '-'); ?></small>
                                    </td>
                                    <td>
                                        <small><?= date('d/m/Y H:i', strtotime($kendaraan['created_at'])); ?></small>
                                    </td>
                                    <td>
                                        <div class="btn-group btn-group-sm" role="group">
                                            <a href="<?= e(base_url('master/kendaraan_edit.php?id=' . $kendaraan['id'])); ?>"
                                                class="btn btn-outline-warning" title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <a href="<?= e(base_url('master/kendaraan.php?delete=' . $kendaraan['id'] . '&page=' . $page)); ?>"
                                                class="btn btn-outline-danger" title="Hapus"
                                                onclick="return confirm('Yakin ingin menghapus kendaraan ini?')">
                                                <i class="bi bi-trash"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <nav aria-label="Page navigation">
                        <ul class="pagination justify-content-center mt-3">
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="<?= e(base_url('master/kendaraan.php?page=1')); ?>">
                                        <i class="bi bi-chevron-double-left"></i>
                                    </a>
                                </li>
                                <li class="page-item">
                                    <a class="page-link" href="<?= e(base_url('master/kendaraan.php?page=' . ($page - 1))); ?>">
                                        <i class="bi bi-chevron-left"></i> Sebelumnya
                                    </a>
                                </li>
                            <?php endif; ?>

                            <?php
                            $start = max(1, $page - 2);
                            $end = min($totalPages, $page + 2);
                            for ($i = $start; $i <= $end; $i++):
                                $active = $i === $page ? 'active' : '';
                                ?>
                                <li class="page-item <?= $active; ?>">
                                    <a class="page-link" href="<?= e(base_url('master/kendaraan.php?page=' . $i)); ?>">
                                        <?= $i; ?>
                                    </a>
                                </li>
                            <?php endfor; ?>

                            <?php if ($page < $totalPages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="<?= e(base_url('master/kendaraan.php?page=' . ($page + 1))); ?>">
                                        Selanjutnya <i class="bi bi-chevron-right"></i>
                                    </a>
                                </li>
                                <li class="page-item">
                                    <a class="page-link" href="<?= e(base_url('master/kendaraan.php?page=' . $totalPages)); ?>">
                                        <i class="bi bi-chevron-double-right"></i>
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>  
                <?php endif; ?>

            <?php else: ?>
                <div class="alert alert-info">
                    <i class="bi bi-info-circle me-2"></i> Belum ada data kendaraan.
                    <a href="<?= e(base_url('master/kendaraan_tambah.php')); ?>" class="alert-link">Tambah kendaraan
                        sekarang</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>
</main>

<script src="<?= e(asset_url('vendor/bootstrap/js/bootstrap.bundle.min.js')); ?>"></script>

<?php require __DIR__ . '/../partials/footer.php'; ?>