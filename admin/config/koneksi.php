<?php
$host = getenv('DB_HOST') ?: "localhost";
$user = getenv('DB_USER') ?: "root";
$pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : ""; // Kosongkan jika menggunakan XAMPP standar
$db   = getenv('DB_NAME') ?: "sman8bna";

// Opsional: file konfigurasi lokal/production agar kredensial server tidak tertimpa saat git pull / upload
if (file_exists(__DIR__ . '/db_local.php')) {
    include __DIR__ . '/db_local.php';
}

require_once __DIR__ . '/database_migrator.php';

$koneksi = connectAndEnsureDatabase($host, $user, $pass, $db);

if (!$koneksi) {
    die("Koneksi Database Gagal: " . mysqli_connect_error());
}

autoEnsureDatabaseSchema($koneksi);
?>
