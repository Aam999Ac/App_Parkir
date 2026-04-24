<?php
require_once 'bootstrap.php';
$conn = db_connect();
if ($conn) {
    echo "✅ Database connected successfully\n";

    // Test table existence
    $tables = ['tb_kendaraan', 'tb_transaksi', 'tb_area_parkir', 'tb_tarif', 'tb_user', 'tb_log_aktivitas'];
    $result = mysqli_query($conn, "SELECT table_name FROM information_schema.tables WHERE table_schema='db_parkir'");
    $existing = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $existing[] = $row['table_name'];
    }
    foreach ($tables as $t) {
        echo in_array($t, $existing) ? "✅ $t" : "❌ $t";
        echo "\n";
    }

    // Test column names in key tables
    echo "\n✅ Column checks:\n";
    $result = mysqli_query($conn, "DESCRIBE tb_kendaraan");
    $cols = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $cols[] = $row['Field'];
    }
    echo "tb_kendaraan has 'id': " . (in_array('id', $cols) ? "✅" : "❌") . "\n";

    $result = mysqli_query($conn, "DESCRIBE tb_transaksi");
    $cols = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $cols[] = $row['Field'];
    }
    echo "tb_transaksi has 'id_kendaraan': " . (in_array('id_kendaraan', $cols) ? "✅" : "❌") . "\n";
} else {
    echo "❌ Database connection failed\n";
}
?>