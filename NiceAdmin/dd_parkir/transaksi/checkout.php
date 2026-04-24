<?php
require_once __DIR__ . '/../bootstrap.php';
require_roles(['Admin', 'Petugas']);

$conn = db_connect();
$pageTitle = 'Check-out Kendaraan';
$user = current_user();
$transaksiPk = transaksi_pk_column();

if (is_post()) {
    if (!verify_csrf_token($_POST['_csrf'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('transaksi/checkout.php');
    }

    $transaksiId = (int) ($_POST['transaksi_id'] ?? 0);
    $userId = (int) ($user['id'] ?? 0);

    if ($transaksiId <= 0) {
        set_flash('error', 'Pilih kendaraan aktif terlebih dahulu.');
        redirect('transaksi/checkout.php');
    }

    if (db_has_column('tb_transaksi', 'nomor_polisi')) {
        $transaksiSql = "SELECT {$transaksiPk} AS id, nomor_polisi, jenis_kendaraan, waktu_masuk, area_parkir_id
                         FROM tb_transaksi
                         WHERE {$transaksiPk} = ? AND waktu_keluar IS NULL
                         LIMIT 1";
    } else {
        $transaksiSql = 'SELECT t.id AS id, t.plat_nomor AS nomor_polisi, t.jenis_kendaraan, t.waktu_masuk, t.id_area AS area_parkir_id
                         FROM tb_transaksi t
                         WHERE t.id = ? AND t.waktu_keluar IS NULL
                         LIMIT 1';
    }

    $transaksiStmt = mysqli_prepare($conn, $transaksiSql);
    mysqli_stmt_bind_param($transaksiStmt, 'i', $transaksiId);
    mysqli_stmt_execute($transaksiStmt);
    $transaksiResult = mysqli_stmt_get_result($transaksiStmt);
    $transaksi = mysqli_fetch_assoc($transaksiResult);
    mysqli_stmt_close($transaksiStmt);

    if (!$transaksi) {
        set_flash('error', 'Transaksi aktif tidak ditemukan atau sudah selesai.');
        redirect('transaksi/checkout.php');
    }

    $tarif = get_tarif_by_kendaraan((string) $transaksi['jenis_kendaraan']);
    if (!$tarif) {
        set_flash('error', 'Tarif belum diatur untuk jenis kendaraan ini.');
        redirect('transaksi/checkout.php');
    }

    $waktuKeluar = date('Y-m-d H:i:s');
    $calc = calculate_parking_cost((string) $transaksi['waktu_masuk'], $waktuKeluar, $tarif);

    if (db_has_column('tb_transaksi', 'total_bayar')) {
        $updateSql = "UPDATE tb_transaksi
                      SET waktu_keluar = ?,
                          durasi_menit = ?,
                          tarif_dasar = ?,
                          denda = ?,
                          total_bayar = ?,
                          status = 'KELUAR',
                          user_id_checkout = ?
                      WHERE {$transaksiPk} = ?";
        $updateStmt = mysqli_prepare($conn, $updateSql);
        mysqli_stmt_bind_param(
            $updateStmt,
            'sidddii',
            $waktuKeluar,
            $calc['durasi_menit'],
            $calc['tarif_dasar'],
            $calc['denda'],
            $calc['total_bayar'],
            $userId,
            $transaksiId
        );
        mysqli_stmt_execute($updateStmt);
        mysqli_stmt_close($updateStmt);
    } else {
        $durasiJamInt = max(1, (int) ceil((float) $calc['durasi_jam']));
        $updateSql = 'UPDATE tb_transaksi SET waktu_keluar = ?, durasi = ?, biaya_total = ?, status = "keluar", id_user = ?, updated_at = NOW() WHERE id_parkir = ?';
        $updateStmt = mysqli_prepare($conn, $updateSql);
        mysqli_stmt_bind_param(
            $updateStmt,
            'sidii',
            $waktuKeluar,
            $durasiJamInt,
            $calc['total_bayar'],
            $userId,
            $transaksiId
        );
        mysqli_stmt_execute($updateStmt);
        mysqli_stmt_close($updateStmt);

        if (!empty($transaksi['area_parkir_id']) && db_has_column('tb_area_parkir', 'terisi')) {
            $areaPk = area_pk_column();
            $areaSql = 'UPDATE tb_area_parkir SET terisi = GREATEST(0, terisi - 1), updated_at = NOW() WHERE ' . $areaPk . ' = ?';
            $areaStmt = mysqli_prepare($conn, $areaSql);
            $areaId = (int) $transaksi['area_parkir_id'];
            mysqli_stmt_bind_param($areaStmt, 'i', $areaId);
            mysqli_stmt_execute($areaStmt);
            mysqli_stmt_close($areaStmt);
        }
    }

    log_activity((int) $userId, 'CHECKOUT', 'Check-out kendaraan ' . $transaksi['nomor_polisi'] . ' total ' . rupiah((float) $calc['total_bayar']) . '.');
    set_flash('success', 'Check-out berhasil. Total bayar: ' . rupiah((float) $calc['total_bayar']));
    redirect('transaksi/struk.php?id=' . $transaksiId);
}

require __DIR__ . '/../partials/header.php';
?>
<section class="section">
    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-body pt-3">
                    <h5 class="card-title mb-3">Cari Kendaraan Aktif</h5>

                    <div class="jenis-filter mb-3">
                        <button type="button" class="btn btn-outline-primary btn-sm jenis-btn active"
                            data-jenis="">Semua</button>
                        <button type="button" class="btn btn-outline-primary btn-sm jenis-btn"
                            data-jenis="Motor">Motor</button>
                        <button type="button" class="btn btn-outline-primary btn-sm jenis-btn"
                            data-jenis="Mobil">Mobil</button>
                        <button type="button" class="btn btn-outline-primary btn-sm jenis-btn"
                            data-jenis="Truk">Truk</button>
                    </div>

                    <label for="search_transaksi" class="form-label">Ketik plat nomor</label>
                    <div class="input-group mb-3">
                        <input type="text" id="search_transaksi" class="form-control" placeholder="Contoh: B 9988 BA"
                            autocomplete="off">
                        <button type="button" class="btn btn-primary" id="btnSearch">Cari</button>
                    </div>

                    <div id="hasilList" class="list-group mb-3"></div>
                    <div class="small text-muted">Pilih salah satu kendaraan aktif untuk checkout.</div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card">
                <div class="card-body pt-3">
                    <h5 class="card-title mb-3">Detail Kendaraan Aktif</h5>

                    <form method="POST" id="formCheckout">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="transaksi_id" id="transaksi_id">

                        <div id="selectedInfo" class="alert alert-light border mb-3 d-none">
                            <div class="row g-2">
                                <div class="col-md-6"><strong>Nomor Polisi:</strong> <span id="selectedPlat">-</span>
                                </div>
                                <div class="col-md-6"><strong>Jenis:</strong> <span id="selectedJenis">-</span></div>
                                <div class="col-md-6"><strong>Area:</strong> <span id="selectedArea">-</span></div>
                                <div class="col-md-6"><strong>Waktu Masuk:</strong> <span id="selectedMasuk">-</span>
                                </div>
                                <div class="col-md-6"><strong>Durasi Saat Ini:</strong> <span
                                        id="selectedDurasi">-</span></div>
                                <div class="col-md-6"><strong>Estimasi Total:</strong> <span id="selectedTotal">-</span>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" id="btnCheckout" class="btn btn-success" disabled>Checkout
                                Sekarang</button>
                            <button type="button" id="btnResetSelection" class="btn btn-secondary"
                                disabled>Batal</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<style>
    .jenis-filter {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    .hasil-item {
        cursor: pointer;
    }

    .hasil-item.active {
        background: #0d6efd;
        color: #fff;
    }
</style>

<script>
    const searchInput = document.getElementById('search_transaksi');
    const btnSearch = document.getElementById('btnSearch');
    const hasilList = document.getElementById('hasilList');
    const transaksiIdInput = document.getElementById('transaksi_id');
    const selectedInfo = document.getElementById('selectedInfo');
    const btnCheckout = document.getElementById('btnCheckout');
    const btnResetSelection = document.getElementById('btnResetSelection');
    const jenisButtons = Array.from(document.querySelectorAll('.jenis-btn'));
    const apiSearchUrl = <?= json_encode(base_url('api/active_transactions.php')); ?>;
    const apiHitungUrl = <?= json_encode(base_url('transaksi/hitung_total.php')); ?>;
    const currencyFormatter = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });

    let activeJenis = '';
    let selectedTransaction = null;
    let resultsCache = [];

    function setSelectedView(transaction, preview = null) {
        selectedTransaction = transaction;
        transaksiIdInput.value = transaction ? transaction.id : '';
        btnCheckout.disabled = !transaction;
        btnResetSelection.disabled = !transaction;
        selectedInfo.classList.toggle('d-none', !transaction);

        if (!transaction) {
            document.getElementById('selectedPlat').textContent = '-';
            document.getElementById('selectedJenis').textContent = '-';
            document.getElementById('selectedArea').textContent = '-';
            document.getElementById('selectedMasuk').textContent = '-';
            document.getElementById('selectedDurasi').textContent = '-';
            document.getElementById('selectedTotal').textContent = '-';
            return;
        }

        document.getElementById('selectedPlat').textContent = transaction.nomor_polisi;
        document.getElementById('selectedJenis').textContent = transaction.jenis_kendaraan;
        document.getElementById('selectedArea').textContent = transaction.nama_area || '-';
        document.getElementById('selectedMasuk').textContent = transaction.waktu_masuk;
        document.getElementById('selectedDurasi').textContent = preview ? `${preview.durasi_menit} menit (${preview.durasi_jam} jam)` : 'Menghitung...';
        document.getElementById('selectedTotal').textContent = preview ? currencyFormatter.format(preview.total_bayar || 0) : 'Menghitung...';
    }

    function renderResults(rows) {
        resultsCache = rows;
        hasilList.innerHTML = '';

        if (!rows.length) {
            hasilList.innerHTML = '<div class="list-group-item text-muted">Tidak ada kendaraan aktif yang cocok.</div>';
            return;
        }

        rows.forEach((row) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'list-group-item list-group-item-action hasil-item';
            button.innerHTML = `
                <div class="d-flex justify-content-between align-items-center">
                    <strong>${row.nomor_polisi}</strong>
                    <span class="badge text-bg-light">${row.jenis_kendaraan}</span>
                </div>
                <div class="small mt-1">Area: ${row.nama_area || '-'} | Masuk: ${row.waktu_masuk}</div>
            `;
            button.addEventListener('click', () => {
                selectTransaction(row);
            });
            hasilList.appendChild(button);
        });
    }

    async function previewCost(transaction) {
        const body = new URLSearchParams();
        body.append('_csrf', <?= json_encode(csrf_token()); ?>);
        body.append('transaksi_id', transaction.id);
        body.append('waktu_keluar', new Date().toISOString().slice(0, 19).replace('T', ' '));

        const response = await fetch(apiHitungUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        });

        const data = await response.json();
        if (!data.success) {
            setSelectedView(transaction, null);
            return;
        }

        setSelectedView(transaction, data.data);
    }

    async function selectTransaction(transaction) {
        transaksiIdInput.value = transaction.id;
        btnCheckout.disabled = false;
        btnResetSelection.disabled = false;

        Array.from(document.querySelectorAll('.hasil-item')).forEach((item) => item.classList.remove('active'));
        const clicked = Array.from(document.querySelectorAll('.hasil-item')).find(item => item.textContent.includes(transaction.nomor_polisi));
        if (clicked) clicked.classList.add('active');

        setSelectedView(transaction, null);
        await previewCost(transaction);
    }

    async function searchTransactions() {
        const query = searchInput.value.trim();
        const response = await fetch(apiSearchUrl + '?query=' + encodeURIComponent(query) + '&jenis=' + encodeURIComponent(activeJenis));
        const data = await response.json();
        renderResults(data.data || []);

        if (resultsCache.length === 1) {
            await selectTransaction(resultsCache[0]);
        } else {
            setSelectedView(null);
        }
    }

    btnSearch.addEventListener('click', searchTransactions);
    searchInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            searchTransactions();
        }
    });

    jenisButtons.forEach((button) => {
        button.addEventListener('click', () => {
            jenisButtons.forEach((item) => item.classList.remove('active'));
            button.classList.add('active');
            activeJenis = button.dataset.jenis || '';
            searchTransactions();
        });
    });

    btnResetSelection.addEventListener('click', () => {
        transaksiIdInput.value = '';
        searchInput.value = '';
        setSelectedView(null);
        searchTransactions();
    });

    document.getElementById('formCheckout').addEventListener('submit', (event) => {
        if (!transaksiIdInput.value) {
            event.preventDefault();
            alert('Pilih kendaraan aktif terlebih dahulu.');
        }
    });

    searchTransactions();
</script>
<?php require __DIR__ . '/../partials/footer.php'; ?>