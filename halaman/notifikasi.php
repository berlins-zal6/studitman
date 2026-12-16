<?php
date_default_timezone_set('Asia/Makassar');
session_start();

if (!isset($_SESSION['id_pengguna'])) {
    header("Location: ../autentikasi/login.php");
    exit;
}

require_once __DIR__ . '/../konfigurasi/koneksi.php';
require_once __DIR__ . '/notifikasi_bersama.php';

$id_pengguna = (int) $_SESSION['id_pengguna'];
if (empty($_SESSION['csrf_preferensi_notifikasi'])) {
    $_SESSION['csrf_preferensi_notifikasi'] = bin2hex(random_bytes(32));
}
$csrf_preferensi_notifikasi = $_SESSION['csrf_preferensi_notifikasi'];
$preferensi_tabel_siap = pastikan_tabel_preferensi_notifikasi_bersama($koneksi);
$preferensi_notifikasi = ambil_preferensi_notifikasi_bersama($koneksi, $id_pengguna);

$session_notif_key = 'studitman_notif_state_' . $id_pengguna;
if (!isset($_SESSION[$session_notif_key]) || !is_array($_SESSION[$session_notif_key])) {
    $_SESSION[$session_notif_key] = [
        'dibaca'  => [],
        'dihapus' => [],
    ];
}

function normalisasi_posisi_foto_notif(?string $pos_str): string
{
    $pos_str = trim((string) $pos_str);
    if ($pos_str === '') {
        return '50% 50%';
    }
    if (preg_match('/^(\d{1,3}(?:\.\d+)?%)\s+(\d{1,3}(?:\.\d+)?%)$/', $pos_str, $m)) {
        $x = max(0.0, min(100.0, (float) $m[1]));
        $y = max(0.0, min(100.0, (float) $m[2]));
        return rtrim(rtrim(number_format($x, 1, '.', ''), '0'), '.') . '% ' .
            rtrim(rtrim(number_format($y, 1, '.', ''), '0'), '.') . '%';
    }
    return '50% 50%';
}

function normalisasi_zoom_foto_notif(float|int|string $zoom_val): float
{
    $z = (float) $zoom_val;
    if ($z < 1.0 || $z > 3.0) {
        return 1.0;
    }
    return round($z, 2);
}

function format_waktu_relatif_id(?string $datetime_str): string
{
    if ($datetime_str === null || trim($datetime_str) === '') {
        return 'Baru saja';
    }
    $ts = strtotime($datetime_str);
    if ($ts === false) {
        return 'Baru saja';
    }

    $diff = time() - $ts;
    if ($diff < 0) {
        return format_tanggal_id_bersama($datetime_str) . ' WITA';
    }
    if ($diff < 60) {
        return 'Baru saja';
    }
    if ($diff < 3600) {
        return intdiv($diff, 60) . ' menit lalu';
    }
    if ($diff < 86400) {
        return intdiv($diff, 3600) . ' jam lalu';
    }
    if ($diff < 604800) {
        return intdiv($diff, 86400) . ' hari lalu';
    }

    return format_tanggal_id_bersama($datetime_str) . ' WITA';
}

// Proses aksi POST: tandai_dibaca, tandai_semua_dibaca, hapus_notif, bersihkan_terhapus
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $aksi = trim((string) ($_POST['aksi'] ?? ''));

    if ($aksi === 'simpan_preferensi_notifikasi') {
        $token = (string) ($_POST['csrf_token'] ?? '');
        $pengingat = (string) ($_POST['pengingat'] ?? '1d');
        if (!hash_equals($csrf_preferensi_notifikasi, $token)) {
            $_SESSION['flash_preferensi_notifikasi'] = ['error', 'Pengaturan tidak tersimpan. Muat ulang halaman dan coba lagi.'];
        } elseif (!in_array($pengingat, ['none', '1d', '3h', 'both'], true) || !$preferensi_tabel_siap) {
            $_SESSION['flash_preferensi_notifikasi'] = ['error', 'Pengaturan notifikasi belum dapat disimpan.'];
        } else {
            $pilih_tugas = isset($_POST['notif_tugas']) ? 1 : 0;
            $pilih_jadwal = isset($_POST['notif_jadwal']) ? 1 : 0;
            $pilih_keuangan = isset($_POST['notif_keuangan']) ? 1 : 0;
            $stmt_preferensi = mysqli_prepare(
                $koneksi,
                "INSERT INTO preferensi_notifikasi (id_pengguna, tugas, jadwal, keuangan, pengingat)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE tugas = VALUES(tugas), jadwal = VALUES(jadwal),
                    keuangan = VALUES(keuangan), pengingat = VALUES(pengingat)"
            );
            if ($stmt_preferensi) {
                mysqli_stmt_bind_param($stmt_preferensi, 'iiiis', $id_pengguna, $pilih_tugas, $pilih_jadwal, $pilih_keuangan, $pengingat);
                $berhasil_simpan_preferensi = mysqli_stmt_execute($stmt_preferensi);
                if (!$berhasil_simpan_preferensi) {
                    error_log('Gagal menyimpan preferensi notifikasi: ' . mysqli_stmt_error($stmt_preferensi));
                }
                mysqli_stmt_close($stmt_preferensi);
                $_SESSION['flash_preferensi_notifikasi'] = $berhasil_simpan_preferensi
                    ? ['success', 'Pengaturan notifikasi berhasil disimpan.']
                    : ['error', 'Pengaturan notifikasi gagal disimpan.'];
            } else {
                error_log('Gagal menyiapkan penyimpanan preferensi notifikasi: ' . mysqli_error($koneksi));
                $_SESSION['flash_preferensi_notifikasi'] = ['error', 'Pengaturan notifikasi gagal disimpan.'];
            }
        }
        header('Location: notifikasi.php?status=pengaturan#pengaturan-notifikasi');
        exit;
    }

    if ($aksi === 'tandai_dibaca') {
        $id_notif = trim((string) ($_POST['id_notif'] ?? ''));
        if ($id_notif !== '' && !in_array($id_notif, $_SESSION[$session_notif_key]['dibaca'], true)) {
            $_SESSION[$session_notif_key]['dibaca'][] = $id_notif;
        }
        header("Location: notifikasi.php?status=dibaca");
        exit;
    }

    if ($aksi === 'tandai_semua_dibaca') {
        $semua_id = $_POST['semua_id_notif'] ?? [];
        if (is_array($semua_id)) {
            foreach ($semua_id as $item_id) {
                $bersih_id = trim((string) $item_id);
                if ($bersih_id !== '' && !in_array($bersih_id, $_SESSION[$session_notif_key]['dibaca'], true)) {
                    $_SESSION[$session_notif_key]['dibaca'][] = $bersih_id;
                }
            }
        }
        header("Location: notifikasi.php?status=semua_dibaca");
        exit;
    }

    if ($aksi === 'hapus_notif') {
        $id_notif = trim((string) ($_POST['id_notif'] ?? ''));
        if ($id_notif !== '' && !in_array($id_notif, $_SESSION[$session_notif_key]['dihapus'], true)) {
            $_SESSION[$session_notif_key]['dihapus'][] = $id_notif;
        }
        header("Location: notifikasi.php?status=dihapus");
        exit;
    }

    if ($aksi === 'reset_notifikasi') {
        $_SESSION[$session_notif_key] = [
            'dibaca'  => [],
            'dihapus' => [],
        ];
        header("Location: notifikasi.php?status=reset");
        exit;
    }
}

$pesan_alert = '';
$tipe_alert  = 'info';
$flash_preferensi = $_SESSION['flash_preferensi_notifikasi'] ?? null;
unset($_SESSION['flash_preferensi_notifikasi']);
if (is_array($flash_preferensi) && isset($flash_preferensi[0], $flash_preferensi[1])) {
    $tipe_alert = (string) $flash_preferensi[0];
    $pesan_alert = (string) $flash_preferensi[1];
}
$status_get  = (string) ($_GET['status'] ?? '');
if ($pesan_alert === '' && $status_get === 'dibaca') {
    $pesan_alert = 'Notifikasi ditandai telah dibaca.';
    $tipe_alert  = 'success';
} elseif ($pesan_alert === '' && $status_get === 'semua_dibaca') {
    $pesan_alert = 'Semua notifikasi telah ditandai dibaca.';
    $tipe_alert  = 'success';
} elseif ($pesan_alert === '' && $status_get === 'dihapus') {
    $pesan_alert = 'Notifikasi dihapus dari tampilan daftar.';
    $tipe_alert  = 'success';
} elseif ($pesan_alert === '' && $status_get === 'reset') {
    $pesan_alert = 'Status baca & arsip notifikasi berhasil dimuat ulang.';
    $tipe_alert  = 'info';
}

// Ambil data pengguna aktif untuk topbar & hak akses
$nama_lengkap     = $_SESSION['nama_lengkap'] ?? 'BERLIN SEPTENUS ZALUKHU';
$nama_panggilan   = $_SESSION['nama_panggilan'] ?? 'Berlin';
$email_pengguna   = $_SESSION['email'] ?? '';
$info_kontak      = $email_pengguna !== '' ? $email_pengguna : 'Akun Mahasiswa Aktif';
$peran_pengguna   = $_SESSION['peran'] ?? 'mahasiswa';
$gambar_profil_db = 'default.png';

$stmt_user = mysqli_prepare(
    $koneksi,
    "SELECT nama_lengkap, nama_panggilan, email, peran, gambar_profil
     FROM pengguna
     WHERE id_pengguna = ?
     LIMIT 1"
);
if ($stmt_user) {
    mysqli_stmt_bind_param($stmt_user, 'i', $id_pengguna);
    mysqli_stmt_execute($stmt_user);
    $res_user = mysqli_stmt_get_result($stmt_user);
    $row_user = mysqli_fetch_assoc($res_user);
    mysqli_stmt_close($stmt_user);

    if ($row_user) {
        $nama_lengkap     = $row_user['nama_lengkap'] ?: $nama_lengkap;
        $nama_panggilan   = $row_user['nama_panggilan'] ?: $nama_panggilan;
        $info_kontak      = $row_user['email'] ?: $info_kontak;
        $peran_pengguna   = $row_user['peran'] ?: $peran_pengguna;
        $gambar_profil_db = trim((string) ($row_user['gambar_profil'] ?? 'default.png'));
    }
}

$is_admin    = (mb_strtolower(trim((string) $peran_pengguna), 'UTF-8') === 'admin');
$posisi_foto = normalisasi_posisi_foto_notif((string) ($_SESSION['foto_profil_pos_' . $id_pengguna] ?? '50% 50%'));
$zoom_foto   = normalisasi_zoom_foto_notif($_SESSION['foto_profil_zoom_' . $id_pengguna] ?? 1.0);

$file_profil_bersih = basename($gambar_profil_db);
$ada_foto_khusus    = ($file_profil_bersih !== '' && $file_profil_bersih !== 'default.png');
$url_foto_profil    = '';
if ($ada_foto_khusus) {
    if (is_file(__DIR__ . '/../unggah/profil/' . $file_profil_bersih)) {
        $url_foto_profil = '../unggah/profil/' . rawurlencode($file_profil_bersih);
    } elseif (is_file(__DIR__ . '/../aset/' . $file_profil_bersih)) {
        $url_foto_profil = '../aset/' . rawurlencode($file_profil_bersih);
    }
} elseif (is_file(__DIR__ . '/../aset/default.png')) {
    $url_foto_profil = '../aset/default.png';
}

$parts = preg_split('/\s+/', trim($nama_lengkap));
$inisial = '';
foreach (array_slice($parts, 0, 2) as $p) {
    if ($p !== '') {
        $inisial .= mb_strtoupper(mb_substr($p, 0, 1, 'UTF-8'), 'UTF-8');
    }
}
if ($inisial === '') {
    $inisial = 'BZ';
}

$preferensi_notifikasi = ambil_preferensi_notifikasi_bersama($koneksi, $id_pengguna);
$notifikasi_mentah = ambil_notifikasi_pengguna_bersama($koneksi, $id_pengguna, $preferensi_notifikasi);

// Saring notifikasi yang dihapus & tambahkan status dibaca
$daftar_dihapus = $_SESSION[$session_notif_key]['dihapus'] ?? [];
$daftar_dibaca  = $_SESSION[$session_notif_key]['dibaca'] ?? [];

$notifikasi_aktif = [];
foreach ($notifikasi_mentah as $item) {
    if (in_array($item['id'], $daftar_dihapus, true)) {
        continue;
    }
    $item['sudah_dibaca'] = in_array($item['id'], $daftar_dibaca, true);
    $item['waktu_tampil'] = format_waktu_relatif_id($item['waktu_raw']);
    $notifikasi_aktif[] = $item;
}

usort($notifikasi_aktif, static function (array $a, array $b): int {
    if (($a['sudah_dibaca'] ?? false) !== ($b['sudah_dibaca'] ?? false)) {
        return ($a['sudah_dibaca'] ?? false) ? 1 : -1;
    }
    return ((int) ($b['sort_ts'] ?? 0)) <=> ((int) ($a['sort_ts'] ?? 0));
});

$jumlah_belum_dibaca = 0;
foreach ($notifikasi_aktif as $n_cek) {
    if (!($n_cek['sudah_dibaca'] ?? false)) {
        $jumlah_belum_dibaca++;
    }
}

$filter_kat = trim((string) ($_GET['kategori'] ?? 'semua'));
$kategori_valid = ['semua', 'belum_dibaca', 'tugas', 'jadwal', 'keuangan'];
if (!in_array($filter_kat, $kategori_valid, true)) {
    $filter_kat = 'semua';
}

$kata_cari_notif = trim((string) ($_GET['cari'] ?? ''));

$notifikasi_tampil = array_values(array_filter($notifikasi_aktif, static function (array $n) use ($filter_kat, $kata_cari_notif): bool {
    if ($filter_kat === 'belum_dibaca' && ($n['sudah_dibaca'] ?? false)) {
        return false;
    }
    if (!in_array($filter_kat, ['semua', 'belum_dibaca'], true) && ($n['kategori'] ?? '') !== $filter_kat) {
        return false;
    }
    if ($kata_cari_notif !== '') {
        $needle = mb_strtolower($kata_cari_notif, 'UTF-8');
        $hay_j  = mb_strtolower((string) ($n['judul'] ?? ''), 'UTF-8');
        $hay_p  = mb_strtolower((string) ($n['pesan'] ?? ''), 'UTF-8');
        if (!str_contains($hay_j, $needle) && !str_contains($hay_p, $needle)) {
            return false;
        }
    }
    return true;
}));
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifikasi &amp; Pesan - Studitman</title>
    <link rel="icon" type="image/png" href="../aset/logo_studitman.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        display: ['Plus Jakarta Sans', 'sans-serif'],
                    },
                    colors: {
                        brand: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            500: '#2563eb',
                            600: '#1d4ed8',
                            700: '#1742b8',
                            800: '#143696',
                            900: '#112c78',
                        }
                    }
                }
            }
        }
    </script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            -webkit-tap-highlight-color: transparent;
        }

        h1,
        h2,
        h3,
        .font-display {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
    </style>
</head>

<body class="bg-slate-50/80 text-slate-900 min-h-screen overflow-x-hidden">
    <div class="min-h-screen lg:flex">

        <!-- Overlay Mobile Sidebar -->
        <div id="sidebarOverlay" class="fixed inset-0 bg-slate-900/40 z-30 hidden lg:hidden"></div>

        <!-- Sidebar Kiri (flex konsisten walaupun konten digulir) -->
        <aside id="sidebar" class="fixed inset-y-0 left-0 z-40 w-64 max-w-[82vw] lg:max-w-none h-dvh bg-white border-r border-slate-200/80 flex flex-col justify-between overflow-hidden transform -translate-x-full lg:translate-x-0 transition-transform duration-200 ease-out shrink-0">
            <div class="min-h-0 flex-1 overflow-y-auto flex flex-col">
                <!-- Brand Header -->
                <div class="h-16 px-5 sm:px-6 border-b border-slate-100 flex items-center justify-between shrink-0">
                    <a href="<?= $is_admin ? 'dasbor_admin.php' : 'dasbor.php'; ?>" class="inline-flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-brand-50 p-1 flex items-center justify-center overflow-hidden border border-brand-100 shrink-0">
                            <img
                                src="../aset/logo_studitman.png"
                                alt="Logo Studitman"
                                class="w-full h-full object-contain"
                                onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden');">
                            <i class="fa-solid fa-graduation-cap text-brand-700 text-base hidden"></i>
                        </div>
                        <span class="font-display text-lg font-bold text-slate-900 tracking-tight truncate">Studitman</span>
                    </a>
                    <button id="closeSidebarBtn" class="lg:hidden text-slate-400 hover:text-slate-600 p-2 rounded-lg" aria-label="Tutup menu">
                        <i class="fa-solid fa-xmark text-lg"></i>
                    </button>
                </div>

                <!-- Navigasi -->
                <nav class="p-4 space-y-6 text-sm flex-1" aria-label="Navigasi utama">
                    <div>
                        <p class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                            Menu Utama
                        </p>
                        <ul class="space-y-1">
                            <li>
                                <a href="<?= $is_admin ? 'dasbor_admin.php' : 'dasbor.php'; ?>" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
                                    <i class="fa-solid fa-house w-4 text-center text-slate-400"></i>
                                    <span>Beranda</span>
                                </a>
                            </li>
                            <li>
                                <button type="button" onclick="toggleSubmenu('submenuTransaksi', 'chevronTransaksi')" class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
                                    <span class="flex items-center gap-3">
                                        <i class="fa-solid fa-wallet w-4 text-center text-slate-400"></i>
                                        <span>Transaksi</span>
                                    </span>
                                    <i id="chevronTransaksi" class="fa-solid fa-chevron-down text-xs text-slate-400 transition-transform"></i>
                                </button>
                                <ul id="submenuTransaksi" class="mt-1 ml-7 space-y-1 hidden">
                                    <li>
                                        <a href="transaksi.php" class="block px-3 py-1.5 rounded-lg text-slate-600 hover:bg-slate-50 hover:text-brand-600">
                                            Riwayat Transaksi
                                        </a>
                                    </li>
                                    <li>
                                        <a href="simpan_pinjam.php" class="block px-3 py-1.5 rounded-lg text-slate-600 hover:bg-slate-50 hover:text-brand-600">
                                            Simpan Pinjam
                                        </a>
                                    </li>
                                </ul>
                            </li>
                        </ul>
                    </div>

                    <div>
                        <p class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                            Perkuliahan
                        </p>
                        <ul class="space-y-1">
                            <li>
                                <button type="button" onclick="toggleSubmenu('submenuPerkuliahan', 'chevronPerkuliahan')" class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
                                    <span class="flex items-center gap-3">
                                        <i class="fa-solid fa-user-graduate w-4 text-center text-slate-400"></i>
                                        <span>Perkuliahan</span>
                                    </span>
                                    <i id="chevronPerkuliahan" class="fa-solid fa-chevron-down text-xs text-slate-400 transition-transform"></i>
                                </button>
                                <ul id="submenuPerkuliahan" class="mt-1 ml-7 space-y-1 hidden">
                                    <li>
                                        <a href="jadwal_mata_kuliah.php" class="block px-3 py-1.5 rounded-lg text-slate-500 hover:bg-slate-50 hover:text-slate-900">
                                            Mata Kuliah Hari Ini
                                        </a>
                                    </li>
                                    <li>
                                        <a href="tugas.php" class="block px-3 py-1.5 rounded-lg text-slate-500 hover:bg-slate-50 hover:text-slate-900">
                                            Daftar Tugas
                                        </a>
                                    </li>
                                    <li>
                                        <a href="mata_kuliah.php" class="block px-3 py-1.5 rounded-lg text-slate-500 hover:bg-slate-50 hover:text-slate-900">
                                            Daftar Mata Kuliah
                                        </a>
                                    </li>
                                </ul>
                            </li>
                            <li>
                                <a href="catatan.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
                                    <i class="fa-solid fa-book w-4 text-center text-slate-400"></i>
                                    <span>Catatan</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </nav>
            </div>

            <!-- Menu Bawah -->
            <div class="p-4 border-t border-slate-100 space-y-1 text-sm shrink-0 bg-white">
                <a href="profil.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
                    <i class="fa-solid fa-user w-4 text-center text-slate-400"></i>
                    <span>Profil</span>
                </a>
                <a href="bantuan.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
                    <i class="fa-solid fa-circle-question w-4 text-center text-slate-400"></i>
                    <span>Bantuan</span>
                </a>
                <a href="../autentikasi/keluar.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-rose-600 hover:bg-rose-50 font-medium transition">
                    <i class="fa-solid fa-right-from-bracket w-4 text-center"></i>
                    <span>Keluar</span>
                </a>
            </div>
        </aside>

        <!-- Area Utama -->
        <div class="flex-1 flex flex-col min-w-0 lg:pl-64">

            <!-- Topbar -->
            <header class="h-16 bg-white border-b border-slate-200/70 px-4 sm:px-8 flex items-center justify-between sticky top-0 z-20">
                <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                    <button id="openSidebarBtn" class="lg:hidden w-9 h-9 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 flex items-center justify-center shrink-0" aria-label="Buka menu">
                        <i class="fa-solid fa-bars"></i>
                    </button>
                    <nav aria-label="Breadcrumb" class="flex items-center gap-1.5 sm:gap-2 text-xs sm:text-sm truncate">
                        <a href="<?= $is_admin ? 'dasbor_admin.php' : 'dasbor.php'; ?>" class="text-slate-400 hover:text-brand-600 font-medium truncate">Beranda</a>
                        <span class="text-slate-300">/</span>
                        <span class="font-semibold text-slate-700 truncate">Notifikasi</span>
                    </nav>
                </div>

                <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                    <a href="notifikasi.php" aria-label="Notifikasi" class="relative w-9 h-9 rounded-full bg-brand-50 text-brand-600 flex items-center justify-center transition">
                        <i class="fa-solid fa-bell text-sm"></i>
                        <?php if ($jumlah_belum_dibaca > 0): ?>
                            <span class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-bold flex items-center justify-center">
                                <?= $jumlah_belum_dibaca > 99 ? '99+' : $jumlah_belum_dibaca; ?>
                            </span>
                        <?php endif; ?>
                    </a>
                    <div class="relative flex items-center gap-1">
                        <button
                            type="button"
                            data-buka-gambar-profil
                            aria-label="Lihat foto profil"
                            title="Lihat foto profil"
                            class="w-9 h-9 rounded-full bg-slate-100 text-slate-700 text-xs font-bold overflow-hidden flex items-center justify-center hover:ring-2 hover:ring-brand-500/30 transition cursor-pointer">
                            <?php if ($url_foto_profil !== ''): ?>
                                <img
                                    src="<?= htmlspecialchars($url_foto_profil, ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="Foto profil <?= htmlspecialchars($nama_lengkap, ENT_QUOTES, 'UTF-8'); ?>"
                                    class="w-full h-full object-cover"
                                    style="object-position: <?= htmlspecialchars($posisi_foto, ENT_QUOTES, 'UTF-8'); ?>; transform: scale(<?= htmlspecialchars((string) $zoom_foto, ENT_QUOTES, 'UTF-8'); ?>);">
                            <?php else: ?>
                                <span><?= htmlspecialchars($inisial, ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                        </button>
                        <button type="button" id="profileMenuBtn" aria-label="Menu akun" class="w-7 h-9 rounded-full hover:bg-slate-100 flex items-center justify-center transition cursor-pointer">
                            <i class="fa-solid fa-chevron-down text-xs text-slate-400"></i>
                        </button>
                        <div id="profileDropdown" class="hidden absolute right-0 top-full mt-2 w-52 bg-white rounded-xl shadow-lg border border-slate-100 py-1.5 text-sm z-30">
                            <div class="px-3.5 py-2 border-b border-slate-100">
                                <p class="font-semibold text-slate-800 truncate"><?= htmlspecialchars($nama_panggilan, ENT_QUOTES, 'UTF-8'); ?></p>
                                <p class="text-xs text-slate-400 truncate"><?= htmlspecialchars($info_kontak, ENT_QUOTES, 'UTF-8'); ?></p>
                            </div>
                            <a href="profil.php" class="block px-3.5 py-2 text-slate-600 hover:bg-slate-50">Profil Saya</a>
                            <a href="../autentikasi/keluar.php" class="block px-3.5 py-2 text-rose-600 hover:bg-rose-50">Keluar</a>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Konten Utama -->
            <main class="flex-1 px-4 sm:px-8 py-6 sm:py-7 max-w-6xl w-full mx-auto space-y-5 sm:space-y-6">

                <!-- Header Halaman & Tombol Aksi -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3.5">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <h1 class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900">
                                Notifikasi &amp; Pesan
                            </h1>
                            <span class="px-3 py-1 rounded-full text-xs font-semibold <?= $jumlah_belum_dibaca > 0 ? 'bg-brand-50 text-brand-700 border border-brand-200/70' : 'bg-slate-100 text-slate-500'; ?>">
                                <?= $jumlah_belum_dibaca; ?> belum dibaca
                            </span>
                        </div>
                        <p class="text-xs sm:text-sm text-slate-400 mt-1">
                            Pengingat tugas, jadwal kuliah, dan transaksi yang kamu pilih.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <?php if ($jumlah_belum_dibaca > 0): ?>
                            <form method="POST" action="notifikasi.php" class="inline">
                                <input type="hidden" name="aksi" value="tandai_semua_dibaca">
                                <?php foreach ($notifikasi_aktif as $n_all): ?>
                                    <input type="hidden" name="semua_id_notif[]" value="<?= htmlspecialchars((string) $n_all['id'], ENT_QUOTES, 'UTF-8'); ?>">
                                <?php endforeach; ?>
                                <button
                                    type="submit"
                                    class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs sm:text-sm font-semibold shadow-sm transition cursor-pointer">
                                    <i class="fa-solid fa-check-double text-xs"></i>
                                    <span>Tandai semua dibaca</span>
                                </button>
                            </form>
                        <?php endif; ?>

                        <?php if (!empty($daftar_dihapus) || !empty($daftar_dibaca)): ?>
                            <form method="POST" action="notifikasi.php" class="inline">
                                <input type="hidden" name="aksi" value="reset_notifikasi">
                                <button
                                    type="submit"
                                    class="inline-flex items-center justify-center gap-2 px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs sm:text-sm font-semibold transition cursor-pointer">
                                    <i class="fa-solid fa-rotate-left text-xs text-slate-500"></i>
                                    <span>Muat ulang status</span>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($pesan_alert !== ''): ?>
                    <?php
                    $alert_cls = match ($tipe_alert) {
                        'success' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                        'error'   => 'bg-rose-50 text-rose-800 border-rose-200',
                        default   => 'bg-blue-50 text-blue-800 border-blue-200',
                    };
                    ?>
                    <div class="px-4 py-3 rounded-2xl border text-xs sm:text-sm flex items-center justify-between gap-3 <?= $alert_cls; ?>" role="alert">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <i class="fa-solid fa-circle-info shrink-0"></i>
                            <span><?= htmlspecialchars($pesan_alert, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <button type="button" onclick="this.parentElement.remove()" class="text-current/70 hover:text-current shrink-0 p-1" aria-label="Tutup pesan">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                <?php endif; ?>

                <section id="pengaturan-notifikasi" class="rounded-2xl border border-slate-200/80 bg-white p-5 sm:p-6 shadow-2xs" aria-labelledby="heading-preferensi-notif">
                    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                        <div>
                            <h2 id="heading-preferensi-notif" class="font-display text-lg font-bold text-slate-900">Pengaturan notifikasi</h2>
                            <p class="mt-1 text-xs sm:text-sm text-slate-500">Pilih pengingat yang ingin kamu lihat di aplikasi.</p>
                        </div>
                        <span class="inline-flex items-center gap-2 rounded-full bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-600">
                            <i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i>Dalam aplikasi
                        </span>
                    </div>
                    <?php if (!$preferensi_tabel_siap): ?>
                        <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
                            Pengaturan belum dapat dibaca dari database. Periksa koneksi dan izin database.
                        </p>
                    <?php endif; ?>
                    <form method="POST" action="notifikasi.php#pengaturan-notifikasi" class="mt-4 grid grid-cols-1 lg:grid-cols-[1fr_auto] gap-4 items-end">
                        <input type="hidden" name="aksi" value="simpan_preferensi_notifikasi">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_preferensi_notifikasi, ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-3.5 cursor-pointer">
                                <input type="checkbox" name="notif_tugas" value="1" <?= $preferensi_notifikasi['tugas'] === 1 ? 'checked' : ''; ?> class="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-700 focus:ring-brand-600">
                                <span><strong class="block text-sm text-slate-800">Tenggat tugas</strong><span class="text-xs text-slate-500">Pengingat sebelum tugas jatuh tempo.</span></span>
                            </label>
                            <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-3.5 cursor-pointer">
                                <input type="checkbox" name="notif_jadwal" value="1" <?= $preferensi_notifikasi['jadwal'] === 1 ? 'checked' : ''; ?> class="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-700 focus:ring-brand-600">
                                <span><strong class="block text-sm text-slate-800">Jadwal kuliah</strong><span class="text-xs text-slate-500">Kelas yang dimulai dalam 2 jam.</span></span>
                            </label>
                            <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-3.5 cursor-pointer">
                                <input type="checkbox" name="notif_keuangan" value="1" <?= $preferensi_notifikasi['keuangan'] === 1 ? 'checked' : ''; ?> class="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-700 focus:ring-brand-600">
                                <span><strong class="block text-sm text-slate-800">Transaksi keuangan</strong><span class="text-xs text-slate-500">Transaksi yang dicatat dalam 24 jam terakhir.</span></span>
                            </label>
                        </div>
                        <div class="flex flex-wrap items-end gap-3">
                            <label for="pilihanWaktuPengingat" class="min-w-[220px] flex-1">
                                <span class="mb-1.5 block text-xs font-semibold text-slate-600">Waktu pengingat tugas</span>
                                <select id="pilihanWaktuPengingat" name="pengingat" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-800">
                                    <option value="1d" <?= $preferensi_notifikasi['pengingat'] === '1d' ? 'selected' : ''; ?>>H-1 (1 hari sebelumnya)</option>
                                    <option value="3h" <?= $preferensi_notifikasi['pengingat'] === '3h' ? 'selected' : ''; ?>>3 jam sebelumnya</option>
                                    <option value="both" <?= $preferensi_notifikasi['pengingat'] === 'both' ? 'selected' : ''; ?>>H-1 dan 3 jam sebelumnya</option>
                                    <option value="none" <?= $preferensi_notifikasi['pengingat'] === 'none' ? 'selected' : ''; ?>>Tanpa pengingat tenggat</option>
                                </select>
                            </label>
                            <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-800">
                                <i class="fa-solid fa-check" aria-hidden="true"></i>Simpan
                            </button>
                        </div>
                    </form>
                </section>

                <!-- Filter Kategori & Pencarian -->
                <form method="GET" action="notifikasi.php" id="formFilterNotif" class="space-y-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <?php
                        $tabs_filter = [
                            'semua'        => 'Semua',
                            'belum_dibaca' => 'Belum dibaca',
                            'tugas'        => 'Tugas',
                            'jadwal'       => 'Jadwal',
                            'keuangan'     => 'Keuangan',
                        ];
                        foreach ($tabs_filter as $key_tab => $label_tab):
                            $aktif_tab = ($filter_kat === $key_tab);
                            $query_tab = ['kategori' => $key_tab];
                            if ($kata_cari_notif !== '') {
                                $query_tab['cari'] = $kata_cari_notif;
                            }
                            $url_tab = 'notifikasi.php?' . http_build_query($query_tab);
                        ?>
                            <a
                                href="<?= htmlspecialchars($url_tab, ENT_QUOTES, 'UTF-8'); ?>"
                                class="px-3.5 py-2 rounded-xl text-xs font-semibold border transition <?= $aktif_tab
                                                                                                            ? 'bg-brand-600 text-white border-brand-600 shadow-2xs'
                                                                                                            : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50 hover:text-slate-900'; ?>">
                                <?= htmlspecialchars($label_tab, ENT_QUOTES, 'UTF-8'); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </span>
                        <input
                            type="search"
                            name="cari"
                            id="inputCariNotif"
                            value="<?= htmlspecialchars($kata_cari_notif, ENT_QUOTES, 'UTF-8'); ?>"
                            placeholder="Cari notifikasi atau pesan..."
                            aria-label="Cari notifikasi atau pesan"
                            class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                    </div>
                </form>

                <!-- Daftar Notifikasi -->
                <?php if (!empty($notifikasi_tampil)): ?>
                    <div id="daftarNotifikasi" class="space-y-3">
                        <?php foreach ($notifikasi_tampil as $notif): ?>
                            <?php
                            $sudah_baca = (bool) ($notif['sudah_dibaca'] ?? false);
                            $kat_n      = (string) ($notif['kategori'] ?? 'sistem');
                            $tingkat_n  = (string) ($notif['tingkat'] ?? 'info');

                            $ikon_cls = match ($kat_n) {
                                'tugas'       => ($tingkat_n === 'mendesak' ? 'fa-hourglass-end bg-rose-50 text-rose-600 border-rose-200/80' : 'fa-list-check bg-indigo-50 text-indigo-600 border-indigo-200/80'),
                                'jadwal'      => 'fa-calendar-day bg-blue-50 text-brand-600 border-blue-200/80',
                                'perkuliahan' => 'fa-calendar-day bg-blue-50 text-brand-600 border-blue-200/80',
                                'keuangan'    => ($tingkat_n === 'sukses' ? 'fa-arrow-down bg-emerald-50 text-emerald-600 border-emerald-200/80' : 'fa-wallet bg-amber-50 text-amber-600 border-amber-200/80'),
                                'catatan'     => 'fa-book bg-emerald-50 text-emerald-600 border-emerald-200/80',
                                default       => 'fa-bell bg-slate-100 text-slate-600 border-slate-200/80',
                            };

                            $badge_kat = match ($kat_n) {
                                'tugas'       => 'Tugas',
                                'jadwal'      => 'Jadwal',
                                'perkuliahan' => 'Perkuliahan',
                                'keuangan'    => 'Transaksi',
                                'catatan'     => 'Catatan',
                                default       => 'Sistem',
                            };

                            $teks_cari_n = mb_strtolower(
                                (string) ($notif['judul'] ?? '') . ' ' . (string) ($notif['pesan'] ?? '') . ' ' . $badge_kat,
                                'UTF-8'
                            );
                            ?>
                            <article
                                data-item-notif
                                data-cari-notif="<?= htmlspecialchars($teks_cari_n, ENT_QUOTES, 'UTF-8'); ?>"
                                class="rounded-2xl border p-4 sm:p-5 transition flex flex-col sm:flex-row sm:items-start justify-between gap-4 <?= $sudah_baca
                                                                                                                                                    ? 'bg-white/75 border-slate-200/70'
                                                                                                                                                    : 'bg-white border-brand-200/90 shadow-2xs'; ?>">
                                <div class="flex items-start gap-3.5 min-w-0">
                                    <div class="w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 mt-0.5 <?= $ikon_cls; ?>">
                                        <i class="fa-solid <?= explode(' ', $ikon_cls)[0]; ?> text-sm"></i>
                                    </div>

                                    <div class="min-w-0 space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="px-2.5 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[11px] font-semibold">
                                                <?= htmlspecialchars($badge_kat, ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                            <?php if (!$sudah_baca): ?>
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-brand-50 text-brand-700 text-[11px] font-semibold">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-brand-600"></span>
                                                    <span>Baru</span>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-[11px] text-slate-400 font-medium">Sudah dibaca</span>
                                            <?php endif; ?>
                                            <span class="text-xs text-slate-400">
                                                &middot; <?= htmlspecialchars((string) ($notif['waktu_tampil'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </div>

                                        <h2 class="font-display text-sm sm:text-base font-bold text-slate-900 break-words">
                                            <?= htmlspecialchars((string) ($notif['judul'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                        </h2>
                                        <p class="text-xs sm:text-sm text-slate-500 leading-relaxed break-words">
                                            <?= htmlspecialchars((string) ($notif['pesan'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                        </p>
                                    </div>
                                </div>

                                <div class="flex items-center justify-end sm:justify-start gap-2 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100">
                                    <?php if (!empty($notif['tautan'])): ?>
                                        <a
                                            href="<?= htmlspecialchars((string) $notif['tautan'], ENT_QUOTES, 'UTF-8'); ?>"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-brand-50 hover:bg-brand-100 text-brand-700 text-xs font-semibold transition">
                                            <span><?= htmlspecialchars((string) ($notif['label_link'] ?? 'Buka'), ENT_QUOTES, 'UTF-8'); ?></span>
                                            <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                        </a>
                                    <?php endif; ?>

                                    <?php if (!$sudah_baca): ?>
                                        <form method="POST" action="notifikasi.php" class="inline">
                                            <input type="hidden" name="aksi" value="tandai_dibaca">
                                            <input type="hidden" name="id_notif" value="<?= htmlspecialchars((string) $notif['id'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <button
                                                type="submit"
                                                title="Tandai telah dibaca"
                                                class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition cursor-pointer">
                                                Tandai dibaca
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="POST" action="notifikasi.php" class="inline">
                                        <input type="hidden" name="aksi" value="hapus_notif">
                                        <input type="hidden" name="id_notif" value="<?= htmlspecialchars((string) $notif['id'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <button
                                            type="submit"
                                            aria-label="Hapus notifikasi"
                                            title="Hapus notifikasi"
                                            class="w-8 h-8 rounded-xl border border-slate-200 hover:bg-rose-50 hover:border-rose-200 text-slate-400 hover:text-rose-600 flex items-center justify-center transition cursor-pointer">
                                            <i class="fa-regular fa-trash-can text-xs"></i>
                                        </button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <div id="hasilNotifKosong" class="hidden rounded-2xl bg-white border border-slate-200/80 p-8 text-center space-y-2">
                        <p class="font-display text-sm font-bold text-slate-800">Tidak ada notifikasi yang cocok</p>
                        <p class="text-xs text-slate-400">Coba kata kunci lain pada kolom pencarian.</p>
                    </div>
                <?php else: ?>
                    <section class="rounded-2xl bg-white border border-slate-200/80 p-8 sm:p-10 text-center space-y-3 shadow-2xs">
                        <div class="w-12 h-12 rounded-2xl bg-brand-50 text-brand-600 flex items-center justify-center mx-auto">
                            <i class="fa-regular fa-bell-slash text-lg"></i>
                        </div>
                        <h2 class="font-display text-base font-bold text-slate-900">
                            Tidak ada notifikasi atau pesan
                        </h2>
                        <p class="text-xs sm:text-sm text-slate-400 max-w-md mx-auto">
                            Belum ada pemberitahuan baru untuk filter yang dipilih.
                        </p>
                    </section>
                <?php endif; ?>

                <p class="text-xs text-slate-400">
                    Menampilkan <span id="jumlahNotifFooter"><?= count($notifikasi_tampil); ?></span> notifikasi
                </p>
            </main>

            <!-- Footer -->
            <footer class="border-t border-slate-200/75 bg-white/80 px-4 sm:px-8 py-4">
                <div class="max-w-6xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-slate-500 text-center sm:text-left">
                    <p>&copy; 2026 Studitman. Hak cipta dilindungi.</p>
                    <button
                        type="button"
                        id="btnKontributorPengembang"
                        class="font-semibold text-brand-600 hover:text-brand-700 hover:underline transition cursor-pointer">
                        Kontributor &amp; Pengembang
                    </button>
                </div>
            </footer>
        </div>
    </div>

    <!-- Modal Kontributor & Pengembang -->
    <div
        id="modalKontributorPengembang"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/50 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalKontributorTitle">
        <div class="w-full max-w-lg bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[90dvh] flex flex-col">
            <div class="px-5 sm:px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-3 shrink-0">
                <div>
                    <h2 id="modalKontributorTitle" class="font-display text-base sm:text-lg font-bold text-slate-900">
                        Kontributor &amp; Pengembang
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">Tim pengembang dan kontributor proyek Studitman.</p>
                </div>
                <button
                    type="button"
                    id="closeModalKontributorBtn"
                    aria-label="Tutup modal kontributor dan pengembang"
                    class="w-9 h-9 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer shrink-0">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>
            <div class="p-4 sm:p-6 space-y-3 overflow-y-auto">
                <div class="flex items-center gap-3.5 p-3.5 rounded-2xl border border-slate-100 bg-slate-50/60">
                    <div class="w-10 h-10 rounded-full bg-brand-100 text-brand-700 flex items-center justify-center font-display font-bold text-sm shrink-0">
                        BZ
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900 truncate">Berlin Septenus Zalukhu</p>
                        <p class="text-xs text-slate-500">Lead Architect &amp; Full-Stack Developer</p>
                    </div>
                </div>

                <div class="flex items-center gap-3.5 p-3.5 rounded-2xl border border-slate-100 bg-slate-50/60">
                    <div class="w-10 h-10 rounded-full bg-brand-100 text-brand-700 flex items-center justify-center font-display font-bold text-sm shrink-0">
                        WG
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900 truncate">Walterus Gea</p>
                        <p class="text-xs text-slate-500">Supporting UI &amp; Database Developer</p>
                    </div>
                </div>

                <div class="flex items-center gap-3.5 p-3.5 rounded-2xl border border-slate-100 bg-slate-50/60">
                    <div class="w-10 h-10 rounded-full bg-brand-100 text-brand-700 flex items-center justify-center font-display font-bold text-sm shrink-0">
                        GR
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900 truncate">Gabriel Kindangen Albert Rumangkang</p>
                        <p class="text-xs text-slate-500">Kontributor &amp; Dokumentasi</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Lihat Gambar Profil -->
    <div
        id="modalLihatFotoProfil"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/70 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalFotoProfilTitle">
        <div class="w-full max-w-md bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[90dvh] flex flex-col">
            <div class="px-5 sm:px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-3 shrink-0">
                <h2 id="modalFotoProfilTitle" class="font-display text-sm sm:text-base font-bold text-slate-900 truncate">
                    Foto Profil &mdash; <?= htmlspecialchars($nama_lengkap, ENT_QUOTES, 'UTF-8'); ?>
                </h2>
                <button
                    type="button"
                    id="closeModalFotoProfilBtn"
                    aria-label="Tutup tampilan foto"
                    class="w-9 h-9 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer shrink-0">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>
            <div class="p-6 bg-slate-50 flex flex-col items-center justify-center min-h-[260px] overflow-y-auto">
                <?php if ($url_foto_profil !== ''): ?>
                    <img
                        src="<?= htmlspecialchars($url_foto_profil, ENT_QUOTES, 'UTF-8'); ?>"
                        alt="Foto profil penuh"
                        class="max-h-[60dvh] w-auto rounded-2xl object-contain shadow-sm border border-slate-200 bg-white">
                    <a
                        href="<?= htmlspecialchars($url_foto_profil, ENT_QUOTES, 'UTF-8'); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mt-4 inline-flex items-center gap-1.5 text-xs font-semibold text-brand-600 hover:underline">
                        <i class="fa-solid fa-arrow-up-right-from-square"></i>
                        <span>Buka di tab baru</span>
                    </a>
                <?php else: ?>
                    <div class="w-24 h-24 rounded-full bg-brand-100 text-brand-700 flex items-center justify-center mb-3 text-2xl font-display font-bold">
                        <?= htmlspecialchars($inisial, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <p class="text-sm font-semibold text-slate-700">Belum ada file foto profil</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        const sidebar = document.getElementById('sidebar');
        const sidebarOverlay = document.getElementById('sidebarOverlay');
        const openSidebarBtn = document.getElementById('openSidebarBtn');
        const closeSidebarBtn = document.getElementById('closeSidebarBtn');

        function openSidebar() {
            sidebar.classList.remove('-translate-x-full');
            sidebarOverlay.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function closeSidebar() {
            sidebar.classList.add('-translate-x-full');
            sidebarOverlay.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        openSidebarBtn?.addEventListener('click', openSidebar);
        closeSidebarBtn?.addEventListener('click', closeSidebar);
        sidebarOverlay?.addEventListener('click', closeSidebar);

        window.addEventListener('resize', () => {
            if (window.innerWidth >= 1024) {
                sidebarOverlay?.classList.add('hidden');
                sidebar?.classList.remove('-translate-x-full');
                document.body.classList.remove('overflow-hidden');
            } else if (sidebar?.classList.contains('-translate-x-full')) {
                sidebarOverlay?.classList.add('hidden');
            }
        });

        function toggleSubmenu(menuId, chevronId) {
            const menu = document.getElementById(menuId);
            const chevron = document.getElementById(chevronId);
            menu?.classList.toggle('hidden');
            chevron?.classList.toggle('rotate-180');
        }

        const profileMenuBtn = document.getElementById('profileMenuBtn');
        const profileDropdown = document.getElementById('profileDropdown');

        profileMenuBtn?.addEventListener('click', (e) => {
            e.stopPropagation();
            profileDropdown?.classList.toggle('hidden');
        });

        document.addEventListener('click', () => {
            profileDropdown?.classList.add('hidden');
        });

        // Pencarian instan notifikasi
        const inputCariNotif = document.getElementById('inputCariNotif');
        const itemsNotif = document.querySelectorAll('[data-item-notif]');
        const jumlahNotifFooter = document.getElementById('jumlahNotifFooter');
        const hasilNotifKosong = document.getElementById('hasilNotifKosong');

        inputCariNotif?.addEventListener('input', () => {
            const q = (inputCariNotif.value || '').trim().toLowerCase();
            let tampil = 0;

            itemsNotif.forEach((el) => {
                const teks = (el.getAttribute('data-cari-notif') || '').toLowerCase();
                const cocok = q === '' || teks.includes(q);
                el.classList.toggle('hidden', !cocok);
                if (cocok) tampil++;
            });

            if (jumlahNotifFooter) jumlahNotifFooter.textContent = String(tampil);
            if (hasilNotifKosong) {
                hasilNotifKosong.classList.toggle('hidden', tampil > 0 || itemsNotif.length === 0);
            }
        });

        // Modal Kontributor & Pengembang
        const modalKontributorPengembang = document.getElementById('modalKontributorPengembang');
        const btnKontributorPengembang = document.getElementById('btnKontributorPengembang');
        const closeModalKontributorBtn = document.getElementById('closeModalKontributorBtn');

        function openModalKontributor() {
            modalKontributorPengembang?.classList.remove('hidden');
            modalKontributorPengembang?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function closeModalKontributor() {
            modalKontributorPengembang?.classList.add('hidden');
            modalKontributorPengembang?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        btnKontributorPengembang?.addEventListener('click', openModalKontributor);
        closeModalKontributorBtn?.addEventListener('click', closeModalKontributor);
        modalKontributorPengembang?.addEventListener('click', (e) => {
            if (e.target === modalKontributorPengembang) closeModalKontributor();
        });

        // Modal Lihat Gambar Profil
        const urlFotoProfilSaatIni = <?= json_encode($url_foto_profil); ?>;
        const modalLihatFotoProfil = document.getElementById('modalLihatFotoProfil');
        const closeModalFotoProfilBtn = document.getElementById('closeModalFotoProfilBtn');
        const bukaGambarProfilBtns = document.querySelectorAll('[data-buka-gambar-profil]');

        function openModalLihatFoto() {
            modalLihatFotoProfil?.classList.remove('hidden');
            modalLihatFotoProfil?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function closeModalLihatFoto() {
            modalLihatFotoProfil?.classList.add('hidden');
            modalLihatFotoProfil?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        bukaGambarProfilBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                if (urlFotoProfilSaatIni) {
                    window.open(urlFotoProfilSaatIni, '_blank', 'noopener,noreferrer');
                } else {
                    openModalLihatFoto();
                }
            });
        });

        closeModalFotoProfilBtn?.addEventListener('click', closeModalLihatFoto);
        modalLihatFotoProfil?.addEventListener('click', (e) => {
            if (e.target === modalLihatFotoProfil) closeModalLihatFoto();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                if (modalKontributorPengembang && !modalKontributorPengembang.classList.contains('hidden')) closeModalKontributor();
                if (modalLihatFotoProfil && !modalLihatFotoProfil.classList.contains('hidden')) closeModalLihatFoto();
            }
        });
    </script>
    <div class="h-16 lg:hidden" aria-hidden="true"></div>
    <nav aria-label="Navigasi utama" class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 backdrop-blur lg:hidden">
        <div class="grid grid-cols-4 max-w-lg mx-auto px-2 pb-[env(safe-area-inset-bottom)]">
            <a href="dasbor.php" class="flex flex-col items-center gap-1 py-2 text-slate-500 text-[10px] font-medium"><i class="fa-solid fa-house text-base" aria-hidden="true"></i><span>Beranda</span></a>
            <a href="jadwal_mata_kuliah.php" class="flex flex-col items-center gap-1 py-2 text-slate-500 text-[10px] font-medium"><i class="fa-regular fa-calendar text-base" aria-hidden="true"></i><span>Jadwal</span></a>
            <a href="tugas.php" class="flex flex-col items-center gap-1 py-2 text-slate-500 text-[10px] font-medium"><i class="fa-regular fa-file-lines text-base" aria-hidden="true"></i><span>Tugas</span></a>
            <a href="transaksi.php" class="flex flex-col items-center gap-1 py-2 text-slate-500 text-[10px] font-medium"><i class="fa-solid fa-wallet text-base" aria-hidden="true"></i><span>Transaksi</span></a>
        </div>
    </nav>
    <?php require __DIR__ . '/komponen_ux.php'; ?>
</body>

</html>