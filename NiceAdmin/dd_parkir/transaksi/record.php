<?php
require_once __DIR__ . '/../bootstrap.php';
require_roles(['Admin', 'Petugas']);

$conn = db_connect();
$pageTitle = 'Record Check-in / Check-out';
$user = current_user();
$transaksiPk = transaksi_pk_column();
$areaPk = area_pk_column();
$isNewSchema = db_has_column('tb_transaksi', 'nomor_polisi');
$kendaraanPlateColumn = db_has_column('tb_kendaraan', 'nomor_polisi') ? 'nomor_polisi' : (db_has_column('tb_kendaraan', 'plat_nomor') ? 'plat_nomor' : '');
$hasKendaraanPemilik = db_has_column('tb_kendaraan', 'pemilik');
$hasKendaraanWarna = db_has_column('tb_kendaraan', 'warna');

$areaResult = mysqli_query($conn, "SELECT {$areaPk} AS id, nama_area FROM tb_area_parkir ORDER BY nama_area ASC");
$areaOptions = [];
while ($area = mysqli_fetch_assoc($areaResult)) {
    $areaOptions[] = $area;
}

if (isset($_GET['delete'])) {
    $deleteId = (int) $_GET['delete'];
    $delSql = "DELETE FROM tb_transaksi WHERE {$transaksiPk} = ?";
    $delStmt = mysqli_prepare($conn, $delSql);
    mysqli_stmt_bind_param($delStmt, 'i', $deleteId);
    mysqli_stmt_execute($delStmt);
    mysqli_stmt_close($delStmt);

    log_activity((int) ($user['id'] ?? 0), 'DELETE_TRANSAKSI', 'Hapus transaksi ID: ' . $deleteId);
    set_flash('success', 'Data transaksi berhasil dihapus.');
    redirect('transaksi/record.php');
}

if (is_post()) {
    if (!verify_csrf_token($_POST['_csrf'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('transaksi/record.php');
    }

    $id = (int) ($_POST['id'] ?? 0);
    $nomorPolisi = strtoupper(trim((string) ($_POST['nomor_polisi'] ?? '')));
    $jenisKendaraan = trim((string) ($_POST['jenis_kendaraan'] ?? ''));
    $areaParkirId = (int) ($_POST['area_parkir_id'] ?? 0);
    $waktuMasuk = trim((string) ($_POST['waktu_masuk'] ?? ''));
    $waktuKeluar = trim((string) ($_POST['waktu_keluar'] ?? ''));
    $status = strtoupper(trim((string) ($_POST['status'] ?? 'MASUK')));

    $waktuMasuk = str_replace('T', ' ', $waktuMasuk);
    $waktuKeluar = str_replace('T', ' ', $waktuKeluar);

    if ($nomorPolisi === '' || $jenisKendaraan === '' || $areaParkirId <= 0 || $waktuMasuk === '') {
        set_flash('error', 'Plat nomor, jenis kendaraan, area parkir, dan waktu masuk wajib diisi.');
        redirect('transaksi/record.php');
    }

    if (!is_valid_nomor_polisi($nomorPolisi)) {
        set_flash('error', 'Format plat nomor tidak valid. Gunakan kombinasi huruf/angka yang wajar.');
        redirect('transaksi/record.php');
    }

    if (!in_array($status, ['MASUK', 'KELUAR'], true)) {
        set_flash('error', 'Status transaksi tidak valid.');
        redirect('transaksi/record.php');
    }

    $durasiMenit = null;
    $tarifDasar = null;
    $denda = null;
    $totalBayar = null;
    $userIdCheckout = null;
    $tarif = get_tarif_by_kendaraan($jenisKendaraan);

    if (!$tarif) {
        set_flash('error', 'Tarif jenis kendaraan belum tersedia.');
        redirect('transaksi/record.php');
    }

    if ($status === 'KELUAR') {
        if ($waktuKeluar === '') {
            set_flash('error', 'Waktu keluar wajib diisi untuk status KELUAR.');
            redirect('transaksi/record.php');
        }

        $calc = calculate_parking_cost($waktuMasuk, $waktuKeluar, $tarif);
        $durasiMenit = (int) $calc['durasi_menit'];
        $tarifDasar = (float) $calc['tarif_dasar'];
        $denda = (float) $calc['denda'];
        $totalBayar = (float) $calc['total_bayar'];
        $userIdCheckout = (int) ($user['id'] ?? 0);
    } else {
        $waktuKeluar = null;
    }

    $tarifId = (int) ($tarif['id'] ?? 0);

    if ($id > 0) {
        if ($isNewSchema) {
            $sql = "UPDATE tb_transaksi
                    SET nomor_polisi = ?,
                        jenis_kendaraan = ?,
                        area_parkir_id = ?,
                        waktu_masuk = ?,
                        waktu_keluar = ?,
                        durasi_menit = ?,
                        tarif_dasar = ?,
                        denda = ?,
                        total_bayar = ?,
                        status = ?,
                        user_id_checkout = ?
                    WHERE {$transaksiPk} = ?";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param(
                $stmt,
                'ssissiiddsii',
                $nomorPolisi,
                $jenisKendaraan,
                $areaParkirId,
                $waktuMasuk,
                $waktuKeluar,
                $durasiMenit,
                $tarifDasar,
                $denda,
                $totalBayar,
                $status,
                $userIdCheckout,
                $id
            );
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        } else {
            $getKendaraanSql = "SELECT id_kendaraan FROM tb_transaksi WHERE {$transaksiPk} = ? LIMIT 1";
            $getKendaraanStmt = mysqli_prepare($conn, $getKendaraanSql);
            mysqli_stmt_bind_param($getKendaraanStmt, 'i', $id);
            mysqli_stmt_execute($getKendaraanStmt);
            $getKendaraanResult = mysqli_stmt_get_result($getKendaraanStmt);
            $trxRow = mysqli_fetch_assoc($getKendaraanResult);
            mysqli_stmt_close($getKendaraanStmt);

            if (!$trxRow) {
                set_flash('error', 'Data transaksi tidak ditemukan.');
                redirect('transaksi/record.php');
            }

            $kendaraanId = (int) ($trxRow['id_kendaraan'] ?? 0);
            if ($kendaraanId <= 0) {
                set_flash('error', 'Data kendaraan pada transaksi tidak valid.');
                redirect('transaksi/record.php');
            }

            $updKendaraanSql = 'UPDATE tb_kendaraan SET plat_nomor = ?, jenis_kendaraan = ?, id_user = ?, updated_at = NOW() WHERE id = ?';
            $updKendaraanStmt = mysqli_prepare($conn, $updKendaraanSql);
            $userId = (int) ($user['id'] ?? 0);
            mysqli_stmt_bind_param($updKendaraanStmt, 'ssii', $nomorPolisi, $jenisKendaraan, $userId, $kendaraanId);
            mysqli_stmt_execute($updKendaraanStmt);
            mysqli_stmt_close($updKendaraanStmt);

            $statusDb = strtolower($status);
            if ($statusDb === 'keluar') {
                $durasiJam = max(1, (int) ceil((float) ($durasiMenit / 60)));
                $updSql = "UPDATE tb_transaksi
                           SET id_area = ?, waktu_masuk = ?, waktu_keluar = ?, durasi = ?, biaya_total = ?, status = ?, id_user = ?, id_tarif = ?, updated_at = NOW()
                           WHERE {$transaksiPk} = ?";
                $updStmt = mysqli_prepare($conn, $updSql);
                mysqli_stmt_bind_param($updStmt, 'issidsiii', $areaParkirId, $waktuMasuk, $waktuKeluar, $durasiJam, $totalBayar, $statusDb, $userId, $tarifId, $id);
            } else {
                $updSql = "UPDATE tb_transaksi
                           SET id_area = ?, waktu_masuk = ?, waktu_keluar = NULL, durasi = NULL, biaya_total = NULL, status = ?, id_user = ?, id_tarif = ?, updated_at = NOW()
                           WHERE {$transaksiPk} = ?";
                $updStmt = mysqli_prepare($conn, $updSql);
                mysqli_stmt_bind_param($updStmt, 'issiii', $areaParkirId, $waktuMasuk, $statusDb, $userId, $tarifId, $id);
            }
            mysqli_stmt_execute($updStmt);
            mysqli_stmt_close($updStmt);
        }

        log_activity((int) ($user['id'] ?? 0), 'UPDATE_TRANSAKSI', 'Update transaksi ID: ' . $id);
        set_flash('success', 'Data transaksi berhasil diperbarui.');
    } else {
        if ($isNewSchema) {
            $sql = 'INSERT INTO tb_transaksi (nomor_polisi, jenis_kendaraan, area_parkir_id, waktu_masuk, waktu_keluar, durasi_menit, tarif_dasar, denda, total_bayar, status, user_id, user_id_checkout, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())';
            $stmt = mysqli_prepare($conn, $sql);
            $userIdMasuk = (int) ($user['id'] ?? 0);
            mysqli_stmt_bind_param(
                $stmt,
                'ssissiiddsii',
                $nomorPolisi,
                $jenisKendaraan,
                $areaParkirId,
                $waktuMasuk,
                $waktuKeluar,
                $durasiMenit,
                $tarifDasar,
                $denda,
                $totalBayar,
                $status,
                $userIdMasuk,
                $userIdCheckout
            );
            mysqli_stmt_execute($stmt);
            $newId = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
        } else {
            $cekKendaraanSql = 'SELECT id FROM tb_kendaraan WHERE plat_nomor = ? LIMIT 1';
            $cekKendaraanStmt = mysqli_prepare($conn, $cekKendaraanSql);
            mysqli_stmt_bind_param($cekKendaraanStmt, 's', $nomorPolisi);
            mysqli_stmt_execute($cekKendaraanStmt);
            $cekKendaraanResult = mysqli_stmt_get_result($cekKendaraanStmt);
            $kendaraanRow = mysqli_fetch_assoc($cekKendaraanResult);
            mysqli_stmt_close($cekKendaraanStmt);

            $userId = (int) ($user['id'] ?? 0);
            if ($kendaraanRow) {
                $kendaraanId = (int) $kendaraanRow['id'];
                $updKendaraanSql = 'UPDATE tb_kendaraan SET jenis_kendaraan = ?, id_user = ?, updated_at = NOW() WHERE id = ?';
                $updKendaraanStmt = mysqli_prepare($conn, $updKendaraanSql);
                mysqli_stmt_bind_param($updKendaraanStmt, 'sii', $jenisKendaraan, $userId, $kendaraanId);
                mysqli_stmt_execute($updKendaraanStmt);
                mysqli_stmt_close($updKendaraanStmt);
            } else {
                $insKendaraanSql = 'INSERT INTO tb_kendaraan (plat_nomor, jenis_kendaraan, id_user, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())';
                $insKendaraanStmt = mysqli_prepare($conn, $insKendaraanSql);
                mysqli_stmt_bind_param($insKendaraanStmt, 'ssi', $nomorPolisi, $jenisKendaraan, $userId);
                mysqli_stmt_execute($insKendaraanStmt);
                $kendaraanId = mysqli_insert_id($conn);
                mysqli_stmt_close($insKendaraanStmt);
            }

            $statusDb = strtolower($status);
            if ($statusDb === 'keluar') {
                $durasiJam = max(1, (int) ceil((float) ($durasiMenit / 60)));
                $insSql = 'INSERT INTO tb_transaksi (id_kendaraan, waktu_masuk, waktu_keluar, durasi, biaya_total, status, id_user, id_tarif, id_area, created_at, updated_at)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())';
                $insStmt = mysqli_prepare($conn, $insSql);
                mysqli_stmt_bind_param($insStmt, 'issidsiii', $kendaraanId, $waktuMasuk, $waktuKeluar, $durasiJam, $totalBayar, $statusDb, $userId, $tarifId, $areaParkirId);
            } else {
                $insSql = 'INSERT INTO tb_transaksi (id_kendaraan, waktu_masuk, waktu_keluar, durasi, biaya_total, status, id_user, id_tarif, id_area, created_at, updated_at)
                           VALUES (?, ?, NULL, NULL, NULL, ?, ?, ?, ?, NOW(), NOW())';
                $insStmt = mysqli_prepare($conn, $insSql);
                mysqli_stmt_bind_param($insStmt, 'issiii', $kendaraanId, $waktuMasuk, $statusDb, $userId, $tarifId, $areaParkirId);
            }
            mysqli_stmt_execute($insStmt);
            $newId = mysqli_insert_id($conn);
            mysqli_stmt_close($insStmt);
        }

        log_activity((int) ($user['id'] ?? 0), 'CREATE_TRANSAKSI', 'Tambah transaksi ID: ' . $newId);
        set_flash('success', 'Data transaksi berhasil ditambahkan.');
    }

    redirect('transaksi/record.php');
}

$editData = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if ($isNewSchema) {
        $editSql = "SELECT {$transaksiPk} AS id, nomor_polisi, jenis_kendaraan, area_parkir_id, waktu_masuk, waktu_keluar, status
                    FROM tb_transaksi
                    WHERE {$transaksiPk} = ?
                    LIMIT 1";
    } else {
        $editSql = "SELECT t.{$transaksiPk} AS id, t.plat_nomor AS nomor_polisi, t.jenis_kendaraan, t.id_area AS area_parkir_id, t.waktu_masuk, t.waktu_keluar, UPPER(t.status) AS status
                    FROM tb_transaksi t
                    WHERE t.{$transaksiPk} = ?
                    LIMIT 1";
    }
    $editStmt = mysqli_prepare($conn, $editSql);
    mysqli_stmt_bind_param($editStmt, 'i', $editId);
    mysqli_stmt_execute($editStmt);
    $editResult = mysqli_stmt_get_result($editStmt);
    $editData = mysqli_fetch_assoc($editResult);
    mysqli_stmt_close($editStmt);
}

$listSql = $isNewSchema
    ? "SELECT t.{$transaksiPk} AS id,
               t.nomor_polisi,
               t.jenis_kendaraan,
         " . ($hasKendaraanPemilik ? 'k.pemilik AS nama_pemilik' : 'NULL AS nama_pemilik') . ",
         " . ($hasKendaraanWarna ? 'k.warna' : 'NULL AS warna') . ",
               a.nama_area,
               t.waktu_masuk,
               t.waktu_keluar,
               t.status,
               t.total_bayar
        FROM tb_transaksi t
     " . ($kendaraanPlateColumn !== '' ? "LEFT JOIN tb_kendaraan k ON k.{$kendaraanPlateColumn} = t.nomor_polisi" : '') . "
        LEFT JOIN tb_area_parkir a ON a.{$areaPk} = t.area_parkir_id
        ORDER BY t.{$transaksiPk} DESC"
    : "SELECT t.{$transaksiPk} AS id,
               t.plat_nomor AS nomor_polisi,
               t.jenis_kendaraan,
               a.nama_area,
               t.waktu_masuk,
               t.waktu_keluar,
               UPPER(t.status) AS status,
               t.biaya_total AS total_bayar
        FROM tb_transaksi t
        LEFT JOIN tb_area_parkir a ON a.id = t.id_area
        ORDER BY t.{$transaksiPk} DESC";
$listResult = mysqli_query($conn, $listSql);

require __DIR__ . '/../partials/header.php';
?>
<section class="section">
    <div class="row">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body pt-3">
                    <h5><?= $editData ? 'Edit Record' : 'Tambah Record'; ?></h5>
                    <form method="POST" class="row g-2">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="id" value="<?= e((string) ($editData['id'] ?? 0)); ?>">
                        <div class="col-12">
                            <label class="form-label">Plat Nomor</label>
                            <input type="text" name="nomor_polisi" class="form-control" required
                                value="<?= e($editData['nomor_polisi'] ?? ''); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Jenis Kendaraan</label>
                            <select name="jenis_kendaraan" class="form-select" required>
                                <option value="">Pilih Jenis</option>
                                <?php foreach (['Motor', 'Mobil', 'Truk'] as $jenis): ?>
                                    <option value="<?= e($jenis); ?>" <?= (($editData['jenis_kendaraan'] ?? '') === $jenis) ? 'selected' : ''; ?>><?= e($jenis); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Area Parkir</label>
                            <select name="area_parkir_id" class="form-select" required>
                                <option value="">Pilih Area</option>
                                <?php foreach ($areaOptions as $area): ?>
                                    <option value="<?= e((string) $area['id']); ?>" <?= ((int) ($editData['area_parkir_id'] ?? 0) === (int) $area['id']) ? 'selected' : ''; ?>>
                                        <?= e($area['nama_area']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Waktu Masuk</label>
                            <input type="datetime-local" name="waktu_masuk" class="form-control" required
                                value="<?= e(!empty($editData['waktu_masuk']) ? date('Y-m-d\TH:i', strtotime($editData['waktu_masuk'])) : date('Y-m-d\TH:i')); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Waktu Keluar</label>
                            <input type="datetime-local" name="waktu_keluar" class="form-control"
                                value="<?= e(!empty($editData['waktu_keluar']) ? date('Y-m-d\TH:i', strtotime($editData['waktu_keluar'])) : ''); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select" required>
                                <?php foreach (['MASUK', 'KELUAR'] as $status): ?>
                                    <option value="<?= e($status); ?>" <?= (($editData['status'] ?? 'MASUK') === $status) ? 'selected' : ''; ?>><?= e($status); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                            <a href="<?= e(base_url('transaksi/record.php')); ?>"
                                class="btn btn-secondary btn-sm">Reset</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card">
                <div class="card-body pt-3">
                    <h5>Data Check-in / Check-out</h5>
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Plat Nomor</th>
                                    <th>Jenis</th>
                                    <th>Nama Pemilik</th>
                                    <th>Warna</th>
                                    <th>Area</th>
                                    <th>Masuk</th>
                                    <th>Keluar</th>
                                    <th>Status</th>
                                    <th>Total</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = mysqli_fetch_assoc($listResult)): ?>
                                    <tr>
                                        <td><?= e((string) $row['id']); ?></td>
                                        <td><?= e($row['nomor_polisi']); ?></td>
                                        <td><?= e($row['jenis_kendaraan']); ?></td>
                                        <td><?= e((string) ($row['nama_pemilik'] ?? '-')); ?></td>
                                        <td><?= e((string) ($row['warna'] ?? '-')); ?></td>
                                        <td><?= e((string) ($row['nama_area'] ?? '-')); ?></td>
                                        <td><?= e((string) $row['waktu_masuk']); ?></td>
                                        <td><?= e((string) ($row['waktu_keluar'] ?? '-')); ?></td>
                                        <td><?= e((string) $row['status']); ?></td>
                                        <td><?= e($row['total_bayar'] !== null ? rupiah((float) $row['total_bayar']) : '-'); ?>
                                        </td>
                                        <td>
                                            <div class="dropdown">
                                                <button class="btn btn-outline-primary btn-sm dropdown-toggle" type="button"
                                                    data-bs-toggle="dropdown" aria-expanded="false">
                                                    Aksi
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                                    <li>
                                                        <a class="dropdown-item"
                                                            href="<?= e(base_url('transaksi/record.php?edit=' . $row['id'])); ?>">
                                                            <i class="bi bi-pencil-square me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item text-danger"
                                                            onclick="return confirm('Hapus transaksi ini?')"
                                                            href="<?= e(base_url('transaksi/record.php?delete=' . $row['id'])); ?>">
                                                            <i class="bi bi-trash me-2"></i>Hapus
                                                        </a>
                                                    </li>
                                                </ul>
                                            </div>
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