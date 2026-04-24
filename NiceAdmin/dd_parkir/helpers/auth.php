<?php
require_once __DIR__ . '/functions.php';

/**
 * Mengambil data pengguna yang sedang login dari session.
 */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Mengecek status autentikasi pengguna.
 */
function is_logged_in(): bool
{
    return isset($_SESSION['user']);
}

/**
 * Memastikan halaman hanya dapat diakses user yang sudah login.
 */
function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('error', 'Silakan login terlebih dahulu.');
        header('Location: ' . base_url('auth/login.php'));
        exit;
    }
}

/**
 * Mengecek apakah user login memiliki role tertentu.
 */
function has_role(string $role): bool
{
    $user = current_user();
    return $user && strtolower($user['role']) === strtolower($role);
}

/**
 * Memastikan user memiliki salah satu role yang diizinkan.
 */
function require_roles(array $roles): void
{
    require_login();

    $user = current_user();
    $roleUser = strtolower($user['role'] ?? '');
    $rolesAllowed = array_map('strtolower', $roles);

    if (!in_array($roleUser, $rolesAllowed, true)) {
        set_flash('error', 'Anda tidak memiliki akses ke halaman ini.');
        redirect('dashboard.php');
    }
}

/**
 * Melakukan validasi kredensial dan menyimpan session login (support email atau username).
 */
function attempt_login(string $emailOrUsername, string $password): bool
{
    $conn = db_connect();

    $pkColumn = user_pk_column();
    $statusFilter = db_has_column('tb_user', 'status_aktif') ? ' AND status_aktif = 1' : '';

    // Cek apakah input email atau username
    $isEmail = filter_var($emailOrUsername, FILTER_VALIDATE_EMAIL) !== false;
    $column = $isEmail ? 'email' : 'username';

    $sql = "SELECT {$pkColumn} AS id, nama_lengkap, email, username, password, role FROM tb_user WHERE {$column} = ?{$statusFilter} LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $emailOrUsername);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if (!$user) {
        return false;
    }

    // Gunakan password_verify untuk hash bcrypt, fallback untuk plaintext (legacy)
    $validPassword = password_verify($password, $user['password']);

    if (!$validPassword) {
        return false;
    }

    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'nama_lengkap' => $user['nama_lengkap'],
        'email' => $user['email'],
        'username' => $user['username'],
        'role' => $user['role'],
    ];

    log_activity((int) $user['id'], 'LOGIN', 'User berhasil login ke sistem.');
    return true;
}

/**
 * Registrasi user baru dengan password hashing.
 */
function register_user(string $namaLengkap, string $email, string $password, string $role): bool
{
    $conn = db_connect();

    // Validasi input
    if (strlen($password) < 6) {
        return false;
    }

    // Cek email sudah terdaftar
    $sql = "SELECT id FROM tb_user WHERE email = ? LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if (mysqli_fetch_assoc($result)) {
        mysqli_stmt_close($stmt);
        return false; // Email sudah terdaftar
    }
    mysqli_stmt_close($stmt);

    // Hash password menggunakan bcrypt
    $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

    // Validasi role
    $validRoles = ['Admin', 'Petugas', 'Owner'];
    if (!in_array($role, $validRoles)) {
        $role = 'Petugas'; // Default role
    }

    // Insert user baru
    $sql = "INSERT INTO tb_user (nama_lengkap, email, password, role) VALUES (?, ?, ?, ?)";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssss', $namaLengkap, $email, $hashedPassword, $role);

    if (mysqli_stmt_execute($stmt)) {
        $userId = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        log_activity($userId, 'REGISTER', 'User baru berhasil didaftarkan.');
        return true;
    }

    mysqli_stmt_close($stmt);
    return false;
}

/**
 * Menghapus session login dan mencatat log keluar sistem.
 */
function logout_user(): void
{
    $user = current_user();

    if ($user) {
        $userId = (int) ($user['id'] ?? $user['id_user'] ?? 0);

        if ($userId > 0) {
            log_activity($userId, 'LOGOUT', 'User keluar dari sistem.');
        }
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }

    session_destroy();
}
