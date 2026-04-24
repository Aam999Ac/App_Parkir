<?php
require_once __DIR__ . '/../bootstrap.php';

require_login();

// Ambil data user untuk owner dropdown
$ownerUsers = [];
$conn = db_connect();
$pageTitle = 'Tambah Kendaraan';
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
        $platNomor = strtoupper(trim($_POST['plat_nomor'] ?? ''));
        $jenisKendaraan = trim($_POST['jenis_kendaraan'] ?? '');
        $warna = trim($_POST['warna'] ?? '');
        $idOwner = (int) ($_POST['id_owner'] ?? 0);
        $pemilik = trim($_POST['pemilik'] ?? '');

        // Validasi
        if ($platNomor === '' || $jenisKendaraan === '' || $warna === '') {
            $errorMessage = 'Plat nomor, jenis kendaraan, dan warna wajib diisi.';
        } elseif (!in_array($jenisKendaraan, ['Motor', 'Mobil', 'Truk', 'Bus'])) {
            $errorMessage = 'Jenis kendaraan tidak valid.';
        } else {
            // Cek plat nomor sudah ada atau belum
            $sql = "SELECT id FROM tb_kendaraan WHERE plat_nomor = ? LIMIT 1";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 's', $platNomor);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);

            if (mysqli_fetch_assoc($result)) {
                $errorMessage = 'Plat nomor ' . e($platNomor) . ' sudah terdaftar.';
            } else {
                // Insert kendaraan baru
                $sql = "INSERT INTO tb_kendaraan (plat_nomor, jenis_kendaraan, warna, id_owner, pemilik) 
                        VALUES (?, ?, ?, ?, ?)";
                $stmt = mysqli_prepare($conn, $sql);
                mysqli_stmt_bind_param($stmt, 'ssssi', $platNomor, $jenisKendaraan, $warna, $idOwner, $pemilik);

                if (mysqli_stmt_execute($stmt)) {
                    $successMessage = 'Kendaraan ' . e($platNomor) . ' berhasil ditambahkan!';
                    log_activity($_SESSION['user']['id'], 'TAMBAH_KENDARAAN', 'Kendaraan: ' . $platNomor);

                    // Clear form
                    $_POST = [];
                } else {
                    $errorMessage = 'Terjadi kesalahan saat menyimpan data.';
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

require __DIR__ . '/../partials/header.php';
?>

<div class="pagetitle">
    <!--  -->
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= e(base_url('dashboard.php')); ?>">Dashboard</a></li>
            <li class="breadcrumb-item"><a href="<?= e(base_url('master/kendaraan.php')); ?>">Data Kendaraan</a></li>
            <li class="breadcrumb-item active">Tambah</li>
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

                        <!-- Plat Nomor dengan Real-time Validation -->
                        <div class="mb-3">
                            <label for="plat_nomor" class="form-label">Plat Nomor <span
                                    class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="plat_nomor" name="plat_nomor"
                                    placeholder="Contoh: AB1234CD" value="<?= e($_POST['plat_nomor'] ?? ''); ?>"
                                    required style="text-transform: uppercase;">
                                <span class="input-group-text" id="plate-status">
                                    <i class="bi bi-hourglass-split"></i>
                                </span>
                            </div>
                            <small id="plate-message" class="form-text"></small>
                        </div>

                        <!-- Jenis Kendaraan -->
                        <div class="mb-3">
                            <label for="jenis_kendaraan" class="form-label">Jenis Kendaraan <span
                                    class="text-danger">*</span></label>
                            <select name="jenis_kendaraan" id="jenis_kendaraan" class="form-select" required>
                                <option value="" selected disabled>-- Pilih Jenis --</option>
                                <option value="Motor" <?= ($_POST['jenis_kendaraan'] ?? '') === 'Motor' ? 'selected' : ''; ?>>Motor</option>
                                <option value="Mobil" <?= ($_POST['jenis_kendaraan'] ?? '') === 'Mobil' ? 'selected' : ''; ?>>Mobil</option>
                                <option value="Truk" <?= ($_POST['jenis_kendaraan'] ?? '') === 'Truk' ? 'selected' : ''; ?>>Truk</option>
                                <option value="Bus" <?= ($_POST['jenis_kendaraan'] ?? '') === 'Bus' ? 'selected' : ''; ?>>
                                    Bus</option>
                            </select>
                        </div>

                        <!-- Warna -->
                        <div class="mb-3">
                            <label for="warna" class="form-label">Warna <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="warna" name="warna"
                                placeholder="Contoh: Hitam, Merah, Putih" value="<?= e($_POST['warna'] ?? ''); ?>"
                                required>
                        </div>

                        <!-- Owner (User) -->
                        <div class="mb-3">
                            <label for="id_owner" class="form-label">Owner (User) <span
                                    class="text-danger">*</span></label>
                            <select name="id_owner" id="id_owner" class="form-select" required>
                                <option value="" selected disabled>-- Pilih Owner --</option>
                                <?php foreach ($ownerUsers as $user): ?>
                                    <option value="<?= $user['id']; ?>" data-nama="<?= e($user['nama_lengkap']); ?>">
                                        <?= e($user['nama_lengkap']); ?> (<?= e($user['email']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Pemilik (Auto-filled) -->
                        <div class="mb-3">
                            <label for="pemilik" class="form-label">Nama Pemilik</label>
                            <input type="text" class="form-control" id="pemilik" name="pemilik"
                                value="<?= e($_POST['pemilik'] ?? ''); ?>" readonly
                                placeholder="Otomatis terisi dari Owner yang dipilih">
                        </div>

                        <!-- Buttons -->
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-save me-2"></i> Simpan
                            </button>
                            <a href="<?= e(base_url('master/kendaraan.php')); ?>" class="btn btn-secondary">
                                <i class="bi bi-arrow-left me-2"></i> Kembali
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Tips -->
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header bg-light">
                    <h6 class="card-title mb-0"><i class="bi bi-lightbulb me-2"></i> Tips</h6>
                </div>
                <div class="card-body small">
                    <ul class="mb-0">
                        <li>Plat nomor akan dicek secara real-time untuk memastikan tidak ada duplikat</li>
                        <li>Format plat: AB1234CD atau AB-1234-CD (case-insensitive)</li>
                        <li>Jenis kendaraan menentukan tarif parkir</li>
                        <li>Nama pemilik otomatis terisi dari Owner yang Anda pilih</li>
                        <li>Semua field bertanda <span class="text-danger">*</span> wajib diisi</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
    // Auto-fill Pemilik saat owner berubah
    document.getElementById('id_owner').addEventListener('change', function () {
        const selectedOption = this.options[this.selectedIndex];
        const namaPemilik = selectedOption.getAttribute('data-nama');
        document.getElementById('pemilik').value = namaPemilik || '';
    });

    // Real-time plat validation via AJAX
    const platInput = document.getElementById('plat_nomor');
    const platStatus = document.getElementById('plate-status');
    const platMessage = document.getElementById('plate-message');
    let checkTimeout;

    platInput.addEventListener('input', function () {
        clearTimeout(checkTimeout);
        const plat = this.value.trim().toUpperCase();

        if (plat.length < 3) {
            platStatus.innerHTML = '<i class="bi bi-hourglass-split"></i>';
            platMessage.innerHTML = '';
            return;
        }

        // Show loading
        platStatus.innerHTML = '<i class="bi bi-hourglass-split"></i>';

        checkTimeout = setTimeout(() => {
            fetch('<?= e(base_url('api/check_plat.php')); ?>?plat=' + encodeURIComponent(plat))
                .then(response => response.json())
                .then(data => {
                    if (data.available) {
                        platStatus.innerHTML = '<i class="bi bi-check-circle text-success"></i>';
                        platMessage.innerHTML = '<small class="text-success"><i class="bi bi-check me-1"></i>Plat nomor tersedia</small>';
                    } else {
                        platStatus.innerHTML = '<i class="bi bi-x-circle text-danger"></i>';
                        platMessage.innerHTML = '<small class="text-danger"><i class="bi bi-x me-1"></i>Plat nomor sudah terdaftar</small>';
                    }
                })
                .catch(error => {
                    platStatus.innerHTML = '<i class="bi bi-exclamation-circle text-warning"></i>';
                    platMessage.innerHTML = '<small class="text-warning">Error checking plat</small>';
                });
        }, 500); // Debounce 500ms
    });

    // Uppercase plat nomor otomatis
    platInput.addEventListener('input', function () {
        this.value = this.value.toUpperCase();
    });
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>



