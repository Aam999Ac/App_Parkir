<?php
require_once __DIR__ . '/../bootstrap.php';
require_roles(['Admin', 'Petugas']);

header('Content-Type: application/json; charset=UTF-8');

$keyword = trim((string) ($_GET['query'] ?? ''));
$jenis = trim((string) ($_GET['jenis'] ?? ''));

$rows = get_active_transactions($keyword, $jenis);

echo json_encode([
    'success' => true,
    'data' => array_map(static function (array $row): array {
        return [
            'id' => (int) $row['id'],
            'nomor_polisi' => (string) $row['nomor_polisi'],
            'jenis_kendaraan' => (string) $row['jenis_kendaraan'],
            'waktu_masuk' => (string) $row['waktu_masuk'],
            'area_parkir_id' => (int) ($row['area_parkir_id'] ?? 0),
            'nama_area' => (string) ($row['nama_area'] ?? '-'),
        ];
    }, $rows),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);