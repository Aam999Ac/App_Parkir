<?php
require_once __DIR__ . '/../bootstrap.php';

require_login();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    redirect('master/kendaraan.php');
}

$conn = db_connect();

// Get kendaraan data
$sql = "SELECT k.id, k.plat_nomor, k.jenis_kendaraan, k.warna, k.id_owner, k.pemilik, k.created_at, k.updated_at 
        FROM tb_kendaraan k 
        WHERE k.id = ? LIMIT 1";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$kendaraan = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$kendaraan) {
    set_flash('error', 'Kendaraan tidak ditemukan.');
    redirect('master/kendaraan.php');
}

// Get owner list
$ownerUsers = [];
$sql = "SELECT id, nama_lengkap, email FROM tb_user WHERE role = 'Owner' ORDER BY nama_lengkap ASC";
$result = mysqli_query($conn, $sql);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $ownerUsers[] = $row;
    }
}

$successMessage = '';
$errorMessage = '';

if (is_post()) {
    if (!verify_csrf_token($_POST['_csrf'] ?? null)) {
        $errorMessage = 'Token keamanan tidak valid.';
    } else {
        $jenisKendaraan = trim($_POST['jenis_kendaraan'] ?? '');
        $warna = trim($_POST['warna'] ?? '');
        $idOwner = (int) ($_POST['id_owner'] ?? 0);
        $pemilik = trim($_POST['pemilik'] ?? '');

        // Validasi
        if ($jenisKendaraan === '' || $warna === '') {
            $errorMessage = 'Jenis kendaraan dan warna wajib diisi.';
        } elseif (!in_array($jenisKendaraan, ['Motor', 'Mobil', 'Truk', 'Bus'])) {
            $errorMessage = 'Jenis kendaraan tidak valid.';
        } else {
            // Update kendaraan
            $sql = "UPDATE tb_kendaraan SET jenis_kendaraan = ?, warna = ?, id_owner = ?, pemilik = ?, updated_at = NOW() 
                    WHERE id = ?";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'ssssi', $jenisKendaraan, $warna, $idOwner, $pemilik, $id);

            if (mysqli_stmt_execute($stmt)) {
                $successMessage = 'Kendaraan berhasil diperbarui!';
                log_activity($_SESSION['user']['id'], 'EDIT_KENDARAAN', 'Plat: ' . $kendaraan['plat_nomor']);

                // Refresh data
                $kendaraan['jenis_kendaraan'] = $jenisKendaraan;
                $kendaraan['warna'] = $warna;
                $kendaraan['id_owner'] = $idOwner;
                $kendaraan['pemilik'] = $pemilik;
            } else {
                $errorMessage = 'Terjadi kesalahan saat menyimpan data.';
            }
            mysqli_stmt_close($stmt);
        }
    }
}

$pageTitle = 'Edit Kendaraan';
require __DIR__ . '/../partials/header.php';
?>

<div class="pagetitle">
    <h1>Edit Kendaraan</h1>
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= e(base_url('dashboard.php')); ?>">Dashboard</a></li>
            <li class="breadcrumb-item"><a href="<?= e(base_url('master/kendaraan.php')); ?>">Kendaraan</a></li>
            <li class="breadcrumb-item active">Edit</li>
        </ol>
    </nav>
</div>

<section class="section">
    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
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

                    <form method="POST" action="">
                        <?= csrf_field(); ?>

                        <!-- Plat Nomor (Readonly) -->
                        <div class="mb-3">
                            <label for="plat_nomor" class="form-label">Plat Nomor</label>
                            <input type="text" class="form-control" id="plat_nomor"
                                value="<?= e($kendaraan['plat_nomor']); ?>" readonly>
                            <small class="text-muted">Field ini tidak dapat diubah</small>
                        </div>

                        <!-- Jenis Kendaraan -->
                        <div class="mb-3">
                            <label for="jenis_kendaraan" class="form-label">Jenis Kendaraan <span
                                    class="text-danger">*</span></label>
                            <select name="jenis_kendaraan" id="jenis_kendaraan" class="form-select" required>
                                <option value="Motor" <?= $kendaraan['jenis_kendaraan'] === 'Motor' ? 'selected' : ''; ?>>
                                    Motor</option>
                                <option value="Mobil" <?= $kendaraan['jenis_kendaraan'] === 'Mobil' ? 'selected' : ''; ?>>
                                    Mobil</option>
                                <option value="Truk" <?= $kendaraan['jenis_kendaraan'] === 'Truk' ? 'selected' : ''; ?>>
                                    Truk</option>
                                <option value="Bus" <?= $kendaraan['jenis_kendaraan'] === 'Bus' ? 'selected' : ''; ?>>Bus
                                </option>
                            </select>
                        </div>

                        <!-- Warna -->
                        <div class="mb-3">
                            <label for="warna" class="form-label">Warna <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="warna" name="warna"
                                value="<?= e($kendaraan['warna']); ?>" required>
                        </div>

                        <!-- Owner (User) -->
                        <div class="mb-3">
                            <label for="id_owner" class="form-label">Owner (User)</label>
                            <select name="id_owner" id="id_owner" class="form-select">
                                <option value="">-- Pilih Owner --</option>
                                <?php foreach ($ownerUsers as $user): ?>
                                    <option value="<?= $user['id']; ?>" data-nama="<?= e($user['nama_lengkap']); ?>"
                                        <?= $kendaraan['id_owner'] == $user['id'] ? 'selected' : ''; ?>>
                                        <?= e($user['nama_lengkap']); ?> (<?= e($user['email']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Pemilik (Auto-filled) -->
                        <div class="mb-3">
                            <label for="pemilik" class="form-label">Nama Pemilik</label>
                            <input type="text" class="form-control" id="pemilik" name="pemilik"
                                value="<?= e($kendaraan['pemilik']); ?>" readonly
                                placeholder="Otomatis terisi dari Owner yang dipilih">
                        </div>

                        <!-- Timestamps (Info) -->
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Dibuat</label>
                                <input type="text" class="form-control"
                                    value="<?= date('d/m/Y H:i:s', strtotime($kendaraan['created_at'])); ?>" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Diperbarui</label>
                                <input type="text" class="form-control"
                                    value="<?= date('d/m/Y H:i:s', strtotime($kendaraan['updated_at'])); ?>" readonly>
                            </div>
                        </div>

                        <!-- Buttons -->
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-save me-2"></i> Simpan Perubahan
                            </button>
                            <a href="<?= e(base_url('master/kendaraan.php')); ?>" class="btn btn-secondary">
                                <i class="bi bi-arrow-left me-2"></i> Kembali
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Info Card -->
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header bg-light">
                    <h6 class="card-title mb-0"><i class="bi bi-info-circle me-2"></i> Informasi</h6>
                </div>
                <div class="card-body small">
                    <p><strong>Plat Nomor:</strong><br>
                        <span class="badge bg-info text-dark"><?= e($kendaraan['plat_nomor']); ?></span>
                    </p>

                    <hr>

                    <p class="mb-0"><strong>Status:</strong><br>
                        <span class="badge bg-success">Aktif</span>
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>
</main>

<script src="<?= e(asset_url('vendor/bootstrap/js/bootstrap.bundle.min.js')); ?>"></script>
<script>
    // Auto-fill Pemilik saat owner berubah
    document.getElementById('id_owner').addEventListener('change', function () {
        const selectedOption = this.options[this.selectedIndex];
        const namaPemilik = selectedOption.getAttribute('data-nama');
        document.getElementById('pemilik').value = namaPemilik || '';
    });
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>