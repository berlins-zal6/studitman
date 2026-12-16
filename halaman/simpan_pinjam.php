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

function normalisasi_posisi_foto_sp(?string $pos_str): string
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

function normalisasi_zoom_foto_sp(float|int|string $zoom_val): float
{
    $z = (float) $zoom_val;
    if ($z < 1.0 || $z > 3.0) {
        return 1.0;
    }
    return round($z, 2);
}

function normalisasi_tanggal_sp(string $tgl, string $fallback_tgl): string
{
    $tgl = trim($tgl);
    if ($tgl !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
        return $tgl;
    }
    return $fallback_tgl;
}

function normalisasi_tanggal_opsional_sp(string $tgl): ?string
{
    $tgl = trim($tgl);
    if ($tgl !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
        return $tgl;
    }
    return null;
}

function hapus_file_bukti_sp(?string $nama_file): void
{
    $bersih = basename((string) $nama_file);
    if ($bersih === '') {
        return;
    }
    $path = __DIR__ . '/../unggah/bukti_simpan_pinjam/' . $bersih;
    if (is_file($path)) {
        @unlink($path);
    }
}

function unggah_foto_bukti_sp(string $field_name, int $id_pengguna): array
{
    if (!isset($_FILES[$field_name]) || ($_FILES[$field_name]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['file' => null, 'error' => ''];
    }

    $err_code = (int) $_FILES[$field_name]['error'];
    if ($err_code !== UPLOAD_ERR_OK) {
        return ['file' => null, 'error' => 'Gagal mengunggah foto bukti transaksi.'];
    }

    $tmp_name = (string) $_FILES[$field_name]['tmp_name'];
    $ukuran   = (int) ($_FILES[$field_name]['size'] ?? 0);
    $max_size = 5 * 1024 * 1024; // 5 MB

    if ($ukuran <= 0 || $ukuran > $max_size) {
        return ['file' => null, 'error' => 'Ukuran foto bukti maksimal 5 MB.'];
    }

    $info_img = @getimagesize($tmp_name);
    $mime     = $info_img['mime'] ?? '';
    $ext_map  = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
    ];

    if (!isset($ext_map[$mime])) {
        return ['file' => null, 'error' => 'Format foto bukti harus JPG atau PNG.'];
    }

    $dir_upload = __DIR__ . '/../unggah/bukti_simpan_pinjam';
    if (!is_dir($dir_upload)) {
        @mkdir($dir_upload, 0775, true);
    }

    $nama_unik = 'bukti_' . $id_pengguna . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext_map[$mime];
    $tujuan    = $dir_upload . '/' . $nama_unik;

    if (!move_uploaded_file($tmp_name, $tujuan)) {
        return ['file' => null, 'error' => 'Gagal menyimpan file foto bukti ke folder server.'];
    }

    return ['file' => $nama_unik, 'error' => ''];
}

$aksi_post = $_POST['aksi'] ?? '';

// CREATE: Tambah catatan simpan/pinjam baru dari modal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $aksi_post === 'tambah_simpan_pinjam') {
    $jenis_raw     = strtolower(trim((string) ($_POST['jenis_transaksi'] ?? '')));
    $tgl_perangkat = normalisasi_tanggal_sp((string) ($_POST['tanggal_perangkat'] ?? ''), date('Y-m-d'));

    $tanggal_mulai    = normalisasi_tanggal_sp((string) ($_POST['tanggal'] ?? ''), $tgl_perangkat);
    $tanggal_estimasi = normalisasi_tanggal_opsional_sp((string) ($_POST['tanggal_estimasi'] ?? ''));
    $nominal_raw      = preg_replace('/[^0-9]/', '', (string) ($_POST['nominal'] ?? ''));
    $nominal          = (float) $nominal_raw;
    $nama_pihak       = trim((string) ($_POST['nama'] ?? ''));
    $keterangan       = trim((string) ($_POST['keterangan'] ?? ''));

    if (in_array($jenis_raw, ['simpan', 'piutang', 'masuk', 'simpanan'], true)) {
        $kategori_db = 'piutang';
        $jenis_ui    = 'simpan';
    } elseif (in_array($jenis_raw, ['pinjam', 'utang', 'keluar', 'pinjaman'], true)) {
        $kategori_db = 'utang';
        $jenis_ui    = 'pinjam';
    } else {
        $kategori_db = '';
        $jenis_ui    = '';
    }

    if ($nama_pihak === '') {
        $nama_pihak = $keterangan !== ''
            ? mb_substr($keterangan, 0, 150, 'UTF-8')
            : ($jenis_ui === 'simpan' ? 'Simpanan' : 'Pinjaman');
    } else {
        $nama_pihak = mb_substr($nama_pihak, 0, 150, 'UTF-8');
    }

    $hasil_upload    = unggah_foto_bukti_sp('foto_bukti', $id_pengguna);
    $nama_file_bukti = $hasil_upload['file'];
    $error_upload    = $hasil_upload['error'];

    if ($error_upload !== '') {
        $pesan_alert = $error_upload;
        $tipe_alert  = 'warning';
    } elseif ($kategori_db === '' || $nominal <= 0) {
        $pesan_alert = 'Mohon lengkapi jenis transaksi dan nominal dengan benar.';
        $tipe_alert  = 'warning';
    } else {
        $sisa_sekarang = $nominal;
        $ket_simpan    = $keterangan !== '' ? $keterangan : null;

        $sql_ins = "INSERT INTO simpan_pinjam
                        (id_pengguna, kategori, nama, nominal, sisa_sekarang, keterangan, tanggal_mulai, tanggal_estimasi, foto_bukti)
                    VALUES
                        (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt_ins = mysqli_prepare($koneksi, $sql_ins);
        if ($stmt_ins) {
            mysqli_stmt_bind_param(
                $stmt_ins,
                'issddssss',
                $id_pengguna,
                $kategori_db,
                $nama_pihak,
                $nominal,
                $sisa_sekarang,
                $ket_simpan,
                $tanggal_mulai,
                $tanggal_estimasi,
                $nama_file_bukti
            );
            if (mysqli_stmt_execute($stmt_ins)) {
                mysqli_stmt_close($stmt_ins);
                header("Location: simpan_pinjam.php?status_sp=berhasil");
                exit;
            }
            mysqli_stmt_close($stmt_ins);
        }

        $pesan_alert = 'Gagal menyimpan catatan simpan/pinjam ke database.';
        $tipe_alert  = 'error';
    }
}

// UPDATE penuh catatan (Edit CRUD)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $aksi_post === 'edit_item') {
    $id_sp            = (int) ($_POST['id_simpan_pinjam'] ?? 0);
    $jenis_raw        = strtolower(trim((string) ($_POST['jenis_transaksi'] ?? '')));
    $nama_edit        = mb_substr(trim((string) ($_POST['nama'] ?? '')), 0, 150, 'UTF-8');
    $nominal_edit     = (float) preg_replace('/[^0-9]/', '', (string) ($_POST['nominal'] ?? ''));
    $tanggal_mulai    = normalisasi_tanggal_sp((string) ($_POST['tanggal_mulai'] ?? ''), date('Y-m-d'));
    $tanggal_estimasi = normalisasi_tanggal_opsional_sp((string) ($_POST['tanggal_estimasi'] ?? ''));
    $keterangan_edit  = trim((string) ($_POST['keterangan'] ?? ''));

    $kategori_edit = in_array($jenis_raw, ['simpan', 'piutang', 'masuk', 'simpanan'], true)
        ? 'piutang'
        : (in_array($jenis_raw, ['pinjam', 'utang', 'keluar', 'pinjaman'], true) ? 'utang' : '');

    $stmt_cek = mysqli_prepare(
        $koneksi,
        "SELECT id_simpan_pinjam, foto_bukti FROM simpan_pinjam WHERE id_simpan_pinjam = ? AND id_pengguna = ? LIMIT 1"
    );
    $row_sp = null;
    if ($stmt_cek) {
        mysqli_stmt_bind_param($stmt_cek, 'ii', $id_sp, $id_pengguna);
        mysqli_stmt_execute($stmt_cek);
        $res_cek = mysqli_stmt_get_result($stmt_cek);
        $row_sp  = mysqli_fetch_assoc($res_cek);
        mysqli_stmt_close($stmt_cek);
    }

    if (!$row_sp) {
        $pesan_alert = 'Catatan simpan/pinjam tidak ditemukan.';
        $tipe_alert  = 'error';
    } else {
        $hasil_upload = unggah_foto_bukti_sp('foto_bukti_edit', $id_pengguna);
        if ($hasil_upload['error'] !== '') {
            $pesan_alert = $hasil_upload['error'];
            $tipe_alert  = 'warning';
        } elseif ($kategori_edit === '' || $nama_edit === '' || $nominal_edit <= 0) {
            $pesan_alert = 'Mohon lengkapi jenis, nama catatan, dan nominal dengan benar.';
            $tipe_alert  = 'warning';
        } else {
            $bukti_final = $row_sp['foto_bukti'] ?? null;
            if ($hasil_upload['file'] !== null) {
                hapus_file_bukti_sp($bukti_final);
                $bukti_final = $hasil_upload['file'];
            }

            $ket_final     = $keterangan_edit !== '' ? $keterangan_edit : null;
            $sisa_disimpan = $nominal_edit;

            $sql_edit = "UPDATE simpan_pinjam
                         SET kategori = ?, nama = ?, nominal = ?, sisa_sekarang = ?,
                             keterangan = ?, tanggal_mulai = ?, tanggal_estimasi = ?, foto_bukti = ?
                         WHERE id_simpan_pinjam = ? AND id_pengguna = ?";
            $stmt_edit = mysqli_prepare($koneksi, $sql_edit);
            if ($stmt_edit) {
                mysqli_stmt_bind_param(
                    $stmt_edit,
                    'ssddssssii',
                    $kategori_edit,
                    $nama_edit,
                    $nominal_edit,
                    $sisa_disimpan,
                    $ket_final,
                    $tanggal_mulai,
                    $tanggal_estimasi,
                    $bukti_final,
                    $id_sp,
                    $id_pengguna
                );
                if (mysqli_stmt_execute($stmt_edit)) {
                    mysqli_stmt_close($stmt_edit);
                    header("Location: simpan_pinjam.php?status_sp=diperbarui");
                    exit;
                }
                mysqli_stmt_close($stmt_edit);
            }

            $pesan_alert = 'Gagal memperbarui catatan simpan/pinjam.';
            $tipe_alert  = 'error';
        }
    }
}

// TAMBAH nominal, ANGSUR (kurangi nominal), LUNASI / HAPUS (hapus catatan)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($aksi_post, ['tambah_item', 'angsur_item', 'lunasi_item', 'hapus_item'], true)) {
    $id_sp    = (int) ($_POST['id_simpan_pinjam'] ?? 0);
    $ket_aksi = trim((string) ($_POST['keterangan_aksi'] ?? ''));

    $stmt_cek = mysqli_prepare(
        $koneksi,
        "SELECT id_simpan_pinjam, nominal, sisa_sekarang, keterangan, foto_bukti
         FROM simpan_pinjam
         WHERE id_simpan_pinjam = ? AND id_pengguna = ?
         LIMIT 1"
    );
    $row_sp = null;
    if ($stmt_cek) {
        mysqli_stmt_bind_param($stmt_cek, 'ii', $id_sp, $id_pengguna);
        mysqli_stmt_execute($stmt_cek);
        $res_cek = mysqli_stmt_get_result($stmt_cek);
        $row_sp  = mysqli_fetch_assoc($res_cek);
        mysqli_stmt_close($stmt_cek);
    }

    if (!$row_sp) {
        $pesan_alert = 'Catatan simpan/pinjam tidak ditemukan.';
        $tipe_alert  = 'error';
    } else {
        $nominal_lama = (float) ($row_sp['nominal'] ?? 0);
        $bukti_lama   = $row_sp['foto_bukti'] ?? null;
        $ket_lama     = trim((string) ($row_sp['keterangan'] ?? ''));

        if ($aksi_post === 'lunasi_item' || $aksi_post === 'hapus_item') {
            $sql_del = "DELETE FROM simpan_pinjam WHERE id_simpan_pinjam = ? AND id_pengguna = ?";
            $stmt_del = mysqli_prepare($koneksi, $sql_del);
            if ($stmt_del) {
                mysqli_stmt_bind_param($stmt_del, 'ii', $id_sp, $id_pengguna);
                if (mysqli_stmt_execute($stmt_del)) {
                    mysqli_stmt_close($stmt_del);
                    hapus_file_bukti_sp($bukti_lama);
                    $kode = $aksi_post === 'lunasi_item' ? 'dilunasi' : 'dihapus';
                    header("Location: simpan_pinjam.php?status_sp={$kode}");
                    exit;
                }
                mysqli_stmt_close($stmt_del);
            }
            $pesan_alert = 'Gagal menghapus catatan simpan/pinjam.';
            $tipe_alert  = 'error';
        } elseif ($aksi_post === 'tambah_item') {
            $nilai_tambah = (float) preg_replace('/[^0-9]/', '', (string) ($_POST['nominal_aksi'] ?? ''));
            if ($nilai_tambah <= 0) {
                $pesan_alert = 'Masukkan nominal penambahan yang valid.';
                $tipe_alert  = 'warning';
            } else {
                $hasil_upload_aksi = unggah_foto_bukti_sp('foto_bukti_aksi', $id_pengguna);
                if ($hasil_upload_aksi['error'] !== '') {
                    $pesan_alert = $hasil_upload_aksi['error'];
                    $tipe_alert  = 'warning';
                } else {
                    $nominal_baru = $nominal_lama + $nilai_tambah;
                    $sisa_baru    = $nominal_baru;
                    $bukti_baru   = $hasil_upload_aksi['file'] ?? $bukti_lama;
                    $log_teks     = 'Tambah +' . number_format($nilai_tambah, 0, ',', '.');
                    if ($ket_aksi !== '') {
                        $log_teks .= ": {$ket_aksi}";
                    }
                    $ket_gabung = $ket_lama !== '' ? "{$ket_lama} | {$log_teks}" : $log_teks;

                    $sql_upd = "UPDATE simpan_pinjam
                                SET nominal = ?, sisa_sekarang = ?, keterangan = ?, foto_bukti = ?
                                WHERE id_simpan_pinjam = ? AND id_pengguna = ?";
                    $stmt_upd = mysqli_prepare($koneksi, $sql_upd);
                    if ($stmt_upd) {
                        mysqli_stmt_bind_param(
                            $stmt_upd,
                            'ddssii',
                            $nominal_baru,
                            $sisa_baru,
                            $ket_gabung,
                            $bukti_baru,
                            $id_sp,
                            $id_pengguna
                        );
                        if (mysqli_stmt_execute($stmt_upd)) {
                            mysqli_stmt_close($stmt_upd);
                            header("Location: simpan_pinjam.php?status_sp=ditambah");
                            exit;
                        }
                        mysqli_stmt_close($stmt_upd);
                    }
                    $pesan_alert = 'Gagal menambahkan nominal simpan/pinjam.';
                    $tipe_alert  = 'error';
                }
            }
        } elseif ($aksi_post === 'angsur_item') {
            $nilai_angsur = (float) preg_replace('/[^0-9]/', '', (string) ($_POST['nominal_aksi'] ?? ''));
            if ($nilai_angsur <= 0) {
                $pesan_alert = 'Masukkan nominal angsuran yang valid.';
                $tipe_alert  = 'warning';
            } else {
                $hasil_upload_aksi = unggah_foto_bukti_sp('foto_bukti_aksi', $id_pengguna);
                if ($hasil_upload_aksi['error'] !== '') {
                    $pesan_alert = $hasil_upload_aksi['error'];
                    $tipe_alert  = 'warning';
                } else {
                    $nominal_sisa = $nominal_lama - $nilai_angsur;

                    if ($nominal_sisa <= 0.0) {
                        $sql_del = "DELETE FROM simpan_pinjam WHERE id_simpan_pinjam = ? AND id_pengguna = ?";
                        $stmt_del = mysqli_prepare($koneksi, $sql_del);
                        if ($stmt_del) {
                            mysqli_stmt_bind_param($stmt_del, 'ii', $id_sp, $id_pengguna);
                            if (mysqli_stmt_execute($stmt_del)) {
                                mysqli_stmt_close($stmt_del);
                                hapus_file_bukti_sp($bukti_lama);
                                hapus_file_bukti_sp($hasil_upload_aksi['file']);
                                header("Location: simpan_pinjam.php?status_sp=dilunasi");
                                exit;
                            }
                            mysqli_stmt_close($stmt_del);
                        }
                        $pesan_alert = 'Gagal melunasi catatan simpan/pinjam.';
                        $tipe_alert  = 'error';
                    } else {
                        $bukti_baru = $hasil_upload_aksi['file'] ?? $bukti_lama;
                        $log_teks   = 'Angsur -' . number_format($nilai_angsur, 0, ',', '.');
                        if ($ket_aksi !== '') {
                            $log_teks .= ": {$ket_aksi}";
                        }
                        $ket_gabung = $ket_lama !== '' ? "{$ket_lama} | {$log_teks}" : $log_teks;

                        $sql_upd = "UPDATE simpan_pinjam
                                    SET nominal = ?, sisa_sekarang = ?, keterangan = ?, foto_bukti = ?
                                    WHERE id_simpan_pinjam = ? AND id_pengguna = ?";
                        $stmt_upd = mysqli_prepare($koneksi, $sql_upd);
                        if ($stmt_upd) {
                            mysqli_stmt_bind_param(
                                $stmt_upd,
                                'ddssii',
                                $nominal_sisa,
                                $nominal_sisa,
                                $ket_gabung,
                                $bukti_baru,
                                $id_sp,
                                $id_pengguna
                            );
                            if (mysqli_stmt_execute($stmt_upd)) {
                                mysqli_stmt_close($stmt_upd);
                                header("Location: simpan_pinjam.php?status_sp=diangsur");
                                exit;
                            }
                            mysqli_stmt_close($stmt_upd);
                        }
                        $pesan_alert = 'Gagal mencatat angsuran simpan/pinjam.';
                        $tipe_alert  = 'error';
                    }
                }
            }
        }
    }
}

if (isset($_GET['status_sp'])) {
    $pesan_alert = match ($_GET['status_sp']) {
        'berhasil'   => 'Catatan simpan/pinjam berhasil disimpan.',
        'diperbarui' => 'Catatan simpan/pinjam berhasil diperbarui.',
        'ditambah'   => 'Nominal simpan/pinjam berhasil ditambahkan.',
        'diangsur'   => 'Angsuran berhasil dicatat dan nominal telah berkurang.',
        'dilunasi'   => 'Catatan simpan/pinjam telah lunas dan dihapus dari riwayat.',
        'dihapus'    => 'Catatan simpan/pinjam berhasil dihapus.',
        default      => '',
    };
    $tipe_alert = $pesan_alert !== '' ? 'success' : 'info';
}

// READ Profil Pengguna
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

$posisi_foto = normalisasi_posisi_foto_sp((string) ($_SESSION['foto_profil_pos_' . $id_pengguna] ?? '50% 50%'));
$zoom_foto   = normalisasi_zoom_foto_sp($_SESSION['foto_profil_zoom_' . $id_pengguna] ?? 1.0);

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

function format_rupiah_sp(float $angka): string
{
    $negatif = $angka < 0 ? '-' : '';
    return 'Rp ' . $negatif . number_format(abs($angka), 0, ',', '.');
}

function format_tanggal_sp(?string $date_str): string
{
    if (!$date_str) {
        return '-';
    }
    $ts = strtotime($date_str);
    if ($ts === false) {
        return $date_str;
    }
    $bulan = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des'
    ];
    $tgl = date('j', $ts);
    $bln = $bulan[(int) date('n', $ts)] ?? '';
    $thn = date('Y', $ts);
    return "{$tgl} {$bln} {$thn}";
}

// READ: Ambil riwayat simpan_pinjam & hitung total simpan dan pinjam
$total_simpan = 0.0;
$total_pinjam = 0.0;
$daftar_sp    = [];
$daftar_tahun = [date('Y')];

$sql_list = "SELECT
                id_simpan_pinjam,
                kategori,
                nama,
                nominal,
                sisa_sekarang,
                keterangan,
                tanggal_mulai,
                tanggal_diperbarui,
                tanggal_estimasi,
                foto_bukti
             FROM simpan_pinjam
             WHERE id_pengguna = ?
             ORDER BY tanggal_mulai DESC, id_simpan_pinjam DESC";

$stmt_list = mysqli_prepare($koneksi, $sql_list);
if ($stmt_list) {
    mysqli_stmt_bind_param($stmt_list, 'i', $id_pengguna);
    mysqli_stmt_execute($stmt_list);
    $res_list = mysqli_stmt_get_result($stmt_list);
    while ($row = mysqli_fetch_assoc($res_list)) {
        $kat_raw = strtolower(trim((string) ($row['kategori'] ?? '')));
        $nilai   = (float) ($row['nominal'] ?? 0);

        if ($kat_raw === 'piutang') {
            $jenis_norm = 'simpan';
            $total_simpan += $nilai;
        } else {
            $jenis_norm = 'pinjam';
            $total_pinjam += $nilai;
        }

        $ts_item  = strtotime((string) ($row['tanggal_mulai'] ?? ''));
        $thn_item = $ts_item !== false ? date('Y', $ts_item) : date('Y');
        $bln_item = $ts_item !== false ? date('m', $ts_item) : date('m');

        if (!in_array($thn_item, $daftar_tahun, true)) {
            $daftar_tahun[] = $thn_item;
        }

        $judul_sp = trim((string) ($row['nama'] ?? '')) ?: ($jenis_norm === 'simpan' ? 'Simpanan' : 'Pinjaman');
        $ket_sp   = trim((string) ($row['keterangan'] ?? ''));

        $row['jenis_norm']     = $jenis_norm;
        $row['nominal_num']    = $nilai;
        $row['tahun_item']     = $thn_item;
        $row['bulan_item']     = $bln_item;
        $row['judul_sp']       = $judul_sp;
        $row['ket_sp']         = $ket_sp;
        $row['tanggal_tampil'] = format_tanggal_sp($row['tanggal_mulai'] ?? '');
        $row['nominal_tampil'] = ($jenis_norm === 'simpan' ? '+ ' : '- ') . format_rupiah_sp($nilai);
        $daftar_sp[]           = $row;
    }
    mysqli_stmt_close($stmt_list);
}

rsort($daftar_tahun);

$jumlah_catatan = count($daftar_sp);

$data_sp_json = array_map(static function ($item) {
    return [
        'id_simpan_pinjam' => (int) $item['id_simpan_pinjam'],
        'jenis'            => (string) $item['jenis_norm'],
        'nama'             => (string) $item['judul_sp'],
        'keterangan'       => (string) $item['ket_sp'],
        'nominal'          => (float) $item['nominal_num'],
        'tanggal_mulai'    => (string) ($item['tanggal_mulai'] ?? ''),
        'tanggal_estimasi' => (string) ($item['tanggal_estimasi'] ?? ''),
        'tahun'            => (string) $item['tahun_item'],
        'bulan'            => (string) $item['bulan_item'],
        'tanggal_tampil'   => (string) $item['tanggal_tampil'],
        'nominal_tampil'   => (string) $item['nominal_tampil'],
        'cari'             => strtolower(trim(
            $item['judul_sp'] . ' ' . $item['ket_sp'] . ' ' .
                ($item['jenis_norm'] === 'simpan' ? 'simpan piutang simpanan' : 'pinjam utang pinjaman')
        )),
    ];
}, $daftar_sp);

// Hitung badge notifikasi belum dibaca untuk topbar simpan_pinjam.php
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

$filter_awal = strtolower(trim((string) ($_GET['jenis'] ?? 'semua')));
if (!in_array($filter_awal, ['semua', 'simpan', 'pinjam'], true)) {
    $filter_awal = 'semua';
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

$tanggal_bawaan = date('Y-m-d');
$jam_bawaan     = date('H:i');
$tahun_sekarang = date('Y');

$daftar_bulan_id = [
    '01' => 'Januari',
    '02' => 'Februari',
    '03' => 'Maret',
    '04' => 'April',
    '05' => 'Mei',
    '06' => 'Juni',
    '07' => 'Juli',
    '08' => 'Agustus',
    '09' => 'September',
    '10' => 'Oktober',
    '11' => 'November',
    '12' => 'Desember',
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Simpan Pinjam - Studitman</title>
    <link rel="icon" type="image/png" href="../aset/logo_studitman.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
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

        @media print {
            body * {
                visibility: hidden !important;
            }

            #areaCetakLaporanSp,
            #areaCetakLaporanSp * {
                visibility: visible !important;
            }

            #areaCetakLaporanSp {
                position: static !important;
                width: 100% !important;
                max-width: 100% !important;
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                margin: 0 !important;
            }

            .no-print {
                display: none !important;
            }
        }
    </style>
</head>

<body class="bg-slate-50/80 text-slate-900 min-h-screen overflow-x-hidden">
    <div class="min-h-screen lg:flex">

        <!-- Overlay Mobile Sidebar -->
        <div id="sidebarOverlay" class="fixed inset-0 bg-slate-900/40 z-30 hidden lg:hidden"></div>

        <!-- Sidebar Kiri (tetap di satu layar pada desktop) -->
        <aside id="sidebar" class="fixed inset-y-0 left-0 z-40 w-64 max-w-[82vw] lg:max-w-none h-dvh bg-white border-r border-slate-200/80 flex flex-col justify-between overflow-y-auto transform -translate-x-full lg:translate-x-0 transition-transform duration-200 ease-out shrink-0">
            <div>
                <div class="h-16 px-6 border-b border-slate-100 flex items-center justify-between shrink-0">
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
                                <button type="button" onclick="toggleSubmenu('submenuTransaksi', 'chevronTransaksi')" class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl bg-brand-50/70 text-brand-700 font-semibold transition cursor-pointer">
                                    <span class="flex items-center gap-3">
                                        <i class="fa-solid fa-wallet w-4 text-center text-brand-600"></i>
                                        <span>Transaksi</span>
                                    </span>
                                    <i id="chevronTransaksi" class="fa-solid fa-chevron-up text-xs text-brand-600 transition-transform"></i>
                                </button>
                                <ul id="submenuTransaksi" class="mt-1 ml-7 space-y-1">
                                    <li>
                                        <a href="transaksi.php" class="block px-3 py-1.5 rounded-lg text-slate-500 hover:bg-slate-50 hover:text-slate-800">
                                            Uang Masuk/Keluar
                                        </a>
                                    </li>
                                    <li>
                                        <a href="simpan_pinjam.php" class="block px-3 py-1.5 rounded-lg text-brand-700 font-semibold hover:bg-brand-50/60">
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

            <div class="p-4 border-t border-slate-100 space-y-1 text-sm shrink-0">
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
                <div class="flex items-center gap-3 min-w-0">
                    <button id="openSidebarBtn" class="lg:hidden w-9 h-9 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 flex items-center justify-center shrink-0" aria-label="Buka menu">
                        <i class="fa-solid fa-bars"></i>
                    </button>
                    <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-sm truncate">
                        <a href="transaksi.php" class="font-display font-bold text-slate-800 hover:text-brand-600 transition shrink-0">
                            Transaksi
                        </a>
                        <span class="text-slate-300">/</span>
                        <span class="text-slate-400 font-medium truncate">Simpan Pinjam</span>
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
                            class="w-9 h-9 rounded-full bg-brand-600 text-white text-xs font-bold overflow-hidden flex items-center justify-center hover:ring-2 hover:ring-brand-500/30 transition">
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

            <!-- Konten Simpan Pinjam -->
            <main class="flex-1 px-4 sm:px-8 py-7 max-w-6xl w-full mx-auto space-y-6">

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

                <!-- Header Sapaan & Tombol Aksi -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="min-w-0">
                        <h1 class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 break-words">
                            Simpan Pinjam
                        </h1>
                    </div>

                    <?php if (!empty($daftar_sp)): ?>
                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                        <button
                            type="button"
                            id="btnLihatLaporanSp"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-sm font-semibold shadow-2xs transition cursor-pointer">
                            <i class="fa-regular fa-file-lines text-xs text-brand-700"></i>
                            <span>Lihat Laporan</span>
                        </button>
                        <button
                            type="button"
                            data-open-modal-sp
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                            <i class="fa-solid fa-plus text-xs"></i>
                            <span>Catat simpan/pinjam</span>
                        </button>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if (empty($daftar_sp)): ?>
                    <section class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs p-8 sm:p-10 text-center space-y-4">
                        <div class="w-12 h-12 rounded-2xl bg-brand-50 text-brand-600 flex items-center justify-center mx-auto">
                            <i class="fa-solid fa-wallet text-lg"></i>
                        </div>
                        <div class="space-y-1">
                            <h2 class="font-display text-lg font-bold text-slate-900">Belum ada catatan simpan/pinjam</h2>
                            <p class="text-sm text-slate-500">Catat simpanan atau pinjaman pertama Anda untuk mulai melihat ringkasannya.</p>
                        </div>
                        <button
                            type="button"
                            data-open-modal-sp
                            class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                            <i class="fa-solid fa-plus text-xs"></i>
                            <span>Catat simpan/pinjam</span>
                        </button>
                    </section>
                <?php else: ?>
                <!-- Kartu Ringkasan Total Simpan & Total Pinjam -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <!-- Total Simpan (kategori: piutang) -->
                    <div class="rounded-2xl bg-gradient-to-br from-brand-700 via-brand-800 to-brand-900 text-white p-6 sm:p-7 shadow-md shadow-brand-800/15 flex flex-col justify-between min-h-[164px]">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-medium text-blue-100">Total Simpan</span>
                            <span class="w-9 h-9 rounded-lg bg-white/15 flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-wallet text-sm text-white"></i>
                            </span>
                        </div>
                        <div class="my-3">
                            <p id="ringkasanTotalSimpan" class="font-display text-2xl sm:text-4xl font-extrabold tracking-tight break-words">
                                <?= htmlspecialchars(format_rupiah_sp($total_simpan), ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                        <p class="text-xs text-blue-100/80">Total dana yang disimpan</p>
                    </div>

                    <!-- Total Pinjam (kategori: utang) -->
                    <div class="rounded-2xl bg-white border border-slate-200/80 p-6 sm:p-7 shadow-2xs flex flex-col justify-between min-h-[164px]">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-medium text-slate-500">Total Pinjam</span>
                            <button
                                type="button"
                                onclick="pilihFilterSp('pinjam')"
                                aria-label="Filter total pinjam"
                                class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-slate-200/70 text-slate-600 flex items-center justify-center transition shrink-0 cursor-pointer">
                                <i class="fa-solid fa-arrow-right text-sm"></i>
                            </button>
                        </div>
                        <div class="my-3">
                            <p id="ringkasanTotalPinjam" class="font-display text-2xl sm:text-4xl font-extrabold tracking-tight text-slate-900 break-words">
                                <?= htmlspecialchars(format_rupiah_sp($total_pinjam), ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                        <p class="text-xs text-slate-400">Total dana yang dipinjam</p>
                    </div>
                </div>

                <!-- Grafik & Analisis Sistem Pendukung Keputusan (SPK) Berdasarkan Filter -->
                <section aria-labelledby="heading-grafik-spk-sp" class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs p-6">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-slate-100">
                        <div>
                            <h2 id="heading-grafik-spk-sp" class="font-display text-lg font-bold text-slate-900">
                                Grafik &amp; Analisis Simpan Pinjam
                            </h2>
                            <p id="subjudulSpkFilterSp" class="text-xs text-slate-400 mt-0.5">
                                Evaluasi berdasarkan filter aktif.
                            </p>
                        </div>
                        <span id="badgeStatusSpkSp" class="px-3 py-1 rounded-full bg-brand-50 text-brand-700 text-xs font-semibold shrink-0 self-start sm:self-auto">
                            Mode SPK Aktif
                        </span>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 pt-5 items-center">
                        <div class="lg:col-span-7">
                            <div class="relative h-60 w-full">
                                <canvas id="chartSimpanPinjamSpk"></canvas>
                            </div>
                        </div>

                        <div class="lg:col-span-5 space-y-3">
                            <div class="grid grid-cols-2 gap-3">
                                <div class="p-3.5 rounded-xl border border-slate-100 bg-slate-50/70">
                                    <p class="text-[11px] font-medium text-slate-400">Total Simpan (Filter)</p>
                                    <p id="spkTotalSimpan" class="font-display text-sm sm:text-base font-bold text-brand-700 mt-1 break-words">
                                        Rp 0
                                    </p>
                                </div>
                                <div class="p-3.5 rounded-xl border border-slate-100 bg-slate-50/70">
                                    <p class="text-[11px] font-medium text-slate-400">Total Pinjam (Filter)</p>
                                    <p id="spkTotalPinjam" class="font-display text-sm sm:text-base font-bold text-amber-600 mt-1 break-words">
                                        Rp 0
                                    </p>
                                </div>
                            </div>

                            <div class="p-3.5 rounded-xl border border-slate-100 bg-slate-50/70 flex items-center justify-between gap-3">
                                <div>
                                    <p class="text-[11px] font-medium text-slate-400">Selisih Simpan - Pinjam</p>
                                    <p id="spkSelisihSp" class="font-display text-sm sm:text-base font-bold text-slate-900 mt-0.5">
                                        Rp 0
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p class="text-[11px] font-medium text-slate-400">Rasio Pinjam / Simpan</p>
                                    <p id="spkRasioSp" class="font-display text-sm sm:text-base font-bold text-brand-700 mt-0.5">
                                        0%
                                    </p>
                                </div>
                            </div>

                            <div id="kotakRekomendasiSpkSp" class="p-4 rounded-xl border border-brand-100 bg-brand-50/50">
                                <p class="text-xs font-bold text-brand-800 flex items-center gap-1.5">
                                    <i class="fa-solid fa-lightbulb text-brand-600"></i>
                                    <span>Rekomendasi Keputusan Simpan Pinjam</span>
                                </p>
                                <p id="teksRekomendasiSpkSp" class="text-xs text-slate-600 mt-1 leading-relaxed">
                                    Tambahkan atau sesuaikan filter catatan untuk melihat rekomendasi simpan pinjam.
                                </p>
                            </div>
                        </div>
                    </div>
                </section>
                <?php endif; ?>

                <!-- Card Riwayat Simpan/Pinjam -->
                <section aria-labelledby="heading-riwayat-sp" class="<?= empty($daftar_sp) ? 'hidden ' : ''; ?>rounded-2xl bg-white border border-slate-200/80 shadow-2xs overflow-hidden">
                    <div class="p-6 pb-4 flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <h2 id="heading-riwayat-sp" class="font-display text-lg font-bold text-slate-900">
                                Riwayat Simpan/Pinjam
                            </h2>
                        </div>
                        <span id="badgeTotalCatatanSp" class="px-3 py-1 rounded-full bg-slate-100 text-slate-600 text-xs font-medium shrink-0">
                            <?= $jumlah_catatan; ?> catatan
                        </span>
                    </div>

                    <div class="px-6 pb-5 space-y-3.5">
                        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3.5">
                            <div class="relative flex-1 max-w-md">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                    <i class="fa-solid fa-magnifying-glass text-xs"></i>
                                </span>
                                <input
                                    type="text"
                                    id="inputCariSp"
                                    autocomplete="off"
                                    placeholder="Cari Transaksi anda"
                                    class="w-full pl-9 pr-4 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            </div>

                            <div class="flex flex-wrap items-center gap-2.5">
                                <!-- Filter Bulan (Dropdown) -->
                                <select
                                    id="filterBulanSp"
                                    aria-label="Filter simpan pinjam berdasarkan bulan"
                                    class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                    <option value="semua">Semua Bulan</option>
                                    <?php foreach ($daftar_bulan_id as $kode_bln => $nama_bln): ?>
                                        <option value="<?= htmlspecialchars($kode_bln, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?= htmlspecialchars($nama_bln, ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <!-- Filter Tahun (Dropdown) -->
                                <select
                                    id="filterTahunSp"
                                    aria-label="Filter simpan pinjam berdasarkan tahun"
                                    class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                    <option value="semua">Semua Tahun</option>
                                    <?php foreach ($daftar_tahun as $thn_opsi): ?>
                                        <option value="<?= htmlspecialchars($thn_opsi, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?= htmlspecialchars($thn_opsi, ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <!-- Filter Jenis (Dropdown) -->
                                <select
                                    id="filterJenisSp"
                                    aria-label="Filter jenis simpan pinjam"
                                    class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                    <option value="semua" <?= $filter_awal === 'semua' ? 'selected' : ''; ?>>Semua Jenis</option>
                                    <option value="simpan" <?= $filter_awal === 'simpan' ? 'selected' : ''; ?>>Simpan</option>
                                    <option value="pinjam" <?= $filter_awal === 'pinjam' ? 'selected' : ''; ?>>Pinjam</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <?php if ($jumlah_catatan === 0): ?>
                        <div class="border-t border-slate-100 px-6 py-16 text-center flex flex-col items-center justify-center">
                            <div class="w-12 h-12 rounded-xl bg-slate-100 text-brand-700 flex items-center justify-center mb-4">
                                <i class="fa-regular fa-file-lines text-xl"></i>
                            </div>
                            <h3 class="font-display text-base font-bold text-slate-900">
                                Belum ada transaksi S/P
                            </h3>
                            <p class="text-sm text-slate-400 mt-1 max-w-sm">
                                Catat simpanan atau pinjaman pertama Anda sekarang.
                            </p>
                            <button
                                type="button"
                                data-open-modal-sp
                                class="mt-5 inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                                <i class="fa-solid fa-plus text-xs"></i>
                                <span>Catat simpan/pinjam</span>
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="border-t border-slate-100 divide-y divide-slate-100" id="daftarRiwayatSp">
                            <?php foreach ($daftar_sp as $item): ?>
                                <?php
                                $is_simpan = $item['jenis_norm'] === 'simpan';
                                $judul_sp  = $item['judul_sp'];
                                $ket_sp    = $item['ket_sp'];
                                $teks_cari = strtolower(
                                    trim(
                                        $judul_sp . ' ' . $ket_sp . ' ' .
                                            ($is_simpan ? 'simpan piutang simpanan' : 'pinjam utang pinjaman')
                                    )
                                );
                                $bukti_url = !empty($item['foto_bukti']) ? '../unggah/bukti_simpan_pinjam/' . rawurlencode((string) $item['foto_bukti']) : '';
                                $payload_edit = [
                                    'id_simpan_pinjam' => (int) $item['id_simpan_pinjam'],
                                    'jenis'            => $item['jenis_norm'],
                                    'nama'             => $judul_sp,
                                    'nominal'          => (float) $item['nominal_num'],
                                    'tanggal_mulai'    => (string) ($item['tanggal_mulai'] ?? ''),
                                    'tanggal_estimasi' => (string) ($item['tanggal_estimasi'] ?? ''),
                                    'keterangan'       => $ket_sp,
                                ];
                                ?>
                                <div
                                    class="item-sp px-6 py-4 hover:bg-slate-50/70 transition flex flex-col xl:flex-row xl:items-center justify-between gap-4"
                                    data-id-sp="<?= (int) $item['id_simpan_pinjam']; ?>"
                                    data-jenis-sp="<?= htmlspecialchars($item['jenis_norm'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-bulan-sp="<?= htmlspecialchars($item['bulan_item'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-tahun-sp="<?= htmlspecialchars($item['tahun_item'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-cari-sp="<?= htmlspecialchars($teks_cari, ENT_QUOTES, 'UTF-8'); ?>">
                                    <div class="flex items-start sm:items-center gap-3.5 min-w-0">
                                        <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 <?= $is_simpan ? 'bg-blue-50 text-brand-600' : 'bg-amber-50 text-amber-600'; ?>">
                                            <i class="fa-solid <?= $is_simpan ? 'fa-arrow-down' : 'fa-arrow-up'; ?> text-sm"></i>
                                        </span>
                                        <div class="min-w-0">
                                            <p class="text-sm font-semibold text-slate-800 truncate">
                                                <?= htmlspecialchars($judul_sp, ENT_QUOTES, 'UTF-8'); ?>
                                            </p>
                                            <?php if ($ket_sp !== ''): ?>
                                                <p class="text-xs text-slate-500 truncate mt-0.5">
                                                    <?= htmlspecialchars($ket_sp, ENT_QUOTES, 'UTF-8'); ?>
                                                </p>
                                            <?php endif; ?>
                                            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-400 mt-0.5">
                                                <span class="font-medium <?= $is_simpan ? 'text-brand-600' : 'text-amber-600'; ?>">
                                                    <?= $is_simpan ? 'Simpan' : 'Pinjam'; ?>
                                                </span>
                                                <span>&bull;</span>
                                                <span>Mulai <?= htmlspecialchars($item['tanggal_tampil'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php if (!empty($item['tanggal_estimasi'])): ?>
                                                    <span>&bull;</span>
                                                    <span>Est. <?= htmlspecialchars(format_tanggal_sp($item['tanggal_estimasi']), ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php endif; ?>
                                                <?php if ($bukti_url !== ''): ?>
                                                    <span>&bull;</span>
                                                    <a href="<?= htmlspecialchars($bukti_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-brand-600 hover:underline font-medium">
                                                        <i class="fa-regular fa-image"></i>
                                                        <span>Lihat bukti</span>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center justify-between xl:justify-end gap-3.5 shrink-0">
                                        <div class="xl:text-right">
                                            <p class="font-display text-sm sm:text-base font-bold <?= $is_simpan ? 'text-brand-700' : 'text-slate-900'; ?>">
                                                <?= htmlspecialchars(format_rupiah_sp($item['nominal_num']), ENT_QUOTES, 'UTF-8'); ?>
                                            </p>
                                        </div>

                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <button
                                                type="button"
                                                onclick='bukaModalAksiSp(<?= (int) $item["id_simpan_pinjam"]; ?>, "tambah_item", <?= json_encode($judul_sp); ?>, <?= (float) $item["nominal_num"]; ?>)'
                                                class="px-2.5 py-1.5 rounded-lg border border-blue-200 bg-blue-50/70 hover:bg-blue-100 text-brand-700 text-xs font-semibold transition cursor-pointer inline-flex items-center gap-1"
                                                title="Tambah nominal">
                                                <i class="fa-solid fa-plus text-[10px]"></i>
                                                <span>Tambah</span>
                                            </button>

                                            <button
                                                type="button"
                                                onclick='bukaModalAksiSp(<?= (int) $item["id_simpan_pinjam"]; ?>, "angsur_item", <?= json_encode($judul_sp); ?>, <?= (float) $item["nominal_num"]; ?>)'
                                                class="px-2.5 py-1.5 rounded-lg border border-amber-200 bg-amber-50/70 hover:bg-amber-100 text-amber-700 text-xs font-semibold transition cursor-pointer inline-flex items-center gap-1"
                                                title="Angsur / kurangi nominal">
                                                <i class="fa-solid fa-coins text-[10px]"></i>
                                                <span>Angsur</span>
                                            </button>

                                            <button
                                                type="button"
                                                onclick='bukaModalAksiSp(<?= (int) $item["id_simpan_pinjam"]; ?>, "lunasi_item", <?= json_encode($judul_sp); ?>, <?= (float) $item["nominal_num"]; ?>)'
                                                class="px-2.5 py-1.5 rounded-lg border border-emerald-200 bg-emerald-50/70 hover:bg-emerald-100 text-emerald-700 text-xs font-semibold transition cursor-pointer inline-flex items-center gap-1"
                                                title="Lunasi & hapus catatan">
                                                <i class="fa-solid fa-check text-[10px]"></i>
                                                <span>Lunasi</span>
                                            </button>

                                            <button
                                                type="button"
                                                onclick='bukaModalEditSp(<?= json_encode($payload_edit); ?>)'
                                                class="w-8 h-8 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 text-xs transition cursor-pointer inline-flex items-center justify-center"
                                                title="Edit catatan"
                                                aria-label="Edit catatan">
                                                <i class="fa-regular fa-pen-to-square"></i>
                                            </button>

                                            <button
                                                type="button"
                                                onclick='bukaModalAksiSp(<?= (int) $item["id_simpan_pinjam"]; ?>, "hapus_item", <?= json_encode($judul_sp); ?>, <?= (float) $item["nominal_num"]; ?>)'
                                                class="w-8 h-8 rounded-lg border border-rose-200 bg-rose-50/60 hover:bg-rose-100 text-rose-600 text-xs transition cursor-pointer inline-flex items-center justify-center"
                                                title="Hapus catatan"
                                                aria-label="Hapus catatan">
                                                <i class="fa-regular fa-trash-can"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div id="emptyFilterSpState" class="hidden border-t border-slate-100 px-6 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-700">Belum ada Transaksi S/P</p>
                            <p class="text-xs text-slate-400 mt-1">Coba ubah kata kunci pencarian atau pilih filter bulan, tahun, atau jenis lain.</p>
                        </div>
                    <?php endif; ?>

                    <!-- Baris Info & Kontrol Paginasi (10 catatan per halaman) -->
                    <div class="px-6 py-3.5 border-t border-slate-100 bg-slate-50/40 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-slate-400">
                        <div class="flex flex-wrap items-center gap-2">
                            <span id="infoTampilanSp">
                                <?= min(10, $jumlah_catatan); ?> dari <?= $jumlah_catatan; ?> catatan ditampilkan
                            </span>
                            <span>&bull;</span>
                            <span id="labelFilterSpAktif">Semua jenis</span>
                        </div>

                        <div id="kontrolPaginasiSp" class="flex items-center gap-1.5 self-start sm:self-auto">
                            <button
                                type="button"
                                id="btnHalamanSebelumnyaSp"
                                class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 disabled:pointer-events-none text-slate-600 font-semibold transition cursor-pointer">
                                Sebelumnya
                            </button>
                            <div id="daftarNomorHalamanSp" class="flex items-center gap-1"></div>
                            <button
                                type="button"
                                id="btnHalamanBerikutnyaSp"
                                class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 disabled:pointer-events-none text-slate-600 font-semibold transition cursor-pointer">
                                Berikutnya
                            </button>
                        </div>
                    </div>
                </section>

            </main>

            <!-- Footer Halaman -->
            <footer class="bg-white border-t border-slate-200/70 px-4 sm:px-8 py-4 mt-auto">
                <div class="max-w-6xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-slate-400">
                    <p>&copy; <?= htmlspecialchars($tahun_sekarang, ENT_QUOTES, 'UTF-8'); ?> Studitman. Hak cipta dilindungi.</p>
                    <button
                        type="button"
                        id="openModalKontributorBtn"
                        class="text-slate-500 hover:text-brand-700 font-medium underline underline-offset-2 transition cursor-pointer">
                        Kontributor &amp; Pengembang
                    </button>
                </div>
            </footer>
        </div>
    </div>

    <!-- Modal Lihat & Cetak/Unduh PDF Laporan Simpan Pinjam Berdasarkan Filter -->
    <div
        id="modalLaporanSp"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalLaporanSpTitle">
        <div class="w-full max-w-3xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-6 sm:px-7 pt-6 pb-4 border-b border-slate-100 flex items-start justify-between gap-4 shrink-0 no-print">
                <div>
                    <h2 id="modalLaporanSpTitle" class="font-display text-xl font-bold text-slate-900 tracking-tight">
                        Laporan Simpan Pinjam
                    </h2>
                    <p id="laporanPeriodeInfoSp" class="text-xs sm:text-sm text-slate-400 mt-1">
                        Periode: Semua Bulan &bull; Semua Tahun
                    </p>
                </div>
                <button
                    type="button"
                    id="closeModalLaporanSpBtn"
                    aria-label="Tutup modal laporan simpan pinjam"
                    class="w-10 h-10 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <div id="areaCetakLaporanSp" class="p-6 sm:p-7 space-y-5 overflow-y-auto">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60">
                        <p class="text-xs text-slate-500">Total Simpan</p>
                        <p id="laporanTotalSimpan" class="font-display text-base font-bold text-brand-700 mt-1">Rp 0</p>
                    </div>
                    <div class="p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60">
                        <p class="text-xs text-slate-500">Total Pinjam</p>
                        <p id="laporanTotalPinjam" class="font-display text-base font-bold text-amber-600 mt-1">Rp 0</p>
                    </div>
                    <div class="p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60">
                        <p class="text-xs text-slate-500">Selisih Simpan - Pinjam</p>
                        <p id="laporanSelisihSp" class="font-display text-base font-bold text-slate-900 mt-1">Rp 0</p>
                    </div>
                </div>

                <div class="overflow-x-auto border border-slate-200/80 rounded-xl">
                    <table class="w-full text-left border-collapse text-xs sm:text-sm">
                        <thead class="bg-slate-50 text-slate-600 border-b border-slate-200/80">
                            <tr>
                                <th class="py-2.5 px-3.5 font-semibold">No</th>
                                <th class="py-2.5 px-3.5 font-semibold">Tanggal Mulai</th>
                                <th class="py-2.5 px-3.5 font-semibold">Nama / Keterangan</th>
                                <th class="py-2.5 px-3.5 font-semibold">Jenis</th>
                                <th class="py-2.5 px-3.5 font-semibold text-right">Nominal</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyLaporanSp" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>

                <div class="p-3.5 rounded-xl border border-brand-100 bg-brand-50/40 text-xs text-slate-700">
                    <span class="font-bold text-brand-800">Catatan SPK:</span>
                    <span id="laporanCatatanSpkSp">—</span>
                </div>
            </div>

            <div class="px-6 sm:px-7 py-4 border-t border-slate-100 bg-white flex items-center justify-end gap-3 shrink-0 no-print">
                <button
                    type="button"
                    id="batalModalLaporanSpBtn"
                    class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-sm font-semibold text-slate-800 transition cursor-pointer">
                    Tutup
                </button>
                <button
                    type="button"
                    id="btnCetakPdfLaporanSp"
                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-brand-700 hover:bg-brand-800 text-sm font-semibold text-white shadow-sm transition cursor-pointer">
                    <i class="fa-solid fa-file-pdf text-xs"></i>
                    <span>Unduh / Cetak PDF</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Simpan/Pinjam (CREATE) -->
    <div
        id="modalTambahSimpanPinjam"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalSpTitle">
        <div class="w-full max-w-xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-6 sm:px-7 pt-6 pb-5 border-b border-slate-100 flex items-start justify-between gap-4 shrink-0">
                <div>
                    <h2 id="modalSpTitle" class="font-display text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                        Tambah simpan/pinjam
                    </h2>
                </div>
                <button
                    type="button"
                    id="closeModalSpBtn"
                    aria-label="Tutup modal"
                    class="w-10 h-10 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <form action="simpan_pinjam.php" method="POST" enctype="multipart/form-data" id="formTambahSimpanPinjam" class="flex flex-col overflow-hidden">
                <input type="hidden" name="aksi" value="tambah_simpan_pinjam">
                <input type="hidden" name="tanggal_perangkat" id="spTanggalPerangkat" value="<?= htmlspecialchars($tanggal_bawaan, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="jam_perangkat" id="spJamPerangkat" value="<?= htmlspecialchars($jam_bawaan . ':00', ENT_QUOTES, 'UTF-8'); ?>">

                <div class="p-6 sm:p-7 space-y-5 overflow-y-auto">
                    <div>
                        <label class="block text-sm font-semibold text-slate-800 mb-2.5">
                            Jenis transaksi <span class="text-rose-500">*</span>
                        </label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <label id="cardSpSimpan" class="flex items-center justify-between gap-3 px-4 py-3.5 rounded-2xl border border-slate-200 hover:border-brand-300 bg-white cursor-pointer transition select-none">
                                <span class="flex items-center gap-3">
                                    <span class="w-9 h-9 rounded-xl bg-blue-50 text-brand-600 flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-arrow-down text-sm"></i>
                                    </span>
                                    <span class="text-sm font-semibold text-slate-800">Simpan</span>
                                </span>
                                <input
                                    type="radio"
                                    name="jenis_transaksi"
                                    value="simpan"
                                    id="radioSpSimpan"
                                    required
                                    class="w-4 h-4 text-brand-600 border-slate-300 focus:ring-brand-600/20 cursor-pointer">
                            </label>

                            <label id="cardSpPinjam" class="flex items-center justify-between gap-3 px-4 py-3.5 rounded-2xl border border-slate-200 hover:border-amber-300 bg-white cursor-pointer transition select-none">
                                <span class="flex items-center gap-3">
                                    <span class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-arrow-up text-sm"></i>
                                    </span>
                                    <span class="text-sm font-semibold text-slate-800">Pinjam</span>
                                </span>
                                <input
                                    type="radio"
                                    name="jenis_transaksi"
                                    value="pinjam"
                                    id="radioSpPinjam"
                                    required
                                    class="w-4 h-4 text-brand-600 border-slate-300 focus:ring-brand-600/20 cursor-pointer">
                            </label>
                        </div>
                    </div>

                    <div>
                        <label for="spNama" class="block text-sm font-semibold text-slate-800 mb-2">
                            Nama Pihak <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                <i class="fa-regular fa-user text-sm"></i>
                            </span>
                            <input
                                type="text"
                                id="spNama"
                                name="nama"
                                required
                                maxlength="150"
                                autocomplete="off"
                                placeholder="Contoh: Dana Darurat"
                                class="w-full pl-10 pr-4 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                        </div>
                    </div>

                    <div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="spTanggal" class="block text-sm font-semibold text-slate-800 mb-2">
                                    Tanggal mulai <span class="text-rose-500">*</span>
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                        <i class="fa-regular fa-calendar text-sm"></i>
                                    </span>
                                    <input
                                        type="date"
                                        id="spTanggal"
                                        name="tanggal"
                                        value="<?= htmlspecialchars($tanggal_bawaan, ENT_QUOTES, 'UTF-8'); ?>"
                                        class="w-full pl-10 pr-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                </div>
                            </div>

                            <div>
                                <label for="spTanggalEstimasi" class="block text-sm font-semibold text-slate-800 mb-2">
                                    Tanggal estimasi
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                        <i class="fa-regular fa-clock text-sm"></i>
                                    </span>
                                    <input
                                        type="date"
                                        id="spTanggalEstimasi"
                                        name="tanggal_estimasi"
                                        class="w-full pl-10 pr-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="spNominal" class="block text-sm font-semibold text-slate-800 mb-2">
                            Nominal <span class="text-rose-500">*</span>
                        </label>
                        <div class="flex items-center rounded-xl border border-slate-200 bg-white focus-within:border-brand-600 focus-within:ring-4 focus-within:ring-brand-600/10 transition overflow-hidden">
                            <span class="px-4 py-3 text-sm font-bold text-slate-800 border-r border-slate-200 bg-slate-50/50 select-none">
                                Rp
                            </span>
                            <input
                                type="text"
                                inputmode="numeric"
                                id="spNominal"
                                name="nominal"
                                required
                                autocomplete="off"
                                placeholder="Masukkan nominal"
                                class="w-full px-4 py-3 text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none bg-transparent">
                        </div>
                    </div>

                    <div>
                        <label for="spKeterangan" class="block text-sm font-semibold text-slate-800 mb-2">
                            Keterangan
                        </label>
                        <div class="relative">
                            <span class="absolute top-3.5 left-3.5 text-slate-400 pointer-events-none">
                                <i class="fa-regular fa-pen-to-square text-sm"></i>
                            </span>
                            <textarea
                                id="spKeterangan"
                                name="keterangan"
                                rows="2"
                                placeholder="Keterangan ..."
                                class="w-full pl-10 pr-4 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition resize-none"></textarea>
                        </div>
                    </div>

                    <div>
                        <label for="spFotoBukti" class="block text-sm font-semibold text-slate-800 mb-2">
                            Bukti transaksi
                        </label>
                        <input
                            type="file"
                            id="spFotoBukti"
                            name="foto_bukti"
                            accept="image/jpeg,image/png,.jpg,.jpeg,.png"
                            class="hidden">
                        <label
                            for="spFotoBukti"
                            id="dropzoneBukti"
                            class="w-full rounded-2xl border border-dashed border-blue-200 bg-blue-50/35 hover:bg-blue-50/65 px-5 py-7 flex flex-col items-center justify-center text-center cursor-pointer transition">
                            <span class="w-10 h-10 rounded-xl bg-brand-600 text-white flex items-center justify-center mb-2.5 shadow-2xs">
                                <i class="fa-regular fa-image text-base"></i>
                            </span>
                            <span id="teksPilihBukti" class="text-sm font-bold text-brand-700">
                                Pilih atau seret foto bukti ke sini
                            </span>
                            <span id="infoFileBukti" class="text-xs text-slate-400 mt-1">
                                JPG atau PNG &middot; Belum ada foto dipilih
                            </span>
                            <img id="previewBuktiImg" src="" alt="Pratinjau foto bukti" class="hidden mt-3 max-h-36 rounded-xl object-contain border border-slate-200 bg-white p-1">
                        </label>
                    </div>
                </div>

                <!-- Footer Modal -->
                <div class="px-6 sm:px-7 py-4 border-t border-slate-100 bg-white flex items-center justify-between gap-3 shrink-0">
                    <span class="text-xs text-slate-400">* Wajib diisi</span>
                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            id="batalModalSpBtn"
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

    <!-- Modal Aksi Per Transaksi: Tambah / Angsur / Lunasi / Hapus -->
    <div
        id="modalAksiSp"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalAksiSpTitle">
        <div class="w-full max-w-lg bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-6 pt-6 pb-4 border-b border-slate-100 flex items-start justify-between gap-4 shrink-0">
                <div>
                    <h2 id="modalAksiSpTitle" class="font-display text-xl font-bold text-slate-900 tracking-tight">
                        Perbarui simpan/pinjam
                    </h2>
                    <p id="modalAksiSpSub" class="text-xs text-slate-400 mt-1"></p>
                </div>
                <button
                    type="button"
                    id="closeModalAksiSpBtn"
                    aria-label="Tutup modal aksi"
                    class="w-9 h-9 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <form action="simpan_pinjam.php" method="POST" enctype="multipart/form-data" id="formAksiSp" class="flex flex-col overflow-hidden">
                <input type="hidden" name="aksi" id="aksiSpInput" value="tambah_item">
                <input type="hidden" name="id_simpan_pinjam" id="idSpAksiInput" value="0">

                <div class="p-6 space-y-4 overflow-y-auto">
                    <div id="wrapNominalAksi">
                        <label for="nominalAksiInput" id="labelNominalAksi" class="block text-sm font-semibold text-slate-800 mb-2">
                            Nominal <span class="text-rose-500">*</span>
                        </label>
                        <div class="flex items-center rounded-xl border border-slate-200 bg-white focus-within:border-brand-600 focus-within:ring-4 focus-within:ring-brand-600/10 transition overflow-hidden">
                            <span class="px-4 py-3 text-sm font-bold text-slate-800 border-r border-slate-200 bg-slate-50/50 select-none">
                                Rp
                            </span>
                            <input
                                type="text"
                                inputmode="numeric"
                                id="nominalAksiInput"
                                name="nominal_aksi"
                                autocomplete="off"
                                placeholder="Masukkan nominal"
                                class="w-full px-4 py-3 text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none bg-transparent">
                        </div>
                    </div>

                    <div id="wrapKeteranganAksi">
                        <label for="keteranganAksiInput" class="block text-sm font-semibold text-slate-800 mb-2">
                            Catatan aksi
                        </label>
                        <input
                            type="text"
                            id="keteranganAksiInput"
                            name="keterangan_aksi"
                            autocomplete="off"
                            placeholder="Opsional: catatan tambahan..."
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                    </div>

                    <div id="wrapBuktiAksi">
                        <label for="aksiFotoBukti" class="block text-sm font-semibold text-slate-800 mb-2">
                            Foto bukti (opsional)
                        </label>
                        <input
                            type="file"
                            id="aksiFotoBukti"
                            name="foto_bukti_aksi"
                            accept="image/jpeg,image/png,.jpg,.jpeg,.png"
                            class="hidden">
                        <label
                            for="aksiFotoBukti"
                            id="dropzoneBuktiAksi"
                            class="w-full rounded-2xl border border-dashed border-blue-200 bg-blue-50/35 hover:bg-blue-50/65 px-4 py-5 flex flex-col items-center justify-center text-center cursor-pointer transition">
                            <span class="text-xs font-bold text-brand-700">Pilih atau seret foto bukti ke sini</span>
                            <span id="infoFileBuktiAksi" class="text-[11px] text-slate-400 mt-1">JPG atau PNG &middot; Belum ada foto dipilih</span>
                            <img id="previewBuktiAksiImg" src="" alt="Pratinjau bukti aksi" class="hidden mt-2.5 max-h-28 rounded-xl object-contain border border-slate-200 bg-white p-1">
                        </label>
                    </div>
                </div>

                <!-- Footer Modal -->
                <div class="px-6 py-4 border-t border-slate-100 bg-white flex items-center justify-between gap-3 shrink-0">
                    <span class="text-xs text-slate-400">* Wajib diisi</span>
                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            id="batalModalAksiSpBtn"
                            class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-sm font-semibold text-slate-800 transition cursor-pointer">
                            Batal
                        </button>
                        <button
                            type="submit"
                            id="submitModalAksiSpBtn"
                            class="px-5 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-sm font-semibold text-white shadow-sm transition cursor-pointer">
                            Simpan
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Catatan (UPDATE CRUD) -->
    <div
        id="modalEditSp"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalEditSpTitle">
        <div class="w-full max-w-xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-6 pt-6 pb-4 border-b border-slate-100 flex items-start justify-between gap-4 shrink-0">
                <div>
                    <h2 id="modalEditSpTitle" class="font-display text-xl font-bold text-slate-900 tracking-tight">
                        Edit catatan simpan/pinjam
                    </h2>
                    <p class="text-xs text-slate-400 mt-1">Perbarui detail catatan sesuai kebutuhan.</p>
                </div>
                <button
                    type="button"
                    id="closeModalEditSpBtn"
                    aria-label="Tutup modal edit"
                    class="w-9 h-9 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <form action="simpan_pinjam.php" method="POST" enctype="multipart/form-data" id="formEditSp" class="flex flex-col overflow-hidden">
                <input type="hidden" name="aksi" value="edit_item">
                <input type="hidden" name="id_simpan_pinjam" id="editIdSp" value="0">

                <div class="p-6 space-y-4 overflow-y-auto">
                    <div>
                        <label class="block text-sm font-semibold text-slate-800 mb-2">Jenis transaksi <span class="text-rose-500">*</span></label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="flex items-center justify-between px-4 py-3 rounded-xl border border-slate-200 cursor-pointer">
                                <span class="text-sm font-semibold text-slate-800">Simpan</span>
                                <input type="radio" name="jenis_transaksi" value="simpan" id="editRadioSimpan" required class="w-4 h-4 text-brand-600">
                            </label>
                            <label class="flex items-center justify-between px-4 py-3 rounded-xl border border-slate-200 cursor-pointer">
                                <span class="text-sm font-semibold text-slate-800">Pinjam</span>
                                <input type="radio" name="jenis_transaksi" value="pinjam" id="editRadioPinjam" required class="w-4 h-4 text-brand-600">
                            </label>
                        </div>
                    </div>

                    <div>
                        <label for="editNamaSp" class="block text-sm font-semibold text-slate-800 mb-2">Nama Pihak<span class="text-rose-500">*</span></label>
                        <input type="text" id="editNamaSp" name="nama" required maxlength="150" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="editTglMulaiSp" class="block text-sm font-semibold text-slate-800 mb-2">Tanggal mulai <span class="text-rose-500">*</span></label>
                            <input type="date" id="editTglMulaiSp" name="tanggal_mulai" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800">
                        </div>
                        <div>
                            <label for="editTglEstSp" class="block text-sm font-semibold text-slate-800 mb-2">Tanggal estimasi</label>
                            <input type="date" id="editTglEstSp" name="tanggal_estimasi" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800">
                        </div>
                    </div>

                    <div>
                        <label for="editNominalSp" class="block text-sm font-semibold text-slate-800 mb-2">Nominal <span class="text-rose-500">*</span></label>
                        <div class="flex items-center rounded-xl border border-slate-200 bg-white overflow-hidden">
                            <span class="px-4 py-2.5 text-sm font-bold text-slate-800 border-r border-slate-200 bg-slate-50/50">Rp</span>
                            <input type="text" inputmode="numeric" id="editNominalSp" name="nominal" required class="w-full px-4 py-2.5 text-sm text-slate-800 focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label for="editKetSp" class="block text-sm font-semibold text-slate-800 mb-2">Keterangan</label>
                        <textarea id="editKetSp" name="keterangan" rows="2" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 resize-none"></textarea>
                    </div>

                    <div>
                        <label for="editFotoBukti" class="block text-sm font-semibold text-slate-800 mb-2">Ganti foto bukti (opsional)</label>
                        <input type="file" id="editFotoBukti" name="foto_bukti_edit" accept="image/jpeg,image/png,.jpg,.jpeg,.png" class="hidden">
                        <label for="editFotoBukti" id="dropzoneBuktiEdit" class="w-full rounded-2xl border border-dashed border-blue-200 bg-blue-50/35 hover:bg-blue-50/65 px-4 py-4 flex flex-col items-center justify-center text-center cursor-pointer transition">
                            <span class="text-xs font-bold text-brand-700">Pilih atau seret foto bukti baru ke sini</span>
                            <span id="infoFileBuktiEdit" class="text-[11px] text-slate-400 mt-1">JPG atau PNG &middot; Biarkan kosong jika tidak diganti</span>
                            <img id="previewBuktiEditImg" src="" alt="Pratinjau bukti edit" class="hidden mt-2.5 max-h-28 rounded-xl object-contain border border-slate-200 bg-white p-1">
                        </label>
                    </div>
                </div>

                <!-- Footer Modal -->
                <div class="px-6 py-4 border-t border-slate-100 bg-white flex items-center justify-between gap-3 shrink-0">
                    <span class="text-xs text-slate-400">* Wajib diisi</span>
                    <div class="flex items-center gap-3">
                        <button type="button" id="batalModalEditSpBtn" class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-sm font-semibold text-slate-800 cursor-pointer">Batal</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-sm font-semibold text-white cursor-pointer">Simpan perubahan</button>
                    </div>
                </div>
            </form>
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
                        <p class="text-sm font-bold text-slate-900 truncate">Gabriel Kindangen Albert Rumangkang</p>
                        <p class="text-xs text-slate-500">Kontributor &amp; Dokumentasi</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        const semuaSpData = <?= json_encode($data_sp_json, JSON_UNESCAPED_UNICODE); ?>;
        const filterSpAwal = <?= json_encode($filter_awal); ?>;
        const namaBulanSpMap = {
            '01': 'Januari',
            '02': 'Februari',
            '03': 'Maret',
            '04': 'April',
            '05': 'Mei',
            '06': 'Juni',
            '07': 'Juli',
            '08': 'Agustus',
            '09': 'September',
            '10': 'Oktober',
            '11': 'November',
            '12': 'Desember'
        };

        function formatRupiahSpJs(angka) {
            const num = Number(angka) || 0;
            const negatif = num < 0 ? '-' : '';
            return 'Rp ' + negatif + Math.abs(Math.round(num)).toLocaleString('id-ID');
        }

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

        document.addEventListener('click', (e) => {
            if (!profileDropdown?.contains(e.target) && e.target !== profileMenuBtn) {
                profileDropdown?.classList.add('hidden');
            }
        });

        // Modal Kontributor & Pengembang
        const modalKontributor = document.getElementById('modalKontributorPengembang');
        const openModalKontributorBtn = document.getElementById('openModalKontributorBtn');
        const closeModalKontributorBtn = document.getElementById('closeModalKontributorBtn');

        function openModalKontributor() {
            modalKontributor?.classList.remove('hidden');
            modalKontributor?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function closeModalKontributor() {
            modalKontributor?.classList.add('hidden');
            modalKontributor?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        openModalKontributorBtn?.addEventListener('click', openModalKontributor);
        closeModalKontributorBtn?.addEventListener('click', closeModalKontributor);

        // Grafik & Analisis SPK Simpan Pinjam (Chart.js)
        let chartSpkSpInstance = null;
        const canvasSpkSp = document.getElementById('chartSimpanPinjamSpk');

        function renderChartSpkSp(labels, dataSimpan, dataPinjam) {
            if (!canvasSpkSp || typeof Chart === 'undefined') return;
            if (chartSpkSpInstance) {
                chartSpkSpInstance.destroy();
            }
            chartSpkSpInstance = new Chart(canvasSpkSp.getContext('2d'), {
                type: 'bar',
                data: {
                    labels,
                    datasets: [{
                            label: 'Simpan',
                            data: dataSimpan,
                            backgroundColor: '#1d4ed8',
                            borderRadius: 6,
                            maxBarThickness: 28,
                        },
                        {
                            label: 'Pinjam',
                            data: dataPinjam,
                            backgroundColor: '#f59e0b',
                            borderRadius: 6,
                            maxBarThickness: 28,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: {
                                font: {
                                    family: 'Inter',
                                    size: 11
                                },
                                usePointStyle: true,
                            },
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => `${ctx.dataset.label}: ${formatRupiahSpJs(ctx.parsed.y)}`,
                            },
                        },
                    },
                    scales: {
                        x: {
                            grid: {
                                display: false
                            },
                            ticks: {
                                padding: 6,
                                font: {
                                    family: 'Inter',
                                    size: 11
                                }
                            },
                        },
                        y: {
                            beginAtZero: true,
                            ticks: {
                                padding: 6,
                                font: {
                                    family: 'Inter',
                                    size: 11
                                },
                                callback: (val) => 'Rp ' + Number(val).toLocaleString('id-ID'),
                            },
                        },
                    },
                },
            });
        }

        function perbaruiSpkDanGrafikSp(itemsCocok, bulanVal, tahunVal, jenisVal) {
            let sumSimpan = 0;
            let sumPinjam = 0;
            const grupBulan = {};

            itemsCocok.forEach((item) => {
                if (item.jenis === 'simpan') {
                    sumSimpan += item.nominal;
                } else {
                    sumPinjam += item.nominal;
                }

                const kunci = `${item.tahun}-${item.bulan}`;
                if (!grupBulan[kunci]) {
                    const labelBln = `${(namaBulanSpMap[item.bulan] || item.bulan).slice(0, 3)} ${item.tahun}`;
                    grupBulan[kunci] = {
                        label: labelBln,
                        simpan: 0,
                        pinjam: 0
                    };
                }
                if (item.jenis === 'simpan') {
                    grupBulan[kunci].simpan += item.nominal;
                } else {
                    grupBulan[kunci].pinjam += item.nominal;
                }
            });

            const selisih = sumSimpan - sumPinjam;
            const rasioPersen = sumSimpan > 0 ? Math.round((sumPinjam / sumSimpan) * 100) : (sumPinjam > 0 ? 100 : 0);

            const elSimpan = document.getElementById('spkTotalSimpan');
            const elPinjam = document.getElementById('spkTotalPinjam');
            const elSelisih = document.getElementById('spkSelisihSp');
            const elRasio = document.getElementById('spkRasioSp');
            const elRekomendasi = document.getElementById('teksRekomendasiSpkSp');
            const elBadgeSpk = document.getElementById('badgeStatusSpkSp');
            const elSubjudulSpk = document.getElementById('subjudulSpkFilterSp');

            if (elSimpan) elSimpan.textContent = formatRupiahSpJs(sumSimpan);
            if (elPinjam) elPinjam.textContent = formatRupiahSpJs(sumPinjam);
            if (elSelisih) {
                elSelisih.textContent = formatRupiahSpJs(selisih);
                elSelisih.className = 'font-display text-sm sm:text-base font-bold mt-0.5 ' +
                    (selisih >= 0 ? 'text-emerald-700' : 'text-rose-600');
            }
            if (elRasio) {
                elRasio.textContent = `${rasioPersen}%`;
                elRasio.className = 'font-display text-sm sm:text-base font-bold mt-0.5 ' +
                    (rasioPersen <= 50 ? 'text-brand-700' : (rasioPersen <= 100 ? 'text-amber-600' : 'text-rose-600'));
            }

            const ketPeriode = `${bulanVal === 'semua' ? 'Semua Bulan' : namaBulanSpMap[bulanVal]} · ${tahunVal === 'semua' ? 'Semua Tahun' : tahunVal} · ${jenisVal === 'semua' ? 'Semua Jenis' : (jenisVal === 'simpan' ? 'Simpan' : 'Pinjam')}`;
            if (elSubjudulSpk) elSubjudulSpk.textContent = `Evaluasi berdasarkan filter: ${ketPeriode}.`;

            let rekomendasi = 'Belum ada catatan simpan/pinjam pada filter ini untuk dianalisis.';
            let statusLabel = 'Data Kosong';
            if (itemsCocok.length > 0) {
                if (sumSimpan === 0 && sumPinjam > 0) {
                    statusLabel = 'Perlu Perhatian';
                    rekomendasi = 'Terdapat kewajiban pinjaman tanpa catatan simpanan pada periode ini. Prioritaskan pelunasan bertahap dan hindari penambahan pinjaman baru.';
                } else if (selisih >= 0 && rasioPersen <= 50) {
                    statusLabel = 'Sehat / Aman';
                    rekomendasi = `Posisi simpanan lebih besar dari pinjaman (${rasioPersen}% rasio pinjam). Pertahankan disiplin menabung dan jadwalkan angsuran tepat waktu.`;
                } else if (selisih >= 0 && rasioPersen <= 100) {
                    statusLabel = 'Waspada Ringan';
                    rekomendasi = `Pinjaman mencapai ${rasioPersen}% dari total simpanan. Batasi pinjaman tambahan agar cadangan simpanan tetap terjaga.`;
                } else {
                    statusLabel = 'Beban Tinggi';
                    rekomendasi = `Total pinjaman melampaui total simpanan (${rasioPersen}%). Fokuskan alokasi dana pada angsuran dan pelunasan pinjaman prioritas.`;
                }
            }

            if (elBadgeSpk) elBadgeSpk.textContent = statusLabel;
            if (elRekomendasi) elRekomendasi.textContent = rekomendasi;

            const keysSorted = Object.keys(grupBulan).sort();
            const labelsChart = keysSorted.length > 0 ?
                keysSorted.map((k) => grupBulan[k].label) : [bulanVal === 'semua' ? 'Periode Aktif' : namaBulanSpMap[bulanVal]];
            const simpanChart = keysSorted.length > 0 ?
                keysSorted.map((k) => grupBulan[k].simpan) : [sumSimpan];
            const pinjamChart = keysSorted.length > 0 ?
                keysSorted.map((k) => grupBulan[k].pinjam) : [sumPinjam];

            renderChartSpkSp(labelsChart, simpanChart, pinjamChart);
        }

        // Filter Dropdown Bulan, Tahun & Jenis, Pencarian & Paginasi (10 catatan per halaman)
        const PER_HALAMAN_SP = 10;
        let halamanSpAktif = 1;

        const inputCariSp = document.getElementById('inputCariSp');
        const selectBulanSp = document.getElementById('filterBulanSp');
        const selectTahunSp = document.getElementById('filterTahunSp');
        const selectJenisSp = document.getElementById('filterJenisSp');
        const itemSpEls = Array.from(document.querySelectorAll('.item-sp'));
        const emptyFilterSpState = document.getElementById('emptyFilterSpState');
        const infoTampilanSp = document.getElementById('infoTampilanSp');
        const labelFilterSpAktif = document.getElementById('labelFilterSpAktif');
        const badgeTotalCatatanSp = document.getElementById('badgeTotalCatatanSp');
        const btnPrevPageSp = document.getElementById('btnHalamanSebelumnyaSp');
        const btnNextPageSp = document.getElementById('btnHalamanBerikutnyaSp');
        const daftarNomorHalamanSp = document.getElementById('daftarNomorHalamanSp');
        const kontrolPaginasiSp = document.getElementById('kontrolPaginasiSp');

        let itemCocokSpTerakhir = [];

        function getJenisSpAktif() {
            return selectJenisSp?.value || 'semua';
        }

        function renderPaginasiSp(totalCocok) {
            const totalHalaman = Math.max(1, Math.ceil(totalCocok / PER_HALAMAN_SP));
            if (halamanSpAktif > totalHalaman) halamanSpAktif = totalHalaman;
            if (halamanSpAktif < 1) halamanSpAktif = 1;

            if (kontrolPaginasiSp) {
                kontrolPaginasiSp.classList.toggle('hidden', totalCocok === 0);
            }
            if (btnPrevPageSp) btnPrevPageSp.disabled = halamanSpAktif <= 1;
            if (btnNextPageSp) btnNextPageSp.disabled = halamanSpAktif >= totalHalaman;

            if (daftarNomorHalamanSp) {
                daftarNomorHalamanSp.innerHTML = '';
                for (let p = 1; p <= totalHalaman; p++) {
                    const btnHal = document.createElement('button');
                    btnHal.type = 'button';
                    btnHal.textContent = String(p);
                    btnHal.className = p === halamanSpAktif ?
                        'w-8 h-8 rounded-lg bg-brand-700 text-white font-semibold transition cursor-pointer' :
                        'w-8 h-8 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-semibold transition cursor-pointer';
                    btnHal.addEventListener('click', () => {
                        halamanSpAktif = p;
                        terapkanFilterSp(false);
                    });
                    daftarNomorHalamanSp.appendChild(btnHal);
                }
            }
        }

        function terapkanFilterSp(resetHalaman = true) {
            if (resetHalaman) {
                halamanSpAktif = 1;
            }

            const kataKunci = (inputCariSp?.value || '').trim().toLowerCase();
            const bulanVal = selectBulanSp?.value || 'semua';
            const tahunVal = selectTahunSp?.value || 'semua';
            const jenisVal = getJenisSpAktif();

            const cocokElemen = [];
            const cocokData = [];

            itemSpEls.forEach((el) => {
                const jenisItem = el.getAttribute('data-jenis-sp') || '';
                const bulanItem = el.getAttribute('data-bulan-sp') || '';
                const tahunItem = el.getAttribute('data-tahun-sp') || '';
                const teksItem = el.getAttribute('data-cari-sp') || '';
                const idItem = Number(el.getAttribute('data-id-sp') || 0);

                const cocokJenis = jenisVal === 'semua' || jenisItem === jenisVal;
                const cocokBulan = bulanVal === 'semua' || bulanItem === bulanVal;
                const cocokTahun = tahunVal === 'semua' || tahunItem === tahunVal;
                const cocokCari = kataKunci === '' || teksItem.includes(kataKunci);

                if (cocokJenis && cocokBulan && cocokTahun && cocokCari) {
                    cocokElemen.push(el);
                    const rawObj = semuaSpData.find((d) => d.id_simpan_pinjam === idItem);
                    if (rawObj) cocokData.push(rawObj);
                }
            });

            itemCocokSpTerakhir = cocokData;

            const totalCocok = cocokElemen.length;
            const totalHalaman = Math.max(1, Math.ceil(totalCocok / PER_HALAMAN_SP));
            if (halamanSpAktif > totalHalaman) halamanSpAktif = totalHalaman;

            const startIdx = (halamanSpAktif - 1) * PER_HALAMAN_SP;
            const endIdx = startIdx + PER_HALAMAN_SP;

            itemSpEls.forEach((el) => {
                el.classList.add('hidden');
                el.classList.remove('flex');
            });

            const tampilHalamanIni = cocokElemen.slice(startIdx, endIdx);
            tampilHalamanIni.forEach((el) => {
                el.classList.remove('hidden');
                el.classList.add('flex');
            });

            if (emptyFilterSpState) {
                emptyFilterSpState.classList.toggle('hidden', totalCocok > 0 || itemSpEls.length === 0);
            }

            if (badgeTotalCatatanSp) {
                badgeTotalCatatanSp.textContent = `${totalCocok} catatan`;
            }

            if (infoTampilanSp) {
                if (totalCocok === 0) {
                    infoTampilanSp.textContent = '0 catatan ditampilkan';
                } else {
                    infoTampilanSp.textContent = `Menampilkan ${startIdx + 1}–${Math.min(endIdx, totalCocok)} dari ${totalCocok} catatan (Hal. ${halamanSpAktif}/${totalHalaman})`;
                }
            }

            if (labelFilterSpAktif) {
                const bagianJenis = jenisVal === 'simpan' ? 'Simpan' : (jenisVal === 'pinjam' ? 'Pinjam' : 'Semua jenis');
                const bagianBulan = bulanVal === 'semua' ? 'Semua Bulan' : namaBulanSpMap[bulanVal];
                const bagianTahun = tahunVal === 'semua' ? 'Semua Tahun' : tahunVal;
                labelFilterSpAktif.textContent = `${bagianJenis} • ${bagianBulan} • ${bagianTahun}`;
            }

            renderPaginasiSp(totalCocok);
            perbaruiSpkDanGrafikSp(cocokData, bulanVal, tahunVal, jenisVal);
        }

        function pilihFilterSp(jenis) {
            if (selectJenisSp) {
                selectJenisSp.value = ['semua', 'simpan', 'pinjam'].includes(jenis) ? jenis : 'semua';
            }
            terapkanFilterSp(true);
        }

        btnPrevPageSp?.addEventListener('click', () => {
            if (halamanSpAktif > 1) {
                halamanSpAktif--;
                terapkanFilterSp(false);
            }
        });

        btnNextPageSp?.addEventListener('click', () => {
            const totalHalaman = Math.max(1, Math.ceil(itemCocokSpTerakhir.length / PER_HALAMAN_SP));
            if (halamanSpAktif < totalHalaman) {
                halamanSpAktif++;
                terapkanFilterSp(false);
            }
        });

        inputCariSp?.addEventListener('input', () => terapkanFilterSp(true));
        selectBulanSp?.addEventListener('change', () => terapkanFilterSp(true));
        selectTahunSp?.addEventListener('change', () => terapkanFilterSp(true));
        selectJenisSp?.addEventListener('change', () => terapkanFilterSp(true));

        // Modal Laporan & Unduh PDF Simpan Pinjam
        const modalLaporanSp = document.getElementById('modalLaporanSp');
        const btnLihatLaporanSp = document.getElementById('btnLihatLaporanSp');
        const btnCetakPdfLaporanSp = document.getElementById('btnCetakPdfLaporanSp');
        const closeModalLaporanSpBtn = document.getElementById('closeModalLaporanSpBtn');
        const batalModalLaporanSpBtn = document.getElementById('batalModalLaporanSpBtn');

        function isiKontenLaporanSp() {
            const bulanVal = selectBulanSp?.value || 'semua';
            const tahunVal = selectTahunSp?.value || 'semua';
            const jenisVal = getJenisSpAktif();
            const labelPeriode = `Periode: ${bulanVal === 'semua' ? 'Semua Bulan' : namaBulanSpMap[bulanVal]} • ${tahunVal === 'semua' ? 'Semua Tahun' : tahunVal} • Jenis: ${jenisVal === 'semua' ? 'Semua' : (jenisVal === 'simpan' ? 'Simpan' : 'Pinjam')}`;

            const elPeriodeInfo = document.getElementById('laporanPeriodeInfoSp');
            if (elPeriodeInfo) elPeriodeInfo.textContent = labelPeriode;

            let simpan = 0;
            let pinjam = 0;
            itemCocokSpTerakhir.forEach((d) => {
                if (d.jenis === 'simpan') simpan += d.nominal;
                else pinjam += d.nominal;
            });

            const selisih = simpan - pinjam;
            const elLapSimpan = document.getElementById('laporanTotalSimpan');
            const elLapPinjam = document.getElementById('laporanTotalPinjam');
            const elLapSelisih = document.getElementById('laporanSelisihSp');
            const elLapSpk = document.getElementById('laporanCatatanSpkSp');
            const tbodyLap = document.getElementById('tbodyLaporanSp');

            if (elLapSimpan) elLapSimpan.textContent = formatRupiahSpJs(simpan);
            if (elLapPinjam) elLapPinjam.textContent = formatRupiahSpJs(pinjam);
            if (elLapSelisih) elLapSelisih.textContent = formatRupiahSpJs(selisih);
            if (elLapSpk) elLapSpk.textContent = document.getElementById('teksRekomendasiSpkSp')?.textContent || '-';

            if (tbodyLap) {
                if (itemCocokSpTerakhir.length === 0) {
                    tbodyLap.innerHTML = '<tr><td colspan="5" class="py-6 px-4 text-center text-slate-400">Tidak ada data simpan/pinjam pada filter ini.</td></tr>';
                } else {
                    tbodyLap.innerHTML = itemCocokSpTerakhir.map((row, idx) => {
                        const isSmp = row.jenis === 'simpan';
                        const ketGabung = row.keterangan ? `${row.nama} — ${row.keterangan}` : row.nama;
                        return `
                        <tr>
                            <td class="py-2.5 px-3.5 text-slate-500">${idx + 1}</td>
                            <td class="py-2.5 px-3.5 text-slate-600">${row.tanggal_tampil}</td>
                            <td class="py-2.5 px-3.5 font-medium text-slate-800">${ketGabung}</td>
                            <td class="py-2.5 px-3.5 ${isSmp ? 'text-brand-700 font-semibold' : 'text-amber-600 font-semibold'}">${isSmp ? 'Simpan' : 'Pinjam'}</td>
                            <td class="py-2.5 px-3.5 text-right font-semibold ${isSmp ? 'text-brand-700' : 'text-slate-900'}">${row.nominal_tampil}</td>
                        </tr>
                    `;
                    }).join('');
                }
            }
        }

        function bukaModalLaporanSp() {
            isiKontenLaporanSp();
            modalLaporanSp?.classList.remove('hidden');
            modalLaporanSp?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalLaporanSp() {
            modalLaporanSp?.classList.add('hidden');
            modalLaporanSp?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        btnLihatLaporanSp?.addEventListener('click', bukaModalLaporanSp);
        closeModalLaporanSpBtn?.addEventListener('click', tutupModalLaporanSp);
        batalModalLaporanSpBtn?.addEventListener('click', tutupModalLaporanSp);

        btnCetakPdfLaporanSp?.addEventListener('click', () => {
            window.print();
        });

        // Sinkronisasi Tanggal Perangkat Saat Ini
        const spTanggalInput = document.getElementById('spTanggal');
        const spTanggalPerangkat = document.getElementById('spTanggalPerangkat');
        const spJamPerangkat = document.getElementById('spJamPerangkat');

        let spTanggalManual = false;

        spTanggalInput?.addEventListener('input', () => {
            spTanggalManual = spTanggalInput.value.trim() !== '';
        });

        function ambilWaktuPerangkatSp() {
            const sekarang = new Date();
            const tahun = sekarang.getFullYear();
            const bulan = String(sekarang.getMonth() + 1).padStart(2, '0');
            const hari = String(sekarang.getDate()).padStart(2, '0');
            const jam = String(sekarang.getHours()).padStart(2, '0');
            const menit = String(sekarang.getMinutes()).padStart(2, '0');
            const detik = String(sekarang.getSeconds()).padStart(2, '0');

            return {
                tanggal: `${tahun}-${bulan}-${hari}`,
                jamLengkap: `${jam}:${menit}:${detik}`
            };
        }

        function sinkronWaktuSp(paksa = false) {
            const waktu = ambilWaktuPerangkatSp();
            if (spTanggalPerangkat) spTanggalPerangkat.value = waktu.tanggal;
            if (spJamPerangkat) spJamPerangkat.value = waktu.jamLengkap;

            if (spTanggalInput && (paksa || !spTanggalManual || spTanggalInput.value.trim() === '')) {
                spTanggalInput.value = waktu.tanggal;
            }
        }

        // Helper Drag-and-Drop & Pratinjau Foto Bukti
        function pasangDragDropBukti(dropzoneEl, inputFileEl, infoEl, previewEl, defaultText) {
            if (!dropzoneEl || !inputFileEl) return;

            function tampilkanFile(file) {
                if (!file) return;
                const dt = new DataTransfer();
                dt.items.add(file);
                inputFileEl.files = dt.files;

                if (infoEl) {
                    const kb = Math.round(file.size / 1024);
                    infoEl.textContent = `${file.name} (${kb} KB)`;
                }
                if (previewEl) {
                    const reader = new FileReader();
                    reader.onload = (ev) => {
                        previewEl.src = String(ev.target?.result || '');
                        previewEl.classList.remove('hidden');
                    };
                    reader.readAsDataURL(file);
                }
            }

            inputFileEl.addEventListener('change', () => {
                const file = inputFileEl.files && inputFileEl.files[0];
                if (!file) {
                    if (infoEl) infoEl.textContent = defaultText;
                    if (previewEl) {
                        previewEl.src = '';
                        previewEl.classList.add('hidden');
                    }
                    return;
                }
                tampilkanFile(file);
            });

            ['dragenter', 'dragover'].forEach((evtName) => {
                dropzoneEl.addEventListener(evtName, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzoneEl.classList.add('border-brand-600', 'bg-brand-50', 'ring-4', 'ring-brand-600/10');
                });
            });

            ['dragleave', 'dragend'].forEach((evtName) => {
                dropzoneEl.addEventListener(evtName, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzoneEl.classList.remove('border-brand-600', 'bg-brand-50', 'ring-4', 'ring-brand-600/10');
                });
            });

            dropzoneEl.addEventListener('drop', (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropzoneEl.classList.remove('border-brand-600', 'bg-brand-50', 'ring-4', 'ring-brand-600/10');
                const droppedFiles = e.dataTransfer && e.dataTransfer.files;
                if (droppedFiles && droppedFiles.length > 0) {
                    tampilkanFile(droppedFiles[0]);
                }
            });
        }

        // Modal Tambah Simpan/Pinjam
        const modalSp = document.getElementById('modalTambahSimpanPinjam');
        const openModalSpBtns = document.querySelectorAll('[data-open-modal-sp]');
        const closeModalSpBtn = document.getElementById('closeModalSpBtn');
        const batalModalSpBtn = document.getElementById('batalModalSpBtn');
        const radioSpSimpan = document.getElementById('radioSpSimpan');
        const radioSpPinjam = document.getElementById('radioSpPinjam');
        const cardSpSimpan = document.getElementById('cardSpSimpan');
        const cardSpPinjam = document.getElementById('cardSpPinjam');
        const spNominalInput = document.getElementById('spNominal');
        const spFotoBuktiInput = document.getElementById('spFotoBukti');
        const dropzoneBukti = document.getElementById('dropzoneBukti');
        const infoFileBukti = document.getElementById('infoFileBukti');
        const previewBuktiImg = document.getElementById('previewBuktiImg');

        pasangDragDropBukti(
            dropzoneBukti,
            spFotoBuktiInput,
            infoFileBukti,
            previewBuktiImg,
            'JPG atau PNG · Belum ada foto dipilih'
        );

        function updateJenisSpCard() {
            const isSimpan = radioSpSimpan?.checked;
            const isPinjam = radioSpPinjam?.checked;

            cardSpSimpan?.classList.toggle('border-brand-600', Boolean(isSimpan));
            cardSpSimpan?.classList.toggle('bg-brand-50/40', Boolean(isSimpan));

            cardSpPinjam?.classList.toggle('border-brand-600', Boolean(isPinjam));
            cardSpPinjam?.classList.toggle('bg-brand-50/40', Boolean(isPinjam));
        }

        function openModalSp() {
            spTanggalManual = false;
            sinkronWaktuSp(true);
            updateJenisSpCard();
            modalSp?.classList.remove('hidden');
            modalSp?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function closeModalSp() {
            modalSp?.classList.add('hidden');
            modalSp?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        openModalSpBtns.forEach((btn) => {
            btn.addEventListener('click', openModalSp);
        });
        closeModalSpBtn?.addEventListener('click', closeModalSp);
        batalModalSpBtn?.addEventListener('click', closeModalSp);

        radioSpSimpan?.addEventListener('change', updateJenisSpCard);
        radioSpPinjam?.addEventListener('change', updateJenisSpCard);

        spNominalInput?.addEventListener('input', () => {
            const angkaBersih = spNominalInput.value.replace(/[^0-9]/g, '');
            spNominalInput.value = angkaBersih === '' ? '' : Number(angkaBersih).toLocaleString('id-ID');
        });

        // Modal Aksi Per Item: Tambah / Angsur / Lunasi / Hapus
        const modalAksiSp = document.getElementById('modalAksiSp');
        const closeModalAksiSpBtn = document.getElementById('closeModalAksiSpBtn');
        const batalModalAksiSpBtn = document.getElementById('batalModalAksiSpBtn');
        const modalAksiSpTitle = document.getElementById('modalAksiSpTitle');
        const modalAksiSpSub = document.getElementById('modalAksiSpSub');
        const aksiSpInput = document.getElementById('aksiSpInput');
        const idSpAksiInput = document.getElementById('idSpAksiInput');
        const wrapNominalAksi = document.getElementById('wrapNominalAksi');
        const wrapKeteranganAksi = document.getElementById('wrapKeteranganAksi');
        const wrapBuktiAksi = document.getElementById('wrapBuktiAksi');
        const labelNominalAksi = document.getElementById('labelNominalAksi');
        const nominalAksiInput = document.getElementById('nominalAksiInput');
        const keteranganAksiInput = document.getElementById('keteranganAksiInput');
        const aksiFotoBuktiInput = document.getElementById('aksiFotoBukti');
        const dropzoneBuktiAksi = document.getElementById('dropzoneBuktiAksi');
        const infoFileBuktiAksi = document.getElementById('infoFileBuktiAksi');
        const previewBuktiAksiImg = document.getElementById('previewBuktiAksiImg');
        const submitModalAksiSpBtn = document.getElementById('submitModalAksiSpBtn');

        pasangDragDropBukti(
            dropzoneBuktiAksi,
            aksiFotoBuktiInput,
            infoFileBuktiAksi,
            previewBuktiAksiImg,
            'JPG atau PNG · Belum ada foto dipilih'
        );

        nominalAksiInput?.addEventListener('input', () => {
            const angkaBersih = nominalAksiInput.value.replace(/[^0-9]/g, '');
            nominalAksiInput.value = angkaBersih === '' ? '' : Number(angkaBersih).toLocaleString('id-ID');
        });

        function bukaModalAksiSp(idSp, jenisAksi, namaCatatan, nominalSaatIni) {
            if (!idSpAksiInput || !aksiSpInput) return;

            idSpAksiInput.value = String(idSp);
            aksiSpInput.value = jenisAksi;
            if (nominalAksiInput) nominalAksiInput.value = '';
            if (keteranganAksiInput) keteranganAksiInput.value = '';
            if (aksiFotoBuktiInput) aksiFotoBuktiInput.value = '';
            if (infoFileBuktiAksi) infoFileBuktiAksi.textContent = 'JPG atau PNG · Belum ada foto dipilih';
            if (previewBuktiAksiImg) {
                previewBuktiAksiImg.src = '';
                previewBuktiAksiImg.classList.add('hidden');
            }

            const nomFormatted = 'Rp ' + Number(nominalSaatIni || 0).toLocaleString('id-ID');

            if (jenisAksi === 'tambah_item') {
                if (modalAksiSpTitle) modalAksiSpTitle.textContent = 'Tambah nominal';
                if (modalAksiSpSub) modalAksiSpSub.textContent = `${namaCatatan} · Nominal saat ini: ${nomFormatted}`;
                if (labelNominalAksi) labelNominalAksi.innerHTML = 'Nominal tambahan <span class="text-rose-500">*</span>';
                if (nominalAksiInput) nominalAksiInput.required = true;
                wrapNominalAksi?.classList.remove('hidden');
                wrapKeteranganAksi?.classList.remove('hidden');
                wrapBuktiAksi?.classList.remove('hidden');
                if (submitModalAksiSpBtn) {
                    submitModalAksiSpBtn.className = 'px-5 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-sm font-semibold text-white shadow-sm transition cursor-pointer';
                    submitModalAksiSpBtn.textContent = 'Simpan penambahan';
                }
            } else if (jenisAksi === 'angsur_item') {
                if (modalAksiSpTitle) modalAksiSpTitle.textContent = 'Catat angsuran';
                if (modalAksiSpSub) modalAksiSpSub.textContent = `${namaCatatan} · Nominal saat ini: ${nomFormatted}`;
                if (labelNominalAksi) labelNominalAksi.innerHTML = 'Nominal angsuran <span class="text-rose-500">*</span>';
                if (nominalAksiInput) nominalAksiInput.required = true;
                wrapNominalAksi?.classList.remove('hidden');
                wrapKeteranganAksi?.classList.remove('hidden');
                wrapBuktiAksi?.classList.remove('hidden');
                if (submitModalAksiSpBtn) {
                    submitModalAksiSpBtn.className = 'px-5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-sm font-semibold text-white shadow-sm transition cursor-pointer';
                    submitModalAksiSpBtn.textContent = 'Simpan angsuran';
                }
            } else if (jenisAksi === 'lunasi_item') {
                if (modalAksiSpTitle) modalAksiSpTitle.textContent = 'Lunasi catatan';
                if (modalAksiSpSub) modalAksiSpSub.textContent = `${namaCatatan} (${nomFormatted}) akan dihapus karena telah lunas.`;
                if (nominalAksiInput) nominalAksiInput.required = false;
                wrapNominalAksi?.classList.add('hidden');
                wrapKeteranganAksi?.classList.add('hidden');
                wrapBuktiAksi?.classList.add('hidden');
                if (submitModalAksiSpBtn) {
                    submitModalAksiSpBtn.className = 'px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-sm font-semibold text-white shadow-sm transition cursor-pointer';
                    submitModalAksiSpBtn.textContent = 'Lunasi & hapus';
                }
            } else {
                if (modalAksiSpTitle) modalAksiSpTitle.textContent = 'Hapus catatan';
                if (modalAksiSpSub) modalAksiSpSub.textContent = `Yakin ingin menghapus "${namaCatatan}" (${nomFormatted})?`;
                if (nominalAksiInput) nominalAksiInput.required = false;
                wrapNominalAksi?.classList.add('hidden');
                wrapKeteranganAksi?.classList.add('hidden');
                wrapBuktiAksi?.classList.add('hidden');
                if (submitModalAksiSpBtn) {
                    submitModalAksiSpBtn.className = 'px-5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-sm font-semibold text-white shadow-sm transition cursor-pointer';
                    submitModalAksiSpBtn.textContent = 'Hapus catatan';
                }
            }

            modalAksiSp?.classList.remove('hidden');
            modalAksiSp?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function closeModalAksiSp() {
            modalAksiSp?.classList.add('hidden');
            modalAksiSp?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        closeModalAksiSpBtn?.addEventListener('click', closeModalAksiSp);
        batalModalAksiSpBtn?.addEventListener('click', closeModalAksiSp);

        // Modal Edit Catatan
        const modalEditSp = document.getElementById('modalEditSp');
        const closeModalEditSpBtn = document.getElementById('closeModalEditSpBtn');
        const batalModalEditSpBtn = document.getElementById('batalModalEditSpBtn');
        const editIdSp = document.getElementById('editIdSp');
        const editRadioSimpan = document.getElementById('editRadioSimpan');
        const editRadioPinjam = document.getElementById('editRadioPinjam');
        const editNamaSp = document.getElementById('editNamaSp');
        const editTglMulaiSp = document.getElementById('editTglMulaiSp');
        const editTglEstSp = document.getElementById('editTglEstSp');
        const editNominalSp = document.getElementById('editNominalSp');
        const editKetSp = document.getElementById('editKetSp');
        const editFotoBukti = document.getElementById('editFotoBukti');
        const dropzoneBuktiEdit = document.getElementById('dropzoneBuktiEdit');
        const infoFileBuktiEdit = document.getElementById('infoFileBuktiEdit');
        const previewBuktiEditImg = document.getElementById('previewBuktiEditImg');

        pasangDragDropBukti(
            dropzoneBuktiEdit,
            editFotoBukti,
            infoFileBuktiEdit,
            previewBuktiEditImg,
            'JPG atau PNG · Biarkan kosong jika tidak diganti'
        );

        editNominalSp?.addEventListener('input', () => {
            const angkaBersih = editNominalSp.value.replace(/[^0-9]/g, '');
            editNominalSp.value = angkaBersih === '' ? '' : Number(angkaBersih).toLocaleString('id-ID');
        });

        function bukaModalEditSp(data) {
            if (!data) return;
            if (editIdSp) editIdSp.value = String(data.id_simpan_pinjam || 0);
            if (editRadioSimpan) editRadioSimpan.checked = data.jenis === 'simpan';
            if (editRadioPinjam) editRadioPinjam.checked = data.jenis === 'pinjam';
            if (editNamaSp) editNamaSp.value = data.nama || '';
            if (editTglMulaiSp) editTglMulaiSp.value = data.tanggal_mulai || '';
            if (editTglEstSp) editTglEstSp.value = data.tanggal_estimasi || '';
            if (editNominalSp) {
                const nomBersih = Math.max(0, Math.round(Number(data.nominal || 0)));
                editNominalSp.value = nomBersih > 0 ? nomBersih.toLocaleString('id-ID') : '';
            }
            if (editKetSp) editKetSp.value = data.keterangan || '';
            if (editFotoBukti) editFotoBukti.value = '';
            if (infoFileBuktiEdit) infoFileBuktiEdit.textContent = 'JPG atau PNG · Biarkan kosong jika tidak diganti';
            if (previewBuktiEditImg) {
                previewBuktiEditImg.src = '';
                previewBuktiEditImg.classList.add('hidden');
            }

            modalEditSp?.classList.remove('hidden');
            modalEditSp?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function closeModalEditSp() {
            modalEditSp?.classList.add('hidden');
            modalEditSp?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        closeModalEditSpBtn?.addEventListener('click', closeModalEditSp);
        batalModalEditSpBtn?.addEventListener('click', closeModalEditSp);

        [modalSp, modalAksiSp, modalEditSp, modalKontributor, modalLaporanSp].forEach((m) => {
            m?.addEventListener('click', (e) => {
                if (e.target === m) {
                    closeModalSp();
                    closeModalAksiSp();
                    closeModalEditSp();
                    closeModalKontributor();
                    tutupModalLaporanSp();
                }
            });
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeModalSp();
                closeModalAksiSp();
                closeModalEditSp();
                closeModalKontributor();
                tutupModalLaporanSp();
            }
        });

        // Inisialisasi awal filter, SPK & paginasi
        if (selectJenisSp && ['semua', 'simpan', 'pinjam'].includes(filterSpAwal)) {
            selectJenisSp.value = filterSpAwal;
        }
        terapkanFilterSp(true);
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