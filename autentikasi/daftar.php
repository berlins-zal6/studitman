<?php
date_default_timezone_set('Asia/Makassar');
session_start();
require_once __DIR__ . '/../konfigurasi/koneksi.php';

if (isset($_SESSION['id_pengguna'])) {
    header("Location: ../halaman/dasbor.php");
    exit;
}

$pesan_error        = '';
$pesan_info         = '';
$buka_form_email    = false;
$nilai_email        = '';
$nilai_nama_lengkap = '';

if (isset($_GET['oauth'])) {
    $provider = strtolower(trim((string) $_GET['oauth']));
    if ($provider === 'google') {
        $pesan_info = 'Integrasi daftar dengan Google belum dikonfigurasi. Silakan daftar menggunakan Alamat email di bawah.';
        $buka_form_email = true;
    } elseif ($provider === 'apple') {
        $pesan_info = 'Integrasi daftar dengan Apple belum dikonfigurasi. Silakan daftar menggunakan Alamat email di bawah.';
        $buka_form_email = true;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['aksi'] ?? '') === 'daftar_email') {
    $buka_form_email    = true;
    $nilai_email        = trim((string) ($_POST['email'] ?? ''));
    $nilai_nama_lengkap = trim((string) ($_POST['nama_lengkap'] ?? ''));
    $kata_sandi         = (string) ($_POST['kata_sandi'] ?? '');
    $konfirmasi_sandi   = (string) ($_POST['konfirmasi_sandi'] ?? '');

    $panjang_ok = mb_strlen($kata_sandi, 'UTF-8') >= 8;
    $kapital_ok = (bool) preg_match('/[A-Z]/', $kata_sandi);
    $angka_ok   = (bool) preg_match('/[0-9]/', $kata_sandi);

    if ($nilai_email === '' || !filter_var($nilai_email, FILTER_VALIDATE_EMAIL)) {
        $pesan_error = 'Masukkan alamat email yang valid terlebih dahulu.';
    } elseif ($nilai_nama_lengkap === '') {
        $pesan_error = 'Nama lengkap wajib diisi.';
    } elseif (!$panjang_ok || !$kapital_ok || !$angka_ok) {
        $pesan_error = 'Kata sandi harus memenuhi semua kriteria: minimal 8 karakter, 1 huruf kapital, dan 1 angka.';
    } elseif ($konfirmasi_sandi === '' || $kata_sandi !== $konfirmasi_sandi) {
        $pesan_error = 'Konfirmasi kata sandi tidak cocok.';
    } else {
        $stmt_cek = mysqli_prepare($koneksi, "SELECT id_pengguna FROM pengguna WHERE email = ? LIMIT 1");
        if ($stmt_cek) {
            mysqli_stmt_bind_param($stmt_cek, 's', $nilai_email);
            mysqli_stmt_execute($stmt_cek);
            $res_cek   = mysqli_stmt_get_result($stmt_cek);
            $sudah_ada = mysqli_fetch_assoc($res_cek);
            mysqli_stmt_close($stmt_cek);

            if ($sudah_ada) {
                $pesan_error = 'Email ini sudah terdaftar. Silakan masuk atau gunakan email lain.';
            } else {
                $nama_panggilan    = preg_split('/\s+/', $nilai_nama_lengkap)[0] ?? $nilai_nama_lengkap;
                $jenis_kelamin     = 'laki-laki';
                $hash_sandi        = password_hash($kata_sandi, PASSWORD_DEFAULT);
                $peran             = 'pengguna';
                $status_verifikasi = 'belum_terverifikasi';
                $gambar_profil     = 'default.png';

                $stmt_ins = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO pengguna
                        (nama_lengkap, nama_panggilan, jenis_kelamin, email, kata_sandi, peran, status_verifikasi, gambar_profil)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                );
                if ($stmt_ins) {
                    mysqli_stmt_bind_param(
                        $stmt_ins,
                        'ssssssss',
                        $nilai_nama_lengkap,
                        $nama_panggilan,
                        $jenis_kelamin,
                        $nilai_email,
                        $hash_sandi,
                        $peran,
                        $status_verifikasi,
                        $gambar_profil
                    );
                    if (mysqli_stmt_execute($stmt_ins)) {
                        mysqli_stmt_close($stmt_ins);
                        header("Location: login.php?status=daftar_berhasil&email=" . urlencode($nilai_email));
                        exit;
                    }
                    mysqli_stmt_close($stmt_ins);
                }
                $pesan_error = 'Terjadi kesalahan saat menyimpan data akun ke database.';
            }
        } else {
            $pesan_error = 'Gagal memeriksa ketersediaan email di database.';
        }
    }
}

$url_google_oauth = is_file(__DIR__ . '/google_oauth.php') ? 'google_oauth.php?mode=daftar' : 'daftar.php?oauth=google';
$url_apple_oauth  = is_file(__DIR__ . '/apple_oauth.php') ? 'apple_oauth.php?mode=daftar' : 'daftar.php?oauth=apple';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun - Studitman</title>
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
                            700: '#18449c',
                            800: '#153b8a',
                            900: '#112f6e',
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

<body class="bg-white text-slate-900 min-h-screen flex items-center justify-center p-0 sm:p-5 lg:p-6">
    <div class="w-full max-w-[1160px] bg-white sm:rounded-2xl overflow-hidden grid grid-cols-1 lg:grid-cols-12 min-h-screen sm:min-h-[690px]">

        <!-- Panel Kiri (Biru Studitman) -->
        <div class="lg:col-span-5 bg-[#18459e] text-white p-7 sm:p-10 flex flex-col justify-between sm:rounded-2xl">
            <div>
                <a href="../index.php" class="inline-flex items-center gap-3.5 mb-10">
                    <div class="w-11 h-11 rounded-xl bg-white p-1.5 flex items-center justify-center shadow-sm overflow-hidden shrink-0">
                        <img
                            src="../aset/logo_studitman.png"
                            alt="Logo Studitman"
                            class="w-full h-full object-contain"
                            onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden');">
                        <i class="fa-solid fa-graduation-cap text-xl text-[#18459e] hidden"></i>
                    </div>
                    <span class="font-display text-xl font-bold tracking-tight text-white">Studitman</span>
                </a>

                <div class="mb-5">
                    <span class="inline-block text-[10px] font-bold uppercase tracking-widest bg-white/15 text-blue-50 px-3.5 py-1.5 rounded-full">
                        KEUANGAN &amp; PERKULIAHAN
                    </span>
                </div>

                <h1 class="font-display text-3xl sm:text-[34px] font-extrabold leading-[1.18] tracking-tight text-white mb-4">
                    Kelola uang &amp; tugas Anda dengan mudah
                </h1>

                <p class="text-blue-100/90 text-sm sm:text-[15px] leading-relaxed mb-9 max-w-sm">
                    Satu tempat untuk keuangan dan perkuliahan Anda.
                </p>

                <div class="space-y-3.5">
                    <div class="rounded-xl bg-white/[0.06] border border-white/15 p-4 flex items-start gap-3.5">
                        <div class="w-9 h-9 rounded-lg bg-white/15 flex items-center justify-center shrink-0 mt-0.5">
                            <i class="fa-solid fa-money-bill-wave text-sm text-white"></i>
                        </div>
                        <div>
                            <h2 class="font-display text-sm font-bold text-white">Kelola keuangan</h2>
                            <p class="text-xs text-blue-100/85 mt-1">Catat uang masuk dan keluar.</p>
                        </div>
                    </div>

                    <div class="rounded-xl bg-white/[0.06] border border-white/15 p-4 flex items-start gap-3.5">
                        <div class="w-9 h-9 rounded-lg bg-white/15 flex items-center justify-center shrink-0 mt-0.5">
                            <i class="fa-regular fa-file-lines text-sm text-white"></i>
                        </div>
                        <div>
                            <h2 class="font-display text-sm font-bold text-white">Atur perkuliahan</h2>
                            <p class="text-xs text-blue-100/85 mt-1">Simpan tugas dan catatan dalam satu tempat.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="pt-6 mt-10 border-t border-white/15 text-xs sm:text-sm text-blue-100/85">
                Lebih teratur. Lebih fokus.
            </div>
        </div>

        <!-- Panel Kanan -->
        <div class="lg:col-span-7 p-7 sm:p-12 lg:p-16 flex flex-col justify-center bg-white">
            <div class="w-full max-w-[400px] mx-auto">

                <p class="text-[11px] font-bold uppercase tracking-wider text-[#2563eb] mb-1.5">
                    MULAI BERSAMA STUDITMAN
                </p>
                <h2 class="font-display text-3xl sm:text-[32px] font-extrabold text-slate-900 tracking-tight">
                    Daftar Akun
                </h2>
                <p class="text-sm text-slate-500 mt-1.5 mb-7">
                    Buat akun anda sekarang
                </p>

                <?php if ($pesan_error !== ''): ?>
                    <div class="mb-5 px-4 py-3 rounded-xl text-xs sm:text-sm bg-rose-50 text-rose-800 border border-rose-200 flex items-start gap-2.5" role="alert">
                        <i class="fa-solid fa-circle-exclamation text-rose-600 mt-0.5 shrink-0"></i>
                        <span><?= htmlspecialchars($pesan_error, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($pesan_info !== ''): ?>
                    <div class="mb-5 px-4 py-3 rounded-xl text-xs sm:text-sm bg-blue-50 text-blue-800 border border-blue-200 flex items-start gap-2.5" role="status">
                        <i class="fa-solid fa-circle-info text-blue-600 mt-0.5 shrink-0"></i>
                        <span><?= htmlspecialchars($pesan_info, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                <?php endif; ?>

                <!-- Pilihan OAuth -->
                <div class="space-y-3">
                    <a
                        href="<?= htmlspecialchars($url_google_oauth, ENT_QUOTES, 'UTF-8'); ?>"
                        class="w-full h-12 px-4 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 active:scale-[0.99] text-slate-800 text-sm font-semibold flex items-center justify-center gap-3 transition">
                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill="#4285F4" d="M23.745 12.27c0-.79-.07-1.54-.19-2.27h-11.3v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z" />
                            <path fill="#34A853" d="M12.255 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96h-3.98v3.09C3.515 21.3 7.565 24 12.255 24z" />
                            <path fill="#FBBC05" d="M5.525 14.29c-.25-.72-.38-1.49-.38-2.29s.14-1.57.38-2.29V6.62h-3.98a11.86 11.86 0 0 0 0 10.76l3.98-3.09z" />
                            <path fill="#EA4335" d="M12.255 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C18.205 1.19 15.495 0 12.255 0c-4.69 0-8.74 2.7-10.71 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z" />
                        </svg>
                        <span>Lanjutkan dengan Google</span>
                    </a>

                    <a
                        href="<?= htmlspecialchars($url_apple_oauth, ENT_QUOTES, 'UTF-8'); ?>"
                        class="w-full h-12 px-4 rounded-xl bg-[#18181b] hover:bg-black active:scale-[0.99] text-white text-sm font-semibold flex items-center justify-center gap-3 transition">
                        <i class="fa-brands fa-apple text-lg leading-none"></i>
                        <span>Lanjutkan dengan Apple</span>
                    </a>
                </div>

                <!-- Pemisah "atau" -->
                <div class="relative my-6 flex items-center justify-center">
                    <div class="w-full border-t border-slate-200"></div>
                    <span class="px-3.5 bg-white text-xs text-slate-400">atau</span>
                    <div class="w-full border-t border-slate-200"></div>
                </div>

                <!-- Tombol Awal "Masukan alamat email" -->
                <button
                    type="button"
                    id="btnToggleFormEmail"
                    aria-expanded="<?= $buka_form_email ? 'true' : 'false'; ?>"
                    aria-controls="panelFormEmail"
                    class="w-full h-12 px-4 rounded-xl border border-[#18459e] bg-white hover:bg-blue-50/60 active:scale-[0.99] text-[#18459e] text-sm font-semibold flex items-center justify-center transition cursor-pointer <?= $buka_form_email ? 'hidden' : ''; ?>">
                    Masukan alamat email
                </button>

                <!-- Alur Bertahap: 1. Email Valid -> 2. Nama Lengkap, Kata Sandi + Kriteria, Konfirmasi Kata Sandi -> Tombol Daftar -->
                <div id="panelFormEmail" class="<?= $buka_form_email ? '' : 'hidden'; ?>">
                    <form action="daftar.php" method="POST" id="formDaftarBertahap" class="space-y-4" novalidate>
                        <input type="hidden" name="aksi" value="daftar_email">

                        <!-- Langkah 1: Input Alamat Email -->
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label for="email" class="block text-xs font-semibold text-slate-700">
                                    Alamat email
                                </label>
                                <span id="statusEmailBadge" class="hidden text-[11px] font-semibold text-emerald-600 inline-flex items-center gap-1">
                                    <i class="fa-solid fa-circle-check"></i>
                                    <span>Email valid</span>
                                </span>
                            </div>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                required
                                autocomplete="email"
                                value="<?= htmlspecialchars($nilai_email, ENT_QUOTES, 'UTF-8'); ?>"
                                placeholder="nama@email.com"
                                class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-[#18459e] focus:ring-4 focus:ring-[#18459e]/10 transition">
                            <p id="hintEmail" class="text-[11px] text-slate-400 mt-1.5">
                                Masukkan alamat email yang valid untuk melanjutkan.
                            </p>
                        </div>

                        <!-- Langkah 2: Muncul setelah email valid (Nama Lengkap, Kata Sandi + Kriteria, Konfirmasi Kata Sandi) -->
                        <div id="blokDetailAkun" class="hidden space-y-4 pt-1">
                            <div>
                                <label for="nama_lengkap" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Nama lengkap
                                </label>
                                <input
                                    type="text"
                                    id="nama_lengkap"
                                    name="nama_lengkap"
                                    required
                                    autocomplete="name"
                                    value="<?= htmlspecialchars($nilai_nama_lengkap, ENT_QUOTES, 'UTF-8'); ?>"
                                    placeholder="Masukkan nama lengkap Anda"
                                    class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-[#18459e] focus:ring-4 focus:ring-[#18459e]/10 transition">
                            </div>

                            <div class="space-y-2.5">
                                <label for="kata_sandi" class="block text-xs font-semibold text-slate-700">
                                    Kata sandi
                                </label>
                                <div class="relative">
                                    <input
                                        type="password"
                                        id="kata_sandi"
                                        name="kata_sandi"
                                        required
                                        autocomplete="new-password"
                                        placeholder="Buat kata sandi"
                                        class="w-full pl-4 pr-10 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-[#18459e] focus:ring-4 focus:ring-[#18459e]/10 transition">
                                    <button
                                        type="button"
                                        data-toggle-password="kata_sandi"
                                        aria-label="Tampilkan atau sembunyikan kata sandi"
                                        class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer">
                                        <i class="fa-regular fa-eye text-sm"></i>
                                    </button>
                                </div>

                                <!-- Kriteria Kata Sandi dengan Ceklist Real-time -->
                                <div class="rounded-xl border border-slate-200/90 bg-slate-50/80 p-3 space-y-1.5 text-xs">
                                    <p class="text-[11px] font-semibold text-slate-600 mb-1">Kriteria kata sandi:</p>
                                    <div id="kriteriaPanjang" class="flex items-center gap-2 text-slate-500 transition-colors">
                                        <i id="ikonPanjang" class="fa-regular fa-circle text-slate-300 w-3.5 text-center"></i>
                                        <span>Minimal 8 karakter</span>
                                    </div>
                                    <div id="kriteriaKapital" class="flex items-center gap-2 text-slate-500 transition-colors">
                                        <i id="ikonKapital" class="fa-regular fa-circle text-slate-300 w-3.5 text-center"></i>
                                        <span>Minimal 1 huruf kapital (A-Z)</span>
                                    </div>
                                    <div id="kriteriaAngka" class="flex items-center gap-2 text-slate-500 transition-colors">
                                        <i id="ikonAngka" class="fa-regular fa-circle text-slate-300 w-3.5 text-center"></i>
                                        <span>Minimal 1 angka (0-9)</span>
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <label for="konfirmasi_sandi" class="block text-xs font-semibold text-slate-700">
                                    Konfirmasi kata sandi
                                </label>
                                <div class="relative">
                                    <input
                                        type="password"
                                        id="konfirmasi_sandi"
                                        name="konfirmasi_sandi"
                                        required
                                        autocomplete="new-password"
                                        placeholder="Ulangi kata sandi"
                                        class="w-full pl-4 pr-10 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-[#18459e] focus:ring-4 focus:ring-[#18459e]/10 transition">
                                    <button
                                        type="button"
                                        data-toggle-password="konfirmasi_sandi"
                                        aria-label="Tampilkan atau sembunyikan konfirmasi kata sandi"
                                        class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer">
                                        <i class="fa-regular fa-eye text-sm"></i>
                                    </button>
                                </div>
                                <p id="statusKonfirmasi" class="hidden text-[11px] font-medium pt-0.5"></p>
                            </div>

                            <div class="pt-1">
                                <button
                                    type="submit"
                                    id="btnDaftarSekarang"
                                    class="w-full h-12 px-4 rounded-xl bg-[#18459e] hover:bg-[#143985] active:scale-[0.99] text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                                    Daftar akun sekarang
                                </button>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Tautan ke Halaman Masuk -->
                <p class="mt-6 text-center text-xs sm:text-sm text-slate-500">
                    Sudah punya akun?
                    <a href="login.php" class="font-semibold text-[#18459e] hover:underline">
                        Masuk
                    </a>
                </p>

            </div>
        </div>

    </div>

    <script>
        const btnToggleFormEmail = document.getElementById('btnToggleFormEmail');
        const panelFormEmail = document.getElementById('panelFormEmail');
        const inputEmail = document.getElementById('email');
        const statusEmailBadge = document.getElementById('statusEmailBadge');
        const hintEmail = document.getElementById('hintEmail');

        const blokDetailAkun = document.getElementById('blokDetailAkun');
        const inputNamaLengkap = document.getElementById('nama_lengkap');
        const inputKataSandi = document.getElementById('kata_sandi');

        const kriteriaPanjang = document.getElementById('kriteriaPanjang');
        const kriteriaKapital = document.getElementById('kriteriaKapital');
        const kriteriaAngka = document.getElementById('kriteriaAngka');
        const ikonPanjang = document.getElementById('ikonPanjang');
        const ikonKapital = document.getElementById('ikonKapital');
        const ikonAngka = document.getElementById('ikonAngka');

        const inputKonfirmasiSandi = document.getElementById('konfirmasi_sandi');
        const statusKonfirmasi = document.getElementById('statusKonfirmasi');

        const regexEmailValid = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

        function setKriteriaState(rowEl, iconEl, terpenuhi) {
            if (!rowEl || !iconEl) return;
            if (terpenuhi) {
                rowEl.classList.remove('text-slate-500');
                rowEl.classList.add('text-emerald-700', 'font-medium');
                iconEl.className = 'fa-solid fa-circle-check text-emerald-600 w-3.5 text-center';
            } else {
                rowEl.classList.remove('text-emerald-700', 'font-medium');
                rowEl.classList.add('text-slate-500');
                iconEl.className = 'fa-regular fa-circle text-slate-300 w-3.5 text-center';
            }
        }

        function evaluasiTahapanDaftar() {
            const emailVal = (inputEmail?.value || '').trim();
            const emailValid = regexEmailValid.test(emailVal);

            statusEmailBadge?.classList.toggle('hidden', !emailValid);
            if (hintEmail) {
                hintEmail.classList.toggle('hidden', emailValid);
            }

            if (!emailValid) {
                blokDetailAkun?.classList.add('hidden');
                if (statusKonfirmasi) {
                    statusKonfirmasi.classList.add('hidden');
                }
                return;
            }

            blokDetailAkun?.classList.remove('hidden');

            const sandiVal = inputKataSandi?.value || '';
            const panjangOk = sandiVal.length >= 8;
            const kapitalOk = /[A-Z]/.test(sandiVal);
            const angkaOk = /[0-9]/.test(sandiVal);

            setKriteriaState(kriteriaPanjang, ikonPanjang, panjangOk);
            setKriteriaState(kriteriaKapital, ikonKapital, kapitalOk);
            setKriteriaState(kriteriaAngka, ikonAngka, angkaOk);

            const konfirmasiVal = inputKonfirmasiSandi?.value || '';
            if (konfirmasiVal === '') {
                statusKonfirmasi?.classList.add('hidden');
                return;
            }

            const cocok = konfirmasiVal === sandiVal;
            if (statusKonfirmasi) {
                statusKonfirmasi.classList.remove('hidden');
                if (cocok) {
                    statusKonfirmasi.textContent = 'Konfirmasi kata sandi sesuai.';
                    statusKonfirmasi.className = 'text-[11px] font-medium pt-0.5 text-emerald-600';
                } else {
                    statusKonfirmasi.textContent = 'Konfirmasi kata sandi belum sama.';
                    statusKonfirmasi.className = 'text-[11px] font-medium pt-0.5 text-rose-600';
                }
            }
        }

        btnToggleFormEmail?.addEventListener('click', () => {
            btnToggleFormEmail.classList.add('hidden');
            btnToggleFormEmail.setAttribute('aria-expanded', 'true');
            panelFormEmail?.classList.remove('hidden');
            evaluasiTahapanDaftar();
            inputEmail?.focus();
        });

        inputEmail?.addEventListener('input', evaluasiTahapanDaftar);
        inputKataSandi?.addEventListener('input', evaluasiTahapanDaftar);
        inputKonfirmasiSandi?.addEventListener('input', evaluasiTahapanDaftar);

        document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const targetId = btn.getAttribute('data-toggle-password');
                const input = targetId ? document.getElementById(targetId) : null;
                const icon = btn.querySelector('i');
                if (!input || !icon) return;

                const isPassword = input.type === 'password';
                input.type = isPassword ? 'text' : 'password';
                icon.classList.toggle('fa-eye', !isPassword);
                icon.classList.toggle('fa-eye-slash', isPassword);
            });
        });

        if (!panelFormEmail?.classList.contains('hidden')) {
            evaluasiTahapanDaftar();
        }
    </script>
</body>

</html>