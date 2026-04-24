<?php $user = current_user(); ?>
<ul class="sidebar-nav" id="sidebar-nav">
    <li class="nav-item">
        <a class="nav-link" href="<?= e(base_url('dashboard.php')); ?>">
            <i class="bi bi-grid"></i><span>Dashboard</span>
        </a>
    </li>

    <?php if (in_array(strtolower($user['role'] ?? ''), ['admin', 'petugas'], true)): ?>
        <li class="nav-heading">Operasional</li>
        <li class="nav-item">
            <a class="nav-link collapsed" href="<?= e(base_url('transaksi/otomatis.php')); ?>">
                <i class="bi bi-lightning-charge"></i><span>Transaksi Otomatis</span>
            </a>
        </li>
    <?php endif; ?>

    <?php if (in_array(strtolower($user['role'] ?? ''), ['admin', 'owner'], true)): ?>
        <li class="nav-heading">Kendaraan</li>
        <li class="nav-item">
            <a class="nav-link collapsed" href="<?= e(base_url('master/kendaraan.php')); ?>">
                <i class="bi bi-car-front"></i><span>Data Kendaraan</span>
            </a>
        </li>
    <?php endif; ?>



    <?php if (strtolower($user['role'] ?? '') === 'admin'): ?>
        <li class="nav-heading">Master Data</li>
        <li class="nav-item">
            <a class="nav-link collapsed" href="<?= e(base_url('master/user.php')); ?>">
                <i class="bi bi-people"></i><span>Data User</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link collapsed" href="<?= e(base_url('master/tarif.php')); ?>">
                <i class="bi bi-cash-stack"></i><span>Tarif</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link collapsed" href="<?= e(base_url('master/area.php')); ?>">
                <i class="bi bi-map"></i><span>Area Parkir</span>
            </a>
        </li>
    <?php endif; ?>

    <?php if (in_array(strtolower($user['role'] ?? ''), ['admin', 'owner'], true)): ?>
        <li class="nav-heading">Laporan</li>
        <li class="nav-item">
            <a class="nav-link collapsed" href="<?= e(base_url('laporan/pendapatan.php')); ?>">
                <i class="bi bi-bar-chart"></i><span>Pendapatan</span>
            </a>
        </li>

    <?php endif; ?>
</ul>