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
$pesan_alert = '';
$tipe_alert  = 'info';

$daftar_pertanyaan_keamanan = [
    'Siapa nama panggilan masa kecil Anda?',
    'Apa nama hewan peliharaan pertama Anda?',
    'Di kota mana ibu Anda lahir?',
    'Apa makanan favorit Anda saat kecil?',
    'Siapa nama guru atau dosen yang paling berkesan?',
];

function format_tanggal_id_profil(?string $tgl_str): string
{
    if (!$tgl_str) {
        return '—';
    }
    $ts = strtotime($tgl_str);
    if ($ts === false) {
        return '—';
    }
    $bulan = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember'
    ];
    $tgl = (int) date('j', $ts);
    $bln = $bulan[(int) date('n', $ts)] ?? '';
    $thn = date('Y', $ts);
    return "{$tgl} {$bln} {$thn}";
}

function normalisasi_posisi_foto(?string $pos_str): string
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

function normalisasi_zoom_foto(float|int|string $zoom_val): float
{
    $z = (float) $zoom_val;
    if ($z < 1.0 || $z > 3.0) {
        return 1.0;
    }
    return round($z, 2);
}

function normalisasi_jawaban_keamanan_profil(string $jawaban): string
{
    $bersih = preg_replace('/\s+/u', ' ', trim($jawaban)) ?? trim($jawaban);
    return mb_strtolower($bersih, 'UTF-8');
}

// Proses simpan perubahan profil dari modal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'update_profil') {
    $nama_lengkap_baru   = mb_substr(trim((string) ($_POST['nama_lengkap'] ?? '')), 0, 100, 'UTF-8');
    $nama_panggilan_baru = mb_substr(trim((string) ($_POST['nama_panggilan'] ?? '')), 0, 50, 'UTF-8');
    $jenis_kelamin_raw   = strtolower(trim((string) ($_POST['jenis_kelamin'] ?? '')));
    $email_baru          = mb_substr(trim((string) ($_POST['email'] ?? '')), 0, 100, 'UTF-8');
    $peran_raw           = strtolower(trim((string) ($_POST['peran'] ?? '')));
    $status_verif_raw    = strtolower(trim((string) ($_POST['status_verifikasi'] ?? '')));
    $posisi_foto_baru    = normalisasi_posisi_foto((string) ($_POST['posisi_foto'] ?? '50% 50%'));
    $zoom_foto_baru      = normalisasi_zoom_foto($_POST['zoom_foto'] ?? 1.0);

    $pertanyaan_pilihan = mb_substr(trim((string) ($_POST['pertanyaan_keamanan_pilihan'] ?? '')), 0, 150, 'UTF-8');
    $pertanyaan_kustom  = mb_substr(trim((string) ($_POST['pertanyaan_keamanan_kustom'] ?? '')), 0, 150, 'UTF-8');
    $pertanyaan_baru_in = ($pertanyaan_pilihan === '__lainnya__') ? $pertanyaan_kustom : $pertanyaan_pilihan;
    $jawaban_baru_norm  = normalisasi_jawaban_keamanan_profil((string) ($_POST['jawaban_keamanan'] ?? ''));

    $stmt_lama = mysqli_prepare(
        $koneksi,
        "SELECT nama_lengkap, nama_panggilan, jenis_kelamin, email, peran, status_verifikasi, gambar_profil,
                pertanyaan_keamanan, jawaban_keamanan_hash
         FROM pengguna
         WHERE id_pengguna = ?
         LIMIT 1"
    );
    $row_lama = null;
    if ($stmt_lama) {
        mysqli_stmt_bind_param($stmt_lama, 'i', $id_pengguna);
        mysqli_stmt_execute($stmt_lama);
        $res_lama = mysqli_stmt_get_result($stmt_lama);
        $row_lama = mysqli_fetch_assoc($res_lama);
        mysqli_stmt_close($stmt_lama);
    }

    if (!$row_lama) {
        $pesan_alert = 'Data pengguna tidak ditemukan.';
        $tipe_alert  = 'error';
    } else {
        $peran_saat_ini = strtolower(trim((string) ($row_lama['peran'] ?? 'pengguna')));
        $adalah_admin   = ($peran_saat_ini === 'admin');

        $jenis_kelamin_final = in_array($jenis_kelamin_raw, ['laki-laki', 'perempuan'], true)
            ? $jenis_kelamin_raw
            : (string) ($row_lama['jenis_kelamin'] ?? 'laki-laki');

        if ($adalah_admin) {
            $peran_final = in_array($peran_raw, ['admin', 'pengguna'], true)
                ? $peran_raw
                : (string) ($row_lama['peran'] ?? 'pengguna');

            $status_verif_final = in_array($status_verif_raw, ['belum_terverifikasi', 'terverifikasi'], true)
                ? $status_verif_raw
                : (string) ($row_lama['status_verifikasi'] ?? 'belum_terverifikasi');
        } else {
            $peran_final        = (string) ($row_lama['peran'] ?? 'pengguna');
            $status_verif_final = (string) ($row_lama['status_verifikasi'] ?? 'belum_terverifikasi');
        }

        $nama_panggilan_final = $nama_panggilan_baru !== '' ? $nama_panggilan_baru : null;
        $gambar_profil_final  = (string) ($row_lama['gambar_profil'] ?: 'default.png');

        $pertanyaan_lama_db = trim((string) ($row_lama['pertanyaan_keamanan'] ?? ''));
        $hash_lama_db       = (string) ($row_lama['jawaban_keamanan_hash'] ?? '');

        $pertanyaan_final = $pertanyaan_baru_in !== ''
            ? $pertanyaan_baru_in
            : ($pertanyaan_lama_db !== '' ? $pertanyaan_lama_db : null);

        $hash_jawaban_final = $hash_lama_db !== '' ? $hash_lama_db : null;
        $error_keamanan     = '';

        if ($jawaban_baru_norm !== '') {
            if ($pertanyaan_final === null || $pertanyaan_final === '') {
                $error_keamanan = 'Pilih atau isi pertanyaan keamanan terlebih dahulu sebelum menyimpan jawaban keamanan.';
            } else {
                $hash_jawaban_final = password_hash($jawaban_baru_norm, PASSWORD_DEFAULT);
            }
        } elseif ($pertanyaan_baru_in !== '' && $pertanyaan_baru_in !== $pertanyaan_lama_db && $hash_lama_db === '') {
            $error_keamanan = 'Isi jawaban keamanan untuk mengaktifkan pertanyaan keamanan baru.';
        }

        $error_upload = '';

        if (isset($_FILES['gambar_profil']) && ($_FILES['gambar_profil']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $err_code = (int) $_FILES['gambar_profil']['error'];
            if ($err_code !== UPLOAD_ERR_OK) {
                $error_upload = 'Gagal mengunggah foto profil.';
            } else {
                $tmp_name = (string) $_FILES['gambar_profil']['tmp_name'];
                $ukuran   = (int) ($_FILES['gambar_profil']['size'] ?? 0);
                $max_size = 5 * 1024 * 1024;

                if ($ukuran <= 0 || $ukuran > $max_size) {
                    $error_upload = 'Ukuran foto profil maksimal 5 MB.';
                } else {
                    $info_img = @getimagesize($tmp_name);
                    $mime     = $info_img['mime'] ?? '';
                    $ext_map  = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/webp' => 'webp',
                    ];

                    if (!isset($ext_map[$mime])) {
                        $error_upload = 'Format foto profil harus JPG, PNG, atau WEBP.';
                    } else {
                        $dir_upload = __DIR__ . '/../unggah/profil';
                        if (!is_dir($dir_upload)) {
                            @mkdir($dir_upload, 0775, true);
                        }
                        $nama_unik = 'profil_' . $id_pengguna . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext_map[$mime];
                        $tujuan    = $dir_upload . '/' . $nama_unik;

                        if (move_uploaded_file($tmp_name, $tujuan)) {
                            $file_lama_bersih = basename($gambar_profil_final);
                            if ($file_lama_bersih !== '' && $file_lama_bersih !== 'default.png') {
                                $path_lama = $dir_upload . '/' . $file_lama_bersih;
                                if (is_file($path_lama)) {
                                    @unlink($path_lama);
                                }
                            }
                            $gambar_profil_final = $nama_unik;
                        } else {
                            $error_upload = 'Gagal menyimpan foto profil ke folder server.';
                        }
                    }
                }
            }
        }

        if ($error_upload !== '') {
            $pesan_alert = $error_upload;
            $tipe_alert  = 'warning';
        } elseif ($error_keamanan !== '') {
            $pesan_alert = $error_keamanan;
            $tipe_alert  = 'warning';
        } elseif ($nama_lengkap_baru === '' || $email_baru === '' || !filter_var($email_baru, FILTER_VALIDATE_EMAIL)) {
            $pesan_alert = 'Nama lengkap dan email wajib diisi dengan format yang valid.';
            $tipe_alert  = 'warning';
        } else {
            $sql_upd = "UPDATE pengguna
                        SET nama_lengkap = ?,
                            nama_panggilan = ?,
                            jenis_kelamin = ?,
                            email = ?,
                            peran = ?,
                            status_verifikasi = ?,
                            gambar_profil = ?,
                            pertanyaan_keamanan = ?,
                            jawaban_keamanan_hash = ?
                        WHERE id_pengguna = ?";
            $stmt_upd = mysqli_prepare($koneksi, $sql_upd);
            if ($stmt_upd) {
                mysqli_stmt_bind_param(
                    $stmt_upd,
                    'sssssssssi',
                    $nama_lengkap_baru,
                    $nama_panggilan_final,
                    $jenis_kelamin_final,
                    $email_baru,
                    $peran_final,
                    $status_verif_final,
                    $gambar_profil_final,
                    $pertanyaan_final,
                    $hash_jawaban_final,
                    $id_pengguna
                );
                if (mysqli_stmt_execute($stmt_upd)) {
                    mysqli_stmt_close($stmt_upd);

                    $_SESSION['nama_lengkap']   = $nama_lengkap_baru;
                    $_SESSION['nama_panggilan'] = $nama_panggilan_final ?? '';
                    $_SESSION['email']          = $email_baru;
                    $_SESSION['peran']          = $peran_final;
                    $_SESSION['foto_profil_pos_' . $id_pengguna]  = $posisi_foto_baru;
                    $_SESSION['foto_profil_zoom_' . $id_pengguna] = $zoom_foto_baru;

                    header("Location: profil.php?status_profil=berhasil");
                    exit;
                }
                mysqli_stmt_close($stmt_upd);
            }

            $pesan_alert = 'Gagal memperbarui profil pengguna (pastikan email belum dipakai akun lain).';
            $tipe_alert  = 'error';
        }
    }
}

if (isset($_GET['status_profil']) && $_GET['status_profil'] === 'berhasil') {
    $pesan_alert = 'Profil pengguna berhasil diperbarui.';
    $tipe_alert  = 'success';
}

// Ambil data pengguna terbaru sesuai struktur tabel pengguna
$sql_user = "SELECT
                id_pengguna,
                nama_lengkap,
                nama_panggilan,
                jenis_kelamin,
                email,
                peran,
                status_verifikasi,
                gambar_profil,
                pertanyaan_keamanan,
                jawaban_keamanan_hash,
                dibuat_pada
             FROM pengguna
             WHERE id_pengguna = ?
             LIMIT 1";
$stmt_user = mysqli_prepare($koneksi, $sql_user);
$user = null;
if ($stmt_user) {
    mysqli_stmt_bind_param($stmt_user, 'i', $id_pengguna);
    mysqli_stmt_execute($stmt_user);
    $res_user = mysqli_stmt_get_result($stmt_user);
    $user     = mysqli_fetch_assoc($res_user);
    mysqli_stmt_close($stmt_user);
}

$nama_lengkap         = trim((string) ($user['nama_lengkap'] ?? ($_SESSION['nama_lengkap'] ?? '')));
$nama_panggilan       = trim((string) ($user['nama_panggilan'] ?? ''));
$jenis_kelamin        = trim((string) ($user['jenis_kelamin'] ?? ''));
$email_pengguna       = trim((string) ($user['email'] ?? ''));
$peran_pengguna       = trim((string) ($user['peran'] ?? ''));
$status_verifikasi    = trim((string) ($user['status_verifikasi'] ?? ''));
$gambar_profil_db     = trim((string) ($user['gambar_profil'] ?? 'default.png'));
$pertanyaan_keamanan  = trim((string) ($user['pertanyaan_keamanan'] ?? ''));
$keamanan_terpasang   = ($pertanyaan_keamanan !== '' && trim((string) ($user['jawaban_keamanan_hash'] ?? '')) !== '');
$dibuat_pada          = $user['dibuat_pada'] ?? null;

$pertanyaan_di_daftar = in_array($pertanyaan_keamanan, $daftar_pertanyaan_keamanan, true);
$nilai_select_pertanyaan = $pertanyaan_di_daftar
    ? $pertanyaan_keamanan
    : ($pertanyaan_keamanan !== '' ? '__lainnya__' : $daftar_pertanyaan_keamanan[0]);
$nilai_kustom_pertanyaan = $pertanyaan_di_daftar ? '' : $pertanyaan_keamanan;

$adalah_admin_user = (strtolower($peran_pengguna) === 'admin');

$posisi_foto = normalisasi_posisi_foto((string) ($_SESSION['foto_profil_pos_' . $id_pengguna] ?? '50% 50%'));
$zoom_foto   = normalisasi_zoom_foto($_SESSION['foto_profil_zoom_' . $id_pengguna] ?? 1.0);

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

$tampil_nama_lengkap   = $nama_lengkap !== '' ? $nama_lengkap : '—';
$tampil_nama_panggilan = $nama_panggilan !== '' ? $nama_panggilan : '—';
$tampil_jenis_kelamin  = $jenis_kelamin !== '' ? ucfirst($jenis_kelamin) : '—';
$tampil_email          = $email_pengguna !== '' ? $email_pengguna : '—';
$tampil_peran          = $peran_pengguna !== '' ? ucfirst($peran_pengguna) : '—';
$tampil_status_verif   = $status_verifikasi !== ''
    ? ($status_verifikasi === 'terverifikasi' ? 'Terverifikasi' : 'Belum Terverifikasi')
    : '—';

$tanggal_hari_ini_teks = format_tanggal_id_profil(date('Y-m-d'));
$tanggal_dibuat_teks   = format_tanggal_id_profil($dibuat_pada);
?>
<!DOCTYPE html>
<html lang="id" class="overflow-x-hidden">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Pengguna - Studitman</title>
    <link rel="icon" type="image/png" href="../aset/logo_studitman.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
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
        html,
        body {
            font-family: 'Inter', sans-serif;
            overflow-x: hidden;
            max-width: 100vw;
        }

        h1,
        h2,
        h3,
        .font-display {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
    </style>
</head>

<body class="bg-[#f8faff] text-slate-900 min-h-screen overflow-x-hidden">
    <div class="min-h-screen flex overflow-x-hidden">

        <!-- Overlay Mobile Sidebar -->
        <div id="sidebarOverlay" class="fixed inset-0 bg-slate-900/40 z-30 hidden lg:hidden"></div>

        <!-- Sidebar Kiri -->
        <aside id="sidebar" class="fixed lg:static inset-y-0 left-0 z-40 w-64 bg-white border-r border-slate-200/75 flex flex-col justify-between transform -translate-x-full lg:translate-x-0 transition-transform duration-200 ease-out shrink-0">
            <div>
                <!-- Brand Header -->
                <div class="h-16 px-6 border-b border-slate-100 flex items-center justify-between">
                    <a href="dasbor.php" class="inline-flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-brand-50 p-1 flex items-center justify-center overflow-hidden border border-brand-100">
                            <img
                                src="../aset/logo_studitman.png"
                                alt="Logo Studitman"
                                class="w-full h-full object-contain"
                                onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden');">
                            <i class="fa-solid fa-graduation-cap text-brand-700 text-base hidden"></i>
                        </div>
                        <span class="font-display text-lg font-bold text-slate-900 tracking-tight">Studitman</span>
                    </a>
                    <button id="closeSidebarBtn" class="lg:hidden text-slate-400 hover:text-slate-600 p-1" aria-label="Tutup menu">
                        <i class="fa-solid fa-xmark text-lg"></i>
                    </button>
                </div>

                <!-- Navigasi -->
                <nav class="p-4 space-y-6 text-sm" aria-label="Navigasi utama">
                    <div>
                        <p class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                            Menu Utama
                        </p>
                        <ul class="space-y-1">
                            <li>
                                <a href="dasbor.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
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
                                            Uang Masuk/Keluar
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
                                <button type="button" onclick="toggleSubmenu('submenuTugas', 'chevronTugas')" class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
                                    <span class="flex items-center gap-3">
                                        <i class="fa-solid fa-user-graduate w-4 text-center text-slate-400"></i>
                                        <span>Perkuliahan</span>
                                    </span>
                                    <i id="chevronTugas" class="fa-solid fa-chevron-down text-xs text-slate-400 transition-transform"></i>
                                </button>
                                <ul id="submenuTugas" class="mt-1 ml-7 space-y-1 hidden">
                                    <li>
                                        <a href="jadwal_mata_kuliah.php" class="block px-3 py-1.5 rounded-lg text-slate-600 hover:bg-slate-50 hover:text-brand-600">
                                            Mata Kuliah hari ini
                                        </a>
                                    </li>
                                    <li>
                                        <a href="tugas.php" class="block px-3 py-1.5 rounded-lg text-slate-600 hover:bg-slate-50 hover:text-brand-600">
                                            Daftar Tugas
                                        </a>
                                    </li>
                                    <li>
                                        <a href="mata_kuliah.php" class="block px-3 py-1.5 rounded-lg text-slate-600 hover:bg-slate-50 hover:text-brand-600">
                                            Daftar Mata Kuliah
                                        </a>
                                    </li>
                                </ul>
                            </li>
                            <li>
                                <a href="catatan.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
                                    <i class="fa-solid fa-book"></i>
                                    <span>Catatan</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </nav>
            </div>

            <!-- Menu Bawah -->
            <div class="p-4 border-t border-slate-100 space-y-1 text-sm">
                <a href="profil.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl bg-brand-50/80 text-brand-700 font-semibold transition">
                    <i class="fa-solid fa-user w-4 text-center text-brand-600"></i>
                    <span>Profil</span>
                </a>
            </div>
        </aside>

        <!-- Area Utama -->
        <div class="flex-1 flex flex-col min-w-0 overflow-x-hidden">

            <!-- Topbar -->
            <header class="h-16 bg-white/95 backdrop-blur-xs border-b border-slate-200/70 px-4 sm:px-8 flex items-center justify-between sticky top-0 z-20 min-w-0">
                <div class="flex items-center gap-3 min-w-0">
                    <button id="openSidebarBtn" class="lg:hidden w-9 h-9 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 flex items-center justify-center shrink-0" aria-label="Buka menu">
                        <i class="fa-solid fa-bars"></i>
                    </button>
                    <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-sm truncate">
                        <a href="dasbor.php" class="font-semibold text-brand-700 hover:text-brand-800 transition shrink-0">
                            Beranda
                        </a>
                        <span class="text-slate-300">/</span>
                        <span class="text-slate-400 font-medium truncate">Profil Pengguna</span>
                    </nav>
                </div>

                <div class="flex items-center gap-2 shrink-0 relative" id="wrapperDropdownProfil">
                    <button
                        type="button"
                        id="btnToggleDropdownProfil"
                        aria-expanded="false"
                        aria-controls="menuDropdownProfil"
                        aria-label="Menu profil"
                        title="Menu profil"
                        class="inline-flex items-center gap-1.5 pl-0.5 pr-2 py-0.5 rounded-full hover:bg-slate-100 transition cursor-pointer shrink-0">
                        <span class="w-9 h-9 rounded-full bg-brand-100 text-brand-700 hover:ring-2 hover:ring-brand-500/30 transition overflow-hidden flex items-center justify-center shrink-0">
                            <?php if ($url_foto_profil !== ''): ?>
                                <img
                                    src="<?= htmlspecialchars($url_foto_profil, ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="Foto profil"
                                    class="w-full h-full object-cover"
                                    style="object-position: <?= htmlspecialchars($posisi_foto, ENT_QUOTES, 'UTF-8'); ?>; transform: scale(<?= htmlspecialchars((string) $zoom_foto, ENT_QUOTES, 'UTF-8'); ?>);">
                            <?php else: ?>
                                <i class="fa-solid fa-user text-sm"></i>
                            <?php endif; ?>
                        </span>
                        <i id="chevronDropdownProfil" class="fa-solid fa-chevron-down text-[11px] text-slate-500 transition-transform duration-150"></i>
                    </button>

                    <div
                        id="menuDropdownProfil"
                        role="menu"
                        class="hidden fixed sm:absolute right-4 sm:right-0 top-16 sm:top-12 w-56 rounded-2xl bg-white border border-slate-200/80 shadow-lg py-1.5 z-40 text-sm">
                        <button
                            type="button"
                            role="menuitem"
                            data-buka-gambar-profil
                            class="w-full px-4 py-2.5 text-left text-slate-700 hover:bg-slate-50 hover:text-slate-900 flex items-center gap-2.5 transition cursor-pointer">
                            <i class="fa-regular fa-eye w-4 text-center text-slate-400"></i>
                            <span>Lihat Foto</span>
                        </button>

                        <div class="my-1 border-t border-slate-100"></div>

                        <a
                            href="../autentikasi/keluar.php"
                            role="menuitem"
                            class="w-full px-4 py-2.5 text-left text-rose-600 hover:bg-rose-50 font-medium flex items-center gap-2.5 transition">
                            <i class="fa-solid fa-right-from-bracket w-4 text-center text-rose-500"></i>
                            <span>Keluar</span>
                        </a>
                    </div>
                </div>
            </header>

            <!-- Konten Profil Pengguna -->
            <main class="flex-1 px-4 sm:px-8 py-7 max-w-6xl w-full mx-auto space-y-6 min-w-0">

                <?php if ($pesan_alert !== ''): ?>
                    <?php
                    $alert_class = match ($tipe_alert) {
                        'success' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                        'warning' => 'bg-amber-50 text-amber-800 border-amber-200',
                        'error'   => 'bg-rose-50 text-rose-800 border-rose-200',
                        default   => 'bg-blue-50 text-blue-800 border-blue-200',
                    };
                    ?>
                    <div class="px-4 py-3 rounded-xl text-sm border flex items-center justify-between gap-3 <?= $alert_class; ?>" role="alert">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <i class="fa-solid fa-circle-info shrink-0"></i>
                            <span class="break-words"><?= htmlspecialchars($pesan_alert, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <button type="button" onclick="this.parentElement.remove()" class="text-current/70 hover:text-current shrink-0" aria-label="Tutup pesan">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                <?php endif; ?>

                <!-- Header Halaman & Tombol Edit Profil -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h1 class="font-display text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                            Profil Pengguna
                        </h1>
                        <p class="text-sm text-slate-400 mt-1">
                            Kelola informasi pribadi dan akunmu.
                        </p>
                    </div>

                    <button
                        type="button"
                        id="btnEditProfilUtama"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold shadow-sm shadow-brand-600/20 transition self-start sm:self-auto cursor-pointer shrink-0">
                        <i class="fa-regular fa-pen-to-square text-xs"></i>
                        <span>Edit profil</span>
                    </button>
                </div>

                <!-- Banner Identitas Utama -->
                <section class="rounded-2xl bg-white border border-slate-200/75 p-6 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-5 min-w-0">
                    <div class="flex items-center gap-5 min-w-0">
                        <button
                            type="button"
                            data-buka-gambar-profil
                            title="Klik untuk membuka foto profil"
                            class="w-20 h-20 rounded-full bg-brand-100/80 text-brand-700 overflow-hidden shrink-0 flex items-center justify-center hover:ring-4 hover:ring-brand-500/20 transition cursor-pointer focus:outline-none">
                            <?php if ($url_foto_profil !== ''): ?>
                                <img
                                    src="<?= htmlspecialchars($url_foto_profil, ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="Foto profil <?= htmlspecialchars($tampil_nama_lengkap, ENT_QUOTES, 'UTF-8'); ?>"
                                    class="w-full h-full object-cover"
                                    style="object-position: <?= htmlspecialchars($posisi_foto, ENT_QUOTES, 'UTF-8'); ?>; transform: scale(<?= htmlspecialchars((string) $zoom_foto, ENT_QUOTES, 'UTF-8'); ?>);">
                            <?php else: ?>
                                <i class="fa-solid fa-user text-3xl"></i>
                            <?php endif; ?>
                        </button>

                        <div class="min-w-0">
                            <h2 class="font-display text-xl sm:text-2xl font-extrabold uppercase text-slate-900 tracking-tight truncate">
                                <?= htmlspecialchars($tampil_nama_lengkap, ENT_QUOTES, 'UTF-8'); ?>
                            </h2>
                            <p class="text-sm text-slate-400 mt-1 truncate">
                                <?= htmlspecialchars($tampil_email, ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Grid 2 Kolom: Data Pribadi (kiri) & Riwayat Masuk + Bantuan + Sesi Akun (kanan) -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start min-w-0">

                    <!-- Kolom Kiri: Data Pribadi (pertanyaan & jawaban keamanan disembunyikan di halaman utama) -->
                    <section class="lg:col-span-7 rounded-2xl bg-white border border-slate-200/75 p-6 shadow-2xs min-w-0">
                        <div class="flex items-center gap-2.5 pb-5 border-b border-slate-100">
                            <span class="w-7 h-7 rounded-lg bg-brand-50 text-brand-600 flex items-center justify-center text-xs shrink-0">
                                <i class="fa-regular fa-id-card"></i>
                            </span>
                            <h2 class="font-display text-base font-bold text-slate-900">Data Pribadi</h2>
                        </div>

                        <div class="divide-y divide-slate-100">
                            <div class="py-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="min-w-0">
                                    <p class="text-xs text-slate-400">Nama Lengkap</p>
                                    <p class="text-sm font-semibold text-slate-800 mt-1 break-words">
                                        <?= htmlspecialchars($tampil_nama_lengkap, ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs text-slate-400">Nama Panggilan</p>
                                    <p class="text-sm font-semibold text-slate-800 mt-1 break-words">
                                        <?= htmlspecialchars($tampil_nama_panggilan, ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                </div>
                            </div>

                            <div class="py-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="min-w-0">
                                    <p class="text-xs text-slate-400">Jenis Kelamin</p>
                                    <p class="text-sm font-semibold text-slate-800 mt-1">
                                        <?= htmlspecialchars($tampil_jenis_kelamin, ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs text-slate-400">Email</p>
                                    <p class="text-sm font-semibold text-slate-800 mt-1 break-all">
                                        <?= htmlspecialchars($tampil_email, ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                </div>
                            </div>

                            <div class="py-4 pt-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="min-w-0">
                                    <p class="text-xs text-slate-400">Peran</p>
                                    <p class="text-sm font-semibold text-slate-800 mt-1">
                                        <?= htmlspecialchars($tampil_peran, ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs text-slate-400">Status Verifikasi</p>
                                    <p class="text-sm font-semibold text-slate-800 mt-1">
                                        <?= htmlspecialchars($tampil_status_verif, ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Kolom Kanan: Riwayat Masuk, Bantuan & Sesi Akun -->
                    <div class="lg:col-span-5 space-y-6 min-w-0">
                        <section class="rounded-2xl bg-white border border-slate-200/75 p-6 shadow-2xs">
                            <div class="flex items-center gap-2.5 pb-5 border-b border-slate-100">
                                <span class="w-7 h-7 rounded-lg bg-brand-50 text-brand-600 flex items-center justify-center text-xs shrink-0">
                                    <i class="fa-regular fa-clock"></i>
                                </span>
                                <h2 class="font-display text-base font-bold text-slate-900">Riwayat Masuk</h2>
                            </div>

                            <div class="divide-y divide-slate-100">
                                <div class="py-4">
                                    <p class="text-xs text-slate-400">Terakhir masuk</p>
                                    <p class="text-sm font-bold text-slate-900 mt-1">
                                        <?= htmlspecialchars($tanggal_hari_ini_teks, ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                </div>
                                <div class="py-4 pt-5">
                                    <p class="text-xs text-slate-400">Tanggal pembuatan akun</p>
                                    <p class="text-sm font-bold text-slate-900 mt-1">
                                        <?= htmlspecialchars($tanggal_dibuat_teks, ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                </div>
                            </div>
                        </section>

                        <section class="rounded-2xl bg-white border border-slate-200/75 p-6 shadow-2xs">
                            <h2 class="font-display text-base font-bold text-slate-900">Bantuan</h2>
                            <p class="text-xs text-slate-400 mt-1">Butuh panduan FAQ atau ingin mengirim pesan ke admin?</p>

                            <a
                                href="bantuan.php"
                                class="mt-4 w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-50 hover:bg-brand-100 text-brand-700 text-sm font-semibold transition">
                                <i class="fa-solid fa-circle-question text-xs"></i>
                                <span>Bantuan</span>
                            </a>
                        </section>

                        <section class="rounded-2xl bg-white border border-slate-200/75 p-6 shadow-2xs">
                            <h2 class="font-display text-base font-bold text-slate-900">Sesi akun</h2>
                            <p class="text-xs text-slate-400 mt-1">Akhiri sesi di perangkat ini.</p>

                            <a
                                href="../autentikasi/keluar.php"
                                class="mt-4 w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 text-sm font-semibold transition">
                                <i class="fa-solid fa-right-from-bracket text-xs"></i>
                                <span>Keluar</span>
                            </a>
                        </section>
                    </div>
                </div>
            </main>

            <!-- Footer -->
            <footer class="border-t border-slate-200/75 bg-white/80 px-4 sm:px-8 py-4">
                <div class="max-w-6xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-slate-500">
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

    <!-- Modal Kontributor & Pengembang (3 Orang) -->
    <div
        id="modalKontributorPengembang"
        class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-900/50 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalKontributorTitle">
        <div class="w-full max-w-lg bg-white rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
                <div>
                    <h2 id="modalKontributorTitle" class="font-display text-lg font-bold text-slate-900">
                        Kontributor &amp; Pengembang
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">Tim pengembang dan kontributor proyek Studitman.</p>
                </div>
                <button
                    type="button"
                    id="closeModalKontributorBtn"
                    aria-label="Tutup modal kontributor dan pengembang"
                    class="w-9 h-9 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>
            <div class="p-6 space-y-3">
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
                        <p class="text-sm font-bold text-slate-900 truncate">Gabriel Rumangkang</p>
                        <p class="text-xs text-slate-500">Kontributor &amp; Dokumentasi</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Lihat Gambar Profil (saat foto profil diklik) -->
    <div
        id="modalLihatFotoProfil"
        class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-900/70 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalFotoProfilTitle">
        <div class="w-full max-w-md bg-white rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
                <h2 id="modalFotoProfilTitle" class="font-display text-base font-bold text-slate-900 truncate">
                    Foto Profil &mdash; <?= htmlspecialchars($tampil_nama_lengkap, ENT_QUOTES, 'UTF-8'); ?>
                </h2>
                <button
                    type="button"
                    id="closeModalFotoProfilBtn"
                    aria-label="Tutup tampilan foto"
                    class="w-9 h-9 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>
            <div class="p-6 bg-slate-50 flex flex-col items-center justify-center min-h-[260px]">
                <?php if ($url_foto_profil !== ''): ?>
                    <img
                        src="<?= htmlspecialchars($url_foto_profil, ENT_QUOTES, 'UTF-8'); ?>"
                        alt="Foto profil penuh"
                        class="max-h-[65vh] w-auto rounded-2xl object-contain shadow-sm border border-slate-200 bg-white">
                    <a
                        href="<?= htmlspecialchars($url_foto_profil, ENT_QUOTES, 'UTF-8'); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mt-4 inline-flex items-center gap-1.5 text-xs font-semibold text-brand-600 hover:underline">
                        <i class="fa-solid fa-arrow-up-right-from-square"></i>
                        <span>Buka di tab baru</span>
                    </a>
                <?php else: ?>
                    <div class="w-24 h-24 rounded-full bg-brand-100 text-brand-700 flex items-center justify-center mb-3">
                        <i class="fa-solid fa-user text-4xl"></i>
                    </div>
                    <p class="text-sm font-semibold text-slate-700">Belum ada file foto profil</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal Edit Profil + Foto Profil & Pengaturan Posisi + Pertanyaan Keamanan -->
    <div
        id="modalEditProfil"
        class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalEditProfilTitle">
        <div class="w-full max-w-2xl bg-white rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92vh] flex flex-col">
            <div class="px-6 sm:px-7 pt-6 pb-4 border-b border-slate-100 flex items-start justify-between gap-4 shrink-0">
                <div>
                    <h2 id="modalEditProfilTitle" class="font-display text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                        Edit profil pengguna
                    </h2>
                    <p class="text-xs sm:text-sm text-slate-400 mt-1">
                        Ubah data profil, foto profil, serta pertanyaan keamanan pemulihan akun.
                    </p>
                </div>
                <button
                    type="button"
                    id="closeModalEditProfilBtn"
                    aria-label="Tutup modal edit profil"
                    class="w-10 h-10 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <form action="profil.php" method="POST" enctype="multipart/form-data" id="formEditProfil" class="flex flex-col overflow-hidden">
                <input type="hidden" name="aksi" value="update_profil">
                <input type="hidden" name="posisi_foto" id="inputPosisiFoto" value="<?= htmlspecialchars($posisi_foto, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="zoom_foto" id="inputZoomFoto" value="<?= htmlspecialchars((string) $zoom_foto, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="p-6 sm:p-7 space-y-5 overflow-y-auto overflow-x-hidden">
                    <!-- Pengaturan Foto Profil & Posisi Framing -->
                    <div class="rounded-2xl border border-slate-200/80 bg-slate-50/50 p-4 sm:p-5">
                        <div class="flex flex-col sm:flex-row items-center gap-5">
                            <div class="flex flex-col items-center gap-2 shrink-0">
                                <div
                                    id="bingkaiPosisiFoto"
                                    title="Seret foto untuk mengatur posisi"
                                    class="w-28 h-28 rounded-full bg-brand-100 text-brand-700 border-4 border-white shadow-md overflow-hidden relative flex items-center justify-center cursor-grab active:cursor-grabbing select-none">
                                    <img
                                        id="imgPratinjauPosisi"
                                        src="<?= htmlspecialchars($url_foto_profil, ENT_QUOTES, 'UTF-8'); ?>"
                                        alt="Pratinjau posisi foto profil"
                                        draggable="false"
                                        class="<?= $url_foto_profil !== '' ? '' : 'hidden'; ?> w-full h-full object-cover pointer-events-none"
                                        style="object-position: <?= htmlspecialchars($posisi_foto, ENT_QUOTES, 'UTF-8'); ?>; transform: scale(<?= htmlspecialchars((string) $zoom_foto, ENT_QUOTES, 'UTF-8'); ?>);">
                                    <i id="ikonKosongPosisi" class="fa-solid fa-user text-3xl <?= $url_foto_profil !== '' ? 'hidden' : ''; ?>"></i>
                                </div>
                                <span id="labelPosisiFoto" class="text-[11px] font-medium text-slate-500">
                                    Posisi: <?= htmlspecialchars($posisi_foto, ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>

                            <div class="flex-1 w-full min-w-0 space-y-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <input
                                        type="file"
                                        id="inputFileFotoProfil"
                                        name="gambar_profil"
                                        accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                                        class="hidden">
                                    <label
                                        for="inputFileFotoProfil"
                                        id="dropzoneFotoProfil"
                                        class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-semibold cursor-pointer transition">
                                        <i class="fa-regular fa-image"></i>
                                        <span>Pilih / seret foto baru</span>
                                    </label>
                                    <button
                                        type="button"
                                        id="resetPosisiFotoBtn"
                                        class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition cursor-pointer">
                                        Tengahkan posisi
                                    </button>
                                </div>

                                <p id="infoNamaFileFoto" class="text-xs text-slate-400">
                                    File saat ini: <?= htmlspecialchars($file_profil_bersih ?: 'default.png', ENT_QUOTES, 'UTF-8'); ?> &middot; Seret gambar pada lingkaran untuk mengatur posisi
                                </p>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                    <div>
                                        <label for="sliderPosY" class="block text-[11px] font-semibold text-slate-600 mb-1">
                                            Geser Atas / Bawah
                                        </label>
                                        <input type="range" id="sliderPosY" min="0" max="100" step="1" class="w-full accent-brand-600 cursor-pointer">
                                    </div>
                                    <div>
                                        <label for="sliderZoom" class="block text-[11px] font-semibold text-slate-600 mb-1">
                                            Zoom (<span id="labelZoomVal"><?= htmlspecialchars((string) $zoom_foto, ENT_QUOTES, 'UTF-8'); ?>x</span>)
                                        </label>
                                        <input type="range" id="sliderZoom" min="1" max="2.5" step="0.05" value="<?= htmlspecialchars((string) $zoom_foto, ENT_QUOTES, 'UTF-8'); ?>" class="w-full accent-brand-600 cursor-pointer">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Field Editable sesuai desc pengguna -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="editNamaLengkap" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Nama Lengkap <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                id="editNamaLengkap"
                                name="nama_lengkap"
                                required
                                maxlength="100"
                                value="<?= htmlspecialchars($nama_lengkap, ENT_QUOTES, 'UTF-8'); ?>"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10">
                        </div>

                        <div>
                            <label for="editNamaPanggilan" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Nama Panggilan
                            </label>
                            <input
                                type="text"
                                id="editNamaPanggilan"
                                name="nama_panggilan"
                                maxlength="50"
                                value="<?= htmlspecialchars($nama_panggilan, ENT_QUOTES, 'UTF-8'); ?>"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="editJenisKelamin" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Jenis Kelamin <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="editJenisKelamin"
                                name="jenis_kelamin"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10">
                                <option value="laki-laki" <?= $jenis_kelamin === 'laki-laki' ? 'selected' : ''; ?>>Laki-laki</option>
                                <option value="perempuan" <?= $jenis_kelamin === 'perempuan' ? 'selected' : ''; ?>>Perempuan</option>
                            </select>
                        </div>

                        <div>
                            <label for="editEmail" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Email <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="email"
                                id="editEmail"
                                name="email"
                                required
                                maxlength="100"
                                value="<?= htmlspecialchars($email_pengguna, ENT_QUOTES, 'UTF-8'); ?>"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10">
                        </div>
                    </div>

                    <!-- Pengaturan Pertanyaan Keamanan (hanya di modal Edit Profil) -->
                    <div class="rounded-2xl border border-slate-200/80 bg-slate-50/40 p-4 sm:p-5 space-y-4">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">
                                    Pertanyaan Keamanan Lupa Sandi
                                </h3>
                                <p class="text-xs text-slate-400 mt-0.5">
                                    Dipakai saat verifikasi lupa kata sandi. Jawaban disimpan terenkripsi hash di database.
                                </p>
                            </div>
                            <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full shrink-0 <?= $keamanan_terpasang ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200'; ?>">
                                <?= $keamanan_terpasang ? 'Sudah diatur' : 'Belum diatur'; ?>
                            </span>
                        </div>

                        <div>
                            <label for="editPertanyaanKeamananPilihan" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Pertanyaan Keamanan
                            </label>
                            <select
                                id="editPertanyaanKeamananPilihan"
                                name="pertanyaan_keamanan_pilihan"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10">
                                <?php foreach ($daftar_pertanyaan_keamanan as $opsi_ptn): ?>
                                    <option value="<?= htmlspecialchars($opsi_ptn, ENT_QUOTES, 'UTF-8'); ?>" <?= $nilai_select_pertanyaan === $opsi_ptn ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars($opsi_ptn, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                                <option value="__lainnya__" <?= $nilai_select_pertanyaan === '__lainnya__' ? 'selected' : ''; ?>>
                                    Tulis pertanyaan sendiri...
                                </option>
                            </select>
                        </div>

                        <div id="wrapperPertanyaanKustom" class="<?= $nilai_select_pertanyaan === '__lainnya__' ? '' : 'hidden'; ?>">
                            <label for="editPertanyaanKeamananKustom" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Pertanyaan Kustom
                            </label>
                            <input
                                type="text"
                                id="editPertanyaanKeamananKustom"
                                name="pertanyaan_keamanan_kustom"
                                maxlength="150"
                                value="<?= htmlspecialchars($nilai_kustom_pertanyaan, ENT_QUOTES, 'UTF-8'); ?>"
                                placeholder="Tuliskan pertanyaan keamanan Anda"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10">
                        </div>

                        <div>
                            <label for="editJawabanKeamanan" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Jawaban Keamanan <?= $keamanan_terpasang ?: ''; ?>
                            </label>
                            <input
                                type="text"
                                id="editJawabanKeamanan"
                                name="jawaban_keamanan"
                                autocomplete="off"
                                placeholder="<?= $keamanan_terpasang ? 'Masukkan jawaban baru bila ingin mengganti' : 'Masukkan jawaban pertanyaan keamanan'; ?>"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10">
                        </div>
                    </div>

                    <?php if ($adalah_admin_user): ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="editPeran" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Peran (Khusus Admin)
                                </label>
                                <select
                                    id="editPeran"
                                    name="peran"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10">
                                    <option value="pengguna" <?= $peran_pengguna === 'pengguna' ? 'selected' : ''; ?>>Pengguna</option>
                                    <option value="admin" <?= $peran_pengguna === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                </select>
                            </div>

                            <div>
                                <label for="editStatusVerifikasi" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Status Verifikasi (Khusus Admin)
                                </label>
                                <select
                                    id="editStatusVerifikasi"
                                    name="status_verifikasi"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10">
                                    <option value="belum_terverifikasi" <?= $status_verifikasi === 'belum_terverifikasi' ? 'selected' : ''; ?>>Belum Terverifikasi</option>
                                    <option value="terverifikasi" <?= $status_verifikasi === 'terverifikasi' ? 'selected' : ''; ?>>Terverifikasi</option>
                                </select>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <p class="text-xs font-semibold text-slate-500 mb-1">Peran</p>
                                <p class="px-3.5 py-2.5 rounded-xl border border-slate-100 bg-slate-50 text-sm text-slate-600">
                                    <?= htmlspecialchars($tampil_peran, ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                            </div>
                            <div>
                                <p class="text-xs font-semibold text-slate-500 mb-1">Status Verifikasi</p>
                                <p class="px-3.5 py-2.5 rounded-xl border border-slate-100 bg-slate-50 text-sm text-slate-600">
                                    <?= htmlspecialchars($tampil_status_verif, ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="px-6 sm:px-7 py-4 border-t border-slate-100 bg-slate-50/40 flex items-center justify-end gap-3 shrink-0">
                    <button
                        type="button"
                        id="batalModalEditProfilBtn"
                        class="px-5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-sm font-semibold text-slate-800 transition cursor-pointer">
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="px-6 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-sm font-semibold text-white shadow-sm transition cursor-pointer">
                        Simpan perubahan
                    </button>
                </div>
            </form>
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
        }

        function closeSidebar() {
            sidebar.classList.add('-translate-x-full');
            sidebarOverlay.classList.add('hidden');
        }

        openSidebarBtn?.addEventListener('click', openSidebar);
        closeSidebarBtn?.addEventListener('click', closeSidebar);
        sidebarOverlay?.addEventListener('click', closeSidebar);

        function toggleSubmenu(menuId, chevronId) {
            const menu = document.getElementById(menuId);
            const chevron = document.getElementById(chevronId);
            menu?.classList.toggle('hidden');
            chevron?.classList.toggle('rotate-180');
        }

        // Dropdown menu profil di topbar
        const wrapperDropdownProfil = document.getElementById('wrapperDropdownProfil');
        const btnToggleDropdownProfil = document.getElementById('btnToggleDropdownProfil');
        const menuDropdownProfil = document.getElementById('menuDropdownProfil');
        const chevronDropdownProfil = document.getElementById('chevronDropdownProfil');

        function tutupDropdownProfil() {
            menuDropdownProfil?.classList.add('hidden');
            chevronDropdownProfil?.classList.remove('rotate-180');
            btnToggleDropdownProfil?.setAttribute('aria-expanded', 'false');
        }

        btnToggleDropdownProfil?.addEventListener('click', (e) => {
            e.stopPropagation();
            const isHidden = menuDropdownProfil?.classList.contains('hidden');
            if (isHidden) {
                menuDropdownProfil?.classList.remove('hidden');
                chevronDropdownProfil?.classList.add('rotate-180');
                btnToggleDropdownProfil?.setAttribute('aria-expanded', 'true');
            } else {
                tutupDropdownProfil();
            }
        });

        document.addEventListener('click', (e) => {
            if (wrapperDropdownProfil && !wrapperDropdownProfil.contains(e.target)) {
                tutupDropdownProfil();
            }
        });

        // Modal Kontributor & Pengembang (3 orang)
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

        // Klik "Lihat Foto" atau avatar membuka gambar (tab baru jika ada URL gambar, atau modal pratinjau)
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
                tutupDropdownProfil();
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

        // Toggle input pertanyaan kustom pada modal edit profil
        const selectPertanyaanKeamanan = document.getElementById('editPertanyaanKeamananPilihan');
        const wrapperPertanyaanKustom = document.getElementById('wrapperPertanyaanKustom');
        const inputPertanyaanKustom = document.getElementById('editPertanyaanKeamananKustom');

        function sinkronkanPertanyaanKustom() {
            if (!selectPertanyaanKeamanan || !wrapperPertanyaanKustom) return;
            const pakaiKustom = selectPertanyaanKeamanan.value === '__lainnya__';
            wrapperPertanyaanKustom.classList.toggle('hidden', !pakaiKustom);
            if (pakaiKustom) {
                inputPertanyaanKustom?.focus();
            }
        }

        selectPertanyaanKeamanan?.addEventListener('change', sinkronkanPertanyaanKustom);

        // Modal Edit Profil hanya dibuka lewat tombol Edit profil
        const modalEditProfil = document.getElementById('modalEditProfil');
        const btnEditProfilUtama = document.getElementById('btnEditProfilUtama');
        const closeModalEditProfilBtn = document.getElementById('closeModalEditProfilBtn');
        const batalModalEditProfilBtn = document.getElementById('batalModalEditProfilBtn');

        const inputPosisiFoto = document.getElementById('inputPosisiFoto');
        const inputZoomFoto = document.getElementById('inputZoomFoto');
        const bingkaiPosisiFoto = document.getElementById('bingkaiPosisiFoto');
        const imgPratinjauPosisi = document.getElementById('imgPratinjauPosisi');
        const ikonKosongPosisi = document.getElementById('ikonKosongPosisi');
        const labelPosisiFoto = document.getElementById('labelPosisiFoto');
        const sliderPosY = document.getElementById('sliderPosY');
        const sliderZoom = document.getElementById('sliderZoom');
        const labelZoomVal = document.getElementById('labelZoomVal');
        const resetPosisiFotoBtn = document.getElementById('resetPosisiFotoBtn');
        const inputFileFotoProfil = document.getElementById('inputFileFotoProfil');
        const dropzoneFotoProfil = document.getElementById('dropzoneFotoProfil');
        const infoNamaFileFoto = document.getElementById('infoNamaFileFoto');

        function parsePosisiAwal() {
            const raw = (inputPosisiFoto?.value || '50% 50%').trim();
            const match = raw.match(/^(\d+(?:\.\d+)?)%\s+(\d+(?:\.\d+)?)%$/);
            return {
                x: match ? Math.max(0, Math.min(100, parseFloat(match[1]))) : 50,
                y: match ? Math.max(0, Math.min(100, parseFloat(match[2]))) : 50
            };
        }

        let posX = parsePosisiAwal().x;
        let posY = parsePosisiAwal().y;
        let zoomVal = Math.max(1, Math.min(2.5, parseFloat(inputZoomFoto?.value || '1')));

        function terapkanPosisiDanZoom() {
            const xStr = `${Math.round(posX * 10) / 10}%`;
            const yStr = `${Math.round(posY * 10) / 10}%`;
            const posGabung = `${xStr} ${yStr}`;

            if (inputPosisiFoto) inputPosisiFoto.value = posGabung;
            if (inputZoomFoto) inputZoomFoto.value = String(zoomVal);
            if (sliderPosY) sliderPosY.value = String(Math.round(posY));
            if (sliderZoom) sliderZoom.value = String(zoomVal);
            if (labelZoomVal) labelZoomVal.textContent = `${zoomVal.toFixed(2).replace(/\.00$/, '')}x`;
            if (labelPosisiFoto) labelPosisiFoto.textContent = `Posisi: ${posGabung}`;

            if (imgPratinjauPosisi) {
                imgPratinjauPosisi.style.objectPosition = posGabung;
                imgPratinjauPosisi.style.transform = `scale(${zoomVal})`;
            }
        }

        terapkanPosisiDanZoom();

        sliderPosY?.addEventListener('input', () => {
            posY = parseFloat(sliderPosY.value);
            terapkanPosisiDanZoom();
        });

        sliderZoom?.addEventListener('input', () => {
            zoomVal = parseFloat(sliderZoom.value);
            terapkanPosisiDanZoom();
        });

        resetPosisiFotoBtn?.addEventListener('click', () => {
            posX = 50;
            posY = 50;
            zoomVal = 1;
            terapkanPosisiDanZoom();
        });

        let sedangGeserFoto = false;
        let titikAwalX = 0;
        let titikAwalY = 0;
        let posAwalX = 50;
        let posAwalY = 50;

        bingkaiPosisiFoto?.addEventListener('pointerdown', (e) => {
            if (!imgPratinjauPosisi || imgPratinjauPosisi.classList.contains('hidden')) return;
            sedangGeserFoto = true;
            titikAwalX = e.clientX;
            titikAwalY = e.clientY;
            posAwalX = posX;
            posAwalY = posY;
            bingkaiPosisiFoto.setPointerCapture(e.pointerId);
        });

        bingkaiPosisiFoto?.addEventListener('pointermove', (e) => {
            if (!sedangGeserFoto) return;
            const deltaX = e.clientX - titikAwalX;
            const deltaY = e.clientY - titikAwalY;
            posX = Math.max(0, Math.min(100, posAwalX - deltaX * 0.8));
            posY = Math.max(0, Math.min(100, posAwalY - deltaY * 0.8));
            terapkanPosisiDanZoom();
        });

        bingkaiPosisiFoto?.addEventListener('pointerup', () => {
            sedangGeserFoto = false;
        });

        function muatFileFotoProfil(file) {
            if (!file || !inputFileFotoProfil) return;
            const dt = new DataTransfer();
            dt.items.add(file);
            inputFileFotoProfil.files = dt.files;

            if (infoNamaFileFoto) {
                const kb = Math.round(file.size / 1024);
                infoNamaFileFoto.textContent = `${file.name} (${kb} KB) · Seret foto untuk mengatur posisi`;
            }

            const reader = new FileReader();
            reader.onload = (ev) => {
                if (imgPratinjauPosisi) {
                    imgPratinjauPosisi.src = String(ev.target?.result || '');
                    imgPratinjauPosisi.classList.remove('hidden');
                }
                ikonKosongPosisi?.classList.add('hidden');
                posX = 50;
                posY = 50;
                zoomVal = 1;
                terapkanPosisiDanZoom();
            };
            reader.readAsDataURL(file);
        }

        inputFileFotoProfil?.addEventListener('change', () => {
            const file = inputFileFotoProfil.files && inputFileFotoProfil.files[0];
            if (file) muatFileFotoProfil(file);
        });

        [dropzoneFotoProfil, bingkaiPosisiFoto].forEach((el) => {
            if (!el) return;
            ['dragenter', 'dragover'].forEach((evt) => {
                el.addEventListener(evt, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    el.classList.add('ring-4', 'ring-brand-500/20');
                });
            });
            ['dragleave', 'dragend'].forEach((evt) => {
                el.addEventListener(evt, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    el.classList.remove('ring-4', 'ring-brand-500/20');
                });
            });
            el.addEventListener('drop', (e) => {
                e.preventDefault();
                e.stopPropagation();
                el.classList.remove('ring-4', 'ring-brand-500/20');
                const files = e.dataTransfer && e.dataTransfer.files;
                if (files && files.length > 0) {
                    muatFileFotoProfil(files[0]);
                }
            });
        });

        function openModalEditProfil() {
            modalEditProfil?.classList.remove('hidden');
            modalEditProfil?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
            sinkronkanPertanyaanKustom();
        }

        function closeModalEditProfil() {
            modalEditProfil?.classList.add('hidden');
            modalEditProfil?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        btnEditProfilUtama?.addEventListener('click', openModalEditProfil);
        closeModalEditProfilBtn?.addEventListener('click', closeModalEditProfil);
        batalModalEditProfilBtn?.addEventListener('click', closeModalEditProfil);

        modalEditProfil?.addEventListener('click', (e) => {
            if (e.target === modalEditProfil) closeModalEditProfil();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                tutupDropdownProfil();
                if (modalEditProfil && !modalEditProfil.classList.contains('hidden')) closeModalEditProfil();
                if (modalLihatFotoProfil && !modalLihatFotoProfil.classList.contains('hidden')) closeModalLihatFoto();
                if (modalKontributorPengembang && !modalKontributorPengembang.classList.contains('hidden')) closeModalKontributor();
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