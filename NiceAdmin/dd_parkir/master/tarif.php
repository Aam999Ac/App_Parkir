<?php
require_once __DIR__ . '/../bootstrap.php';
require_roles(['Admin']);

$conn = db_connect();
$pageTitle = 'Master Tarif';
$user = current_user();
$tarifPk = tarif_pk_column();

if (isset($_GET['delete'])) {
    $deleteId = (int) $_GET['delete'];
    $delSql = "DELETE FROM tb_tarif WHERE {$tarifPk} = ?";
    $delStmt = mysqli_prepare($conn, $delSql);
    mysqli_stmt_bind_param($delStmt, 'i', $deleteId);
    mysqli_stmt_execute($delStmt);
    mysqli_stmt_close($delStmt);

    log_activity((int) $user['id'], 'DELETE_TARIF', 'Hapus tarif ID: ' . $deleteId);
    set_flash('success', 'Data tarif berhasil dihapus.');
    redirect('master/tarif.php');
}

if (is_post()) {
    if (!verify_csrf_token($_POST['_csrf'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('master/tarif.php');
    }

    $id = (int) ($_POST['id'] ?? 0);
    $jenis = trim($_POST['jenis_kendaraan'] ?? '');
    $tarifDasar = (float) ($_POST['tarif_dasar'] ?? 0);
    $durasiDasar = (int) ($_POST['durasi_dasar_jam'] ?? 0);
    $tambahan = (float) ($_POST['tarif_per_jam_tambahan'] ?? 0);

    // Allowed ENUM values for jenis_kendaraan
    $allowedJenis = ['Motor', 'Mobil', 'Truk', 'Bus'];

    if ($jenis === '' || !in_array($jenis, $allowedJenis, true) || $tarifDasar <= 0 || $durasiDasar <= 0 || $tambahan < 0) {
        set_flash('error', 'Input tarif belum valid. Pastikan semua field terisi benar.');
        redirect('master/tarif.php');
    }

    if ($id > 0) {
        if (db_has_column('tb_tarif', 'tarif_dasar')) {
            $sql = "UPDATE tb_tarif SET jenis_kendaraan = ?, tarif_dasar = ?, durasi_dasar_jam = ?, tarif_per_jam_tambahan = ? WHERE {$tarifPk} = ?";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'sdidi', $jenis, $tarifDasar, $durasiDasar, $tambahan, $id);
        } else {
            $sql = "UPDATE tb_tarif SET jenis_kendaraan = ?, tarif_per_jam = ?, updated_at = NOW() WHERE {$tarifPk} = ?";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'sdi', $jenis, $tarifDasar, $id);
        }
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        log_activity((int) $user['id'], 'UPDATE_TARIF', 'Update tarif ID: ' . $id);
        set_flash('success', 'Tarif berhasil diperbarui.');
    } else {
        if (db_has_column('tb_tarif', 'tarif_dasar')) {
            $sql = 'INSERT INTO tb_tarif (jenis_kendaraan, tarif_dasar, durasi_dasar_jam, tarif_per_jam_tambahan) VALUES (?, ?, ?, ?)';
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'sdid', $jenis, $tarifDasar, $durasiDasar, $tambahan);
        } else {
            $sql = 'INSERT INTO tb_tarif (jenis_kendaraan, tarif_per_jam, created_at, updated_at) VALUES (?, ?, NOW(), NOW())';
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'sd', $jenis, $tarifDasar);
        }
        mysqli_stmt_execute($stmt);
        $newId = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        log_activity((int) $user['id'], 'CREATE_TARIF', 'Tambah tarif ID: ' . $newId);
        set_flash('success', 'Tarif berhasil ditambahkan.');
    }

    redirect('master/tarif.php');
}

$editData = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if (db_has_column('tb_tarif', 'tarif_dasar')) {
        $editSql = "SELECT * FROM tb_tarif WHERE {$tarifPk} = ? LIMIT 1";
    } else {
        $editSql = "SELECT {$tarifPk} AS id, jenis_kendaraan, tarif_per_jam AS tarif_dasar, 1 AS durasi_dasar_jam, tarif_per_jam AS tarif_per_jam_tambahan FROM tb_tarif WHERE {$tarifPk} = ? LIMIT 1";
    }
    $editStmt = mysqli_prepare($conn, $editSql);
    mysqli_stmt_bind_param($editStmt, 'i', $editId);
    mysqli_stmt_execute($editStmt);
    $editResult = mysqli_stmt_get_result($editStmt);
    $editData = mysqli_fetch_assoc($editResult);
    mysqli_stmt_close($editStmt);
}

if (db_has_column('tb_tarif', 'tarif_dasar')) {
    $listResult = mysqli_query($conn, "SELECT * FROM tb_tarif ORDER BY {$tarifPk} DESC");
} else {
    $listResult = mysqli_query($conn, "SELECT {$tarifPk} AS id, jenis_kendaraan, tarif_per_jam AS tarif_dasar, 1 AS durasi_dasar_jam, tarif_per_jam AS tarif_per_jam_tambahan FROM tb_tarif ORDER BY {$tarifPk} DESC");
}

require __DIR__ . '/../partials/header.php';
?>
<section class="section">
    <div class="row">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body pt-3">
                    <h5><?= $editData ? 'Edit Tarif' : 'Tambah Tarif'; ?></h5>
                    <form method="POST" class="row g-2">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="id"
                            value="<?= e((string) ($editData['id'] ?? $editData['id_tarif'] ?? 0)); ?>">
                        <div class="col-12">
                            <label class="form-label">Jenis Kendaraan</label>
                            <select name="jenis_kendaraan" class="form-control" required>
                                <option value="">-- Pilih Jenis Kendaraan --</option>
                                <option value="Motor" <?= ($editData['jenis_kendaraan'] ?? '') === 'Motor' ? 'selected' : ''; ?>>Motor</option>
                                <option value="Mobil" <?= ($editData['jenis_kendaraan'] ?? '') === 'Mobil' ? 'selected' : ''; ?>>Mobil</option>
                                <option value="Truk" <?= ($editData['jenis_kendaraan'] ?? '') === 'Truk' ? 'selected' : ''; ?>>Truk</option>
                                <option value="Bus" <?= ($editData['jenis_kendaraan'] ?? '') === 'Bus' ? 'selected' : ''; ?>>Bus</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Tarif Dasar</label>
                            <input type="number" name="tarif_dasar" class="form-control" required min="1"
                                value="<?= e((string) ($editData['tarif_dasar'] ?? '')); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Durasi Dasar (jam)</label>
                            <input type="number" name="durasi_dasar_jam" class="form-control" required min="1"
                                value="<?= e((string) ($editData['durasi_dasar_jam'] ?? '')); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Tarif Tambahan per Jam</label>
                            <input type="number" name="tarif_per_jam_tambahan" class="form-control" required min="0"
                                value="<?= e((string) ($editData['tarif_per_jam_tambahan'] ?? '')); ?>">
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                            <a href="<?= e(base_url('master/tarif.php')); ?>" class="btn btn-secondary btn-sm">Reset</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card">
                <div class="card-body pt-3">
                    <h5>Daftar Tarif</h5>
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Jenis</th>
                                <th>Tarif Dasar</th>
                                <th>Durasi Dasar</th>
                                <th>Tambahan/Jam</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($row = mysqli_fetch_assoc($listResult)): ?>
                                <tr>
                                    <td><?= e($row['jenis_kendaraan']); ?></td>
                                    <td><?= e(rupiah((float) $row['tarif_dasar'])); ?></td>
                                    <td><?= e((string) $row['durasi_dasar_jam']); ?> jam</td>
                                    <td><?= e(rupiah((float) $row['tarif_per_jam_tambahan'])); ?></td>
                                    <td>
                                        <a class="btn btn-warning btn-sm"
                                            href="<?= e(base_url('master/tarif.php?edit=' . $row['id'])); ?>">Edit</a>
                                        <a class="btn btn-danger btn-sm" onclick="return confirm('Hapus tarif ini?')"
                                            href="<?= e(base_url('master/tarif.php?delete=' . $row['id'])); ?>">Hapus</a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>