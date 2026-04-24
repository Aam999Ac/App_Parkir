<?php
require_once __DIR__ . '/../bootstrap.php';
require_roles(['Admin', 'Owner']);

$conn = db_connect();
$pageTitle = 'Log Aktivitas Sistem';

$perPage = 20;
$currentPage = max(1, (int) ($_GET['page'] ?? 1));

$countResult = mysqli_query($conn, 'SELECT COUNT(*) AS total FROM tb_log_aktivitas');
$totalRows = (int) (mysqli_fetch_assoc($countResult)['total'] ?? 0);
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $perPage;

$userPk = user_pk_column();
if (db_has_column('tb_log_aktivitas', 'id_log')) {
    $sql = 'SELECT l.id_log AS id, l.aktivitas, l.aktivitas AS keterangan, l.waktu_aktivitas AS created_at, u.nama_lengkap, u.role
            FROM tb_log_aktivitas l
            LEFT JOIN tb_user u ON u.' . $userPk . ' = l.id_user
        ORDER BY l.id_log DESC
        LIMIT ?, ?';
} else {
    $sql = 'SELECT l.id AS id, l.aktivitas, l.keterangan, l.created_at, u.nama_lengkap, u.role
            FROM tb_log_aktivitas l
            LEFT JOIN tb_user u ON u.' . $userPk . ' = l.user_id
        ORDER BY l.id DESC
        LIMIT ?, ?';
}
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'ii', $offset, $perPage);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

require __DIR__ . '/../partials/header.php';
?>
<section class="section">
    <div class="card">
        <div class="card-body pt-3">
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Waktu</th>
                            <th>User</th>
                            <th>Role</th>
                            <th>Aktivitas</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = mysqli_fetch_assoc($result)): ?>
                            <tr>
                                <td><?= e((string) $row['id']); ?></td>
                                <td><?= e($row['created_at']); ?></td>
                                <td><?= e($row['nama_lengkap'] ?? '-'); ?></td>
                                <td><?= e($row['role'] ?? '-'); ?></td>
                                <td><?= e($row['aktivitas']); ?></td>
                                <td><?= e($row['keterangan']); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <nav aria-label="Pagination Log Aktivitas" class="mt-3">
                <ul class="pagination">
                    <li class="page-item <?= $currentPage <= 1 ? 'disabled' : ''; ?>">
                        <a class="page-link"
                            href="<?= e(base_url('laporan/log.php?page=' . ($currentPage - 1))); ?>">Sebelumnya</a>
                    </li>
                    <li class="page-item disabled">
                        <span class="page-link">Halaman <?= e((string) $currentPage); ?> dari
                            <?= e((string) $totalPages); ?></span>
                    </li>
                    <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : ''; ?>">
                        <a class="page-link"
                            href="<?= e(base_url('laporan/log.php?page=' . ($currentPage + 1))); ?>">Berikutnya</a>
                    </li>
                </ul>
            </nav>
        </div>
    </div>
</section>
<?php mysqli_stmt_close($stmt); ?>
<?php require __DIR__ . '/../partials/footer.php'; ?>