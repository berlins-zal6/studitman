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
if (empty($_SESSION['csrf_catatan_token'])) {
    $_SESSION['csrf_catatan_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_catatan_token'];
$pesan_alert = '';
$tipe_alert  = 'info';

function normalisasi_posisi_foto_catatan(?string $pos_str): string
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

function normalisasi_zoom_foto_catatan(float|int|string $zoom_val): float
{
    $z = (float) $zoom_val;
    if ($z < 1.0 || $z > 3.0) {
        return 1.0;
    }
    return round($z, 2);
}

function normalisasi_kategori_catatan(?string $raw): string
{
    $clean = strtolower(trim((string) $raw));
    return match ($clean) {
        'akademik'     => 'Akademik',
        'pengembangan' => 'Pengembangan',
        default        => 'Umum',
    };
}

function format_tanggal_indonesia(string $datetime_str): string
{
    $ts = strtotime($datetime_str);
    if ($ts === false) {
        return date('d/m/y');
    }
    $bulan = [
        1 => 'Jan',
        'Feb',
        'Mar',
        'Apr',
        'Mei',
        'Jun',
        'Jul',
        'Agu',
        'Sep',
        'Okt',
        'Nov',
        'Des',
    ];
    $hari_tgl = (int) date('j', $ts);
    $bln_nama = $bulan[(int) date('n', $ts)] ?? date('M', $ts);
    $tahun    = date('Y', $ts);
    $jam      = date('H:i', $ts);
    return "{$hari_tgl} {$bln_nama} {$tahun} · {$jam}";
}

function bersihkan_html_catatan(string $html): string
{
    $allowed = '<p><br><strong><b><em><i><u><s><h1><h2><h3><ul><ol><li><blockquote><a>';
    $clean = strip_tags($html, $allowed);

    $clean = preg_replace_callback(
        '/<a\b([^>]*)>/i',
        function ($matches) {
            $attrs = $matches[1] ?? '';
            if (preg_match('/href\s*=\s*(["\'])(.*?)\1/i', $attrs, $hrefMatch)) {
                $href = trim($hrefMatch[2]);
                if (preg_match('/^(https?:\/\/|mailto:|\/|#)/i', $href)) {
                    $safeHref = htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
                    return '<a href="' . $safeHref . '" target="_blank" rel="noopener noreferrer">';
                }
            }
            return '<a>';
        },
        $clean
    );

    $clean = preg_replace('/\s+on[a-z]+\s*=\s*(["\']).*?\1/i', '', $clean);
    return trim((string) $clean);
}

function ekstrak_teks_polos_catatan(string $html): string
{
    $teks = strip_tags(preg_replace('/<(p|br|div|li|h[1-6]|blockquote)\b[^>]*>/i', ' ', $html));
    $teks = html_entity_decode($teks, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('/\s+/', ' ', $teks));
}

function bangun_url_paginasi(int $halaman, string $q_cari, string $kategori_valid, string $urutan_valid): string
{
    $query = ['halaman' => max(1, $halaman)];
    if ($q_cari !== '') {
        $query['q'] = $q_cari;
    }
    if ($kategori_valid !== '') {
        $query['kategori'] = $kategori_valid;
    }
    if ($urutan_valid !== 'terbaru') {
        $query['urutan'] = $urutan_valid;
    }
    return 'catatan.php?' . http_build_query($query);
}

// Proses simpan / perbarui / hapus catatan sesuai struktur tabel `catatan`
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token_post = (string) ($_POST['csrf_token'] ?? '');
    $token_valid = hash_equals($csrf_token, $token_post);
    if (!$token_valid) {
        $pesan_alert = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
        $tipe_alert  = 'error';
    }
    $aksi = $token_valid ? trim((string) ($_POST['aksi'] ?? '')) : '';

    if ($aksi === 'simpan_catatan') {
        $id_catatan       = (int) ($_POST['id_catatan'] ?? 0);
        $judul_catatan    = trim((string) ($_POST['judul_catatan'] ?? ''));
        $kategori_catatan = normalisasi_kategori_catatan((string) ($_POST['kategori_catatan'] ?? 'Umum'));
        $isi_catatan_raw  = (string) ($_POST['isi_catatan'] ?? '');
        $isi_catatan      = bersihkan_html_catatan($isi_catatan_raw);
        $teks_cek_isi     = ekstrak_teks_polos_catatan($isi_catatan);
        $tanggal_in       = trim((string) ($_POST['tanggal'] ?? ''));
        $jam_in           = trim((string) ($_POST['jam'] ?? ''));

        if ($tanggal_in === '') {
            $tanggal_in = date('Y-m-d');
        }
        if ($jam_in === '') {
            $jam_in = date('H:i:s');
        } elseif (preg_match('/^\d{2}:\d{2}$/', $jam_in)) {
            $jam_in .= ':00';
        }
        $diperbarui_pada = $tanggal_in . ' ' . $jam_in;

        if ($judul_catatan === '' || $teks_cek_isi === '') {
            $pesan_alert = 'Judul catatan dan isi catatan wajib diisi.';
            $tipe_alert  = 'warning';
        } else {
            $judul_catatan    = mb_substr($judul_catatan, 0, 150, 'UTF-8');
            $kategori_catatan = mb_substr($kategori_catatan, 0, 100, 'UTF-8');

            if ($id_catatan > 0) {
                $stmt_upd = mysqli_prepare(
                    $koneksi,
                    "UPDATE catatan
                     SET judul_catatan = ?, isi_catatan = ?, kategori_catatan = ?, diperbarui_pada = ?
                     WHERE id_catatan = ? AND id_pengguna = ?"
                );
                if ($stmt_upd) {
                    mysqli_stmt_bind_param(
                        $stmt_upd,
                        'ssssii',
                        $judul_catatan,
                        $isi_catatan,
                        $kategori_catatan,
                        $diperbarui_pada,
                        $id_catatan,
                        $id_pengguna
                    );
                    if (mysqli_stmt_execute($stmt_upd)) {
                        mysqli_stmt_close($stmt_upd);
                        header("Location: catatan.php?status=diperbarui");
                        exit;
                    }
                    mysqli_stmt_close($stmt_upd);
                }
                $pesan_alert = 'Gagal memperbarui catatan ke database.';
                $tipe_alert  = 'error';
            } else {
                $stmt_ins = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO catatan (id_pengguna, judul_catatan, isi_catatan, kategori_catatan, diperbarui_pada)
                     VALUES (?, ?, ?, ?, ?)"
                );
                if ($stmt_ins) {
                    mysqli_stmt_bind_param(
                        $stmt_ins,
                        'issss',
                        $id_pengguna,
                        $judul_catatan,
                        $isi_catatan,
                        $kategori_catatan,
                        $diperbarui_pada
                    );
                    if (mysqli_stmt_execute($stmt_ins)) {
                        mysqli_stmt_close($stmt_ins);
                        header("Location: catatan.php?status=ditambahkan");
                        exit;
                    }
                    mysqli_stmt_close($stmt_ins);
                }
                $pesan_alert = 'Gagal menyimpan catatan baru ke database.';
                $tipe_alert  = 'error';
            }
        }
    } elseif ($aksi === 'hapus_catatan') {
        $id_catatan = (int) ($_POST['id_catatan'] ?? 0);
        if ($id_catatan > 0) {
            $stmt_del = mysqli_prepare(
                $koneksi,
                "DELETE FROM catatan WHERE id_catatan = ? AND id_pengguna = ?"
            );
            if ($stmt_del) {
                mysqli_stmt_bind_param($stmt_del, 'ii', $id_catatan, $id_pengguna);
                if (mysqli_stmt_execute($stmt_del)) {
                    mysqli_stmt_close($stmt_del);
                    header("Location: catatan.php?status=dihapus");
                    exit;
                }
                mysqli_stmt_close($stmt_del);
            }
            $pesan_alert = 'Gagal menghapus catatan.';
            $tipe_alert  = 'error';
        }
    }
}

$status_param = (string) ($_GET['status'] ?? '');
if ($status_param === 'ditambahkan') {
    $pesan_alert = 'Catatan baru berhasil disimpan.';
    $tipe_alert  = 'success';
} elseif ($status_param === 'diperbarui') {
    $pesan_alert = 'Catatan berhasil diperbarui.';
    $tipe_alert  = 'success';
} elseif ($status_param === 'dihapus') {
    $pesan_alert = 'Catatan berhasil dihapus.';
    $tipe_alert  = 'success';
}

// Hitung badge notifikasi belum dibaca untuk topbar catatan.php
$session_notif_key = 'studitman_notif_state_' . $id_pengguna;
$dibaca_session  = $_SESSION[$session_notif_key]['dibaca'] ?? [];
$dihapus_session = $_SESSION[$session_notif_key]['dihapus'] ?? [];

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

$nama_hari_notif = [
    1 => 'Senin',
    2 => 'Selasa',
    3 => 'Rabu',
    4 => 'Kamis',
    5 => 'Jumat',
    6 => 'Sabtu',
    7 => 'Minggu',
];
$hari_notif_ini = $nama_hari_notif[(int) date('N')] ?? 'Senin';

$stmt_nj = mysqli_prepare(
    $koneksi,
    "SELECT id_data_mata_kuliah FROM data_mata_kuliah WHERE id_pengguna = ? AND hari = ?"
);
if ($stmt_nj) {
    mysqli_stmt_bind_param($stmt_nj, 'is', $id_pengguna, $hari_notif_ini);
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

// Ambil data pengguna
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

$posisi_foto = normalisasi_posisi_foto_catatan((string) ($_SESSION['foto_profil_pos_' . $id_pengguna] ?? '50% 50%'));
$zoom_foto   = normalisasi_zoom_foto_catatan($_SESSION['foto_profil_zoom_' . $id_pengguna] ?? 1.0);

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

// Hitung rekap kategori catatan milik pengguna
$rekap_kategori = [
    'Semua'        => 0,
    'Umum'         => 0,
    'Akademik'     => 0,
    'Pengembangan' => 0,
];
$stmt_rekap = mysqli_prepare(
    $koneksi,
    "SELECT kategori_catatan, COUNT(*) AS jml
     FROM catatan
     WHERE id_pengguna = ?
     GROUP BY kategori_catatan"
);
if ($stmt_rekap) {
    mysqli_stmt_bind_param($stmt_rekap, 'i', $id_pengguna);
    mysqli_stmt_execute($stmt_rekap);
    $res_rekap = mysqli_stmt_get_result($stmt_rekap);
    while ($row_rk = mysqli_fetch_assoc($res_rekap)) {
        $kat_rk = normalisasi_kategori_catatan((string) ($row_rk['kategori_catatan'] ?? 'Umum'));
        $jml_rk = (int) ($row_rk['jml'] ?? 0);
        $rekap_kategori[$kat_rk] = ($rekap_kategori[$kat_rk] ?? 0) + $jml_rk;
        $rekap_kategori['Semua'] += $jml_rk;
    }
    mysqli_stmt_close($stmt_rekap);
}

// Filter pencarian, kategori_catatan, urutan, dan paginasi (9 item per halaman)
$q_cari         = trim((string) ($_GET['q'] ?? ''));
$kategori_raw   = trim((string) ($_GET['kategori'] ?? ''));
$kategori_valid = in_array($kategori_raw, ['Umum', 'Akademik', 'Pengembangan'], true) ? $kategori_raw : '';
$urutan_raw     = trim((string) ($_GET['urutan'] ?? 'terbaru'));
$urutan_valid   = in_array($urutan_raw, ['terbaru', 'terlama', 'judul_asc'], true) ? $urutan_raw : 'terbaru';

$order_sql = match ($urutan_valid) {
    'terlama'   => 'diperbarui_pada ASC, id_catatan ASC',
    'judul_asc' => 'judul_catatan ASC, diperbarui_pada DESC',
    default     => 'diperbarui_pada DESC, id_catatan DESC',
};

$where_sql = "id_pengguna = ?";
$types     = "i";
$params    = [$id_pengguna];

if ($kategori_valid !== '') {
    $where_sql .= " AND kategori_catatan = ?";
    $types     .= "s";
    $params[]   = $kategori_valid;
}

if ($q_cari !== '') {
    $where_sql .= " AND (judul_catatan LIKE ? OR isi_catatan LIKE ?)";
    $types     .= "ss";
    $like_q     = '%' . $q_cari . '%';
    $params[]   = $like_q;
    $params[]   = $like_q;
}

$total_catatan = 0;
$stmt_count = mysqli_prepare(
    $koneksi,
    "SELECT COUNT(*) AS total FROM catatan WHERE {$where_sql}"
);
if ($stmt_count) {
    mysqli_stmt_bind_param($stmt_count, $types, ...$params);
    mysqli_stmt_execute($stmt_count);
    $res_count = mysqli_stmt_get_result($stmt_count);
    $row_count = mysqli_fetch_assoc($res_count);
    mysqli_stmt_close($stmt_count);
    $total_catatan = (int) ($row_count['total'] ?? 0);
}

$per_halaman   = 9;
$total_halaman = max(1, (int) ceil($total_catatan / $per_halaman));
$halaman_aktif = max(1, (int) ($_GET['halaman'] ?? 1));
if ($halaman_aktif > $total_halaman) {
    $halaman_aktif = $total_halaman;
}
$offset = ($halaman_aktif - 1) * $per_halaman;

$daftar_catatan = [];
$stmt_list = mysqli_prepare(
    $koneksi,
    "SELECT id_catatan, judul_catatan, isi_catatan, kategori_catatan, diperbarui_pada
     FROM catatan
     WHERE {$where_sql}
     ORDER BY {$order_sql}
     LIMIT ? OFFSET ?"
);
if ($stmt_list) {
    $types_page  = $types . "ii";
    $params_page = [...$params, $per_halaman, $offset];
    mysqli_stmt_bind_param($stmt_list, $types_page, ...$params_page);
    mysqli_stmt_execute($stmt_list);
    $res_list = mysqli_stmt_get_result($stmt_list);
    while ($row_c = mysqli_fetch_assoc($res_list)) {
        $daftar_catatan[] = $row_c;
    }
    mysqli_stmt_close($stmt_list);
}

$jumlah_catatan      = count($daftar_catatan);
$mulai_data          = $total_catatan > 0 ? ($offset + 1) : 0;
$akhir_data          = $total_catatan > 0 ? ($offset + $jumlah_catatan) : 0;
$ada_filter_aktif    = ($q_cari !== '' || $kategori_valid !== '' || $urutan_valid !== 'terbaru');
$buka_modal_otomatis = isset($_GET['aksi']) && $_GET['aksi'] === 'tambah';
$id_buka_awal        = (int) ($_GET['id'] ?? 0);
$tanggal_bawaan      = date('Y-m-d');
$jam_bawaan          = date('H:i');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catatan - Studitman</title>
    <link rel="icon" type="image/png" href="../aset/logo_studitman.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link href="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.snow.css" rel="stylesheet">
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

        /* Integrasi gaya Rich Text Editor (Quill) dengan tema Studitman & resize sudut */
        .studitman-editor-wrap .ql-toolbar.ql-snow {
            border: 1px solid #e2e8f0;
            border-bottom: none;
            border-top-left-radius: 0.75rem;
            border-top-right-radius: 0.75rem;
            background-color: #f8fafc;
            padding: 0.5rem 0.65rem;
            font-family: 'Inter', sans-serif;
        }

        .studitman-editor-wrap .ql-container.ql-snow {
            border: 1px solid #e2e8f0;
            border-bottom-left-radius: 0.75rem;
            border-bottom-right-radius: 0.75rem;
            background-color: #ffffff;
            font-family: 'Inter', sans-serif;
            font-size: 0.875rem;
            color: #1e293b;
            min-height: 220px;
            height: 240px;
            max-height: 65vh;
            resize: both;
            overflow: auto;
            display: flex;
            flex-direction: column;
        }

        .studitman-editor-wrap .ql-editor {
            flex: 1 1 auto;
            min-height: 100%;
            max-height: none;
            overflow-y: auto;
            padding: 0.75rem 1rem;
            line-height: 1.6;
        }

        .studitman-editor-wrap .ql-editor.ql-blank::before {
            color: #94a3b8;
            font-style: normal;
            left: 1rem;
        }

        .studitman-editor-wrap:focus-within .ql-toolbar.ql-snow,
        .studitman-editor-wrap:focus-within .ql-container.ql-snow {
            border-color: #1d4ed8;
        }

        .studitman-editor-wrap:focus-within .ql-container.ql-snow {
            box-shadow: 0 0 0 4px rgba(29, 78, 216, 0.1);
        }

        /* Gaya konten rich text pada kartu & modal detail */
        .rich-content ul {
            list-style-type: disc;
            padding-left: 1.25rem;
            margin-top: 0.25rem;
            margin-bottom: 0.5rem;
        }

        .rich-content ol {
            list-style-type: decimal;
            padding-left: 1.25rem;
            margin-top: 0.25rem;
            margin-bottom: 0.5rem;
        }

        .rich-content blockquote {
            border-left: 3px solid #2563eb;
            padding-left: 0.75rem;
            color: #475569;
            margin: 0.5rem 0;
        }

        .rich-content h1 {
            font-size: 1.25rem;
            font-weight: 700;
            margin: 0.5rem 0 0.25rem;
        }

        .rich-content h2 {
            font-size: 1.1rem;
            font-weight: 700;
            margin: 0.5rem 0 0.25rem;
        }

        .rich-content h3 {
            font-size: 1rem;
            font-weight: 600;
            margin: 0.5rem 0 0.25rem;
        }

        .rich-content a {
            color: #2563eb;
            text-decoration: underline;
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
                    <!-- Menu Utama -->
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

                    <!-- Perkuliahan -->
                    <div>
                        <p class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                            Perkuliahan
                        </p>
                        <ul class="space-y-1">
                            <li>
                                <button type="button" onclick="toggleSubmenu('submenuTugas', 'chevronTugas')" class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition cursor-pointer">
                                    <span class="flex items-center gap-3">
                                        <i class="fa-solid fa-user-graduate w-4 text-center text-slate-400"></i>
                                        <span>Perkuliahan</span>
                                    </span>
                                    <i id="chevronTugas" class="fa-solid fa-chevron-down text-xs text-slate-400 transition-transform"></i>
                                </button>
                                <ul id="submenuTugas" class="mt-1 ml-7 space-y-1 hidden">
                                    <li>
                                        <a href="jadwal_mata_kuliah.php" class="block px-3 py-1.5 rounded-lg text-slate-600 hover:bg-slate-50 hover:text-brand-600">
                                            Mata Kuliah Hari Ini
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
                                <a href="catatan.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl bg-brand-50 text-brand-700 font-semibold">
                                    <i class="fa-solid fa-book w-4 text-center text-brand-600"></i>
                                    <span>Catatan</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </nav>
            </div>

            <!-- Menu Bawah: Profil, Pengaturan (Segera hadir), Keluar -->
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
                        <a href="dasbor.php" class="text-slate-500 hover:text-brand-600 font-medium transition">
                            Beranda
                        </a>
                        <span class="text-slate-300">/</span>
                        <span class="font-semibold text-slate-800">Catatan</span>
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
                            class="w-9 h-9 rounded-full bg-brand-100 text-brand-700 text-xs font-bold overflow-hidden flex items-center justify-center hover:ring-2 hover:ring-brand-500/30 transition cursor-pointer">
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

            <!-- Konten Halaman Catatan -->
            <main class="flex-1 px-4 sm:px-8 py-6 sm:py-7 max-w-6xl w-full mx-auto space-y-5 sm:space-y-6">

                <div id="notifikasiCatatan" class="hidden px-4 py-3 rounded-xl text-sm border" role="status" aria-live="polite"></div>

                <?php if ($pesan_alert !== ''): ?>
                    <?php
                    $alert_class = match ($tipe_alert) {
                        'success' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                        'warning' => 'bg-amber-50 text-amber-800 border-amber-200',
                        'error'   => 'bg-rose-50 text-rose-800 border-rose-200',
                        default   => 'bg-blue-50 text-blue-800 border-blue-200',
                    };
                    ?>
                    <div class="px-4 py-3 rounded-xl text-xs sm:text-sm border flex items-center justify-between gap-3 <?= $alert_class; ?>" role="alert">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <i class="fa-solid fa-circle-info shrink-0"></i>
                            <span class="break-words"><?= htmlspecialchars($pesan_alert, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <button type="button" onclick="this.parentElement.remove()" class="text-current/70 hover:text-current shrink-0 p-1" aria-label="Tutup pesan">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                <?php endif; ?>

                <!-- Judul Halaman & Tombol Tambah Catatan -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3.5">
                    <div>
                        <h1 class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900">
                            Catatan
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-400 mt-1">
                            Simpan ide dan materi kuliah agar mudah ditemukan.
                        </p>
                    </div>

                    <button
                        type="button"
                        id="openModalCatatanBtn"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold shadow-sm transition cursor-pointer shrink-0">
                        <i class="fa-solid fa-plus text-xs"></i>
                        <span>Tambah catatan</span>
                    </button>
                </div>

                <!-- Ringkasan Kategori Cepat -->
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <a
                        href="catatan.php"
                        class="px-3 py-1.5 rounded-xl border font-semibold transition <?= $kategori_valid === '' ? 'bg-brand-600 text-white border-brand-600' : 'bg-white text-slate-600 border-slate-200 hover:border-brand-200'; ?>">
                        Semua (<?= (int) $rekap_kategori['Semua']; ?>)
                    </a>
                    <a
                        href="catatan.php?kategori=Umum"
                        class="px-3 py-1.5 rounded-xl border font-semibold transition <?= $kategori_valid === 'Umum' ? 'bg-brand-600 text-white border-brand-600' : 'bg-white text-slate-600 border-slate-200 hover:border-brand-200'; ?>">
                        Umum (<?= (int) $rekap_kategori['Umum']; ?>)
                    </a>
                    <a
                        href="catatan.php?kategori=Akademik"
                        class="px-3 py-1.5 rounded-xl border font-semibold transition <?= $kategori_valid === 'Akademik' ? 'bg-brand-600 text-white border-brand-600' : 'bg-white text-slate-600 border-slate-200 hover:border-brand-200'; ?>">
                        Akademik (<?= (int) $rekap_kategori['Akademik']; ?>)
                    </a>
                    <a
                        href="catatan.php?kategori=Pengembangan"
                        class="px-3 py-1.5 rounded-xl border font-semibold transition <?= $kategori_valid === 'Pengembangan' ? 'bg-brand-600 text-white border-brand-600' : 'bg-white text-slate-600 border-slate-200 hover:border-brand-200'; ?>">
                        Pengembangan (<?= (int) $rekap_kategori['Pengembangan']; ?>)
                    </a>
                </div>

                <!-- Bar Pencarian, Filter Kategori & Urutan -->
                <form id="filterCatatanForm" method="GET" action="catatan.php" class="flex flex-col md:flex-row md:items-center justify-between gap-3.5 pt-1">
                    <input type="hidden" name="halaman" value="1">
                    <div class="relative w-full md:max-w-sm">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </span>
                        <input
                            type="text"
                            id="inputCariCatatan"
                            name="q"
                            value="<?= htmlspecialchars($q_cari, ENT_QUOTES, 'UTF-8'); ?>"
                            placeholder="Cari judul atau isi catatan"
                            class="w-full pl-9 pr-9 py-2.5 rounded-xl border border-slate-200/90 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                        <button
                            type="button"
                            id="btnBersihkanCari"
                            aria-label="Bersihkan pencarian"
                            class="<?= $q_cari !== '' ? '' : 'hidden'; ?> absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer">
                            <i class="fa-solid fa-xmark text-xs"></i>
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <div class="relative">
                            <select
                                id="selectKategoriCatatan"
                                name="kategori"
                                aria-label="Filter kategori catatan"
                                class="appearance-none pl-3.5 pr-9 py-2.5 rounded-xl border border-slate-200/90 bg-white text-sm font-medium text-slate-700 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                <option value="" <?= $kategori_valid === '' ? 'selected' : ''; ?>>Semua kategori</option>
                                <option value="Umum" <?= $kategori_valid === 'Umum' ? 'selected' : ''; ?>>Umum</option>
                                <option value="Akademik" <?= $kategori_valid === 'Akademik' ? 'selected' : ''; ?>>Akademik</option>
                                <option value="Pengembangan" <?= $kategori_valid === 'Pengembangan' ? 'selected' : ''; ?>>Pengembangan</option>
                            </select>
                            <i class="fa-solid fa-chevron-down text-[11px] text-slate-400 pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2"></i>
                        </div>

                        <div class="relative">
                            <select
                                id="selectUrutanCatatan"
                                name="urutan"
                                aria-label="Urutan catatan"
                                class="appearance-none pl-9 pr-9 py-2.5 rounded-xl border border-slate-200/90 bg-white text-sm font-medium text-slate-700 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                <option value="terbaru" <?= $urutan_valid === 'terbaru' ? 'selected' : ''; ?>>Terbaru</option>
                                <option value="terlama" <?= $urutan_valid === 'terlama' ? 'selected' : ''; ?>>Terlama</option>
                                <option value="judul_asc" <?= $urutan_valid === 'judul_asc' ? 'selected' : ''; ?>>Judul A–Z</option>
                            </select>
                            <i class="fa-solid fa-arrow-down-wide-short text-xs text-slate-400 pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                            <i class="fa-solid fa-chevron-down text-[11px] text-slate-400 pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2"></i>
                        </div>

                        <?php if ($ada_filter_aktif): ?>
                            <a
                                href="catatan.php"
                                class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-600 transition">
                                Reset filter
                            </a>
                        <?php endif; ?>
                    </div>
                </form>

                <!-- Header Bagian Semua Catatan & Badge Jumlah -->
                <div class="flex items-center justify-between gap-3 pt-1">
                    <h2 class="font-display text-base font-bold text-slate-900">
                        Semua catatan
                    </h2>
                    <span id="badgeJumlahCatatan" class="px-3 py-1 rounded-full bg-slate-100 text-slate-600 text-xs font-semibold">
                        <?= $total_catatan; ?> catatan
                    </span>
                </div>

                <!-- Grid Kartu Catatan (Maksimal 9 per halaman) -->
                <?php if ($jumlah_catatan > 0): ?>
                    <div id="gridDaftarCatatan" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-5 items-stretch">
                        <?php foreach ($daftar_catatan as $cat): ?>
                            <?php
                            $id_cat     = (int) $cat['id_catatan'];
                            $judul_c    = (string) $cat['judul_catatan'];
                            $kat_c      = normalisasi_kategori_catatan((string) ($cat['kategori_catatan'] ?? 'Umum'));
                            $isi_c      = (string) ($cat['isi_catatan'] ?? '');
                            $isi_polos  = ekstrak_teks_polos_catatan($isi_c);
                            $tgl_raw    = (string) ($cat['diperbarui_pada'] ?? '');
                            $tgl_fmt    = format_tanggal_indonesia($tgl_raw);
                            $tgl_date   = date('Y-m-d', strtotime($tgl_raw) ?: time());
                            $tgl_time   = date('H:i', strtotime($tgl_raw) ?: time());

                            $badge_cls = match ($kat_c) {
                                'Akademik'     => 'bg-blue-50 text-brand-700',
                                'Pengembangan' => 'bg-indigo-50 text-indigo-700',
                                default        => 'bg-emerald-50 text-emerald-700',
                            };
                            ?>
                            <article
                                role="button"
                                tabindex="0"
                                data-detail-catatan
                                data-id="<?= $id_cat; ?>"
                                data-judul="<?= htmlspecialchars($judul_c, ENT_QUOTES, 'UTF-8'); ?>"
                                data-kategori="<?= htmlspecialchars($kat_c, ENT_QUOTES, 'UTF-8'); ?>"
                                data-isi="<?= htmlspecialchars($isi_c, ENT_QUOTES, 'UTF-8'); ?>"
                                data-isi-teks="<?= htmlspecialchars($isi_polos, ENT_QUOTES, 'UTF-8'); ?>"
                                data-tanggal-fmt="<?= htmlspecialchars($tgl_fmt, ENT_QUOTES, 'UTF-8'); ?>"
                                data-tanggal="<?= htmlspecialchars($tgl_date, ENT_QUOTES, 'UTF-8'); ?>"
                                data-jam="<?= htmlspecialchars($tgl_time, ENT_QUOTES, 'UTF-8'); ?>"
                                data-cari="<?= htmlspecialchars(mb_strtolower($judul_c . ' ' . $isi_polos . ' ' . $kat_c, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>"
                                class="h-full min-h-[224px] rounded-2xl bg-white border border-slate-200/80 hover:border-brand-300 p-5 sm:p-6 shadow-2xs hover:shadow-md transition flex flex-col justify-between cursor-pointer focus:outline-none focus:ring-4 focus:ring-brand-600/10">
                                <div>
                                    <div class="flex items-center justify-between gap-2 mb-3.5 sm:mb-4">
                                        <div class="flex items-center gap-1.5 min-w-0">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold <?= $badge_cls; ?>">
                                                <?= htmlspecialchars($kat_c, ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                            <span data-pin-badge class="hidden items-center px-2 py-0.5 rounded-md bg-amber-50 text-amber-700 text-[10px] font-bold">
                                                Disematkan
                                            </span>
                                        </div>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <span class="inline-flex items-center gap-1.5 text-[11px] sm:text-xs text-slate-400">
                                                <i class="fa-regular fa-calendar text-[11px]"></i>
                                                <span><?= htmlspecialchars($tgl_fmt, ENT_QUOTES, 'UTF-8'); ?></span>
                                            </span>
                                            <button
                                                type="button"
                                                data-pin-catatan
                                                data-id="<?= $id_cat; ?>"
                                                aria-label="Sematkan catatan"
                                                title="Sematkan catatan"
                                                class="w-7 h-7 rounded-lg text-slate-400 hover:text-amber-600 hover:bg-amber-50 flex items-center justify-center transition cursor-pointer">
                                                <i class="fa-solid fa-thumbtack text-[11px]"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <h3 class="font-display text-base font-bold text-slate-900 line-clamp-1">
                                        <?= htmlspecialchars($judul_c, ENT_QUOTES, 'UTF-8'); ?>
                                    </h3>
                                    <p class="text-xs sm:text-sm text-slate-500 mt-1.5 line-clamp-3 leading-relaxed">
                                        <?= htmlspecialchars($isi_polos, ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                </div>

                                <div class="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                                    <button
                                        type="button"
                                        data-edit-catatan
                                        data-id="<?= $id_cat; ?>"
                                        data-judul="<?= htmlspecialchars($judul_c, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-kategori="<?= htmlspecialchars($kat_c, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-isi="<?= htmlspecialchars($isi_c, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-tanggal="<?= htmlspecialchars($tgl_date, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-jam="<?= htmlspecialchars($tgl_time, ENT_QUOTES, 'UTF-8'); ?>"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 text-xs font-semibold transition cursor-pointer">
                                        <i class="fa-solid fa-pen text-[11px] text-slate-500"></i>
                                        <span>Edit</span>
                                    </button>

                                    <button
                                        type="button"
                                        data-hapus-catatan
                                        data-id="<?= $id_cat; ?>"
                                        data-judul="<?= htmlspecialchars($judul_c, ENT_QUOTES, 'UTF-8'); ?>"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-rose-50 hover:border-rose-200 text-slate-500 hover:text-rose-600 text-xs font-medium transition cursor-pointer">
                                        <i class="fa-regular fa-trash-can text-[11px]"></i>
                                        <span>Hapus</span>
                                    </button>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <div id="kosongHasilCariLive" class="hidden rounded-2xl bg-white border border-slate-200/80 p-8 text-center space-y-2">
                        <p class="font-display text-sm font-bold text-slate-800">Tidak ada catatan yang cocok</p>
                        <p class="text-xs text-slate-400">Coba kata kunci lain atau bersihkan pencarian.</p>
                    </div>
                <?php else: ?>
                    <div class="rounded-2xl bg-white border border-slate-200/80 p-8 sm:p-10 text-center space-y-4">
                        <div class="w-12 h-12 rounded-2xl bg-brand-50 text-brand-600 flex items-center justify-center mx-auto">
                            <i class="fa-regular fa-note-sticky text-lg"></i>
                        </div>
                        <div class="space-y-1">
                            <h3 class="font-display text-base font-bold text-slate-900">Belum ada catatan</h3>
                            <p class="text-xs sm:text-sm text-slate-400 max-w-md mx-auto">
                                <?= $ada_filter_aktif ? 'Tidak ditemukan catatan sesuai filter yang dipilih.' : 'Mulai catat ide, ringkasan kuliah, atau poin pentingmu sekarang.'; ?>
                            </p>
                        </div>
                        <button
                            type="button"
                            id="openModalCatatanEmptyBtn"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                            <i class="fa-solid fa-plus text-xs"></i>
                            <span>Tambah catatan baru</span>
                        </button>
                    </div>
                <?php endif; ?>

                <!-- Baris Informasi Jumlah & Paginasi (9 per halaman) -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
                    <p id="teksJumlahTampilan" class="text-xs text-slate-400">
                        <?php if ($total_catatan > 0): ?>
                            Menampilkan <?= $mulai_data; ?>–<?= $akhir_data; ?> dari <?= $total_catatan; ?> catatan (Halaman <?= $halaman_aktif; ?> dari <?= $total_halaman; ?>)
                        <?php else: ?>
                            Menampilkan 0 catatan
                        <?php endif; ?>
                    </p>

                    <?php if ($total_halaman > 1): ?>
                        <nav aria-label="Paginasi catatan" class="flex items-center gap-1.5 flex-wrap">
                            <?php if ($halaman_aktif > 1): ?>
                                <a
                                    href="<?= htmlspecialchars(bangun_url_paginasi($halaman_aktif - 1, $q_cari, $kategori_valid, $urutan_valid), ENT_QUOTES, 'UTF-8'); ?>"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition">
                                    <i class="fa-solid fa-chevron-left text-[10px]"></i>
                                    <span>Sebelumnya</span>
                                </a>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-slate-100 bg-slate-50 text-xs font-semibold text-slate-300 cursor-not-allowed">
                                    <i class="fa-solid fa-chevron-left text-[10px]"></i>
                                    <span>Sebelumnya</span>
                                </span>
                            <?php endif; ?>

                            <?php
                            $rentang_mulai = max(1, $halaman_aktif - 2);
                            $rentang_akhir = min($total_halaman, $halaman_aktif + 2);
                            if ($rentang_mulai > 1):
                            ?>
                                <a
                                    href="<?= htmlspecialchars(bangun_url_paginasi(1, $q_cari, $kategori_valid, $urutan_valid), ENT_QUOTES, 'UTF-8'); ?>"
                                    class="w-8 h-8 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 flex items-center justify-center transition">
                                    1
                                </a>
                                <?php if ($rentang_mulai > 2): ?>
                                    <span class="px-1 text-xs text-slate-400">...</span>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php for ($p = $rentang_mulai; $p <= $rentang_akhir; $p++): ?>
                                <?php if ($p === $halaman_aktif): ?>
                                    <span aria-current="page" class="w-8 h-8 rounded-xl bg-brand-600 text-white text-xs font-bold flex items-center justify-center shadow-2xs">
                                        <?= $p; ?>
                                    </span>
                                <?php else: ?>
                                    <a
                                        href="<?= htmlspecialchars(bangun_url_paginasi($p, $q_cari, $kategori_valid, $urutan_valid), ENT_QUOTES, 'UTF-8'); ?>"
                                        class="w-8 h-8 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 flex items-center justify-center transition">
                                        <?= $p; ?>
                                    </a>
                                <?php endif; ?>
                            <?php endfor; ?>

                            <?php if ($rentang_akhir < $total_halaman): ?>
                                <?php if ($rentang_akhir < $total_halaman - 1): ?>
                                    <span class="px-1 text-xs text-slate-400">...</span>
                                <?php endif; ?>
                                <a
                                    href="<?= htmlspecialchars(bangun_url_paginasi($total_halaman, $q_cari, $kategori_valid, $urutan_valid), ENT_QUOTES, 'UTF-8'); ?>"
                                    class="w-8 h-8 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 flex items-center justify-center transition">
                                    <?= $total_halaman; ?>
                                </a>
                            <?php endif; ?>

                            <?php if ($halaman_aktif < $total_halaman): ?>
                                <a
                                    href="<?= htmlspecialchars(bangun_url_paginasi($halaman_aktif + 1, $q_cari, $kategori_valid, $urutan_valid), ENT_QUOTES, 'UTF-8'); ?>"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition">
                                    <span>Berikutnya</span>
                                    <i class="fa-solid fa-chevron-right text-[10px]"></i>
                                </a>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-slate-100 bg-slate-50 text-xs font-semibold text-slate-300 cursor-not-allowed">
                                    <span>Berikutnya</span>
                                    <i class="fa-solid fa-chevron-right text-[10px]"></i>
                                </span>
                            <?php endif; ?>
                        </nav>
                    <?php endif; ?>
                </div>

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

    <!-- Modal Konfirmasi Hapus Catatan -->
    <div
        id="modalKonfirmasiHapusCatatan"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/50 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalHapusCatatanTitle">
        <div class="w-full max-w-md bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden p-5 sm:p-6 space-y-4">
            <div class="flex items-start gap-3.5">
                <div class="w-11 h-11 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0 mt-0.5">
                    <i class="fa-regular fa-trash-can text-base"></i>
                </div>
                <div class="min-w-0">
                    <h2 id="modalHapusCatatanTitle" class="font-display text-base sm:text-lg font-bold text-slate-900">
                        Hapus catatan?
                    </h2>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1 leading-relaxed">
                        Catatan <span id="judulCatatanHapus" class="font-semibold text-slate-800">ini</span> akan dihapus permanen dan tidak dapat dikembalikan.
                    </p>
                </div>
            </div>

            <form method="POST" action="catatan.php" id="formHapusCatatan" class="grid grid-cols-2 sm:flex sm:justify-end gap-2.5 pt-2">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="aksi" value="hapus_catatan">
                <input type="hidden" name="id_catatan" id="idCatatanHapus" value="0">
                <button
                    type="button"
                    id="batalModalHapusCatatanBtn"
                    class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-sm font-semibold text-slate-700 transition cursor-pointer">
                    Batal
                </button>
                <button
                    type="submit"
                    class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-sm font-semibold text-white shadow-sm transition cursor-pointer">
                    Ya, Hapus
                </button>
            </form>
        </div>
    </div>

    <!-- Modal Detail Catatan -->
    <div
        id="modalDetailCatatan"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/50 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="detailCatatanJudul">
        <div class="w-full max-w-2xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-4 sm:px-7 pt-5 sm:pt-6 pb-4 border-b border-slate-100 flex items-start justify-between gap-3 sm:gap-4 shrink-0">
                <div class="space-y-2 min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span id="detailCatatanKategori" class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-700">
                            Umum
                        </span>
                        <span id="detailCatatanTanggal" class="inline-flex items-center gap-1.5 text-xs text-slate-400">
                            <i class="fa-regular fa-calendar text-[11px]"></i>
                            <span></span>
                        </span>
                    </div>
                    <h2 id="detailCatatanJudul" class="font-display text-lg sm:text-2xl font-bold text-slate-900 tracking-tight break-words"></h2>
                </div>
                <button
                    type="button"
                    id="closeModalDetailCatatanBtn"
                    aria-label="Tutup detail catatan"
                    class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <div id="detailCatatanIsi" class="rich-content p-4 sm:p-7 overflow-y-auto text-sm sm:text-base text-slate-700 leading-relaxed space-y-3"></div>

            <div class="px-4 sm:px-7 py-4 border-t border-slate-100 bg-slate-50/50 flex flex-col-reverse sm:flex-row sm:items-center justify-between gap-3 shrink-0">
                <div class="grid grid-cols-2 sm:flex items-center gap-2">
                    <button
                        type="button"
                        id="btnEditDariDetail"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs sm:text-sm font-semibold text-slate-700 transition cursor-pointer">
                        <i class="fa-solid fa-pen text-xs"></i>
                        <span>Edit catatan</span>
                    </button>
                    <button
                        type="button"
                        id="btnSalinIsiCatatan"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-600 transition cursor-pointer">
                        <i class="fa-regular fa-copy text-xs"></i>
                        <span id="labelSalinIsi">Salin isi</span>
                    </button>
                </div>
                <button
                    type="button"
                    id="tutupModalDetailCatatanBtn"
                    class="w-full sm:w-auto px-5 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-sm font-semibold text-white transition cursor-pointer">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Tambah / Edit Catatan Baru (Terintegrasi Rich Text Editor) -->
    <div
        id="modalTambahCatatan"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalCatatanTitle">
        <div class="w-full max-w-3xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[94dvh] flex flex-col">
            <div class="px-4 sm:px-7 pt-5 sm:pt-6 pb-4 sm:pb-5 border-b border-slate-100 flex items-start justify-between gap-3 sm:gap-4 shrink-0">
                <div>
                    <h2 id="modalCatatanTitle" class="font-display text-lg sm:text-2xl font-bold text-slate-900 tracking-tight">
                        Tambah catatan baru
                    </h2>
                </div>
                <button
                    type="button"
                    id="closeModalCatatanBtn"
                    aria-label="Tutup modal"
                    class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <form action="catatan.php" method="POST" id="formTambahCatatan" class="flex flex-col overflow-hidden">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="aksi" value="simpan_catatan">
                <input type="hidden" name="id_catatan" id="idCatatanEdit" value="0">

                <div class="p-4 sm:p-7 space-y-4 sm:space-y-5 overflow-y-auto">
                    <div>
                        <label for="judulCatatan" class="block text-xs sm:text-sm font-semibold text-slate-800 mb-1.5 sm:mb-2">
                            Judul Catatan <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            id="judulCatatan"
                            name="judul_catatan"
                            required
                            maxlength="150"
                            placeholder="Masukkan judul catatan"
                            class="w-full px-3.5 sm:px-4 py-2.5 sm:py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                    </div>

                    <div>
                        <label for="selectKategoriFormCatatan" class="block text-xs sm:text-sm font-semibold text-slate-800 mb-1.5 sm:mb-2">
                            Kategori <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <select
                                id="selectKategoriFormCatatan"
                                name="kategori_catatan"
                                required
                                class="appearance-none w-full px-3.5 sm:px-4 pr-10 py-2.5 sm:py-3 rounded-xl border border-slate-200 bg-white text-sm font-medium text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                <option value="" disabled>Pilih kategori</option>
                                <option value="Umum" selected>Umum</option>
                                <option value="Akademik">Akademik</option>
                                <option value="Pengembangan">Pengembangan</option>
                            </select>
                            <i class="fa-solid fa-chevron-down text-xs text-slate-400 pointer-events-none absolute right-4 top-1/2 -translate-y-1/2"></i>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <span class="block text-xs sm:text-sm font-semibold text-slate-800">
                                    Tanggal &amp; Jam
                                </span>
                                <p id="ringkasanWaktuCatatan" class="text-xs text-slate-400 mt-0.5">
                                    Diisi otomatis saat disimpan.
                                </p>
                            </div>
                            <button
                                type="button"
                                id="btnAturTanggalCatatan"
                                aria-controls="wadahTanggalJamCatatan"
                                aria-expanded="false"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-semibold text-slate-700 transition cursor-pointer shrink-0">
                                <i class="fa-regular fa-calendar text-brand-600 text-xs"></i>
                                <span>Atur tanggal</span>
                            </button>
                        </div>

                        <div id="wadahTanggalJamCatatan" class="hidden pt-1">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 sm:gap-4">
                                <div>
                                    <label for="tanggalCatatan" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                        Tanggal
                                    </label>
                                    <div class="relative">
                                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                            <i class="fa-regular fa-calendar text-sm"></i>
                                        </span>
                                        <input
                                            type="date"
                                            id="tanggalCatatan"
                                            name="tanggal"
                                            disabled
                                            value="<?= htmlspecialchars($tanggal_bawaan, ENT_QUOTES, 'UTF-8'); ?>"
                                            class="w-full pl-10 pr-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm text-slate-800 focus:bg-white focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                    </div>
                                </div>

                                <div>
                                    <label for="jamCatatan" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                        Jam
                                    </label>
                                    <div class="relative">
                                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                            <i class="fa-regular fa-clock text-sm"></i>
                                        </span>
                                        <input
                                            type="time"
                                            id="jamCatatan"
                                            name="jam"
                                            disabled
                                            value="<?= htmlspecialchars($jam_bawaan, ENT_QUOTES, 'UTF-8'); ?>"
                                            class="w-full pl-10 pr-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm text-slate-800 focus:bg-white focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="editorRichCatatan" class="block text-xs sm:text-sm font-semibold text-slate-800 mb-1.5 sm:mb-2">
                            Isi Catatan <span class="text-rose-500">*</span>
                        </label>
                        <div class="studitman-editor-wrap">
                            <div id="editorRichCatatan"></div>
                        </div>
                        <input type="hidden" id="isiCatatan" name="isi_catatan" value="">
                        <p id="peringatanIsiCatatan" class="hidden mt-2 px-3.5 py-2.5 rounded-xl border border-amber-200 bg-amber-50 text-xs font-medium text-amber-800" role="alert" aria-live="assertive">
                            Isi catatan belum diisi. Tuliskan konten sebelum menyimpan.
                        </p>
                    </div>
                </div>

                <div class="px-4 sm:px-7 py-4 border-t border-slate-100 bg-white flex flex-col-reverse sm:flex-row sm:items-center justify-between gap-3 shrink-0">
                    <span class="text-xs text-slate-400 text-center sm:text-left">* Wajib diisi</span>
                    <div class="grid grid-cols-2 sm:flex items-center gap-2.5 sm:gap-3">
                        <button
                            type="button"
                            id="batalModalCatatanBtn"
                            class="px-5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-sm font-semibold text-slate-800 transition cursor-pointer">
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="px-6 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-sm font-semibold text-white shadow-sm transition cursor-pointer">
                            Simpan
                        </button>
                    </div>
                </div>
            </form>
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

    <script src="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.min.js"></script>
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

        // Inisialisasi Rich Text Editor (Quill)
        const quillEditor = new Quill('#editorRichCatatan', {
            theme: 'snow',
            placeholder: 'Tulis isi catatan di sini (boleh bold, daftar, heading, atau tautan)...',
            modules: {
                toolbar: [
                    [{
                        header: [1, 2, 3, false]
                    }],
                    ['bold', 'italic', 'underline', 'strike'],
                    [{
                        list: 'ordered'
                    }, {
                        list: 'bullet'
                    }],
                    ['blockquote', 'link'],
                    ['clean']
                ]
            }
        });

        function setKontenRichEditor(isiRaw) {
            const teks = String(isiRaw || '').trim();
            if (!teks) {
                quillEditor.setText('');
                return;
            }
            if (/<\s*[a-z][\s\S]*>/i.test(teks)) {
                quillEditor.clipboard.dangerouslyPasteHTML(teks);
            } else {
                const normal = teks.replace(/\r\n/g, '\n');
                const blok = normal.split(/\n{2,}/);
                const html = blok
                    .map((b) => `<p>${b.replace(/\n/g, '<br>')}</p>`)
                    .join('');
                quillEditor.clipboard.dangerouslyPasteHTML(html);
            }
        }

        function ambilHtmlRichEditor() {
            const plain = quillEditor.getText().trim();
            if (!plain) return '';
            return quillEditor.root.innerHTML;
        }

        // Penyematan lokal per pengguna di browser
        const PIN_STORAGE_KEY = 'studitman_pinned_notes_<?= $id_pengguna; ?>';

        function muatCatatanDisematkan() {
            try {
                const raw = localStorage.getItem(PIN_STORAGE_KEY);
                const arr = raw ? JSON.parse(raw) : [];
                return new Set(Array.isArray(arr) ? arr.map(String) : []);
            } catch (_) {
                return new Set();
            }
        }

        function simpanCatatanDisematkan(setIds) {
            try {
                localStorage.setItem(PIN_STORAGE_KEY, JSON.stringify(Array.from(setIds)));
                return true;
            } catch (_) {}
            return false;
        }

        const pinnedIds = muatCatatanDisematkan();
        const gridDaftarCatatan = document.getElementById('gridDaftarCatatan');
        const notifikasiCatatan = document.getElementById('notifikasiCatatan');
        let timerNotifikasiCatatan = null;

        function tampilkanNotifikasiCatatan(pesan, tipe = 'success') {
            if (!notifikasiCatatan) return;
            notifikasiCatatan.textContent = pesan;
            notifikasiCatatan.className = `px-4 py-3 rounded-xl text-sm border ${
                tipe === 'error'
                    ? 'bg-rose-50 text-rose-800 border-rose-200'
                    : tipe === 'warning'
                        ? 'bg-amber-50 text-amber-800 border-amber-200'
                        : 'bg-emerald-50 text-emerald-800 border-emerald-200'
            }`;
            window.clearTimeout(timerNotifikasiCatatan);
            timerNotifikasiCatatan = window.setTimeout(() => {
                notifikasiCatatan.classList.add('hidden');
            }, 5000);
        }

        function sinkronTampilanPin() {
            if (!gridDaftarCatatan) return;
            const kartuList = Array.from(gridDaftarCatatan.querySelectorAll('[data-detail-catatan]'));
            kartuList.forEach((card) => {
                const idStr = String(card.dataset.id || '');
                const isPinned = pinnedIds.has(idStr);
                const badge = card.querySelector('[data-pin-badge]');
                const btnPin = card.querySelector('[data-pin-catatan]');

                badge?.classList.toggle('hidden', !isPinned);
                badge?.classList.toggle('inline-flex', isPinned);
                btnPin?.classList.toggle('text-amber-600', isPinned);
                btnPin?.classList.toggle('bg-amber-50', isPinned);
                btnPin?.setAttribute('aria-label', isPinned ? 'Lepas sematan catatan' : 'Sematkan catatan');
                btnPin?.setAttribute('title', isPinned ? 'Lepas sematan catatan' : 'Sematkan catatan');
                card.classList.toggle('ring-1', isPinned);
                card.classList.toggle('ring-amber-200', isPinned);
            });

            const tersemat = kartuList.filter((c) => pinnedIds.has(String(c.dataset.id || '')));
            const biasa = kartuList.filter((c) => !pinnedIds.has(String(c.dataset.id || '')));
            [...tersemat, ...biasa].forEach((c) => gridDaftarCatatan.appendChild(c));
        }

        document.querySelectorAll('[data-pin-catatan]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const idStr = String(btn.dataset.id || '');
                if (!idStr) return;
                if (pinnedIds.has(idStr)) {
                    pinnedIds.delete(idStr);
                } else {
                    pinnedIds.add(idStr);
                }
                const disematkan = pinnedIds.has(idStr);
                btn.setAttribute('aria-label', disematkan ? 'Lepas sematan catatan' : 'Sematkan catatan');
                btn.setAttribute('title', disematkan ? 'Lepas sematan catatan' : 'Sematkan catatan');
                const berhasilDisimpan = simpanCatatanDisematkan(pinnedIds);
                sinkronTampilanPin();
                tampilkanNotifikasiCatatan(
                    berhasilDisimpan ?
                    (disematkan ? 'Catatan berhasil disematkan.' : 'Sematan catatan dilepas.') :
                    'Perubahan pin hanya berlaku sementara karena penyimpanan browser tidak tersedia.',
                    berhasilDisimpan ? 'success' : 'warning'
                );
            });
        });

        // Pencarian instan pada halaman aktif + filter kategori & urutan
        const filterCatatanForm = document.getElementById('filterCatatanForm');
        const inputCariCatatan = document.getElementById('inputCariCatatan');
        const btnBersihkanCari = document.getElementById('btnBersihkanCari');
        const selectKategoriCatatan = document.getElementById('selectKategoriCatatan');
        const selectUrutanCatatan = document.getElementById('selectUrutanCatatan');
        const badgeJumlahCatatan = document.getElementById('badgeJumlahCatatan');
        const teksJumlahTampilan = document.getElementById('teksJumlahTampilan');
        const kosongHasilCariLive = document.getElementById('kosongHasilCariLive');
        const totalCatatanServer = <?= (int) $total_catatan; ?>;
        const mulaiDataServer = <?= (int) $mulai_data; ?>;
        const akhirDataServer = <?= (int) $akhir_data; ?>;
        const halamanAktifServer = <?= (int) $halaman_aktif; ?>;
        const totalHalamanServer = <?= (int) $total_halaman; ?>;

        function terapkanPencarianLive() {
            const kataKunci = String(inputCariCatatan?.value || '').trim().toLowerCase();
            btnBersihkanCari?.classList.toggle('hidden', kataKunci === '');

            if (!gridDaftarCatatan) return;
            const kartuList = Array.from(gridDaftarCatatan.querySelectorAll('[data-detail-catatan]'));
            let tampil = 0;

            kartuList.forEach((card) => {
                const teksCari = String(card.dataset.cari || '').toLowerCase();
                const cocok = kataKunci === '' || teksCari.includes(kataKunci);
                card.classList.toggle('hidden', !cocok);
                if (cocok) tampil++;
            });

            kosongHasilCariLive?.classList.toggle('hidden', tampil > 0);
            if (kataKunci === '') {
                if (badgeJumlahCatatan) badgeJumlahCatatan.textContent = `${totalCatatanServer} catatan`;
                if (teksJumlahTampilan) {
                    teksJumlahTampilan.textContent = totalCatatanServer > 0 ?
                        `Menampilkan ${mulaiDataServer}–${akhirDataServer} dari ${totalCatatanServer} catatan (Halaman ${halamanAktifServer} dari ${totalHalamanServer})` :
                        'Menampilkan 0 catatan';
                }
            } else {
                if (badgeJumlahCatatan) badgeJumlahCatatan.textContent = `${tampil} cocok di hal. ${halamanAktifServer}`;
                if (teksJumlahTampilan) {
                    teksJumlahTampilan.textContent = `Menampilkan ${tampil} catatan cocok pada halaman ${halamanAktifServer} (Tekan Enter untuk cari di semua halaman)`;
                }
            }
        }

        inputCariCatatan?.addEventListener('input', terapkanPencarianLive);

        btnBersihkanCari?.addEventListener('click', () => {
            if (!inputCariCatatan) return;
            inputCariCatatan.value = '';
            terapkanPencarianLive();
            inputCariCatatan.focus();
        });

        selectKategoriCatatan?.addEventListener('change', () => filterCatatanForm?.submit());
        selectUrutanCatatan?.addEventListener('change', () => filterCatatanForm?.submit());

        // Modal Konfirmasi Hapus Catatan
        const modalKonfirmasiHapusCatatan = document.getElementById('modalKonfirmasiHapusCatatan');
        const batalModalHapusCatatanBtn = document.getElementById('batalModalHapusCatatanBtn');
        const idCatatanHapus = document.getElementById('idCatatanHapus');
        const judulCatatanHapus = document.getElementById('judulCatatanHapus');

        function bukaModalHapusCatatan(idStr, judulStr) {
            if (!idStr) return;
            if (idCatatanHapus) idCatatanHapus.value = String(idStr);
            if (judulCatatanHapus) {
                const bersih = String(judulStr || '').trim();
                judulCatatanHapus.textContent = bersih !== '' ? `"${bersih}"` : 'ini';
            }
            modalKonfirmasiHapusCatatan?.classList.remove('hidden');
            modalKonfirmasiHapusCatatan?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalHapusCatatan() {
            modalKonfirmasiHapusCatatan?.classList.add('hidden');
            modalKonfirmasiHapusCatatan?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        document.querySelectorAll('[data-hapus-catatan]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                bukaModalHapusCatatan(btn.dataset.id || '', btn.dataset.judul || '');
            });
        });

        batalModalHapusCatatanBtn?.addEventListener('click', tutupModalHapusCatatan);
        modalKonfirmasiHapusCatatan?.addEventListener('click', (e) => {
            if (e.target === modalKonfirmasiHapusCatatan) tutupModalHapusCatatan();
        });

        // Modal Detail Catatan
        const modalDetailCatatan = document.getElementById('modalDetailCatatan');
        const closeModalDetailCatatanBtn = document.getElementById('closeModalDetailCatatanBtn');
        const tutupModalDetailCatatanBtn = document.getElementById('tutupModalDetailCatatanBtn');
        const btnEditDariDetail = document.getElementById('btnEditDariDetail');
        const btnSalinIsiCatatan = document.getElementById('btnSalinIsiCatatan');
        const labelSalinIsi = document.getElementById('labelSalinIsi');
        const detailCatatanJudul = document.getElementById('detailCatatanJudul');
        const detailCatatanKategori = document.getElementById('detailCatatanKategori');
        const detailCatatanTanggal = document.querySelector('#detailCatatanTanggal span');
        const detailCatatanIsi = document.getElementById('detailCatatanIsi');
        let catatanAktifDetail = null;

        function renderIsiDetail(teks) {
            if (!detailCatatanIsi) return;
            detailCatatanIsi.innerHTML = '';
            const normal = String(teks || '').trim();
            if (!normal) return;

            if (/<\s*[a-z][\s\S]*>/i.test(normal)) {
                const temp = document.createElement('div');
                temp.innerHTML = normal;
                temp.querySelectorAll('script, style, iframe, object, embed').forEach((el) => el.remove());
                temp.querySelectorAll('*').forEach((el) => {
                    Array.from(el.attributes).forEach((attr) => {
                        if (/^on/i.test(attr.name)) {
                            el.removeAttribute(attr.name);
                        }
                        if (attr.name === 'href' && !/^(https?:\/\/|mailto:|\/|#)/i.test(attr.value.trim())) {
                            el.removeAttribute('href');
                        }
                    });
                    if (el.tagName === 'A') {
                        el.setAttribute('target', '_blank');
                        el.setAttribute('rel', 'noopener noreferrer');
                    }
                });
                detailCatatanIsi.innerHTML = temp.innerHTML;
            } else {
                const blokParagraf = normal.replace(/\r\n/g, '\n').split(/\n{2,}/);
                blokParagraf.forEach((blok) => {
                    const p = document.createElement('p');
                    p.className = 'whitespace-pre-line';
                    p.textContent = blok.trim();
                    detailCatatanIsi.appendChild(p);
                });
            }
        }

        function bukaModalDetailCatatan(dataset) {
            catatanAktifDetail = {
                ...dataset
            };
            if (detailCatatanJudul) detailCatatanJudul.textContent = dataset.judul || '';
            if (detailCatatanTanggal) detailCatatanTanggal.textContent = dataset.tanggalFmt || '';
            if (labelSalinIsi) labelSalinIsi.textContent = 'Salin isi';

            const kat = dataset.kategori || 'Umum';
            if (detailCatatanKategori) {
                detailCatatanKategori.textContent = kat;
                detailCatatanKategori.className = 'inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold ';
                if (kat === 'Akademik') {
                    detailCatatanKategori.className += 'bg-blue-50 text-brand-700';
                } else if (kat === 'Pengembangan') {
                    detailCatatanKategori.className += 'bg-indigo-50 text-indigo-700';
                } else {
                    detailCatatanKategori.className += 'bg-emerald-50 text-emerald-700';
                }
            }

            renderIsiDetail(dataset.isi || '');
            modalDetailCatatan?.classList.remove('hidden');
            modalDetailCatatan?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalDetailCatatan() {
            modalDetailCatatan?.classList.add('hidden');
            modalDetailCatatan?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        closeModalDetailCatatanBtn?.addEventListener('click', tutupModalDetailCatatan);
        tutupModalDetailCatatanBtn?.addEventListener('click', tutupModalDetailCatatan);
        modalDetailCatatan?.addEventListener('click', (e) => {
            if (e.target === modalDetailCatatan) tutupModalDetailCatatan();
        });

        btnSalinIsiCatatan?.addEventListener('click', async () => {
            const isiTeks = String(catatanAktifDetail?.isiTeks || catatanAktifDetail?.isi || '').replace(/<[^>]+>/g, ' ').trim();
            if (!isiTeks) {
                tampilkanNotifikasiCatatan('Tidak ada isi catatan untuk disalin.', 'warning');
                return;
            }
            try {
                if (!navigator.clipboard?.writeText) {
                    throw new Error('Clipboard tidak tersedia di browser ini.');
                }
                await navigator.clipboard.writeText(isiTeks);
                if (labelSalinIsi) labelSalinIsi.textContent = 'Tersalin';
                tampilkanNotifikasiCatatan('Isi catatan berhasil disalin.');
                setTimeout(() => {
                    if (labelSalinIsi) labelSalinIsi.textContent = 'Salin isi';
                }, 1800);
            } catch (error) {
                tampilkanNotifikasiCatatan(
                    error instanceof Error && error.message.includes('tidak tersedia') ?
                    'Clipboard tidak didukung browser ini. Salin isi catatan secara manual.' :
                    'Clipboard diblokir atau gagal diakses. Izinkan akses clipboard lalu coba lagi.',
                    'error'
                );
            }
        });

        // Modal Tambah / Edit Catatan
        const modalCatatan = document.getElementById('modalTambahCatatan');
        const formTambahCatatan = document.getElementById('formTambahCatatan');
        const openModalCatatanBtn = document.getElementById('openModalCatatanBtn');
        const openModalCatatanEmptyBtn = document.getElementById('openModalCatatanEmptyBtn');
        const closeModalCatatanBtn = document.getElementById('closeModalCatatanBtn');
        const batalModalCatatanBtn = document.getElementById('batalModalCatatanBtn');
        const modalCatatanTitle = document.getElementById('modalCatatanTitle');
        const modalCatatanSubtitle = document.getElementById('modalCatatanSubtitle');
        const idCatatanEdit = document.getElementById('idCatatanEdit');
        const judulCatatan = document.getElementById('judulCatatan');
        const selectKategoriFormCatatan = document.getElementById('selectKategoriFormCatatan');
        const isiCatatan = document.getElementById('isiCatatan');
        const peringatanIsiCatatan = document.getElementById('peringatanIsiCatatan');
        const tanggalCatatan = document.getElementById('tanggalCatatan');
        const jamCatatan = document.getElementById('jamCatatan');
        const btnAturTanggalCatatan = document.getElementById('btnAturTanggalCatatan');
        const wadahTanggalJamCatatan = document.getElementById('wadahTanggalJamCatatan');
        const ringkasanWaktuCatatan = document.getElementById('ringkasanWaktuCatatan');

        formTambahCatatan?.addEventListener('submit', (e) => {
            const htmlHasil = ambilHtmlRichEditor();
            if (isiCatatan) isiCatatan.value = htmlHasil;
            if (!htmlHasil) {
                e.preventDefault();
                peringatanIsiCatatan?.classList.remove('hidden');
                quillEditor.focus();
            } else {
                peringatanIsiCatatan?.classList.add('hidden');
            }
        });
        quillEditor.on('text-change', () => {
            if (ambilHtmlRichEditor()) {
                peringatanIsiCatatan?.classList.add('hidden');
            }
        });

        function perbaruiRingkasanWaktu() {
            if (!ringkasanWaktuCatatan) return;
            const tgl = (tanggalCatatan?.value || '').trim();
            const jm = (jamCatatan?.value || '').trim();
            if (wadahTanggalJamCatatan && !wadahTanggalJamCatatan.classList.contains('hidden')) {
                ringkasanWaktuCatatan.textContent = `${tgl || 'Otomatis'} · ${jm || 'Otomatis'}`;
            } else {
                ringkasanWaktuCatatan.textContent = 'Diisi otomatis saat disimpan.';
            }
        }

        function setVisibilitasTanggalJam(tampilkan) {
            wadahTanggalJamCatatan?.classList.toggle('hidden', !tampilkan);
            if (tanggalCatatan) tanggalCatatan.disabled = !tampilkan;
            if (jamCatatan) jamCatatan.disabled = !tampilkan;
            if (btnAturTanggalCatatan) {
                btnAturTanggalCatatan.setAttribute('aria-expanded', String(tampilkan));
                btnAturTanggalCatatan.innerHTML = tampilkan ?
                    '<i class="fa-solid fa-xmark text-slate-500 text-xs"></i><span>Sembunyikan</span>' :
                    '<i class="fa-regular fa-calendar text-brand-600 text-xs"></i><span>Atur tanggal</span>';
            }
            perbaruiRingkasanWaktu();
        }

        btnAturTanggalCatatan?.addEventListener('click', () => {
            const sedangTersembunyi = wadahTanggalJamCatatan?.classList.contains('hidden') ?? true;
            setVisibilitasTanggalJam(sedangTersembunyi);
            if (sedangTersembunyi) {
                tanggalCatatan?.focus();
            }
        });

        tanggalCatatan?.addEventListener('change', perbaruiRingkasanWaktu);
        jamCatatan?.addEventListener('change', perbaruiRingkasanWaktu);

        function setWaktuOtomatisJikaKosong() {
            const sekarang = new Date();
            const tahun = sekarang.getFullYear();
            const bulan = String(sekarang.getMonth() + 1).padStart(2, '0');
            const hari = String(sekarang.getDate()).padStart(2, '0');
            const jam = String(sekarang.getHours()).padStart(2, '0');
            const menit = String(sekarang.getMinutes()).padStart(2, '0');

            if (tanggalCatatan && !tanggalCatatan.value) {
                tanggalCatatan.value = `${tahun}-${bulan}-${hari}`;
            }
            if (jamCatatan && !jamCatatan.value) {
                jamCatatan.value = `${jam}:${menit}`;
            }
        }

        function bukaModalCatatanBaru() {
            if (modalCatatanTitle) modalCatatanTitle.textContent = 'Tambah catatan baru';
            if (modalCatatanSubtitle) modalCatatanSubtitle.textContent = 'Simpan ide atau materi kuliah dalam satu catatan.';
            if (idCatatanEdit) idCatatanEdit.value = '0';
            if (judulCatatan) judulCatatan.value = '';
            if (isiCatatan) isiCatatan.value = '';
            setKontenRichEditor('');

            const sekarang = new Date();
            const tahun = sekarang.getFullYear();
            const bulan = String(sekarang.getMonth() + 1).padStart(2, '0');
            const hari = String(sekarang.getDate()).padStart(2, '0');
            const jam = String(sekarang.getHours()).padStart(2, '0');
            const menit = String(sekarang.getMinutes()).padStart(2, '0');
            if (tanggalCatatan) tanggalCatatan.value = `${tahun}-${bulan}-${hari}`;
            if (jamCatatan) jamCatatan.value = `${jam}:${menit}`;

            if (selectKategoriFormCatatan) selectKategoriFormCatatan.value = 'Umum';
            setVisibilitasTanggalJam(false);

            modalCatatan?.classList.remove('hidden');
            modalCatatan?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
            setTimeout(() => judulCatatan?.focus(), 50);
        }

        function bukaModalEditCatatan(dataset) {
            if (modalCatatanTitle) modalCatatanTitle.textContent = 'Edit catatan';
            if (modalCatatanSubtitle) modalCatatanSubtitle.textContent = 'Perbarui judul, kategori, atau isi catatan.';
            if (idCatatanEdit) idCatatanEdit.value = dataset.id || '0';
            if (judulCatatan) judulCatatan.value = dataset.judul || '';
            const isiRaw = dataset.isi || '';
            if (isiCatatan) isiCatatan.value = isiRaw;
            setKontenRichEditor(isiRaw);
            if (tanggalCatatan && dataset.tanggal) tanggalCatatan.value = dataset.tanggal;
            if (jamCatatan && dataset.jam) jamCatatan.value = dataset.jam;
            setWaktuOtomatisJikaKosong();

            const targetKat = dataset.kategori || 'Umum';
            if (selectKategoriFormCatatan) {
                selectKategoriFormCatatan.value = ['Umum', 'Akademik', 'Pengembangan'].includes(targetKat) ?
                    targetKat :
                    'Umum';
            }
            setVisibilitasTanggalJam(false);

            modalCatatan?.classList.remove('hidden');
            modalCatatan?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalCatatan() {
            modalCatatan?.classList.add('hidden');
            modalCatatan?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        openModalCatatanBtn?.addEventListener('click', bukaModalCatatanBaru);
        openModalCatatanEmptyBtn?.addEventListener('click', bukaModalCatatanBaru);
        closeModalCatatanBtn?.addEventListener('click', tutupModalCatatan);
        batalModalCatatanBtn?.addEventListener('click', tutupModalCatatan);

        modalCatatan?.addEventListener('click', (e) => {
            if (e.target === modalCatatan) tutupModalCatatan();
        });

        document.querySelectorAll('[data-edit-catatan]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                bukaModalEditCatatan(btn.dataset);
            });
        });

        document.querySelectorAll('[data-detail-catatan]').forEach((card) => {
            card.addEventListener('click', (e) => {
                if (e.target.closest('[data-edit-catatan], [data-hapus-catatan], [data-pin-catatan], form, button')) return;
                bukaModalDetailCatatan(card.dataset);
            });
            card.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    if (e.target.closest('[data-edit-catatan], [data-hapus-catatan], [data-pin-catatan], form, button')) return;
                    e.preventDefault();
                    bukaModalDetailCatatan(card.dataset);
                }
            });
        });

        btnEditDariDetail?.addEventListener('click', () => {
            if (!catatanAktifDetail) return;
            const dataSalinan = {
                ...catatanAktifDetail
            };
            tutupModalDetailCatatan();
            bukaModalEditCatatan(dataSalinan);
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
                else if (modalCatatan && !modalCatatan.classList.contains('hidden')) tutupModalCatatan();
                else if (modalDetailCatatan && !modalDetailCatatan.classList.contains('hidden')) tutupModalDetailCatatan();
                else if (modalKonfirmasiHapusCatatan && !modalKonfirmasiHapusCatatan.classList.contains('hidden')) tutupModalHapusCatatan();
            }
        });

        document.querySelectorAll('form').forEach((form) => {
            if (form.method.toLowerCase() !== 'post') return;
            form.addEventListener('submit', (e) => {
                if (e.defaultPrevented) return;
                const submitButton = e.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
                if (!submitButton || submitButton.disabled) return;
                const label = (submitButton.textContent || '').trim().toLowerCase();
                const loadingText = label.includes('hapus') ? 'Menghapus...' :
                    (label.includes('simpan') || label.includes('perubahan') ? 'Menyimpan...' : 'Mengirim...');
                submitButton.disabled = true;
                submitButton.setAttribute('aria-busy', 'true');
                submitButton.classList.add('opacity-70', 'cursor-wait');
                submitButton.innerHTML = `<i class="fa-solid fa-spinner fa-spin mr-2" aria-hidden="true"></i><span>${loadingText}</span>`;
            });
        });

        sinkronTampilanPin();

        <?php if ($id_buka_awal > 0): ?>
            const targetAwal = document.querySelector('[data-detail-catatan][data-id="<?= $id_buka_awal; ?>"]');
            if (targetAwal) bukaModalDetailCatatan(targetAwal.dataset);
        <?php elseif ($buka_modal_otomatis): ?>
            bukaModalCatatanBaru();
        <?php endif; ?>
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