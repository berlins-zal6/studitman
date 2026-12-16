<?php
date_default_timezone_set('Asia/Makassar');
session_start();
require_once __DIR__ . '/../konfigurasi/koneksi.php';

function normalisasi_peran_login(?string $peran): string
{
    return mb_strtolower(trim((string) $peran), 'UTF-8');
}

function tentukan_tujuan_login(?string $peran): string
{
    return normalisasi_peran_login($peran) === 'admin'
        ? '../halaman/dasbor_admin.php'
        : '../halaman/dasbor.php';
}

if (isset($_SESSION['id_pengguna']) && ($_GET['akun_lain'] ?? '') !== '1') {
    $peran_sesi = (string) ($_SESSION['peran'] ?? '');
    $stmt_sesi  = mysqli_prepare($koneksi, "SELECT peran FROM pengguna WHERE id_pengguna = ? LIMIT 1");
    if ($stmt_sesi) {
        $id_sesi = (int) $_SESSION['id_pengguna'];
        mysqli_stmt_bind_param($stmt_sesi, 'i', $id_sesi);
        mysqli_stmt_execute($stmt_sesi);
        $res_sesi = mysqli_stmt_get_result($stmt_sesi);
        $row_sesi = mysqli_fetch_assoc($res_sesi);
        mysqli_stmt_close($stmt_sesi);
        if ($row_sesi && isset($row_sesi['peran'])) {
            $peran_sesi = (string) $row_sesi['peran'];
            $_SESSION['peran'] = $peran_sesi;
        }
    }

    header("Location: " . tentukan_tujuan_login($peran_sesi));
    exit;
}

$nama_cookie_ingat    = 'studitman_ingat_saya';
$nama_cookie_terakhir = 'studitman_email_terakhir';
$paksa_form_lain      = (($_GET['akun_lain'] ?? '') === '1');
$pesan_alert          = trim((string) ($_GET['pesan'] ?? ''));
$tipe_alert           = (($_GET['status'] ?? '') === 'daftar_berhasil') ? 'success' : 'info';

if (($_GET['status'] ?? '') === 'daftar_berhasil' && $pesan_alert === '') {
    $pesan_alert = 'Pendaftaran akun berhasil. Silakan masuk.';
    $tipe_alert  = 'success';
} elseif (($_GET['status'] ?? '') === 'keluar' && $pesan_alert === '') {
    $pesan_alert = 'Anda telah keluar dari sesi.';
    $tipe_alert  = 'info';
} elseif (($_GET['status'] ?? '') === 'sandi_diperbarui' && $pesan_alert === '') {
    $pesan_alert = 'Kata sandi berhasil diperbarui. Silakan masuk menggunakan kata sandi baru.';
    $tipe_alert  = 'success';
}

function simpan_identitas_login_terakhir(string $nama_cookie, string $identitas): void
{
    $bersih = mb_substr(trim($identitas), 0, 120, 'UTF-8');
    if ($bersih === '') {
        return;
    }
    setcookie($nama_cookie, $bersih, [
        'expires'  => time() + (86400 * 30),
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

$email_cookie_terakhir = mb_substr(trim((string) ($_COOKIE[$nama_cookie_terakhir] ?? '')), 0, 120, 'UTF-8');
$email_bawaan          = trim((string) ($_GET['email'] ?? ''));
if ($email_bawaan === '' && $email_cookie_terakhir !== '') {
    $email_bawaan = $email_cookie_terakhir;
}

function normalisasi_foto_login(?string $gambar_db): string
{
    $bersih = basename(trim((string) $gambar_db));
    if ($bersih !== '' && $bersih !== 'default.png') {
        if (is_file(__DIR__ . '/../unggah/profil/' . $bersih)) {
            return '../unggah/profil/' . rawurlencode($bersih);
        }
        if (is_file(__DIR__ . '/../aset/' . $bersih)) {
            return '../aset/' . rawurlencode($bersih);
        }
    }
    if (is_file(__DIR__ . '/../aset/default.png')) {
        return '../aset/default.png';
    }
    return '';
}

function buat_inisial_login(string $nama): string
{
    $parts = preg_split('/\s+/', trim($nama)) ?: [];
    $inisial = '';
    foreach (array_slice($parts, 0, 2) as $bagian) {
        if ($bagian !== '') {
            $inisial .= mb_strtoupper(mb_substr($bagian, 0, 1, 'UTF-8'), 'UTF-8');
        }
    }
    return $inisial !== '' ? $inisial : 'BZ';
}

function ambil_daftar_token_cookie(string $nama_cookie): array
{
    $mentah = trim((string) ($_COOKIE[$nama_cookie] ?? ''));
    if ($mentah === '') {
        return [];
    }
    $decoded = json_decode($mentah, true);
    if (is_array($decoded)) {
        $bersih = [];
        foreach ($decoded as $item) {
            $tok = trim((string) $item);
            if ($tok !== '' && preg_match('/^[a-f0-9]{16,100}$/i', $tok) && !in_array($tok, $bersih, true)) {
                $bersih[] = $tok;
            }
        }
        return $bersih;
    }
    if (preg_match('/^[a-f0-9]{16,100}$/i', $mentah)) {
        return [$mentah];
    }
    return [];
}

function simpan_daftar_token_cookie(string $nama_cookie, array $daftar_token): void
{
    $terbaru = array_values(array_unique(array_filter($daftar_token, static fn($t) => is_string($t) && $t !== '')));
    $terbaru = array_slice($terbaru, 0, 8);
    setcookie($nama_cookie, json_encode($terbaru), [
        'expires'  => time() + (86400 * 30),
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function hitung_notifikasi_pengguna(mysqli $koneksi, int $id_pengguna): int
{
    $jumlah = 0;
    try {
        $stmt = mysqli_prepare($koneksi, "SELECT COUNT(*) AS jml FROM notifikasi WHERE id_pengguna = ? AND dibaca = 0");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $id_pengguna);
            if (mysqli_stmt_execute($stmt)) {
                $res = mysqli_stmt_get_result($stmt);
                $row = $res ? mysqli_fetch_assoc($res) : null;
                $jumlah = (int) ($row['jml'] ?? 0);
            }
            mysqli_stmt_close($stmt);
        }
    } catch (Throwable $e) {
        $jumlah = 0;
    }
    return $jumlah;
}

$daftar_token_cookie = ambil_daftar_token_cookie($nama_cookie_ingat);

// Proses login sandi untuk profil tersimpan yang dipilih
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (($_POST['aksi'] ?? '') === 'login_profil_tersimpan')) {
    $id_target   = (int) ($_POST['id_pengguna'] ?? 0);
    $sandi_input = (string) ($_POST['kata_sandi_profil'] ?? '');
    $tetap_ingat = !empty($_POST['ingat_saya_profil']);

    if ($id_target > 0 && $sandi_input !== '') {
        $stmt = mysqli_prepare(
            $koneksi,
            "SELECT id_pengguna, nama_lengkap, nama_panggilan, email, kata_sandi, peran, status_verifikasi, gambar_profil, token_ingat_saya
             FROM pengguna
             WHERE id_pengguna = ?
             LIMIT 1"
        );
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $id_target);
            mysqli_stmt_execute($stmt);
            $res  = mysqli_stmt_get_result($stmt);
            $user = mysqli_fetch_assoc($res);
            mysqli_stmt_close($stmt);

            $sandi_cocok = false;
            if ($user) {
                $sandi_db = (string) ($user['kata_sandi'] ?? '');
                if (password_verify($sandi_input, $sandi_db)) {
                    $sandi_cocok = true;
                } elseif (hash_equals($sandi_db, $sandi_input)) {
                    $sandi_cocok = true;
                    $hash_baru = password_hash($sandi_input, PASSWORD_DEFAULT);
                    $upd_pw = mysqli_prepare($koneksi, "UPDATE pengguna SET kata_sandi = ? WHERE id_pengguna = ?");
                    if ($upd_pw) {
                        mysqli_stmt_bind_param($upd_pw, 'si', $hash_baru, $id_target);
                        mysqli_stmt_execute($upd_pw);
                        mysqli_stmt_close($upd_pw);
                    }
                }
            }

            if ($user && $sandi_cocok) {
                session_regenerate_id(true);
                $peran_user = normalisasi_peran_login($user['peran'] ?? 'pengguna') ?: 'pengguna';

                $_SESSION['id_pengguna']       = (int) $user['id_pengguna'];
                $_SESSION['nama_lengkap']      = $user['nama_lengkap'];
                $_SESSION['nama_panggilan']    = $user['nama_panggilan'] ?: $user['nama_lengkap'];
                $_SESSION['email']             = $user['email'];
                $_SESSION['peran']             = $peran_user;
                $_SESSION['status_verifikasi'] = $user['status_verifikasi'];
                $_SESSION['gambar_profil']     = $user['gambar_profil'] ?: 'default.png';

                simpan_identitas_login_terakhir($nama_cookie_terakhir, (string) $user['email']);

                $token_lama = trim((string) ($user['token_ingat_saya'] ?? ''));
                $daftar_token_cookie = array_values(array_filter(
                    $daftar_token_cookie,
                    static fn($t) => !hash_equals($token_lama, $t)
                ));

                if ($tetap_ingat) {
                    $token_baru = bin2hex(random_bytes(32));
                    $stmt_tok = mysqli_prepare($koneksi, "UPDATE pengguna SET token_ingat_saya = ? WHERE id_pengguna = ?");
                    if ($stmt_tok) {
                        mysqli_stmt_bind_param($stmt_tok, 'si', $token_baru, $id_target);
                        mysqli_stmt_execute($stmt_tok);
                        mysqli_stmt_close($stmt_tok);
                    }
                    array_unshift($daftar_token_cookie, $token_baru);
                } else {
                    $stmt_hapus = mysqli_prepare($koneksi, "UPDATE pengguna SET token_ingat_saya = NULL WHERE id_pengguna = ?");
                    if ($stmt_hapus) {
                        mysqli_stmt_bind_param($stmt_hapus, 'i', $id_target);
                        mysqli_stmt_execute($stmt_hapus);
                        mysqli_stmt_close($stmt_hapus);
                    }
                }

                simpan_daftar_token_cookie($nama_cookie_ingat, $daftar_token_cookie);
                header("Location: " . tentukan_tujuan_login($peran_user));
                exit;
            }
        }
    }

    $pesan_alert = 'Kata sandi yang Anda masukkan tidak sesuai.';
    $tipe_alert  = 'error';
}

// Ambil semua profil yang tersimpan lewat token_ingat_saya
$profil_tersimpan = [];
$token_valid_baru = [];

foreach ($daftar_token_cookie as $tok) {
    $stmt_p = mysqli_prepare(
        $koneksi,
        "SELECT id_pengguna, nama_lengkap, nama_panggilan, email, gambar_profil, token_ingat_saya
         FROM pengguna
         WHERE token_ingat_saya = ?
         LIMIT 1"
    );
    if ($stmt_p) {
        mysqli_stmt_bind_param($stmt_p, 's', $tok);
        mysqli_stmt_execute($stmt_p);
        $res_p = mysqli_stmt_get_result($stmt_p);
        $row_p = mysqli_fetch_assoc($res_p);
        mysqli_stmt_close($stmt_p);

        if ($row_p) {
            $id_p = (int) $row_p['id_pengguna'];
            $nama_p = trim((string) ($row_p['nama_lengkap'] ?: ($row_p['nama_panggilan'] ?? 'Pengguna Studitman')));
            $token_valid_baru[] = $tok;
            $profil_tersimpan[] = [
                'id_pengguna' => $id_p,
                'nama'        => $nama_p,
                'email'       => (string) ($row_p['email'] ?? ''),
                'foto_url'    => normalisasi_foto_login($row_p['gambar_profil'] ?? 'default.png'),
                'inisial'     => buat_inisial_login($nama_p),
                'notifikasi'  => hitung_notifikasi_pengguna($koneksi, $id_p),
            ];
        }
    }
}

if (count($token_valid_baru) !== count($daftar_token_cookie)) {
    simpan_daftar_token_cookie($nama_cookie_ingat, $token_valid_baru);
}

$ada_profil_tersimpan = count($profil_tersimpan) > 0;
$tampilkan_daftar_profil = ($ada_profil_tersimpan && !$paksa_form_lain);
$id_profil_aktif_awal = (int) ($_POST['id_pengguna'] ?? ($profil_tersimpan[0]['id_pengguna'] ?? 0));
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - Studitman</title>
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

<body class="bg-slate-50 text-slate-900 min-h-screen flex items-center justify-center p-0 md:p-6">
    <div class="w-full max-w-6xl bg-white md:rounded-3xl shadow-xl shadow-slate-200/70 overflow-hidden grid grid-cols-1 lg:grid-cols-12 min-h-[680px]">

        <!-- Panel Kiri: Brand & Nilai Utama -->
        <div class="lg:col-span-6 bg-gradient-to-br from-brand-700 via-brand-600 to-brand-800 text-white p-8 sm:p-10 lg:p-12 flex flex-col justify-between">
            <div>
                <div class="inline-flex items-center gap-3 mb-10">
                    <div class="w-11 h-11 rounded-xl bg-white p-1.5 flex items-center justify-center shadow-md overflow-hidden">
                        <img
                            src="../aset/logo_studitman.png"
                            alt="Logo Studitman"
                            class="w-full h-full object-contain"
                            onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden');">
                        <i class="fa-solid fa-graduation-cap text-xl text-brand-700 hidden"></i>
                    </div>
                    <span class="font-display text-xl font-bold tracking-tight">Studitman</span>
                </div>

                <div class="mb-5">
                    <span class="inline-block text-[11px] font-semibold uppercase tracking-widest bg-white/15 text-blue-50 px-3.5 py-1.5 rounded-full border border-white/15">
                        Keuangan &amp; Perkuliahan
                    </span>
                </div>

                <h1 class="font-display text-4xl sm:text-5xl font-extrabold leading-[1.12] tracking-tight mb-4">
                    Hallo<br>Studitman
                </h1>
                <p class="text-blue-100 text-base sm:text-lg leading-relaxed max-w-md mb-8">
                    Kelola uang dan tugas Anda dengan mudah
                </p>

                <div class="space-y-4">
                    <div class="flex items-start gap-4 p-4 rounded-2xl bg-white/10 hover:bg-white/[0.14] transition border border-white/15">
                        <div class="w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center shrink-0 mt-0.5">
                            <i class="fa-solid fa-wallet text-base text-white"></i>
                        </div>
                        <div>
                            <h2 class="font-display font-bold text-base text-white">Kelola keuangan</h2>
                            <p class="text-sm text-blue-100/90 mt-0.5">Catat uang masuk dan keluar.</p>
                        </div>
                    </div>

                    <div class="flex items-start gap-4 p-4 rounded-2xl bg-white/10 hover:bg-white/[0.14] transition border border-white/15">
                        <div class="w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center shrink-0 mt-0.5">
                            <i class="fa-regular fa-file-lines text-base text-white"></i>
                        </div>
                        <div>
                            <h2 class="font-display font-bold text-base text-white">Atur perkuliahan</h2>
                            <p class="text-sm text-blue-100/90 mt-0.5">Simpan tugas dan catatan dalam satu tempat.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="pt-10 mt-8 border-t border-white/15 text-sm text-blue-100/85">
                Lebih teratur. Lebih fokus.
            </div>
        </div>

        <!-- Panel Kanan -->
        <div class="lg:col-span-6 p-7 sm:p-10 lg:p-14 flex flex-col justify-center bg-white">
            <div class="w-full max-w-md mx-auto">
                <p class="text-[11px] font-bold uppercase tracking-widest text-brand-600 mb-2">
                    STUDITMAN
                </p>
                <h2 class="font-display text-2xl sm:text-3xl font-bold text-slate-900 tracking-tight mb-1.5">
                    Selamat datang kembali
                </h2>
                <p id="subjudulLogin" class="text-sm text-slate-500 mb-7">
                    <?php if ($tampilkan_daftar_profil): ?>
                        Pilih akun tersimpan lalu masukkan kata sandi Anda.
                    <?php else: ?>
                        Masuk untuk melanjutkan ke akun Anda.
                    <?php endif; ?>
                </p>

                <?php if ($pesan_alert !== ''): ?>
                    <?php
                    $alert_style = match ($tipe_alert) {
                        'success' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                        'error'   => 'bg-rose-50 text-rose-800 border-rose-200',
                        default   => 'bg-amber-50 text-amber-800 border-amber-200',
                    };
                    ?>
                    <div class="mb-5 px-4 py-3 rounded-xl text-sm border flex items-center gap-2.5 <?= $alert_style; ?>" role="alert">
                        <i class="fa-solid fa-circle-info shrink-0"></i>
                        <span><?= htmlspecialchars($pesan_alert, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                <?php endif; ?>

                <!-- Tampilan Profil Tersimpan -->
                <div id="blokProfilTersimpan" class="<?= $tampilkan_daftar_profil ? '' : 'hidden'; ?>">
                    <div class="space-y-3">
                        <?php foreach ($profil_tersimpan as $prof): ?>
                            <?php
                            $jml_notif = (int) $prof['notifikasi'];
                            $teks_notif = $jml_notif > 9 ? '9+ notifikasi' : ($jml_notif > 0 ? $jml_notif . ' notifikasi' : '');
                            ?>
                            <button
                                type="button"
                                data-pilih-profil
                                data-id="<?= (int) $prof['id_pengguna']; ?>"
                                data-nama="<?= htmlspecialchars($prof['nama'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-email="<?= htmlspecialchars($prof['email'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-foto="<?= htmlspecialchars($prof['foto_url'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-inisial="<?= htmlspecialchars($prof['inisial'], ENT_QUOTES, 'UTF-8'); ?>"
                                class="w-full flex items-center justify-between gap-3.5 px-4 py-3.5 rounded-2xl border border-slate-200 hover:border-slate-300 hover:bg-slate-50/70 transition text-left cursor-pointer group">
                                <div class="flex items-center gap-3.5 min-w-0">
                                    <div class="w-12 h-12 rounded-full bg-slate-100 text-brand-700 font-display font-bold text-sm overflow-hidden flex items-center justify-center shrink-0 border border-slate-200">
                                        <?php if ($prof['foto_url'] !== ''): ?>
                                            <img
                                                src="<?= htmlspecialchars($prof['foto_url'], ENT_QUOTES, 'UTF-8'); ?>"
                                                alt="Foto profil <?= htmlspecialchars($prof['nama'], ENT_QUOTES, 'UTF-8'); ?>"
                                                class="w-full h-full object-cover">
                                        <?php else: ?>
                                            <span><?= htmlspecialchars($prof['inisial'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-[15px] font-semibold text-slate-900 truncate">
                                            <?= htmlspecialchars($prof['nama'], ENT_QUOTES, 'UTF-8'); ?>
                                        </p>
                                        <?php if ($teks_notif !== ''): ?>
                                            <p class="text-xs font-medium text-rose-600 mt-0.5 flex items-center gap-1.5">
                                                <span class="w-2 h-2 rounded-full bg-rose-600 inline-block"></span>
                                                <span><?= htmlspecialchars($teks_notif, ENT_QUOTES, 'UTF-8'); ?></span>
                                            </p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <i class="fa-solid fa-chevron-right text-sm text-slate-500 group-hover:translate-x-0.5 transition shrink-0"></i>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <!-- Form Sandi untuk Profil Tersimpan yang Dipilih -->
                    <div id="panelSandiProfil" class="hidden mt-4 p-4 rounded-2xl border border-brand-200 bg-brand-50/30">
                        <div class="flex items-center justify-between gap-3 pb-3 mb-3 border-b border-slate-200/80">
                            <div class="flex items-center gap-3 min-w-0">
                                <div id="avatarProfilDipilih" class="w-10 h-10 rounded-full bg-brand-100 text-brand-700 font-display font-bold text-xs overflow-hidden flex items-center justify-center shrink-0 border border-slate-200"></div>
                                <div class="min-w-0">
                                    <p id="namaProfilDipilih" class="text-sm font-bold text-slate-900 truncate"></p>
                                    <p id="emailProfilDipilih" class="text-xs text-slate-500 truncate"></p>
                                </div>
                            </div>
                            <button
                                type="button"
                                id="tutupPanelSandiProfil"
                                aria-label="Tutup form sandi profil"
                                class="text-slate-400 hover:text-slate-700 p-1.5 rounded-lg cursor-pointer">
                                <i class="fa-solid fa-xmark text-sm"></i>
                            </button>
                        </div>

                        <form action="login.php" method="POST" class="space-y-3.5" novalidate>
                            <input type="hidden" name="aksi" value="login_profil_tersimpan">
                            <input type="hidden" name="id_pengguna" id="idPenggunaProfilDipilih" value="<?= $id_profil_aktif_awal; ?>">

                            <div>
                                <label for="kata_sandi_profil" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Kata sandi
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none text-sm">
                                        <i class="fa-solid fa-lock"></i>
                                    </span>
                                    <input
                                        type="password"
                                        id="kata_sandi_profil"
                                        name="kata_sandi_profil"
                                        required
                                        autocomplete="current-password"
                                        placeholder="Masukkan kata sandi"
                                        class="w-full pl-10 pr-11 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                    <button
                                        type="button"
                                        data-toggle-sandi="kata_sandi_profil"
                                        aria-label="Tampilkan atau sembunyikan kata sandi"
                                        class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer">
                                        <i class="fa-regular fa-eye text-sm"></i>
                                    </button>
                                </div>
                            </div>

                            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer select-none">
                                <input
                                    type="checkbox"
                                    name="ingat_saya_profil"
                                    value="1"
                                    checked
                                    class="w-4 h-4 rounded border-slate-300 text-brand-600 focus:ring-brand-600/20 cursor-pointer">
                                <span>Ingat saya</span>
                            </label>

                            <button
                                type="submit"
                                class="w-full py-3.5 px-5 rounded-xl bg-brand-600 hover:bg-brand-700 active:scale-[0.99] text-white font-semibold text-sm shadow-md shadow-brand-600/25 transition cursor-pointer">
                                Masuk ke sistem
                            </button>
                        </form>
                    </div>

                    <!-- Tombol "Gunakan profil lain" -->
                    <button
                        type="button"
                        id="btnGunakanProfilLain"
                        class="w-full mt-4 h-12 px-4 rounded-2xl bg-slate-100 hover:bg-slate-200/80 active:scale-[0.99] text-slate-800 text-sm font-semibold flex items-center justify-center transition cursor-pointer">
                        Gunakan profil lain
                    </button>
                </div>

                <!-- Form Login Email & Sandi -->
                <div id="blokFormLoginStandar" class="<?= $tampilkan_daftar_profil ? 'hidden' : ''; ?>">
                    <form action="proses_login.php" method="POST" class="space-y-5" novalidate>
                        <div>
                            <label for="email" class="block text-sm font-medium text-slate-700 mb-1.5">
                                Email
                            </label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none text-sm">
                                    <i class="fa-solid fa-at"></i>
                                </span>
                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    required
                                    autocomplete="username"
                                    value="<?= htmlspecialchars($email_bawaan, ENT_QUOTES, 'UTF-8'); ?>"
                                    placeholder="Masukkan email"
                                    class="w-full pl-10 pr-4 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            </div>
                        </div>

                        <div>
                            <label for="kata_sandi" class="block text-sm font-medium text-slate-700 mb-1.5">
                                Kata sandi
                            </label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none text-sm">
                                    <i class="fa-solid fa-lock"></i>
                                </span>
                                <input
                                    type="password"
                                    id="kata_sandi"
                                    name="kata_sandi"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Masukkan kata sandi"
                                    class="w-full pl-10 pr-11 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                <button
                                    type="button"
                                    data-toggle-sandi="kata_sandi"
                                    aria-label="Tampilkan atau sembunyikan kata sandi"
                                    class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="flex items-center justify-between text-sm pt-0.5">
                            <label class="inline-flex items-center gap-2 text-slate-600 cursor-pointer select-none">
                                <input
                                    type="checkbox"
                                    name="ingat_saya"
                                    value="1"
                                    class="w-4 h-4 rounded border-slate-300 text-brand-600 focus:ring-brand-600/20 cursor-pointer">
                                <span>Ingat saya</span>
                            </label>
                            <a href="lupa_sandi.php" class="font-medium text-brand-600 hover:text-brand-700 hover:underline">
                                Lupa kata sandi?
                            </a>
                        </div>

                        <button
                            type="submit"
                            class="w-full py-3.5 px-5 rounded-xl bg-brand-600 hover:bg-brand-700 active:scale-[0.99] text-white font-semibold text-sm shadow-md shadow-brand-600/25 transition cursor-pointer">
                            Masuk ke sistem
                        </button>
                    </form>

                    <?php if ($ada_profil_tersimpan): ?>
                        <div class="mt-4 text-center">
                            <button
                                type="button"
                                id="btnKembaliKeProfilTersimpan"
                                class="text-xs font-semibold text-brand-600 hover:underline cursor-pointer">
                                Kembali ke profil tersimpan
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Link Daftar Akun -->
                <p class="mt-7 text-center text-sm text-slate-500">
                    Belum punya akun?
                    <a href="daftar.php" class="font-semibold text-slate-900 hover:text-brand-600 underline underline-offset-4">
                        Daftar Akun
                    </a>
                </p>
            </div>
        </div>

    </div>

    <script>
        document.querySelectorAll('[data-toggle-sandi]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const targetId = btn.getAttribute('data-toggle-sandi');
                const input = targetId ? document.getElementById(targetId) : null;
                const icon = btn.querySelector('i');
                if (!input || !icon) return;

                const isPassword = input.getAttribute('type') === 'password';
                input.setAttribute('type', isPassword ? 'text' : 'password');
                icon.classList.toggle('fa-eye', !isPassword);
                icon.classList.toggle('fa-eye-slash', isPassword);
            });
        });

        const blokProfilTersimpan = document.getElementById('blokProfilTersimpan');
        const blokFormLoginStandar = document.getElementById('blokFormLoginStandar');
        const btnGunakanProfilLain = document.getElementById('btnGunakanProfilLain');
        const btnKembaliKeProfilTersimpan = document.getElementById('btnKembaliKeProfilTersimpan');
        const subjudulLogin = document.getElementById('subjudulLogin');

        const panelSandiProfil = document.getElementById('panelSandiProfil');
        const avatarProfilDipilih = document.getElementById('avatarProfilDipilih');
        const namaProfilDipilih = document.getElementById('namaProfilDipilih');
        const emailProfilDipilih = document.getElementById('emailProfilDipilih');
        const idPenggunaProfilDipilih = document.getElementById('idPenggunaProfilDipilih');
        const kataSandiProfil = document.getElementById('kata_sandi_profil');
        const tutupPanelSandiProfil = document.getElementById('tutupPanelSandiProfil');

        function bukaFormLoginEmail(fokusKeEmail = true) {
            blokProfilTersimpan?.classList.add('hidden');
            blokFormLoginStandar?.classList.remove('hidden');
            if (subjudulLogin) {
                subjudulLogin.textContent = 'Masuk untuk melanjutkan ke akun Anda.';
            }
            if (fokusKeEmail) {
                const inputEmail = document.getElementById('email');
                inputEmail?.focus();
                if (inputEmail && inputEmail.value !== '') {
                    document.getElementById('kata_sandi')?.focus();
                }
            }
        }

        document.querySelectorAll('[data-pilih-profil]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = btn.getAttribute('data-id') || '';
                const nama = btn.getAttribute('data-nama') || '';
                const email = btn.getAttribute('data-email') || '';
                const foto = btn.getAttribute('data-foto') || '';
                const inisial = btn.getAttribute('data-inisial') || 'BZ';

                if (idPenggunaProfilDipilih) idPenggunaProfilDipilih.value = id;
                if (namaProfilDipilih) namaProfilDipilih.textContent = nama;
                if (emailProfilDipilih) emailProfilDipilih.textContent = email;

                if (avatarProfilDipilih) {
                    if (foto) {
                        avatarProfilDipilih.innerHTML = `<img src="${foto}" alt="${nama}" class="w-full h-full object-cover">`;
                    } else {
                        avatarProfilDipilih.innerHTML = `<span>${inisial}</span>`;
                    }
                }

                panelSandiProfil?.classList.remove('hidden');
                if (kataSandiProfil) {
                    kataSandiProfil.value = '';
                    kataSandiProfil.focus();
                }
            });
        });

        tutupPanelSandiProfil?.addEventListener('click', () => {
            panelSandiProfil?.classList.add('hidden');
            if (kataSandiProfil) kataSandiProfil.value = '';
        });

        btnGunakanProfilLain?.addEventListener('click', () => {
            bukaFormLoginEmail(true);
        });

        btnKembaliKeProfilTersimpan?.addEventListener('click', () => {
            blokFormLoginStandar?.classList.add('hidden');
            blokProfilTersimpan?.classList.remove('hidden');
            if (subjudulLogin) {
                subjudulLogin.textContent = 'Pilih akun tersimpan lalu masukkan kata sandi Anda.';
            }
        });
    </script>
</body>

</html>