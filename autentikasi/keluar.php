<?php
date_default_timezone_set('Asia/Makassar');
session_start();
require_once __DIR__ . '/../konfigurasi/koneksi.php';

// Kosongkan seluruh variabel session
$_SESSION = [];

// Hapus cookie session di browser jika digunakan
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Hancurkan sesi di server
session_destroy();

// Arahkan kembali ke halaman login dengan parameter status keluar
header('Location: login.php?status=keluar');
exit;
