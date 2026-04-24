<?php
require_once __DIR__ . '/../config/config.php';

/**
 * Escape output HTML untuk mencegah XSS saat render data.
 */
function e(string|null $value): string
{
    if ($value === null) {
        return '';
    }
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/**
 * Membangun URL absolut berdasarkan base URL aplikasi.
 */
function base_url(string $path = ''): string
{
    return rtrim(APP_BASE_URL, '/') . '/' . ltrim($path, '/');
}

/**
 * Membangun URL absolut untuk asset NiceAdmin.
 */
function asset_url(string $path = ''): string
{
    return rtrim(ASSET_BASE_URL, '/') . '/' . ltrim($path, '/');
}

/**
 * Redirect ke halaman lain lalu hentikan eksekusi.
 */
function redirect(string $path): void
{
    header('Location: ' . base_url($path));
    exit;
}

/**
 * Menyimpan pesan flash untuk ditampilkan sekali pada request berikutnya.
 */
function set_flash(string $key, string $message): void
{
    $_SESSION['flash'][$key] = $message;
}

/**
 * Mengambil pesan flash lalu menghapusnya dari session.
 */
function get_flash(string $key): ?string
{
    if (!isset($_SESSION['flash'][$key])) {
        return null;
    }

    $message = $_SESSION['flash'][$key];
    unset($_SESSION['flash'][$key]);

    return $message;
}

/**
 * Mengecek apakah request saat ini adalah POST.
 */
function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/**
 * Menghasilkan dan menyimpan CSRF token ke session jika belum ada.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['csrf_token'];
}

/**
 * Menyediakan elemen input hidden CSRF untuk form HTML.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/**
 * Memvalidasi token CSRF dari request terhadap token dalam session.
 */
function verify_csrf_token(?string $token): bool
{
    if ($token === null || $token === '') {
        return false;
    }

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if ($sessionToken === '') {
        return false;
    }

    return hash_equals((string) $sessionToken, $token);
}

/**
 * Memastikan plat nomor berisi karakter yang umum dipakai lintas format.
 */
function is_valid_nomor_polisi(string $nomorPolisi): bool
{
    return (bool) preg_match('/^(?=.*[A-Z0-9])[A-Z0-9 .\-\/]{1,20}$/', $nomorPolisi);
}

/**
 * Mengecek keberadaan kolom pada tabel dengan cache agar query metadata tidak berulang.
 */
function db_has_column(string $table, string $column): bool
{
    static $cache = [];

    if (isset($cache[$table][$column])) {
        return $cache[$table][$column];
    }

    $conn = db_connect();
    $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $safeColumn = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
    $sql = "SHOW COLUMNS FROM {$safeTable} LIKE '{$safeColumn}'";
    $result = mysqli_query($conn, $sql);
    $exists = $result && mysqli_num_rows($result) > 0;

    $cache[$table][$column] = $exists;
    return $exists;
}

/**
 * Mengembalikan nama kolom primary key user yang aktif pada schema.
 */
function user_pk_column(): string
{
    return db_has_column('tb_user', 'id') ? 'id' : 'id_user';
}

/**
 * Mengembalikan nama primary key area parkir pada schema aktif.
 */
function area_pk_column(): string
{
    return db_has_column('tb_area_parkir', 'id') ? 'id' : 'id_area';
}

/**
 * Mengembalikan nama primary key tarif pada schema aktif.
 */
function tarif_pk_column(): string
{
    return db_has_column('tb_tarif', 'id') ? 'id' : 'id_tarif';
}

/**
 * Mengembalikan nama primary key transaksi pada schema aktif.
 */
function transaksi_pk_column(): string
{
    return db_has_column('tb_transaksi', 'id') ? 'id' : 'id_parkir';
}

/**
 * Mencatat aktivitas pengguna ke tabel log aktivitas.
 */
function log_activity(int $userId, string $aktivitas, string $keterangan = ''): void
{
    $conn = db_connect();

    // Hindari pelanggaran foreign key ketika id user tidak valid.
    if ($userId <= 0) {
        return;
    }

    $pkColumn = user_pk_column();
    $sqlCheckUser = "SELECT 1 FROM tb_user WHERE {$pkColumn} = ? LIMIT 1";
    $stmtCheckUser = mysqli_prepare($conn, $sqlCheckUser);
    mysqli_stmt_bind_param($stmtCheckUser, 'i', $userId);
    mysqli_stmt_execute($stmtCheckUser);
    $resultCheckUser = mysqli_stmt_get_result($stmtCheckUser);
    $userExists = mysqli_fetch_assoc($resultCheckUser) !== null;
    mysqli_stmt_close($stmtCheckUser);

    if (!$userExists) {
        return;
    }

    if (db_has_column('tb_log_aktivitas', 'keterangan') && db_has_column('tb_log_aktivitas', 'user_id')) {
        $sql = 'INSERT INTO tb_log_aktivitas (user_id, aktivitas, keterangan, created_at) VALUES (?, ?, ?, NOW())';
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'iss', $userId, $aktivitas, $keterangan);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return;
    }

    if (db_has_column('tb_log_aktivitas', 'id_user') && db_has_column('tb_log_aktivitas', 'waktu_aktivitas')) {
        $aktivitasFull = $keterangan !== '' ? ($aktivitas . ' - ' . $keterangan) : $aktivitas;
        $sql = 'INSERT INTO tb_log_aktivitas (id_user, aktivitas, waktu_aktivitas, created_at) VALUES (?, ?, NOW(), NOW())';
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'is', $userId, $aktivitasFull);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

/**
 * Mengambil tarif aktif berdasarkan jenis kendaraan.
 */
function get_tarif_by_kendaraan(string $jenisKendaraan): ?array
{
    $conn = db_connect();

    if (db_has_column('tb_tarif', 'tarif_dasar')) {
        $sql = 'SELECT id, jenis_kendaraan, tarif_dasar, durasi_dasar_jam, tarif_per_jam_tambahan FROM tb_tarif WHERE jenis_kendaraan = ? LIMIT 1';
    } else {
        $sql = 'SELECT id_tarif AS id, jenis_kendaraan, tarif_per_jam AS tarif_dasar, 1 AS durasi_dasar_jam, tarif_per_jam AS tarif_per_jam_tambahan FROM tb_tarif WHERE jenis_kendaraan = ? LIMIT 1';
    }

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $jenisKendaraan);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result) ?: null;
    mysqli_stmt_close($stmt);

    return $row;
}

/**
 * Mencari transaksi aktif berdasarkan plat nomor kendaraan.
 */
function find_active_transaction_by_plate(string $nomorPolisi): ?array
{
    $conn = db_connect();
    $areaPk = area_pk_column();

    if (db_has_column('tb_transaksi', 'nomor_polisi')) {
        $sql = 'SELECT t.id, t.nomor_polisi, t.jenis_kendaraan, t.area_parkir_id, t.waktu_masuk, t.status, a.nama_area
                FROM tb_transaksi t
                LEFT JOIN tb_area_parkir a ON a.' . $areaPk . ' = t.area_parkir_id
                WHERE t.nomor_polisi = ? AND t.waktu_keluar IS NULL
                ORDER BY t.waktu_masuk DESC
                LIMIT 1';
    } else {
        $sql = 'SELECT t.id AS id, t.plat_nomor AS nomor_polisi, t.jenis_kendaraan, t.id_area AS area_parkir_id, t.waktu_masuk, t.status, a.nama_area
                FROM tb_transaksi t
                LEFT JOIN tb_area_parkir a ON a.id = t.id_area
                WHERE t.plat_nomor = ? AND t.waktu_keluar IS NULL
                ORDER BY t.waktu_masuk DESC
                LIMIT 1';
    }

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $nomorPolisi);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result) ?: null;
    mysqli_stmt_close($stmt);

    return $row;
}

/**
 * Mengambil daftar transaksi aktif untuk pencarian checkout.
 */
function get_active_transactions(string $keyword = '', string $jenisKendaraan = ''): array
{
    $conn = db_connect();
    $areaPk = area_pk_column();
    $keyword = trim($keyword);
    $jenisKendaraan = trim($jenisKendaraan);

    $params = [];
    $types = '';

    if (db_has_column('tb_transaksi', 'nomor_polisi')) {
        $sql = 'SELECT t.id, t.nomor_polisi, t.jenis_kendaraan, t.waktu_masuk, t.area_parkir_id, a.nama_area
                FROM tb_transaksi t
                LEFT JOIN tb_area_parkir a ON a.' . $areaPk . ' = t.area_parkir_id
                WHERE t.waktu_keluar IS NULL';

        if ($keyword !== '') {
            $sql .= ' AND (t.nomor_polisi LIKE ? OR t.jenis_kendaraan LIKE ?)';
            $like = '%' . $keyword . '%';
            $params[] = $like;
            $params[] = $like;
            $types .= 'ss';
        }

        if ($jenisKendaraan !== '') {
            $sql .= ' AND t.jenis_kendaraan = ?';
            $params[] = $jenisKendaraan;
            $types .= 's';
        }

        $sql .= ' ORDER BY t.waktu_masuk ASC LIMIT 50';
    } else {
        $sql = 'SELECT t.id AS id, t.plat_nomor AS nomor_polisi, t.jenis_kendaraan, t.waktu_masuk, t.id_area AS area_parkir_id, a.nama_area
                FROM tb_transaksi t
                LEFT JOIN tb_area_parkir a ON a.' . $areaPk . ' = t.id_area
                WHERE t.waktu_keluar IS NULL';

        if ($keyword !== '') {
            $sql .= ' AND (k.plat_nomor LIKE ? OR k.jenis_kendaraan LIKE ?)';
            $like = '%' . $keyword . '%';
            $params[] = $like;
            $params[] = $like;
            $types .= 'ss';
        }

        if ($jenisKendaraan !== '') {
            $sql .= ' AND k.jenis_kendaraan = ?';
            $params[] = $jenisKendaraan;
            $types .= 's';
        }

        $sql .= ' ORDER BY t.waktu_masuk ASC LIMIT 50';
    }

    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    mysqli_stmt_close($stmt);

    return $rows;
}

/**
 * Menghitung durasi, tarif dasar, denda/tambahan, dan total bayar transaksi parkir.
 */
function calculate_parking_cost(string $waktuMasuk, string $waktuKeluar, array $tarif): array
{
    $masuk = new DateTime($waktuMasuk);
    $keluar = new DateTime($waktuKeluar);

    if ($keluar < $masuk) {
        $keluar = clone $masuk;
    }

    $selisihDetik = $keluar->getTimestamp() - $masuk->getTimestamp();
    $durasiMenit = (int) ceil($selisihDetik / 60);
    $durasiJam = (float) ($durasiMenit / 60);

    $durasiDasar = (int) $tarif['durasi_dasar_jam'];
    $tarifDasar = (float) $tarif['tarif_dasar'];
    $tarifTambahanPerJam = (float) $tarif['tarif_per_jam_tambahan'];

    $jamTambahan = max(0, (int) ceil($durasiJam - $durasiDasar));
    $dendaTambahan = $jamTambahan * $tarifTambahanPerJam;
    $totalBayar = $tarifDasar + $dendaTambahan;

    return [
        'durasi_menit' => max(1, $durasiMenit),
        'durasi_jam' => round(max(0.01, $durasiJam), 2),
        'jam_tambahan' => $jamTambahan,
        'tarif_dasar' => $tarifDasar,
        'denda' => $dendaTambahan,
        'total_bayar' => $totalBayar,
    ];
}

/**
 * Mengambil seri data kendaraan masuk untuk dashboard analitik.
 */
function get_vehicle_activity_series(string $periode = 'harian'): array
{
    $conn = db_connect();
    $periode = strtolower(trim($periode));

    $series = [];
    $labels = [];

    if ($periode === 'mingguan') {
        $start = new DateTimeImmutable('today -6 days');
        for ($i = 0; $i < 7; $i++) {
            $date = $start->modify('+' . $i . ' day');
            $key = $date->format('Y-m-d');
            $labels[$key] = $date->format('d M');
            $series[$key] = 0;
        }
        $query = 'SELECT DATE(waktu_masuk) AS bucket, COUNT(*) AS total
                  FROM tb_transaksi
                  WHERE waktu_masuk >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                  GROUP BY DATE(waktu_masuk)
                  ORDER BY DATE(waktu_masuk) ASC';
        $bucketField = 'bucket';
    } elseif ($periode === 'bulanan') {
        $start = new DateTimeImmutable('today -29 days');
        for ($i = 0; $i < 30; $i++) {
            $date = $start->modify('+' . $i . ' day');
            $key = $date->format('Y-m-d');
            $labels[$key] = $date->format('d M');
            $series[$key] = 0;
        }
        $query = 'SELECT DATE(waktu_masuk) AS bucket, COUNT(*) AS total
                  FROM tb_transaksi
                  WHERE waktu_masuk >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
                  GROUP BY DATE(waktu_masuk)
                  ORDER BY DATE(waktu_masuk) ASC';
        $bucketField = 'bucket';
    } elseif ($periode === 'tahunan') {
        $start = new DateTimeImmutable('first day of this month -11 months');
        for ($i = 0; $i < 12; $i++) {
            $date = $start->modify('+' . $i . ' month');
            $key = $date->format('Y-m');
            $labels[$key] = $date->format('M Y');
            $series[$key] = 0;
        }
        $query = 'SELECT DATE_FORMAT(waktu_masuk, "%Y-%m") AS bucket, COUNT(*) AS total
                  FROM tb_transaksi
                  WHERE waktu_masuk >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 11 MONTH), "%Y-%m-01")
                  GROUP BY DATE_FORMAT(waktu_masuk, "%Y-%m")
                  ORDER BY DATE_FORMAT(waktu_masuk, "%Y-%m") ASC';
        $bucketField = 'bucket';
    } else {
        $periode = 'harian';
        for ($i = 0; $i < 24; $i++) {
            $key = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $labels[$key] = $key . ':00';
            $series[$key] = 0;
        }
        $query = 'SELECT LPAD(HOUR(waktu_masuk), 2, "0") AS bucket, COUNT(*) AS total
                  FROM tb_transaksi
                  WHERE DATE(waktu_masuk) = CURDATE()
                  GROUP BY HOUR(waktu_masuk)
                  ORDER BY HOUR(waktu_masuk) ASC';
        $bucketField = 'bucket';
    }

    $result = mysqli_query($conn, $query);
    while ($row = mysqli_fetch_assoc($result)) {
        $bucket = (string) ($row[$bucketField] ?? '');
        if ($bucket !== '' && array_key_exists($bucket, $series)) {
            $series[$bucket] = (int) $row['total'];
        }
    }

    $peakKey = null;
    $peakValue = 0;
    $total = 0;
    foreach ($series as $key => $value) {
        $total += $value;
        if ($value >= $peakValue) {
            $peakValue = $value;
            $peakKey = $key;
        }
    }

    $labelList = [];
    $valueList = [];
    foreach ($series as $key => $value) {
        $labelList[] = $labels[$key] ?? $key;
        $valueList[] = $value;
    }

    return [
        'labels' => $labelList,
        'values' => $valueList,
        'peak_label' => $peakKey !== null ? ($labels[$peakKey] ?? $peakKey) : '-',
        'peak_value' => $peakValue,
        'total' => $total,
        'periode' => $periode,
    ];
}

/**
 * Mengambil seri pendapatan untuk dashboard analitik.
 */
function get_revenue_activity_series(string $periode = 'harian'): array
{
    $conn = db_connect();
    $periode = strtolower(trim($periode));
    $totalColumn = db_has_column('tb_transaksi', 'total_bayar') ? 'total_bayar' : 'biaya_total';

    $series = [];
    $labels = [];

    if ($periode === 'mingguan') {
        $start = new DateTimeImmutable('today -6 days');
        for ($i = 0; $i < 7; $i++) {
            $date = $start->modify('+' . $i . ' day');
            $key = $date->format('Y-m-d');
            $labels[$key] = $date->format('d M');
            $series[$key] = 0;
        }
        $query = 'SELECT DATE(waktu_keluar) AS bucket, COALESCE(SUM(' . $totalColumn . '), 0) AS total
                  FROM tb_transaksi
                  WHERE waktu_keluar IS NOT NULL
                    AND waktu_keluar >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                  GROUP BY DATE(waktu_keluar)
                  ORDER BY DATE(waktu_keluar) ASC';
        $bucketField = 'bucket';
    } elseif ($periode === 'bulanan') {
        $start = new DateTimeImmutable('today -29 days');
        for ($i = 0; $i < 30; $i++) {
            $date = $start->modify('+' . $i . ' day');
            $key = $date->format('Y-m-d');
            $labels[$key] = $date->format('d M');
            $series[$key] = 0;
        }
        $query = 'SELECT DATE(waktu_keluar) AS bucket, COALESCE(SUM(' . $totalColumn . '), 0) AS total
                  FROM tb_transaksi
                  WHERE waktu_keluar IS NOT NULL
                    AND waktu_keluar >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
                  GROUP BY DATE(waktu_keluar)
                  ORDER BY DATE(waktu_keluar) ASC';
        $bucketField = 'bucket';
    } elseif ($periode === 'tahunan') {
        $start = new DateTimeImmutable('first day of this month -11 months');
        for ($i = 0; $i < 12; $i++) {
            $date = $start->modify('+' . $i . ' month');
            $key = $date->format('Y-m');
            $labels[$key] = $date->format('M Y');
            $series[$key] = 0;
        }
        $query = 'SELECT DATE_FORMAT(waktu_keluar, "%Y-%m") AS bucket, COALESCE(SUM(' . $totalColumn . '), 0) AS total
                  FROM tb_transaksi
                  WHERE waktu_keluar IS NOT NULL
                    AND waktu_keluar >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 11 MONTH), "%Y-%m-01")
                  GROUP BY DATE_FORMAT(waktu_keluar, "%Y-%m")
                  ORDER BY DATE_FORMAT(waktu_keluar, "%Y-%m") ASC';
        $bucketField = 'bucket';
    } else {
        $periode = 'harian';
        for ($i = 0; $i < 24; $i++) {
            $key = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $labels[$key] = $key . ':00';
            $series[$key] = 0;
        }
        $query = 'SELECT LPAD(HOUR(waktu_keluar), 2, "0") AS bucket, COALESCE(SUM(' . $totalColumn . '), 0) AS total
                  FROM tb_transaksi
                  WHERE waktu_keluar IS NOT NULL
                    AND DATE(waktu_keluar) = CURDATE()
                  GROUP BY HOUR(waktu_keluar)
                  ORDER BY HOUR(waktu_keluar) ASC';
        $bucketField = 'bucket';
    }

    $result = mysqli_query($conn, $query);
    while ($row = mysqli_fetch_assoc($result)) {
        $bucket = (string) ($row[$bucketField] ?? '');
        if ($bucket !== '' && array_key_exists($bucket, $series)) {
            $series[$bucket] = (float) $row['total'];
        }
    }

    $peakKey = null;
    $peakValue = 0;
    $total = 0;
    foreach ($series as $key => $value) {
        $total += $value;
        if ($value >= $peakValue) {
            $peakValue = $value;
            $peakKey = $key;
        }
    }

    $labelList = [];
    $valueList = [];
    foreach ($series as $key => $value) {
        $labelList[] = $labels[$key] ?? $key;
        $valueList[] = $value;
    }

    return [
        'labels' => $labelList,
        'values' => $valueList,
        'peak_label' => $peakKey !== null ? ($labels[$peakKey] ?? $peakKey) : '-',
        'peak_value' => $peakValue,
        'total' => $total,
        'average' => count($valueList) > 0 ? round($total / count($valueList), 2) : 0,
        'periode' => $periode,
    ];
}

/**
 * Menghitung sisa slot parkir berdasarkan total kapasitas area dan kendaraan aktif.
 */
function get_slot_summary(): array
{
    $conn = db_connect();

    $kapasitasResult = mysqli_query($conn, 'SELECT COALESCE(SUM(kapasitas), 0) AS total_kapasitas FROM tb_area_parkir');
    $kapasitasRow = mysqli_fetch_assoc($kapasitasResult);
    $totalKapasitas = (int) ($kapasitasRow['total_kapasitas'] ?? 0);

    if (db_has_column('tb_transaksi', 'waktu_keluar')) {
        $aktifResult = mysqli_query($conn, 'SELECT COUNT(*) AS total_aktif FROM tb_transaksi WHERE waktu_keluar IS NULL');
        $aktifRow = mysqli_fetch_assoc($aktifResult);
        $totalAktif = (int) ($aktifRow['total_aktif'] ?? 0);
    } elseif (db_has_column('tb_area_parkir', 'terisi')) {
        $terisiResult = mysqli_query($conn, 'SELECT COALESCE(SUM(terisi), 0) AS total_aktif FROM tb_area_parkir');
        $terisiRow = mysqli_fetch_assoc($terisiResult);
        $totalAktif = (int) ($terisiRow['total_aktif'] ?? 0);
    } else {
        $totalAktif = 0;
    }

    $sisaSlot = max(0, $totalKapasitas - $totalAktif);

    return [
        'total_kapasitas' => $totalKapasitas,
        'terisi' => $totalAktif,
        'sisa' => $sisaSlot,
    ];
}

/**
 * Mengambil statistik ringkas untuk dashboard peran Admin/Petugas/Owner.
 */
function get_dashboard_stats(): array
{
    $conn = db_connect();

    $transaksiHariIniResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM tb_transaksi WHERE DATE(waktu_masuk) = CURDATE()");
    $transaksiHariIni = (int) (mysqli_fetch_assoc($transaksiHariIniResult)['total'] ?? 0);

    if (db_has_column('tb_transaksi', 'total_bayar')) {
        $pendapatanHariIniResult = mysqli_query($conn, "SELECT COALESCE(SUM(total_bayar), 0) AS total FROM tb_transaksi WHERE DATE(waktu_keluar) = CURDATE() AND waktu_keluar IS NOT NULL");
    } else {
        $pendapatanHariIniResult = mysqli_query($conn, "SELECT COALESCE(SUM(biaya_total), 0) AS total FROM tb_transaksi WHERE DATE(waktu_keluar) = CURDATE() AND waktu_keluar IS NOT NULL");
    }
    $pendapatanHariIni = (float) (mysqli_fetch_assoc($pendapatanHariIniResult)['total'] ?? 0);

    $slot = get_slot_summary();

    return [
        'transaksi_hari_ini' => $transaksiHariIni,
        'pendapatan_hari_ini' => $pendapatanHariIni,
        'slot' => $slot,
    ];
}

/**
 * Format angka rupiah agar konsisten untuk tampilan UI.
 */
function rupiah(float $angka): string
{
    return 'Rp ' . number_format($angka, 0, ',', '.');
}
