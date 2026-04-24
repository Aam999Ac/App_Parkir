<?php
require_once __DIR__ . '/../bootstrap.php';
require_roles(['Admin', 'Petugas']);

set_flash('info', 'Fitur Check-in manual telah dinonaktifkan. Gunakan Transaksi Otomatis.');
redirect('transaksi/otomatis.php');
