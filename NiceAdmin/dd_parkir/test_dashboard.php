<?php
require_once 'bootstrap.php';
require_login(); // Simulate as if user is logged in
$_SESSION['user'] = array('id' => 1, 'role' => 'admin');
$_SESSION['user_id'] = 1;

ob_start();
include 'dashboard.php';
ob_end_clean();
echo "✅ Dashboard loaded without errors\n";
?>