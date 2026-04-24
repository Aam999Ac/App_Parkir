<?php
require_once 'bootstrap.php';
$conn = db_connect();
echo "=== Checking tb_area_parkir structure ===\n";
$result = mysqli_query($conn, 'DESCRIBE tb_area_parkir');
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        echo $row['Field'] . " (" . $row['Type'] . ")\n";
    }
} else {
    echo "Error: " . mysqli_error($conn);
}
?>