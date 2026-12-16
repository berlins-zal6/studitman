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
if (empty($_SESSION['csrf_mata_kuliah_token'])) {
    $_SESSION['csrf_mata_kuliah_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_mata_kuliah_token'];
$pesan_alert = '';
$tipe_alert  = 'info';

$daftar_hari_valid = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

function normalisasi_posisi_foto_mk(?string $pos_str): string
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

function normalisasi_zoom_foto_mk(float|int|string $zoom_val): float
{
    $z = (float) $zoom_val;
    if ($z < 1.0 || $z > 3.0) {
        return 1.0;
    }
    return round($z, 2);
}

function normalisasi_jam_sql(string $jam_raw, string $fallback = '08:00:00'): string
{
    $jam_raw = trim($jam_raw);
    if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $jam_raw, $m)) {
        return $m[1] . ':' . $m[2] . ':00';
    }
    if (preg_match('/^([01]\d|2[0-3]):([0-5]\d):([0-5]\d)$/', $jam_raw, $m)) {
        return $m[1] . ':' . $m[2] . ':' . $m[3];
    }
    return $fallback;
}

function hitung_jam_selesai_otomatis(string $jam_mulai_sql, int $sks): string
{
    $ts = strtotime('1970-01-01 ' . $jam_mulai_sql);
    if ($ts === false) {
        return '09:40:00';
    }
    $durasi_menit = max(1, $sks) * 50;
    return date('H:i:s', $ts + ($durasi_menit * 60));
}

function buat_kode_mk_otomatis(string $nama_mk, string $hari_in, int $id_mk = 0): string
{
    $kata_abaikan = ['dan', 'atau', 'di', 'ke', 'dari', 'untuk', 'pada', 'dengan', 'yang', 'the', 'of', 'and', 'in', 'to'];
    $kata_bersih  = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim($nama_mk), 'UTF-8')) ?: [];
    $huruf_awal   = [];

    foreach ($kata_bersih as $kt) {
        if ($kt === '' || in_array($kt, $kata_abaikan, true)) {
            continue;
        }
        $huruf_awal[] = mb_strtoupper(mb_substr($kt, 0, 1, 'UTF-8'), 'UTF-8');
        if (count($huruf_awal) >= 4) {
            break;
        }
    }

    if (empty($huruf_awal)) {
        $huruf_awal = ['M', 'K'];
    }

    $prefix_nama = implode('', $huruf_awal);
    $kode_hari   = mb_strtoupper(mb_substr($hari_in, 0, 2, 'UTF-8'), 'UTF-8');
    $suffix      = $id_mk > 0
        ? str_pad((string) ($id_mk % 1000), 3, '0', STR_PAD_LEFT)
        : strtoupper(substr(md5($nama_mk . '|' . $hari_in . '|' . microtime(true)), 0, 3));

    return mb_substr($prefix_nama . $kode_hari . '-' . $suffix, 0, 20, 'UTF-8');
}

function normalisasi_tautan_opsional(?string $url): ?string
{
    $bersih = trim((string) $url);
    if ($bersih === '') {
        return null;
    }
    if (!preg_match('#^https?://#i', $bersih)) {
        $bersih = 'https://' . $bersih;
    }
    return mb_substr($bersih, 0, 255, 'UTF-8');
}

function normalisasi_wa_link(?string $no_hp): ?string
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

/**
 * Mengambil seluruh data dosen dari tabel data_dosen
 */
function ambil_semua_dosen(mysqli $koneksi): array
{
    $list = [];
    $map  = [];
    $res  = mysqli_query(
        $koneksi,
        "SELECT id_dosen, nama_dosen, nip, nomor_telepon
         FROM data_dosen
         ORDER BY nama_dosen ASC, id_dosen ASC"
    );
    if ($res) {
        while ($row_dsn = mysqli_fetch_assoc($res)) {
            $item = [
                'id_dosen'      => (int) $row_dsn['id_dosen'],
                'nama_dosen'    => trim((string) ($row_dsn['nama_dosen'] ?? '')),
                'nip'           => trim((string) ($row_dsn['nip'] ?? '')),
                'nomor_telepon' => trim((string) ($row_dsn['nomor_telepon'] ?? '')),
            ];
            $list[] = $item;
            $map[$item['id_dosen']] = $item;
        }
        mysqli_free_result($res);
    }
    return [$list, $map];
}

/**
 * Memproses input dosen (baik dari pilihan master data_dosen maupun dosen baru),
 * lalu menyusun ringkasan kolom nama_dosen, nip, nomor_telepon_dosen untuk data_mata_kuliah.
 */
function proses_dosen_dari_form(
    mysqli $koneksi,
    array $raw_ids,
    array $raw_nama_baru,
    array $raw_nip_baru,
    array $raw_telp_baru,
    array &$map_dosen_by_id,
    array &$daftar_dosen_master,
    ?string &$pesan_error = null
): array {
    $ids_terpilih = [];
    $jumlah       = max(count($raw_ids), count($raw_nama_baru));

    for ($i = 0; $i < $jumlah; $i++) {
        $val_id = trim((string) ($raw_ids[$i] ?? ''));
        if ($val_id === '__baru__') {
            $nama_baru = mb_substr(trim((string) ($raw_nama_baru[$i] ?? '')), 0, 150, 'UTF-8');
            $nip_baru  = mb_substr(trim((string) ($raw_nip_baru[$i] ?? '')), 0, 50, 'UTF-8');
            $telp_baru = mb_substr(trim((string) ($raw_telp_baru[$i] ?? '')), 0, 30, 'UTF-8');

            if ($nama_baru !== '') {
                $stmt_dsn = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO data_dosen (nama_dosen, nip, nomor_telepon) VALUES (?, ?, ?)"
                );
                if ($stmt_dsn) {
                    mysqli_stmt_bind_param($stmt_dsn, 'sss', $nama_baru, $nip_baru, $telp_baru);
                    if (mysqli_stmt_execute($stmt_dsn)) {
                        $id_baru = (int) mysqli_insert_id($koneksi);
                        if ($id_baru > 0) {
                            $item_baru = [
                                'id_dosen'      => $id_baru,
                                'nama_dosen'    => $nama_baru,
                                'nip'           => $nip_baru,
                                'nomor_telepon' => $telp_baru,
                            ];
                            $map_dosen_by_id[$id_baru] = $item_baru;
                            $daftar_dosen_master[]     = $item_baru;
                            if (!in_array($id_baru, $ids_terpilih, true)) {
                                $ids_terpilih[] = $id_baru;
                            }
                        }
                    } else {
                        $pesan_error = 'Gagal menyimpan dosen baru ke data_dosen: ' . mysqli_stmt_error($stmt_dsn);
                    }
                    mysqli_stmt_close($stmt_dsn);
                } else {
                    $pesan_error = 'Gagal menyiapkan query tambah dosen baru.';
                }
            }
        } else {
            $id_eksisting = (int) $val_id;
            if ($id_eksisting > 0 && isset($map_dosen_by_id[$id_eksisting]) && !in_array($id_eksisting, $ids_terpilih, true)) {
                $ids_terpilih[] = $id_eksisting;
            }
        }
    }

    $nama_arr = [];
    $nip_arr  = [];
    $telp_arr = [];
    $detail_dosen = [];

    foreach ($ids_terpilih as $id_d) {
        $d = $map_dosen_by_id[$id_d];
        $detail_dosen[] = [
            'id_dosen' => $d['id_dosen'],
            'nama'     => $d['nama_dosen'],
            'nip'      => $d['nip'],
            'telepon'  => $d['nomor_telepon'],
        ];
        if ($d['nama_dosen'] !== '') {
            $nama_arr[] = $d['nama_dosen'];
        }
        if ($d['nip'] !== '') {
            $nip_arr[] = $d['nip'];
        }
        if ($d['nomor_telepon'] !== '') {
            $telp_arr[] = $d['nomor_telepon'];
        }
    }

    return [
        'ids'                 => $ids_terpilih,
        'detail_dosen'        => $detail_dosen,
        'nama_dosen_kolom'    => !empty($nama_arr) ? mb_substr(implode(' | ', $nama_arr), 0, 255, 'UTF-8') : null,
        'nip_kolom'           => !empty($nip_arr) ? mb_substr(implode(' | ', $nip_arr), 0, 255, 'UTF-8') : null,
        'nomor_telepon_kolom' => !empty($telp_arr) ? mb_substr(implode(' | ', $telp_arr), 0, 100, 'UTF-8') : null,
    ];
}

// Ambil seluruh data dosen dari tabel data_dosen
[$daftar_dosen_master, $map_dosen_by_id] = ambil_semua_dosen($koneksi);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token_post = (string) ($_POST['csrf_token'] ?? '');
    $token_valid = hash_equals($csrf_token, $token_post);
    if (!$token_valid) {
        $pesan_alert = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
        $tipe_alert  = 'error';
    }
    $aksi = $token_valid ? trim((string) ($_POST['aksi'] ?? '')) : '';

    if ($aksi === 'simpan_mk') {
        $id_mk          = (int) ($_POST['id_data_mata_kuliah'] ?? 0);
        $kode_raw       = mb_strtoupper(mb_substr(trim((string) ($_POST['kode_mata_kuliah'] ?? '')), 0, 20, 'UTF-8'), 'UTF-8');
        $nama_mk        = mb_substr(trim((string) ($_POST['nama_mata_kuliah'] ?? '')), 0, 150, 'UTF-8');
        $sks_in         = (int) ($_POST['sks'] ?? 0);
        $hari_in        = trim((string) ($_POST['hari'] ?? ''));
        $jam_masuk_in   = trim((string) ($_POST['jam_masuk'] ?? ''));
        $jam_selesai_in = trim((string) ($_POST['jam_selesai'] ?? ''));

        $link_wa       = normalisasi_tautan_opsional($_POST['tautan_grup_wa'] ?? '');
        $link_lms      = normalisasi_tautan_opsional($_POST['tautan_lms'] ?? '');
        $link_kelompok = normalisasi_tautan_opsional($_POST['tautan_grup_kelompok'] ?? '');

        $arr_id_dosen = $_POST['id_dosen'] ?? [];
        if (!is_array($arr_id_dosen)) {
            $arr_id_dosen = [$arr_id_dosen];
        }
        $arr_nama_baru = $_POST['dosen_nama_baru'] ?? [];
        if (!is_array($arr_nama_baru)) {
            $arr_nama_baru = [$arr_nama_baru];
        }
        $arr_nip_baru = $_POST['dosen_nip_baru'] ?? [];
        if (!is_array($arr_nip_baru)) {
            $arr_nip_baru = [$arr_nip_baru];
        }
        $arr_telp_baru = $_POST['dosen_telp_baru'] ?? [];
        if (!is_array($arr_telp_baru)) {
            $arr_telp_baru = [$arr_telp_baru];
        }

        if ($nama_mk === '' || !in_array($hari_in, $daftar_hari_valid, true) || $jam_masuk_in === '' || $sks_in < 1 || $sks_in > 24) {
            $pesan_alert = 'Nama mata kuliah, jumlah SKS (1–24), hari, dan jam masuk wajib diisi.';
            $tipe_alert  = 'warning';
        } else {
            $err_dosen = null;
            $hasil_dsn = proses_dosen_dari_form(
                $koneksi,
                $arr_id_dosen,
                $arr_nama_baru,
                $arr_nip_baru,
                $arr_telp_baru,
                $map_dosen_by_id,
                $daftar_dosen_master,
                $err_dosen
            );

            $kol_nama_dosen = $hasil_dsn['nama_dosen_kolom'];
            $kol_nip_dosen  = $hasil_dsn['nip_kolom'];
            $kol_telp_dosen = $hasil_dsn['nomor_telepon_kolom'];

            $kode_mk           = $kode_raw !== '' ? $kode_raw : buat_kode_mk_otomatis($nama_mk, $hari_in, $id_mk);
            $jam_mulai_sql     = normalisasi_jam_sql($jam_masuk_in, '08:00:00');
            $jam_otomatis_sql  = hitung_jam_selesai_otomatis($jam_mulai_sql, $sks_in);
            $jam_selesai_sql   = $jam_selesai_in !== ''
                ? normalisasi_jam_sql($jam_selesai_in, $jam_otomatis_sql)
                : $jam_otomatis_sql;

            if ($id_mk > 0) {
                $stmt_upd = mysqli_prepare(
                    $koneksi,
                    "UPDATE data_mata_kuliah
                     SET hari = ?, kode_mata_kuliah = ?, nama_mata_kuliah = ?,
                         nama_dosen = ?, nip = ?, nomor_telepon_dosen = ?,
                         sks = ?, jam_mulai = ?, jam_selesai = ?,
                         tautan_grup_wa = ?, tautan_lms = ?, tautan_grup_kelompok = ?
                     WHERE id_data_mata_kuliah = ? AND id_pengguna = ?"
                );
                if ($stmt_upd) {
                    mysqli_stmt_bind_param(
                        $stmt_upd,
                        'ssssssisssssii',
                        $hari_in,
                        $kode_mk,
                        $nama_mk,
                        $kol_nama_dosen,
                        $kol_nip_dosen,
                        $kol_telp_dosen,
                        $sks_in,
                        $jam_mulai_sql,
                        $jam_selesai_sql,
                        $link_wa,
                        $link_lms,
                        $link_kelompok,
                        $id_mk,
                        $id_pengguna
                    );
                    if (mysqli_stmt_execute($stmt_upd)) {
                        mysqli_stmt_close($stmt_upd);
                        $_SESSION['studitman_mk_dosen_ids_' . $id_pengguna][$id_mk] = $hasil_dsn['ids'];

                        if ($err_dosen !== null) {
                            $pesan_alert = $err_dosen;
                            $tipe_alert  = 'warning';
                        } else {
                            header("Location: mata_kuliah.php?status=diperbarui&id=" . $id_mk);
                            exit;
                        }
                    } else {
                        mysqli_stmt_close($stmt_upd);
                        $pesan_alert = 'Gagal memperbarui data mata kuliah.';
                        $tipe_alert  = 'error';
                    }
                } else {
                    $pesan_alert = 'Gagal menyiapkan pembaruan data mata kuliah.';
                    $tipe_alert  = 'error';
                }
            } else {
                $stmt_ins = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO data_mata_kuliah
                     (id_pengguna, hari, kode_mata_kuliah, nama_mata_kuliah,
                      nama_dosen, nip, nomor_telepon_dosen, sks,
                      jam_mulai, jam_selesai, tautan_grup_wa, tautan_lms, tautan_grup_kelompok)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                if ($stmt_ins) {
                    mysqli_stmt_bind_param(
                        $stmt_ins,
                        'issssssisssss',
                        $id_pengguna,
                        $hari_in,
                        $kode_mk,
                        $nama_mk,
                        $kol_nama_dosen,
                        $kol_nip_dosen,
                        $kol_telp_dosen,
                        $sks_in,
                        $jam_mulai_sql,
                        $jam_selesai_sql,
                        $link_wa,
                        $link_lms,
                        $link_kelompok
                    );
                    if (mysqli_stmt_execute($stmt_ins)) {
                        $new_id = (int) mysqli_insert_id($koneksi);
                        mysqli_stmt_close($stmt_ins);

                        if ($kode_raw === '') {
                            $kode_final = buat_kode_mk_otomatis($nama_mk, $hari_in, $new_id);
                            $stmt_kd = mysqli_prepare(
                                $koneksi,
                                "UPDATE data_mata_kuliah SET kode_mata_kuliah = ? WHERE id_data_mata_kuliah = ? AND id_pengguna = ?"
                            );
                            if ($stmt_kd) {
                                mysqli_stmt_bind_param($stmt_kd, 'sii', $kode_final, $new_id, $id_pengguna);
                                mysqli_stmt_execute($stmt_kd);
                                mysqli_stmt_close($stmt_kd);
                            }
                        }

                        $_SESSION['studitman_mk_dosen_ids_' . $id_pengguna][$new_id] = $hasil_dsn['ids'];

                        if ($err_dosen !== null) {
                            $pesan_alert = $err_dosen;
                            $tipe_alert  = 'warning';
                        } else {
                            header("Location: mata_kuliah.php?status=ditambahkan&id=" . $new_id);
                            exit;
                        }
                    } else {
                        mysqli_stmt_close($stmt_ins);
                        $pesan_alert = 'Gagal menyimpan data mata kuliah baru.';
                        $tipe_alert  = 'error';
                    }
                } else {
                    $pesan_alert = 'Gagal menyiapkan penyimpanan data mata kuliah baru.';
                    $tipe_alert  = 'error';
                }
            }
        }
    } elseif ($aksi === 'hapus_mk') {
        $id_mk = (int) ($_POST['id_data_mata_kuliah'] ?? 0);
        if ($id_mk > 0) {
            $stmt_del = mysqli_prepare(
                $koneksi,
                "DELETE FROM data_mata_kuliah WHERE id_data_mata_kuliah = ? AND id_pengguna = ?"
            );
            if ($stmt_del) {
                mysqli_stmt_bind_param($stmt_del, 'ii', $id_mk, $id_pengguna);
                if (mysqli_stmt_execute($stmt_del)) {
                    mysqli_stmt_close($stmt_del);
                    unset($_SESSION['studitman_mk_dosen_ids_' . $id_pengguna][$id_mk]);
                    header("Location: mata_kuliah.php?status=dihapus");
                    exit;
                }
                mysqli_stmt_close($stmt_del);
            }
            $pesan_alert = 'Gagal menghapus mata kuliah.';
            $tipe_alert  = 'error';
        }
    }
}

$status_param = (string) ($_GET['status'] ?? '');
if ($status_param === 'ditambahkan') {
    $pesan_alert = 'Mata kuliah baru berhasil ditambahkan.';
    $tipe_alert  = 'success';
} elseif ($status_param === 'diperbarui') {
    $pesan_alert = 'Data mata kuliah berhasil diperbarui.';
    $tipe_alert  = 'success';
} elseif ($status_param === 'dihapus') {
    $pesan_alert = 'Data mata kuliah berhasil dihapus.';
    $tipe_alert  = 'success';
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

$posisi_foto = normalisasi_posisi_foto_mk((string) ($_SESSION['foto_profil_pos_' . $id_pengguna] ?? '50% 50%'));
$zoom_foto   = normalisasi_zoom_foto_mk($_SESSION['foto_profil_zoom_' . $id_pengguna] ?? 1.0);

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

// Indeks cepat pencarian master dosen berdasarkan nama / NIP / telepon
$map_dosen_by_nama = [];
foreach ($daftar_dosen_master as $d_item) {
    $key_nm = mb_strtolower(trim($d_item['nama_dosen']), 'UTF-8');
    if ($key_nm !== '') {
        $map_dosen_by_nama[$key_nm] = $d_item;
    }
}

// Ambil seluruh mata kuliah milik pengguna dengan penarikan otomatis dari tabel data_dosen
$daftar_mk = [];
$stmt_list = mysqli_prepare(
    $koneksi,
    "SELECT mk.id_data_mata_kuliah, mk.id_pengguna, mk.hari, mk.kode_mata_kuliah,
            mk.nama_mata_kuliah, mk.nama_dosen, mk.nip, mk.nomor_telepon_dosen,
            mk.sks, mk.jam_mulai, mk.jam_selesai,
            mk.tautan_grup_wa, mk.tautan_lms, mk.tautan_grup_kelompok,
            d.id_dosen AS id_dosen_cocok,
            d.nama_dosen AS nama_dosen_master,
            d.nip AS nip_master,
            d.nomor_telepon AS telepon_master
     FROM data_mata_kuliah mk
     LEFT JOIN data_dosen d
       ON (
            (mk.nip IS NOT NULL AND TRIM(mk.nip) <> '' AND TRIM(mk.nip) = TRIM(d.nip))
            OR (LOWER(TRIM(mk.nama_dosen)) = LOWER(TRIM(d.nama_dosen)))
          )
     WHERE mk.id_pengguna = ?
     ORDER BY FIELD(mk.hari, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'),
              mk.jam_mulai ASC, mk.id_data_mata_kuliah ASC"
);
if ($stmt_list) {
    mysqli_stmt_bind_param($stmt_list, 'i', $id_pengguna);
    mysqli_stmt_execute($stmt_list);
    $res_list = mysqli_stmt_get_result($stmt_list);
    while ($row_mk = mysqli_fetch_assoc($res_list)) {
        $id_item = (int) $row_mk['id_data_mata_kuliah'];

        // Sinkronkan otomatis nilai kolom dosen dari data_dosen bila cocok
        $nama_master = trim((string) ($row_mk['nama_dosen_master'] ?? ''));
        $nip_master  = trim((string) ($row_mk['nip_master'] ?? ''));
        $telp_master = trim((string) ($row_mk['telepon_master'] ?? ''));

        if ($nama_master !== '' && trim((string) ($row_mk['nama_dosen'] ?? '')) === '') {
            $row_mk['nama_dosen'] = $nama_master;
        }
        if ($nip_master !== '' && trim((string) ($row_mk['nip'] ?? '')) === '') {
            $row_mk['nip'] = $nip_master;
        }
        if ($telp_master !== '' && trim((string) ($row_mk['nomor_telepon_dosen'] ?? '')) === '') {
            $row_mk['nomor_telepon_dosen'] = $telp_master;
        }

        $dosen_list = [];
        $ids_dari_sesi = $_SESSION['studitman_mk_dosen_ids_' . $id_pengguna][$id_item] ?? [];

        if (!empty($ids_dari_sesi)) {
            foreach ($ids_dari_sesi as $id_ds) {
                $id_ds = (int) $id_ds;
                if (isset($map_dosen_by_id[$id_ds])) {
                    $d_obj = $map_dosen_by_id[$id_ds];
                    $dosen_list[] = [
                        'id_dosen' => $d_obj['id_dosen'],
                        'nama'     => $d_obj['nama_dosen'],
                        'nip'      => $d_obj['nip'],
                        'telepon'  => $d_obj['nomor_telepon'],
                    ];
                }
            }
        } else {
            // Bangun daftar dosen dari data_dosen yang cocok dengan nama/nip di data_mata_kuliah
            $pecah_nama = preg_split('/\s*\|\s*/', trim((string) ($row_mk['nama_dosen'] ?? ''))) ?: [];
            $pecah_nip  = preg_split('/\s*\|\s*/', trim((string) ($row_mk['nip'] ?? ''))) ?: [];
            $pecah_telp = preg_split('/\s*\|\s*/', trim((string) ($row_mk['nomor_telepon_dosen'] ?? ''))) ?: [];

            foreach ($pecah_nama as $idx_n => $nm_pot) {
                $nm_bersih = trim($nm_pot);
                if ($nm_bersih === '') {
                    continue;
                }
                $key_nm = mb_strtolower($nm_bersih, 'UTF-8');
                if (isset($map_dosen_by_nama[$key_nm])) {
                    $d_obj = $map_dosen_by_nama[$key_nm];
                    $dosen_list[] = [
                        'id_dosen' => $d_obj['id_dosen'],
                        'nama'     => $d_obj['nama_dosen'],
                        'nip'      => $d_obj['nip'],
                        'telepon'  => $d_obj['nomor_telepon'],
                    ];
                } else {
                    $dosen_list[] = [
                        'id_dosen' => (int) ($row_mk['id_dosen_cocok'] ?? 0),
                        'nama'     => $nm_bersih,
                        'nip'      => trim((string) ($pecah_nip[$idx_n] ?? ($row_mk['nip'] ?? ''))),
                        'telepon'  => trim((string) ($pecah_telp[$idx_n] ?? ($row_mk['nomor_telepon_dosen'] ?? ''))),
                    ];
                }
            }
        }

        $row_mk['daftar_dosen'] = $dosen_list;
        $daftar_mk[] = $row_mk;
    }
    mysqli_stmt_close($stmt_list);
}

// Hitung badge notifikasi belum dibaca untuk topbar mata_kuliah.php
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

$buka_modal_otomatis = isset($_GET['aksi']) && $_GET['aksi'] === 'tambah';
$buka_detail_id      = (int) ($_GET['id'] ?? 0);
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Mata Kuliah - Studitman</title>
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
                                        <a href="tugas.php" class="block px-3 py-1.5 rounded-lg text-slate-500 hover:bg-slate-50 hover:text-slate-900">
                                            Daftar Tugas
                                        </a>
                                    </li>
                                    <li>
                                        <a href="mata_kuliah.php" class="block px-3 py-1.5 rounded-lg bg-brand-50 text-brand-700 font-semibold">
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
                        <span class="font-semibold text-slate-700 truncate">Data Mata Kuliah</span>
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
                            <a href="../autentikasi/keluar.php" class="block px-3.5 py-2 text-rose-600 hover:bg-rose-50">Keluar</a>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Konten Utama -->
            <main class="flex-1 px-4 sm:px-8 py-6 sm:py-7 max-w-6xl w-full mx-auto space-y-5 sm:space-y-6">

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

                <!-- Header Halaman & Tombol Tambah Mata Kuliah -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3.5">
                    <div class="min-w-0">
                        <h1 class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900">
                            Data mata kuliah
                        </h1>
                    </div>

                    <button
                        type="button"
                        id="openModalMkBtn"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold shadow-sm transition shrink-0 cursor-pointer">
                        <i class="fa-solid fa-plus text-xs"></i>
                        <span>Tambah mata kuliah</span>
                    </button>
                </div>

                <!-- Pencarian Mata Kuliah & Filter Hari -->
                <?php if (!empty($daftar_mk)): ?>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="relative flex-1">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                <i class="fa-solid fa-magnifying-glass text-xs"></i>
                            </span>
                            <input
                                type="search"
                                id="cariMataKuliah"
                                placeholder="Cari mata kuliah (nama, kode, atau dosen)"
                                aria-label="Pencarian Mata Kuliah"
                                class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                        </div>

                        <div class="relative w-full sm:w-48 shrink-0">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                <i class="fa-regular fa-calendar text-xs"></i>
                            </span>
                            <select
                                id="filterHariMk"
                                aria-label="Filter berdasarkan hari"
                                class="appearance-none w-full pl-9 pr-8 py-2.5 rounded-xl border border-slate-200 bg-white text-sm font-medium text-slate-700 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                <option value="">Semua Hari</option>
                                <?php foreach ($daftar_hari_valid as $h_filter): ?>
                                    <option value="<?= htmlspecialchars($h_filter, ENT_QUOTES, 'UTF-8'); ?>">
                                        <?= htmlspecialchars($h_filter, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <i class="fa-solid fa-chevron-down text-[11px] text-slate-400 pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2"></i>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-3 pt-1">
                        <h2 class="font-display text-base font-bold text-slate-900">
                            Daftar Mata Kuliah
                        </h2>
                        <span id="badgeJumlahDaftarMk" class="px-3 py-1 rounded-full bg-slate-100 text-slate-500 text-xs font-medium shrink-0">
                            <?= count($daftar_mk); ?> mata kuliah
                        </span>
                    </div>

                    <!-- Grid Item Card Mata Kuliah -->
                    <div id="gridDaftarMk" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-5 items-stretch">
                        <?php foreach ($daftar_mk as $item_mk): ?>
                            <?php
                            $id_item          = (int) $item_mk['id_data_mata_kuliah'];
                            $kode_item        = (string) $item_mk['kode_mata_kuliah'];
                            $nama_item        = (string) $item_mk['nama_mata_kuliah'];
                            $hari_item        = (string) $item_mk['hari'];
                            $sks_item         = (int) $item_mk['sks'];
                            $jam_mulai_item   = substr((string) $item_mk['jam_mulai'], 0, 5);
                            $jam_selesai_item = substr((string) $item_mk['jam_selesai'], 0, 5);
                            $wa_grup_item     = trim((string) ($item_mk['tautan_grup_wa'] ?? ''));
                            $lms_item         = trim((string) ($item_mk['tautan_lms'] ?? ''));
                            $kelompok_item    = trim((string) ($item_mk['tautan_grup_kelompok'] ?? ''));
                            $dosen_item_list  = $item_mk['daftar_dosen'] ?? [];

                            $teks_cari_mk = mb_strtolower(
                                $kode_item . ' ' . $nama_item . ' ' . $hari_item . ' ' .
                                    ($item_mk['nama_dosen'] ?? '') . ' ' .
                                    implode(' ', array_column($dosen_item_list, 'nama')),
                                'UTF-8'
                            );

                            $payload_mk = [
                                'id'          => $id_item,
                                'kode'        => $kode_item,
                                'nama'        => $nama_item,
                                'hari'        => $hari_item,
                                'jam_masuk'   => $jam_mulai_item,
                                'jam_selesai' => $jam_selesai_item,
                                'sks'         => $sks_item,
                                'wa'          => $wa_grup_item,
                                'lms'         => $lms_item,
                                'kelompok'    => $kelompok_item,
                                'dosen_list'  => $dosen_item_list,
                            ];
                            $json_mk_attr = htmlspecialchars((string) json_encode($payload_mk, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                            ?>
                            <article
                                role="button"
                                tabindex="0"
                                data-detail-mk
                                data-hari-mk="<?= htmlspecialchars($hari_item, ENT_QUOTES, 'UTF-8'); ?>"
                                data-cari-mk="<?= htmlspecialchars($teks_cari_mk, ENT_QUOTES, 'UTF-8'); ?>"
                                data-mk="<?= $json_mk_attr; ?>"
                                class="group h-full rounded-2xl bg-white border border-slate-200/80 hover:border-brand-300 p-5 sm:p-6 shadow-xs hover:shadow-lg transition-all flex flex-col justify-between cursor-pointer focus:outline-none focus:ring-4 focus:ring-brand-600/10">
                                <div>
                                    <div class="flex items-center justify-between gap-2 mb-3.5 sm:mb-4">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-brand-50 text-brand-700 text-xs font-semibold">
                                            <i class="fa-solid fa-book text-[10px]"></i>
                                            <span><?= htmlspecialchars($kode_item, ENT_QUOTES, 'UTF-8'); ?></span>
                                        </span>
                                        <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-xs font-semibold">
                                            <?= $sks_item; ?> SKS
                                        </span>
                                    </div>

                                    <h3 class="font-display text-base sm:text-lg font-bold text-slate-900 group-hover:text-brand-700 transition leading-snug line-clamp-2">
                                        <?= htmlspecialchars($nama_item, ENT_QUOTES, 'UTF-8'); ?>
                                    </h3>

                                    <div class="mt-4 p-3 sm:p-3.5 rounded-xl bg-slate-50/90 border border-slate-100 flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-white border border-slate-200/80 text-brand-600 flex items-center justify-center shrink-0">
                                            <i class="fa-regular fa-calendar-check text-sm"></i>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                                                Jadwal Masuk
                                            </p>
                                            <p class="text-xs sm:text-sm font-bold text-slate-800 truncate">
                                                <?= htmlspecialchars($hari_item, ENT_QUOTES, 'UTF-8'); ?> &middot;
                                                <?= htmlspecialchars($jam_mulai_item . ' – ' . $jam_selesai_item, ENT_QUOTES, 'UTF-8'); ?> WITA
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
                                    <span class="text-slate-500 font-medium inline-flex items-center gap-1.5">
                                        <i class="fa-solid fa-chalkboard-user text-slate-400"></i>
                                        <span><?= count($dosen_item_list); ?> Dosen Pengampu</span>
                                    </span>

                                    <span class="inline-flex items-center gap-1 font-semibold text-brand-600 group-hover:translate-x-0.5 transition-transform">
                                        <span>Lihat detail</span>
                                        <i class="fa-solid fa-arrow-right text-[11px]"></i>
                                    </span>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <!-- Paginasi Daftar Mata Kuliah (9 item per halaman) -->
                    <div id="paginasiDaftarMk" class="hidden pt-4 flex flex-col items-center justify-center gap-2.5">
                        <nav id="tombolPaginasiMk" aria-label="Navigasi halaman mata kuliah" class="flex items-center justify-center gap-2 flex-wrap"></nav>
                        <p id="infoPaginasiMk" class="text-xs text-slate-400 text-center"></p>
                    </div>

                    <div id="filterDaftarMkKosong" class="hidden rounded-2xl bg-white border border-slate-200/80 p-8 text-center space-y-2">
                        <p class="font-display text-sm font-bold text-slate-800">Tidak ada mata kuliah yang sesuai</p>
                        <p class="text-xs text-slate-400">Coba ubah kata kunci pencarian atau filter hari.</p>
                    </div>
                <?php else: ?>
                    <!-- Tampilan Kosong -->
                    <section class="rounded-2xl bg-white border border-slate-200/80 p-7 sm:p-10 text-center space-y-4 shadow-xs">
                        <div class="w-12 h-12 rounded-2xl bg-brand-50 text-brand-600 flex items-center justify-center mx-auto">
                            <i class="fa-solid fa-book-open text-lg"></i>
                        </div>
                        <div class="space-y-1">
                            <h2 class="font-display text-base font-bold text-slate-900">Belum ada data mata kuliah</h2>
                            <p class="text-xs sm:text-sm text-slate-400 max-w-md mx-auto">
                                Tambahkan mata kuliah beserta jadwal masuk, tautan kelas, dan daftar dosen pengampu.
                            </p>
                        </div>
                        <button
                            type="button"
                            id="openModalMkEmptyBtn"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                            <i class="fa-solid fa-plus text-xs"></i>
                            <span>Tambah mata kuliah</span>
                        </button>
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

    <!-- Modal Detail Lengkap Mata Kuliah -->
    <div
        id="modalDetailMk"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="detailMkNama">
        <div class="w-full max-w-4xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">

            <!-- Header Modal Detail -->
            <div class="px-4 sm:px-7 pt-5 sm:pt-6 pb-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-4 shrink-0">
                <div class="flex items-start sm:items-center gap-3 sm:gap-4 min-w-0 pr-8 sm:pr-0 relative">
                    <div class="w-11 h-11 sm:w-12 sm:h-12 rounded-2xl bg-brand-50 text-brand-600 border border-brand-100 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-graduation-cap text-base sm:text-lg"></i>
                    </div>
                    <div class="min-w-0">
                        <span id="detailMkKode" class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-slate-100 text-slate-600 text-xs font-semibold">
                            KODE
                        </span>
                        <h2 id="detailMkNama" class="font-display text-lg sm:text-2xl font-bold text-slate-900 mt-1 break-words"></h2>
                    </div>
                    <button
                        type="button"
                        id="closeModalDetailMkBtnMobile"
                        aria-label="Tutup detail mata kuliah"
                        class="sm:hidden absolute -top-1 right-0 w-9 h-9 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>

                <div class="flex items-center justify-end gap-2 shrink-0">
                    <button
                        type="button"
                        id="btnEditDariDetailMk"
                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition cursor-pointer">
                        <i class="fa-solid fa-pen text-[11px] text-slate-500"></i>
                        <span>Edit</span>
                    </button>

                    <button
                        type="button"
                        id="btnBukaKonfirmasiHapusMk"
                        class="flex-1 sm:flex-initial w-full inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-semibold transition cursor-pointer">
                        <i class="fa-regular fa-trash-can text-[11px]"></i>
                        <span>Hapus</span>
                    </button>
                    <input type="hidden" id="idMkHapusDetail" value="0">

                    <button
                        type="button"
                        id="closeModalDetailMkBtn"
                        aria-label="Tutup detail mata kuliah"
                        class="hidden sm:flex w-10 h-10 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 items-center justify-center transition cursor-pointer">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>
            </div>

            <!-- Isi Detail Mata Kuliah -->
            <div class="p-4 sm:p-7 overflow-y-auto bg-slate-50/50">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-6 items-start">

                    <!-- Kolom Kiri: Informasi Perkuliahan & Tautan Perkuliahan -->
                    <div class="lg:col-span-2 space-y-4 sm:space-y-6">
                        <section class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-6 shadow-xs">
                            <div class="flex items-center gap-2.5 pb-3.5 sm:pb-4 border-b border-slate-100">
                                <i class="fa-regular fa-calendar text-brand-600 text-sm"></i>
                                <h3 class="font-display text-sm sm:text-base font-bold text-slate-900">
                                    Informasi perkuliahan
                                </h3>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-6 pt-4 sm:pt-5">
                                <div>
                                    <p class="text-xs font-medium text-slate-400">Jadwal Masuk</p>
                                    <p id="detailMkHari" class="text-base sm:text-lg font-bold text-slate-900 mt-1"></p>
                                    <p id="detailMkJam" class="text-xs text-slate-400 mt-0.5"></p>
                                </div>

                                <div>
                                    <p class="text-xs font-medium text-slate-400">SKS</p>
                                    <p id="detailMkSks" class="text-base sm:text-lg font-bold text-slate-900 mt-1"></p>
                                </div>
                            </div>
                        </section>

                        <section class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-6 shadow-xs">
                            <div class="flex items-center gap-2.5 pb-3.5 sm:pb-4 border-b border-slate-100">
                                <i class="fa-solid fa-link text-brand-600 text-sm"></i>
                                <h3 class="font-display text-sm sm:text-base font-bold text-slate-900">
                                    Tautan perkuliahan
                                </h3>
                            </div>

                            <div class="divide-y divide-slate-100 pt-1 text-xs sm:text-sm">
                                <div class="py-3 sm:py-3.5 flex items-center justify-between gap-3">
                                    <span class="text-slate-500 shrink-0">Link Grup</span>
                                    <div id="detailLinkWa" class="text-right"></div>
                                </div>

                                <div class="py-3 sm:py-3.5 flex items-center justify-between gap-3">
                                    <span class="text-slate-500 shrink-0">Link LMS</span>
                                    <div id="detailLinkLms" class="text-right"></div>
                                </div>

                                <div class="py-3 sm:py-3.5 flex items-center justify-between gap-3">
                                    <span class="text-slate-500 shrink-0">Link Grup Kelompok</span>
                                    <div id="detailLinkKelompok" class="text-right"></div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- Kolom Kanan: Daftar Dosen Pengampu -->
                    <section class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-6 shadow-xs">
                        <div class="flex items-center justify-between gap-2 pb-3.5 sm:pb-4 border-b border-slate-100">
                            <h3 class="font-display text-sm sm:text-base font-bold text-slate-900">
                                Dosen pengampu
                            </h3>
                            <span id="detailJumlahDosen" class="px-2.5 py-0.5 rounded-full bg-brand-50 text-brand-700 text-xs font-bold">
                                0
                            </span>
                        </div>

                        <div id="detailDaftarDosen" class="mt-4 space-y-3"></div>
                    </section>

                </div>
            </div>

        </div>
    </div>

    <!-- Modal Konfirmasi Hapus Mata Kuliah -->
    <div
        id="modalKonfirmasiHapusMk"
        class="fixed inset-0 z-[60] hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalKonfirmasiHapusMkTitle">
        <div class="w-full max-w-md bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden p-5 sm:p-6 space-y-5">
            <div class="flex items-start gap-3.5">
                <div class="w-11 h-11 rounded-2xl bg-rose-50 border border-rose-200/80 text-rose-600 flex items-center justify-center shrink-0">
                    <i class="fa-regular fa-trash-can"></i>
                </div>
                <div>
                    <h2 id="modalKonfirmasiHapusMkTitle" class="font-display text-lg font-bold text-slate-900">Hapus mata kuliah?</h2>
                    <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                        Data <strong id="namaMkHapusKonfirmasi" class="text-slate-800">ini</strong> akan dihapus permanen.
                    </p>
                </div>
            </div>
            <form method="POST" action="mata_kuliah.php" id="formKonfirmasiHapusMk" class="flex items-center justify-end gap-2.5 pt-2">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="aksi" value="hapus_mk">
                <input type="hidden" name="id_data_mata_kuliah" id="idMkHapusKonfirmasi" value="0">
                <button
                    type="button"
                    id="btnBatalKonfirmasiHapusMk"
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

    <!-- Modal Tambah / Edit Mata Kuliah Baru -->
    <div
        id="modalTambahMk"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalMkTitle">
        <div class="w-full max-w-2xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">

            <!-- Header Modal -->
            <div class="px-4 sm:px-7 pt-5 sm:pt-6 pb-4 border-b border-slate-100 flex items-start justify-between gap-3 sm:gap-4 shrink-0">
                <div class="min-w-0">
                    <h2 id="modalMkTitle" class="font-display text-lg sm:text-2xl font-bold text-slate-900 tracking-tight">
                        Tambah mata kuliah
                    </h2>
                </div>
                <button
                    type="button"
                    id="closeModalMkBtn"
                    aria-label="Tutup modal"
                    class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <!-- Form Modal -->
            <form action="mata_kuliah.php" method="POST" id="formMk" class="flex flex-col overflow-hidden">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="aksi" value="simpan_mk">
                <input type="hidden" name="id_data_mata_kuliah" id="idMkEdit" value="0">

                <div class="p-4 sm:p-7 space-y-5 sm:space-y-6 overflow-y-auto">

                    <!-- Bagian 1: Informasi mata kuliah (Urutan wajib: Kode MK, Nama MK, Jumlah SKS, Hari, Jam masuk, Jam Selesai) -->
                    <div class="space-y-4">

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5 sm:gap-4">
                            <div>
                                <label for="kodeMk" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Kode Mata Kuliah
                                </label>
                                <input
                                    type="text"
                                    id="kodeMk"
                                    name="kode_mata_kuliah"
                                    maxlength="20"
                                    placeholder="Kode mata kuliah"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            </div>

                            <div class="sm:col-span-2">
                                <label for="namaMk" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Nama mata kuliah <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="namaMk"
                                    name="nama_mata_kuliah"
                                    required
                                    maxlength="150"
                                    placeholder="Masukkan nama mata kuliah"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3.5 sm:gap-4">
                            <div>
                                <label for="sksMk" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Jumlah SKS <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="number"
                                    id="sksMk"
                                    name="sks"
                                    required
                                    min="1"
                                    max="24"
                                    placeholder="Masukkan SKS"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            </div>

                            <div>
                                <label for="hariMk" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Hari <span class="text-rose-500">*</span>
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                        <i class="fa-regular fa-calendar text-xs"></i>
                                    </span>
                                    <select
                                        id="hariMk"
                                        name="hari"
                                        required
                                        class="appearance-none w-full pl-9 pr-8 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                        <option value="" disabled selected>Pilih hari</option>
                                        <?php foreach ($daftar_hari_valid as $h): ?>
                                            <option value="<?= htmlspecialchars($h, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?= htmlspecialchars($h, ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <i class="fa-solid fa-chevron-down text-[11px] text-slate-400 pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2"></i>
                                </div>
                            </div>

                            <div>
                                <label for="jamMasukMk" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Jam masuk <span class="text-rose-500">*</span>
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                        <i class="fa-regular fa-clock text-xs"></i>
                                    </span>
                                    <input
                                        type="time"
                                        id="jamMasukMk"
                                        name="jam_masuk"
                                        required
                                        class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                </div>
                            </div>

                            <div>
                                <label for="jamSelesaiMk" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Jam Selesai
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                        <i class="fa-regular fa-clock text-xs"></i>
                                    </span>
                                    <input
                                        type="time"
                                        id="jamSelesaiMk"
                                        name="jam_selesai"
                                        class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/70 text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Bagian 2: Tautan perkuliahan -->
                    <div class="space-y-4 pt-2 border-t border-slate-100">
                        <h3 class="font-display text-sm font-bold text-slate-900">
                            Tautan perkuliahan
                        </h3>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 sm:gap-4">
                            <div>
                                <label for="linkWaMk" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Link grup WA
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                        <i class="fa-solid fa-link text-xs"></i>
                                    </span>
                                    <input
                                        type="url"
                                        id="linkWaMk"
                                        name="tautan_grup_wa"
                                        maxlength="255"
                                        placeholder="https://..."
                                        class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                </div>
                            </div>

                            <div>
                                <label for="linkLmsMk" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Link LMS
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                        <i class="fa-solid fa-link text-xs"></i>
                                    </span>
                                    <input
                                        type="url"
                                        id="linkLmsMk"
                                        name="tautan_lms"
                                        maxlength="255"
                                        placeholder="https://..."
                                        class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                </div>
                            </div>
                        </div>

                        <div>
                            <label for="linkKelompokMk" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Link Grup Kelompok
                            </label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                    <i class="fa-solid fa-link text-xs"></i>
                                </span>
                                <input
                                    type="url"
                                    id="linkKelompokMk"
                                    name="tautan_grup_kelompok"
                                    maxlength="255"
                                    placeholder="https://..."
                                    class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            </div>
                        </div>
                    </div>

                    <!-- Bagian 3: Dosen pengampu (Otomatis ditarik dari tabel data_dosen) -->
                    <div class="space-y-4 pt-2 border-t border-slate-100">
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="font-display text-sm font-bold text-slate-900">
                                Dosen pengampu
                            </h3>
                            <button
                                type="button"
                                id="btnTambahBarisDosen"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-brand-50 hover:bg-brand-100 text-brand-700 text-xs font-semibold transition cursor-pointer shrink-0">
                                <i class="fa-solid fa-user-plus text-[11px]"></i>
                                <span>Tambah dosen</span>
                            </button>
                        </div>

                        <?php if (empty($daftar_dosen_master)): ?>
                            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800">
                                Belum ada data di tabel <strong>data_dosen</strong>. Silakan pilih opsi <em>Tambahkan nama dosen</em> di bawah untuk mengisi langsung.
                            </div>
                        <?php endif; ?>

                        <div id="wadahDaftarDosenForm" class="space-y-3.5"></div>
                    </div>

                </div>

                <!-- Footer Modal -->
                <div class="px-4 sm:px-7 py-4 border-t border-slate-100 bg-white flex flex-col-reverse sm:flex-row sm:items-center justify-between gap-3 shrink-0">
                    <span class="text-xs text-slate-400 text-center sm:text-left">* Wajib diisi (Nama MK, Jumlah SKS, Hari, Jam masuk)</span>
                    <div class="grid grid-cols-2 sm:flex items-center gap-2.5 sm:gap-3">
                        <button
                            type="button"
                            id="batalModalMkBtn"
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

    <script>
        const masterDataDosen = <?= json_encode($daftar_dosen_master, JSON_UNESCAPED_UNICODE); ?>;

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

        function buatWaUrl(noHp) {
            const digits = String(noHp || '').replace(/\D+/g, '');
            if (!digits) return null;
            const normalized = digits.startsWith('0') ? '62' + digits.slice(1) : digits;
            return 'https://wa.me/' + normalized;
        }

        function buatTautanHtml(url, label) {
            const bersih = String(url || '').trim();
            const safeLabel = String(label || 'Buka Tautan').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            if (!bersih) {
                return `<span class="text-xs text-slate-400">${safeLabel} belum ditambahkan</span>`;
            }
            const safeHref = bersih.replace(/"/g, '&quot;');
            return `<a href="${safeHref}" target="_blank" rel="noopener noreferrer" aria-label="Buka ${safeLabel}" class="inline-flex items-center gap-1.5 text-brand-600 hover:text-brand-700 font-semibold hover:underline break-all"><span>${safeLabel}</span><i class="fa-solid fa-arrow-up-right-from-square text-[11px] shrink-0" aria-hidden="true"></i></a>`;
        }

        // Pencarian Mata Kuliah, Filter Hari & Paginasi (9 item per halaman)
        const ITEMS_PER_PAGE_MK = 9;
        let halamanAktifMk = 1;

        const cariMataKuliah = document.getElementById('cariMataKuliah');
        const filterHariMk = document.getElementById('filterHariMk');
        const badgeJumlahDaftarMk = document.getElementById('badgeJumlahDaftarMk');
        const filterDaftarMkKosong = document.getElementById('filterDaftarMkKosong');
        const paginasiDaftarMk = document.getElementById('paginasiDaftarMk');
        const infoPaginasiMk = document.getElementById('infoPaginasiMk');
        const tombolPaginasiMk = document.getElementById('tombolPaginasiMk');

        function renderKontrolPaginasiMk(totalItem, totalHalaman, awalIdx, akhirIdx) {
            if (!paginasiDaftarMk || !infoPaginasiMk || !tombolPaginasiMk) return;

            if (totalItem === 0 || totalHalaman <= 1) {
                paginasiDaftarMk.classList.add('hidden');
                infoPaginasiMk.textContent = '';
                tombolPaginasiMk.innerHTML = '';
                return;
            }

            paginasiDaftarMk.classList.remove('hidden');
            infoPaginasiMk.textContent = `Menampilkan ${awalIdx + 1}–${akhirIdx} dari ${totalItem} mata kuliah`;

            tombolPaginasiMk.innerHTML = '';

            const buatTombolHal = (labelHtml, targetHal, opsi = {}) => {
                const {
                    aktif = false, nonAktif = false, ariaLabel = '', isNav = false
                } = opsi;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.innerHTML = labelHtml;
                if (ariaLabel) btn.setAttribute('aria-label', ariaLabel);
                btn.disabled = nonAktif;

                const ukuranClass = isNav ?
                    'h-10 px-4 rounded-full inline-flex items-center justify-center gap-2 text-xs sm:text-sm font-medium' :
                    'w-10 h-10 rounded-full inline-flex items-center justify-center text-xs sm:text-sm font-semibold';

                if (aktif) {
                    btn.className = `${ukuranClass} bg-brand-600 text-white shadow-sm cursor-pointer`;
                } else if (nonAktif) {
                    btn.className = `${ukuranClass} border border-slate-200/70 bg-slate-50/70 text-slate-300 cursor-not-allowed`;
                } else {
                    btn.className = `${ukuranClass} border border-slate-200/90 bg-white hover:bg-slate-50 text-slate-700 transition cursor-pointer`;
                }

                if (!nonAktif && !aktif) {
                    btn.addEventListener('click', () => {
                        halamanAktifMk = targetHal;
                        terapkanFilterDaftarMk(false);
                        document.getElementById('gridDaftarMk')?.scrollIntoView({
                            behavior: 'smooth',
                            block: 'nearest'
                        });
                    });
                }

                return btn;
            };

            // Tombol "< Sebelumnya"
            tombolPaginasiMk.appendChild(
                buatTombolHal(
                    '<i class="fa-solid fa-chevron-left text-[11px]"></i><span>Sebelumnya</span>',
                    halamanAktifMk - 1, {
                        nonAktif: halamanAktifMk <= 1,
                        ariaLabel: 'Halaman sebelumnya',
                        isNav: true
                    }
                )
            );

            // Tombol Nomor Halaman
            for (let hal = 1; hal <= totalHalaman; hal++) {
                tombolPaginasiMk.appendChild(
                    buatTombolHal(
                        String(hal),
                        hal, {
                            aktif: hal === halamanAktifMk,
                            ariaLabel: `Halaman ${hal}`
                        }
                    )
                );
            }

            // Tombol "Berikutnya >"
            tombolPaginasiMk.appendChild(
                buatTombolHal(
                    '<span>Berikutnya</span><i class="fa-solid fa-chevron-right text-[11px]"></i>',
                    halamanAktifMk + 1, {
                        nonAktif: halamanAktifMk >= totalHalaman,
                        ariaLabel: 'Halaman berikutnya',
                        isNav: true
                    }
                )
            );
        }

        function terapkanFilterDaftarMk(resetHalaman = true) {
            const cards = Array.from(document.querySelectorAll('[data-detail-mk]'));
            if (cards.length === 0) return;

            if (resetHalaman) {
                halamanAktifMk = 1;
            }

            const q = (cariMataKuliah?.value || '').trim().toLowerCase();
            const hariDipilih = (filterHariMk?.value || '').trim();

            const kartuCocok = cards.filter((card) => {
                const teksCari = (card.getAttribute('data-cari-mk') || '').toLowerCase();
                const hariCard = (card.getAttribute('data-hari-mk') || '').trim();
                const cocokCari = q === '' || teksCari.includes(q);
                const cocokHari = hariDipilih === '' || hariCard === hariDipilih;
                return cocokCari && cocokHari;
            });

            const totalCocok = kartuCocok.length;
            const totalHalaman = Math.max(1, Math.ceil(totalCocok / ITEMS_PER_PAGE_MK));
            if (halamanAktifMk > totalHalaman) {
                halamanAktifMk = totalHalaman;
            }

            const awalIdx = (halamanAktifMk - 1) * ITEMS_PER_PAGE_MK;
            const akhirIdx = Math.min(awalIdx + ITEMS_PER_PAGE_MK, totalCocok);
            const setKartuHalaman = new Set(kartuCocok.slice(awalIdx, akhirIdx));

            cards.forEach((card) => {
                card.classList.toggle('hidden', !setKartuHalaman.has(card));
            });

            if (badgeJumlahDaftarMk) {
                badgeJumlahDaftarMk.textContent = `${totalCocok} mata kuliah`;
            }
            if (filterDaftarMkKosong) {
                filterDaftarMkKosong.classList.toggle('hidden', totalCocok > 0);
            }

            renderKontrolPaginasiMk(totalCocok, totalHalaman, awalIdx, akhirIdx);
        }

        cariMataKuliah?.addEventListener('input', () => terapkanFilterDaftarMk(true));
        filterHariMk?.addEventListener('change', () => terapkanFilterDaftarMk(true));

        // Dynamic Dosen Rows di Form Modal (Otomatis dari tabel data_dosen + tambah baru)
        const wadahDaftarDosenForm = document.getElementById('wadahDaftarDosenForm');
        const btnTambahBarisDosen = document.getElementById('btnTambahBarisDosen');

        function cariMasterDosen(data = {}) {
            const idNum = Number(data.id_dosen || 0);
            if (idNum > 0) {
                const byId = masterDataDosen.find((d) => Number(d.id_dosen) === idNum);
                if (byId) return byId;
            }
            const nipCari = String(data.nip || '').trim();
            if (nipCari !== '') {
                const byNip = masterDataDosen.find((d) => String(d.nip || '').trim() === nipCari);
                if (byNip) return byNip;
            }
            const namaCari = String(data.nama || data.nama_dosen || '').trim().toLowerCase();
            if (namaCari !== '') {
                const byNama = masterDataDosen.find((d) => String(d.nama_dosen || '').trim().toLowerCase() === namaCari);
                if (byNama) return byNama;
            }
            return null;
        }

        function perbaruiLabelNomorDosen() {
            if (!wadahDaftarDosenForm) return;
            const rows = wadahDaftarDosenForm.querySelectorAll('[data-baris-dosen]');
            rows.forEach((row, idx) => {
                const labelEl = row.querySelector('[data-label-dosen]');
                if (labelEl) {
                    labelEl.textContent = `Dosen Pengampu ${idx + 1}`;
                }
                const btnHapus = row.querySelector('[data-hapus-dosen]');
                if (btnHapus) {
                    btnHapus.classList.toggle('hidden', rows.length <= 1);
                }
            });
        }

        function buatOpsiDosenHtml(idTerpilih = '') {
            const nilaiTerpilih = String(idTerpilih || '');

            let opsiDosenHtml = '<option value="" style="color: #1e293b; background-color: #ffffff;" class="text-slate-800 bg-white">Pilih nama dosen</option>';
            masterDataDosen.forEach((dsn) => {
                const idDsn = String(Number(dsn.id_dosen || 0));
                if (idDsn === '0') return;
                const nmMaster = String(dsn.nama_dosen || '');
                const nipMaster = String(dsn.nip || '');
                const telpMaster = String(dsn.nomor_telepon || '');
                const terpilih = nilaiTerpilih !== '' && nilaiTerpilih !== '__baru__' && nilaiTerpilih === idDsn;

                const safeNip = nipMaster.replace(/"/g, '&quot;');
                const safeTelp = telpMaster.replace(/"/g, '&quot;');
                const safeLabel = nmMaster.replace(/</g, '&lt;').replace(/>/g, '&gt;');
                const safeNipLabel = nipMaster.replace(/</g, '&lt;').replace(/>/g, '&gt;');
                const teksOpsi = safeNipLabel !== '' ? `${safeLabel} (${safeNipLabel})` : safeLabel;

                opsiDosenHtml += `<option value="${idDsn}" data-nip="${safeNip}" data-telp="${safeTelp}" style="color: #1e293b; background-color: #ffffff;" class="text-slate-800 bg-white" ${terpilih ? 'selected' : ''}>${teksOpsi}</option>`;
            });

            const isBaruTerpilih = nilaiTerpilih === '__baru__';
            opsiDosenHtml += `<option value="__baru__" style="color: #1d4ed8; font-weight: 700; background-color: #dbeafe;" class="text-blue-700 font-bold bg-blue-100" ${isBaruTerpilih ? 'selected' : ''}>Tambahkan nama dosen</option>`;
            return opsiDosenHtml;
        }

        function sinkronkanGayaSelectDosen(selectEl) {
            if (!selectEl) return;
            const isBaru = selectEl.value === '__baru__';
            selectEl.style.color = isBaru ? '#1d4ed8' : '#1e293b';
            selectEl.style.fontWeight = isBaru ? '600' : '400';
            selectEl.style.backgroundColor = isBaru ? '#eff6ff' : '#ffffff';
        }

        function tambahBarisDosenForm(data = {}) {
            if (!wadahDaftarDosenForm) return;
            const cocokMaster = cariMasterDosen(data);
            const nilaiAwal = cocokMaster ? String(cocokMaster.id_dosen) : (data.id_dosen ? String(data.id_dosen) : '');

            const wrapper = document.createElement('div');
            wrapper.setAttribute('data-baris-dosen', '1');
            wrapper.className = 'p-3.5 sm:p-4 rounded-2xl border border-slate-200/80 bg-slate-50/50 space-y-3.5';

            wrapper.innerHTML = `
                <div class="flex items-center justify-between gap-2">
                    <span data-label-dosen class="text-xs font-bold text-slate-700">Dosen Pengampu</span>
                    <button
                        type="button"
                        data-hapus-dosen
                        class="inline-flex items-center gap-1 text-xs font-semibold text-rose-600 hover:text-rose-700 cursor-pointer py-0.5 px-1.5 rounded-lg hover:bg-rose-50 transition">
                        <i class="fa-regular fa-trash-can text-[11px]"></i>
                        <span>Hapus</span>
                    </button>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">
                        Nama dosen
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                            <i class="fa-regular fa-user text-xs"></i>
                        </span>
                        <select
                            name="id_dosen[]"
                            class="select-nama-dosen appearance-none w-full pl-9 pr-8 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                            ${buatOpsiDosenHtml(nilaiAwal)}
                        </select>
                        <i class="fa-solid fa-chevron-down text-[11px] text-slate-400 pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2"></i>
                    </div>
                </div>

                <div class="blok-dosen-baru hidden p-3.5 rounded-xl border border-blue-200 bg-blue-50/50 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-blue-700">Tambahkan nama dosen</span>
                        <span class="text-[11px] text-blue-600">Disimpan otomatis ke data dosen</span>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">
                            Nama lengkap dosen
                        </label>
                        <input
                            type="text"
                            name="dosen_nama_baru[]"
                            maxlength="150"
                            placeholder="Masukkan nama dosen"
                            class="input-nama-dosen-baru w-full px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                NIP
                            </label>
                            <input
                                type="text"
                                name="dosen_nip_baru[]"
                                maxlength="50"
                                placeholder="Opsional"
                                class="input-nip-dosen-baru w-full px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                No. Hp/WA dosen
                            </label>
                            <input
                                type="text"
                                name="dosen_telp_baru[]"
                                maxlength="30"
                                placeholder="Contoh: 0812..."
                                class="input-telp-dosen-baru w-full px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                        </div>
                    </div>
                </div>

                <div class="blok-dosen-eksisting grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">
                            NIP
                        </label>
                        <input
                            type="text"
                            readonly
                            placeholder="Otomatis dari data_dosen"
                            class="input-nip-dosen w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-100/80 text-sm text-slate-700 placeholder:text-slate-400 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">
                            No. Hp/WA dosen
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                <i class="fa-solid fa-phone text-xs"></i>
                            </span>
                            <input
                                type="text"
                                readonly
                                placeholder="Otomatis dari data_dosen"
                                class="input-telp-dosen w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-100/80 text-sm text-slate-700 placeholder:text-slate-400 focus:outline-none">
                        </div>
                    </div>
                </div>
            `;

            const selectDosen = wrapper.querySelector('.select-nama-dosen');
            const blokBaru = wrapper.querySelector('.blok-dosen-baru');
            const blokEksisting = wrapper.querySelector('.blok-dosen-eksisting');
            const inputNamaBaru = wrapper.querySelector('.input-nama-dosen-baru');
            const inputNipBaru = wrapper.querySelector('.input-nip-dosen-baru');
            const inputTelpBaru = wrapper.querySelector('.input-telp-dosen-baru');
            const inputNip = wrapper.querySelector('.input-nip-dosen');
            const inputTelp = wrapper.querySelector('.input-telp-dosen');

            function sinkronkanTampilanDosen() {
                const val = String(selectDosen?.value || '');
                const isBaru = val === '__baru__';

                sinkronkanGayaSelectDosen(selectDosen);
                blokBaru?.classList.toggle('hidden', !isBaru);
                blokEksisting?.classList.toggle('hidden', isBaru);

                if (inputNamaBaru) {
                    inputNamaBaru.required = isBaru;
                    if (!isBaru) {
                        inputNamaBaru.value = '';
                        if (inputNipBaru) inputNipBaru.value = '';
                        if (inputTelpBaru) inputTelpBaru.value = '';
                    }
                }

                if (!isBaru) {
                    const selectedOpt = selectDosen?.options[selectDosen.selectedIndex];
                    const nipVal = selectedOpt ? String(selectedOpt.getAttribute('data-nip') || '') : '';
                    const telpVal = selectedOpt ? String(selectedOpt.getAttribute('data-telp') || '') : '';
                    if (inputNip) inputNip.value = nipVal;
                    if (inputTelp) inputTelp.value = telpVal;
                }
            }

            sinkronkanTampilanDosen();
            selectDosen?.addEventListener('change', sinkronkanTampilanDosen);

            const btnHapus = wrapper.querySelector('[data-hapus-dosen]');
            btnHapus?.addEventListener('click', () => {
                wrapper.remove();
                perbaruiLabelNomorDosen();
            });

            wadahDaftarDosenForm.appendChild(wrapper);
            perbaruiLabelNomorDosen();
        }

        btnTambahBarisDosen?.addEventListener('click', () => {
            tambahBarisDosenForm({
                id_dosen: ''
            });
        });

        // Modal Tambah / Edit Mata Kuliah
        const modalMk = document.getElementById('modalTambahMk');
        const openModalMkBtn = document.getElementById('openModalMkBtn');
        const openModalMkEmptyBtn = document.getElementById('openModalMkEmptyBtn');
        const closeModalMkBtn = document.getElementById('closeModalMkBtn');
        const batalModalMkBtn = document.getElementById('batalModalMkBtn');

        const modalMkTitle = document.getElementById('modalMkTitle');
        const idMkEdit = document.getElementById('idMkEdit');
        const kodeMk = document.getElementById('kodeMk');
        const namaMk = document.getElementById('namaMk');
        const sksMk = document.getElementById('sksMk');
        const hariMk = document.getElementById('hariMk');
        const jamMasukMk = document.getElementById('jamMasukMk');
        const jamSelesaiMk = document.getElementById('jamSelesaiMk');
        const linkWaMk = document.getElementById('linkWaMk');
        const linkLmsMk = document.getElementById('linkLmsMk');
        const linkKelompokMk = document.getElementById('linkKelompokMk');

        function hitungJamSelesaiOtomatisJs() {
            if (!jamMasukMk || !sksMk || !jamSelesaiMk) return;
            const jamVal = String(jamMasukMk.value || '').trim();
            const sksVal = parseInt(String(sksMk.value || '0'), 10);
            const cocokJam = jamVal.match(/^([01]\d|2[0-3]):([0-5]\d)$/);

            if (!cocokJam || isNaN(sksVal) || sksVal < 1) {
                return;
            }

            const jamAwal = parseInt(cocokJam[1], 10);
            const menitAwal = parseInt(cocokJam[2], 10);
            const totalMenit = (jamAwal * 60) + menitAwal + (sksVal * 50);
            const menitHariIni = ((totalMenit % 1440) + 1440) % 1440;

            const jamAkhir = String(Math.floor(menitHariIni / 60)).padStart(2, '0');
            const menitAkhir = String(menitHariIni % 60).padStart(2, '0');
            jamSelesaiMk.value = `${jamAkhir}:${menitAkhir}`;
        }

        jamMasukMk?.addEventListener('change', hitungJamSelesaiOtomatisJs);
        jamMasukMk?.addEventListener('input', hitungJamSelesaiOtomatisJs);
        sksMk?.addEventListener('change', hitungJamSelesaiOtomatisJs);
        sksMk?.addEventListener('input', hitungJamSelesaiOtomatisJs);

        function bukaModalMkBaru() {
            if (modalMkTitle) modalMkTitle.textContent = 'Tambah mata kuliah';
            if (idMkEdit) idMkEdit.value = '0';
            if (kodeMk) kodeMk.value = '';
            if (namaMk) namaMk.value = '';
            if (sksMk) sksMk.value = '';
            if (hariMk) hariMk.value = '';
            if (jamMasukMk) jamMasukMk.value = '';
            if (jamSelesaiMk) jamSelesaiMk.value = '';
            if (linkWaMk) linkWaMk.value = '';
            if (linkLmsMk) linkLmsMk.value = '';
            if (linkKelompokMk) linkKelompokMk.value = '';

            if (wadahDaftarDosenForm) {
                wadahDaftarDosenForm.innerHTML = '';
                tambahBarisDosenForm({
                    id_dosen: ''
                });
            }

            modalMk?.classList.remove('hidden');
            modalMk?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
            setTimeout(() => kodeMk?.focus(), 50);
        }

        function bukaModalEditMk(mkData) {
            if (!mkData) return;
            if (modalMkTitle) modalMkTitle.textContent = 'Edit mata kuliah';
            if (idMkEdit) idMkEdit.value = String(mkData.id || 0);
            if (kodeMk) kodeMk.value = mkData.kode || '';
            if (namaMk) namaMk.value = mkData.nama || '';
            if (sksMk) sksMk.value = String(mkData.sks || '');
            if (hariMk) hariMk.value = mkData.hari || '';
            if (jamMasukMk) jamMasukMk.value = mkData.jam_masuk || '';
            if (jamSelesaiMk) jamSelesaiMk.value = mkData.jam_selesai || '';
            if (linkWaMk) linkWaMk.value = mkData.wa || '';
            if (linkLmsMk) linkLmsMk.value = mkData.lms || '';
            if (linkKelompokMk) linkKelompokMk.value = mkData.kelompok || '';

            const daftarDosen = Array.isArray(mkData.dosen_list) && mkData.dosen_list.length > 0 ?
                mkData.dosen_list : [{
                    id_dosen: ''
                }];

            if (wadahDaftarDosenForm) {
                wadahDaftarDosenForm.innerHTML = '';
                daftarDosen.forEach((d) => tambahBarisDosenForm(d));
            }

            modalMk?.classList.remove('hidden');
            modalMk?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalMk() {
            modalMk?.classList.add('hidden');
            modalMk?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        openModalMkBtn?.addEventListener('click', bukaModalMkBaru);
        openModalMkEmptyBtn?.addEventListener('click', bukaModalMkBaru);
        closeModalMkBtn?.addEventListener('click', tutupModalMk);
        batalModalMkBtn?.addEventListener('click', tutupModalMk);

        modalMk?.addEventListener('click', (e) => {
            if (e.target === modalMk) tutupModalMk();
        });

        // Modal Detail Lengkap Mata Kuliah
        const modalDetailMk = document.getElementById('modalDetailMk');
        const closeModalDetailMkBtn = document.getElementById('closeModalDetailMkBtn');
        const closeModalDetailMkBtnMobile = document.getElementById('closeModalDetailMkBtnMobile');
        const btnEditDariDetailMk = document.getElementById('btnEditDariDetailMk');
        const btnBukaKonfirmasiHapusMk = document.getElementById('btnBukaKonfirmasiHapusMk');
        const idMkHapusDetail = document.getElementById('idMkHapusDetail');
        const modalKonfirmasiHapusMk = document.getElementById('modalKonfirmasiHapusMk');
        const idMkHapusKonfirmasi = document.getElementById('idMkHapusKonfirmasi');
        const namaMkHapusKonfirmasi = document.getElementById('namaMkHapusKonfirmasi');
        const btnBatalKonfirmasiHapusMk = document.getElementById('btnBatalKonfirmasiHapusMk');

        const detailMkKode = document.getElementById('detailMkKode');
        const detailMkNama = document.getElementById('detailMkNama');
        const detailMkHari = document.getElementById('detailMkHari');
        const detailMkJam = document.getElementById('detailMkJam');
        const detailMkSks = document.getElementById('detailMkSks');
        const detailLinkWa = document.getElementById('detailLinkWa');
        const detailLinkLms = document.getElementById('detailLinkLms');
        const detailLinkKelompok = document.getElementById('detailLinkKelompok');
        const detailJumlahDosen = document.getElementById('detailJumlahDosen');
        const detailDaftarDosen = document.getElementById('detailDaftarDosen');

        let mkAktifDetail = null;

        function bukaModalDetailMk(mkData) {
            if (!mkData) return;
            mkAktifDetail = mkData;

            if (detailMkKode) detailMkKode.textContent = mkData.kode || '';
            if (detailMkNama) detailMkNama.textContent = mkData.nama || '';
            if (detailMkHari) detailMkHari.textContent = mkData.hari || '';
            if (detailMkJam) detailMkJam.textContent = `${mkData.jam_masuk || ''} – ${mkData.jam_selesai || ''} WITA`;
            if (detailMkSks) detailMkSks.textContent = `${mkData.sks || 0} SKS`;
            if (idMkHapusDetail) idMkHapusDetail.value = String(mkData.id || 0);

            if (detailLinkWa) detailLinkWa.innerHTML = buatTautanHtml(mkData.wa, 'Grup WA');
            if (detailLinkLms) detailLinkLms.innerHTML = buatTautanHtml(mkData.lms, 'LMS');
            if (detailLinkKelompok) detailLinkKelompok.innerHTML = buatTautanHtml(mkData.kelompok, 'Kelompok');

            const dosenList = Array.isArray(mkData.dosen_list) ? mkData.dosen_list : [];

            if (detailJumlahDosen) detailJumlahDosen.textContent = String(dosenList.length);

            if (detailDaftarDosen) {
                detailDaftarDosen.innerHTML = '';
                if (dosenList.length === 0) {
                    detailDaftarDosen.innerHTML = '<p class="text-xs text-slate-400">Belum ada dosen pengampu yang dipilih.</p>';
                } else {
                    dosenList.forEach((d) => {
                        const namaDosen = String(d.nama || 'Dosen Pengampu');
                        const nipDosen = String(d.nip || '').trim();
                        const telpDosen = String(d.telepon || '').trim();
                        const waUrl = buatWaUrl(telpDosen);

                        const cardDosen = document.createElement('div');
                        cardDosen.className = 'p-3.5 sm:p-4 rounded-2xl border border-slate-100 bg-slate-50/60 flex items-start gap-3 sm:gap-3.5';

                        const iconWrap = document.createElement('div');
                        iconWrap.className = 'w-9 h-9 rounded-full bg-brand-50 text-brand-600 flex items-center justify-center shrink-0 mt-0.5';
                        iconWrap.innerHTML = '<i class="fa-regular fa-user text-xs"></i>';

                        const bodyWrap = document.createElement('div');
                        bodyWrap.className = 'min-w-0 flex-1';

                        const pNama = document.createElement('p');
                        pNama.className = 'text-sm font-bold text-slate-900 break-words';
                        pNama.textContent = namaDosen;

                        const pNip = document.createElement('p');
                        pNip.className = 'text-xs text-slate-400 mt-0.5 break-all';
                        pNip.textContent = nipDosen !== '' ? nipDosen : 'NIP belum diisi';

                        bodyWrap.appendChild(pNama);
                        bodyWrap.appendChild(pNip);

                        if (waUrl) {
                            const aWa = document.createElement('a');
                            aWa.href = waUrl;
                            aWa.target = '_blank';
                            aWa.rel = 'noopener noreferrer';
                            aWa.className = 'mt-3 inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-semibold transition';
                            aWa.innerHTML = '<i class="fa-regular fa-comment-dots text-xs"></i><span>Hubungi</span>';
                            bodyWrap.appendChild(aWa);
                        } else {
                            const infoNomorKosong = document.createElement('p');
                            infoNomorKosong.className = 'mt-3 text-xs text-slate-400';
                            infoNomorKosong.textContent = 'Nomor WhatsApp belum ditambahkan';
                            bodyWrap.appendChild(infoNomorKosong);
                        }

                        cardDosen.appendChild(iconWrap);
                        cardDosen.appendChild(bodyWrap);
                        detailDaftarDosen.appendChild(cardDosen);
                    });
                }
            }

            modalDetailMk?.classList.remove('hidden');
            modalDetailMk?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalDetailMk() {
            modalDetailMk?.classList.add('hidden');
            modalDetailMk?.classList.remove('flex');
            if (modalKonfirmasiHapusMk?.classList.contains('hidden')) {
                document.body.classList.remove('overflow-hidden');
            }
        }

        closeModalDetailMkBtn?.addEventListener('click', tutupModalDetailMk);
        closeModalDetailMkBtnMobile?.addEventListener('click', tutupModalDetailMk);
        modalDetailMk?.addEventListener('click', (e) => {
            if (e.target === modalDetailMk) tutupModalDetailMk();
        });

        function bukaModalKonfirmasiHapusMk() {
            const idMk = idMkHapusDetail?.value || '0';
            if (!idMk || idMk === '0') return;
            if (idMkHapusKonfirmasi) idMkHapusKonfirmasi.value = idMk;
            if (namaMkHapusKonfirmasi) {
                namaMkHapusKonfirmasi.textContent = mkAktifDetail?.nama ? `"${mkAktifDetail.nama}"` : 'ini';
            }
            modalKonfirmasiHapusMk?.classList.remove('hidden');
            modalKonfirmasiHapusMk?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalKonfirmasiHapusMk() {
            modalKonfirmasiHapusMk?.classList.add('hidden');
            modalKonfirmasiHapusMk?.classList.remove('flex');
            if (modalDetailMk && !modalDetailMk.classList.contains('hidden')) {
                document.body.classList.add('overflow-hidden');
            } else {
                document.body.classList.remove('overflow-hidden');
            }
        }

        btnBukaKonfirmasiHapusMk?.addEventListener('click', bukaModalKonfirmasiHapusMk);
        btnBatalKonfirmasiHapusMk?.addEventListener('click', tutupModalKonfirmasiHapusMk);
        modalKonfirmasiHapusMk?.addEventListener('click', (e) => {
            if (e.target === modalKonfirmasiHapusMk) tutupModalKonfirmasiHapusMk();
        });

        btnEditDariDetailMk?.addEventListener('click', () => {
            if (!mkAktifDetail) return;
            const salinan = {
                ...mkAktifDetail
            };
            tutupModalDetailMk();
            bukaModalEditMk(salinan);
        });

        const itemCardsMk = document.querySelectorAll('[data-detail-mk]');
        itemCardsMk.forEach((card) => {
            const parseCardData = () => {
                try {
                    return JSON.parse(card.getAttribute('data-mk') || '{}');
                } catch (_) {
                    return null;
                }
            };

            card.addEventListener('click', () => bukaModalDetailMk(parseCardData()));
            card.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    bukaModalDetailMk(parseCardData());
                }
            });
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
                if (modalKonfirmasiHapusMk && !modalKonfirmasiHapusMk.classList.contains('hidden')) tutupModalKonfirmasiHapusMk();
                else if (modalKontributorPengembang && !modalKontributorPengembang.classList.contains('hidden')) closeModalKontributor();
                else if (modalMk && !modalMk.classList.contains('hidden')) tutupModalMk();
                else if (modalDetailMk && !modalDetailMk.classList.contains('hidden')) tutupModalDetailMk();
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
                    (label.includes('simpan') || label.includes('perubahan') ? 'Menyimpan...' : 'Memproses...');
                submitButton.disabled = true;
                submitButton.setAttribute('aria-busy', 'true');
                submitButton.classList.add('opacity-70', 'cursor-wait');
                submitButton.innerHTML = `<i class="fa-solid fa-spinner fa-spin mr-2" aria-hidden="true"></i><span>${loadingText}</span>`;
            });
        });

        // Inisialisasi paginasi awal
        terapkanFilterDaftarMk(true);

        <?php if ($buka_modal_otomatis): ?>
            bukaModalMkBaru();
        <?php elseif ($buka_detail_id > 0): ?>
                (function() {
                    itemCardsMk.forEach((c) => {
                        try {
                            const d = JSON.parse(c.getAttribute('data-mk') || '{}');
                            if (Number(d.id) === <?= $buka_detail_id; ?>) {
                                bukaModalDetailMk(d);
                            }
                        } catch (_) {}
                    });
                })();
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