<?php
$pageTitle = $pageTitle ?? APP_NAME;
$user = current_user();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle); ?> - <?= APP_NAME; ?></title>
    <link href="<?= e(asset_url('vendor/bootstrap/css/bootstrap.min.css')); ?>" rel="stylesheet">
    <link href="<?= e(asset_url('vendor/bootstrap-icons/bootstrap-icons.css')); ?>" rel="stylesheet">
    <link href="<?= e(asset_url('css/style.css')); ?>" rel="stylesheet">
</head>

<body>
    <header id="header" class="header fixed-top d-flex align-items-center">
        <div class="d-flex align-items-center justify-content-between w-100 px-3">
            <a href="<?= e(base_url('dashboard.php')); ?>" class="logo d-flex align-items-center text-decoration-none">
                <span class="d-none d-lg-block fw-bold"><?= APP_NAME; ?></span>
            </a>
            <div class="d-flex align-items-center gap-3">
                <span class="small text-muted"><?= e($user['nama_lengkap'] ?? '-'); ?>
                    (<?= e($user['role'] ?? '-'); ?>)</span>
                <a href="<?= e(base_url('auth/logout.php')); ?>" class="btn btn-sm btn-outline-danger">Logout</a>
            </div>
        </div>
    </header>
    <aside id="sidebar" class="sidebar">
        <?php require __DIR__ . '/sidebar.php'; ?>
    </aside>
    <main id="main" class="main">
        <div class="pagetitle d-flex justify-content-between align-items-center">
            <h1><?= e($pageTitle); ?></h1>
        </div>
        <?php require __DIR__ . '/flash.php'; ?>