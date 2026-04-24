<?php
require_once __DIR__ . '/../bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$errorMessage = '';
$namaLengkap = '';
$email = '';

if (is_post()) {
    if (!verify_csrf_token($_POST['_csrf'] ?? null)) {
        $errorMessage = 'Token keamanan tidak valid. Silakan coba lagi.';
    } else {
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');
        $role = trim($_POST['role'] ?? 'Petugas');

        // Validasi input
        if ($namaLengkap === '' || $email === '' || $password === '') {
            $errorMessage = 'Semua field wajib diisi.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errorMessage = 'Format email tidak valid.';
        } elseif (strlen($password) < 6) {
            $errorMessage = 'Password minimal 6 karakter.';
        } elseif ($password !== $passwordConfirm) {
            $errorMessage = 'Password dan konfirmasi password tidak cocok.';
        } elseif (!in_array($role, ['Admin', 'Petugas', 'Owner'])) {
            $errorMessage = 'Role tidak valid.';
        } else {
            // Coba register
            if (register_user($namaLengkap, $email, $password, $role)) {
                set_flash('success', 'Registrasi berhasil! Silakan login dengan akun Anda.');
                redirect('auth/login.php');
            } else {
                $errorMessage = 'Email sudah terdaftar atau terjadi kesalahan. Silakan coba lagi.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrasi - <?= APP_NAME; ?></title>
    <link href="<?= e(asset_url('vendor/bootstrap/css/bootstrap.min.css')); ?>" rel="stylesheet">
    <link href="<?= e(asset_url('css/style.css')); ?>" rel="stylesheet">
</head>

<body>
    <main>
        <div class="container">
            <section
                class="section register min-vh-100 d-flex flex-column align-items-center justify-content-center py-4">
                <div class="col-lg-5 col-md-6">
                    <div class="card mb-3">
                        <div class="card-body">
                            <div class="pt-4 pb-2">
                                <h5 class="card-title text-center pb-0 fs-4">Daftar Akun Baru</h5>
                                <p class="text-center small">Sistem Manajemen Parkir</p>
                            </div>

                            <?php if ($errorMessage): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <?= e($errorMessage); ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

                            <form class="row g-3" method="POST" action="">
                                <?= csrf_field(); ?>

                                <div class="col-12">
                                    <label for="nama_lengkap" class="form-label">Nama Lengkap</label>
                                    <input type="text" name="nama_lengkap" class="form-control" id="nama_lengkap"
                                        value="<?= e($namaLengkap); ?>" required>
                                </div>

                                <div class="col-12">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" name="email" class="form-control" id="email"
                                        value="<?= e($email); ?>" required>
                                </div>

                                <div class="col-12">
                                    <label for="password" class="form-label">Password</label>
                                    <input type="password" name="password" class="form-control" id="password" required
                                        minlength="6">
                                    <small class="text-muted">Minimal 6 karakter</small>
                                </div>

                                <div class="col-12">
                                    <label for="password_confirm" class="form-label">Konfirmasi Password</label>
                                    <input type="password" name="password_confirm" class="form-control"
                                        id="password_confirm" required minlength="6">
                                </div>

                                <div class="col-12">
                                    <label for="role" class="form-label">Pilih Role</label>
                                    <select name="role" class="form-select" id="role" required>
                                        <option value="" selected disabled>-- Pilih Role --</option>
                                        <option value="Admin">Admin (Pengelola Sistem)</option>
                                        <option value="Petugas" selected>Petugas (Operator Parkir)</option>
                                        <option value="Owner">Owner (Pemilik Fasilitas)</option>
                                    </select>
                                </div>

                                <div class="col-12">
                                    <button class="btn btn-primary w-100" type="submit">Daftar</button>
                                </div>
                            </form>

                            <div class="text-center mt-3">
                                <p class="small">Sudah punya akun? <a href="<?= e(base_url('auth/login.php')); ?>">Login
                                        di sini</a></p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </main>
    <script src="<?= e(asset_url('vendor/bootstrap/js/bootstrap.bundle.min.js')); ?>"></script>
</body>

</html>