<?php
/**
 * Error Handling & Logging System
 * 
 * Menyediakan centralized error handling, logging, dan user-friendly error messages.
 */
require_once __DIR__ . '/../config/config.php';

// Log directory
const LOG_DIR = __DIR__ . '/../../logs';

// Ensure log directory exists
if (!is_dir(LOG_DIR)) {
    @mkdir(LOG_DIR, 0755, true);
}

/**
 * Log message ke file dengan timestamp
 * 
 * @param string $level Level log (INFO, WARNING, ERROR, DEBUG)
 * @param string $message Pesan log
 * @param array|null $context Data tambahan untuk debug
 * @return bool Success status
 */
function log_message(string $level, string $message, ?array $context = null): bool
{
    $level = strtoupper($level);
    $timestamp = date('Y-m-d H:i:s');
    $logFile = LOG_DIR . '/app_' . date('Y-m-d') . '.log';

    $contextStr = $context ? json_encode($context) : '';
    $logEntry = "[{$timestamp}] [{$level}] {$message}";

    if ($contextStr) {
        $logEntry .= " | Context: {$contextStr}";
    }

    $logEntry .= PHP_EOL;

    return (bool) error_log($logEntry, 3, $logFile);
}

/**
 * Log error dengan stack trace
 * 
 * @param Throwable $exception Exception object
 * @param string|null $userId User ID untuk tracking
 * @return bool Success status
 */
function log_exception(Throwable $exception, ?string $userId = null): bool
{
    $timestamp = date('Y-m-d H:i:s');
    $logFile = LOG_DIR . '/error_' . date('Y-m-d') . '.log';

    $userContext = $userId ? " [User: {$userId}]" : '';
    $logEntry = "[{$timestamp}]{$userContext}" . PHP_EOL;
    $logEntry .= "Exception: " . get_class($exception) . PHP_EOL;
    $logEntry .= "Message: " . $exception->getMessage() . PHP_EOL;
    $logEntry .= "File: " . $exception->getFile() . ":" . $exception->getLine() . PHP_EOL;
    $logEntry .= "Stack Trace:" . PHP_EOL . $exception->getTraceAsString() . PHP_EOL;
    $logEntry .= str_repeat('=', 80) . PHP_EOL;

    return (bool) error_log($logEntry, 3, $logFile);
}

/**
 * Log database error
 * 
 * @param string $sql SQL query yang error
 * @param string $error Error message dari mysqli
 * @param string|null $userId User ID
 * @return bool Success status
 */
function log_db_error(string $sql, string $error, ?string $userId = null): bool
{
    $timestamp = date('Y-m-d H:i:s');
    $logFile = LOG_DIR . '/db_error_' . date('Y-m-d') . '.log';

    $userContext = $userId ? " [User: {$userId}]" : '';
    $logEntry = "[{$timestamp}]{$userContext}" . PHP_EOL;
    $logEntry .= "Query: {$sql}" . PHP_EOL;
    $logEntry .= "Error: {$error}" . PHP_EOL;
    $logEntry .= str_repeat('-', 80) . PHP_EOL;

    return (bool) error_log($logEntry, 3, $logFile);
}

/**
 * Handle exception dan convert ke user-friendly message
 * 
 * @param Throwable $exception Exception yang ditangkap
 * @param bool $isDev Jika true, tampilkan error asli (untuk development)
 * @return array ['success' => false, 'message' => string, 'code' => string]
 */
function handle_exception(Throwable $exception, bool $isDev = false): array
{
    $userId = current_user()['id'] ?? null;
    log_exception($exception, $userId);

    if ($isDev) {
        // Development mode - tampilkan error asli
        return [
            'success' => false,
            'message' => $exception->getMessage(),
            'code' => 'EXCEPTION',
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ];
    }

    // Production mode - user-friendly message
    return [
        'success' => false,
        'message' => 'Terjadi kesalahan dalam sistem. Silahkan hubungi administrator.',
        'code' => 'SERVER_ERROR',
    ];
}

/**
 * Handle database error dan convert ke user-friendly message
 * 
 * @param string $sql SQL query
 * @param string $error Error message
 * @param bool $isDev Jika true, tampilkan error asli
 * @return array ['success' => false, 'message' => string]
 */
function handle_db_error(string $sql, string $error, bool $isDev = false): array
{
    $userId = current_user()['id'] ?? null;
    log_db_error($sql, $error, $userId);

    if ($isDev) {
        return [
            'success' => false,
            'message' => "Database Error: {$error}",
        ];
    }

    return [
        'success' => false,
        'message' => 'Gagal mengakses database. Silahkan coba lagi atau hubungi administrator.',
    ];
}

/**
 * Get user-friendly error message berdasarkan error code
 * 
 * @param string $code Error code
 * @param array|null $params Parameter untuk substitusi message
 * @return string Error message
 */
function get_error_message(string $code, ?array $params = null): string
{
    $messages = [
        'VALIDATION_ERROR' => 'Data tidak valid. Silahkan periksa kembali inputan Anda.',
        'DUPLICATE_ENTRY' => 'Data sudah terdaftar di sistem.',
        'NOT_FOUND' => 'Data tidak ditemukan.',
        'UNAUTHORIZED' => 'Anda tidak berhak mengakses halaman ini.',
        'FORBIDDEN' => 'Akses ditolak.',
        'CONFLICT' => 'Terjadi konflik data. Silahkan refresh halaman dan coba lagi.',
        'SERVER_ERROR' => 'Terjadi kesalahan pada server. Silahkan coba lagi nanti.',
        'DATABASE_ERROR' => 'Gagal mengakses database. Silahkan coba lagi atau hubungi administrator.',
        'NETWORK_ERROR' => 'Kendala jaringan. Periksa koneksi internet Anda.',
        'FILE_ERROR' => 'Gagal memproses file. Silahkan coba lagi.',
        'INVALID_REQUEST' => 'Permintaan tidak valid.',
        'MISSING_REQUIRED' => 'Field wajib diisi: ' . implode(', ', $params['fields'] ?? []),
    ];

    return $messages[$code] ?? 'Terjadi kesalahan yang tidak diketahui.';
}

/**
 * Check if error adalah safe untuk ditampilkan ke user
 * 
 * @param string $message Error message
 * @return bool
 */
function is_safe_error_message(string $message): bool
{
    // List kata-kata yang tidak boleh ditampilkan karena keamanan
    $unsafeWords = [
        'password',
        'token',
        'secret',
        'sql',
        'query',
        'database',
        'mysqli',
        'exception',
        'traceback',
        'stack trace',
        'code'
    ];

    $messageLower = strtolower($message);
    foreach ($unsafeWords as $word) {
        if (strpos($messageLower, $word) !== false) {
            return false;
        }
    }

    return true;
}

/**
 * Process dan sanitasi error message sebelum ditampilkan
 * 
 * @param string $message Error message
 * @return string Sanitized message
 */
function sanitize_error_message(string $message): string
{
    // Remove sensitive info patterns
    $patterns = [
        '/password[=:][^\s]+/i',
        '/token[=:][^\s]+/i',
        '/secret[=:][^\s]+/i',
        '/\[.*?\]/i', // Remove brackets
        '/\{.*?\}/i', // Remove braces
    ];

    $sanitized = preg_replace($patterns, '[REDACTED]', $message);
    return e($sanitized);
}

/**
 * Create error notification object
 * 
 * @param string $type Error type (danger, warning, info, success)
 * @param string $message Error message
 * @param string|null $title Optional title
 * @return array ['type' => string, 'title' => string|null, 'message' => string]
 */
function create_notification(string $type, string $message, ?string $title = null): array
{
    return [
        'type' => $type,
        'title' => $title,
        'message' => $message,
        'timestamp' => date('Y-m-d H:i:s'),
    ];
}

/**
 * Store notification ke session untuk ditampilkan
 * 
 * @param string $type Notification type
 * @param string $message Message
 * @param string|null $title Optional title
 * @return void
 */
function notify(string $type, string $message, ?string $title = null): void
{
    if (!isset($_SESSION['notifications'])) {
        $_SESSION['notifications'] = [];
    }

    $_SESSION['notifications'][] = create_notification($type, $message, $title);
}

/**
 * Get all notifications dari session
 * 
 * @param bool $clear Apakah clear setelah diambil
 * @return array Array of notifications
 */
function get_notifications(bool $clear = true): array
{
    $notifications = $_SESSION['notifications'] ?? [];

    if ($clear) {
        unset($_SESSION['notifications']);
    }

    return $notifications;
}
