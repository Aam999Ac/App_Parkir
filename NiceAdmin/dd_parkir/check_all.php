<?php
require_once 'bootstrap.php';
$conn = db_connect();
echo "=== tb_kendaraan ===\n";
$result = mysqli_query($conn, 'DESCRIBE tb_kendaraan');
while ($row = mysqli_fetch_assoc($result)) {
    echo $row['Field'] . "\n";
}
?>