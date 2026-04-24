<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();

header('Content-Type: application/json; charset=UTF-8');

$periode = strtolower(trim((string) ($_GET['periode'] ?? 'harian')));
if (!in_array($periode, ['harian', 'mingguan', 'bulanan', 'tahunan'], true)) {
    $periode = 'harian';
}

$stats = get_dashboard_stats();
$vehicleSeries = get_vehicle_activity_series($periode);
$revenueSeries = get_revenue_activity_series($periode);

echo json_encode([
    'success' => true,
    'stats' => [
        'transaksi_hari_ini' => $stats['transaksi_hari_ini'],
        'pendapatan_hari_ini' => $stats['pendapatan_hari_ini'],
        'slot' => $stats['slot'],
    ],
    'vehicle' => $vehicleSeries,
    'revenue' => $revenueSeries,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);