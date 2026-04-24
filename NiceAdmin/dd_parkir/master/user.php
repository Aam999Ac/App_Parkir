<?php
require_once __DIR__ . '/../bootstrap.php';
require_roles(['Admin']);

$conn = db_connect();
$pageTitle = 'Master User';
$currentUser = current_user();
$userPk = user_pk_column();

if (isset($_GET['delete'])) {
    $deleteId = (int) $_GET['delete'];
    if ($deleteId === (int) $currentUser['id']) {
        set_flash('error', 'User login saat ini tidak dapat dihapus.');
        redirect('master/user.php');
    }

    $delSql = "DELETE FROM tb_user WHERE {$userPk} = ?";
    $delStmt = mysqli_prepare($conn, $delSql);
    mysqli_stmt_bind_param($delStmt, 'i', $deleteId);
    mysqli_stmt_execute($delStmt);
    mysqli_stmt_close($delStmt);

    log_activity((int) $currentUser['id'], 'DELETE_USER', 'Hapus user ID: ' . $deleteId);
    set_flash('success', 'Data user berhasil dihapus.');
    redirect('master/user.php');
}

if (is_post()) {
    if (!verify_csrf_token($_POST['_csrf'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('master/user.php');
    }

    $id = (int) ($_POST['id'] ?? 0);
    $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $role = strtolower(trim($_POST['role'] ?? ''));

    if ($namaLengkap === '' || $username === '' || $role === '') {
        set_flash('error', 'Nama, username, dan role wajib diisi.');
        redirect('master/user.php');
    }

    if ($id > 0) {
        if ($password !== '') {
            $hashed = password_hash($password, PASSWORD_BCRYPT);
            if (db_has_column('tb_user', 'updated_at')) {
                $sql = "UPDATE tb_user SET nama_lengkap = ?, username = ?, password = ?, role = ?, updated_at = NOW() WHERE {$userPk} = ?";
            } else {
                $sql = "UPDATE tb_user SET nama_lengkap = ?, username = ?, password = ?, role = ? WHERE {$userPk} = ?";
            }
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'ssssi', $namaLengkap, $username, $hashed, $role, $id);
        } else {
            if (db_has_column('tb_user', 'updated_at')) {
                $sql = "UPDATE tb_user SET nama_lengkap = ?, username = ?, role = ?, updated_at = NOW() WHERE {$userPk} = ?";
            } else {
                $sql = "UPDATE tb_user SET nama_lengkap = ?, username = ?, role = ? WHERE {$userPk} = ?";
            }
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'sssi', $namaLengkap, $username, $role, $id);
        }
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        log_activity((int) $currentUser['id'], 'UPDATE_USER', 'Update user ID: ' . $id);
        set_flash('success', 'Data user berhasil diperbarui.');
    } else {
        if ($password === '') {
            set_flash('error', 'Password wajib diisi untuk user baru.');
            redirect('master/user.php');
        }
        $hashed = password_hash($password, PASSWORD_BCRYPT);
        if (db_has_column('tb_user', 'status_aktif')) {
            $sql = 'INSERT INTO tb_user (nama_lengkap, username, password, role, status_aktif, created_at, updated_at) VALUES (?, ?, ?, ?, 1, NOW(), NOW())';
        } else {
            $sql = 'INSERT INTO tb_user (nama_lengkap, username, password, role, created_at) VALUES (?, ?, ?, ?, NOW())';
        }
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'ssss', $namaLengkap, $username, $hashed, $role);
        mysqli_stmt_execute($stmt);
        $newId = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        log_activity((int) $currentUser['id'], 'CREATE_USER', 'Tambah user ID: ' . $newId);
        set_flash('success', 'Data user berhasil ditambahkan.');
    }

    redirect('master/user.php');
}

$editData = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $editSql = "SELECT {$userPk} AS id, nama_lengkap, username, role FROM tb_user WHERE {$userPk} = ? LIMIT 1";
    $editStmt = mysqli_prepare($conn, $editSql);
    mysqli_stmt_bind_param($editStmt, 'i', $editId);
    mysqli_stmt_execute($editStmt);
    $editResult = mysqli_stmt_get_result($editStmt);
    $editData = mysqli_fetch_assoc($editResult);
    mysqli_stmt_close($editStmt);
}

$listResult = mysqli_query($conn, "SELECT {$userPk} AS id, nama_lengkap, username, role, created_at FROM tb_user ORDER BY {$userPk} DESC");

require __DIR__ . '/../partials/header.php';
?>
<section class="section">
    <div class="row">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body pt-3">
                    <h5><?= $editData ? 'Edit User' : 'Tambah User'; ?></h5>
                    <form method="POST" action="" class="row g-2">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="id" value="<?= e((string) ($editData['id'] ?? 0)); ?>">
                        <div class="col-12">
                            <label class="form-label">Nama Lengkap</label>
                            <input type="text" name="nama_lengkap" class="form-control" required
                                value="<?= e($editData['nama_lengkap'] ?? ''); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Username</label>
                            <input type="text" name="username" class="form-control" required
                                value="<?= e($editData['username'] ?? ''); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Password
                                <?= $editData ? '(Kosongkan jika tidak diubah)' : ''; ?></label>
                            <input type="password" name="password" class="form-control" <?= $editData ? '' : 'required'; ?>>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Role</label>
                            <select name="role" class="form-select" required>
                                <?php foreach (['admin', 'petugas', 'owner'] as $role): ?>
                                    <option value="<?= e($role); ?>" <?= (strtolower((string) ($editData['role'] ?? '')) === $role) ? 'selected' : ''; ?>><?= e(ucfirst($role)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                            <a href="<?= e(base_url('master/user.php')); ?>" class="btn btn-secondary btn-sm">Reset</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card">
                <div class="card-body pt-3">
                    <h5>Daftar User</h5>
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Nama</th>
                                    <th>Username</th>
                                    <th>Role</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = mysqli_fetch_assoc($listResult)): ?>
                                    <tr>
                                        <td><?= e((string) $row['id']); ?></td>
                                        <td><?= e($row['nama_lengkap']); ?></td>
                                        <td><?= e($row['username']); ?></td>
                                        <td><?= e($row['role']); ?></td>
                                        <td>
                                            <a class="btn btn-warning btn-sm"
                                                href="<?= e(base_url('master/user.php?edit=' . $row['id'])); ?>">Edit</a>
                                            <a class="btn btn-danger btn-sm" onclick="return confirm('Hapus user ini?')"
                                                href="<?= e(base_url('master/user.php?delete=' . $row['id'])); ?>">Hapus</a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>