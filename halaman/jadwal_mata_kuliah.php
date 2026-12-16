<?php
date_default_timezone_set('Asia/Makassar');
session_start();

if (!isset($_SESSION['id_pengguna'])) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => 'Sesi berakhir.']);
        exit;
    }
    header("Location: ../autentikasi/login.php");
    exit;
}

require_once __DIR__ . '/../konfigurasi/koneksi.php';
require_once __DIR__ . '/notifikasi_bersama.php';
/** @var mysqli $koneksi */

$id_pengguna        = (int) $_SESSION['id_pengguna'];
if (empty($_SESSION['csrf_jadwal_token'])) {
    $_SESSION['csrf_jadwal_token'] = bin2hex(random_bytes(32));
}
$csrf_token         = $_SESSION['csrf_jadwal_token'];
$session_status_key = 'studitman_status_mk_' . $id_pengguna;
$status_valid       = ['terjadwal', 'mulai', 'selesai'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $raw_body = file_get_contents('php://input');
    $payload  = json_decode((string) $raw_body, true);
    if (!is_array($payload) || empty($payload)) {
        $payload = $_POST;
    }

    $token_post = (string) ($payload['csrf_token'] ?? '');
    if (!hash_equals($csrf_token, $token_post)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Token keamanan tidak valid. Muat ulang halaman.']);
        exit;
    }

    $aksi_post = trim((string) ($payload['aksi'] ?? ''));
    if ($aksi_post === 'ubah_status_mk') {
        $id_mk_target = (int) ($payload['id_mk'] ?? 0);
        $tgl_target   = trim((string) ($payload['tanggal'] ?? date('Y-m-d')));
        $status_baru  = strtolower(trim((string) ($payload['status'] ?? 'terjadwal')));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_target)) {
            $tgl_target = date('Y-m-d');
        }
        if (!in_array($status_baru, $status_valid, true)) {
            $status_baru = 'terjadwal';
        }

        if ($id_mk_target > 0) {
            if (!isset($_SESSION[$session_status_key]) || !is_array($_SESSION[$session_status_key])) {
                $_SESSION[$session_status_key] = [];
            }
            if (!isset($_SESSION[$session_status_key][$tgl_target]) || !is_array($_SESSION[$session_status_key][$tgl_target])) {
                $_SESSION[$session_status_key][$tgl_target] = [];
            }
            $_SESSION[$session_status_key][$tgl_target][$id_mk_target] = $status_baru;

            echo json_encode([
                'ok'      => true,
                'id_mk'   => $id_mk_target,
                'tanggal' => $tgl_target,
                'status'  => $status_baru,
            ]);
            exit;
        }
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Permintaan tidak valid.']);
    exit;
}

$nama_hari_id = [
    1 => 'Senin',
    2 => 'Selasa',
    3 => 'Rabu',
    4 => 'Kamis',
    5 => 'Jumat',
    6 => 'Sabtu',
    7 => 'Minggu',
];

$nama_bulan_id = [
    1  => 'Januari',
    2  => 'Februari',
    3  => 'Maret',
    4  => 'April',
    5  => 'Mei',
    6  => 'Juni',
    7  => 'Juli',
    8  => 'Agustus',
    9  => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember',
];

$tanggal_hari_ini = date('Y-m-d');
$tanggal_terpilih = trim((string) ($_GET['tanggal'] ?? $tanggal_hari_ini));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_terpilih)) {
    $tanggal_terpilih = $tanggal_hari_ini;
}

$ts_terpilih = strtotime($tanggal_terpilih . ' 12:00:00');
if ($ts_terpilih === false) {
    $tanggal_terpilih = $tanggal_hari_ini;
    $ts_terpilih      = strtotime($tanggal_hari_ini . ' 12:00:00');
}

$hari_terpilih_key      = $nama_hari_id[(int) date('N', $ts_terpilih)] ?? 'Senin';
$tanggal_terpilih_label = $hari_terpilih_key . ', ' . (int) date('j', $ts_terpilih) . ' ' .
    ($nama_bulan_id[(int) date('n', $ts_terpilih)] ?? '') . ' ' . date('Y', $ts_terpilih);

$ts_hari_ini            = strtotime($tanggal_hari_ini . ' 12:00:00');
$hari_ini_key           = $nama_hari_id[(int) date('N', $ts_hari_ini)] ?? 'Senin';
$tanggal_hari_ini_label = $hari_ini_key . ', ' . (int) date('j', $ts_hari_ini) . ' ' .
    ($nama_bulan_id[(int) date('n', $ts_hari_ini)] ?? '') . ' ' . date('Y', $ts_hari_ini);

$is_hari_ini = ($tanggal_terpilih === $tanggal_hari_ini);

$status_tersimpan_tgl = $_SESSION[$session_status_key][$tanggal_terpilih] ?? [];
if (!is_array($status_tersimpan_tgl)) {
    $status_tersimpan_tgl = [];
}

$meta_status_mk = [
    'terjadwal' => [
        'label'     => 'Terjadwal',
        'icon'      => 'fa-calendar-check',
        'btn_class' => 'bg-emerald-50 hover:bg-emerald-100 text-emerald-600 border-emerald-200/80',
        'badge_cls' => 'bg-emerald-50 text-emerald-700 border-emerald-200/70',
    ],
    'mulai' => [
        'label'     => 'Mulai',
        'icon'      => 'fa-play',
        'btn_class' => 'bg-blue-50 hover:bg-blue-100 text-blue-600 border-blue-200/80',
        'badge_cls' => 'bg-blue-50 text-blue-700 border-blue-200/70',
    ],
    'selesai' => [
        'label'     => 'Selesai',
        'icon'      => 'fa-flag-checkered',
        'btn_class' => 'bg-rose-50 hover:bg-rose-100 text-rose-600 border-rose-200/80',
        'badge_cls' => 'bg-rose-50 text-rose-700 border-rose-200/70',
    ],
];

function normalisasi_posisi_foto_jd(?string $pos_str): string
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

function normalisasi_zoom_foto_jd(float|int|string $zoom_val): float
{
    $z = (float) $zoom_val;
    if ($z < 1.0 || $z > 3.0) {
        return 1.0;
    }
    return round($z, 2);
}

function normalisasi_wa_link_jd(?string $no_hp): ?string
{
    $digits = preg_replace('/\D+/', '', (string) $no_hp);
    if ($digits === null || $digits === '') {
        return null;
    }
    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    }
    return 'https://wa.me/' . $digits;
}

function ekstrak_daftar_dosen_mk(?string $nama_raw, ?string $nip_raw, ?string $telp_raw): array
{
    $nama_bersih = trim((string) $nama_raw);
    $nip_bersih  = trim((string) $nip_raw);
    $telp_bersih = trim((string) $telp_raw);

    if ($nama_bersih === '' && $nip_bersih === '' && $telp_bersih === '') {
        return [];
    }

    $parts_nama = preg_split('/\s*(?:\r?\n|\||;|\/)\s*/', $nama_bersih) ?: [];
    $parts_nama = array_values(array_filter($parts_nama, static fn($v) => $v !== ''));
    if (empty($parts_nama) && ($nip_bersih !== '' || $telp_bersih !== '')) {
        $parts_nama = ['Dosen Pengampu'];
    }

    $parts_nip  = preg_split('/\s*(?:\r?\n|\||;)\s*/', $nip_bersih) ?: [];
    $parts_telp = preg_split('/\s*(?:\r?\n|\||;)\s*/', $telp_bersih) ?: [];

    $hasil = [];
    foreach ($parts_nama as $idx => $nm) {
        $nip_item  = trim((string) ($parts_nip[$idx] ?? ($idx === 0 ? $nip_bersih : '')));
        $telp_item = trim((string) ($parts_telp[$idx] ?? ($idx === 0 ? $telp_bersih : '')));
        $hasil[] = [
            'nama'    => $nm,
            'nip'     => $nip_item,
            'telepon' => $telp_item,
            'wa_link' => normalisasi_wa_link_jd($telp_item),
        ];
    }

    return $hasil;
}

// Ambil data pengguna untuk topbar
$nama_lengkap     = $_SESSION['nama_lengkap'] ?? 'BERLIN SEPTENUS ZALUKHU';
$nama_panggilan   = $_SESSION['nama_panggilan'] ?? 'Berlin';
$email_pengguna   = $_SESSION['email'] ?? '';
$info_kontak      = $email_pengguna !== '' ? $email_pengguna : 'Akun Mahasiswa Aktif';
$gambar_profil_db = 'default.png';

$stmt_user = mysqli_prepare(
    $koneksi,
    "SELECT nama_lengkap, nama_panggilan, email, gambar_profil FROM pengguna WHERE id_pengguna = ? LIMIT 1"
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
        $gambar_profil_db = trim((string) ($row_user['gambar_profil'] ?? 'default.png'));
    }
}

$posisi_foto = normalisasi_posisi_foto_jd((string) ($_SESSION['foto_profil_pos_' . $id_pengguna] ?? '50% 50%'));
$zoom_foto   = normalisasi_zoom_foto_jd($_SESSION['foto_profil_zoom_' . $id_pengguna] ?? 1.0);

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

// Hitung badge notifikasi belum dibaca untuk topbar
$session_notif_key  = 'studitman_notif_state_' . $id_pengguna;
$dibaca_session     = $_SESSION[$session_notif_key]['dibaca'] ?? [];
$dihapus_session    = $_SESSION[$session_notif_key]['dihapus'] ?? [];
$kandidat_notif_ids = ['sistem_selamat_datang'];

$stmt_nt = mysqli_prepare(
    $koneksi,
    "SELECT id_tugas FROM tugas WHERE id_pengguna = ? AND status_pengerjaan <> 'selesai' LIMIT 20"
);
if ($stmt_nt) {
    mysqli_stmt_bind_param($stmt_nt, 'i', $id_pengguna);
    mysqli_stmt_execute($stmt_nt);
    $res_nt = mysqli_stmt_get_result($stmt_nt);
    while ($row_nt = mysqli_fetch_assoc($res_nt)) {
        $kandidat_notif_ids[] = 'tugas_' . (int) $row_nt['id_tugas'];
    }
    mysqli_stmt_close($stmt_nt);
}

$stmt_nj = mysqli_prepare(
    $koneksi,
    "SELECT id_data_mata_kuliah FROM data_mata_kuliah WHERE id_pengguna = ? AND hari = ?"
);
if ($stmt_nj) {
    mysqli_stmt_bind_param($stmt_nj, 'is', $id_pengguna, $hari_ini_key);
    mysqli_stmt_execute($stmt_nj);
    $res_nj = mysqli_stmt_get_result($stmt_nj);
    while ($row_nj = mysqli_fetch_assoc($res_nj)) {
        $kandidat_notif_ids[] = 'jadwal_' . (int) $row_nj['id_data_mata_kuliah'] . '_' . date('Ymd');
    }
    mysqli_stmt_close($stmt_nj);
}

$stmt_nr = mysqli_prepare(
    $koneksi,
    "SELECT id_transaksi FROM transaksi WHERE id_pengguna = ? ORDER BY tanggal_transaksi DESC, id_transaksi DESC LIMIT 8"
);
if ($stmt_nr) {
    mysqli_stmt_bind_param($stmt_nr, 'i', $id_pengguna);
    mysqli_stmt_execute($stmt_nr);
    $res_nr = mysqli_stmt_get_result($stmt_nr);
    while ($row_nr = mysqli_fetch_assoc($res_nr)) {
        $kandidat_notif_ids[] = 'trx_' . (int) $row_nr['id_transaksi'];
    }
    mysqli_stmt_close($stmt_nr);
}

$stmt_nc = mysqli_prepare(
    $koneksi,
    "SELECT id_catatan FROM catatan WHERE id_pengguna = ?"
);
if ($stmt_nc) {
    mysqli_stmt_bind_param($stmt_nc, 'i', $id_pengguna);
    mysqli_stmt_execute($stmt_nc);
    $res_nc = mysqli_stmt_get_result($stmt_nc);
    while ($row_nc = mysqli_fetch_assoc($res_nc)) {
        $kandidat_notif_ids[] = 'catatan_' . (int) $row_nc['id_catatan'];
    }
    mysqli_stmt_close($stmt_nc);
}

$jumlah_notif_belum_dibaca = 0;
foreach (array_unique($kandidat_notif_ids) as $nid) {
    if (!in_array($nid, $dihapus_session, true) && !in_array($nid, $dibaca_session, true)) {
        $jumlah_notif_belum_dibaca++;
    }
}
$jumlah_notif_belum_dibaca = hitung_notifikasi_belum_dibaca($koneksi, $id_pengguna);

// Ambil mata kuliah sesuai hari dari tanggal terpilih langsung dari tabel `data_mata_kuliah`
$jadwal_terfilter = [];
$stmt_jd = mysqli_prepare(
    $koneksi,
    "SELECT id_data_mata_kuliah, id_pengguna, hari, kode_mata_kuliah, nama_mata_kuliah,
            nama_dosen, nip, nomor_telepon_dosen, sks, jam_mulai, jam_selesai,
            tautan_grup_wa, tautan_lms, tautan_grup_kelompok
     FROM data_mata_kuliah
     WHERE id_pengguna = ? AND hari = ?
     ORDER BY jam_mulai ASC, id_data_mata_kuliah ASC"
);
if ($stmt_jd) {
    mysqli_stmt_bind_param($stmt_jd, 'is', $id_pengguna, $hari_terpilih_key);
    mysqli_stmt_execute($stmt_jd);
    $res_jd = mysqli_stmt_get_result($stmt_jd);
    while ($row_mk = mysqli_fetch_assoc($res_jd)) {
        $id_item = (int) ($row_mk['id_data_mata_kuliah'] ?? 0);
        $dosen_list = ekstrak_daftar_dosen_mk(
            $row_mk['nama_dosen'] ?? '',
            $row_mk['nip'] ?? '',
            $row_mk['nomor_telepon_dosen'] ?? ''
        );

        $st_item = strtolower((string) ($status_tersimpan_tgl[$id_item] ?? 'terjadwal'));
        if (!in_array($st_item, $status_valid, true)) {
            $st_item = 'terjadwal';
        }

        $row_mk['daftar_dosen']      = $dosen_list;
        $row_mk['status_konfirmasi'] = $st_item;
        $jadwal_terfilter[]          = $row_mk;
    }
    mysqli_stmt_close($stmt_jd);
}

$offset_minggu_raw = $_GET['minggu'] ?? '0';
$offset_minggu = is_numeric($offset_minggu_raw) ? max(-26, min(26, (int) $offset_minggu_raw)) : 0;
$zona_waktu_app = new DateTimeZone('Asia/Makassar');
$awal_minggu = new DateTimeImmutable('monday this week', $zona_waktu_app);
if ($offset_minggu !== 0) {
    $awal_minggu = $awal_minggu->modify(($offset_minggu > 0 ? '+' : '') . $offset_minggu . ' weeks');
}
$akhir_minggu = $awal_minggu->modify('+7 days');
$tanggal_awal_minggu = $awal_minggu->format('Y-m-d');
$tanggal_akhir_minggu = $akhir_minggu->format('Y-m-d');
$kalender_mingguan = [];
for ($indeks_hari = 0; $indeks_hari < 7; $indeks_hari++) {
    $tanggal_kalender = $awal_minggu->modify('+' . $indeks_hari . ' days');
    $kalender_mingguan[$tanggal_kalender->format('Y-m-d')] = [
        'tanggal' => $tanggal_kalender,
        'hari' => $nama_hari_id[(int) $tanggal_kalender->format('N')],
        'acara' => [],
    ];
}

$stmt_kalender_kuliah = mysqli_prepare(
    $koneksi,
    "SELECT id_data_mata_kuliah, hari, kode_mata_kuliah, nama_mata_kuliah, jam_mulai, jam_selesai
     FROM data_mata_kuliah WHERE id_pengguna = ? ORDER BY jam_mulai ASC"
);
if ($stmt_kalender_kuliah) {
    mysqli_stmt_bind_param($stmt_kalender_kuliah, 'i', $id_pengguna);
    if (mysqli_stmt_execute($stmt_kalender_kuliah)) {
        $hasil_kalender_kuliah = mysqli_stmt_get_result($stmt_kalender_kuliah);
        if ($hasil_kalender_kuliah instanceof mysqli_result) {
            while ($kelas_kalender = mysqli_fetch_assoc($hasil_kalender_kuliah)) {
                foreach ($kalender_mingguan as $tanggal_key => &$hari_kalender) {
                    if ($hari_kalender['hari'] !== (string) $kelas_kalender['hari']) {
                        continue;
                    }
                    $hari_kalender['acara'][] = [
                        'jenis' => 'kuliah',
                        'judul' => (string) $kelas_kalender['nama_mata_kuliah'],
                        'detail' => substr((string) $kelas_kalender['jam_mulai'], 0, 5) . '–' . substr((string) $kelas_kalender['jam_selesai'], 0, 5) . ' WITA',
                        'waktu' => strtotime($tanggal_key . ' ' . (string) $kelas_kalender['jam_mulai']) ?: 0,
                    ];
                }
                unset($hari_kalender);
            }
            mysqli_free_result($hasil_kalender_kuliah);
        }
    } else {
        error_log('Gagal mengambil jadwal mingguan: ' . mysqli_stmt_error($stmt_kalender_kuliah));
    }
    mysqli_stmt_close($stmt_kalender_kuliah);
} else {
    error_log('Gagal menyiapkan jadwal mingguan: ' . mysqli_error($koneksi));
}

$stmt_kalender_tugas = mysqli_prepare(
    $koneksi,
    "SELECT id_tugas, nama_mata_kuliah, deskripsi_tugas, tenggat_waktu
     FROM tugas
     WHERE id_pengguna = ? AND status_pengerjaan <> 'selesai'
       AND tenggat_waktu >= ? AND tenggat_waktu < ?
     ORDER BY tenggat_waktu ASC"
);
if ($stmt_kalender_tugas) {
    mysqli_stmt_bind_param($stmt_kalender_tugas, 'iss', $id_pengguna, $tanggal_awal_minggu, $tanggal_akhir_minggu);
    if (mysqli_stmt_execute($stmt_kalender_tugas)) {
        $hasil_kalender_tugas = mysqli_stmt_get_result($stmt_kalender_tugas);
        if ($hasil_kalender_tugas instanceof mysqli_result) {
            while ($tugas_kalender = mysqli_fetch_assoc($hasil_kalender_tugas)) {
                $deadline = strtotime((string) $tugas_kalender['tenggat_waktu']);
                $tanggal_deadline = date('Y-m-d', $deadline ?: 0);
                if (!isset($kalender_mingguan[$tanggal_deadline])) {
                    continue;
                }
                $kalender_mingguan[$tanggal_deadline]['acara'][] = [
                    'jenis' => 'tugas',
                    'judul' => trim((string) ($tugas_kalender['deskripsi_tugas'] ?? 'Tugas perkuliahan')),
                    'detail' => (string) ($tugas_kalender['nama_mata_kuliah'] ?? 'Tugas') . ' · Tenggat ' . date('H:i', $deadline ?: 0),
                    'waktu' => $deadline ?: 0,
                ];
            }
            mysqli_free_result($hasil_kalender_tugas);
        }
    } else {
        error_log('Gagal mengambil tenggat tugas untuk kalender: ' . mysqli_stmt_error($stmt_kalender_tugas));
    }
    mysqli_stmt_close($stmt_kalender_tugas);
} else {
    error_log('Gagal menyiapkan tenggat tugas untuk kalender: ' . mysqli_error($koneksi));
}

foreach ($kalender_mingguan as &$hari_kalender) {
    usort($hari_kalender['acara'], static fn(array $a, array $b): int => $a['waktu'] <=> $b['waktu']);
}
unset($hari_kalender);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mata Kuliah Hari Ini - Studitman</title>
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
                    <a href="dasbor.php" class="inline-flex items-center gap-3 min-w-0">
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
                                <a href="dasbor.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
                                    <i class="fa-solid fa-house w-4 text-center text-slate-400"></i>
                                    <span>Beranda</span>
                                </a>
                            </li>
                            <li>
                                <button type="button" onclick="toggleSubmenu('submenuTransaksi', 'chevronTransaksi')" class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition cursor-pointer">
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
                                <button type="button" onclick="toggleSubmenu('submenuPerkuliahan', 'chevronPerkuliahan')" class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl bg-brand-50/60 text-slate-800 font-semibold transition cursor-pointer">
                                    <span class="flex items-center gap-3">
                                        <i class="fa-solid fa-user-graduate w-4 text-center text-brand-600"></i>
                                        <span>Perkuliahan</span>
                                    </span>
                                    <i id="chevronPerkuliahan" class="fa-solid fa-chevron-down text-xs text-slate-500 rotate-180 transition-transform"></i>
                                </button>
                                <ul id="submenuPerkuliahan" class="mt-1 ml-7 space-y-1">
                                    <li>
                                        <a href="jadwal_mata_kuliah.php" class="block px-3 py-1.5 rounded-lg bg-brand-50 text-brand-700 font-semibold">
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
            <header class="h-16 bg-white border-b border-slate-200/70 px-4 sm:px-8 flex items-center justify-between gap-2 sticky top-0 z-20">
                <div class="flex items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
                    <button id="openSidebarBtn" class="lg:hidden w-9 h-9 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 flex items-center justify-center shrink-0" aria-label="Buka menu">
                        <i class="fa-solid fa-bars"></i>
                    </button>
                    <nav aria-label="Breadcrumb" class="flex items-center gap-1.5 sm:gap-2 text-xs sm:text-sm min-w-0">
                        <span class="text-slate-400 font-medium shrink-0">Perkuliahan</span>
                        <span class="text-slate-300 shrink-0">/</span>
                        <span class="font-semibold text-slate-700 truncate">Mata Kuliah Hari Ini</span>
                    </nav>
                </div>

                <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                    <a href="notifikasi.php" aria-label="Notifikasi" class="relative w-9 h-9 rounded-full hover:bg-slate-100 text-slate-500 flex items-center justify-center transition">
                        <i class="fa-solid fa-bell text-sm"></i>
                        <?php if ($jumlah_notif_belum_dibaca > 0): ?>
                            <span class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-bold flex items-center justify-center">
                                <?= $jumlah_notif_belum_dibaca > 99 ? '99+' : $jumlah_notif_belum_dibaca; ?>
                            </span>
                        <?php endif; ?>
                    </a>
                    <div class="relative flex items-center gap-1">
                        <a
                            href="profil.php"
                            aria-label="Profil pengguna"
                            title="Profil pengguna"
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
                        </a>
                        <button type="button" id="profileMenuBtn" aria-label="Menu akun" aria-haspopup="true" aria-expanded="false" aria-controls="profileDropdown" class="w-7 h-9 rounded-full hover:bg-slate-100 flex items-center justify-center transition cursor-pointer">
                            <i class="fa-solid fa-chevron-down text-xs text-slate-400"></i>
                        </button>
                        <div id="profileDropdown" class="hidden absolute right-0 top-full mt-2 w-52 bg-white rounded-xl shadow-lg border border-slate-100 py-1.5 text-sm z-30">
                            <div class="px-3.5 py-2 border-b border-slate-100">
                                <p class="font-semibold text-slate-800 truncate"><?= htmlspecialchars($nama_panggilan, ENT_QUOTES, 'UTF-8'); ?></p>
                                <p class="text-xs text-slate-400 truncate"><?= htmlspecialchars($info_kontak, ENT_QUOTES, 'UTF-8'); ?></p>
                            </div>
                            <a href="profil.php" class="block px-3.5 py-2 text-slate-600 hover:bg-slate-50">Profil Saya</a>
                            <div aria-disabled="true" class="flex items-center justify-between gap-2 px-3.5 py-2 text-slate-400 cursor-not-allowed select-none pointer-events-none">
                                <span>Pengaturan</span>
                                <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-100 text-slate-500">Segera hadir</span>
                            </div>
                            <a href="../autentikasi/keluar.php" class="block px-3.5 py-2 text-rose-600 hover:bg-rose-50">Keluar</a>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Konten Utama -->
            <main class="flex-1 px-4 sm:px-8 py-6 sm:py-7 max-w-6xl w-full mx-auto space-y-5 sm:space-y-6">
                <div id="notifikasiStatusJadwal" class="hidden px-4 py-3 rounded-xl text-sm border bg-amber-50 text-amber-800 border-amber-200" role="alert" aria-live="assertive"></div>

                <!-- Header Halaman & Tombol Tambah Mata Kuliah -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3.5">
                    <div class="min-w-0">
                        <h1 class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900">
                            Mata Kuliah Hari Ini
                        </h1>
                        <p class="mt-1 text-xs text-slate-500">
                            Status yang dipilih berlaku untuk tanggal ini saja. Jadwal mingguan tidak berubah.
                        </p>
                    </div>

                    <a
                        href="mata_kuliah.php?aksi=tambah"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold shadow-sm transition shrink-0">
                        <i class="fa-solid fa-plus text-xs"></i>
                        <span>Tambah mata kuliah</span>
                    </a>
                </div>

                <!-- Baris Pencarian & Filter Tanggal -->
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div class="relative flex-1">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </span>
                        <input
                            type="search"
                            id="cariMataKuliah"
                            placeholder="Cari mata kuliah"
                            aria-label="Cari mata kuliah"
                            class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                    </div>

                    <form id="formFilterTanggal" method="GET" action="jadwal_mata_kuliah.php" class="flex flex-wrap sm:flex-nowrap items-center gap-2.5">
                        <div class="relative flex-1 sm:flex-initial">
                            <input
                                type="date"
                                lang="id"
                                id="filterTanggal"
                                name="tanggal"
                                value="<?= htmlspecialchars($tanggal_terpilih, ENT_QUOTES, 'UTF-8'); ?>"
                                aria-label="Filter tanggal"
                                class="w-full sm:w-auto px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm font-medium text-slate-700 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                        </div>

                        <a
                            href="jadwal_mata_kuliah.php"
                            class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 text-sm font-semibold transition shrink-0 <?= $is_hari_ini
                                                                                                                                                                                ? 'bg-brand-50 text-brand-700 border-brand-200'
                                                                                                                                                                                : 'bg-white hover:bg-slate-50 text-slate-700'; ?>">
                            <i class="fa-regular fa-calendar text-xs text-slate-500"></i>
                            <span>Hari ini</span>
                        </a>
                    </form>
                </div>

                <section class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-2xs" aria-labelledby="heading-kalender-mingguan">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 id="heading-kalender-mingguan" class="font-display text-lg font-bold text-slate-900">Kalender mingguan</h2>
                            <p class="text-xs text-slate-500"><?= htmlspecialchars(format_tanggal_id_bersama($tanggal_awal_minggu, false), ENT_QUOTES, 'UTF-8'); ?> – <?= htmlspecialchars(format_tanggal_id_bersama($akhir_minggu->modify('-1 day')->format('Y-m-d'), false), ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="jadwal_mata_kuliah.php?minggu=<?= $offset_minggu - 1; ?>" aria-label="Minggu sebelumnya" class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
                            <a href="jadwal_mata_kuliah.php" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Minggu ini</a>
                            <a href="jadwal_mata_kuliah.php?minggu=<?= $offset_minggu + 1; ?>" aria-label="Minggu berikutnya" class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
                        </div>
                    </div>
                    <div class="grid grid-flow-col auto-cols-[minmax(190px,1fr)] gap-3 overflow-x-auto pb-2">
                        <?php foreach ($kalender_mingguan as $tanggal_key => $hari_kalender): ?>
                            <?php $hari_ini_kalender = $tanggal_key === date('Y-m-d'); ?>
                            <article class="min-h-36 rounded-xl border p-3 <?= $hari_ini_kalender ? 'border-brand-300 bg-brand-50/60' : 'border-slate-200 bg-slate-50/50'; ?>">
                                <h3 class="flex items-center justify-between gap-2 text-sm font-bold text-slate-900">
                                    <span><?= htmlspecialchars($hari_kalender['hari'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <time datetime="<?= htmlspecialchars($tanggal_key, ENT_QUOTES, 'UTF-8'); ?>" class="text-xs font-semibold text-slate-500"><?= htmlspecialchars($hari_kalender['tanggal']->format('j'), ENT_QUOTES, 'UTF-8'); ?></time>
                                </h3>
                                <div class="mt-3 space-y-2">
                                    <?php if (empty($hari_kalender['acara'])): ?>
                                        <p class="rounded-lg bg-white/70 px-2.5 py-3 text-xs text-slate-500">Tidak ada jadwal atau tenggat.</p>
                                    <?php else: ?>
                                        <?php foreach ($hari_kalender['acara'] as $acara): ?>
                                            <?php $acara_kuliah = $acara['jenis'] === 'kuliah'; ?>
                                            <div class="rounded-lg border border-slate-200/80 bg-white px-2.5 py-2">
                                                <p class="text-[11px] font-bold <?= $acara_kuliah ? 'text-brand-700' : 'text-amber-700'; ?>">
                                                    <i class="fa-solid <?= $acara_kuliah ? 'fa-book-open' : 'fa-clipboard-check'; ?> mr-1" aria-hidden="true"></i><?= $acara_kuliah ? 'Kuliah' : 'Tugas'; ?> · <?= htmlspecialchars($acara['detail'], ENT_QUOTES, 'UTF-8'); ?>
                                                </p>
                                                <p class="mt-1 text-xs font-semibold text-slate-800 line-clamp-2"><?= htmlspecialchars($acara['judul'], ENT_QUOTES, 'UTF-8'); ?></p>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- Judul Bagian & Jumlah Mata Kuliah -->
                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <div>
                        <h2 class="font-display text-base font-bold text-slate-900">
                            Jadwal perkuliahan <?= htmlspecialchars($tanggal_terpilih_label, ENT_QUOTES, 'UTF-8'); ?>
                        </h2>
                    </div>
                </div>

                <!-- Grid Kartu Jadwal Perkuliahan -->
                <?php if (!empty($jadwal_terfilter)): ?>
                    <div id="gridJadwalMk" class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-5 items-stretch">
                        <?php foreach ($jadwal_terfilter as $mk): ?>
                            <?php
                            $id_mk         = (int) $mk['id_data_mata_kuliah'];
                            $kode_mk       = (string) $mk['kode_mata_kuliah'];
                            $nama_mk       = (string) $mk['nama_mata_kuliah'];
                            $hari_mk       = (string) $mk['hari'];
                            $sks_mk        = (int) $mk['sks'];
                            $jam_mulai_fmt = substr((string) $mk['jam_mulai'], 0, 5);
                            $jam_sels_fmt  = substr((string) $mk['jam_selesai'], 0, 5);
                            $wa_grup_mk    = trim((string) ($mk['tautan_grup_wa'] ?? ''));
                            $lms_mk        = trim((string) ($mk['tautan_lms'] ?? ''));
                            $kelompok_mk   = trim((string) ($mk['tautan_grup_kelompok'] ?? ''));
                            $dosen_list_mk = $mk['daftar_dosen'] ?? [];
                            $status_mk_now = (string) ($mk['status_konfirmasi'] ?? 'terjadwal');
                            $meta_now      = $meta_status_mk[$status_mk_now] ?? $meta_status_mk['terjadwal'];
                            $status_berikutnya = match ($status_mk_now) {
                                'terjadwal' => 'Mulai',
                                'mulai'     => 'Selesai',
                                default     => 'Terjadwal',
                            };

                            $dosen_pertama     = $dosen_list_mk[0] ?? ['nama' => 'Belum ada dosen', 'nip' => '', 'telepon' => ''];
                            $nama_dosen_tampil = (string) ($dosen_pertama['nama'] ?? 'Belum ada dosen');
                            if (count($dosen_list_mk) > 1) {
                                $nama_dosen_tampil .= ' +' . (count($dosen_list_mk) - 1);
                            }

                            $wa_dosen_pertama = null;
                            foreach ($dosen_list_mk as $d_item) {
                                $link_cek = normalisasi_wa_link_jd($d_item['telepon'] ?? '');
                                if ($link_cek !== null) {
                                    $wa_dosen_pertama = $link_cek;
                                    break;
                                }
                            }

                            $teks_cari = mb_strtolower($kode_mk . ' ' . $nama_mk . ' ' . implode(' ', array_column($dosen_list_mk, 'nama')), 'UTF-8');

                            $payload_detail = [
                                'id'          => $id_mk,
                                'kode'        => $kode_mk,
                                'nama'        => $nama_mk,
                                'hari'        => $hari_mk,
                                'tanggal_lbl' => $tanggal_terpilih_label,
                                'jam_masuk'   => $jam_mulai_fmt,
                                'jam_selesai' => $jam_sels_fmt,
                                'sks'         => $sks_mk,
                                'wa'          => $wa_grup_mk,
                                'lms'         => $lms_mk,
                                'kelompok'    => $kelompok_mk,
                                'dosen_list'  => $dosen_list_mk,
                                'status'      => $status_mk_now,
                            ];
                            $json_detail_attr = htmlspecialchars((string) json_encode($payload_detail, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                            ?>
                            <article
                                data-item-jadwal
                                data-id-mk="<?= $id_mk; ?>"
                                data-cari="<?= htmlspecialchars($teks_cari, ENT_QUOTES, 'UTF-8'); ?>"
                                class="rounded-2xl bg-white border border-slate-200/80 hover:border-slate-300 p-5 sm:p-6 shadow-2xs hover:shadow-md transition flex flex-col justify-between gap-4">
                                <div class="space-y-3">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="px-2.5 py-0.5 rounded-md bg-slate-100 text-slate-600 text-xs font-semibold">
                                                <?= htmlspecialchars($kode_mk, ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                            <span class="px-2.5 py-0.5 rounded-md bg-amber-50 text-amber-700 text-xs font-semibold">
                                                <?= $sks_mk; ?> SKS
                                            </span>
                                        </div>

                                        <button
                                            type="button"
                                            data-btn-centang-status
                                            data-id-mk="<?= $id_mk; ?>"
                                            data-status="<?= htmlspecialchars($status_mk_now, ENT_QUOTES, 'UTF-8'); ?>"
                                            title="Status saat ini: <?= htmlspecialchars($meta_now['label'], ENT_QUOTES, 'UTF-8'); ?>. Klik untuk menandai <?= htmlspecialchars($status_berikutnya, ENT_QUOTES, 'UTF-8'); ?>."
                                            aria-label="Status saat ini: <?= htmlspecialchars($meta_now['label'], ENT_QUOTES, 'UTF-8'); ?>. Aksi berikutnya: <?= htmlspecialchars($status_berikutnya, ENT_QUOTES, 'UTF-8'); ?>."
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-[11px] font-semibold shrink-0 transition cursor-pointer <?= $meta_now['btn_class']; ?>">
                                            <i class="fa-solid <?= htmlspecialchars($meta_now['icon'], ENT_QUOTES, 'UTF-8'); ?> text-[10px]" aria-hidden="true"></i>
                                            <span data-label-status><?= htmlspecialchars($meta_now['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        </button>
                                    </div>

                                    <div>
                                        <h3 class="font-display text-lg font-bold text-slate-900 leading-snug">
                                            <?= htmlspecialchars($nama_mk, ENT_QUOTES, 'UTF-8'); ?>
                                        </h3>
                                        <p class="text-xs text-slate-500 mt-1.5 flex items-center gap-2">
                                            <i class="fa-regular fa-user text-slate-400"></i>
                                            <span class="truncate"><?= htmlspecialchars($nama_dosen_tampil, ENT_QUOTES, 'UTF-8'); ?></span>
                                        </p>
                                    </div>

                                    <div class="pt-0.5">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100/90 text-slate-600 text-xs font-medium">
                                            <i class="fa-regular fa-clock text-[11px] text-slate-400"></i>
                                            <span><?= htmlspecialchars($jam_mulai_fmt . ' – ' . $jam_sels_fmt, ENT_QUOTES, 'UTF-8'); ?></span>
                                        </span>
                                    </div>
                                </div>

                                <div class="pt-3 border-t border-slate-100 flex flex-wrap gap-2 text-xs font-semibold">
                                    <?php if ($wa_grup_mk !== ''): ?>
                                        <a
                                            href="<?= htmlspecialchars($wa_grup_mk, ENT_QUOTES, 'UTF-8'); ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            aria-label="Buka Grup WhatsApp mata kuliah <?= htmlspecialchars($nama_mk, ENT_QUOTES, 'UTF-8'); ?>"
                                            class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200/90 hover:bg-slate-50 text-brand-600 transition">
                                            <i class="fa-regular fa-comment text-xs"></i>
                                            <span>Grup WA</span>
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($wa_dosen_pertama !== null): ?>
                                        <a
                                            href="<?= htmlspecialchars($wa_dosen_pertama, ENT_QUOTES, 'UTF-8'); ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            aria-label="Hubungi dosen mata kuliah <?= htmlspecialchars($nama_mk, ENT_QUOTES, 'UTF-8'); ?> melalui WhatsApp"
                                            class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200/90 hover:bg-slate-50 text-brand-600 transition">
                                            <i class="fa-solid fa-phone text-[11px]"></i>
                                            <span>No. HP Dosen</span>
                                        </a>
                                    <?php endif; ?>

                                    <button
                                        type="button"
                                        data-buka-detail
                                        data-detail="<?= $json_detail_attr; ?>"
                                        aria-label="Lihat detail <?= htmlspecialchars($nama_mk, ENT_QUOTES, 'UTF-8'); ?>"
                                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200/90 hover:bg-brand-50 hover:border-brand-200 text-slate-700 hover:text-brand-700 transition cursor-pointer">
                                        <span>Lihat detail</span>
                                        <i class="fa-solid fa-arrow-right text-[11px]"></i>
                                    </button>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <div id="hasilPencarianKosong" class="hidden rounded-2xl bg-white border border-slate-200/80 p-8 text-center space-y-2">
                        <p class="font-display text-sm font-bold text-slate-800">Tidak ada mata kuliah yang cocok</p>
                        <p class="text-xs text-slate-400">Coba kata kunci lain pada kolom pencarian.</p>
                    </div>
                <?php else: ?>
                    <section class="rounded-2xl bg-white border border-slate-200/80 p-8 sm:p-10 text-center space-y-4 shadow-2xs">
                        <div class="w-12 h-12 rounded-2xl bg-brand-50 text-brand-600 flex items-center justify-center mx-auto">
                            <i class="fa-regular fa-calendar-xmark text-lg"></i>
                        </div>
                        <div class="space-y-1">
                            <h3 class="font-display text-base font-bold text-slate-900">
                                Tidak ada mata kuliah pada hari <?= htmlspecialchars($hari_terpilih_key, ENT_QUOTES, 'UTF-8'); ?>
                            </h3>
                            <p class="text-xs sm:text-sm text-slate-400 max-w-md mx-auto">
                                Tanggal <?= htmlspecialchars($tanggal_terpilih_label, ENT_QUOTES, 'UTF-8'); ?> belum memiliki jadwal perkuliahan terdaftar.
                            </p>
                        </div>
                        <div class="flex flex-col sm:flex-row items-center justify-center gap-2.5 pt-1">
                            <?php if (!$is_hari_ini): ?>
                                <a
                                    href="jadwal_mata_kuliah.php"
                                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-sm font-semibold transition">
                                    <span>Kembali ke hari ini</span>
                                </a>
                            <?php endif; ?>
                            <a
                                href="mata_kuliah.php?aksi=tambah"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold shadow-sm transition">
                                <i class="fa-solid fa-plus text-xs"></i>
                                <span>Tambah mata kuliah</span>
                            </a>
                        </div>
                    </section>
                <?php endif; ?>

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

    <!-- Modal Detail Mata Kuliah -->
    <div
        id="modalDetailJadwal"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalJadwalNama">
        <div class="w-full max-w-3xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-5 sm:px-7 pt-5 sm:pt-6 pb-4 border-b border-slate-100 flex items-start justify-between gap-3 shrink-0">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span id="modalJadwalKode" class="px-2.5 py-0.5 rounded-md bg-slate-100 text-slate-600 text-xs font-semibold"></span>
                        <span id="modalJadwalSks" class="px-2.5 py-0.5 rounded-md bg-amber-50 text-amber-700 text-xs font-semibold"></span>
                        <span id="modalJadwalStatusBadge" class="px-2.5 py-0.5 rounded-md border text-xs font-semibold"></span>
                    </div>
                    <h2 id="modalJadwalNama" class="font-display text-lg sm:text-2xl font-bold text-slate-900 mt-1.5 break-words"></h2>
                </div>
                <button
                    type="button"
                    id="closeModalJadwalBtn"
                    aria-label="Tutup modal detail"
                    class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <div class="p-5 sm:p-7 overflow-y-auto space-y-5 bg-slate-50/40">
                <!-- Konfirmasi Manual Status di Modal -->
                <div class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold text-slate-700">Konfirmasi Status Perkuliahan</p>
                        <p class="text-xs text-slate-400 mt-0.5">Pilih status mata kuliah secara manual.</p>
                    </div>
                    <div id="modalStatusSelector" class="grid grid-cols-3 gap-2 shrink-0">
                        <button type="button" data-pilih-status-modal="terjadwal" class="px-3 py-1.5 rounded-xl border text-xs font-semibold transition cursor-pointer">
                            Terjadwal
                        </button>
                        <button type="button" data-pilih-status-modal="mulai" class="px-3 py-1.5 rounded-xl border text-xs font-semibold transition cursor-pointer">
                            Mulai
                        </button>
                        <button type="button" data-pilih-status-modal="selesai" class="px-3 py-1.5 rounded-xl border text-xs font-semibold transition cursor-pointer">
                            Selesai
                        </button>
                    </div>
                </div>

                <div class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <p class="text-xs font-medium text-slate-400">Tanggal &amp; Jadwal</p>
                        <p id="modalJadwalTanggal" class="text-sm font-bold text-slate-900 mt-1"></p>
                        <p id="modalJadwalJam" class="text-xs text-slate-500 mt-0.5"></p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-slate-400">Tautan Perkuliahan</p>
                        <div id="modalJadwalTautan" class="mt-1.5 flex flex-wrap gap-2 text-xs"></div>
                    </div>
                </div>

                <div class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-5 space-y-3">
                    <h3 class="font-display text-sm font-bold text-slate-900">Dosen pengampu</h3>
                    <div id="modalJadwalDosen" class="space-y-2.5"></div>
                </div>
            </div>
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
            const akanDibuka = profileDropdown?.classList.contains('hidden') ?? false;
            profileDropdown?.classList.toggle('hidden', !akanDibuka);
            profileMenuBtn?.setAttribute('aria-expanded', String(akanDibuka));
        });

        document.addEventListener('click', (e) => {
            if (!profileDropdown?.contains(e.target) && !profileMenuBtn?.contains(e.target)) {
                profileDropdown?.classList.add('hidden');
                profileMenuBtn?.setAttribute('aria-expanded', 'false');
            }
        });

        profileMenuBtn?.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' && profileDropdown?.classList.contains('hidden')) {
                e.preventDefault();
                profileDropdown.classList.remove('hidden');
                profileMenuBtn.setAttribute('aria-expanded', 'true');
                profileDropdown.querySelector('a')?.focus();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !profileDropdown?.classList.contains('hidden')) {
                e.preventDefault();
                e.stopImmediatePropagation();
                profileDropdown?.classList.add('hidden');
                profileMenuBtn?.setAttribute('aria-expanded', 'false');
                profileMenuBtn?.focus();
            }
        });

        // Submit otomatis saat filter tanggal berubah
        const filterTanggal = document.getElementById('filterTanggal');
        const formFilterTanggal = document.getElementById('formFilterTanggal');
        filterTanggal?.addEventListener('change', () => {
            if (filterTanggal.value) {
                formFilterTanggal?.submit();
            }
        });

        // Konfirmasi Status Manual: Terjadwal (hijau) -> Mulai (biru) -> Selesai (merah)
        const URUTAN_STATUS_MK = ['terjadwal', 'mulai', 'selesai'];
        const KONFIG_STATUS_MK = {
            terjadwal: {
                label: 'Terjadwal',
                icon: 'fa-calendar-check',
                btnClasses: ['bg-emerald-50', 'hover:bg-emerald-100', 'text-emerald-600', 'border-emerald-200/80'],
                badgeClasses: ['bg-emerald-50', 'text-emerald-700', 'border-emerald-200/70'],
                activePillClasses: ['bg-emerald-600', 'text-white', 'border-emerald-600'],
                idlePillClasses: ['bg-white', 'hover:bg-emerald-50', 'text-emerald-700', 'border-emerald-200'],
            },
            mulai: {
                label: 'Mulai',
                icon: 'fa-play',
                btnClasses: ['bg-blue-50', 'hover:bg-blue-100', 'text-blue-600', 'border-blue-200/80'],
                badgeClasses: ['bg-blue-50', 'text-blue-700', 'border-blue-200/70'],
                activePillClasses: ['bg-blue-600', 'text-white', 'border-blue-600'],
                idlePillClasses: ['bg-white', 'hover:bg-blue-50', 'text-blue-700', 'border-blue-200'],
            },
            selesai: {
                label: 'Selesai',
                icon: 'fa-flag-checkered',
                btnClasses: ['bg-rose-50', 'hover:bg-rose-100', 'text-rose-600', 'border-rose-200/80'],
                badgeClasses: ['bg-rose-50', 'text-rose-700', 'border-rose-200/70'],
                activePillClasses: ['bg-rose-600', 'text-white', 'border-rose-600'],
                idlePillClasses: ['bg-white', 'hover:bg-rose-50', 'text-rose-700', 'border-rose-200'],
            },
        };

        const SEMUA_BTN_STATUS_CLS = Object.values(KONFIG_STATUS_MK).flatMap((k) => k.btnClasses);
        const SEMUA_BADGE_STATUS_CLS = Object.values(KONFIG_STATUS_MK).flatMap((k) => k.badgeClasses);
        const SEMUA_PILL_STATUS_CLS = Object.values(KONFIG_STATUS_MK).flatMap((k) => [
            ...k.activePillClasses,
            ...k.idlePillClasses,
        ]);

        let dataJadwalAktifModal = null;

        function sinkronkanTampilanStatusMk(idMk, statusBaru) {
            const normalStatus = KONFIG_STATUS_MK[statusBaru] ? statusBaru : 'terjadwal';
            const cfg = KONFIG_STATUS_MK[normalStatus];

            const btnCentang = document.querySelector(`[data-btn-centang-status][data-id-mk="${idMk}"]`);
            if (btnCentang) {
                const nextStatus = URUTAN_STATUS_MK[(URUTAN_STATUS_MK.indexOf(normalStatus) + 1) % URUTAN_STATUS_MK.length];
                const nextLabel = KONFIG_STATUS_MK[nextStatus].label;
                btnCentang.setAttribute('data-status', normalStatus);
                btnCentang.setAttribute('title', `Status saat ini: ${cfg.label}. Klik untuk menandai ${nextLabel}.`);
                btnCentang.setAttribute('aria-label', `Status saat ini: ${cfg.label}. Aksi berikutnya: ${nextLabel}.`);
                btnCentang.classList.remove(...SEMUA_BTN_STATUS_CLS);
                btnCentang.classList.add(...cfg.btnClasses);
                btnCentang.innerHTML = `<i class="fa-solid ${cfg.icon} text-[10px]" aria-hidden="true"></i><span data-label-status>${cfg.label}</span>`;
            }

            const btnDetail = document.querySelector(`article[data-id-mk="${idMk}"] [data-buka-detail]`);
            if (btnDetail) {
                try {
                    const currentObj = JSON.parse(btnDetail.getAttribute('data-detail') || '{}');
                    currentObj.status = normalStatus;
                    btnDetail.setAttribute('data-detail', JSON.stringify(currentObj));
                } catch (_) {}
            }

            if (dataJadwalAktifModal && Number(dataJadwalAktifModal.id) === Number(idMk)) {
                dataJadwalAktifModal.status = normalStatus;
                sinkronkanStatusDiModal(normalStatus);
            }
        }

        function sinkronkanStatusDiModal(statusAktif) {
            const normalStatus = KONFIG_STATUS_MK[statusAktif] ? statusAktif : 'terjadwal';
            const cfg = KONFIG_STATUS_MK[normalStatus];

            const modalBadge = document.getElementById('modalJadwalStatusBadge');
            if (modalBadge) {
                modalBadge.textContent = cfg.label;
                modalBadge.classList.remove(...SEMUA_BADGE_STATUS_CLS);
                modalBadge.classList.add(...cfg.badgeClasses);
            }

            document.querySelectorAll('[data-pilih-status-modal]').forEach((pillBtn) => {
                const stKey = pillBtn.getAttribute('data-pilih-status-modal') || 'terjadwal';
                const stCfg = KONFIG_STATUS_MK[stKey] || KONFIG_STATUS_MK.terjadwal;
                const isSelected = stKey === normalStatus;
                pillBtn.classList.remove(...SEMUA_PILL_STATUS_CLS);
                pillBtn.classList.add(...(isSelected ? stCfg.activePillClasses : stCfg.idlePillClasses));
            });
        }

        let timerNotifikasiStatusJadwal = null;
        const notifikasiStatusJadwal = document.getElementById('notifikasiStatusJadwal');
        const csrfTokenJadwal = <?= json_encode($csrf_token); ?>;

        function tampilkanNotifikasiStatusJadwal(pesan) {
            if (!notifikasiStatusJadwal) return;
            notifikasiStatusJadwal.textContent = pesan;
            notifikasiStatusJadwal.classList.remove('hidden');
            window.clearTimeout(timerNotifikasiStatusJadwal);
            timerNotifikasiStatusJadwal = window.setTimeout(() => {
                notifikasiStatusJadwal.classList.add('hidden');
            }, 6000);
        }

        async function simpanStatusMkKeServer(idMk, statusBaru, statusSebelum) {
            const tglVal = filterTanggal?.value || <?= json_encode($tanggal_terpilih); ?>;
            const btnStatus = document.querySelector(`[data-btn-centang-status][data-id-mk="${idMk}"]`);
            if (btnStatus) {
                btnStatus.disabled = true;
                btnStatus.setAttribute('aria-busy', 'true');
                btnStatus.innerHTML = '<i class="fa-solid fa-spinner fa-spin text-[10px]" aria-hidden="true"></i><span>Menyimpan...</span>';
            }
            try {
                const response = await fetch('jadwal_mata_kuliah.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        aksi: 'ubah_status_mk',
                        id_mk: Number(idMk),
                        tanggal: tglVal,
                        status: statusBaru,
                        csrf_token: csrfTokenJadwal,
                    }),
                });
                const hasil = await response.json().catch(() => null);
                if (!response.ok || !hasil?.ok) {
                    throw new Error(hasil?.message || `Server menolak pembaruan (HTTP ${response.status}).`);
                }
                sinkronkanTampilanStatusMk(idMk, statusBaru);
            } catch (error) {
                sinkronkanTampilanStatusMk(idMk, statusSebelum);
                const detail = error instanceof TypeError
                    ? 'Koneksi bermasalah. Periksa internet lalu coba lagi.'
                    : error instanceof Error
                        ? error.message
                        : 'Terjadi kesalahan yang tidak diketahui.';
                tampilkanNotifikasiStatusJadwal(`Status tidak berhasil disimpan: ${detail}`);
            } finally {
                if (btnStatus) {
                    btnStatus.disabled = false;
                    btnStatus.removeAttribute('aria-busy');
                }
            }
        }

        document.querySelectorAll('[data-btn-centang-status]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const idMk = Number(btn.getAttribute('data-id-mk') || 0);
                if (!idMk) return;
                const statusSaatIni = btn.getAttribute('data-status') || 'terjadwal';
                const idxSekarang = URUTAN_STATUS_MK.indexOf(statusSaatIni);
                const statusBerikutnya = URUTAN_STATUS_MK[(idxSekarang + 1) % URUTAN_STATUS_MK.length];

                sinkronkanTampilanStatusMk(idMk, statusBerikutnya);
                simpanStatusMkKeServer(idMk, statusBerikutnya, statusSaatIni);
            });
        });

        document.querySelectorAll('[data-pilih-status-modal]').forEach((pillBtn) => {
            pillBtn.addEventListener('click', () => {
                if (!dataJadwalAktifModal || !dataJadwalAktifModal.id) return;
                const statusDipilih = pillBtn.getAttribute('data-pilih-status-modal') || 'terjadwal';
                const idMk = Number(dataJadwalAktifModal.id);
                const statusSebelum = dataJadwalAktifModal.status || 'terjadwal';
                sinkronkanTampilanStatusMk(idMk, statusDipilih);
                simpanStatusMkKeServer(idMk, statusDipilih, statusSebelum);
            });
        });

        // Pencarian real-time di daftar jadwal
        const cariInput = document.getElementById('cariMataKuliah');
        const itemsJadwal = document.querySelectorAll('[data-item-jadwal]');
        const badgeJumlahMk = document.getElementById('badgeJumlahMk');
        const hasilKosong = document.getElementById('hasilPencarianKosong');

        cariInput?.addEventListener('input', () => {
            const q = (cariInput.value || '').trim().toLowerCase();
            let tampil = 0;

            itemsJadwal.forEach((el) => {
                const teks = (el.getAttribute('data-cari') || '').toLowerCase();
                const cocok = q === '' || teks.includes(q);
                el.classList.toggle('hidden', !cocok);
                if (cocok) tampil++;
            });

            if (badgeJumlahMk) {
                badgeJumlahMk.textContent = `${tampil} mata kuliah`;
            }
            if (hasilKosong) {
                hasilKosong.classList.toggle('hidden', tampil > 0 || itemsJadwal.length === 0);
            }
        });

        // Modal Detail Mata Kuliah
        const modalDetailJadwal = document.getElementById('modalDetailJadwal');
        const closeModalJadwalBtn = document.getElementById('closeModalJadwalBtn');

        function buatWaUrl(noHp) {
            const digits = String(noHp || '').replace(/\D+/g, '');
            if (!digits) return null;
            const normalized = digits.startsWith('0') ? '62' + digits.slice(1) : digits;
            return 'https://wa.me/' + normalized;
        }

        function bukaModalJadwal(data) {
            if (!data) return;
            dataJadwalAktifModal = {
                ...data
            };

            document.getElementById('modalJadwalKode').textContent = data.kode || '';
            document.getElementById('modalJadwalSks').textContent = `${data.sks || 0} SKS`;
            document.getElementById('modalJadwalNama').textContent = data.nama || '';
            document.getElementById('modalJadwalTanggal').textContent = data.tanggal_lbl || data.hari || '';
            document.getElementById('modalJadwalJam').textContent = `${data.jam_masuk || ''} – ${data.jam_selesai || ''} WITA`;
            sinkronkanStatusDiModal(data.status || 'terjadwal');

            const tautanWrap = document.getElementById('modalJadwalTautan');
            if (tautanWrap) {
                tautanWrap.innerHTML = '';
                const links = [{
                        url: data.wa,
                        label: 'Grup WA'
                    },
                    {
                        url: data.lms,
                        label: 'LMS'
                    },
                    {
                        url: data.kelompok,
                        label: 'Kelompok'
                    },
                ].filter((x) => x.url && String(x.url).trim() !== '');

                if (links.length === 0) {
                    tautanWrap.innerHTML = '<span class="text-xs text-slate-400">Belum ada tautan</span>';
                } else {
                    links.forEach((lk) => {
                        const a = document.createElement('a');
                        a.href = lk.url;
                        a.target = '_blank';
                        a.rel = 'noopener noreferrer';
                        a.className = 'inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-brand-50 text-brand-700 font-semibold hover:bg-brand-100 transition';
                        a.innerHTML = `<span>${lk.label}</span><i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>`;
                        tautanWrap.appendChild(a);
                    });
                }
            }

            const dosenWrap = document.getElementById('modalJadwalDosen');
            if (dosenWrap) {
                dosenWrap.innerHTML = '';
                const list = Array.isArray(data.dosen_list) ? data.dosen_list : [];

                if (list.length === 0) {
                    dosenWrap.innerHTML = '<p class="text-xs text-slate-400">Belum ada dosen pengampu pada data mata kuliah ini.</p>';
                } else {
                    list.forEach((d) => {
                        const row = document.createElement('div');
                        row.className = 'p-3.5 rounded-xl border border-slate-100 bg-slate-50/70 flex items-center justify-between gap-3';

                        const info = document.createElement('div');
                        info.className = 'min-w-0';
                        const pNama = document.createElement('p');
                        pNama.className = 'text-sm font-bold text-slate-900 truncate';
                        pNama.textContent = d.nama || 'Dosen Pengampu';
                        const pNip = document.createElement('p');
                        pNip.className = 'text-xs text-slate-400 mt-0.5';
                        pNip.textContent = d.nip ? `NIP: ${d.nip}` : 'NIP belum diisi';
                        info.appendChild(pNama);
                        info.appendChild(pNip);

                        row.appendChild(info);

                        const waUrl = buatWaUrl(d.telepon);
                        if (waUrl) {
                            const aWa = document.createElement('a');
                            aWa.href = waUrl;
                            aWa.target = '_blank';
                            aWa.rel = 'noopener noreferrer';
                            aWa.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-semibold shrink-0 transition';
                            aWa.innerHTML = '<i class="fa-regular fa-comment-dots"></i><span>Hubungi</span>';
                            row.appendChild(aWa);
                        }

                        dosenWrap.appendChild(row);
                    });
                }
            }

            modalDetailJadwal?.classList.remove('hidden');
            modalDetailJadwal?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalJadwal() {
            dataJadwalAktifModal = null;
            modalDetailJadwal?.classList.add('hidden');
            modalDetailJadwal?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        document.querySelectorAll('[data-buka-detail]').forEach((btn) => {
            btn.addEventListener('click', () => {
                try {
                    const parsed = JSON.parse(btn.getAttribute('data-detail') || '{}');
                    const idMk = Number(parsed.id || 0);
                    const btnCentang = idMk ? document.querySelector(`[data-btn-centang-status][data-id-mk="${idMk}"]`) : null;
                    if (btnCentang) {
                        parsed.status = btnCentang.getAttribute('data-status') || parsed.status || 'terjadwal';
                    }
                    bukaModalJadwal(parsed);
                } catch (_) {}
            });
        });

        closeModalJadwalBtn?.addEventListener('click', tutupModalJadwal);
        modalDetailJadwal?.addEventListener('click', (e) => {
            if (e.target === modalDetailJadwal) tutupModalJadwal();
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

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                if (modalKontributorPengembang && !modalKontributorPengembang.classList.contains('hidden')) closeModalKontributor();
                else if (modalDetailJadwal && !modalDetailJadwal.classList.contains('hidden')) tutupModalJadwal();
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