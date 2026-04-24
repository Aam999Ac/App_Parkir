<?php
/**
 * Algorithm Helper - Smart Area Assignment & Logic
 * 
 * Implementasi algoritma optimasi termasuk:
 * - Round-robin area assignment (distribusi merata)
 * - Least-used area selection (meminimalkan overload)
 * - Smart slot forecasting
 */
require_once __DIR__ . '/../config/config.php';

/**
 * Assign area untuk kendaraan menggunakan ROUND-ROBIN algorithm
 * 
 * Distribusi kendaraan merata ke semua area dengan slot kosong.
 * Menggunakan last_used_area untuk track area yang terakhir digunakan.
 * 
 * @param string $jenisKendaraan Jenis kendaraan (Motor, Mobil, Truk, Bus)
 * @return array|null ['id' => int, 'nama_area' => string, 'slot_kosong' => int] atau null jika tidak ada area kosong
 */
function assign_area_round_robin(string $jenisKendaraan): ?array
{
    $conn = db_connect();
    $areaColumnId = area_pk_column();

    // Get all available areas untuk jenis kendaraan
    $sql = "SELECT {$areaColumnId} AS id, nama_area, total_slot, slot_terisi,
            (total_slot - slot_terisi) AS slot_kosong
            FROM tb_area_parkir
            WHERE jenis_kendaraan = ? AND slot_terisi < total_slot
            ORDER BY {$areaColumnId} ASC";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $jenisKendaraan);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $availableAreas = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);

    if (empty($availableAreas)) {
        return null; // Tidak ada area yang tersedia
    }

    // Get last used area dari session/cache
    $sessionKey = 'last_area_' . md5($jenisKendaraan);
    $lastAreaId = $_SESSION[$sessionKey] ?? null;

    // Cari area dengan index lebih tinggi dari last_used_area
    $selectedArea = null;

    if ($lastAreaId) {
        foreach ($availableAreas as $area) {
            if ($area['id'] > $lastAreaId) {
                $selectedArea = $area;
                break;
            }
        }
    }

    // Jika tidak ada area dengan index lebih tinggi, mulai dari awal (round-robin)
    if (!$selectedArea) {
        $selectedArea = $availableAreas[0];
    }

    // Simpan area yang dipilih sebagai last_used
    $_SESSION[$sessionKey] = $selectedArea['id'];

    return [
        'id' => (int) $selectedArea['id'],
        'nama_area' => $selectedArea['nama_area'],
        'slot_kosong' => (int) $selectedArea['slot_kosong'],
        'utilization' => round((int) $selectedArea['slot_terisi'] / (int) $selectedArea['total_slot'] * 100, 1),
    ];
}

/**
 * Assign area menggunakan LEAST-USED algorithm
 * 
 * Pilih area dengan slot kosong terbanyak (paling sepi).
 * Ideal untuk mencegah overload pada area tertentu.
 * 
 * @param string $jenisKendaraan Jenis kendaraan
 * @return array|null Array area info atau null jika tidak ada slot
 */
function assign_area_least_used(string $jenisKendaraan): ?array
{
    $conn = db_connect();
    $areaColumnId = area_pk_column();

    // Get area dengan slot kosong terbanyak
    $sql = "SELECT {$areaColumnId} AS id, nama_area, total_slot, slot_terisi,
            (total_slot - slot_terisi) AS slot_kosong
            FROM tb_area_parkir
            WHERE jenis_kendaraan = ? AND slot_terisi < total_slot
            ORDER BY slot_kosong DESC
            LIMIT 1";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $jenisKendaraan);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $area = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if (!$area) {
        return null;
    }

    return [
        'id' => (int) $area['id'],
        'nama_area' => $area['nama_area'],
        'slot_kosong' => (int) $area['slot_kosong'],
        'utilization' => round((int) $area['slot_terisi'] / (int) $area['total_slot'] * 100, 1),
    ];
}

/**
 * Assign area menggunakan BALANCED LOAD algorithm
 * 
 * Pilih area dengan utilization terendah.
 * Lebih sophisticated dibanding least_used.
 * 
 * @param string $jenisKendaraan Jenis kendaraan
 * @return array|null Array area info atau null jika tidak ada slot
 */
function assign_area_balanced(string $jenisKendaraan): ?array
{
    $conn = db_connect();
    $areaColumnId = area_pk_column();

    // Get area dengan utilization terendah
    $sql = "SELECT {$areaColumnId} AS id, nama_area, total_slot, slot_terisi,
            (total_slot - slot_terisi) AS slot_kosong,
            ROUND((slot_terisi / total_slot) * 100, 1) AS utilization
            FROM tb_area_parkir
            WHERE jenis_kendaraan = ? AND slot_terisi < total_slot
            ORDER BY utilization ASC, slot_kosong DESC
            LIMIT 1";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $jenisKendaraan);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $area = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if (!$area) {
        return null;
    }

    return [
        'id' => (int) $area['id'],
        'nama_area' => $area['nama_area'],
        'slot_kosong' => (int) $area['slot_kosong'],
        'utilization' => (float) $area['utilization'],
    ];
}

/**
 * Wrapper function untuk choose assignment algorithm
 * 
 * @param string $jenisKendaraan Jenis kendaraan
 * @param string $algorithm Algorithm type: 'round-robin', 'least-used', 'balanced'
 * @return array|null Array area info
 */
function assign_area(string $jenisKendaraan, string $algorithm = 'balanced'): ?array
{
    return match (strtolower($algorithm)) {
        'round-robin' => assign_area_round_robin($jenisKendaraan),
        'least-used' => assign_area_least_used($jenisKendaraan),
        'balanced' => assign_area_balanced($jenisKendaraan),
        default => assign_area_balanced($jenisKendaraan),
    };
}

/**
 * Check apakah ada duplicate check-in untuk plat nomor
 * 
 * @param string $platNomor Nomor plat kendaraan
 * @return bool True jika ada transaksi masuk yang belum selesai
 */
function has_active_checkin(string $platNomor): bool
{
    $conn = db_connect();

    // Check apakah ada transaksi dengan status 'masuk' dan belum ada keluar
    $sql = "SELECT 1 FROM tb_transaksi
            WHERE plat_nomor = ? AND status = 'masuk' AND waktu_keluar IS NULL
            LIMIT 1";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $platNomor);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $exists = mysqli_fetch_assoc($result) !== null;
    mysqli_stmt_close($stmt);

    return $exists;
}

/**
 * Check apakah checkout tanpa check-in sebelumnya (orphan checkout)
 * 
 * @param string $platNomor Nomor plat kendaraan
 * @return bool True jika tidak ada transaksi masuk
 */
function is_orphan_checkout(string $platNomor): bool
{
    return !has_active_checkin($platNomor);
}

/**
 * Get info kendaraan yang sedang parkir
 * 
 * @param string $platNomor Nomor plat
 * @return array|null Array with vehicle info atau null
 */
function get_active_parking(string $platNomor): ?array
{
    $conn = db_connect();
    $areaColumnId = area_pk_column();

    $sql = "SELECT t.id, t.plat_nomor, t.jenis_kendaraan, t.waktu_masuk,
            a.nama_area, a.{$areaColumnId} AS area_id,
            TIMESTAMPDIFF(MINUTE, t.waktu_masuk, NOW()) AS durasi_menit
            FROM tb_transaksi t
            LEFT JOIN tb_area_parkir a ON a.{$areaColumnId} = t.id_area
            WHERE t.plat_nomor = ? AND t.status = 'masuk' AND t.waktu_keluar IS NULL
            LIMIT 1";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $platNomor);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $parking = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    return $parking ?: null;
}

/**
 * Check apakah kendaraan overstay (parkir terlalu lama)
 * 
 * @param string $platNomor Nomor plat
 * @param int $maxHours Maximum jam parkir sebelum dianggap overstay
 * @return bool True jika overstay
 */
function is_overstay(string $platNomor, int $maxHours = 24): bool
{
    $parking = get_active_parking($platNomor);

    if (!$parking) {
        return false;
    }

    $durasiJam = $parking['durasi_menit'] / 60;
    return $durasiJam > $maxHours;
}

/**
 * Forecast slot availability per area
 * 
 * @param string $jenisKendaraan Jenis kendaraan
 * @return array Array of areas dengan forecast data
 */
function forecast_slot_availability(string $jenisKendaraan): array
{
    $conn = db_connect();
    $areaColumnId = area_pk_column();

    // Get current status
    $sql = "SELECT {$areaColumnId} AS id, nama_area, total_slot, slot_terisi,
            (total_slot - slot_terisi) AS slot_kosong,
            ROUND((slot_terisi / total_slot) * 100, 1) AS utilization
            FROM tb_area_parkir
            WHERE jenis_kendaraan = ?
            ORDER BY utilization ASC";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $jenisKendaraan);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $areas = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);

    // Estimate average checkout per area (dari data historis 1 jam terakhir)
    foreach ($areas as &$area) {
        $checkoutSql = "SELECT COUNT(*) AS checkout_count FROM tb_transaksi
                       WHERE id_area = ? AND status = 'keluar'
                       AND waktu_keluar >= DATE_SUB(NOW(), INTERVAL 1 HOUR)";

        $stmt = mysqli_prepare($conn, $checkoutSql);
        mysqli_stmt_bind_param($stmt, 'i', $area['id']);
        mysqli_stmt_execute($stmt);
        $checkoutResult = mysqli_stmt_get_result($stmt);
        $checkoutData = mysqli_fetch_assoc($checkoutResult);
        mysqli_stmt_close($stmt);

        $area['forecast_available_1h'] = (int) $area['slot_kosong'] + ((int) $checkoutData['checkout_count']);
    }

    return $areas;
}

/**
 * Get area congestion level (1-5 scale)
 * 
 * @param int $areaId Area ID
 * @return int Congestion level 1-5 (1=not congested, 5=full)
 */
function get_area_congestion_level(int $areaId): int
{
    $conn = db_connect();

    $sql = "SELECT 
            total_slot, slot_terisi,
            ROUND((slot_terisi / total_slot) * 100, 0) AS utilization
            FROM tb_area_parkir
            WHERE id = ?
            LIMIT 1";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $areaId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $area = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if (!$area) {
        return 0;
    }

    $utilization = (float) $area['utilization'];

    return match (true) {
        $utilization <= 20 => 1, // Sangat sepi
        $utilization <= 40 => 2, // Sepi
        $utilization <= 60 => 3, // Normal
        $utilization <= 80 => 4, // Ramai
        default => 5, // Penuh
    };
}
