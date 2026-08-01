<?php
/**
 * Logout
 * Sistem Keuangan TPQ
 */

session_start();
require_once 'config/database.php';

// Log activity
if (isset($_SESSION['id_petugas'])) {
    logActivity('Logout dari sistem', 'petugas', $_SESSION['id_petugas']);
}

// Destroy session
session_unset();
session_destroy();

// Redirect to login
header("Location: login.php");
exit;
?>
