<?php
/**
 * Caching System - Reduce Database Load
 * 
 * Implementasi simple file-based caching untuk data yang jarang berubah.
 * Ideal untuk tarif, area configuration, dan data statis lainnya.
 */
require_once __DIR__ . '/../config/config.php';

// Cache directory
const CACHE_DIR = __DIR__ . '/../../cache';

// Default cache duration (dalam detik)
const DEFAULT_CACHE_TTL = 3600; // 1 hour

// Ensure cache directory exists
if (!is_dir(CACHE_DIR)) {
    @mkdir(CACHE_DIR, 0755, true);
}

/**
 * Get cache key filename
 * 
 * @param string $key Cache key
 * @return string Absolute path to cache file
 */
function get_cache_path(string $key): string
{
    $filename = md5($key) . '.cache';
    return CACHE_DIR . '/' . $filename;
}

/**
 * Get value dari cache
 * 
 * @param string $key Cache key
 * @param mixed $default Default value jika cache tidak ada atau expired
 * @return mixed Cached value atau default value
 */
function cache_get(string $key, mixed $default = null): mixed
{
    $path = get_cache_path($key);

    // Check apakah cache file ada
    if (!file_exists($path)) {
        return $default;
    }

    // Check apakah cache sudah expired
    $cache = json_decode(file_get_contents($path), true);

    if (!$cache || time() > ($cache['expires_at'] ?? 0)) {
        unlink($path);
        return $default;
    }

    return $cache['value'] ?? $default;
}

/**
 * Set value ke cache
 * 
 * @param string $key Cache key
 * @param mixed $value Value untuk di-cache
 * @param int $ttl Time to live dalam detik (default 1 jam)
 * @return bool Success status
 */
function cache_set(string $key, mixed $value, int $ttl = DEFAULT_CACHE_TTL): bool
{
    $path = get_cache_path($key);

    $cacheData = [
        'key' => $key,
        'value' => $value,
        'created_at' => time(),
        'expires_at' => time() + $ttl,
    ];

    $result = file_put_contents($path, json_encode($cacheData, JSON_UNESCAPED_UNICODE));
    return $result !== false;
}

/**
 * Check apakah cache key ada dan belum expired
 * 
 * @param string $key Cache key
 * @return bool
 */
function cache_exists(string $key): bool
{
    $path = get_cache_path($key);

    if (!file_exists($path)) {
        return false;
    }

    $cache = json_decode(file_get_contents($path), true);
    return $cache && time() <= ($cache['expires_at'] ?? 0);
}

/**
 * Delete specific cache key
 * 
 * @param string $key Cache key
 * @return bool Success status
 */
function cache_delete(string $key): bool
{
    $path = get_cache_path($key);

    if (file_exists($path)) {
        return unlink($path);
    }

    return true;
}

/**
 * Delete semua cache (flush cache)
 * 
 * @return int Jumlah file cache yang dihapus
 */
function cache_flush(): int
{
    $files = glob(CACHE_DIR . '/*.cache');
    $count = 0;

    foreach ($files as $file) {
        if (is_file($file) && unlink($file)) {
            $count++;
        }
    }

    return $count;
}

/**
 * Get cache statistics
 * 
 * @return array ['total_files' => int, 'total_size' => int, 'expired' => int]
 */
function cache_stats(): array
{
    $files = glob(CACHE_DIR . '/*.cache');
    $stats = [
        'total_files' => count($files),
        'total_size' => 0,
        'expired' => 0,
    ];

    foreach ($files as $file) {
        $stats['total_size'] += filesize($file);

        $cache = json_decode(file_get_contents($file), true);
        if (!$cache || time() > ($cache['expires_at'] ?? 0)) {
            $stats['expired']++;
        }
    }

    return $stats;
}

/**
 * Clean expired cache files
 * 
 * @return int Jumlah cache yang dihapus
 */
function cache_cleanup(): int
{
    $files = glob(CACHE_DIR . '/*.cache');
    $deleted = 0;

    foreach ($files as $file) {
        $cache = json_decode(file_get_contents($file), true);

        if (!$cache || time() > ($cache['expires_at'] ?? 0)) {
            if (unlink($file)) {
                $deleted++;
            }
        }
    }

    return $deleted;
}

/**
 * Cache tarif data
 * 
 * @param bool $refresh Force refresh from database
 * @return array Array of tarif data
 */
function cache_get_tarif_all(bool $refresh = false): array
{
    $cacheKey = 'tarif_all';

    if (!$refresh && cache_exists($cacheKey)) {
        return cache_get($cacheKey, []);
    }

    // Fetch dari database
    $conn = db_connect();
    $sql = "SELECT id, jenis_kendaraan, tarif_dasar, durasi_dasar_jam, tarif_per_jam_tambahan
            FROM tb_tarif
            ORDER BY jenis_kendaraan";

    $result = mysqli_query($conn, $sql);
    $tarif = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $tarif[$row['jenis_kendaraan']] = $row;
    }

    // Cache selama 1 hari (tarif biasanya tidak sering berubah)
    cache_set($cacheKey, $tarif, 86400);

    return $tarif;
}

/**
 * Cache single tarif by jenis kendaraan
 * 
 * @param string $jenisKendaraan Jenis kendaraan
 * @param bool $refresh Force refresh
 * @return array|null Tarif data atau null
 */
function cache_get_tarif(string $jenisKendaraan, bool $refresh = false): ?array
{
    $cacheKey = 'tarif_' . md5($jenisKendaraan);

    if (!$refresh && cache_exists($cacheKey)) {
        return cache_get($cacheKey);
    }

    // Fetch dari database
    $tarif = get_tarif_by_kendaraan($jenisKendaraan);

    if ($tarif) {
        // Cache selama 1 hari
        cache_set($cacheKey, $tarif, 86400);
    }

    return $tarif;
}

/**
 * Cache area data
 * 
 * @param bool $refresh Force refresh
 * @return array Array of area data
 */
function cache_get_areas(bool $refresh = false): array
{
    $cacheKey = 'areas_all';

    if (!$refresh && cache_exists($cacheKey)) {
        return cache_get($cacheKey, []);
    }

    // Fetch dari database
    $conn = db_connect();
    $areaColumnId = area_pk_column();

    $sql = "SELECT {$areaColumnId} AS id, nama_area, jenis_kendaraan, total_slot, slot_terisi
            FROM tb_area_parkir
            ORDER BY {$areaColumnId}";

    $result = mysqli_query($conn, $sql);
    $areas = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $areas[] = $row;
    }

    // Cache selama 30 menit (area status berubah lebih sering)
    cache_set($cacheKey, $areas, 1800);

    return $areas;
}

/**
 * Cache area status (slot kosong per area)
 * 
 * @param bool $refresh Force refresh
 * @return array Array dengan area slot info
 */
function cache_get_area_status(bool $refresh = false): array
{
    $cacheKey = 'area_status';

    if (!$refresh && cache_exists($cacheKey)) {
        return cache_get($cacheKey, []);
    }

    $conn = db_connect();
    $areaColumnId = area_pk_column();

    $sql = "SELECT {$areaColumnId} AS id, nama_area, jenis_kendaraan, 
            total_slot, slot_terisi, (total_slot - slot_terisi) AS slot_kosong,
            ROUND((slot_terisi / total_slot) * 100, 1) AS utilization
            FROM tb_area_parkir
            ORDER BY {$areaColumnId}";

    $result = mysqli_query($conn, $sql);
    $status = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $status[] = $row;
    }

    // Cache selama 5 menit (status berubah cepat saat ada traffic)
    cache_set($cacheKey, $status, 300);

    return $status;
}

/**
 * Invalidate cache ketika ada perubahan data
 * 
 * @param string $type Type cache yang di-invalidate (tarif, area, all)
 * @return int Jumlah cache yang di-delete
 */
function cache_invalidate(string $type = 'all'): int
{
    $deleted = 0;

    if (in_array($type, ['tarif', 'all'])) {
        $deleted += cache_delete('tarif_all') ? 1 : 0;
        // Delete all tarif_* cache keys
        $files = glob(CACHE_DIR . '/*.cache');
        foreach ($files as $file) {
            if (strpos($file, 'tarif_') !== false) {
                $deleted += unlink($file) ? 1 : 0;
            }
        }
    }

    if (in_array($type, ['area', 'all'])) {
        $deleted += cache_delete('areas_all') ? 1 : 0;
        $deleted += cache_delete('area_status') ? 1 : 0;
    }

    return $deleted;
}

/**
 * Get atau set cache dengan callback
 * Jika cache ada, return cached value.
 * Jika tidak, execute callback, cache hasilnya, lalu return.
 * 
 * @param string $key Cache key
 * @param callable $callback Function yang return value untuk di-cache
 * @param int $ttl Cache TTL dalam detik
 * @return mixed Cached value atau hasil dari callback
 */
function cache_remember(string $key, callable $callback, int $ttl = DEFAULT_CACHE_TTL): mixed
{
    if (cache_exists($key)) {
        return cache_get($key);
    }

    $value = $callback();
    cache_set($key, $value, $ttl);

    return $value;
}
