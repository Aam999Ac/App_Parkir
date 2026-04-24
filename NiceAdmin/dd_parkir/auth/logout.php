<?php
require_once __DIR__ . '/../bootstrap.php';

logout_user();
set_flash('success', 'Anda berhasil logout.');
redirect('auth/login.php');
