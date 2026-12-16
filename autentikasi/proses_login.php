<?php
date_default_timezone_set('Asia/Makassar');
session_start();
require_once __DIR__ . '/../konfigurasi/koneksi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit;
}

$input_akun           = trim((string) ($_POST['email'] ?? ''));
$kata_sandi           = (string) ($_POST['kata_sandi'] ?? '');
$ingat_saya           = !empty($_POST['ingat_saya']);
$nama_cookie_ingat    = 'studitman_ingat_saya';
$nama_cookie_terakhir = 'studitman_email_terakhir';

if ($input_akun === '' || $kata_sandi === '') {
    $pesan = urlencode('Email/No. HP dan kata sandi wajib diisi.');
    header("Location: login.php?akun_lain=1&pesan={$pesan}");
    exit;
}

$stmt = mysqli_prepare(
    $koneksi,
    "SELECT id_pengguna, nama_lengkap, nama_panggilan, email, kata_sandi, peran, status_verifikasi, gambar_profil, token_ingat_saya
     FROM pengguna
     WHERE LOWER(email) = LOWER(?)
     LIMIT 1"
);

if (!$stmt) {
    $pesan = urlencode('Terjadi kesalahan sistem saat memproses login.');
    header("Location: login.php?akun_lain=1&pesan={$pesan}");
    exit;
}

mysqli_stmt_bind_param($stmt, 's', $input_akun);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$data   = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

$sandi_valid = false;
if ($data) {
    $sandi_tersimpan = (string) ($data['kata_sandi'] ?? '');

    if (password_verify($kata_sandi, $sandi_tersimpan)) {
        $sandi_valid = true;
    } elseif (hash_equals($sandi_tersimpan, $kata_sandi)) {
        $sandi_valid = true;

        $hash_baru = password_hash($kata_sandi, PASSWORD_DEFAULT);
        $upd = mysqli_prepare($koneksi, "UPDATE pengguna SET kata_sandi = ? WHERE id_pengguna = ?");
        if ($upd) {
            mysqli_stmt_bind_param($upd, 'si', $hash_baru, $data['id_pengguna']);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
        }
    }
}

if ($data && $sandi_valid) {
    session_regenerate_id(true);

    $id_pengguna = (int) $data['id_pengguna'];
    $peran_login = mb_strtolower(trim((string) ($data['peran'] ?? 'pengguna')), 'UTF-8') ?: 'pengguna';

    $_SESSION['id_pengguna']       = $id_pengguna;
    $_SESSION['nama_lengkap']      = $data['nama_lengkap'];
    $_SESSION['nama_panggilan']    = $data['nama_panggilan'] ?: $data['nama_lengkap'];
    $_SESSION['email']             = $data['email'];
    $_SESSION['peran']             = $peran_login;
    $_SESSION['status_verifikasi'] = $data['status_verifikasi'];
    $_SESSION['gambar_profil']     = $data['gambar_profil'] ?: 'default.png';

    // Simpan identitas login terakhir (input pengguna atau email akun)
    $identitas_simpan = mb_substr($input_akun !== '' ? $input_akun : (string) $data['email'], 0, 120, 'UTF-8');
    setcookie($nama_cookie_terakhir, $identitas_simpan, [
        'expires'  => time() + (86400 * 30),
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    // Baca daftar token tersimpan di cookie agar bisa menyimpan banyak profil
    $mentah_cookie = trim((string) ($_COOKIE[$nama_cookie_ingat] ?? ''));
    $daftar_token = [];
    if ($mentah_cookie !== '') {
        $decoded = json_decode($mentah_cookie, true);
        if (is_array($decoded)) {
            foreach ($decoded as $t) {
                $tok = trim((string) $t);
                if ($tok !== '' && preg_match('/^[a-f0-9]{16,100}$/i', $tok) && !in_array($tok, $daftar_token, true)) {
                    $daftar_token[] = $tok;
                }
            }
        } elseif (preg_match('/^[a-f0-9]{16,100}$/i', $mentah_cookie)) {
            $daftar_token[] = $mentah_cookie;
        }
    }

    $token_lama = trim((string) ($data['token_ingat_saya'] ?? ''));
    if ($token_lama !== '') {
        $daftar_token = array_values(array_filter(
            $daftar_token,
            static fn($t) => !hash_equals($token_lama, $t)
        ));
    }

    if ($ingat_saya) {
        $token_baru = bin2hex(random_bytes(32));
        $stmt_tok = mysqli_prepare($koneksi, "UPDATE pengguna SET token_ingat_saya = ? WHERE id_pengguna = ?");
        if ($stmt_tok) {
            mysqli_stmt_bind_param($stmt_tok, 'si', $token_baru, $id_pengguna);
            mysqli_stmt_execute($stmt_tok);
            mysqli_stmt_close($stmt_tok);
        }
        array_unshift($daftar_token, $token_baru);
    } else {
        $stmt_clr = mysqli_prepare($koneksi, "UPDATE pengguna SET token_ingat_saya = NULL WHERE id_pengguna = ?");
        if ($stmt_clr) {
            mysqli_stmt_bind_param($stmt_clr, 'i', $id_pengguna);
            mysqli_stmt_execute($stmt_clr);
            mysqli_stmt_close($stmt_clr);
        }
    }

    $daftar_token = array_slice(array_values(array_unique($daftar_token)), 0, 8);
    setcookie($nama_cookie_ingat, json_encode($daftar_token), [
        'expires'  => time() + (86400 * 30),
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if ($peran_login === 'admin') {
        header('Location: ../halaman/dasbor_admin.php');
    } else {
        header('Location: ../halaman/dasbor.php');
    }
    exit;
}

$pesan = urlencode('Email atau kata sandi salah.');
header("Location: login.php?akun_lain=1&pesan={$pesan}");
exit;
