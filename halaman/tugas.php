<?php
date_default_timezone_set('Asia/Makassar');
session_start();

require_once __DIR__ . '/../konfigurasi/koneksi.php';
require_once __DIR__ . '/notifikasi_bersama.php';

if (!isset($_SESSION['id_pengguna'])) {
    header("Location: ../autentikasi/login.php");
    exit;
}

$id_pengguna = (int) $_SESSION['id_pengguna'];

function normalisasi_posisi_foto_tgs(?string $pos_str): string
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

function normalisasi_zoom_foto_tgs(float|int|string $zoom_val): float
{
    $z = (float) $zoom_val;
    if ($z < 1.0 || $z > 3.0) {
        return 1.0;
    }
    return round($z, 2);
}

function folder_unggah_tugas(): string
{
    return __DIR__ . '/../unggah/tugas';
}

function url_gambar_keterangan_tugas(?string $nama_file): string
{
    $bersih = basename(trim((string) $nama_file));
    if ($bersih === '' || $bersih === '.' || $bersih === '..') {
        return '';
    }
    if (is_file(folder_unggah_tugas() . '/' . $bersih)) {
        return '../unggah/tugas/' . rawurlencode($bersih);
    }
    return '';
}

function hapus_file_keterangan_tugas(?string $nama_file): void
{
    $bersih = basename(trim((string) $nama_file));
    if ($bersih === '' || $bersih === '.' || $bersih === '..') {
        return;
    }
    $path = folder_unggah_tugas() . '/' . $bersih;
    if (is_file($path)) {
        @unlink($path);
    }
}

function proses_unggah_gambar_tugas(array $file_arr, string &$error_msg): ?string
{
    $error_msg = '';
    $err_code  = (int) ($file_arr['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($err_code === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($err_code !== UPLOAD_ERR_OK) {
        $error_msg = 'Gagal mengunggah gambar keterangan tugas (kode error: ' . $err_code . ').';
        return null;
    }

    $tmp_name  = (string) ($file_arr['tmp_name'] ?? '');
    $ukuran    = (int) ($file_arr['size'] ?? 0);
    $maks_byte = 2 * 1024 * 1024; // 2 MB

    if ($ukuran <= 0 || $ukuran > $maks_byte) {
        $error_msg = 'Ukuran gambar keterangan tugas maksimal 2 MB.';
        return null;
    }

    if (!is_uploaded_file($tmp_name)) {
        $error_msg = 'File unggahan tidak valid.';
        return null;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = $finfo ? (string) finfo_file($finfo, $tmp_name) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $izinkan_mime = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    if (!isset($izinkan_mime[$mime])) {
        $error_msg = 'Format gambar harus JPG, PNG, WEBP, atau GIF.';
        return null;
    }

    $dir_tujuan = folder_unggah_tugas();
    if (!is_dir($dir_tujuan) && !@mkdir($dir_tujuan, 0775, true)) {
        $error_msg = 'Folder penyimpanan gambar tugas tidak dapat dibuat.';
        return null;
    }

    $ekstensi  = $izinkan_mime[$mime];
    $nama_baru = 'tgs_' . bin2hex(random_bytes(10)) . '.' . $ekstensi;
    $tujuan    = $dir_tujuan . '/' . $nama_baru;

    if (!move_uploaded_file($tmp_name, $tujuan)) {
        $error_msg = 'Gagal memindahkan file gambar ke folder unggahan.';
        return null;
    }

    return $nama_baru;
}

// Pastikan tabel riwayat penyelesaian tugas tersedia untuk deteksi otomatis rajin/terlambat
@mysqli_query(
    $koneksi,
    "CREATE TABLE IF NOT EXISTS riwayat_penyelesaian_tugas (
        id_riwayat INT AUTO_INCREMENT PRIMARY KEY,
        id_pengguna INT NOT NULL,
        nama_mata_kuliah VARCHAR(150) NOT NULL,
        deskripsi_tugas TEXT NULL,
        tipe_tugas VARCHAR(20) NOT NULL DEFAULT 'mandiri',
        tenggat_waktu DATETIME NULL,
        waktu_selesai DATETIME NOT NULL,
        status_ketepatan VARCHAR(20) NOT NULL DEFAULT 'tepat_waktu',
        selisih_detik INT NOT NULL DEFAULT 0,
        INDEX idx_riwayat_pengguna (id_pengguna, waktu_selesai)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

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

$is_admin = (mb_strtolower(trim((string) $peran_pengguna), 'UTF-8') === 'admin');
$posisi_foto = normalisasi_posisi_foto_tgs((string) ($_SESSION['foto_profil_pos_' . $id_pengguna] ?? '50% 50%'));
$zoom_foto   = normalisasi_zoom_foto_tgs($_SESSION['foto_profil_zoom_' . $id_pengguna] ?? 1.0);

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

// CSRF Token
if (empty($_SESSION['csrf_tugas_token'])) {
    $_SESSION['csrf_tugas_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_tugas_token'];
$undo_tugas_key = 'undo_tugas_' . $id_pengguna;
$undo_tugas_aktif = $_SESSION[$undo_tugas_key] ?? null;
if (is_array($undo_tugas_aktif) && (int) ($undo_tugas_aktif['kedaluwarsa'] ?? 0) <= time()) {
    $gambar_kedaluwarsa = trim((string) ($undo_tugas_aktif['tugas']['gambar_keterangan_tugas'] ?? ''));
    if ($gambar_kedaluwarsa !== '') {
        hapus_file_keterangan_tugas($gambar_kedaluwarsa);
    }
    unset($_SESSION[$undo_tugas_key]);
    $undo_tugas_aktif = null;
}

// Ambil daftar mata kuliah milik pengguna dari tabel data_mata_kuliah
$daftar_mk = [];
$stmt_mk = mysqli_prepare(
    $koneksi,
    "SELECT id_data_mata_kuliah, kode_mata_kuliah, nama_mata_kuliah, hari, jam_mulai, jam_selesai,
            tautan_grup_wa, tautan_lms, tautan_grup_kelompok
     FROM data_mata_kuliah
     WHERE id_pengguna = ?
     ORDER BY nama_mata_kuliah ASC, id_data_mata_kuliah ASC"
);

if ($stmt_mk) {
    mysqli_stmt_bind_param($stmt_mk, 'i', $id_pengguna);
    mysqli_stmt_execute($stmt_mk);
    $res_mk = mysqli_stmt_get_result($stmt_mk);
    while ($row_mk = mysqli_fetch_assoc($res_mk)) {
        $nama_mk = trim((string) ($row_mk['nama_mata_kuliah'] ?? ''));
        if ($nama_mk === '') {
            continue;
        }
        $link_kel_otomatis = trim((string) ($row_mk['tautan_grup_kelompok'] ?? ''));
        if ($link_kel_otomatis === '') {
            $link_kel_otomatis = trim((string) ($row_mk['tautan_grup_wa'] ?? ''));
        }
        if ($link_kel_otomatis === '') {
            $link_kel_otomatis = trim((string) ($row_mk['tautan_lms'] ?? ''));
        }

        $row_mk['link_kelompok_otomatis'] = $link_kel_otomatis;
        $row_mk['nama_grup_otomatis']     = 'Kelompok ' . $nama_mk;
        $daftar_mk[] = $row_mk;
    }
    mysqli_stmt_close($stmt_mk);
}

$map_mk_by_nama = [];
foreach ($daftar_mk as $mk_entry) {
    $map_mk_by_nama[mb_strtolower((string) $mk_entry['nama_mata_kuliah'], 'UTF-8')] = $mk_entry;
}

// Ambil pesan flash sekali pakai (pola Post/Redirect/Get)
$pesan_alert = (string) ($_SESSION['flash_tugas_pesan'] ?? '');
$tipe_alert  = (string) ($_SESSION['flash_tugas_tipe'] ?? 'info');
unset($_SESSION['flash_tugas_pesan'], $_SESSION['flash_tugas_tipe']);

// Proses aksi POST
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $aksi       = trim((string) ($_POST['aksi'] ?? ''));
    $token_post = (string) ($_POST['csrf_token'] ?? '');

    $flash_pesan = 'Permintaan tidak dikenali.';
    $flash_tipe  = 'info';

    if (!hash_equals($csrf_token, $token_post)) {
        $flash_pesan = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
        $flash_tipe  = 'error';
    } elseif ($aksi === 'urungkan_selesai') {
        $undo = $_SESSION[$undo_tugas_key] ?? null;
        if (!is_array($undo) || (int) ($undo['kedaluwarsa'] ?? 0) <= time() || !is_array($undo['tugas'] ?? null)) {
            $flash_pesan = 'Waktu untuk mengurungkan tindakan sudah berakhir.';
            $flash_tipe = 'error';
            unset($_SESSION[$undo_tugas_key]);
        } else {
            $tugas_restore = $undo['tugas'];
            $id_restore = (int) ($tugas_restore['id_tugas'] ?? 0);
            $id_riwayat_restore = (int) ($undo['id_riwayat'] ?? 0);
            $id_pengguna_restore = $id_pengguna;
            $nama_mk_restore = (string) ($tugas_restore['nama_mata_kuliah'] ?? '');
            $prioritas_restore = (string) ($tugas_restore['prioritas'] ?? '');
            $deskripsi_restore = (string) ($tugas_restore['deskripsi_tugas'] ?? '');
            $tipe_restore = (string) ($tugas_restore['tipe_tugas'] ?? 'mandiri');
            $tenggat_restore = $tugas_restore['tenggat_waktu'] ?? null;
            $tautan_restore = $tugas_restore['tautan_sumber_tugas'] ?? null;
            $gambar_restore = $tugas_restore['gambar_keterangan_tugas'] ?? null;
            $grup_restore = $tugas_restore['nama_grup'] ?? null;
            $tautan_grup_restore = $tugas_restore['tautan_grup'] ?? null;
            $status_restore = (string) ($tugas_restore['status_pengerjaan'] ?? 'belum_selesai');
            $dibuat_restore = (string) ($tugas_restore['dibuat_pada'] ?? date('Y-m-d H:i:s'));

            mysqli_begin_transaction($koneksi);
            $stmt_restore = mysqli_prepare(
                $koneksi,
                "INSERT INTO tugas
                 (id_tugas, id_pengguna, nama_mata_kuliah, prioritas, deskripsi_tugas, tipe_tugas, tenggat_waktu,
                  tautan_sumber_tugas, gambar_keterangan_tugas, nama_grup, tautan_grup, status_pengerjaan, dibuat_pada)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $berhasil_restore = false;
            $undo_error = '';
            if ($stmt_restore) {
                mysqli_stmt_bind_param(
                    $stmt_restore,
                    'iisssssssssss',
                    $id_restore,
                    $id_pengguna_restore,
                    $nama_mk_restore,
                    $prioritas_restore,
                    $deskripsi_restore,
                    $tipe_restore,
                    $tenggat_restore,
                    $tautan_restore,
                    $gambar_restore,
                    $grup_restore,
                    $tautan_grup_restore,
                    $status_restore,
                    $dibuat_restore
                );
                $berhasil_restore = mysqli_stmt_execute($stmt_restore);
                if (!$berhasil_restore) {
                    $undo_error = mysqli_stmt_error($stmt_restore);
                }
                mysqli_stmt_close($stmt_restore);
            } else {
                $undo_error = mysqli_error($koneksi);
            }

            if ($berhasil_restore && $id_riwayat_restore > 0) {
                $stmt_hapus_riwayat = mysqli_prepare(
                    $koneksi,
                    "DELETE FROM riwayat_penyelesaian_tugas WHERE id_riwayat = ? AND id_pengguna = ? LIMIT 1"
                );
                if ($stmt_hapus_riwayat) {
                    mysqli_stmt_bind_param($stmt_hapus_riwayat, 'ii', $id_riwayat_restore, $id_pengguna_restore);
                    $berhasil_restore = mysqli_stmt_execute($stmt_hapus_riwayat)
                        && mysqli_stmt_affected_rows($stmt_hapus_riwayat) === 1;
                    if (!$berhasil_restore) {
                        $undo_error = mysqli_stmt_error($stmt_hapus_riwayat);
                    }
                    mysqli_stmt_close($stmt_hapus_riwayat);
                } else {
                    $berhasil_restore = false;
                    $undo_error = mysqli_error($koneksi);
                }
            }

            $berhasil_commit = $berhasil_restore && mysqli_commit($koneksi);
            if ($berhasil_commit) {
                unset($_SESSION[$undo_tugas_key]);
                $flash_pesan = 'Tindakan dibatalkan. Tugas kembali ke daftar aktif.';
                $flash_tipe = 'success';
            } else {
                if ($undo_error === '') {
                    $undo_error = mysqli_error($koneksi);
                }
                mysqli_rollback($koneksi);
                error_log('Gagal mengurungkan penyelesaian tugas: ' . $undo_error);
                $flash_pesan = 'Tugas tidak dapat dipulihkan. Silakan coba lagi.';
                $flash_tipe = 'error';
            }
        }
    } elseif ($aksi === 'tambah_tugas' || $aksi === 'edit_tugas') {
        $id_tugas_edit  = (int) ($_POST['id_tugas'] ?? 0);
        $nama_mk_input  = trim((string) ($_POST['nama_mata_kuliah'] ?? ''));
        $deskripsi_in   = trim((string) ($_POST['deskripsi_tugas'] ?? ''));
        $tgl_tenggat    = trim((string) ($_POST['tanggal_tenggat'] ?? ''));
        $jam_tenggat    = trim((string) ($_POST['jam_tenggat'] ?? ''));
        $jenis_tugas_in = trim((string) ($_POST['jenis_tugas'] ?? 'individu'));
        $link_upload_in = trim((string) ($_POST['link_upload'] ?? ''));
        $nama_grup_in   = trim((string) ($_POST['nama_grup'] ?? ''));
        $link_kel_in    = trim((string) ($_POST['link_kelompok'] ?? ''));
        $prioritas_in   = trim((string) ($_POST['prioritas'] ?? 'sedang'));
        $hapus_gbr_lama = (($_POST['hapus_gambar_keterangan'] ?? '0') === '1');

        if (!in_array($prioritas_in, ['rendah', 'sedang', 'tinggi', 'mendesak'], true)) {
            $prioritas_in = 'sedang';
        }

        $tipe_db = ($jenis_tugas_in === 'kelompok') ? 'kelompok' : 'mandiri';

        $tgl_sql = '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tgl_tenggat, $m_ymd)) {
            $tgl_sql = "{$m_ymd[1]}-{$m_ymd[2]}-{$m_ymd[3]}";
        } elseif (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $tgl_tenggat, $m_dmy)) {
            $tgl_sql = "{$m_dmy[3]}-{$m_dmy[2]}-{$m_dmy[1]}";
        }

        $jam_sql = '23:59:00';
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $jam_tenggat, $m_hm)) {
            $jj = str_pad((string) min(23, max(0, (int) $m_hm[1])), 2, '0', STR_PAD_LEFT);
            $mm = str_pad((string) min(59, max(0, (int) $m_hm[2])), 2, '0', STR_PAD_LEFT);
            $ss = isset($m_hm[3]) ? str_pad((string) min(59, max(0, (int) $m_hm[3])), 2, '0', STR_PAD_LEFT) : '00';
            $jam_sql = "{$jj}:{$mm}:{$ss}";
        }

        $error_unggah = '';
        $file_gbr_baru = null;
        if (!empty($_FILES['gambar_keterangan_tugas']) && is_array($_FILES['gambar_keterangan_tugas'])) {
            $file_gbr_baru = proses_unggah_gambar_tugas($_FILES['gambar_keterangan_tugas'], $error_unggah);
        }

        if ($error_unggah !== '') {
            $flash_pesan = $error_unggah;
            $flash_tipe  = 'error';
        } elseif ($nama_mk_input === '' || $deskripsi_in === '' || $tgl_sql === '') {
            if ($file_gbr_baru !== null) {
                hapus_file_keterangan_tugas($file_gbr_baru);
            }
            $flash_pesan = 'Mata kuliah, catatan tugas, dan tanggal tenggat wajib diisi.';
            $flash_tipe  = 'error';
        } else {
            $tenggat_datetime = "{$tgl_sql} {$jam_sql}";
            $mk_cocok         = $map_mk_by_nama[mb_strtolower($nama_mk_input, 'UTF-8')] ?? null;

            $tautan_upload_db = $link_upload_in !== '' ? $link_upload_in : null;

            $nama_grup_db   = null;
            $tautan_grup_db = null;
            if ($tipe_db === 'kelompok') {
                if ($nama_grup_in !== '') {
                    $nama_grup_db = mb_substr($nama_grup_in, 0, 100, 'UTF-8');
                } elseif ($mk_cocok && !empty($mk_cocok['nama_grup_otomatis'])) {
                    $nama_grup_db = mb_substr((string) $mk_cocok['nama_grup_otomatis'], 0, 100, 'UTF-8');
                }

                if ($link_kel_in !== '') {
                    $tautan_grup_db = $link_kel_in;
                } elseif ($mk_cocok && !empty($mk_cocok['link_kelompok_otomatis'])) {
                    $tautan_grup_db = (string) $mk_cocok['link_kelompok_otomatis'];
                }
            }

            if ($aksi === 'tambah_tugas') {
                $gambar_db = $file_gbr_baru;
                $sql_ins = "INSERT INTO tugas
                    (id_pengguna, nama_mata_kuliah, prioritas, deskripsi_tugas, tipe_tugas, tenggat_waktu, tautan_sumber_tugas, gambar_keterangan_tugas, nama_grup, tautan_grup, status_pengerjaan)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'belum_selesai')";
                $stmt_ins = mysqli_prepare($koneksi, $sql_ins);
                if ($stmt_ins) {
                    mysqli_stmt_bind_param(
                        $stmt_ins,
                        'isssssssss',
                        $id_pengguna,
                        $nama_mk_input,
                        $prioritas_in,
                        $deskripsi_in,
                        $tipe_db,
                        $tenggat_datetime,
                        $tautan_upload_db,
                        $gambar_db,
                        $nama_grup_db,
                        $tautan_grup_db
                    );
                    if (mysqli_stmt_execute($stmt_ins)) {
                        $flash_pesan = 'Tugas baru berhasil ditambahkan.';
                        $flash_tipe  = 'success';
                    } else {
                        if ($gambar_db !== null) {
                            hapus_file_keterangan_tugas($gambar_db);
                        }
                        $flash_pesan = 'Gagal menyimpan tugas: ' . mysqli_stmt_error($stmt_ins);
                        $flash_tipe  = 'error';
                    }
                    mysqli_stmt_close($stmt_ins);
                } else {
                    if ($file_gbr_baru !== null) {
                        hapus_file_keterangan_tugas($file_gbr_baru);
                    }
                    $flash_pesan = 'Gagal menyiapkan perintah penyimpanan tugas.';
                    $flash_tipe  = 'error';
                }
            } elseif ($aksi === 'edit_tugas' && $id_tugas_edit > 0) {
                $gambar_lama = null;
                $stmt_gbr = mysqli_prepare(
                    $koneksi,
                    "SELECT gambar_keterangan_tugas FROM tugas WHERE id_tugas = ? AND id_pengguna = ? LIMIT 1"
                );
                if ($stmt_gbr) {
                    mysqli_stmt_bind_param($stmt_gbr, 'ii', $id_tugas_edit, $id_pengguna);
                    mysqli_stmt_execute($stmt_gbr);
                    $res_gbr = mysqli_stmt_get_result($stmt_gbr);
                    $row_gbr = mysqli_fetch_assoc($res_gbr);
                    mysqli_stmt_close($stmt_gbr);
                    if ($row_gbr) {
                        $gambar_lama = trim((string) ($row_gbr['gambar_keterangan_tugas'] ?? ''));
                        if ($gambar_lama === '') {
                            $gambar_lama = null;
                        }
                    }
                }

                $gambar_db = $gambar_lama;
                if ($file_gbr_baru !== null) {
                    $gambar_db = $file_gbr_baru;
                } elseif ($hapus_gbr_lama) {
                    $gambar_db = null;
                }

                $sql_upd = "UPDATE tugas
                    SET nama_mata_kuliah = ?, prioritas = ?, deskripsi_tugas = ?, tipe_tugas = ?,
                        tenggat_waktu = ?, tautan_sumber_tugas = ?, gambar_keterangan_tugas = ?,
                        nama_grup = ?, tautan_grup = ?
                    WHERE id_tugas = ? AND id_pengguna = ?
                    LIMIT 1";
                $stmt_upd = mysqli_prepare($koneksi, $sql_upd);
                if ($stmt_upd) {
                    mysqli_stmt_bind_param(
                        $stmt_upd,
                        'sssssssssii',
                        $nama_mk_input,
                        $prioritas_in,
                        $deskripsi_in,
                        $tipe_db,
                        $tenggat_datetime,
                        $tautan_upload_db,
                        $gambar_db,
                        $nama_grup_db,
                        $tautan_grup_db,
                        $id_tugas_edit,
                        $id_pengguna
                    );
                    if (mysqli_stmt_execute($stmt_upd)) {
                        if ($file_gbr_baru !== null && $gambar_lama !== null && $gambar_lama !== $file_gbr_baru) {
                            hapus_file_keterangan_tugas($gambar_lama);
                        } elseif ($hapus_gbr_lama && $gambar_lama !== null) {
                            hapus_file_keterangan_tugas($gambar_lama);
                        }
                        $flash_pesan = 'Perubahan tugas berhasil disimpan.';
                        $flash_tipe  = 'success';
                    } else {
                        if ($file_gbr_baru !== null) {
                            hapus_file_keterangan_tugas($file_gbr_baru);
                        }
                        $flash_pesan = 'Gagal memperbarui tugas: ' . mysqli_stmt_error($stmt_upd);
                        $flash_tipe  = 'error';
                    }
                    mysqli_stmt_close($stmt_upd);
                } else {
                    if ($file_gbr_baru !== null) {
                        hapus_file_keterangan_tugas($file_gbr_baru);
                    }
                    $flash_pesan = 'Gagal menyiapkan perintah pembaruan tugas.';
                    $flash_tipe  = 'error';
                }
            }
        }
    } elseif ($aksi === 'tandai_selesai') {
        $id_tugas_selesai = (int) ($_POST['id_tugas'] ?? 0);
        if ($id_tugas_selesai > 0) {
            $row_tgs_selesai = null;
            $stmt_cek = mysqli_prepare(
                $koneksi,
                "SELECT id_tugas, id_pengguna, nama_mata_kuliah, prioritas, deskripsi_tugas, tipe_tugas, tenggat_waktu,
                        tautan_sumber_tugas, gambar_keterangan_tugas, nama_grup, tautan_grup, status_pengerjaan, dibuat_pada
                 FROM tugas WHERE id_tugas = ? AND id_pengguna = ? LIMIT 1"
            );
            if ($stmt_cek) {
                mysqli_stmt_bind_param($stmt_cek, 'ii', $id_tugas_selesai, $id_pengguna);
                mysqli_stmt_execute($stmt_cek);
                $res_cek = mysqli_stmt_get_result($stmt_cek);
                $row_tgs_selesai = mysqli_fetch_assoc($res_cek);
                mysqli_stmt_close($stmt_cek);
            }

            if (!$row_tgs_selesai) {
                $flash_pesan = 'Tugas tidak ditemukan atau sudah tidak aktif.';
                $flash_tipe = 'error';
            } else {
                $ts_sekarang = time();
                $waktu_selesai_sql = date('Y-m-d H:i:s', $ts_sekarang);
                $tenggat_raw = (string) ($row_tgs_selesai['tenggat_waktu'] ?? '');
                $ts_tenggat = $tenggat_raw !== '' ? strtotime($tenggat_raw) : false;
                $status_ketepatan = $ts_tenggat !== false && $ts_sekarang > $ts_tenggat ? 'terlambat' : 'tepat_waktu';
                $selisih_detik = $ts_tenggat !== false ? $ts_sekarang - $ts_tenggat : 0;
                $tgg_rwy = $tenggat_raw !== '' ? $tenggat_raw : null;
                $mk_rwy = (string) ($row_tgs_selesai['nama_mata_kuliah'] ?? '');
                $desc_rwy = (string) ($row_tgs_selesai['deskripsi_tugas'] ?? '');
                $tipe_rwy = (string) ($row_tgs_selesai['tipe_tugas'] ?? 'mandiri');

                mysqli_begin_transaction($koneksi);
                $stmt_del = mysqli_prepare($koneksi, "DELETE FROM tugas WHERE id_tugas = ? AND id_pengguna = ? LIMIT 1");
                $berhasil_selesai = false;
                $pesan_gagal_selesai = '';
                if ($stmt_del) {
                    mysqli_stmt_bind_param($stmt_del, 'ii', $id_tugas_selesai, $id_pengguna);
                    $berhasil_selesai = mysqli_stmt_execute($stmt_del) && mysqli_stmt_affected_rows($stmt_del) === 1;
                    if (!$berhasil_selesai) {
                        $pesan_gagal_selesai = mysqli_stmt_error($stmt_del);
                    }
                    mysqli_stmt_close($stmt_del);
                } else {
                    $pesan_gagal_selesai = mysqli_error($koneksi);
                }

                $id_riwayat_selesai = 0;
                if ($berhasil_selesai) {
                    $stmt_rwy = mysqli_prepare(
                        $koneksi,
                        "INSERT INTO riwayat_penyelesaian_tugas
                         (id_pengguna, nama_mata_kuliah, deskripsi_tugas, tipe_tugas, tenggat_waktu, waktu_selesai, status_ketepatan, selisih_detik)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    if ($stmt_rwy) {
                        mysqli_stmt_bind_param(
                            $stmt_rwy,
                            'issssssi',
                            $id_pengguna,
                            $mk_rwy,
                            $desc_rwy,
                            $tipe_rwy,
                            $tgg_rwy,
                            $waktu_selesai_sql,
                            $status_ketepatan,
                            $selisih_detik
                        );
                        $berhasil_selesai = mysqli_stmt_execute($stmt_rwy);
                        if ($berhasil_selesai) {
                            $id_riwayat_selesai = mysqli_insert_id($koneksi);
                        } else {
                            $pesan_gagal_selesai = mysqli_stmt_error($stmt_rwy);
                        }
                        mysqli_stmt_close($stmt_rwy);
                    } else {
                        $berhasil_selesai = false;
                        $pesan_gagal_selesai = mysqli_error($koneksi);
                    }
                }

                if ($berhasil_selesai && mysqli_commit($koneksi)) {
                    $_SESSION[$undo_tugas_key] = [
                        'tugas' => $row_tgs_selesai,
                        'id_riwayat' => $id_riwayat_selesai,
                        'kedaluwarsa' => time() + 300,
                    ];
                    $flash_pesan = 'Tugas ditandai selesai dan disimpan dalam riwayat.';
                    $flash_tipe = 'success';
                } else {
                    if ($pesan_gagal_selesai === '') {
                        $pesan_gagal_selesai = mysqli_error($koneksi);
                    }
                    mysqli_rollback($koneksi);
                    error_log('Gagal memproses tugas selesai: ' . $pesan_gagal_selesai);
                    $flash_pesan = 'Gagal memproses tugas selesai. Silakan coba lagi.';
                    $flash_tipe = 'error';
                }
            }
        }
    }

    $_SESSION['flash_tugas_pesan'] = $flash_pesan;
    $_SESSION['flash_tugas_tipe']  = $flash_tipe;
    header("Location: tugas.php");
    exit;
}

// Ambil daftar tugas aktif pengguna dari tabel tugas
$stmt_tugas = mysqli_prepare(
    $koneksi,
    "SELECT id_tugas, id_pengguna, nama_mata_kuliah, prioritas, deskripsi_tugas, tipe_tugas,
            tenggat_waktu, tautan_sumber_tugas, gambar_keterangan_tugas, nama_grup, tautan_grup,
            status_pengerjaan, dibuat_pada
     FROM tugas
     WHERE id_pengguna = ? AND status_pengerjaan <> 'selesai'
     ORDER BY (tenggat_waktu IS NULL) ASC, tenggat_waktu ASC, id_tugas DESC"
);

$semua_tugas = [];
if ($stmt_tugas) {
    mysqli_stmt_bind_param($stmt_tugas, 'i', $id_pengguna);
    mysqli_stmt_execute($stmt_tugas);
    $res_tugas = mysqli_stmt_get_result($stmt_tugas);
    while ($row_t = mysqli_fetch_assoc($res_tugas)) {
        $semua_tugas[] = $row_t;
    }
    mysqli_stmt_close($stmt_tugas);
}

// Ambil riwayat penyelesaian tugas untuk deteksi otomatis rajin / kurang / tepat waktu / terlambat
$riwayat_selesai = [];
$stmt_riwayat = mysqli_prepare(
    $koneksi,
    "SELECT id_riwayat, nama_mata_kuliah, deskripsi_tugas, tipe_tugas, tenggat_waktu, waktu_selesai, status_ketepatan, selisih_detik
     FROM riwayat_penyelesaian_tugas
     WHERE id_pengguna = ?
     ORDER BY waktu_selesai DESC, id_riwayat DESC"
);
if ($stmt_riwayat) {
    mysqli_stmt_bind_param($stmt_riwayat, 'i', $id_pengguna);
    mysqli_stmt_execute($stmt_riwayat);
    $res_riwayat = mysqli_stmt_get_result($stmt_riwayat);
    while ($row_r = mysqli_fetch_assoc($res_riwayat)) {
        $riwayat_selesai[] = $row_r;
    }
    mysqli_stmt_close($stmt_riwayat);
}

function format_durasi_jam_menit(int $detik): string
{
    $detik_abs = max(0, abs($detik));
    $hari  = intdiv($detik_abs, 86400);
    $jam   = intdiv($detik_abs % 86400, 3600);
    $menit = intdiv($detik_abs % 3600, 60);

    if ($hari > 0) {
        return $hari . ' hari ' . $jam . ' jam ' . $menit . ' menit';
    }
    return $jam . ' jam ' . $menit . ' menit';
}

function format_deadline_dan_sisa(?string $tenggat_db): array
{
    if ($tenggat_db === null || trim($tenggat_db) === '') {
        return ['tanggal' => '—', 'sisa' => '—', 'terlewat' => false, 'status' => 'aman'];
    }
    $ts_tenggat = strtotime($tenggat_db);
    if ($ts_tenggat === false) {
        return ['tanggal' => '—', 'sisa' => '—', 'terlewat' => false, 'status' => 'aman'];
    }

    $tgl_teks = format_tanggal_id_bersama($tenggat_db);
    $selisih  = $ts_tenggat - time();

    if ($selisih < 0) {
        $terlewat_detik = abs($selisih);
        if ($terlewat_detik < 60) {
            $sisa_teks = 'Terlewat 0 jam 0 menit';
        } else {
            $sisa_teks = 'Terlewat ' . format_durasi_jam_menit($terlewat_detik);
        }
        return ['tanggal' => $tgl_teks, 'sisa' => $sisa_teks, 'terlewat' => true, 'status' => 'terlewat'];
    }

    if ($selisih === 0) {
        return ['tanggal' => $tgl_teks, 'sisa' => '0 jam 0 menit', 'terlewat' => false, 'status' => 'mendekati'];
    }

    $hari  = intdiv($selisih, 86400);
    $jam   = intdiv($selisih % 86400, 3600);
    $menit = intdiv($selisih % 3600, 60);

    if ($hari > 0) {
        $sisa_teks = $hari . ' hari ' . $jam . ' jam';
    } elseif ($jam > 0) {
        $sisa_teks = $jam . ' jam ' . $menit . ' menit';
    } else {
        $sisa_teks = max(1, $menit) . ' menit';
    }

    return [
        'tanggal' => $tgl_teks,
        'sisa' => $sisa_teks,
        'terlewat' => false,
        'status' => $selisih <= 172800 ? 'mendekati' : 'aman',
    ];
}

// Deteksi otomatis proses penyelesaian tugas (rajin vs kurang, tepat waktu vs terlambat)
$total_selesai_riwayat = count($riwayat_selesai);
$jumlah_tepat_waktu    = 0;
$jumlah_terlambat      = 0;
foreach ($riwayat_selesai as $r_item) {
    if (($r_item['status_ketepatan'] ?? '') === 'terlambat') {
        $jumlah_terlambat++;
    } else {
        $jumlah_tepat_waktu++;
    }
}

$jumlah_aktif_terlewat = 0;
$jumlah_aktif_aman     = 0;
foreach ($semua_tugas as $t_cek) {
    $dl_cek = format_deadline_dan_sisa($t_cek['tenggat_waktu'] ?? null);
    if ($dl_cek['terlewat']) {
        $jumlah_aktif_terlewat++;
    } else {
        $jumlah_aktif_aman++;
    }
}

$total_terobservasi = $total_selesai_riwayat + $jumlah_aktif_terlewat;
$skor_tepat_waktu   = $total_selesai_riwayat > 0
    ? round(($jumlah_tepat_waktu / $total_selesai_riwayat) * 100)
    : ($jumlah_aktif_terlewat === 0 ? 100 : 0);

if ($total_selesai_riwayat === 0 && count($semua_tugas) === 0) {
    $status_kerajinan   = 'Belum Ada Data';
    $ringkasan_otomatis = 'Belum ada tugas yang diselesaikan maupun tugas aktif. Tambahkan tugas untuk mulai memantau ketepatan waktu secara otomatis.';
    $badge_laporan_cls  = 'bg-slate-100 text-slate-700 border-slate-200';
} elseif ($total_selesai_riwayat === 0 && count($semua_tugas) > 0) {
    if ($jumlah_aktif_terlewat > 0) {
        $status_kerajinan   = 'Kurang (Ada Tugas Terlewat)';
        $ringkasan_otomatis = "Terdeteksi {$jumlah_aktif_terlewat} tugas aktif yang sudah melewati tenggat dan belum ada tugas selesai yang tercatat. Segera selesaikan tugas yang terlewat.";
        $badge_laporan_cls  = 'bg-rose-50 text-rose-700 border-rose-200';
    } else {
        $status_kerajinan   = 'Rajin / On Track';
        $ringkasan_otomatis = "Seluruh {$jumlah_aktif_aman} tugas aktif masih berada dalam batas tenggat waktu. Pertahankan konsistensi pengerjaan sebelum tenggat.";
        $badge_laporan_cls  = 'bg-emerald-50 text-emerald-700 border-emerald-200';
    }
} else {
    if ($skor_tepat_waktu >= 80 && $jumlah_aktif_terlewat === 0) {
        $status_kerajinan   = 'Sangat Rajin & Tepat Waktu';
        $ringkasan_otomatis = "Sistem mendeteksi {$jumlah_tepat_waktu} dari {$total_selesai_riwayat} tugas selesai tepat waktu ({$skor_tepat_waktu}%) tanpa tugas aktif yang terlewat.";
        $badge_laporan_cls  = 'bg-emerald-50 text-emerald-700 border-emerald-200';
    } elseif ($skor_tepat_waktu >= 60) {
        $status_kerajinan   = 'Cukup Rajin (Perlu Konsistensi)';
        $ringkasan_otomatis = "Tercatat {$jumlah_tepat_waktu} tugas tepat waktu dan {$jumlah_terlambat} terlambat (tingkat tepat waktu {$skor_tepat_waktu}%), serta {$jumlah_aktif_terlewat} tugas aktif terlewat.";
        $badge_laporan_cls  = 'bg-amber-50 text-amber-700 border-amber-200';
    } else {
        $status_kerajinan   = 'Kurang / Sering Terlambat';
        $ringkasan_otomatis = "Sistem mendeteksi tingkat ketepatan waktu {$skor_tepat_waktu}% ({$jumlah_terlambat} tugas selesai terlambat dan {$jumlah_aktif_terlewat} tugas aktif terlewat). Disarankan menyusun prioritas lebih awal.";
        $badge_laporan_cls  = 'bg-rose-50 text-rose-700 border-rose-200';
    }
}

// Mode Download PDF (?unduh_pdf=1)
if (isset($_GET['unduh_pdf']) && $_GET['unduh_pdf'] === '1') {
?>
    <!DOCTYPE html>
    <html lang="id">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Laporan Penyelesaian Tugas - Studitman</title>
        <style>
            * {
                box-sizing: border-box;
                font-family: Arial, Helvetica, sans-serif;
            }

            body {
                margin: 24px;
                color: #0f172a;
                font-size: 12px;
                line-height: 1.5;
            }

            .header {
                border-bottom: 2px solid #1d4ed8;
                padding-bottom: 12px;
                margin-bottom: 18px;
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                gap: 16px;
            }

            h1 {
                margin: 0 0 4px;
                font-size: 18px;
                color: #1e3a8a;
            }

            .meta {
                color: #475569;
                font-size: 12px;
            }

            .box-status {
                border: 1px solid #cbd5e1;
                background: #f8fafc;
                border-radius: 8px;
                padding: 12px 14px;
                margin-bottom: 18px;
            }

            .status-title {
                font-weight: bold;
                font-size: 13px;
                color: #0f172a;
                margin-bottom: 4px;
            }

            .grid-stats {
                display: flex;
                gap: 10px;
                margin-bottom: 18px;
            }

            .stat-card {
                flex: 1;
                border: 1px solid #e2e8f0;
                border-radius: 8px;
                padding: 10px;
            }

            .stat-label {
                font-size: 12px;
                color: #64748b;
                text-transform: uppercase;
            }

            .stat-val {
                font-size: 16px;
                font-weight: bold;
                margin-top: 2px;
            }

            h2 {
                font-size: 13px;
                margin: 18px 0 8px;
                border-bottom: 1px solid #e2e8f0;
                padding-bottom: 4px;
            }

            table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 14px;
            }

            th,
            td {
                border: 1px solid #cbd5e1;
                padding: 7px 8px;
                text-align: left;
                font-size: 12px;
            }

            th {
                background: #eff6ff;
                color: #1e3a8a;
                font-weight: bold;
            }

            .badge-ok {
                color: #047857;
                font-weight: bold;
            }

            .badge-late {
                color: #be123c;
                font-weight: bold;
            }

            .no-print {
                margin-bottom: 16px;
                display: flex;
                gap: 8px;
            }

            .btn {
                padding: 8px 14px;
                border-radius: 6px;
                border: none;
                cursor: pointer;
                font-size: 12px;
                font-weight: bold;
                text-decoration: none;
                display: inline-block;
            }

            .btn-primary {
                background: #1d4ed8;
                color: #fff;
            }

            .btn-secondary {
                background: #e2e8f0;
                color: #1e293b;
            }

            @media print {
                .no-print {
                    display: none !important;
                }

                body {
                    margin: 12px;
                }
            }
        </style>
    </head>

    <body>
        <div class="no-print">
            <button type="button" class="btn btn-primary" onclick="window.print()">Cetak / Simpan sebagai PDF</button>
            <a href="tugas.php" class="btn btn-secondary">Kembali ke Daftar Tugas</a>
        </div>

        <div class="header">
            <div>
                <h1>Laporan Deteksi Otomatis Proses Penyelesaian Tugas</h1>
                <div class="meta">Mahasiswa: <strong><?= htmlspecialchars($nama_lengkap, ENT_QUOTES, 'UTF-8'); ?></strong> (<?= htmlspecialchars($info_kontak, ENT_QUOTES, 'UTF-8'); ?>)</div>
                <div class="meta">Dicetak pada: <?= htmlspecialchars(format_tanggal_id_bersama(date('Y-m-d H:i:s')), ENT_QUOTES, 'UTF-8'); ?> WITA</div>
            </div>
            <div class="meta" style="text-align:right;">
                <strong>STUDITMAN</strong><br>
                Sistem Pemantauan Akademik
            </div>
        </div>

        <div class="box-status">
            <div class="status-title">Hasil Deteksi Sistem: <?= htmlspecialchars($status_kerajinan, ENT_QUOTES, 'UTF-8'); ?></div>
            <div><?= htmlspecialchars($ringkasan_otomatis, ENT_QUOTES, 'UTF-8'); ?></div>
        </div>

        <div class="grid-stats">
            <div class="stat-card">
                <div class="stat-label">Selesai Tepat Waktu</div>
                <div class="stat-val"><?= (int) $jumlah_tepat_waktu; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Selesai Terlambat</div>
                <div class="stat-val"><?= (int) $jumlah_terlambat; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Tugas Aktif</div>
                <div class="stat-val"><?= count($semua_tugas); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Aktif Terlewat</div>
                <div class="stat-val"><?= (int) $jumlah_aktif_terlewat; ?></div>
            </div>
        </div>

        <h2>Riwayat Penyelesaian Tugas</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:36px;">No</th>
                    <th>Mata Kuliah</th>
                    <th>Catatan Tugas</th>
                    <th>Tenggat Waktu</th>
                    <th>Waktu Selesai</th>
                    <th>Status Ketepatan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($riwayat_selesai)): ?>
                    <?php foreach ($riwayat_selesai as $idx_r => $r_row): ?>
                        <?php $is_late = (($r_row['status_ketepatan'] ?? '') === 'terlambat'); ?>
                        <tr>
                            <td><?= $idx_r + 1; ?></td>
                            <td><strong><?= htmlspecialchars((string) $r_row['nama_mata_kuliah'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                            <td><?= htmlspecialchars((string) ($r_row['deskripsi_tugas'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= htmlspecialchars(!empty($r_row['tenggat_waktu']) ? format_tanggal_id_bersama((string) $r_row['tenggat_waktu']) : '—', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= htmlspecialchars(format_tanggal_id_bersama((string) $r_row['waktu_selesai']), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="<?= $is_late ? 'badge-late' : 'badge-ok'; ?>">
                                <?= $is_late ? 'Terlambat (' . htmlspecialchars(format_durasi_jam_menit((int) ($r_row['selisih_detik'] ?? 0)), ENT_QUOTES, 'UTF-8') . ')' : 'Tepat Waktu'; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="text-align:center;color:#64748b;">Belum ada riwayat tugas yang diselesaikan.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <h2>Daftar Tugas Aktif Saat Ini</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:36px;">No</th>
                    <th>Mata Kuliah</th>
                    <th>Catatan Tugas</th>
                    <th>Tanggal Tenggat</th>
                    <th>Sisa Waktu</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($semua_tugas)): ?>
                    <?php foreach ($semua_tugas as $idx_a => $a_row): ?>
                        <?php $dl_a = format_deadline_dan_sisa($a_row['tenggat_waktu'] ?? null); ?>
                        <tr>
                            <td><?= $idx_a + 1; ?></td>
                            <td><strong><?= htmlspecialchars((string) $a_row['nama_mata_kuliah'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                            <td><?= htmlspecialchars((string) ($a_row['deskripsi_tugas'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= htmlspecialchars($dl_a['tanggal'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="<?= $dl_a['terlewat'] ? 'badge-late' : ''; ?>"><?= htmlspecialchars($dl_a['sisa'], ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" style="text-align:center;color:#64748b;">Tidak ada tugas aktif saat ini.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <script>
            window.addEventListener('load', () => {
                setTimeout(() => {
                    window.print();
                }, 250);
            });
        </script>
    </body>

    </html>
<?php
    exit;
}

// Hitung badge notifikasi belum dibaca untuk topbar tugas.php
$session_notif_key  = 'studitman_notif_state_' . $id_pengguna;
$dibaca_session     = $_SESSION[$session_notif_key]['dibaca'] ?? [];
$dihapus_session    = $_SESSION[$session_notif_key]['dihapus'] ?? [];
$kandidat_notif_ids = ['sistem_selamat_datang'];

foreach (array_slice($semua_tugas, 0, 20) as $tgs_item) {
    $kandidat_notif_ids[] = 'tugas_' . (int) ($tgs_item['id_tugas'] ?? 0);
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

foreach ($daftar_mk as $mk_item) {
    if (($mk_item['hari'] ?? '') === $hari_notif_ini) {
        $kandidat_notif_ids[] = 'jadwal_' . (int) ($mk_item['id_data_mata_kuliah'] ?? 0) . '_' . date('Ymd');
    }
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

// Filter & sorting tampilan
$kata_cari  = trim((string) ($_GET['cari'] ?? ''));
$filter_mk  = trim((string) ($_GET['mk'] ?? ''));
$urutan_tgs = trim((string) ($_GET['urut'] ?? 'terdekat'));
if (!in_array($urutan_tgs, ['terdekat', 'terjauh', 'terbaru'], true)) {
    $urutan_tgs = 'terdekat';
}

$tugas_tampil = array_values(array_filter($semua_tugas, static function (array $t) use ($kata_cari, $filter_mk): bool {
    if ($filter_mk !== '' && mb_strtolower((string) $t['nama_mata_kuliah'], 'UTF-8') !== mb_strtolower($filter_mk, 'UTF-8')) {
        return false;
    }
    if ($kata_cari !== '') {
        $needle = mb_strtolower($kata_cari, 'UTF-8');
        $hay_mk = mb_strtolower((string) ($t['nama_mata_kuliah'] ?? ''), 'UTF-8');
        $hay_ds = mb_strtolower((string) ($t['deskripsi_tugas'] ?? ''), 'UTF-8');
        $hay_gp = mb_strtolower((string) ($t['nama_grup'] ?? ''), 'UTF-8');
        if (!str_contains($hay_mk, $needle) && !str_contains($hay_ds, $needle) && !str_contains($hay_gp, $needle)) {
            return false;
        }
    }
    return true;
}));

usort($tugas_tampil, static function (array $a, array $b) use ($urutan_tgs): int {
    if ($urutan_tgs === 'terbaru') {
        return ((int) $b['id_tugas']) <=> ((int) $a['id_tugas']);
    }
    $ta = !empty($a['tenggat_waktu']) ? strtotime((string) $a['tenggat_waktu']) : PHP_INT_MAX;
    $tb = !empty($b['tenggat_waktu']) ? strtotime((string) $b['tenggat_waktu']) : PHP_INT_MAX;
    return $urutan_tgs === 'terjauh' ? ($tb <=> $ta) : ($ta <=> $tb);
});

// Paginasi: 10 item per halaman
$item_per_halaman = 10;
$total_tugas_tampil = count($tugas_tampil);
$total_halaman = max(1, (int) ceil($total_tugas_tampil / $item_per_halaman));
$halaman_aktif = max(1, min($total_halaman, (int) ($_GET['hal'] ?? 1)));
$offset_halaman = ($halaman_aktif - 1) * $item_per_halaman;
$tugas_halaman_ini = array_slice($tugas_tampil, $offset_halaman, $item_per_halaman);

function buat_url_halaman_tugas(int $hal, string $kata_cari, string $filter_mk, string $urutan_tgs): string
{
    $params = ['hal' => $hal];
    if ($kata_cari !== '') $params['cari'] = $kata_cari;
    if ($filter_mk !== '') $params['mk'] = $filter_mk;
    if ($urutan_tgs !== 'terdekat') $params['urut'] = $urutan_tgs;
    return 'tugas.php?' . http_build_query($params);
}

$opsi_filter_mk = [];
foreach ($daftar_mk as $mk_opt) {
    $nm = (string) $mk_opt['nama_mata_kuliah'];
    if (!in_array($nm, $opsi_filter_mk, true)) {
        $opsi_filter_mk[] = $nm;
    }
}
foreach ($semua_tugas as $t_opt) {
    $nm = (string) $t_opt['nama_mata_kuliah'];
    if ($nm !== '' && !in_array($nm, $opsi_filter_mk, true)) {
        $opsi_filter_mk[] = $nm;
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tugas Perkuliahan - Studitman</title>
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
                                <button type="button" onclick="toggleSubmenu('submenuPerkuliahan', 'chevronPerkuliahan')" class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl bg-brand-50/60 text-slate-800 font-semibold transition">
                                    <span class="flex items-center gap-3">
                                        <i class="fa-solid fa-user-graduate w-4 text-center text-brand-600"></i>
                                        <span>Perkuliahan</span>
                                    </span>
                                    <i id="chevronPerkuliahan" class="fa-solid fa-chevron-down text-xs text-slate-500 rotate-180 transition-transform"></i>
                                </button>
                                <ul id="submenuPerkuliahan" class="mt-1 ml-7 space-y-1">
                                    <li>
                                        <a href="jadwal_mata_kuliah.php" class="block px-3 py-1.5 rounded-lg text-slate-500 hover:bg-slate-50 hover:text-slate-900">
                                            Mata Kuliah Hari Ini
                                        </a>
                                    </li>
                                    <li>
                                        <a href="tugas.php" class="block px-3 py-1.5 rounded-lg bg-brand-50 text-brand-700 font-semibold">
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
                                    <i class="fa-solid fa-book"></i>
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
                        <span class="text-slate-400 font-medium truncate">Perkuliahan</span>
                        <span class="text-slate-300">/</span>
                        <span class="font-semibold text-slate-700 truncate">Daftar Tugas</span>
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
                        <h1 class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900">
                            Tugas perkuliahan
                        </h1>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <button
                            type="button"
                            id="btnBukaModalLaporan"
                            class="inline-flex items-center justify-center gap-2 px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-sm font-semibold transition cursor-pointer">
                            <i class="fa-solid fa-chart-line text-xs text-brand-600"></i>
                            <span>Lihat laporan</span>
                        </button>
                        <button
                            type="button"
                            id="btnBukaModalTambahTugas"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold shadow-sm transition shrink-0 cursor-pointer">
                            <i class="fa-solid fa-plus text-xs"></i>
                            <span>Tambah tugas</span>
                        </button>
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
                    <div
                        class="<?= $pesan_alert === 'Tugas ditandai selesai dan disimpan dalam riwayat.'
                            ? 'fixed left-4 right-4 bottom-24 lg:left-auto lg:right-6 lg:bottom-6 lg:max-w-md z-[55] shadow-lg transition duration-200 '
                            : ''; ?>px-4 py-3 rounded-2xl border text-xs sm:text-sm flex flex-wrap items-center justify-between gap-2.5 <?= $alert_cls; ?>"
                        role="alert"
                        <?= $pesan_alert === 'Tugas ditandai selesai dan disimpan dalam riwayat.' ? 'data-ux-toast data-auto-dismiss-ms="5000" data-ux-reveal-after-dismiss="pesanUndoTugas"' : ''; ?>>
                        <i class="fa-solid fa-circle-info shrink-0"></i>
                        <span class="flex-1"><?= $pesan_alert === 'Tugas ditandai selesai dan disimpan dalam riwayat.'
                                ? 'Tugas ditandai selesai'
                                : htmlspecialchars($pesan_alert, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php if (is_array($undo_tugas_aktif) && $pesan_alert === 'Tugas ditandai selesai dan disimpan dalam riwayat.'): ?>
                            <span aria-hidden="true" class="text-emerald-700 font-bold">·</span>
                            <form method="POST" action="tugas.php" class="shrink-0">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="aksi" value="urungkan_selesai">
                                <button type="submit" class="px-3 py-1.5 rounded-lg border border-emerald-300 bg-white hover:bg-emerald-50 text-emerald-800 font-semibold cursor-pointer">
                                    Urungkan
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if (is_array($undo_tugas_aktif)): ?>
                    <div id="pesanUndoTugas" class="<?= $pesan_alert === 'Tugas ditandai selesai dan disimpan dalam riwayat.' ? 'hidden ' : ''; ?>px-4 py-3 rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-800 text-xs sm:text-sm flex flex-wrap items-center justify-between gap-2.5" role="status">
                        <span class="flex-1">Tugas yang baru diselesaikan masih dapat dipulihkan selama lima menit.</span>
                        <form method="POST" action="tugas.php" class="shrink-0">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="aksi" value="urungkan_selesai">
                            <button type="submit" class="px-3 py-1.5 rounded-lg border border-emerald-300 bg-white hover:bg-emerald-50 text-emerald-800 font-semibold cursor-pointer">
                                Urungkan
                            </button>
                        </form>
                    </div>
                <?php endif; ?>

                <!-- Baris Pencarian & Filter Mata Kuliah / Urutan -->
                <form method="GET" action="tugas.php" id="formFilterTugas" class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div class="relative flex-1">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </span>
                        <input
                            type="search"
                            name="cari"
                            id="inputCariTugas"
                            value="<?= htmlspecialchars($kata_cari, ENT_QUOTES, 'UTF-8'); ?>"
                            placeholder="Cari tugas atau mata kuliah"
                            aria-label="Cari tugas atau mata kuliah"
                            class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                    </div>

                    <div class="flex flex-wrap sm:flex-nowrap items-center gap-2.5">
                        <div class="relative flex-1 sm:w-52">
                            <select
                                name="mk"
                                id="selectFilterMk"
                                onchange="this.form.submit()"
                                aria-label="Filter mata kuliah"
                                class="w-full appearance-none pl-3.5 pr-9 py-2.5 rounded-xl border border-slate-200 bg-white text-sm font-medium text-slate-700 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                <option value="">Semua mata kuliah</option>
                                <?php foreach ($opsi_filter_mk as $nama_mk_opt): ?>
                                    <option value="<?= htmlspecialchars($nama_mk_opt, ENT_QUOTES, 'UTF-8'); ?>" <?= mb_strtolower($filter_mk, 'UTF-8') === mb_strtolower($nama_mk_opt, 'UTF-8') ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars($nama_mk_opt, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 text-xs pointer-events-none">
                                <i class="fa-solid fa-chevron-down"></i>
                            </span>
                        </div>

                        <div class="relative flex-1 sm:w-48">
                            <select
                                name="urut"
                                id="selectUrutTugas"
                                onchange="this.form.submit()"
                                aria-label="Urutan tugas"
                                class="w-full appearance-none pl-9 pr-9 py-2.5 rounded-xl border border-slate-200 bg-white text-sm font-medium text-slate-700 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                <option value="terdekat" <?= $urutan_tgs === 'terdekat' ? 'selected' : ''; ?>>Tenggat terdekat</option>
                                <option value="terjauh" <?= $urutan_tgs === 'terjauh' ? 'selected' : ''; ?>>Tenggat terjauh</option>
                                <option value="terbaru" <?= $urutan_tgs === 'terbaru' ? 'selected' : ''; ?>>Terbaru ditambahkan</option>
                            </select>
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 text-xs pointer-events-none">
                                <i class="fa-solid fa-arrow-down-short-wide"></i>
                            </span>
                            <span class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 text-xs pointer-events-none">
                                <i class="fa-solid fa-chevron-down"></i>
                            </span>
                        </div>
                    </div>
                </form>

                <!-- Grid Kartu Tugas (Maksimal 10 Item per Halaman) -->
                <?php if (!empty($tugas_halaman_ini)): ?>
                    <div id="gridDaftarTugas" class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-5 items-stretch">
                        <?php $kelompok_tugas_terakhir = null; ?>
                        <?php foreach ($tugas_halaman_ini as $tgs): ?>
                            <?php
                            $is_kelompok  = (($tgs['tipe_tugas'] ?? 'mandiri') === 'kelompok');
                            $info_dl      = format_deadline_dan_sisa($tgs['tenggat_waktu'] ?? null);
                            $kelompok_tugas = match ($info_dl['status']) {
                                'terlewat' => 'Tenggat terlewat',
                                'mendekati' => 'Mendekati tenggat',
                                default => 'Akan datang',
                            };
                            $link_upload  = trim((string) ($tgs['tautan_sumber_tugas'] ?? ''));
                            $gambar_file  = trim((string) ($tgs['gambar_keterangan_tugas'] ?? ''));
                            $url_gambar_t = url_gambar_keterangan_tugas($gambar_file);
                            $nama_grup    = trim((string) ($tgs['nama_grup'] ?? ''));
                            $link_grup    = trim((string) ($tgs['tautan_grup'] ?? ''));
                            $prio_val     = (string) ($tgs['prioritas'] ?? 'sedang');
                            $teks_cari    = mb_strtolower(
                                (string) ($tgs['nama_mata_kuliah'] ?? '') . ' ' .
                                    (string) ($tgs['deskripsi_tugas'] ?? '') . ' ' .
                                    $nama_grup,
                                'UTF-8'
                            );

                            $payload_data = htmlspecialchars(json_encode([
                                'id_tugas'                => (int) $tgs['id_tugas'],
                                'nama_mata_kuliah'        => (string) ($tgs['nama_mata_kuliah'] ?? ''),
                                'prioritas'               => $prio_val,
                                'deskripsi_tugas'         => (string) ($tgs['deskripsi_tugas'] ?? ''),
                                'tenggat_waktu'           => (string) ($tgs['tenggat_waktu'] ?? ''),
                                'tanggal_format'          => $info_dl['tanggal'],
                                'sisa_waktu'              => $info_dl['sisa'],
                                'tipe_tugas'              => (string) ($tgs['tipe_tugas'] ?? 'mandiri'),
                                'tautan_sumber_tugas'     => $link_upload,
                                'gambar_keterangan_tugas' => $gambar_file,
                                'url_gambar_keterangan'   => $url_gambar_t,
                                'nama_grup'               => $nama_grup,
                                'tautan_grup'             => $link_grup,
                            ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                            ?>
                            <?php if ($kelompok_tugas !== $kelompok_tugas_terakhir): ?>
                                <h2 class="md:col-span-2 pt-2 text-sm font-bold text-slate-600"><?= htmlspecialchars($kelompok_tugas, ENT_QUOTES, 'UTF-8'); ?></h2>
                                <?php $kelompok_tugas_terakhir = $kelompok_tugas; ?>
                            <?php endif; ?>
                            <article
                                data-item-tugas
                                data-detail-tugas="<?= $payload_data; ?>"
                                data-cari="<?= htmlspecialchars($teks_cari, ENT_QUOTES, 'UTF-8'); ?>"
                                tabindex="0"
                                role="button"
                                aria-label="Lihat detail tugas <?= htmlspecialchars((string) $tgs['nama_mata_kuliah'], ENT_QUOTES, 'UTF-8'); ?>"
                                class="rounded-2xl bg-white border border-slate-200/80 hover:border-brand-300 focus:outline-none focus:ring-4 focus:ring-brand-600/10 p-5 sm:p-6 shadow-2xs hover:shadow-md transition flex flex-col justify-between gap-4 cursor-pointer min-w-0">
                                <div class="space-y-3.5 min-w-0">
                                    <!-- Badge Jenis Tugas & Prioritas -->
                                    <div class="flex items-center justify-between gap-2">
                                        <?php if ($is_kelompok): ?>
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/60">
                                                <i class="fa-solid fa-user-group text-[10px]"></i>
                                                <span>Kelompok</span>
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-brand-700 border border-blue-200/60">
                                                <i class="fa-solid fa-user text-[10px]"></i>
                                                <span>Individu</span>
                                            </span>
                                        <?php endif; ?>

                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-500 text-[11px] font-medium capitalize">
                                            <?= htmlspecialchars($prio_val, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </div>

                                    <!-- Nama Mata Kuliah & Catatan/Deskripsi -->
                                    <div class="min-w-0">
                                        <h3 class="font-display text-lg font-bold text-slate-900 leading-snug break-words">
                                            <?= htmlspecialchars((string) $tgs['nama_mata_kuliah'], ENT_QUOTES, 'UTF-8'); ?>
                                        </h3>
                                        <p class="text-xs text-slate-500 mt-1 leading-relaxed line-clamp-2 break-words">
                                            <?= htmlspecialchars((string) ($tgs['deskripsi_tugas'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                        </p>
                                        <?php if ($is_kelompok && $nama_grup !== ''): ?>
                                            <p class="text-[11px] text-slate-400 mt-1 truncate">
                                                Grup: <strong class="text-slate-600"><?= htmlspecialchars($nama_grup, ENT_QUOTES, 'UTF-8'); ?></strong>
                                            </p>
                                        <?php endif; ?>
                                        <?php if ($url_gambar_t !== ''): ?>
                                            <p class="text-[11px] text-brand-600 font-medium mt-1.5 inline-flex items-center gap-1">
                                                <i class="fa-regular fa-image text-[11px]"></i>
                                                <span>Ada gambar keterangan</span>
                                            </p>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Box Tanggal Tenggat & Sisa Waktu -->
                                    <div class="grid grid-cols-2 rounded-xl bg-slate-50/90 border border-slate-200/80 divide-x divide-slate-200/80">
                                        <div class="px-3 py-2.5 min-w-0">
                                            <p class="text-[11px] font-medium text-slate-500 flex items-center gap-1.5">
                                                <i class="fa-regular fa-calendar text-[11px] text-slate-400 shrink-0"></i>
                                                <span class="truncate">Tanggal tenggat</span>
                                            </p>
                                            <p class="text-xs font-bold text-slate-800 mt-1 truncate">
                                                <?= htmlspecialchars($info_dl['tanggal'], ENT_QUOTES, 'UTF-8'); ?>
                                            </p>
                                        </div>
                                        <?php
                                        $deadline_box_cls = match ($info_dl['status']) {
                                            'terlewat' => 'bg-rose-50/75',
                                            'mendekati' => 'bg-amber-50/75',
                                            default => 'bg-slate-50/75',
                                        };
                                        $deadline_text_cls = match ($info_dl['status']) {
                                            'terlewat' => 'text-rose-700',
                                            'mendekati' => 'text-amber-700',
                                            default => 'text-slate-600',
                                        };
                                        ?>
                                        <div class="px-3 py-2.5 min-w-0 <?= $deadline_box_cls; ?> rounded-r-xl">
                                            <p class="text-[11px] font-medium <?= $deadline_text_cls; ?> flex items-center gap-1.5">
                                                <i class="fa-regular fa-clock text-[11px] shrink-0"></i>
                                                <span class="truncate">Sisa waktu</span>
                                            </p>
                                            <p class="text-xs font-bold <?= $deadline_text_cls; ?> mt-1 truncate">
                                                <?= htmlspecialchars($info_dl['sisa'], ENT_QUOTES, 'UTF-8'); ?>
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Tautan Upload & Kelompok -->
                                    <div class="grid grid-cols-2 gap-2 pt-0.5 text-xs font-semibold">
                                        <?php if ($link_upload !== ''): ?>
                                            <a
                                                href="<?= htmlspecialchars($link_upload, ENT_QUOTES, 'UTF-8'); ?>"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                data-stop-detail
                                                class="inline-flex items-center justify-center gap-1.5 px-2.5 py-2 rounded-xl border border-slate-200/90 hover:bg-slate-50 text-brand-600 transition min-w-0">
                                                <i class="fa-solid fa-arrow-up-right-from-square text-[11px] shrink-0"></i>
                                                <span class="truncate">Link Upload</span>
                                            </a>
                                        <?php else: ?>
                                            <span title="Tautan upload belum ditambahkan untuk tugas ini." aria-label="Link Upload tidak tersedia. Tautan belum ditambahkan." aria-disabled="true" class="inline-flex items-center justify-center gap-1.5 px-2.5 py-2 rounded-xl border border-slate-100 bg-slate-50/70 text-slate-400 cursor-not-allowed min-w-0">
                                                <i class="fa-solid fa-arrow-up-right-from-square text-[11px] shrink-0"></i>
                                                <span class="truncate">Belum ada tautan upload</span>
                                            </span>
                                        <?php endif; ?>

                                        <?php if ($is_kelompok && $link_grup !== ''): ?>
                                            <a
                                                href="<?= htmlspecialchars($link_grup, ENT_QUOTES, 'UTF-8'); ?>"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                data-stop-detail
                                                class="inline-flex items-center justify-center gap-1.5 px-2.5 py-2 rounded-xl border border-slate-200/90 hover:bg-slate-50 text-brand-600 transition min-w-0">
                                                <i class="fa-solid fa-user-group text-[11px] shrink-0"></i>
                                                <span class="truncate">Link Kelompok</span>
                                            </a>
                                        <?php else: ?>
                                            <span class="inline-flex items-center justify-center gap-1.5 px-2.5 py-2 rounded-xl border border-slate-100 bg-slate-50/70 text-slate-400 cursor-not-allowed min-w-0">
                                                <i class="fa-solid fa-user-group text-[11px] shrink-0"></i>
                                                <span class="truncate">Link Kelompok</span>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Footer Kartu: Edit Tugas & Tandai Selesai -->
                                <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-3 text-xs font-semibold">
                                    <button
                                        type="button"
                                        data-edit-tugas="<?= $payload_data; ?>"
                                        data-stop-detail
                                        class="inline-flex items-center gap-1.5 text-brand-600 hover:text-brand-700 transition cursor-pointer">
                                        <i class="fa-solid fa-pen text-[11px]"></i>
                                        <span>Edit tugas</span>
                                    </button>

                                    <button
                                        type="button"
                                        data-konfirmasi-selesai
                                        data-id-tugas="<?= (int) $tgs['id_tugas']; ?>"
                                        data-mk-tugas="<?= htmlspecialchars((string) $tgs['nama_mata_kuliah'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-stop-detail
                                        class="inline-flex items-center gap-1.5 text-emerald-600 hover:text-emerald-700 transition cursor-pointer">
                                        <i class="fa-solid fa-check text-[11px]"></i>
                                        <span>Tandai selesai</span>
                                    </button>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <div id="hasilPencarianKosong" class="hidden rounded-2xl bg-white border border-slate-200/80 p-8 text-center space-y-2">
                        <p class="font-display text-sm font-bold text-slate-800">Tidak ada tugas yang cocok</p>
                        <p class="text-xs text-slate-400">Coba kata kunci lain pada kolom pencarian.</p>
                    </div>

                    <!-- Navigasi Paginasi (10 item per halaman) -->
                    <?php if ($total_halaman > 1): ?>
                        <nav aria-label="Paginasi tugas" class="flex flex-col items-center justify-center gap-2 pt-3">
                            <div class="flex flex-wrap items-center justify-center gap-2">
                                <?php if ($halaman_aktif > 1): ?>
                                    <a
                                        href="<?= htmlspecialchars(buat_url_halaman_tugas($halaman_aktif - 1, $kata_cari, $filter_mk, $urutan_tgs), ENT_QUOTES, 'UTF-8'); ?>"
                                        class="inline-flex items-center gap-1.5 px-4 h-10 rounded-full border border-slate-200 bg-white hover:bg-slate-50 text-xs sm:text-sm font-semibold text-slate-700 shadow-2xs transition">
                                        <i class="fa-solid fa-chevron-left text-[11px]"></i>
                                        <span>Sebelumnya</span>
                                    </a>
                                <?php else: ?>
                                    <span
                                        aria-disabled="true"
                                        class="inline-flex items-center gap-1.5 px-4 h-10 rounded-full border border-slate-200/80 bg-white/80 text-xs sm:text-sm font-semibold text-slate-300 cursor-not-allowed select-none">
                                        <i class="fa-solid fa-chevron-left text-[11px]"></i>
                                        <span>Sebelumnya</span>
                                    </span>
                                <?php endif; ?>

                                <?php for ($p = 1; $p <= $total_halaman; $p++): ?>
                                    <?php if ($p === $halaman_aktif): ?>
                                        <span
                                            aria-current="page"
                                            class="w-10 h-10 rounded-full bg-brand-600 text-white text-xs sm:text-sm font-bold flex items-center justify-center shadow-xs select-none">
                                            <?= $p; ?>
                                        </span>
                                    <?php else: ?>
                                        <a
                                            href="<?= htmlspecialchars(buat_url_halaman_tugas($p, $kata_cari, $filter_mk, $urutan_tgs), ENT_QUOTES, 'UTF-8'); ?>"
                                            class="w-10 h-10 rounded-full border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs sm:text-sm font-semibold flex items-center justify-center transition">
                                            <?= $p; ?>
                                        </a>
                                    <?php endif; ?>
                                <?php endfor; ?>

                                <?php if ($halaman_aktif < $total_halaman): ?>
                                    <a
                                        href="<?= htmlspecialchars(buat_url_halaman_tugas($halaman_aktif + 1, $kata_cari, $filter_mk, $urutan_tgs), ENT_QUOTES, 'UTF-8'); ?>"
                                        class="inline-flex items-center gap-1.5 px-4 h-10 rounded-full border border-slate-200 bg-white hover:bg-slate-50 text-xs sm:text-sm font-semibold text-slate-700 shadow-2xs transition">
                                        <span>Berikutnya</span>
                                        <i class="fa-solid fa-chevron-right text-[11px]"></i>
                                    </a>
                                <?php else: ?>
                                    <span
                                        aria-disabled="true"
                                        class="inline-flex items-center gap-1.5 px-4 h-10 rounded-full border border-slate-200/80 bg-white/80 text-xs sm:text-sm font-semibold text-slate-300 cursor-not-allowed select-none">
                                        <span>Berikutnya</span>
                                        <i class="fa-solid fa-chevron-right text-[11px]"></i>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <p class="text-[11px] text-slate-400">
                                Halaman <strong class="text-slate-600"><?= $halaman_aktif; ?></strong> dari <strong class="text-slate-600"><?= $total_halaman; ?></strong> (maks. <?= $item_per_halaman; ?> tugas/halaman)
                            </p>
                        </nav>
                    <?php endif; ?>
                <?php else: ?>
                    <section class="rounded-2xl bg-white border border-slate-200/80 p-8 sm:p-10 text-center space-y-4 shadow-2xs">
                        <div class="w-12 h-12 rounded-2xl bg-brand-50 text-brand-600 flex items-center justify-center mx-auto">
                            <i class="fa-regular fa-file-lines text-lg"></i>
                        </div>
                        <div class="space-y-1">
                            <h3 class="font-display text-base font-bold text-slate-900">
                                Belum ada tugas terdaftar
                            </h3>
                            <p class="text-xs sm:text-sm text-slate-400 max-w-md mx-auto">
                                Klik tombol <strong>+ Tambah tugas</strong> untuk mencatat tenggat dan instruksi tugas perkuliahanmu.
                            </p>
                        </div>
                        <div class="pt-1">
                            <button
                                type="button"
                                data-buka-tambah-kosong
                                class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                                <i class="fa-solid fa-plus text-xs"></i>
                                <span>Tambah tugas</span>
                            </button>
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

    <!-- Modal Laporan Deteksi Otomatis Penyelesaian Tugas -->
    <div id="modalLaporanTugas" class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-[2px]" role="dialog" aria-modal="true" aria-labelledby="judulModalLaporanTugas">
        <div class="w-full max-w-2xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-5 sm:px-6 py-4 sm:py-5 border-b border-slate-100 flex items-start justify-between gap-3 shrink-0">
                <div>
                    <h2 id="judulModalLaporanTugas" class="font-display text-lg sm:text-xl font-bold text-slate-900">
                        Laporan Proses Penyelesaian Tugas
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Deteksi otomatis tingkat kerajinan dan ketepatan waktu pengerjaan tugas.
                    </p>
                </div>
                <button
                    type="button"
                    id="btnTutupModalLaporan"
                    aria-label="Tutup laporan"
                    class="w-9 h-9 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer shrink-0">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <div class="p-5 sm:p-6 overflow-y-auto space-y-4">
                <div class="p-4 rounded-2xl border <?= $badge_laporan_cls; ?> space-y-1">
                    <p class="text-xs font-extrabold uppercase tracking-wide">
                        Evaluasi Otomatis: <?= htmlspecialchars($status_kerajinan, ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                    <p class="text-xs leading-relaxed">
                        <?= htmlspecialchars($ringkasan_otomatis, ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/70">
                        <p class="text-[11px] text-slate-500">Tepat Waktu</p>
                        <p class="font-display text-lg font-bold text-emerald-700 mt-0.5"><?= (int) $jumlah_tepat_waktu; ?></p>
                    </div>
                    <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/70">
                        <p class="text-[11px] text-slate-500">Selesai Terlambat</p>
                        <p class="font-display text-lg font-bold text-rose-700 mt-0.5"><?= (int) $jumlah_terlambat; ?></p>
                    </div>
                    <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/70">
                        <p class="text-[11px] text-slate-500">Tugas Aktif</p>
                        <p class="font-display text-lg font-bold text-slate-800 mt-0.5"><?= count($semua_tugas); ?></p>
                    </div>
                    <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/70">
                        <p class="text-[11px] text-slate-500">Aktif Terlewat</p>
                        <p class="font-display text-lg font-bold text-amber-700 mt-0.5"><?= (int) $jumlah_aktif_terlewat; ?></p>
                    </div>
                </div>

                <div>
                    <h3 class="text-xs font-bold text-slate-800 mb-2">Riwayat Penyelesaian Terakhir</h3>
                    <div class="border border-slate-200 rounded-xl overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-slate-600 border-b border-slate-200">
                                <tr>
                                    <th class="py-2.5 px-3">Mata Kuliah</th>
                                    <th class="py-2.5 px-3">Waktu Selesai</th>
                                    <th class="py-2.5 px-3">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if (!empty($riwayat_selesai)): ?>
                                    <?php foreach (array_slice($riwayat_selesai, 0, 8) as $r_prev): ?>
                                        <?php $r_late = (($r_prev['status_ketepatan'] ?? '') === 'terlambat'); ?>
                                        <tr>
                                            <td class="py-2 px-3 font-semibold text-slate-800"><?= htmlspecialchars((string) $r_prev['nama_mata_kuliah'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="py-2 px-3 text-slate-600"><?= htmlspecialchars(format_tanggal_id_bersama((string) $r_prev['waktu_selesai']), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="py-2 px-3 font-semibold <?= $r_late ? 'text-rose-600' : 'text-emerald-600'; ?>">
                                                <?= $r_late ? 'Terlambat (' . htmlspecialchars(format_durasi_jam_menit((int) ($r_prev['selisih_detik'] ?? 0)), ENT_QUOTES, 'UTF-8') . ')' : 'Tepat Waktu'; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="3" class="py-4 px-3 text-center text-slate-400">Belum ada riwayat tugas yang diselesaikan.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
                    <button
                        type="button"
                        id="btnTutupLaporanBawah"
                        class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition cursor-pointer">
                        Tutup
                    </button>
                    <a
                        href="tugas.php?unduh_pdf=1"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-semibold shadow-sm transition">
                        <i class="fa-solid fa-file-pdf"></i>
                        <span>Download PDF</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Lihat Detail Tugas -->
    <div id="modalDetailTugas" class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-[2px]" role="dialog" aria-modal="true" aria-labelledby="judulModalDetailTugas">
        <div class="w-full max-w-xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">

            <!-- Header Modal Detail -->
            <div class="px-5 sm:px-6 py-4 sm:py-5 border-b border-slate-100 flex items-start justify-between gap-3 shrink-0">
                <div>
                    <h2 id="judulModalDetailTugas" class="font-display text-lg sm:text-xl font-bold text-slate-900">
                        Detail tugas
                    </h2>
                </div>
                <button
                    type="button"
                    id="btnTutupModalDetailTugas"
                    aria-label="Tutup detail tugas"
                    class="w-9 h-9 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer shrink-0">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <!-- Isi Detail Tugas -->
            <div class="p-5 sm:p-6 overflow-y-auto space-y-4">
                <div>
                    <span class="block text-xs font-bold text-slate-800 mb-1.5">Mata kuliah</span>
                    <div id="detailMataKuliah" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/80 text-sm font-semibold text-slate-900 break-words">
                        —
                    </div>
                </div>

                <div>
                    <span class="block text-xs font-bold text-slate-800 mb-1.5">Catatan Tugas</span>
                    <div id="detailCatatanTugas" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/80 text-sm text-slate-800 whitespace-pre-line break-words min-h-[76px]">
                        —
                    </div>
                </div>

                <div id="detailBarisTautan" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div id="detailKolomKelompok" class="hidden">
                        <span class="block text-xs font-bold text-slate-800 mb-1.5">Link kelompok</span>
                        <div id="detailLinkKelompokBox" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/80 text-xs text-slate-700 truncate"></div>
                    </div>
                    <div id="detailKolomUpload" class="hidden">
                        <span class="block text-xs font-bold text-slate-800 mb-1.5">Link upload</span>
                        <div id="detailLinkUploadBox" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/80 text-xs text-slate-700 truncate"></div>
                    </div>
                </div>

                <div id="detailBlokGambar" class="hidden">
                    <span class="block text-xs font-bold text-slate-800 mb-1.5">Gambar</span>
                    <div id="detailGambarBox" class="w-full p-3.5 rounded-xl border border-slate-200 bg-slate-50/80 text-xs text-slate-400">
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2.5">
                    <button
                        type="button"
                        id="btnDetailTandaiSelesai"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-sm transition cursor-pointer">
                        <i class="fa-solid fa-check"></i>
                        <span>Tandai selesai</span>
                    </button>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            id="btnDetailEditTugas"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-brand-200 bg-brand-50/70 hover:bg-brand-100/70 text-brand-700 text-xs font-semibold transition cursor-pointer">
                            <i class="fa-solid fa-pen"></i>
                            <span>Edit tugas</span>
                        </button>
                        <button
                            type="button"
                            id="btnTutupDetailBawah"
                            class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition cursor-pointer">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah / Edit Tugas -->
    <div id="modalTambahTugas" class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-[2px]" role="dialog" aria-modal="true" aria-labelledby="judulModalTugas">
        <div class="w-full max-w-xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">

            <!-- Header Modal -->
            <div class="px-5 sm:px-6 py-4 sm:py-5 border-b border-slate-100 flex items-start justify-between gap-3 shrink-0">
                <div>
                    <h2 id="judulModalTugas" class="font-display text-lg sm:text-xl font-bold text-slate-900">
                        Tambah tugas
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Lengkapi informasi tugas perkuliahanmu.
                    </p>
                </div>
                <button
                    type="button"
                    id="btnTutupModalTugas"
                    aria-label="Tutup modal"
                    class="w-9 h-9 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer shrink-0">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <!-- Form Modal -->
            <form method="POST" action="tugas.php" id="formModalTugas" enctype="multipart/form-data" class="p-5 sm:p-6 overflow-y-auto space-y-4">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="aksi" id="inputAksiTugas" value="tambah_tugas">
                <input type="hidden" name="id_tugas" id="inputIdTugas" value="">
                <input type="hidden" name="hapus_gambar_keterangan" id="inputHapusGambarKeterangan" value="0">

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-2">
                        <label for="selectMataKuliah" class="block text-xs font-bold text-slate-800 mb-1.5">
                            Mata kuliah <span class="text-rose-600">*</span>
                        </label>
                        <div class="relative">
                            <select
                                name="nama_mata_kuliah"
                                id="selectMataKuliah"
                                required
                                class="w-full appearance-none px-3.5 py-2.5 pr-9 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                <option value="" data-link-kelompok="" data-nama-grup="">Pilih mata kuliah</option>
                                <?php foreach ($daftar_mk as $mk): ?>
                                    <option
                                        value="<?= htmlspecialchars((string) $mk['nama_mata_kuliah'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-link-kelompok="<?= htmlspecialchars((string) $mk['link_kelompok_otomatis'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-nama-grup="<?= htmlspecialchars((string) $mk['nama_grup_otomatis'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <?= htmlspecialchars((string) $mk['nama_mata_kuliah'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 text-xs pointer-events-none">
                                <i class="fa-solid fa-chevron-down"></i>
                            </span>
                        </div>
                    </div>

                    <div>
                        <label for="selectPrioritas" class="block text-xs font-bold text-slate-800 mb-1.5">
                            Prioritas
                        </label>
                        <div class="relative">
                            <select
                                name="prioritas"
                                id="selectPrioritas"
                                class="w-full appearance-none px-3.5 py-2.5 pr-9 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                <option value="rendah">Rendah</option>
                                <option value="sedang" selected>Sedang</option>
                                <option value="tinggi">Tinggi</option>
                                <option value="mendesak">Mendesak</option>
                            </select>
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 text-xs pointer-events-none">
                                <i class="fa-solid fa-chevron-down"></i>
                            </span>
                        </div>
                    </div>
                </div>

                <?php if (empty($daftar_mk)): ?>
                    <p class="text-[11px] text-amber-600 -mt-2">
                        Belum ada mata kuliah di <strong>Daftar Mata Kuliah</strong>. Tambahkan terlebih dahulu pada menu Daftar Mata Kuliah.
                    </p>
                <?php endif; ?>

                <div>
                    <label for="textareaCatatanTugas" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Catatan tugas <span class="text-rose-600">*</span>
                    </label>
                    <textarea
                        name="deskripsi_tugas"
                        id="textareaCatatanTugas"
                        rows="3"
                        required
                        placeholder="Tulis instruksi tugas"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition"></textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="inputTanggalTenggat" class="block text-xs font-bold text-slate-700 mb-1.5">
                            Tanggal tenggat *
                        </label>
                        <input
                            type="date"
                            name="tanggal_tenggat"
                            id="inputTanggalTenggat"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-slate-500 focus:ring-4 focus:ring-slate-500/10 transition">
                    </div>

                    <div>
                        <label for="inputJamTenggat" class="block text-xs font-bold text-slate-700 mb-1.5">
                            Jam tenggat *
                        </label>
                        <input
                            type="time"
                            name="jam_tenggat"
                            id="inputJamTenggat"
                            value="23:59"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-slate-500 focus:ring-4 focus:ring-slate-500/10 transition">
                    </div>
                </div>

                <div>
                    <span class="block text-xs font-bold text-slate-800 mb-1.5">
                        Jenis tugas <span class="text-rose-600">*</span>
                    </span>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl border border-slate-200 hover:border-slate-300 cursor-pointer transition select-none has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50/40">
                            <input
                                type="radio"
                                name="jenis_tugas"
                                value="individu"
                                id="radioJenisIndividu"
                                checked
                                class="w-4 h-4 text-brand-600 border-slate-300 focus:ring-brand-600/20">
                            <i class="fa-solid fa-user text-xs text-slate-600"></i>
                            <span class="text-xs font-semibold text-slate-800">Individu</span>
                        </label>

                        <label class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl border border-slate-200 hover:border-slate-300 cursor-pointer transition select-none has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50/40">
                            <input
                                type="radio"
                                name="jenis_tugas"
                                value="kelompok"
                                id="radioJenisKelompok"
                                class="w-4 h-4 text-brand-600 border-slate-300 focus:ring-brand-600/20">
                            <i class="fa-solid fa-user-group text-xs text-slate-600"></i>
                            <span class="text-xs font-semibold text-slate-800">Kelompok</span>
                        </label>
                    </div>
                </div>

                <div>
                    <label for="inputLinkUpload" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Link upload
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 text-xs pointer-events-none">
                            <i class="fa-solid fa-link"></i>
                        </span>
                        <input
                            type="url"
                            name="link_upload"
                            id="inputLinkUpload"
                            placeholder="https://..."
                            class="w-full pl-9 pr-4 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                    </div>
                </div>

                <div>
                    <label for="inputGambarKeteranganTugas" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Gambar (max 2 MB)
                    </label>
                    <input
                        type="file"
                        name="gambar_keterangan_tugas"
                        id="inputGambarKeteranganTugas"
                        accept="image/jpeg,image/png,image/webp,image/gif"
                        class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border file:border-slate-200 file:text-xs file:font-semibold file:bg-slate-50 file:text-slate-700 hover:file:bg-slate-100 rounded-xl border border-slate-200 bg-white p-1.5 cursor-pointer transition">

                    <div id="infoGambarSaatIni" class="hidden mt-2.5 p-3 rounded-xl border border-slate-200 bg-slate-50/80 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <img id="previewGambarForm" src="" alt="Pratinjau gambar keterangan" class="w-11 h-11 rounded-lg object-cover border border-slate-200 bg-white shrink-0">
                            <span id="namaGambarForm" class="text-xs font-medium text-slate-700 truncate"></span>
                        </div>
                        <button
                            type="button"
                            id="btnHapusGambarForm"
                            class="text-xs font-semibold text-rose-600 hover:text-rose-700 shrink-0 cursor-pointer">
                            Hapus gambar
                        </button>
                    </div>
                </div>

                <div id="blokLinkKelompok" class="hidden space-y-4">
                    <div>
                        <label for="inputNamaGrup" class="block text-xs font-bold text-slate-800 mb-1.5">
                            Nama grup
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 text-xs pointer-events-none">
                                <i class="fa-solid fa-users"></i>
                            </span>
                            <input
                                type="text"
                                name="nama_grup"
                                id="inputNamaGrup"
                                maxlength="100"
                                placeholder="Nama kelompok"
                                class="w-full pl-9 pr-4 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                        </div>
                    </div>

                    <div>
                        <label for="inputLinkKelompok" class="block text-xs font-bold text-slate-800 mb-1.5">
                            Link kelompok
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 text-xs pointer-events-none">
                                <i class="fa-solid fa-link"></i>
                            </span>
                            <input
                                type="url"
                                name="link_kelompok"
                                id="inputLinkKelompok"
                                placeholder="https://..."
                                class="w-full pl-9 pr-4 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                        </div>
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                    <span class="text-[11px] text-slate-400">
                        Kolom bertanda <span class="text-rose-600 font-semibold">*</span> wajib diisi.
                    </span>
                    <div class="flex items-center gap-2.5">
                        <button
                            type="button"
                            id="btnBatalModalTugas"
                            class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition cursor-pointer">
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="px-5 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-semibold shadow-sm transition cursor-pointer">
                            Simpan
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Konfirmasi Tandai Selesai & Otomatis Hapus dari Database -->
    <div id="modalKonfirmasiSelesai" class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-[2px]" role="dialog" aria-modal="true" aria-labelledby="modalKonfirmasiSelesaiTitle">
        <div class="w-full max-w-md bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden p-5 sm:p-6 space-y-5">
            <div class="flex items-start gap-3.5">
                <div class="w-11 h-11 rounded-2xl bg-emerald-50 border border-emerald-200/80 text-emerald-600 flex items-center justify-center shrink-0 text-base">
                    <i class="fa-solid fa-check-double"></i>
                </div>
                <div>
                    <h3 id="modalKonfirmasiSelesaiTitle" class="font-display text-lg font-bold text-slate-900">
                        Tandai tugas selesai?
                    </h3>
                    <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                        Tugas <strong id="labelMkSelesai" class="text-slate-800"></strong> akan ditandai selesai, dicatat pada laporan ketepatan waktu, dan <strong class="text-rose-600">otomatis dihapus dari daftar aktif</strong>.
                    </p>
                </div>
            </div>

            <form method="POST" action="tugas.php" id="formKonfirmasiSelesai" class="flex items-center justify-end gap-2.5 pt-2">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="aksi" value="tandai_selesai">
                <input type="hidden" name="id_tugas" id="inputIdTugasSelesai" value="">

                <button
                    type="button"
                    id="btnBatalKonfirmasiSelesai"
                    class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition cursor-pointer">
                    Batal
                </button>
                <button
                    type="submit"
                    class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-sm transition cursor-pointer">
                    Ya, Tandai Selesai
                </button>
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

        // Pencarian real-time di daftar tugas halaman aktif
        const cariInputTugas = document.getElementById('inputCariTugas');
        const itemsTugas = document.querySelectorAll('[data-item-tugas]');
        const teksJumlahFooter = document.getElementById('teksJumlahFooter');
        const hasilKosongTugas = document.getElementById('hasilPencarianKosong');

        cariInputTugas?.addEventListener('input', () => {
            const q = (cariInputTugas.value || '').trim().toLowerCase();
            let tampil = 0;

            itemsTugas.forEach((el) => {
                const teks = (el.getAttribute('data-cari') || '').toLowerCase();
                const cocok = q === '' || teks.includes(q);
                el.classList.toggle('hidden', !cocok);
                if (cocok) tampil++;
            });

            if (teksJumlahFooter) teksJumlahFooter.textContent = String(tampil);
            if (hasilKosongTugas) {
                hasilKosongTugas.classList.toggle('hidden', tampil > 0 || itemsTugas.length === 0);
            }
        });

        // Modal Laporan
        const modalLaporanTugas = document.getElementById('modalLaporanTugas');

        function bukaModalLaporan() {
            modalLaporanTugas?.classList.remove('hidden');
            modalLaporanTugas?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalLaporan() {
            modalLaporanTugas?.classList.add('hidden');
            modalLaporanTugas?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }
        document.getElementById('btnBukaModalLaporan')?.addEventListener('click', bukaModalLaporan);
        document.getElementById('btnTutupModalLaporan')?.addEventListener('click', tutupModalLaporan);
        document.getElementById('btnTutupLaporanBawah')?.addEventListener('click', tutupModalLaporan);
        modalLaporanTugas?.addEventListener('click', (e) => {
            if (e.target === modalLaporanTugas) tutupModalLaporan();
        });

        // Escape HTML untuk keamanan render detail
        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function isValidSafeUrl(urlStr) {
            const trimmed = String(urlStr ?? '').trim();
            if (!trimmed) return false;
            return /^https?:\/\//i.test(trimmed) || /^\.\.\//.test(trimmed);
        }

        // Modal Lihat Detail Tugas
        const modalDetailTugas = document.getElementById('modalDetailTugas');
        const detailMataKuliah = document.getElementById('detailMataKuliah');
        const detailCatatanTugas = document.getElementById('detailCatatanTugas');
        const detailBarisTautan = document.getElementById('detailBarisTautan');
        const detailKolomKelompok = document.getElementById('detailKolomKelompok');
        const detailLinkKelompokBox = document.getElementById('detailLinkKelompokBox');
        const detailKolomUpload = document.getElementById('detailKolomUpload');
        const detailLinkUploadBox = document.getElementById('detailLinkUploadBox');
        const detailBlokGambar = document.getElementById('detailBlokGambar');
        const detailGambarBox = document.getElementById('detailGambarBox');
        const btnDetailEditTugas = document.getElementById('btnDetailEditTugas');
        const btnDetailTandaiSelesai = document.getElementById('btnDetailTandaiSelesai');

        let dataTugasAktifDetail = null;

        function bukaModalDetailTugas(data) {
            if (!data) return;
            dataTugasAktifDetail = data;

            if (detailMataKuliah) {
                detailMataKuliah.textContent = data.nama_mata_kuliah || '—';
            }

            if (detailCatatanTugas) {
                detailCatatanTugas.textContent = data.deskripsi_tugas || '—';
            }

            const isKelompok = data.tipe_tugas === 'kelompok';
            const linkKelompok = String(data.tautan_grup || '').trim();
            const linkUpload = String(data.tautan_sumber_tugas || '').trim();

            const tampilKelompok = isKelompok && linkKelompok !== '';
            const tampilUpload = linkUpload !== '';

            if (detailKolomKelompok) {
                detailKolomKelompok.classList.toggle('hidden', !tampilKelompok);
                if (tampilKelompok && detailLinkKelompokBox) {
                    if (isValidSafeUrl(linkKelompok)) {
                        const safeGrp = escapeHtml(linkKelompok);
                        detailLinkKelompokBox.innerHTML = `<a href="${safeGrp}" target="_blank" rel="noopener noreferrer" class="text-brand-600 font-semibold hover:underline inline-flex items-center gap-1.5"><i class="fa-solid fa-user-group text-xs shrink-0"></i><span class="truncate">${safeGrp}</span></a>`;
                    } else {
                        detailLinkKelompokBox.textContent = linkKelompok;
                    }
                }
            }

            if (detailKolomUpload) {
                detailKolomUpload.classList.toggle('hidden', !tampilUpload);
                if (tampilUpload && detailLinkUploadBox) {
                    if (isValidSafeUrl(linkUpload)) {
                        const safeUrl = escapeHtml(linkUpload);
                        detailLinkUploadBox.innerHTML = `<a href="${safeUrl}" target="_blank" rel="noopener noreferrer" class="text-brand-600 font-semibold hover:underline inline-flex items-center gap-1.5"><i class="fa-solid fa-arrow-up-right-from-square text-xs shrink-0"></i><span class="truncate">${safeUrl}</span></a>`;
                    } else {
                        detailLinkUploadBox.textContent = linkUpload;
                    }
                }
            }

            if (detailBarisTautan) {
                detailBarisTautan.classList.toggle('hidden', !tampilKelompok && !tampilUpload);
            }

            const adaGambar = Boolean(data.url_gambar_keterangan && isValidSafeUrl(data.url_gambar_keterangan));
            if (detailBlokGambar) {
                detailBlokGambar.classList.toggle('hidden', !adaGambar);
                if (adaGambar && detailGambarBox) {
                    const safeImg = escapeHtml(data.url_gambar_keterangan);
                    const safeName = escapeHtml(data.gambar_keterangan_tugas || 'Gambar keterangan');
                    detailGambarBox.innerHTML = `
                        <div class="space-y-2.5">
                            <a href="${safeImg}" target="_blank" rel="noopener noreferrer" class="block">
                                <img src="${safeImg}" alt="${safeName}" class="max-h-60 w-full rounded-xl object-contain bg-white border border-slate-200">
                            </a>
                            <div class="flex items-center justify-between gap-2 text-[11px]">
                                <span class="text-slate-600 font-medium truncate">${safeName}</span>
                            </div>
                        </div>
                    `;
                }
            }

            modalDetailTugas?.classList.remove('hidden');
            modalDetailTugas?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalDetailTugas() {
            modalDetailTugas?.classList.add('hidden');
            modalDetailTugas?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        // Modal Tambah / Edit Tugas
        const modalTugas = document.getElementById('modalTambahTugas');
        const judulModalTugas = document.getElementById('judulModalTugas');
        const formModalTugas = document.getElementById('formModalTugas');
        const inputAksiTugas = document.getElementById('inputAksiTugas');
        const inputIdTugas = document.getElementById('inputIdTugas');
        const inputHapusGambarKeterangan = document.getElementById('inputHapusGambarKeterangan');

        const selectMataKuliah = document.getElementById('selectMataKuliah');
        const selectPrioritas = document.getElementById('selectPrioritas');
        const textareaCatatanTugas = document.getElementById('textareaCatatanTugas');
        const inputTanggalTenggat = document.getElementById('inputTanggalTenggat');
        const inputJamTenggat = document.getElementById('inputJamTenggat');
        const radioJenisIndividu = document.getElementById('radioJenisIndividu');
        const radioJenisKelompok = document.getElementById('radioJenisKelompok');
        const inputLinkUpload = document.getElementById('inputLinkUpload');
        const inputGambarKeteranganTugas = document.getElementById('inputGambarKeteranganTugas');
        const infoGambarSaatIni = document.getElementById('infoGambarSaatIni');
        const previewGambarForm = document.getElementById('previewGambarForm');
        const namaGambarForm = document.getElementById('namaGambarForm');
        const btnHapusGambarForm = document.getElementById('btnHapusGambarForm');
        const blokLinkKelompok = document.getElementById('blokLinkKelompok');
        const inputNamaGrup = document.getElementById('inputNamaGrup');
        const inputLinkKelompok = document.getElementById('inputLinkKelompok');

        const modalKonfirmasiSelesai = document.getElementById('modalKonfirmasiSelesai');
        const labelMkSelesai = document.getElementById('labelMkSelesai');
        const inputIdTugasSelesai = document.getElementById('inputIdTugasSelesai');

        function ambilMetaMataKuliah() {
            const opt = selectMataKuliah?.selectedOptions?.[0];
            if (!opt) {
                return {
                    linkKelompok: '',
                    namaGrup: ''
                };
            }
            return {
                linkKelompok: opt.getAttribute('data-link-kelompok') || '',
                namaGrup: opt.getAttribute('data-nama-grup') || '',
            };
        }

        function sinkronJenisTugas(isiOtomatisLink = false) {
            const isKelompok = Boolean(radioJenisKelompok?.checked);
            if (!isKelompok) {
                blokLinkKelompok?.classList.add('hidden');
                if (inputNamaGrup) inputNamaGrup.value = '';
                if (inputLinkKelompok) inputLinkKelompok.value = '';
                return;
            }

            blokLinkKelompok?.classList.remove('hidden');
            const metaMk = ambilMetaMataKuliah();
            if (isiOtomatisLink) {
                if (inputLinkKelompok) inputLinkKelompok.value = metaMk.linkKelompok;
                if (inputNamaGrup) inputNamaGrup.value = metaMk.namaGrup;
            }
        }

        function bukaModalTugas() {
            modalTugas?.classList.remove('hidden');
            modalTugas?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalTugas() {
            modalTugas?.classList.add('hidden');
            modalTugas?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        function bukaModalKonfirmasiSelesai(idTugas, namaMk) {
            if (inputIdTugasSelesai) inputIdTugasSelesai.value = String(idTugas);
            if (labelMkSelesai) labelMkSelesai.textContent = namaMk ? `"${namaMk}"` : 'ini';
            modalKonfirmasiSelesai?.classList.remove('hidden');
            modalKonfirmasiSelesai?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalKonfirmasiSelesai() {
            modalKonfirmasiSelesai?.classList.add('hidden');
            modalKonfirmasiSelesai?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        function resetInfoGambarForm() {
            if (inputHapusGambarKeterangan) inputHapusGambarKeterangan.value = '0';
            if (inputGambarKeteranganTugas) inputGambarKeteranganTugas.value = '';
            infoGambarSaatIni?.classList.add('hidden');
            if (previewGambarForm) previewGambarForm.src = '';
            if (namaGambarForm) namaGambarForm.textContent = '';
        }

        function triggerTambahTugas() {
            formModalTugas?.reset();
            resetInfoGambarForm();
            if (judulModalTugas) judulModalTugas.textContent = 'Tambah tugas';
            if (inputAksiTugas) inputAksiTugas.value = 'tambah_tugas';
            if (inputIdTugas) inputIdTugas.value = '';
            if (selectPrioritas) selectPrioritas.value = 'sedang';
            if (inputJamTenggat) inputJamTenggat.value = '23:59';
            if (radioJenisIndividu) radioJenisIndividu.checked = true;
            sinkronJenisTugas(false);
            bukaModalTugas();
        }

        function bukaFormEditDariData(data) {
            if (!data) return;
            formModalTugas?.reset();
            resetInfoGambarForm();

            if (judulModalTugas) judulModalTugas.textContent = 'Edit tugas';
            if (inputAksiTugas) inputAksiTugas.value = 'edit_tugas';
            if (inputIdTugas) inputIdTugas.value = String(data.id_tugas || '');

            if (selectMataKuliah) {
                selectMataKuliah.value = data.nama_mata_kuliah || '';
            }
            if (selectPrioritas) {
                selectPrioritas.value = data.prioritas || 'sedang';
            }
            if (textareaCatatanTugas) {
                textareaCatatanTugas.value = data.deskripsi_tugas || '';
            }

            if (data.tenggat_waktu) {
                const parts = String(data.tenggat_waktu).split(' ');
                if (inputTanggalTenggat && parts[0]) {
                    inputTanggalTenggat.value = parts[0];
                }
                if (inputJamTenggat && parts[1]) {
                    inputJamTenggat.value = parts[1].slice(0, 5);
                }
            }

            const isKelompok = (data.tipe_tugas === 'kelompok');
            if (radioJenisKelompok) radioJenisKelompok.checked = isKelompok;
            if (radioJenisIndividu) radioJenisIndividu.checked = !isKelompok;

            if (inputLinkUpload) {
                inputLinkUpload.value = data.tautan_sumber_tugas || '';
            }

            if (data.url_gambar_keterangan) {
                infoGambarSaatIni?.classList.remove('hidden');
                if (previewGambarForm) previewGambarForm.src = data.url_gambar_keterangan;
                if (namaGambarForm) namaGambarForm.textContent = data.gambar_keterangan_tugas || 'Gambar tersimpan';
            }

            sinkronJenisTugas(false);
            const metaMk = ambilMetaMataKuliah();
            if (isKelompok) {
                if (inputNamaGrup) inputNamaGrup.value = data.nama_grup || metaMk.namaGrup;
                if (inputLinkKelompok) inputLinkKelompok.value = data.tautan_grup || metaMk.linkKelompok;
            }

            bukaModalTugas();
        }

        btnHapusGambarForm?.addEventListener('click', () => {
            if (inputHapusGambarKeterangan) inputHapusGambarKeterangan.value = '1';
            if (inputGambarKeteranganTugas) inputGambarKeteranganTugas.value = '';
            infoGambarSaatIni?.classList.add('hidden');
            if (previewGambarForm) previewGambarForm.src = '';
            if (namaGambarForm) namaGambarForm.textContent = '';
        });

        inputGambarKeteranganTugas?.addEventListener('change', () => {
            const file = inputGambarKeteranganTugas.files?.[0];
            if (!file) return;
            if (inputHapusGambarKeterangan) inputHapusGambarKeterangan.value = '0';
            const reader = new FileReader();
            reader.onload = (ev) => {
                infoGambarSaatIni?.classList.remove('hidden');
                if (previewGambarForm && typeof ev.target?.result === 'string') {
                    previewGambarForm.src = ev.target.result;
                }
                if (namaGambarForm) namaGambarForm.textContent = file.name;
            };
            reader.readAsDataURL(file);
        });

        document.getElementById('btnBukaModalTambahTugas')?.addEventListener('click', triggerTambahTugas);
        document.querySelector('[data-buka-tambah-kosong]')?.addEventListener('click', triggerTambahTugas);

        selectMataKuliah?.addEventListener('change', () => {
            if (radioJenisKelompok?.checked) {
                sinkronJenisTugas(true);
            }
        });

        radioJenisIndividu?.addEventListener('change', () => sinkronJenisTugas(false));
        radioJenisKelompok?.addEventListener('change', () => sinkronJenisTugas(true));

        document.querySelectorAll('[data-item-tugas]').forEach((card) => {
            card.addEventListener('click', (e) => {
                if (e.target.closest('[data-stop-detail]')) return;
                const raw = card.getAttribute('data-detail-tugas');
                if (!raw) return;
                try {
                    const parsed = JSON.parse(raw);
                    bukaModalDetailTugas(parsed);
                } catch (err) {
                    // abaikan json tidak valid
                }
            });

            card.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    if (e.target.closest('[data-stop-detail]')) return;
                    e.preventDefault();
                    const raw = card.getAttribute('data-detail-tugas');
                    if (!raw) return;
                    try {
                        bukaModalDetailTugas(JSON.parse(raw));
                    } catch (err) {
                        // abaikan
                    }
                }
            });
        });

        btnDetailEditTugas?.addEventListener('click', () => {
            const snapshot = dataTugasAktifDetail;
            tutupModalDetailTugas();
            if (snapshot) bukaFormEditDariData(snapshot);
        });

        btnDetailTandaiSelesai?.addEventListener('click', () => {
            const snapshot = dataTugasAktifDetail;
            tutupModalDetailTugas();
            if (snapshot?.id_tugas) {
                bukaModalKonfirmasiSelesai(snapshot.id_tugas, snapshot.nama_mata_kuliah || '');
            }
        });

        document.getElementById('btnTutupModalDetailTugas')?.addEventListener('click', tutupModalDetailTugas);
        document.getElementById('btnTutupDetailBawah')?.addEventListener('click', tutupModalDetailTugas);
        modalDetailTugas?.addEventListener('click', (e) => {
            if (e.target === modalDetailTugas) tutupModalDetailTugas();
        });

        document.querySelectorAll('[data-edit-tugas]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const raw = btn.getAttribute('data-edit-tugas');
                if (!raw) return;

                let data = {};
                try {
                    data = JSON.parse(raw);
                } catch (err) {
                    return;
                }
                bukaFormEditDariData(data);
            });
        });

        document.querySelectorAll('[data-konfirmasi-selesai]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const idTgs = btn.getAttribute('data-id-tugas') || '';
                const mkTgs = btn.getAttribute('data-mk-tugas') || '';
                if (!idTgs) return;
                bukaModalKonfirmasiSelesai(idTgs, mkTgs);
            });
        });

        document.getElementById('btnTutupModalTugas')?.addEventListener('click', tutupModalTugas);
        document.getElementById('btnBatalModalTugas')?.addEventListener('click', tutupModalTugas);
        modalTugas?.addEventListener('click', (e) => {
            if (e.target === modalTugas) tutupModalTugas();
        });

        document.getElementById('btnBatalKonfirmasiSelesai')?.addEventListener('click', tutupModalKonfirmasiSelesai);
        modalKonfirmasiSelesai?.addEventListener('click', (e) => {
            if (e.target === modalKonfirmasiSelesai) tutupModalKonfirmasiSelesai();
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
                if (modalLaporanTugas && !modalLaporanTugas.classList.contains('hidden')) tutupModalLaporan();
                if (modalDetailTugas && !modalDetailTugas.classList.contains('hidden')) tutupModalDetailTugas();
                if (modalTugas && !modalTugas.classList.contains('hidden')) tutupModalTugas();
                if (modalKonfirmasiSelesai && !modalKonfirmasiSelesai.classList.contains('hidden')) tutupModalKonfirmasiSelesai();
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