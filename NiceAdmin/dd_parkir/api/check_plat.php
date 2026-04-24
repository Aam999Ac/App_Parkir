<?php
require_once __DIR__ . '/../bootstrap.php';

// Set JSON response header
header('Content-Type: application/json');

$response = ['available' => false];

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['plat'])) {
    $plat = strtoupper(trim($_GET['plat']));

    if (strlen($plat) < 3) {
        echo json_encode($response);
        exit;
    }

    $conn = db_connect();
    $sql = "SELECT id FROM tb_kendaraan WHERE plat_nomor = ? LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $plat);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    // Jika tidak ada record, plat tersedia
    if (!mysqli_fetch_assoc($result)) {
        $response['available'] = true;
    }

    mysqli_stmt_close($stmt);
}

echo json_encode($response);
exit;
