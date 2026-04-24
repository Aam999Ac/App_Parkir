<?php
require_once __DIR__ . '/../bootstrap.php';
require_roles(['Admin']);

$conn = db_connect();
$pageTitle = 'Master Area Parkir';
$user = current_user();
$areaPk = area_pk_column();

if (isset($_GET['delete'])) {
    $deleteId = (int) $_GET['delete'];
    $delSql = "DELETE FROM tb_area_parkir WHERE {$areaPk} = ?";
    $delStmt = mysqli_prepare($conn, $delSql);
    mysqli_stmt_bind_param($delStmt, 'i', $deleteId);
    mysqli_stmt_execute($delStmt);
    mysqli_stmt_close($delStmt);

    log_activity((int) $user['id'], 'DELETE_AREA', 'Hapus area parkir ID: ' . $deleteId);
    set_flash('success', 'Area parkir berhasil dihapus.');
    redirect('master/area.php');
}

if (is_post()) {
    if (!verify_csrf_token($_POST['_csrf'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('master/area.php');
    }

    $id = (int) ($_POST['id'] ?? 0);
    $namaArea = trim($_POST['nama_area'] ?? '');
    $kapasitas = (int) ($_POST['kapasitas'] ?? 0);

    if ($namaArea === '' || $kapasitas <= 0) {
        set_flash('error', 'Nama area dan kapasitas wajib valid.');
        redirect('master/area.php');
    }

    if ($id > 0) {
        if (db_has_column('tb_area_parkir', 'updated_at')) {
            $sql = "UPDATE tb_area_parkir SET nama_area = ?, total_slot = ?, updated_at = NOW() WHERE {$areaPk} = ?";
        } else {
            $sql = "UPDATE tb_area_parkir SET nama_area = ?, total_slot = ? WHERE {$areaPk} = ?";
        }
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'sii', $namaArea, $kapasitas, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        log_activity((int) $user['id'], 'UPDATE_AREA', 'Update area ID: ' . $id);
        set_flash('success', 'Area parkir berhasil diperbarui.');
    } else {
        if (db_has_column('tb_area_parkir', 'jenis_kendaraan')) {
            $sql = 'INSERT INTO tb_area_parkir (nama_area, jenis_kendaraan, total_slot, slot_terisi, created_at, updated_at) VALUES (?, ?, ?, 0, NOW(), NOW())';
            $jenisArea = 'Motor';
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'ssi', $namaArea, $jenisArea, $kapasitas);
        } else {
            $sql = 'INSERT INTO tb_area_parkir (nama_area, total_slot) VALUES (?, ?)';
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'si', $namaArea, $kapasitas);
        }
        mysqli_stmt_execute($stmt);
        $newId = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        log_activity((int) $user['id'], 'CREATE_AREA', 'Tambah area parkir ID: ' . $newId);
        set_flash('success', 'Area parkir berhasil ditambahkan.');
    }

    redirect('master/area.php');
}

$editData = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $editSql = "SELECT {$areaPk} AS id, nama_area, total_slot FROM tb_area_parkir WHERE {$areaPk} = ? LIMIT 1";
    $editStmt = mysqli_prepare($conn, $editSql);
    mysqli_stmt_bind_param($editStmt, 'i', $editId);
    mysqli_stmt_execute($editStmt);
    $editResult = mysqli_stmt_get_result($editStmt);
    $editData = mysqli_fetch_assoc($editResult);
    mysqli_stmt_close($editStmt);
}

$listResult = mysqli_query($conn, "SELECT {$areaPk} AS id, nama_area, total_slot FROM tb_area_parkir ORDER BY {$areaPk} DESC");

require __DIR__ . '/../partials/header.php';
?>
<section class="section">
    <div class="row">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body pt-3">
                    <h5><?= $editData ? 'Edit Area' : 'Tambah Area'; ?></h5>
                    <form method="POST" class="row g-2">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="id" value="<?= e((string) ($editData['id'] ?? 0)); ?>">
                        <div class="col-12">
                            <label class="form-label">Nama Area</label>
                            <input type="text" name="nama_area" class="form-control" required
                                value="<?= e($editData['nama_area'] ?? ''); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Kapasitas</label>
                            <input type="number" name="kapasitas" class="form-control" min="1" required
                                value="<?= e((string) ($editData['kapasitas'] ?? '')); ?>">
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                            <a href="<?= e(base_url('master/area.php')); ?>" class="btn btn-secondary btn-sm">Reset</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card">
                <div class="card-body pt-3">
                    <h5>Daftar Area Parkir</h5>
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Nama Area</th>
                                <th>Kapasitas</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($row = mysqli_fetch_assoc($listResult)): ?>
                                <tr>
                                    <td><?= e((string) $row['id']); ?></td>
                                    <td><?= e($row['nama_area']); ?></td>
                                    <td><?= e((string) $row['total_slot']); ?></td>
                                    <td>
                                        <a class="btn btn-warning btn-sm"
                                            href="<?= e(base_url('master/area.php?edit=' . $row['id'])); ?>">Edit</a>
                                        <a class="btn btn-danger btn-sm" onclick="return confirm('Hapus area ini?')"
                                            href="<?= e(base_url('master/area.php?delete=' . $row['id'])); ?>">Hapus</a>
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