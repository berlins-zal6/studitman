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

if (empty($_SESSION['csrf_bantuan_token'])) {
    $_SESSION['csrf_bantuan_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_bantuan_token'];

$pesan_alert = '';
$tipe_alert  = 'info';

$kategori_valid = [
    'Umum',
    'Transaksi & Saldo',
    'Perkuliahan & Tugas',
    'Catatan',
    'Bug / Kendala Akun',
];

function normalisasi_posisi_foto_bantuan(?string $pos_str): string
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

function normalisasi_zoom_foto_bantuan(float|int|string $zoom_val): float
{
    $z = (float) $zoom_val;
    if ($z < 1.0 || $z > 3.0) {
        return 1.0;
    }
    return round($z, 2);
}

function format_waktu_bantuan(?string $datetime_str): string
{
    if ($datetime_str === null || trim($datetime_str) === '') {
        return '-';
    }
    $ts = strtotime($datetime_str);
    if ($ts === false) {
        return '-';
    }
    return format_tanggal_id_bersama($datetime_str) . ' WITA';
}

/**
 * Mengurai nilai kolom gambar_bantuan (mendukung JSON array nama file maupun string nama file tunggal).
 *
 * @return array<int, string>
 */
function parse_daftar_gambar_bantuan(?string $raw_val): array
{
    $raw_str = trim((string) $raw_val);
    if ($raw_str === '') {
        return [];
    }

    if (str_starts_with($raw_str, '[')) {
        $decoded = json_decode($raw_str, true);
        if (is_array($decoded)) {
            $hasil = [];
            foreach ($decoded as $item) {
                $bersih = basename((string) $item);
                if ($bersih !== '' && $bersih !== '.' && $bersih !== '..') {
                    $hasil[] = $bersih;
                }
            }
            return array_values(array_unique($hasil));
        }
    }

    $bersih = basename($raw_str);
    if ($bersih !== '' && $bersih !== '.' && $bersih !== '..') {
        return [$bersih];
    }

    return [];
}

/**
 * @param array<int, string> $daftar_file
 */
function encode_daftar_gambar_bantuan(array $daftar_file): ?string
{
    $bersih_list = [];
    foreach ($daftar_file as $f) {
        $b = basename((string) $f);
        if ($b !== '' && $b !== '.' && $b !== '..') {
            $bersih_list[] = $b;
        }
    }
    $bersih_list = array_values(array_unique($bersih_list));
    if (empty($bersih_list)) {
        return null;
    }
    return json_encode($bersih_list, JSON_UNESCAPED_SLASHES);
}

function hapus_file_gambar_bantuan(?string $nama_file): void
{
    $bersih = basename((string) $nama_file);
    if ($bersih === '' || $bersih === '.' || $bersih === '..') {
        return;
    }
    $path = __DIR__ . '/../unggah/bantuan/' . $bersih;
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Memproses satu atau banyak file gambar dengan total gabungan maksimal 10 MB.
 *
 * @return array<int, string>
 */
function proses_upload_banyak_gambar_bantuan(string $field_name, int $id_pengguna, ?string &$error_msg): array
{
    $error_msg = null;
    if (!isset($_FILES[$field_name])) {
        return [];
    }

    $file_bag = $_FILES[$field_name];
    $items = [];

    if (is_array($file_bag['name'] ?? null)) {
        $jumlah = count($file_bag['name']);
        for ($i = 0; $i < $jumlah; $i++) {
            $err = (int) ($file_bag['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $items[] = [
                'name'     => (string) ($file_bag['name'][$i] ?? ''),
                'type'     => (string) ($file_bag['type'][$i] ?? ''),
                'tmp_name' => (string) ($file_bag['tmp_name'][$i] ?? ''),
                'error'    => $err,
                'size'     => (int) ($file_bag['size'][$i] ?? 0),
            ];
        }
    } else {
        $err = (int) ($file_bag['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_NO_FILE) {
            $items[] = [
                'name'     => (string) ($file_bag['name'] ?? ''),
                'type'     => (string) ($file_bag['type'] ?? ''),
                'tmp_name' => (string) ($file_bag['tmp_name'] ?? ''),
                'error'    => $err,
                'size'     => (int) ($file_bag['size'] ?? 0),
            ];
        }
    }

    if (empty($items)) {
        return [];
    }

    $max_total_size = 10 * 1024 * 1024; // Total gabungan semua gambar maksimal 10 MB
    $total_ukuran   = 0;

    foreach ($items as $f) {
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $error_msg = ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE)
                ? 'Salah satu file melebihi batas ukuran unggah yang diterima server. Kurangi ukuran file lalu coba lagi.'
                : 'Unggahan lampiran gagal diproses server. Pilih ulang file lalu coba lagi.';
            return [];
        }
        if ($f['size'] <= 0) {
            $error_msg = 'Salah satu file gambar kosong atau tidak valid.';
            return [];
        }
        $total_ukuran += $f['size'];
    }

    if ($total_ukuran > $max_total_size) {
        $error_msg = 'Total ukuran semua gambar lampiran maksimal 10 MB.';
        return [];
    }

    $ext_map = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    $dir_upload = __DIR__ . '/../unggah/bantuan';
    if (!is_dir($dir_upload)) {
        @mkdir($dir_upload, 0775, true);
    }

    $tersimpan = [];
    foreach ($items as $idx => $f) {
        $info_img = @getimagesize($f['tmp_name']);
        $mime     = $info_img['mime'] ?? '';
        if (!isset($ext_map[$mime])) {
            $error_msg = 'Format gambar harus JPG, PNG, atau WEBP.';
            break;
        }

        $nama_unik = 'bantuan_' . $id_pengguna . '_' . date('YmdHis') . '_' . $idx . '_' . bin2hex(random_bytes(4)) . '.' . $ext_map[$mime];
        $tujuan    = $dir_upload . '/' . $nama_unik;

        if (!move_uploaded_file($f['tmp_name'], $tujuan)) {
            $error_msg = 'Gagal menyimpan salah satu file gambar ke server.';
            break;
        }

        $tersimpan[] = $nama_unik;
    }

    if ($error_msg !== null && !empty($tersimpan)) {
        foreach ($tersimpan as $sudah_masuk) {
            hapus_file_gambar_bantuan($sudah_masuk);
        }
        return [];
    }

    return $tersimpan;
}

/**
 * @return array<int, array{nama: string, url: string}>
 */
function daftar_url_gambar_bantuan(?string $raw_val): array
{
    $hasil = [];
    foreach (parse_daftar_gambar_bantuan($raw_val) as $bersih) {
        if (is_file(__DIR__ . '/../unggah/bantuan/' . $bersih)) {
            $hasil[] = [
                'nama' => $bersih,
                'url'  => '../unggah/bantuan/' . rawurlencode($bersih),
            ];
        }
    }
    return $hasil;
}

// Proses CRUD POST: Create, Update, Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi       = trim((string) ($_POST['aksi'] ?? ''));
    $token_post = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrf_token, $token_post)) {
        $pesan_alert = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
        $tipe_alert  = 'error';
    } elseif ($aksi === 'kirim_pesan_bantuan') {
        $subjek    = mb_substr(trim((string) ($_POST['subjek'] ?? '')), 0, 120, 'UTF-8');
        $kategori  = mb_substr(trim((string) ($_POST['kategori'] ?? 'Umum')), 0, 60, 'UTF-8');
        $isi_pesan = mb_substr(trim((string) ($_POST['pesan'] ?? '')), 0, 2000, 'UTF-8');

        if (!in_array($kategori, $kategori_valid, true)) {
            $kategori = 'Umum';
        }

        $err_upload = null;
        $files_baru = proses_upload_banyak_gambar_bantuan('gambar_bantuan', $id_pengguna, $err_upload);

        if ($err_upload !== null) {
            $pesan_alert = $err_upload;
            $tipe_alert  = 'warning';
        } elseif ($subjek === '' || $isi_pesan === '') {
            foreach ($files_baru as $fb) {
                hapus_file_gambar_bantuan($fb);
            }
            $pesan_alert = 'Mohon isi subjek dan pesan bantuan terlebih dahulu.';
            $tipe_alert  = 'warning';
        } else {
            $gambar_db_json = encode_daftar_gambar_bantuan($files_baru);
            $waktu_sekarang = date('Y-m-d H:i:s');

            $detail_error = '';
            $stmt_ins = mysqli_prepare(
                $koneksi,
                "INSERT INTO pesan_bantuan (id_pengguna, subjek, kategori, pesan, gambar_bantuan, status_pesan, dibuat_pada)
                 VALUES (?, ?, ?, ?, ?, 'terkirim', ?)"
            );

            if ($stmt_ins) {
                mysqli_stmt_bind_param(
                    $stmt_ins,
                    'isssss',
                    $id_pengguna,
                    $subjek,
                    $kategori,
                    $isi_pesan,
                    $gambar_db_json,
                    $waktu_sekarang
                );
                if (mysqli_stmt_execute($stmt_ins)) {
                    mysqli_stmt_close($stmt_ins);
                    header("Location: bantuan.php?status_bantuan=terkirim");
                    exit;
                }
                $detail_error = mysqli_stmt_error($stmt_ins);
                mysqli_stmt_close($stmt_ins);
            } else {
                $detail_error = mysqli_error($koneksi);
            }

            foreach ($files_baru as $fb) {
                hapus_file_gambar_bantuan($fb);
            }
            error_log('Gagal menyimpan pesan bantuan untuk pengguna ' . $id_pengguna . ': ' . $detail_error);
            $pesan_alert = 'Pesan belum berhasil dikirim. Silakan coba beberapa saat lagi.';
            $tipe_alert  = 'error';
        }
    } elseif ($aksi === 'edit_pesan_bantuan') {
        $id_pesan     = (int) ($_POST['id_pesan'] ?? 0);
        $subjek       = mb_substr(trim((string) ($_POST['subjek'] ?? '')), 0, 120, 'UTF-8');
        $kategori     = mb_substr(trim((string) ($_POST['kategori'] ?? 'Umum')), 0, 60, 'UTF-8');
        $isi_pesan    = mb_substr(trim((string) ($_POST['pesan'] ?? '')), 0, 2000, 'UTF-8');
        $hapus_semua  = !empty($_POST['hapus_semua_gambar']);
        $hapus_satuan = $_POST['hapus_gambar_satuan'] ?? [];
        if (!is_array($hapus_satuan)) {
            $hapus_satuan = [];
        }
        $hapus_satuan_set = array_flip(array_map(static fn($x) => basename((string) $x), $hapus_satuan));

        if (!in_array($kategori, $kategori_valid, true)) {
            $kategori = 'Umum';
        }

        $stmt_cek = mysqli_prepare(
            $koneksi,
            "SELECT id_pesan, gambar_bantuan
             FROM pesan_bantuan
             WHERE id_pesan = ? AND id_pengguna = ?
             LIMIT 1"
        );
        $row_lama = null;
        if ($stmt_cek && $id_pesan > 0) {
            mysqli_stmt_bind_param($stmt_cek, 'ii', $id_pesan, $id_pengguna);
            mysqli_stmt_execute($stmt_cek);
            $res_cek  = mysqli_stmt_get_result($stmt_cek);
            $row_lama = mysqli_fetch_assoc($res_cek);
            mysqli_stmt_close($stmt_cek);
        }

        if (!$row_lama) {
            $pesan_alert = 'Pesan bantuan tidak ditemukan atau bukan milik akun Anda.';
            $tipe_alert  = 'error';
        } elseif ($subjek === '' || $isi_pesan === '') {
            $pesan_alert = 'Subjek dan isi pesan tidak boleh kosong.';
            $tipe_alert  = 'warning';
        } else {
            $err_upload  = null;
            $gambar_baru = proses_upload_banyak_gambar_bantuan('gambar_bantuan', $id_pengguna, $err_upload);

            if ($err_upload !== null) {
                $pesan_alert = $err_upload;
                $tipe_alert  = 'warning';
            } else {
                $gambar_lama_list     = parse_daftar_gambar_bantuan($row_lama['gambar_bantuan'] ?? null);
                $gambar_dipertahankan = [];
                $gambar_dihapus       = [];

                foreach ($gambar_lama_list as $gl) {
                    if ($hapus_semua || isset($hapus_satuan_set[$gl])) {
                        $gambar_dihapus[] = $gl;
                    } else {
                        $gambar_dipertahankan[] = $gl;
                    }
                }

                $gambar_final_list = array_values(array_unique(array_merge($gambar_dipertahankan, $gambar_baru)));
                $gambar_final_json = encode_daftar_gambar_bantuan($gambar_final_list);

                $diperbarui_pada = date('Y-m-d H:i:s');
                $stmt_upd = mysqli_prepare(
                    $koneksi,
                    "UPDATE pesan_bantuan
                     SET subjek = ?, kategori = ?, pesan = ?, gambar_bantuan = ?, diperbarui_pada = ?
                     WHERE id_pesan = ? AND id_pengguna = ?"
                );
                if ($stmt_upd) {
                    mysqli_stmt_bind_param(
                        $stmt_upd,
                        'sssssii',
                        $subjek,
                        $kategori,
                        $isi_pesan,
                        $gambar_final_json,
                        $diperbarui_pada,
                        $id_pesan,
                        $id_pengguna
                    );
                    if (mysqli_stmt_execute($stmt_upd)) {
                        mysqli_stmt_close($stmt_upd);
                        foreach ($gambar_dihapus as $gd) {
                            hapus_file_gambar_bantuan($gd);
                        }
                        header("Location: bantuan.php?status_bantuan=diperbarui");
                        exit;
                    }
                    mysqli_stmt_close($stmt_upd);
                }

                foreach ($gambar_baru as $gb) {
                    hapus_file_gambar_bantuan($gb);
                }
                $pesan_alert = 'Gagal memperbarui pesan bantuan.';
                $tipe_alert  = 'error';
            }
        }
    } elseif ($aksi === 'hapus_pesan_bantuan') {
        $id_pesan = (int) ($_POST['id_pesan'] ?? 0);

        $stmt_ambil = mysqli_prepare(
            $koneksi,
            "SELECT gambar_bantuan
             FROM pesan_bantuan
             WHERE id_pesan = ? AND id_pengguna = ?
             LIMIT 1"
        );
        $row_hapus = null;
        if ($stmt_ambil && $id_pesan > 0) {
            mysqli_stmt_bind_param($stmt_ambil, 'ii', $id_pesan, $id_pengguna);
            mysqli_stmt_execute($stmt_ambil);
            $res_ambil = mysqli_stmt_get_result($stmt_ambil);
            $row_hapus = mysqli_fetch_assoc($res_ambil);
            mysqli_stmt_close($stmt_ambil);
        }

        if ($row_hapus) {
            $gambar_terhapus = parse_daftar_gambar_bantuan($row_hapus['gambar_bantuan'] ?? null);
            $stmt_del = mysqli_prepare(
                $koneksi,
                "DELETE FROM pesan_bantuan WHERE id_pesan = ? AND id_pengguna = ?"
            );
            if ($stmt_del) {
                mysqli_stmt_bind_param($stmt_del, 'ii', $id_pesan, $id_pengguna);
                $ok = mysqli_stmt_execute($stmt_del);
                mysqli_stmt_close($stmt_del);

                if ($ok) {
                    foreach ($gambar_terhapus as $gt) {
                        hapus_file_gambar_bantuan($gt);
                    }
                    header("Location: bantuan.php?status_bantuan=dihapus");
                    exit;
                }
            }
            $pesan_alert = 'Gagal menghapus pesan bantuan.';
            $tipe_alert  = 'error';
        } else {
            $pesan_alert = 'Pesan bantuan tidak ditemukan.';
            $tipe_alert  = 'warning';
        }
    }
}

$status_param = (string) ($_GET['status_bantuan'] ?? '');
if ($status_param === 'terkirim') {
    $pesan_alert = 'Pesan bantuan berhasil dikirim. Kamu dapat melihat status balasannya di riwayat pesan.';
    $tipe_alert  = 'success';
} elseif ($status_param === 'diperbarui') {
    $pesan_alert = 'Pesan bantuan berhasil diperbarui.';
    $tipe_alert  = 'success';
} elseif ($status_param === 'dihapus') {
    $pesan_alert = 'Pesan bantuan berhasil dihapus.';
    $tipe_alert  = 'success';
}

// Ambil jumlah notifikasi belum dibaca secara aman
$jumlah_notif_belum_dibaca = 0;
try {
    $stmt_notif = mysqli_prepare(
        $koneksi,
        "SELECT COUNT(*) AS jml
         FROM notifikasi
         WHERE id_pengguna = ? AND dibaca = 0"
    );
    if ($stmt_notif) {
        mysqli_stmt_bind_param($stmt_notif, 'i', $id_pengguna);
        if (mysqli_stmt_execute($stmt_notif)) {
            $res_notif = mysqli_stmt_get_result($stmt_notif);
            $row_notif = $res_notif ? mysqli_fetch_assoc($res_notif) : null;
            if ($row_notif) {
                $jumlah_notif_belum_dibaca = (int) ($row_notif['jml'] ?? 0);
            }
        }
        mysqli_stmt_close($stmt_notif);
    }
} catch (Throwable $e) {
    $jumlah_notif_belum_dibaca = 0;
}
$jumlah_notif_belum_dibaca = hitung_notifikasi_belum_dibaca($koneksi, $id_pengguna);

// Ambil data profil pengguna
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
$posisi_foto = normalisasi_posisi_foto_bantuan((string) ($_SESSION['foto_profil_pos_' . $id_pengguna] ?? '50% 50%'));
$zoom_foto   = normalisasi_zoom_foto_bantuan($_SESSION['foto_profil_zoom_' . $id_pengguna] ?? 1.0);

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

// READ: Ambil riwayat pesan bantuan milik pengguna saat ini
$riwayat_pesan = [];
$stmt_riwayat = mysqli_prepare(
    $koneksi,
    "SELECT id_pesan, subjek, kategori, pesan, gambar_bantuan, status_pesan, balasan_admin, dibuat_pada, diperbarui_pada
     FROM pesan_bantuan
     WHERE id_pengguna = ?
     ORDER BY dibuat_pada DESC, id_pesan DESC
     LIMIT 20"
);
if ($stmt_riwayat) {
    mysqli_stmt_bind_param($stmt_riwayat, 'i', $id_pengguna);
    mysqli_stmt_execute($stmt_riwayat);
    $res_riwayat = mysqli_stmt_get_result($stmt_riwayat);
    while ($row_p = mysqli_fetch_assoc($res_riwayat)) {
        $row_p['daftar_gambar'] = daftar_url_gambar_bantuan($row_p['gambar_bantuan'] ?? null);
        $riwayat_pesan[] = $row_p;
    }
    mysqli_stmt_close($stmt_riwayat);
}

$daftar_faq = [
    [
        'tanya' => 'Bagaimana cara mencatat uang masuk dan keluar di Beranda?',
        'jawab' => 'Klik tombol "Tambah transaksi" di bagian atas Beranda, pilih jenis transaksi (Uang masuk atau Uang keluar), isi nominal, lalu klik Simpan. Saldo dan riwayat transaksi akan otomatis terbarui.',
    ],
    [
        'tanya' => 'Mengapa jadwal kuliah hari ini tidak muncul di widget?',
        'jawab' => 'Pastikan mata kuliah sudah ditambahkan pada menu Perkuliahan -> Daftar Mata Kuliah dengan hari yang sesuai jadwal kuliahmu serta zona waktu WITA.',
    ],
    [
        'tanya' => 'Bagaimana cara menandai tugas aktif sudah selesai?',
        'jawab' => 'Pada widget Tugas aktif di Beranda atau halaman Daftar Tugas, klik tombol "Selesai" di samping tugas terkait agar statusnya berubah menjadi selesai.',
    ],
    [
        'tanya' => 'Apakah saya bisa mengedit, menghapus, atau melampirkan banyak gambar pada pesan ke admin?',
        'jawab' => 'Ya. Kamu dapat menarik/seret atau memilih lebih dari 1 gambar (JPG, PNG, WEBP, total semua gambar maks. 10 MB) saat mengirim atau mengedit pesan lewat tombol pesan di pojok kanan bawah, serta menghapus pesan yang sudah dikirim pada bagian Riwayat Pesan Bantuan.',
    ],
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bantuan - Studitman</title>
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

<body class="bg-slate-50 text-slate-900 min-h-screen overflow-x-hidden">
    <div class="min-h-screen lg:flex">

        <div id="sidebarOverlay" class="fixed inset-0 bg-slate-900/40 z-30 hidden lg:hidden"></div>

        <!-- Sidebar -->
        <aside id="sidebar" class="fixed inset-y-0 left-0 z-40 w-64 max-w-[82vw] lg:max-w-none h-dvh bg-white border-r border-slate-200/80 flex flex-col justify-between overflow-y-auto transform -translate-x-full lg:translate-x-0 transition-transform duration-200 ease-out shrink-0">
            <div>
                <div class="h-16 px-6 border-b border-slate-100 flex items-center justify-between shrink-0">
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
                    <button id="closeSidebarBtn" class="lg:hidden text-slate-400 hover:text-slate-600 p-1.5 rounded-lg" aria-label="Tutup menu">
                        <i class="fa-solid fa-xmark text-lg"></i>
                    </button>
                </div>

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
                                <a href="catatan.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
                                    <i class="fa-solid fa-book"></i>
                                    <span>Catatan</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </nav>
            </div>

            <div class="p-4 border-t border-slate-100 space-y-1 text-sm shrink-0">
                <a href="profil.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
                    <i class="fa-solid fa-user w-4 text-center text-slate-400"></i>
                    <span>Profil</span>
                </a>
                <a href="bantuan.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl bg-brand-50 text-brand-700 font-semibold">
                    <i class="fa-solid fa-circle-question w-4 text-center text-brand-600"></i>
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
                        <span class="font-semibold text-slate-800">Bantuan &amp; FAQ</span>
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
                            <div
                                aria-disabled="true"
                                class="flex items-center justify-between gap-2 px-3.5 py-2 text-slate-400 cursor-not-allowed select-none pointer-events-none">
                                <span>Pengaturan</span>
                                <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-100 text-slate-500">Segera hadir</span>
                            </div>
                            <a href="../autentikasi/keluar.php" class="block px-3.5 py-2 text-rose-600 hover:bg-rose-50">Keluar</a>
                        </div>
                    </div>
                </div>
            </header>

            <main class="flex-1 px-4 sm:px-8 py-7 pb-24 max-w-6xl w-full mx-auto space-y-7">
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
                        <button type="button" onclick="this.parentElement.remove()" class="text-current/70 hover:text-current shrink-0 p-1" aria-label="Tutup pesan">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                <?php endif; ?>

                <div>
                    <h1 class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900">
                        Pusat Bantuan
                    </h1>
                    <p class="text-sm text-slate-500 mt-1">
                        Temukan jawaban cepat lewat FAQ atau chat Admin.
                    </p>
                </div>

                <!-- FAQ -->
                <section class="rounded-2xl bg-white border border-slate-200/80 p-5 sm:p-6 shadow-2xs space-y-4">
                    <div>
                        <h2 class="font-display text-lg font-bold text-slate-900">Pertanyaan yang Sering Diajukan (FAQ)</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Klik pertanyaan untuk melihat jawaban singkat.</p>
                    </div>

                    <div class="space-y-2.5">
                        <?php foreach ($daftar_faq as $i => $item): ?>
                            <div class="rounded-xl border border-slate-200/80 bg-slate-50/40 overflow-hidden">
                                <button
                                    type="button"
                                    onclick="toggleFaq(<?= $i; ?>)"
                                    class="w-full px-4 py-3.5 text-left flex items-center justify-between gap-3 hover:bg-slate-50 transition cursor-pointer">
                                    <span class="text-sm font-semibold text-slate-800">
                                        <?= htmlspecialchars($item['tanya'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                    <i id="faqIcon<?= $i; ?>" class="fa-solid fa-chevron-down text-xs text-slate-400 shrink-0 transition-transform"></i>
                                </button>
                                <div id="faqBody<?= $i; ?>" class="hidden px-4 pb-3.5 text-xs sm:text-sm text-slate-600 leading-relaxed border-t border-slate-100 pt-2.5">
                                    <?= htmlspecialchars($item['jawab'], ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- READ, UPDATE, DELETE: Riwayat Pesan Terkirim -->
                <section class="rounded-2xl bg-white border border-slate-200/80 p-5 sm:p-6 shadow-2xs space-y-4">
                    <div>
                        <h2 class="font-display text-base sm:text-lg font-bold text-slate-900">Riwayat Pesan Bantuan Anda</h2>
                        <p class="text-xs text-slate-400">Kelola pesan yang sudah dikirim (lihat gambar, edit, atau hapus).</p>
                    </div>

                    <?php if (!empty($riwayat_pesan)): ?>
                        <div class="space-y-3">
                            <?php foreach ($riwayat_pesan as $rp): ?>
                                <?php
                                $st = (string) ($rp['status_pesan'] ?? 'terkirim');
                                $badge_st = match ($st) {
                                    'dibalas' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'dibaca'  => 'bg-blue-50 text-blue-700 border-blue-200',
                                    default   => 'bg-amber-50 text-amber-700 border-amber-200',
                                };
                                $daftar_img = $rp['daftar_gambar'] ?? [];
                                $payload_edit = json_encode([
                                    'id_pesan'      => (int) $rp['id_pesan'],
                                    'subjek'        => (string) $rp['subjek'],
                                    'kategori'      => (string) $rp['kategori'],
                                    'pesan'         => (string) $rp['pesan'],
                                    'daftar_gambar' => $daftar_img,
                                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
                                ?>
                                <div class="p-4 rounded-xl border border-slate-100 bg-slate-50/50 space-y-2.5">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex items-center gap-2 min-w-0 flex-wrap">
                                            <span class="text-sm font-bold text-slate-900 truncate">
                                                <?= htmlspecialchars((string) $rp['subjek'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                            <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[11px] font-medium text-slate-600">
                                                <?= htmlspecialchars((string) $rp['kategori'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                            <span class="px-2.5 py-0.5 rounded-full border text-[11px] font-semibold capitalize <?= $badge_st; ?>">
                                                <?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </div>

                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <button
                                                type="button"
                                                onclick='bukaModalEditPesan(<?= $payload_edit; ?>)'
                                                class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition cursor-pointer">
                                                <i class="fa-regular fa-pen-to-square mr-1"></i>Edit
                                            </button>

                                            <button
                                                type="button"
                                                data-konfirmasi-hapus-pesan
                                                data-id-pesan="<?= (int) $rp['id_pesan']; ?>"
                                                data-subjek-pesan="<?= htmlspecialchars((string) $rp['subjek'], ENT_QUOTES, 'UTF-8'); ?>"
                                                class="px-2.5 py-1 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-xs font-semibold text-rose-700 transition cursor-pointer">
                                                <i class="fa-regular fa-trash-can mr-1"></i>Hapus
                                            </button>
                                        </div>
                                    </div>

                                    <p class="text-xs sm:text-sm text-slate-700 whitespace-pre-line">
                                        <?= htmlspecialchars((string) $rp['pesan'], ENT_QUOTES, 'UTF-8'); ?>
                                    </p>

                                    <?php if (!empty($daftar_img)): ?>
                                        <div class="pt-1 flex flex-wrap gap-2.5">
                                            <?php foreach ($daftar_img as $img_item): ?>
                                                <a href="<?= htmlspecialchars((string) $img_item['url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="inline-block group">
                                                    <img
                                                        src="<?= htmlspecialchars((string) $img_item['url'], ENT_QUOTES, 'UTF-8'); ?>"
                                                        alt="Lampiran <?= htmlspecialchars((string) $rp['subjek'], ENT_QUOTES, 'UTF-8'); ?>"
                                                        class="h-32 w-32 rounded-xl border border-slate-200 bg-white object-cover group-hover:opacity-95 transition">
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($rp['balasan_admin'])): ?>
                                        <div class="p-3 rounded-lg bg-emerald-50/70 border border-emerald-200/70 text-xs text-emerald-900">
                                            <span class="font-bold">Balasan Admin:</span>
                                            <?= htmlspecialchars((string) $rp['balasan_admin'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    <?php endif; ?>

                                    <p class="text-[11px] text-slate-400">
                                        Dikirim: <?= htmlspecialchars(format_waktu_bantuan((string) $rp['dibuat_pada']), ENT_QUOTES, 'UTF-8'); ?>
                                        <?php if (!empty($rp['diperbarui_pada'])): ?>
                                            &middot; Diperbarui: <?= htmlspecialchars(format_waktu_bantuan((string) $rp['diperbarui_pada']), ENT_QUOTES, 'UTF-8'); ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="p-6 rounded-xl bg-slate-50 border border-slate-100 text-center text-xs text-slate-500">
                            Belum ada pesan bantuan yang dikirim.
                        </div>
                    <?php endif; ?>
                </section>
            </main>
        </div>
    </div>

    <!-- Widget Tombol Pesan Pojok Kanan Bawah -->
    <button
        type="button"
        id="btnWidgetPesan"
        aria-label="Kirim pesan bantuan"
        title="Kirim Pesan Bantuan"
        class="fixed bottom-20 lg:bottom-6 right-6 z-30 inline-flex items-center gap-2.5 px-4 sm:px-5 py-3.5 rounded-full bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold shadow-lg shadow-brand-600/30 hover:shadow-xl hover:-translate-y-0.5 transition cursor-pointer">
        <i class="fa-solid fa-comment-dots text-base"></i>
        <span class="hidden sm:inline">Pesan Bantuan</span>
    </button>

    <!-- Modal Kirim Pesan Bantuan -->
    <div
        id="modalKirimPesan"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalKirimPesanTitle">
        <div class="w-full max-w-lg bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-3 shrink-0">
                <div>
                    <h2 id="modalKirimPesanTitle" class="font-display text-lg font-bold text-slate-900">
                        Kirim Pesan Bantuan
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Pesan tersimpan di riwayat dan dapat dibalas oleh admin.
                    </p>
                </div>
                <button
                    type="button"
                    id="closeModalKirimPesanBtn"
                    aria-label="Tutup modal kirim pesan"
                    class="w-9 h-9 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <form id="formKirimBantuan" action="bantuan.php" method="POST" enctype="multipart/form-data" class="p-6 space-y-4 overflow-y-auto">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="aksi" value="kirim_pesan_bantuan">

                <div>
                    <label for="kategoriBantuan" class="block text-xs sm:text-sm font-semibold text-slate-800 mb-1.5">
                        Kategori
                    </label>
                    <select
                        id="kategoriBantuan"
                        name="kategori"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600">
                        <?php foreach ($kategori_valid as $kat): ?>
                            <option value="<?= htmlspecialchars($kat, ENT_QUOTES, 'UTF-8'); ?>">
                                <?= htmlspecialchars($kat, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="subjekBantuan" class="block text-xs sm:text-sm font-semibold text-slate-800 mb-1.5">
                        Subjek <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        id="subjekBantuan"
                        name="subjek"
                        maxlength="120"
                        required
                        placeholder="Contoh: Kendala sinkronisasi jadwal kuliah"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600">
                </div>

                <div>
                    <label for="pesanBantuan" class="block text-xs sm:text-sm font-semibold text-slate-800 mb-1.5">
                        Pesan <span class="text-rose-500">*</span>
                    </label>
                    <textarea
                        id="pesanBantuan"
                        name="pesan"
                        rows="4"
                        maxlength="2000"
                        required
                        placeholder="Jelaskan pertanyaan atau kendala yang kamu alami..."
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 resize-none"></textarea>
                </div>

                <div>
                    <label for="gambarBantuan" class="block text-xs sm:text-sm font-semibold text-slate-800 mb-1.5">
                        Lampiran Gambar
                    </label>

                    <div
                        id="dropzoneCreate"
                        tabindex="0"
                        role="button"
                        aria-label="Tarik dan seret gambar ke sini atau klik untuk memilih gambar"
                        class="rounded-2xl border-2 border-dashed border-slate-300 hover:border-brand-500 bg-slate-50/70 hover:bg-brand-50/40 p-5 text-center transition cursor-pointer select-none">
                        <input
                            type="file"
                            id="gambarBantuan"
                            name="gambar_bantuan[]"
                            multiple
                            accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                            class="sr-only">
                        <div class="w-10 h-10 rounded-xl bg-brand-50 text-brand-600 border border-brand-100 flex items-center justify-center mx-auto mb-2">
                            <i class="fa-solid fa-cloud-arrow-up text-base"></i>
                        </div>
                        <p class="text-xs sm:text-sm font-semibold text-slate-800">
                            Tarik &amp; seret gambar ke sini, atau <span class="text-brand-600 underline">pilih dari perangkat</span>
                        </p>
                        <p class="text-[11px] text-slate-400 mt-1">
                            Bisa pilih lebih dari 1 gambar &middot; Format JPG, PNG, WEBP &middot; Total semua gambar maks. 10 MB.
                        </p>
                    </div>

                    <p id="ringkasanLampiranCreate" class="hidden mt-2 text-xs text-slate-500" role="status" aria-live="polite"></p>
                    <div id="wrapPratinjauCreate" class="hidden mt-3 grid grid-cols-2 sm:grid-cols-3 gap-2.5"></div>
                    <div id="alertClientKirim" class="hidden px-3.5 py-3 rounded-xl text-xs border bg-amber-50 text-amber-800 border-amber-200" role="alert" aria-live="assertive"></div>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2.5 border-t border-slate-100">
                    <button
                        type="button"
                        id="batalModalKirimPesanBtn"
                        class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-xs font-semibold text-white shadow-sm transition cursor-pointer">
                        <i class="fa-solid fa-paper-plane text-xs"></i>
                        <span>Kirim Pesan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Pesan Bantuan -->
    <div
        id="modalEditPesan"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalEditPesanTitle">
        <div class="w-full max-w-lg bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-3 shrink-0">
                <h2 id="modalEditPesanTitle" class="font-display text-lg font-bold text-slate-900">
                    Edit Pesan Bantuan
                </h2>
                <button
                    type="button"
                    id="closeModalEditPesanBtn"
                    aria-label="Tutup modal edit pesan"
                    class="w-9 h-9 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <form id="formEditBantuan" action="bantuan.php" method="POST" enctype="multipart/form-data" class="p-6 space-y-4 overflow-y-auto">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="aksi" value="edit_pesan_bantuan">
                <input type="hidden" name="id_pesan" id="editIdPesan" value="">

                <div>
                    <label for="editKategoriPesan" class="block text-xs font-semibold text-slate-700 mb-1.5">
                        Kategori
                    </label>
                    <select
                        id="editKategoriPesan"
                        name="kategori"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600">
                        <?php foreach ($kategori_valid as $kat): ?>
                            <option value="<?= htmlspecialchars($kat, ENT_QUOTES, 'UTF-8'); ?>">
                                <?= htmlspecialchars($kat, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="editSubjekPesan" class="block text-xs font-semibold text-slate-700 mb-1.5">
                        Subjek <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        id="editSubjekPesan"
                        name="subjek"
                        maxlength="120"
                        required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:border-brand-600">
                </div>

                <div>
                    <label for="editIsiPesan" class="block text-xs font-semibold text-slate-700 mb-1.5">
                        Pesan <span class="text-rose-500">*</span>
                    </label>
                    <textarea
                        id="editIsiPesan"
                        name="pesan"
                        rows="4"
                        maxlength="2000"
                        required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:border-brand-600 resize-none"></textarea>
                </div>

                <div id="wrapGambarLamaEdit" class="hidden space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold text-slate-700">Gambar Saat Ini</p>
                        <label class="inline-flex items-center gap-1.5 text-xs text-rose-600 font-medium cursor-pointer">
                            <input type="checkbox" name="hapus_semua_gambar" value="1" id="chkHapusSemuaGambar" class="rounded border-slate-300 text-rose-600">
                            <span>Hapus semua</span>
                        </label>
                    </div>
                    <div id="listGambarLamaEdit" class="grid grid-cols-3 gap-2.5"></div>
                </div>

                <div>
                    <label for="editGambarBantuan" class="block text-xs font-semibold text-slate-700 mb-1.5">
                        Tambah Gambar Baru (Opsional, Bisa Lebih dari 1)
                    </label>

                    <div
                        id="dropzoneEdit"
                        tabindex="0"
                        role="button"
                        aria-label="Tarik dan seret gambar baru ke sini atau klik untuk memilih gambar"
                        class="rounded-2xl border-2 border-dashed border-slate-300 hover:border-brand-500 bg-slate-50/70 hover:bg-brand-50/40 p-4 text-center transition cursor-pointer select-none">
                        <input
                            type="file"
                            id="editGambarBantuan"
                            name="gambar_bantuan[]"
                            multiple
                            accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                            class="sr-only">
                        <p class="text-xs font-semibold text-slate-800">
                            Tarik &amp; seret gambar ke sini, atau <span class="text-brand-600 underline">pilih gambar</span>
                        </p>
                        <p class="text-[11px] text-slate-400 mt-1">
                            JPG, PNG, WEBP &middot; Total semua gambar maks. 10 MB.
                        </p>
                    </div>

                    <p id="ringkasanLampiranEdit" class="hidden mt-2 text-xs text-slate-500" role="status" aria-live="polite"></p>
                    <div id="wrapPratinjauEdit" class="hidden mt-3 grid grid-cols-3 gap-2.5"></div>
                    <div id="alertClientEdit" class="hidden px-3.5 py-3 rounded-xl text-xs border bg-amber-50 text-amber-800 border-amber-200" role="alert" aria-live="assertive"></div>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2.5 border-t border-slate-100">
                    <button
                        type="button"
                        id="batalModalEditPesanBtn"
                        class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="px-5 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-xs font-semibold text-white cursor-pointer">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Konfirmasi Hapus Pesan Bantuan -->
    <div
        id="modalKonfirmasiHapusPesan"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalKonfirmasiHapusPesanTitle">
        <div class="w-full max-w-md bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden p-5 sm:p-6 space-y-5">
            <div class="flex items-start gap-3.5">
                <div class="w-11 h-11 rounded-2xl bg-rose-50 border border-rose-200/80 text-rose-600 flex items-center justify-center shrink-0 text-base">
                    <i class="fa-regular fa-trash-can"></i>
                </div>
                <div>
                    <h3 id="modalKonfirmasiHapusPesanTitle" class="font-display text-lg font-bold text-slate-900">
                        Hapus pesan bantuan?
                    </h3>
                    <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                        Pesan <strong id="labelSubjekHapusPesan" class="text-slate-800"></strong> beserta lampirannya akan <strong class="text-rose-600">dihapus permanen</strong> dari database.
                    </p>
                </div>
            </div>

            <form method="POST" action="bantuan.php" id="formKonfirmasiHapusPesan" class="flex items-center justify-end gap-2.5 pt-2">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="aksi" value="hapus_pesan_bantuan">
                <input type="hidden" name="id_pesan" id="inputIdPesanHapus" value="">

                <button
                    type="button"
                    id="btnBatalKonfirmasiHapusPesan"
                    class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition cursor-pointer">
                    Batal
                </button>
                <button
                    type="submit"
                    class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold shadow-sm transition cursor-pointer">
                    Ya, Hapus
                </button>
            </form>
        </div>
    </div>

    <script>
        const MAX_TOTAL_UKURAN_FILE = 10 * 1024 * 1024; // Total gabungan semua gambar maksimal 10 MB
        const TIPE_GAMBAR_IZIN = ['image/jpeg', 'image/png', 'image/webp'];

        const sidebar = document.getElementById('sidebar');
        const sidebarOverlay = document.getElementById('sidebarOverlay');
        const openSidebarBtn = document.getElementById('openSidebarBtn');
        const closeSidebarBtn = document.getElementById('closeSidebarBtn');

        openSidebarBtn?.addEventListener('click', () => {
            sidebar?.classList.remove('-translate-x-full');
            sidebarOverlay?.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        });

        function closeSidebar() {
            sidebar?.classList.add('-translate-x-full');
            sidebarOverlay?.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        closeSidebarBtn?.addEventListener('click', closeSidebar);
        sidebarOverlay?.addEventListener('click', closeSidebar);

        function toggleSubmenu(submenuId, chevronId) {
            const submenu = document.getElementById(submenuId);
            const chevron = document.getElementById(chevronId);
            submenu?.classList.toggle('hidden');
            chevron?.classList.toggle('rotate-180');
        }

        function toggleFaq(index) {
            const body = document.getElementById(`faqBody${index}`);
            const icon = document.getElementById(`faqIcon${index}`);
            body?.classList.toggle('hidden');
            icon?.classList.toggle('rotate-180');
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

        function formatUkuranMb(bytes) {
            return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
        }

        /**
         * Mengelola antrean multi-file + drag & drop + pratinjau dengan batas total 10 MB.
         */
        function buatPengelolaLampiran({
            dropzoneEl,
            inputEl,
            previewEl,
            summaryEl,
            onError
        }) {
            let dt = new DataTransfer();

            function hitungTotalByte(fileArray) {
                return fileArray.reduce((sum, f) => sum + (f.size || 0), 0);
            }

            function sinkronInput() {
                if (!inputEl) return;
                inputEl.files = dt.files;
            }

            function renderPratinjau() {
                const totalByte = hitungTotalByte(Array.from(dt.files));
                if (summaryEl) {
                    summaryEl.textContent = dt.files.length > 0 ?
                        `${dt.files.length} file dipilih · ${formatUkuranMb(totalByte)} / 10 MB` :
                        '';
                    summaryEl.classList.toggle('hidden', dt.files.length === 0);
                }
                if (!previewEl) return;
                previewEl.innerHTML = '';

                if (dt.files.length === 0) {
                    previewEl.classList.add('hidden');
                    return;
                }

                previewEl.classList.remove('hidden');

                Array.from(dt.files).forEach((file, idx) => {
                    const card = document.createElement('div');
                    card.className = 'relative rounded-xl border border-slate-200 bg-white p-1.5 shadow-2xs';

                    const img = document.createElement('img');
                    img.alt = file.name;
                    img.className = 'w-full h-24 object-cover rounded-lg bg-slate-50';

                    const reader = new FileReader();
                    reader.onload = (ev) => {
                        img.src = String(ev.target?.result || '');
                    };
                    reader.readAsDataURL(file);

                    const btnHapus = document.createElement('button');
                    btnHapus.type = 'button';
                    btnHapus.title = 'Hapus gambar ini';
                    btnHapus.className = 'absolute top-2 right-2 w-6 h-6 rounded-full bg-slate-900/75 hover:bg-rose-600 text-white text-[11px] flex items-center justify-center transition cursor-pointer';
                    btnHapus.innerHTML = '<i class="fa-solid fa-xmark"></i>';
                    btnHapus.addEventListener('click', (e) => {
                        e.stopPropagation();
                        hapusIndeks(idx);
                    });

                    const caption = document.createElement('p');
                    caption.className = 'mt-1 text-[10px] text-slate-500 truncate px-0.5';
                    caption.textContent = `${file.name} (${formatUkuranMb(file.size)})`;

                    card.appendChild(img);
                    card.appendChild(btnHapus);
                    card.appendChild(caption);
                    previewEl.appendChild(card);
                });
            }

            function hapusIndeks(targetIdx) {
                const nextDt = new DataTransfer();
                Array.from(dt.files).forEach((f, i) => {
                    if (i !== targetIdx) {
                        nextDt.items.add(f);
                    }
                });
                dt = nextDt;
                sinkronInput();
                renderPratinjau();
            }

            function tambahFileList(fileList) {
                if (!fileList || fileList.length === 0) return;

                const kandidat = Array.from(dt.files);
                const ditambahkan = [];
                const ditolakUkuran = [];
                const formatTidakValid = [];

                for (const file of Array.from(fileList)) {
                    if (!TIPE_GAMBAR_IZIN.includes(file.type)) {
                        formatTidakValid.push(file.name);
                        continue;
                    }
                    if (file.size <= 0) {
                        formatTidakValid.push(`${file.name} (file kosong/tidak valid)`);
                        continue;
                    }

                    const sudahAda = kandidat.some(
                        (existing) => existing.name === file.name && existing.size === file.size && existing.lastModified === file.lastModified
                    );
                    if (sudahAda) {
                        continue;
                    }

                    if (hitungTotalByte(kandidat) + file.size > MAX_TOTAL_UKURAN_FILE) {
                        ditolakUkuran.push(file.name);
                        continue;
                    }

                    kandidat.push(file);
                    ditambahkan.push(file.name);
                }

                if (ditambahkan.length || ditolakUkuran.length || formatTidakValid.length) {
                    onError?.({
                        ditambahkan,
                        ditolakUkuran,
                        formatTidakValid,
                    });
                }

                const nextDt = new DataTransfer();
                kandidat.forEach((f) => nextDt.items.add(f));
                dt = nextDt;

                sinkronInput();
                renderPratinjau();
            }

            function reset() {
                dt = new DataTransfer();
                sinkronInput();
                renderPratinjau();
            }

            dropzoneEl?.addEventListener('click', (e) => {
                if (e.target === inputEl) return;
                inputEl?.click();
            });

            dropzoneEl?.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    inputEl?.click();
                }
            });

            inputEl?.addEventListener('change', () => {
                if (inputEl.files && inputEl.files.length > 0) {
                    tambahFileList(inputEl.files);
                }
            });

            ['dragenter', 'dragover'].forEach((evtName) => {
                dropzoneEl?.addEventListener(evtName, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzoneEl.classList.add('border-brand-600', 'bg-brand-50/70');
                });
            });

            ['dragleave', 'drop'].forEach((evtName) => {
                dropzoneEl?.addEventListener(evtName, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzoneEl.classList.remove('border-brand-600', 'bg-brand-50/70');
                });
            });

            dropzoneEl?.addEventListener('drop', (e) => {
                const dropped = e.dataTransfer?.files;
                if (dropped && dropped.length > 0) {
                    tambahFileList(dropped);
                }
            });

            return {
                reset
            };
        }

        function tampilkanPeringatanClient(detail) {
            const modalEditAktif = modalEditPesan && !modalEditPesan.classList.contains('hidden');
            const alertEl = document.getElementById(modalEditAktif ? 'alertClientEdit' : 'alertClientKirim');
            if (!alertEl || !detail) return;

            const pesan = typeof detail === 'string' ? detail : [
                detail.ditambahkan?.length ? `Berhasil ditambahkan: ${detail.ditambahkan.join(', ')}.` : '',
                detail.ditolakUkuran?.length ? `Ditolak karena total ukuran akan melebihi 10 MB: ${detail.ditolakUkuran.join(', ')}.` : '',
                detail.formatTidakValid?.length ? `Format tidak sesuai (hanya JPG, PNG, atau WEBP) atau file kosong: ${detail.formatTidakValid.join(', ')}.` : '',
            ].filter(Boolean).join(' ');
            if (!pesan) return;

            alertEl.textContent = '';
            const icon = document.createElement('i');
            icon.className = 'fa-solid fa-triangle-exclamation mr-2';
            const text = document.createElement('span');
            text.textContent = pesan;
            alertEl.append(icon, text);
            alertEl.classList.remove('hidden');
        }

        const pengelolaCreate = buatPengelolaLampiran({
            dropzoneEl: document.getElementById('dropzoneCreate'),
            inputEl: document.getElementById('gambarBantuan'),
            previewEl: document.getElementById('wrapPratinjauCreate'),
            summaryEl: document.getElementById('ringkasanLampiranCreate'),
            onError: tampilkanPeringatanClient,
        });

        const pengelolaEdit = buatPengelolaLampiran({
            dropzoneEl: document.getElementById('dropzoneEdit'),
            inputEl: document.getElementById('editGambarBantuan'),
            previewEl: document.getElementById('wrapPratinjauEdit'),
            summaryEl: document.getElementById('ringkasanLampiranEdit'),
            onError: tampilkanPeringatanClient,
        });

        // Modal Kirim Pesan Bantuan (dipicu oleh widget pojok kanan bawah)
        const modalKirimPesan = document.getElementById('modalKirimPesan');
        const btnWidgetPesan = document.getElementById('btnWidgetPesan');
        const closeModalKirimPesanBtn = document.getElementById('closeModalKirimPesanBtn');
        const batalModalKirimPesanBtn = document.getElementById('batalModalKirimPesanBtn');

        function bukaModalKirimPesan() {
            modalKirimPesan?.classList.remove('hidden');
            modalKirimPesan?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
            setTimeout(() => document.getElementById('subjekBantuan')?.focus(), 50);
        }

        function tutupModalKirimPesan() {
            modalKirimPesan?.classList.add('hidden');
            modalKirimPesan?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        btnWidgetPesan?.addEventListener('click', bukaModalKirimPesan);
        closeModalKirimPesanBtn?.addEventListener('click', tutupModalKirimPesan);
        batalModalKirimPesanBtn?.addEventListener('click', tutupModalKirimPesan);
        modalKirimPesan?.addEventListener('click', (e) => {
            if (e.target === modalKirimPesan) tutupModalKirimPesan();
        });

        // Modal Edit Pesan
        const modalEditPesan = document.getElementById('modalEditPesan');
        const closeModalEditPesanBtn = document.getElementById('closeModalEditPesanBtn');
        const batalModalEditPesanBtn = document.getElementById('batalModalEditPesanBtn');

        function bukaModalEditPesan(data) {
            document.getElementById('editIdPesan').value = data.id_pesan;
            document.getElementById('editKategoriPesan').value = data.kategori || 'Umum';
            document.getElementById('editSubjekPesan').value = data.subjek || '';
            document.getElementById('editIsiPesan').value = data.pesan || '';
            document.getElementById('chkHapusSemuaGambar').checked = false;
            pengelolaEdit.reset();

            const wrapLama = document.getElementById('wrapGambarLamaEdit');
            const listLama = document.getElementById('listGambarLamaEdit');
            listLama.innerHTML = '';

            const daftarLama = Array.isArray(data.daftar_gambar) ? data.daftar_gambar : [];
            if (daftarLama.length > 0) {
                daftarLama.forEach((item) => {
                    const box = document.createElement('label');
                    box.className = 'block rounded-xl border border-slate-200 bg-slate-50 p-1.5 cursor-pointer';
                    box.innerHTML = `
                        <img src="${item.url}" alt="${item.nama}" class="w-full h-20 object-cover rounded-lg bg-white">
                        <span class="mt-1.5 flex items-center gap-1.5 text-[11px] text-rose-600 font-medium">
                            <input type="checkbox" name="hapus_gambar_satuan[]" value="${item.nama}" class="rounded border-slate-300 text-rose-600">
                            <span>Hapus</span>
                        </span>
                    `;
                    listLama.appendChild(box);
                });
                wrapLama.classList.remove('hidden');
            } else {
                wrapLama.classList.add('hidden');
            }

            modalEditPesan?.classList.remove('hidden');
            modalEditPesan?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalEditPesan() {
            modalEditPesan?.classList.add('hidden');
            modalEditPesan?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
            pengelolaEdit.reset();
        }

        closeModalEditPesanBtn?.addEventListener('click', tutupModalEditPesan);
        batalModalEditPesanBtn?.addEventListener('click', tutupModalEditPesan);
        modalEditPesan?.addEventListener('click', (e) => {
            if (e.target === modalEditPesan) tutupModalEditPesan();
        });

        // Modal Konfirmasi Hapus Pesan Bantuan
        const modalKonfirmasiHapusPesan = document.getElementById('modalKonfirmasiHapusPesan');
        const labelSubjekHapusPesan = document.getElementById('labelSubjekHapusPesan');
        const inputIdPesanHapus = document.getElementById('inputIdPesanHapus');
        const btnBatalKonfirmasiHapusPesan = document.getElementById('btnBatalKonfirmasiHapusPesan');

        function bukaModalKonfirmasiHapusPesan(idPesan, subjekPesan) {
            if (inputIdPesanHapus) inputIdPesanHapus.value = String(idPesan);
            if (labelSubjekHapusPesan) {
                labelSubjekHapusPesan.textContent = subjekPesan ? `"${subjekPesan}"` : 'ini';
            }
            modalKonfirmasiHapusPesan?.classList.remove('hidden');
            modalKonfirmasiHapusPesan?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalKonfirmasiHapusPesan() {
            modalKonfirmasiHapusPesan?.classList.add('hidden');
            modalKonfirmasiHapusPesan?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        document.querySelectorAll('[data-konfirmasi-hapus-pesan]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idPesan = btn.getAttribute('data-id-pesan') || '';
                const subjekPesan = btn.getAttribute('data-subjek-pesan') || '';
                if (!idPesan) return;
                bukaModalKonfirmasiHapusPesan(idPesan, subjekPesan);
            });
        });

        btnBatalKonfirmasiHapusPesan?.addEventListener('click', tutupModalKonfirmasiHapusPesan);
        modalKonfirmasiHapusPesan?.addEventListener('click', (e) => {
            if (e.target === modalKonfirmasiHapusPesan) tutupModalKonfirmasiHapusPesan();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                if (modalKonfirmasiHapusPesan && !modalKonfirmasiHapusPesan.classList.contains('hidden')) {
                    tutupModalKonfirmasiHapusPesan();
                } else if (modalKirimPesan && !modalKirimPesan.classList.contains('hidden')) {
                    tutupModalKirimPesan();
                } else if (modalEditPesan && !modalEditPesan.classList.contains('hidden')) {
                    tutupModalEditPesan();
                }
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