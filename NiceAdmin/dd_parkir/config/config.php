<?php
/**
 * Konfigurasi utama aplikasi dan koneksi database.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

const APP_NAME = 'DD_PARKIR';
const APP_BASE_URL = '/parkir/NiceAdmin/dd_parkir';
const ASSET_BASE_URL = '/parkir/NiceAdmin/assets';

const DB_HOST = '127.0.0.1';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'db_parkir';
const DB_FALLBACK_NAME = 'db_parkir';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/**
 * Membuat satu koneksi MySQLi yang dipakai ulang oleh seluruh modul.
 */
function db_connect(): mysqli
{
    static $conn = null;

    if ($conn instanceof mysqli) {
        return $conn;
    }

    try {
        $conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    } catch (mysqli_sql_exception $e) {
        $conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_FALLBACK_NAME);
    }
    mysqli_set_charset($conn, 'utf8mb4');

    return $conn;
}
