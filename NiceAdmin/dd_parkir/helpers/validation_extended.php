/**
 * HELPER VALIDATION FUNCTIONS
 * 
 * File: helpers/validation_extended.php
 * 
 * Utility functions untuk validasi yang lebih robust.
 * Include file ini di bootstrap.php atau di setiap file yang butuh validasi.
 * 
 * Usage:
 * require_once __DIR__ . '/validation_extended.php';
 * 
 * Perhatian: File ini recommended untuk ditambahkan ke project
 * bersama dengan perbaikan 3 error critical.
 */

if (!function_exists('validate_enum')) {
    /**
     * Validasi bahwa value adalah salah satu dari allowed enum values
     * 
     * @param string $value - Value yang akan divalidasi
     * @param array $allowedValues - Array of allowed values (case-sensitive)
     * @return bool - true jika value valid, false sebaliknya
     * 
     * Usage:
     * $jenis = $_POST['jenis_kendaraan'];
     * if (!validate_enum($jenis, ['Motor', 'Mobil', 'Truk', 'Bus'])) {
     *     // Handle invalid enum
     * }
     */
    function validate_enum($value, $allowedValues) {
        if (!is_array($allowedValues) || empty($allowedValues)) {
            return false;
        }
        return in_array($value, $allowedValues, true);  // true = strict comparison
    }
}

if (!function_exists('validate_email')) {
    /**
     * Validasi format email
     * 
     * @param string $email - Email yang akan divalidasi
     * @return bool - true jika format valid
     * 
     * Usage:
     * $email = $_POST['email'];
     * if (!validate_email($email)) {
     *     $error = 'Format email tidak valid';
     * }
     */
    function validate_email($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}

if (!function_exists('validate_phone')) {
    /**
     * Validasi nomor telepon
     * Format: 08xxxxxxxxxx (11-13 digits, starts with 08)
     * 
     * @param string $phone - Nomor telepon
     * @return bool
     * 
     * Usage:
     * $phone = '081234567890';
     * if (!validate_phone($phone)) {
     *     $error = 'Nomor telepon tidak valid';
     * }
     */
    function validate_phone($phone) {
        $pattern = '/^08\d{9,11}$/';  // 08 followed by 9-11 digits
        return preg_match($pattern, $phone) === 1;
    }
}

if (!function_exists('validate_plate_number')) {
    /**
     * Validasi nomor plat kendaraan Indonesia
     * Format: AB 1234 CD atau AB-1234-CD
     * 
     * @param string $plate - Nomor plat
     * @return bool
     */
    function validate_plate_number($plate) {
        // Standar format: [2 letters] [1-4 numbers] [1-3 letters]
        $pattern = '/^[A-Z]{1,2}\s?\d{1,4}\s?[A-Z]{1,3}$/i';
        return preg_match($pattern, $plate) === 1;
    }
}

if (!function_exists('validate_not_null')) {
    /**
     * Validasi bahwa value tidak kosong/null
     * 
     * @param mixed $value - Value yang dicheck
     * @param string|null $fieldName - Nama field untuk error message
     * @return array - ['valid' => bool, 'message' => string|null]
     * 
     * Usage:
     * $result = validate_not_null($_POST['name'], 'Nama');
     * if (!$result['valid']) {
     *     echo $result['message'];  // "Nama wajib diisi"
     * }
     */
    function validate_not_null($value, $fieldName = null) {
        $isEmpty = $value === null || $value === '' || (is_array($value) && empty($value));
        
        if ($isEmpty) {
            $field = $fieldName ?? 'Field';
            return [
                'valid' => false,
                'message' => "{$field} wajib diisi."
            ];
        }
        
        return ['valid' => true, 'message' => null];
    }
}

if (!function_exists('validate_numeric')) {
    /**
     * Validasi bahwa value adalah angka dan dalam range
     * 
     * @param mixed $value - Value untuk divalidasi
     * @param int $minValue - Nilai minimum (inclusive)
     * @param int|null $maxValue - Nilai maximum (inclusive), null = unlimited
     * @return array - ['valid' => bool, 'message' => string|null]
     * 
     * Usage:
     * $result = validate_numeric($_POST['tarif'], 1, 999999);
     * if (!$result['valid']) echo $result['message'];
     */
    function validate_numeric($value, $minValue = 0, $maxValue = null) {
        $numericValue = null;
        
        if (is_numeric($value)) {
            $numericValue = floatval($value);
        } else {
            return ['valid' => false, 'message' => 'Nilai harus berupa angka'];
        }
        
        if ($numericValue < $minValue) {
            return ['valid' => false, 'message' => "Nilai harus lebih besar atau sama dengan {$minValue}"];
        }
        
        if ($maxValue !== null && $numericValue > $maxValue) {
            return ['valid' => false, 'message' => "Nilai harus lebih kecil atau sama dengan {$maxValue}"];
        }
        
        return ['valid' => true, 'message' => null];
    }
}

if (!function_exists('validate_string_length')) {
    /**
     * Validasi panjang string
     * 
     * @param string $value - String untuk divalidasi
     * @param int $minLength - Panjang minimum
     * @param int|null $maxLength - Panjang maksimum
     * @return array - ['valid' => bool, 'message' => string|null]
     * 
     * Usage:
     * $result = validate_string_length($_POST['username'], 3, 50);
     * if (!$result['valid']) echo $result['message'];
     */
    function validate_string_length($value, $minLength = 0, $maxLength = null) {
        $length = strlen(trim($value));
        
        if ($length < $minLength) {
            return ['valid' => false, 'message' => "Minimal {$minLength} karakter"];
        }
        
        if ($maxLength !== null && $length > $maxLength) {
            return ['valid' => false, 'message' => "Maksimal {$maxLength} karakter"];
        }
        
        return ['valid' => true, 'message' => null];
    }
}

if (!function_exists('validate_input_exists')) {
    /**
     * Validasi bahwa POST/GET key ada dan tidak kosong
     * 
     * @param array $data - Source data ($_POST, $_GET, etc)
     * @param string|array $keys - Key atau array of keys yang harus ada
     * @return array - ['valid' => bool, 'missingKeys' => array]
     * 
     * Usage:
     * $result = validate_input_exists($_POST, ['nama_area', 'kapasitas']);
     * if (!$result['valid']) {
     *     echo "Missing: " . implode(', ', $result['missingKeys']);
     * }
     */
    function validate_input_exists($data, $keys) {
        $keysArray = is_array($keys) ? $keys : [$keys];
        $missingKeys = [];
        
        foreach ($keysArray as $key) {
            if (!isset($data[$key]) || $data[$key] === '') {
                $missingKeys[] = $key;
            }
        }
        
        return [
            'valid' => empty($missingKeys),
            'missingKeys' => $missingKeys
        ];
    }
}

if (!function_exists('sanitize_input')) {
    /**
     * Sanitasi input untuk mencegah XSS (basic protection)
     * IMPORTANT: Gunakan untuk display ke HTML, bukan untuk database
     * Database protection: gunakan prepared statements
     * 
     * @param mixed $input - Input yang akan di-sanitasi
     * @return mixed - Sanitized output
     * 
     * Usage:
     * echo sanitize_input($_POST['nama']);  // Safe untuk display
     * // Tapi untuk database tetap gunakan prepared statement
     */
    function sanitize_input($input) {
        if (is_array($input)) {
            return array_map('sanitize_input', $input);
        }
        
        if (is_string($input)) {
            return htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
        }
        
        return $input;
    }
}

if (!function_exists('safe_update_field')) {
    /**
     * Helper untuk prepared statement UPDATE yang robust
     * 
     * @param mysqli $conn - Database connection
     * @param string $table - Table name
     * @param array $data - Key-value pairs untuk update
     * @param string $whereClause - WHERE condition (hanya key, value via parameter)
     * @param mixed $whereValue - Value untuk WHERE clause
     * @param string $whereType - Parameter type ('i', 's', 'd', etc)
     * @return array - ['success' => bool, 'message' => string, 'affectedRows' => int]
     * 
     * Usage:
     * $result = safe_update_field($conn, 'tb_tarif', 
     *     ['jenis_kendaraan' => 'Motor', 'tarif_dasar' => 5000],
     *     'id = ?',
     *     123,
     *     'i'
     * );
     * if (!$result['success']) {
     *     echo $result['message'];
     * }
     */
    function safe_update_field($conn, $table, $data, $whereClause, $whereValue, $whereType = 'i') {
        if (empty($data)) {
            return ['success' => false, 'message' => 'No data to update', 'affectedRows' => 0];
        }
        
        // Build SET clause
        $setClause = array_map(function($key) { return "{$key} = ?"; }, array_keys($data));
        $sql = "UPDATE {$table} SET " . implode(', ', $setClause) . " WHERE {$whereClause}";
        
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Prepare error: ' . mysqli_error($conn), 'affectedRows' => 0];
        }
        
        // Build types string
        $types = '';
        foreach ($data as $value) {
            if (is_int($value)) $types .= 'i';
            elseif (is_float($value)) $types .= 'd';
            else $types .= 's';
        }
        $types .= $whereType;
        
        // Bind parameters
        $values = array_merge(array_values($data), [$whereValue]);
        $refs = [];
        foreach ($values as &$value) {
            $refs[] = &$value;
        }
        
        array_unshift($refs, $types);
        call_user_func_array('mysqli_stmt_bind_param', array_merge([$stmt], $refs));
        
        if (!mysqli_stmt_execute($stmt)) {
            $error = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);
            return ['success' => false, 'message' => 'Execute error: ' . $error, 'affectedRows' => 0];
        }
        
        $affectedRows = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);
        
        return ['success' => true, 'message' => 'Update successful', 'affectedRows' => $affectedRows];
    }
}

if (!function_exists('safe_insert_record')) {
    /**
     * Helper untuk prepared statement INSERT yang robust
     * 
     * @param mysqli $conn - Database connection
     * @param string $table - Table name
     * @param array $data - Key-value pairs untuk insert
     * @return array - ['success' => bool, 'message' => string, 'insertId' => int|null]
     * 
     * Usage:
     * $result = safe_insert_record($conn, 'tb_tarif', [
     *     'jenis_kendaraan' => 'Motor',
     *     'tarif_dasar' => 5000,
     *     'durasi_dasar_jam' => 1,
     *     'tarif_per_jam_tambahan' => 2000
     * ]);
     * if ($result['success']) {
     *     echo "Inserted with ID: " . $result['insertId'];
     * } else {
     *     echo $result['message'];
     * }
     */
    function safe_insert_record($conn, $table, $data) {
        if (empty($data)) {
            return ['success' => false, 'message' => 'No data to insert', 'insertId' => null];
        }
        
        $columns = array_keys($data);
        $placeholders = array_fill(0, count($columns), '?');
        
        $sql = "INSERT INTO {$table} (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
        
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Prepare error: ' . mysqli_error($conn), 'insertId' => null];
        }
        
        // Build types string
        $types = '';
        foreach ($data as $value) {
            if (is_int($value)) $types .= 'i';
            elseif (is_float($value)) $types .= 'd';
            else $types .= 's';
        }
        
        // Bind parameters
        $values = array_values($data);
        $refs = [];
        foreach ($values as &$value) {
            $refs[] = &$value;
        }
        
        array_unshift($refs, $types);
        call_user_func_array('mysqli_stmt_bind_param', array_merge([$stmt], $refs));
        
        if (!mysqli_stmt_execute($stmt)) {
            $error = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);
            
            // Specific error handling
            if (strpos($error, 'Duplicate entry') !== false) {
                return ['success' => false, 'message' => 'Data sudah ada (duplicate)', 'insertId' => null];
            } else if (strpos($error, 'Data truncated') !== false) {
                return ['success' => false, 'message' => 'Data tidak sesuai format/panjang field', 'insertId' => null];
            } else {
                return ['success' => false, 'message' => 'Execute error: ' . $error, 'insertId' => null];
            }
        }
        
        $insertId = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        
        return ['success' => true, 'message' => 'Insert successful', 'insertId' => $insertId];
    }
}

if (!function_exists('safe_delete_record')) {
    /**
     * Helper untuk prepared statement DELETE yang robust
     * 
     * @param mysqli $conn - Database connection
     * @param string $table - Table name
     * @param string $whereClause - WHERE condition
     * @param mixed $whereValue - Value untuk WHERE clause
     * @param string $whereType - Parameter type
     * @return array - ['success' => bool, 'message' => string, 'affectedRows' => int]
     * 
     * Usage:
     * $result = safe_delete_record($conn, 'tb_tarif', 'id = ?', 123, 'i');
     */
    function safe_delete_record($conn, $table, $whereClause, $whereValue, $whereType = 'i') {
        $sql = "DELETE FROM {$table} WHERE {$whereClause}";
        
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Prepare error: ' . mysqli_error($conn), 'affectedRows' => 0];
        }
        
        mysqli_stmt_bind_param($stmt, $whereType, $whereValue);
        
        if (!mysqli_stmt_execute($stmt)) {
            $error = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);
            return ['success' => false, 'message' => 'Execute error: ' . $error, 'affectedRows' => 0];
        }
        
        $affectedRows = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);
        
        return ['success' => true, 'message' => 'Delete successful', 'affectedRows' => $affectedRows];
    }
}

// ============================================================================
// CONSTANTS - Definisikan di sini untuk di-reuse di seluruh module
// ============================================================================

if (!defined('JENIS_KENDARAAN_ENUM')) {
    define('JENIS_KENDARAAN_ENUM', ['Motor', 'Mobil', 'Truk', 'Bus']);
}

if (!defined('USER_ROLES')) {
    define('USER_ROLES', ['admin', 'petugas', 'owner']);
}

if (!defined('TRANSACTION_STATUS')) {
    define('TRANSACTION_STATUS', ['masuk', 'keluar']);
}

?>
