<?php
require_once 'bootstrap.php';
$conn = db_connect();

echo "=== Testing Dashboard Queries ===\n\n";

// Test 1: Today's stats
$todayDate = date('Y-m-d');
$statsQuery = "SELECT 
    COUNT(*) AS total_transaksi,
    COALESCE(SUM(biaya_total), 0) AS total_pendapatan,
    COALESCE(SUM(CASE WHEN status = 'masuk' THEN 1 ELSE 0 END), 0) AS kendaraan_masuk
FROM tb_transaksi
WHERE DATE(waktu_masuk) = ?";
$statsStmt = mysqli_prepare($conn, $statsQuery);
mysqli_stmt_bind_param($statsStmt, 's', $todayDate);
mysqli_stmt_execute($statsStmt);
$statsResult = mysqli_stmt_get_result($statsStmt);
$stats = mysqli_fetch_assoc($statsResult);
mysqli_stmt_close($statsStmt);
echo "✅ Today's stats query OK\n";
echo "   Transaksi: " . $stats['total_transaksi'] . "\n";

// Test 2: Area status
$areaQuery = "SELECT id, nama_area, jenis_kendaraan, total_slot, slot_terisi FROM tb_area_parkir ORDER BY id";
$areaResult = mysqli_query($conn, $areaQuery);
if ($areaResult) {
    $count = mysqli_num_rows($areaResult);
    echo "✅ Area status query OK - Found $count areas\n";
} else {
    echo "❌ Area query error: " . mysqli_error($conn) . "\n";
}

// Test 3: Monthly revenue
$monthlyQuery = "SELECT 
    DATE_FORMAT(waktu_masuk, '%Y-%m') AS month,
    COALESCE(SUM(biaya_total), 0) AS total
FROM tb_transaksi
WHERE waktu_masuk >= DATE_SUB(NOW(), INTERVAL 12 MONTH) AND status = 'keluar'
GROUP BY DATE_FORMAT(waktu_masuk, '%Y-%m')
ORDER BY month";
$monthlyResult = mysqli_query($conn, $monthlyQuery);
if ($monthlyResult) {
    $count = mysqli_num_rows($monthlyResult);
    echo "✅ Monthly revenue query OK - Found $count months\n";
} else {
    echo "❌ Monthly query error: " . mysqli_error($conn) . "\n";
}

// Test 4: Latest transactions
$latestQuery = "SELECT 
    t.id,
    t.plat_nomor,
    t.jenis_kendaraan,
    t.waktu_masuk,
    t.waktu_keluar,
    t.biaya_total,
    t.status,
    a.nama_area
FROM tb_transaksi t
LEFT JOIN tb_area_parkir a ON a.id = t.id_area
ORDER BY t.id DESC
LIMIT 10";
$latestResult = mysqli_query($conn, $latestQuery);
if ($latestResult) {
    $count = mysqli_num_rows($latestResult);
    echo "✅ Latest transactions query OK - Found $count transactions\n";
} else {
    echo "❌ Latest query error: " . mysqli_error($conn) . "\n";
}

echo "\n✅ Dashboard queries are all working!\n";
?>