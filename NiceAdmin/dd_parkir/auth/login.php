<?php
require_once __DIR__ . '/../bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

if (is_post()) {
    if (!verify_csrf_token($_POST['_csrf'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid. Silakan coba lagi.');
        redirect('auth/login.php');
    }

    $emailOrUsername = trim($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if ($emailOrUsername === '' || $password === '') {
        set_flash('error', 'Email/Username dan password wajib diisi.');
    } elseif (attempt_login($emailOrUsername, $password)) {
        set_flash('success', 'Login berhasil. Selamat datang di DD_PARKIR.');
        redirect('dashboard.php');
    } else {
        set_flash('error', 'Email/Username atau password tidak valid.');
    }
}

$errorMessage = get_flash('error');
$successMessage = get_flash('success');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= APP_NAME; ?></title>
    <link href="<?= e(asset_url('vendor/bootstrap/css/bootstrap.min.css')); ?>" rel="stylesheet">
    <link href="<?= e(asset_url('css/style.css')); ?>" rel="stylesheet">
</head>

<body>
    <main>
        <div class="container">
            <section
                class="section register min-vh-100 d-flex flex-column align-items-center justify-content-center py-4">
                <div class="col-lg-4 col-md-6">
                    <div class="card mb-3">
                        <div class="card-body">
                            <div class="pt-4 pb-2">
                                <h5 class="card-title text-center pb-0 fs-4">Login DD_PARKIR</h5>
                                <p class="text-center small">Sistem Manajemen Parkir</p>
                            </div>

                            <?php if ($successMessage): ?>
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <?= e($successMessage); ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

                            <?php if ($errorMessage): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <?= e($errorMessage); ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

                            <form class="row g-3" method="POST" action="">
                                <?= csrf_field(); ?>
                                <div class="col-12">
                                    <label for="email" class="form-label">Email atau Username</label>
                                    <input type="text" name="email" class="form-control" id="email" required autofocus>
                                </div>
                                <div class="col-12">
                                    <label for="password" class="form-label">Password</label>
                                    <input type="password" name="password" class="form-control" id="password" required>
                                </div>
                                <div class="col-12">
                                    <button class="btn btn-primary w-100" type="submit">Login</button>
                                </div>
                            </form>

                            <hr>

                            <!-- Demo Credentials Info -->
                            <div class="alert alert-info small">
                                <strong>Demo Credentials:</strong><br>
                                <strong>Admin:</strong> admin@parkir.local / password123<br>
                                <strong>Petugas:</strong> petugas@parkir.local / password123<br>
                                <strong>Owner:</strong> owner@parkir.local / password123
                            </div>

                            <div class="text-center">
                                <p class="small">Belum punya akun? <a
                                        href="<?= e(base_url('auth/register.php')); ?>">Daftar di sini</a></p>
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