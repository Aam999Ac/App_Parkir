<?php
/**
 * Sistem Validasi Terpusat (Centralized Validation System)
 * 
 * Menyediakan helper untuk validasi form yang konsisten di seluruh aplikasi.
 * Menghindari duplikasi kode dan memastikan error handling yang konsisten.
 */
require_once __DIR__ . '/../config/config.php';

/**
 * Validasi inputan dengan rules yang ditentukan
 * 
 * @param array $data Data yang akan divalidasi
 * @param array $rules Rule validasi [field => 'required|email|min:6|unique:tb_user,email']
 * @return array ['valid' => bool, 'errors' => array]
 */
function validate(array $data, array $rules): array
{
    $errors = [];

    foreach ($rules as $field => $fieldRules) {
        $value = $data[$field] ?? '';
        $ruleArray = explode('|', $fieldRules);

        foreach ($ruleArray as $rule) {
            $error = validate_field($field, $value, $rule, $data);
            if ($error) {
                $errors[$field] = $error;
                break; // Hanya simpan error pertama per field
            }
        }
    }

    return [
        'valid' => count($errors) === 0,
        'errors' => $errors,
    ];
}

/**
 * Validasi single field dengan rule tertentu
 * 
 * @param string $field Nama field
 * @param mixed $value Nilai field
 * @param string $rule Rule (contoh: 'required', 'email', 'min:6')
 * @param array $data Seluruh data (untuk context)
 * @return string|null Error message atau null jika valid
 */
function validate_field(string $field, mixed $value, string $rule, array $data = []): ?string
{
    $ruleParts = explode(':', $rule);
    $ruleName = $ruleParts[0];
    $ruleParam = $ruleParts[1] ?? null;

    $fieldLabel = ucfirst(str_replace('_', ' ', $field));

    return match ($ruleName) {
        'required' => !trim((string) $value) ? "{$fieldLabel} wajib diisi." : null,

        'email' => $value && !filter_var($value, FILTER_VALIDATE_EMAIL) ? "{$fieldLabel} harus berupa email yang valid." : null,

        'min' => strlen((string) $value) < (int) $ruleParam ? "{$fieldLabel} minimal {$ruleParam} karakter." : null,

        'max' => strlen((string) $value) > (int) $ruleParam ? "{$fieldLabel} maksimal {$ruleParam} karakter." : null,

        'numeric' => $value && !is_numeric($value) ? "{$fieldLabel} harus berupa angka." : null,

        'phone' => $value && !preg_match('/^[0-9\s\-\+\(\)]{7,20}$/', (string) $value) ? "{$fieldLabel} format nomor telepon tidak valid." : null,

        'alpha' => $value && !preg_match('/^[a-zA-Z\s]+$/', (string) $value) ? "{$fieldLabel} hanya boleh berisi huruf." : null,

        'alphanumeric' => $value && !preg_match('/^[a-zA-Z0-9\s]+$/', (string) $value) ? "{$fieldLabel} hanya boleh berisi huruf dan angka." : null,

        'plat_nomor' => $value && !is_valid_nomor_polisi((string) $value) ? "{$fieldLabel} format plat nomor tidak valid." : null,

        'unique' => validate_unique($field, $value, $ruleParam) ? "{$fieldLabel} sudah terdaftar di sistem." : null,

        'confirmed' => $value !== ($data[$field . '_confirmation'] ?? null) ? "{$fieldLabel} tidak cocok dengan konfirmasi." : null,

        'in' => $ruleParam && !in_array($value, explode(',', $ruleParam)) ? "{$fieldLabel} nilai tidak valid." : null,

        'date' => $value && !strtotime((string) $value) ? "{$fieldLabel} harus berupa tanggal yang valid (YYYY-MM-DD)." : null,

        'datetime' => $value && !strtotime((string) $value) ? "{$fieldLabel} harus berupa tanggal dan waktu yang valid (YYYY-MM-DD HH:MM:SS)." : null,

        'time' => $value && !preg_match('/^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/', (string) $value) ? "{$fieldLabel} harus berupa format jam (HH:MM)." : null,

        default => null,
    };
}

/**
 * Cek apakah value sudah ada di database (untuk unique validation)
 * Format: 'unique:table_name,column_name' atau 'unique:table_name,column_name,ignore_id'
 * 
 * @param string $field Nama field
 * @param mixed $value Nilai field yang dicek
 * @param string|null $params Format: 'table,column' atau 'table,column,id,ignore_value'
 * @return bool True jika sudah ada (duplicate), false jika unik
 */
function validate_unique(string $field, mixed $value, ?string $params): bool
{
    if (!$params || !$value) {
        return false;
    }

    $parts = explode(',', $params);
    $table = trim($parts[0] ?? '');
    $column = trim($parts[1] ?? '');
    $ignoreColumn = trim($parts[2] ?? 'id');
    $ignoreValue = trim($parts[3] ?? '');

    if (!$table || !$column) {
        return false;
    }

    $conn = db_connect();

    if ($ignoreValue) {
        // Ignore specific value (untuk update, misalnya email sendiri)
        $sql = "SELECT 1 FROM {$table} WHERE {$column} = ? AND {$ignoreColumn} != ? LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'ss', $value, $ignoreValue);
    } else {
        // Cek keunikan tanpa ignore
        $sql = "SELECT 1 FROM {$table} WHERE {$column} = ? LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 's', $value);
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $exists = mysqli_fetch_assoc($result) !== null;
    mysqli_stmt_close($stmt);

    return $exists;
}

/**
 * Sanitasi input string (remove dangerous characters)
 * 
 * @param string $input Input string
 * @return string Sanitized string
 */
function sanitize_string(string $input): string
{
    return trim(stripslashes($input));
}

/**
 * Sanitasi input untuk keperluan SQL query (prepared statement recommended)
 * 
 * @param string $input Input string
 * @return string Escaped string
 */
function sanitize_sql(string $input): string
{
    $conn = db_connect();
    return mysqli_real_escape_string($conn, $input);
}

/**
 * Validasi array format
 * 
 * @param array $array Array yang divalidasi
 * @param array $required Field wajib yang harus ada
 * @return array ['valid' => bool, 'missing' => array]
 */
function validate_array_structure(array $array, array $required): array
{
    $missing = [];

    foreach ($required as $key) {
        if (!isset($array[$key]) || $array[$key] === null || $array[$key] === '') {
            $missing[] = $key;
        }
    }

    return [
        'valid' => count($missing) === 0,
        'missing' => $missing,
    ];
}

/**
 * Format error message untuk display
 * 
 * @param array $errors Array error dari validate()
 * @param string $format 'html' atau 'json'
 * @return string|array Formatted errors
 */
function format_errors(array $errors, string $format = 'html'): string|array
{
    if ($format === 'json') {
        return $errors;
    }

    // Format HTML
    $html = '<div class="alert alert-danger"><ul class="mb-0">';
    foreach ($errors as $error) {
        $html .= '<li>' . e($error) . '</li>';
    }
    $html .= '</ul></div>';

    return $html;
}
