<?php
date_default_timezone_set('Asia/Makassar');
session_start();

if (isset($_SESSION['id_pengguna'])) {
    header("Location: ../halaman/dasbor.php");
    exit;
}

require_once __DIR__ . '/../konfigurasi/koneksi.php';

$pesan_alert          = '';
$tipe_alert           = 'info';
$email_terverifikasi   = '';
$pertanyaan_akun      = '';
$token_aktif_valid    = false;
$tautan_reset_aksi    = '';
$token_query_raw      = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));

function normalisasi_jawaban_keamanan(string $jawaban): string
{
    $bersih = preg_replace('/\s+/u', ' ', trim($jawaban)) ?? trim($jawaban);
    return mb_strtolower($bersih, 'UTF-8');
}

function deteksi_kolom_sandi_pengguna(mysqli $koneksi): string
{
    $kandidat = ['kata_sandi', 'password', 'sandi'];
    foreach ($kandidat as $kol) {
        $res = mysqli_query($koneksi, "SHOW COLUMNS FROM pengguna LIKE '" . mysqli_real_escape_string($koneksi, $kol) . "'");
        if ($res) {
            $ada = mysqli_num_rows($res) > 0;
            mysqli_free_result($res);
            if ($ada) {
                return $kol;
            }
        }
    }
    return 'kata_sandi';
}

function bangun_tautan_reset(string $token_raw): string
{
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
    $scheme = $is_https ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path   = $_SERVER['PHP_SELF'] ?? '/autentikasi/lupa_sandi.php';
    return $scheme . '://' . $host . $path . '?token=' . urlencode($token_raw);
}

function cari_reset_valid(mysqli $koneksi, string $token_raw): ?array
{
    $bersih = trim($token_raw);
    if ($bersih === '' || !preg_match('/^[a-f0-9]{64}$/i', $bersih)) {
        return null;
    }

    $token_hash = hash('sha256', strtolower($bersih));
    $waktu_kini = date('Y-m-d H:i:s');

    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT r.id_reset, r.id_pengguna, r.kedaluwarsa_pada, p.email, p.nama_panggilan
         FROM reset_kata_sandi r
         INNER JOIN pengguna p ON p.id_pengguna = r.id_pengguna
         WHERE r.token_hash = ?
           AND r.digunakan_pada IS NULL
           AND r.kedaluwarsa_pada > ?
         ORDER BY r.id_reset DESC
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'ss', $token_hash, $waktu_kini);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    return $row ?: null;
}

function sandi_memenuhi_kriteria(string $sandi): bool
{
    if (mb_strlen($sandi, 'UTF-8') < 8) {
        return false;
    }
    if (!preg_match('/\p{Lu}/u', $sandi)) {
        return false;
    }
    if (!preg_match('/\p{N}/u', $sandi)) {
        return false;
    }
    return true;
}

if ($token_query_raw !== '') {
    $data_reset = cari_reset_valid($koneksi, $token_query_raw);
    if ($data_reset !== null) {
        $token_aktif_valid = true;
        $tautan_reset_aksi = bangun_tautan_reset($token_query_raw);
    } else {
        $pesan_alert = 'Tautan atau sesi reset kata sandi tidak valid atau sudah kedaluwarsa. Silakan ulangi verifikasi pertanyaan keamanan.';
        $tipe_alert  = 'warning';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = trim((string) ($_POST['aksi'] ?? ''));

    if ($aksi === 'cari_pertanyaan') {
        $email_in = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');

        if ($email_in === '' || !filter_var($email_in, FILTER_VALIDATE_EMAIL)) {
            $pesan_alert = 'Masukkan alamat email yang valid.';
            $tipe_alert  = 'warning';
        } else {
            $stmt_usr = mysqli_prepare(
                $koneksi,
                "SELECT id_pengguna, email, pertanyaan_keamanan, jawaban_keamanan_hash
                 FROM pengguna
                 WHERE LOWER(email) = ?
                 LIMIT 1"
            );
            $usr = null;
            if ($stmt_usr) {
                mysqli_stmt_bind_param($stmt_usr, 's', $email_in);
                mysqli_stmt_execute($stmt_usr);
                $res_usr = mysqli_stmt_get_result($stmt_usr);
                $usr     = mysqli_fetch_assoc($res_usr);
                mysqli_stmt_close($stmt_usr);
            }

            $pertanyaan_db = trim((string) ($usr['pertanyaan_keamanan'] ?? ''));
            $hash_jwbn_db  = (string) ($usr['jawaban_keamanan_hash'] ?? '');

            if ($usr && $pertanyaan_db !== '' && $hash_jwbn_db !== '') {
                $email_terverifikasi = (string) $usr['email'];
                $pertanyaan_akun    = $pertanyaan_db;
                $pesan_alert        = 'Jawab pertanyaan keamanan akun Anda untuk melanjutkan.';
                $tipe_alert         = 'info';
            } elseif ($usr) {
                $pesan_alert = 'Akun ini belum mengatur pertanyaan keamanan di halaman Edit Profil.';
                $tipe_alert  = 'warning';
            } else {
                $pesan_alert = 'Email yang Anda masukkan belum terdaftar di sistem.';
                $tipe_alert  = 'warning';
            }
        }
    } elseif ($aksi === 'verifikasi_jawaban') {
        $email_in   = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
        $jawaban_in = normalisasi_jawaban_keamanan((string) ($_POST['jawaban_keamanan'] ?? ''));

        $stmt_usr = mysqli_prepare(
            $koneksi,
            "SELECT id_pengguna, email, pertanyaan_keamanan, jawaban_keamanan_hash
             FROM pengguna
             WHERE LOWER(email) = ?
             LIMIT 1"
        );
        $usr = null;
        if ($stmt_usr && $email_in !== '') {
            mysqli_stmt_bind_param($stmt_usr, 's', $email_in);
            mysqli_stmt_execute($stmt_usr);
            $res_usr = mysqli_stmt_get_result($stmt_usr);
            $usr     = mysqli_fetch_assoc($res_usr);
            mysqli_stmt_close($stmt_usr);
        }

        $pertanyaan_db = trim((string) ($usr['pertanyaan_keamanan'] ?? ''));
        $hash_jwbn_db  = (string) ($usr['jawaban_keamanan_hash'] ?? '');

        if (!$usr || $pertanyaan_db === '' || $hash_jwbn_db === '') {
            $pesan_alert = 'Pertanyaan keamanan tidak ditemukan untuk akun tersebut.';
            $tipe_alert  = 'warning';
        } elseif ($jawaban_in === '' || !password_verify($jawaban_in, $hash_jwbn_db)) {
            $email_terverifikasi = (string) $usr['email'];
            $pertanyaan_akun    = $pertanyaan_db;
            $pesan_alert        = 'Jawaban pertanyaan keamanan tidak sesuai. Silakan coba lagi.';
            $tipe_alert         = 'error';
        } else {
            $id_usr = (int) $usr['id_pengguna'];

            $stmt_inv = mysqli_prepare(
                $koneksi,
                "UPDATE reset_kata_sandi
                 SET digunakan_pada = NOW()
                 WHERE id_pengguna = ? AND digunakan_pada IS NULL"
            );
            if ($stmt_inv) {
                mysqli_stmt_bind_param($stmt_inv, 'i', $id_usr);
                mysqli_stmt_execute($stmt_inv);
                mysqli_stmt_close($stmt_inv);
            }

            $token_raw        = bin2hex(random_bytes(32));
            $token_hash       = hash('sha256', $token_raw);
            $kedaluwarsa_pada = date('Y-m-d H:i:s', time() + (5 * 60));
            $tersimpan_db     = false;

            $stmt_ins = mysqli_prepare(
                $koneksi,
                "INSERT INTO reset_kata_sandi (id_pengguna, token_hash, kedaluwarsa_pada)
                 VALUES (?, ?, ?)"
            );
            if ($stmt_ins) {
                mysqli_stmt_bind_param($stmt_ins, 'iss', $id_usr, $token_hash, $kedaluwarsa_pada);
                $tersimpan_db = mysqli_stmt_execute($stmt_ins);
                mysqli_stmt_close($stmt_ins);
            }

            if ($tersimpan_db) {
                $token_query_raw   = $token_raw;
                $token_aktif_valid = true;
                $tautan_reset_aksi = bangun_tautan_reset($token_raw);
                $pesan_alert       = 'Jawaban keamanan terverifikasi. Silakan klik tombol di bawah atau langsung isi kata sandi baru (berlaku 5 menit).';
                $tipe_alert        = 'success';
            } else {
                $email_terverifikasi = (string) $usr['email'];
                $pertanyaan_akun    = $pertanyaan_db;
                $pesan_alert        = 'Gagal membuat sesi reset kata sandi. Silakan coba lagi.';
                $tipe_alert         = 'error';
            }
        }
    } elseif ($aksi === 'reset_sandi') {
        $sandi_baru       = (string) ($_POST['kata_sandi_baru'] ?? '');
        $sandi_konfirmasi = (string) ($_POST['konfirmasi_kata_sandi'] ?? '');
        $data_reset       = cari_reset_valid($koneksi, $token_query_raw);

        if ($data_reset === null) {
            $token_aktif_valid = false;
            $pesan_alert       = 'Sesi reset tidak valid atau sudah kedaluwarsa. Silakan ulangi verifikasi pertanyaan keamanan.';
            $tipe_alert        = 'error';
        } elseif (!sandi_memenuhi_kriteria($sandi_baru)) {
            $token_aktif_valid = true;
            $tautan_reset_aksi = bangun_tautan_reset($token_query_raw);
            $pesan_alert       = 'Kata sandi baru harus minimal 8 karakter, memuat 1 huruf kapital, dan 1 angka.';
            $tipe_alert        = 'warning';
        } elseif ($sandi_baru !== $sandi_konfirmasi) {
            $token_aktif_valid = true;
            $tautan_reset_aksi = bangun_tautan_reset($token_query_raw);
            $pesan_alert       = 'Konfirmasi kata sandi tidak cocok.';
            $tipe_alert        = 'warning';
        } else {
            $id_usr     = (int) $data_reset['id_pengguna'];
            $id_reset   = (int) $data_reset['id_reset'];
            $hash_sandi = password_hash($sandi_baru, PASSWORD_DEFAULT);
            $kol_sandi  = deteksi_kolom_sandi_pengguna($koneksi);

            mysqli_begin_transaction($koneksi);
            try {
                $sql_upd = "UPDATE pengguna SET `{$kol_sandi}` = ? WHERE id_pengguna = ?";
                $stmt_upd = mysqli_prepare($koneksi, $sql_upd);
                if (!$stmt_upd) {
                    throw new RuntimeException('Gagal menyiapkan pembaruan kata sandi.');
                }
                mysqli_stmt_bind_param($stmt_upd, 'si', $hash_sandi, $id_usr);
                if (!mysqli_stmt_execute($stmt_upd)) {
                    mysqli_stmt_close($stmt_upd);
                    throw new RuntimeException('Gagal menyimpan kata sandi baru.');
                }
                mysqli_stmt_close($stmt_upd);

                $stmt_used = mysqli_prepare(
                    $koneksi,
                    "UPDATE reset_kata_sandi SET digunakan_pada = NOW() WHERE id_reset = ?"
                );
                if (!$stmt_used) {
                    throw new RuntimeException('Gagal menandai token terpakai.');
                }
                mysqli_stmt_bind_param($stmt_used, 'i', $id_reset);
                if (!mysqli_stmt_execute($stmt_used)) {
                    mysqli_stmt_close($stmt_used);
                    throw new RuntimeException('Gagal memperbarui status token.');
                }
                mysqli_stmt_close($stmt_used);

                mysqli_commit($koneksi);
                header("Location: login.php?status=sandi_diperbarui");
                exit;
            } catch (Throwable $e) {
                mysqli_rollback($koneksi);
                $token_aktif_valid = true;
                $tautan_reset_aksi = bangun_tautan_reset($token_query_raw);
                $pesan_alert       = 'Terjadi kesalahan saat mengatur ulang kata sandi. Silakan coba lagi.';
                $tipe_alert        = 'error';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Lupa Kata Sandi - Studitman</title>
    <link rel="icon" type="image/png" href="../aset/logo_studitman.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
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
            padding-bottom: env(safe-area-inset-bottom, 0px);
        }

        h1,
        .font-display {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
    </style>
</head>

<body class="bg-slate-50/90 text-slate-900 min-h-dvh flex flex-col justify-between px-4 py-5 sm:p-6 overflow-x-hidden">
    <main class="w-full max-w-md mx-auto my-auto min-w-0">
        <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xl shadow-slate-900/5 p-5 sm:p-8 space-y-5 sm:space-y-6">

            <!-- Header Brand -->
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl sm:rounded-2xl bg-brand-50 border border-brand-100 p-1.5 flex items-center justify-center shrink-0">
                    <img
                        src="../aset/logo_studitman.png"
                        alt="Logo Studitman"
                        class="w-full h-full object-contain"
                        onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden');">
                    <i class="fa-solid fa-key text-brand-700 text-base hidden"></i>
                </div>
                <div class="min-w-0">
                    <h1 class="font-display text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight leading-snug">
                        <?= $token_aktif_valid ? 'Atur ulang kata sandi' : 'Lupa kata sandi'; ?>
                    </h1>
                </div>
            </div>

            <?php if ($pesan_alert !== ''): ?>
                <?php
                $alert_class = match ($tipe_alert) {
                    'success' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                    'warning' => 'bg-amber-50 text-amber-800 border-amber-200',
                    'error'   => 'bg-rose-50 text-rose-800 border-rose-200',
                    default   => 'bg-blue-50 text-blue-800 border-blue-200',
                };
                ?>
                <div class="px-3.5 sm:px-4 py-3 rounded-xl text-xs sm:text-sm border flex items-start gap-2.5 leading-relaxed <?= $alert_class; ?>" role="alert">
                    <i class="fa-solid fa-circle-info mt-0.5 shrink-0"></i>
                    <span class="break-words min-w-0"><?= htmlspecialchars($pesan_alert, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($token_aktif_valid): ?>
                <?php if ($tautan_reset_aksi !== ''): ?>
                    <div class="p-3.5 rounded-2xl bg-blue-50/70 border border-blue-200 text-xs sm:text-sm flex items-center justify-between gap-2">
                        <a
                            href="<?= htmlspecialchars($tautan_reset_aksi, ENT_QUOTES, 'UTF-8'); ?>"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-semibold transition">
                            <span>Klik untuk ubah kata sandi</span>
                            <i class="fa-solid fa-arrow-right text-xs shrink-0"></i>
                        </a>
                    </div>
                <?php endif; ?>

                <!-- Form Atur Ulang Kata Sandi -->
                <form method="POST" action="lupa_sandi.php" id="formResetSandi" class="space-y-4">
                    <input type="hidden" name="aksi" value="reset_sandi">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($token_query_raw, ENT_QUOTES, 'UTF-8'); ?>">

                    <div>
                        <label for="kataSandiBaru" class="block text-xs sm:text-sm font-semibold text-slate-700 mb-1.5">
                            Kata sandi baru <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="password"
                            id="kataSandiBaru"
                            name="kata_sandi_baru"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            placeholder="Buat kata sandi baru"
                            class="w-full min-h-[44px] px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-base sm:text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">

                        <ul id="daftarKriteriaSandi" class="mt-2.5 space-y-1.5 text-xs">
                            <li id="kriteriaPanjang" class="flex items-center gap-2 text-slate-500 transition-colors">
                                <i class="fa-regular fa-circle text-[11px] text-slate-300 shrink-0"></i>
                                <span>Minimal 8 karakter</span>
                            </li>
                            <li id="kriteriaKapital" class="flex items-center gap-2 text-slate-500 transition-colors">
                                <i class="fa-regular fa-circle text-[11px] text-slate-300 shrink-0"></i>
                                <span>1 huruf kapital</span>
                            </li>
                            <li id="kriteriaAngka" class="flex items-center gap-2 text-slate-500 transition-colors">
                                <i class="fa-regular fa-circle text-[11px] text-slate-300 shrink-0"></i>
                                <span>1 karakter angka</span>
                            </li>
                        </ul>
                    </div>

                    <div>
                        <label for="konfirmasiKataSandi" class="block text-xs sm:text-sm font-semibold text-slate-700 mb-1.5">
                            Konfirmasi kata sandi <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="password"
                            id="konfirmasiKataSandi"
                            name="konfirmasi_kata_sandi"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            placeholder="Ulangi kata sandi baru"
                            class="w-full min-h-[44px] px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-base sm:text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                    </div>

                    <button
                        type="submit"
                        class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 active:bg-brand-700 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                        <span>Simpan kata sandi</span>
                        <i class="fa-solid fa-check text-xs"></i>
                    </button>
                </form>
            <?php elseif ($email_terverifikasi !== '' && $pertanyaan_akun !== ''): ?>
                <!-- Langkah 2: Jawab Pertanyaan Keamanan -->
                <form method="POST" action="lupa_sandi.php" class="space-y-4">
                    <input type="hidden" name="aksi" value="verifikasi_jawaban">
                    <input type="hidden" name="email" value="<?= htmlspecialchars($email_terverifikasi, ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Pertanyaan keamanan</p>
                        <p class="text-xs sm:text-sm font-semibold text-slate-800">
                            <?= htmlspecialchars($pertanyaan_akun, ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                    </div>

                    <div>
                        <label for="jawabanKeamanan" class="block text-xs sm:text-sm font-semibold text-slate-700 mb-1.5">
                            Jawaban Anda <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            id="jawabanKeamanan"
                            name="jawaban_keamanan"
                            required
                            autocomplete="off"
                            placeholder="Masukkan jawaban keamanan"
                            class="w-full min-h-[44px] px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-base sm:text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                    </div>

                    <button
                        type="submit"
                        class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 active:bg-brand-700 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                        <span>Verifikasi jawaban</span>
                        <i class="fa-solid fa-shield-check text-xs"></i>
                    </button>
                </form>
            <?php else: ?>
                <!-- Langkah 1: Masukkan Email Terdaftar -->
                <form method="POST" action="lupa_sandi.php" class="space-y-4">
                    <input type="hidden" name="aksi" value="cari_pertanyaan">

                    <div>
                        <label for="emailAkun" class="block text-xs sm:text-sm font-semibold text-slate-700 mb-1.5">
                            Email terdaftar <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="email"
                            id="emailAkun"
                            name="email"
                            required
                            inputmode="email"
                            autocomplete="email"
                            placeholder="nama@email.com"
                            class="w-full min-h-[44px] px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-base sm:text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                    </div>

                    <button
                        type="submit"
                        class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 active:bg-brand-700 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                        <span>Lanjutkan</span>
                        <i class="fa-solid fa-angle-right"></i>
                    </button>
                </form>
            <?php endif; ?>

            <div class="pt-3.5 border-t border-slate-100 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2.5 text-xs">
                <a href="login.php" class="min-h-[36px] font-semibold text-brand-600 hover:text-brand-700 hover:underline inline-flex items-center gap-1.5 py-1">
                    <i class="fa-solid fa-arrow-left text-[11px]"></i>
                    <span>Kembali ke halaman masuk</span>
                </a>
                <?php if ($token_aktif_valid || $email_terverifikasi !== ''): ?>
                    <a href="lupa_sandi.php" class="min-h-[36px] text-slate-500 hover:text-slate-700 inline-flex items-center py-1">
                        Ulangi dari awal
                    </a>
                <?php endif; ?>
            </div>

        </div>
    </main>

    <footer class="py-3.5 text-center text-xs text-slate-400">
        &copy; 2026 Studitman
    </footer>

    <script>
        const inputSandiBaru = document.getElementById('kataSandiBaru');
        const inputKonfirmasi = document.getElementById('konfirmasiKataSandi');
        const formResetSandi = document.getElementById('formResetSandi');

        const itemPanjang = document.getElementById('kriteriaPanjang');
        const itemKapital = document.getElementById('kriteriaKapital');
        const itemAngka = document.getElementById('kriteriaAngka');

        function perbaruiItemKriteria(el, terpenuhi) {
            if (!el) return;
            const icon = el.querySelector('i');
            if (terpenuhi) {
                el.classList.remove('text-slate-500');
                el.classList.add('text-emerald-700', 'font-medium');
                if (icon) {
                    icon.className = 'fa-solid fa-circle-check text-[12px] text-emerald-600 shrink-0';
                }
            } else {
                el.classList.remove('text-emerald-700', 'font-medium');
                el.classList.add('text-slate-500');
                if (icon) {
                    icon.className = 'fa-regular fa-circle text-[11px] text-slate-300 shrink-0';
                }
            }
        }

        function cekKriteriaSandi() {
            if (!inputSandiBaru) return false;
            const nilai = inputSandiBaru.value || '';
            const adaPanjang = nilai.length >= 8;
            const adaKapital = /\p{Lu}/u.test(nilai);
            const adaAngka = /\p{N}/u.test(nilai);

            perbaruiItemKriteria(itemPanjang, adaPanjang);
            perbaruiItemKriteria(itemKapital, adaKapital);
            perbaruiItemKriteria(itemAngka, adaAngka);

            return adaPanjang && adaKapital && adaAngka;
        }

        inputSandiBaru?.addEventListener('input', cekKriteriaSandi);
        cekKriteriaSandi();

        formResetSandi?.addEventListener('submit', (e) => {
            const validKriteria = cekKriteriaSandi();
            if (!validKriteria) {
                e.preventDefault();
                inputSandiBaru?.focus();
                alert('Kata sandi baru harus memenuhi semua kriteria: minimal 8 karakter, 1 huruf kapital, dan 1 karakter angka.');
                return;
            }
            if (inputKonfirmasi && inputSandiBaru && inputKonfirmasi.value !== inputSandiBaru.value) {
                e.preventDefault();
                inputKonfirmasi.focus();
                alert('Konfirmasi kata sandi tidak cocok.');
            }
        });
    </script>
</body>

</html>