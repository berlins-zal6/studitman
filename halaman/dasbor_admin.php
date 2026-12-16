<?php
date_default_timezone_set('Asia/Makassar');
session_start();

require_once __DIR__ . '/../konfigurasi/koneksi.php';

// 1. Validasi sesi dan otorisasi peran administrator secara langsung ke basis data
if (!isset($_SESSION['id_pengguna'])) {
    header("Location: ../autentikasi/login.php");
    exit;
}

$id_admin_login = (int) $_SESSION['id_pengguna'];
$stmt_cek_admin = mysqli_prepare(
    $koneksi,
    "SELECT id_pengguna, nama_lengkap, nama_panggilan, email, peran, gambar_profil
     FROM pengguna
     WHERE id_pengguna = ?
     LIMIT 1"
);

$data_admin = null;
if ($stmt_cek_admin) {
    mysqli_stmt_bind_param($stmt_cek_admin, 'i', $id_admin_login);
    mysqli_stmt_execute($stmt_cek_admin);
    $res_admin  = mysqli_stmt_get_result($stmt_cek_admin);
    $data_admin = mysqli_fetch_assoc($res_admin);
    mysqli_stmt_close($stmt_cek_admin);
}

if (!$data_admin || mb_strtolower(trim((string) ($data_admin['peran'] ?? '')), 'UTF-8') !== 'admin') {
    header("Location: dasbor.php");
    exit;
}

$_SESSION['peran'] = 'admin';

// 2. Identifikasi perangkat non-desktop melalui User-Agent di sisi peladen
$user_agent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
$is_mobile_ua = (bool) preg_match(
    '/(android|webos|iphone|ipad|ipod|blackberry|iemobile|opera mini|mobile|tablet)/i',
    $user_agent
);

// 3. Pembangkitan token CSRF untuk keamanan formulir mutasi data
if (empty($_SESSION['csrf_admin_token'])) {
    $_SESSION['csrf_admin_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_admin_token'];

// 4. Konfigurasi metadata tabel basis data
$daftar_tabel_meta = [
    'pengguna' => [
        'label' => 'Pengguna',
        'ikon'  => 'fa-users',
        'desc'  => 'Pengelolaan akun pengguna, hak akses peran, dan status verifikasi.',
    ],
    'data_dosen' => [
        'label' => 'Data Dosen',
        'ikon'  => 'fa-chalkboard-user',
        'desc'  => 'Pengelolaan data induk dosen, nomor induk, dan informasi kontak.',
    ],
    'data_mata_kuliah' => [
        'label' => 'Mata Kuliah',
        'ikon'  => 'fa-book-open',
        'desc'  => 'Pengelolaan jadwal perkuliahan, kode mata kuliah, bobot SKS, dan tautan pembelajaran.',
    ],
    'tugas' => [
        'label' => 'Tugas',
        'ikon'  => 'fa-list-check',
        'desc'  => 'Pemantauan penugasan akademik, tingkat prioritas, dan status penyelesaian.',
    ],
    'catatan' => [
        'label' => 'Catatan',
        'ikon'  => 'fa-note-sticky',
        'desc'  => 'Pengelolaan arsip catatan perkuliahan dan klasifikasi kategori catatan.',
    ],
    'transaksi' => [
        'label' => 'Transaksi',
        'ikon'  => 'fa-money-bill-transfer',
        'desc'  => 'Rekapitulasi arus kas masuk dan keluar pada seluruh akun pengguna.',
    ],
    'simpan_pinjam' => [
        'label' => 'Simpan Pinjam',
        'ikon'  => 'fa-piggy-bank',
        'desc'  => 'Pengelolaan pencatatan tabungan, pinjaman, nilai pokok, dan saldo tersisa.',
    ],
    'reset_kata_sandi' => [
        'label' => 'Reset Kata Sandi',
        'ikon'  => 'fa-key',
        'desc'  => 'pencatatan riwayat permintaan pemulihan kredensial kata sandi.',
    ],
    'pesan_bantuan' => [
        'label' => 'Pesan Bantuan',
        'ikon'  => 'fa-headset',
        'desc'  => 'Penelaahan tiket bantuan pengguna, lampiran gambar, dan penyampaian tanggapan resmi.',
    ],
];

// Rekomendasi balasan cepat berbahasa Indonesia baku dan akademis
$rekomendasi_balasan_cepat = [
    [
        'judul' => 'Verifikasi & Tindak Lanjut',
        'teks'  => "Yth. Pengguna,\n\nTerima kasih atas penyampaian laporan Anda. Permintaan bantuan tersebut telah kami terima dan sedang dalam proses verifikasi serta tindak lanjut oleh tim pengelola sistem. Kami akan menginformasikan pembaruan statusnya segera setelah proses penanganan selesai.\n\nHormat kami,\nAdministrator Studitman",
    ],
    [
        'judul' => 'Permintaan Informasi Tambahan',
        'teks'  => "Yth. Pengguna,\n\nSehubungan dengan laporan yang Anda sampaikan, mohon berkenan melampirkan informasi pendukung tambahan (seperti tangkapan layar utuh, waktu kejadian, atau rincian langkah sebelum kendala muncul) guna mempercepat proses diagnosis dan penyelesaian masalah.\n\nHormat kami,\nAdministrator Studitman",
    ],
    [
        'judul' => 'Kendala Telah Diselesaikan',
        'teks'  => "Yth. Pengguna,\n\nDengan hormat, kami informasikan bahwa kendala yang Anda laporkan telah selesai ditangani dan diperbaiki. Silakan melakukan pengujian ulang pada akun atau fitur terkait, serta menghubungi kami kembali apabila masih ditemukan hambatan.\n\nHormat kami,\nAdministrator Studitman",
    ],
    [
        'judul' => 'Arahan Penggunaan Fitur',
        'teks'  => "Yth. Pengguna,\n\nTerima kasih telah menghubungi layanan bantuan. Berdasarkan penelaahan kami, fitur tersebut dapat diakses dan dikelola secara mandiri melalui menu terkait pada dasbor sesuai panduan yang tersedia. Apabila memerlukan pendampingan lebih lanjut, silakan menyampaikan detail kebutuhannya.\n\nHormat kami,\nAdministrator Studitman",
    ],
];

$tabel_tersedia = [];
$res_show_tbl = mysqli_query($koneksi, "SHOW TABLES");
if ($res_show_tbl) {
    while ($r_tbl = mysqli_fetch_row($res_show_tbl)) {
        if (!empty($r_tbl[0])) {
            $tabel_tersedia[(string) $r_tbl[0]] = true;
        }
    }
    mysqli_free_result($res_show_tbl);
}

$tabel_aktif = trim((string) ($_GET['tabel'] ?? $_POST['tabel'] ?? 'pengguna'));
if (!array_key_exists($tabel_aktif, $daftar_tabel_meta)) {
    $tabel_aktif = 'pengguna';
}

$halaman_pesan_bantuan = ($tabel_aktif === 'pesan_bantuan');

function ambil_struktur_tabel(mysqli $koneksi, string $nama_tabel): array
{
    $kolom_list  = [];
    $primary_key = null;
    $res = mysqli_query($koneksi, "SHOW COLUMNS FROM `{$nama_tabel}`");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $field = (string) $row['Field'];
            $type  = (string) $row['Type'];
            $null  = ((string) $row['Null'] === 'YES');
            $key   = (string) $row['Key'];
            $extra = (string) $row['Extra'];

            $enum_opsi = [];
            if (preg_match('/^enum\((.+)\)$/i', $type, $m)) {
                preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $m[1], $matches);
                $enum_opsi = array_map(static fn($v) => stripslashes($v), $matches[1] ?? []);
            }

            if ($key === 'PRI' && $primary_key === null) {
                $primary_key = $field;
            }

            $kolom_list[] = [
                'field'          => $field,
                'type'           => $type,
                'nullable'       => $null,
                'key'            => $key,
                'default'        => $row['Default'],
                'extra'          => $extra,
                'auto_increment' => str_contains(strtolower($extra), 'auto_increment'),
                'enum_opsi'      => $enum_opsi,
            ];
        }
        mysqli_free_result($res);
    }

    if ($primary_key === null && !empty($kolom_list)) {
        $primary_key = $kolom_list[0]['field'];
    }

    return [
        'primary_key' => $primary_key,
        'columns'     => $kolom_list,
    ];
}

function ambil_opsi_pengguna(mysqli $koneksi): array
{
    $list = [];
    $res = mysqli_query($koneksi, "SELECT id_pengguna, nama_lengkap, email FROM pengguna ORDER BY id_pengguna ASC");
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            $list[(int) $r['id_pengguna']] = $r['nama_lengkap'] . ' (' . $r['email'] . ')';
        }
        mysqli_free_result($res);
    }
    return $list;
}

function tipe_bind_kolom(string $mysql_type): string
{
    $t = strtolower($mysql_type);
    if (preg_match('/^(tinyint|smallint|mediumint|int|bigint)/', $t)) {
        return 'i';
    }
    if (preg_match('/^(decimal|numeric|float|double)/', $t)) {
        return 'd';
    }
    return 's';
}

/**
 * Mengurai nilai kolom gambar_bantuan (mendukung JSON array nama file maupun string tunggal).
 *
 * @return array<int, string>
 */
function parse_daftar_gambar_bantuan_admin(?string $raw_val): array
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
 * @return array<int, array{nama: string, url: string}>
 */
function daftar_url_gambar_bantuan_admin(?string $raw_val): array
{
    $hasil = [];
    foreach (parse_daftar_gambar_bantuan_admin($raw_val) as $bersih) {
        if (is_file(__DIR__ . '/../unggah/bantuan/' . $bersih)) {
            $hasil[] = [
                'nama' => $bersih,
                'url'  => '../unggah/bantuan/' . rawurlencode($bersih),
            ];
        }
    }
    return $hasil;
}

function hapus_file_gambar_bantuan_admin(?string $nama_file): void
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

$ada_tabel_aktif = isset($tabel_tersedia[$tabel_aktif]);
$struktur_aktif  = $ada_tabel_aktif ? ambil_struktur_tabel($koneksi, $tabel_aktif) : ['primary_key' => null, 'columns' => []];
$pk_aktif        = $struktur_aktif['primary_key'];
$kolom_aktif     = $struktur_aktif['columns'];
$opsi_pengguna   = ambil_opsi_pengguna($koneksi);

$pesan_alert = '';
$tipe_alert  = 'info';

// 5. Pemrosesan aksi CRUD dan tanggapan pesan bantuan
if (!$is_mobile_ua && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $aksi       = trim((string) ($_POST['aksi'] ?? ''));
    $token_post = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrf_token, $token_post)) {
        $pesan_alert = 'Token keamanan tidak valid. Silakan muat ulang halaman terlebih dahulu.';
        $tipe_alert  = 'error';
    } elseif ($aksi === 'balas_pesan_bantuan') {
        if (!isset($tabel_tersedia['pesan_bantuan'])) {
            $pesan_alert = 'Tabel pesan_bantuan belum tersedia pada basis data.';
            $tipe_alert  = 'error';
        } else {
            $id_pesan_target = (int) ($_POST['id_pesan'] ?? 0);
            $balasan_teks    = mb_substr(trim((string) ($_POST['balasan_admin'] ?? '')), 0, 2000, 'UTF-8');
            $status_baru     = trim((string) ($_POST['status_pesan'] ?? 'dibalas'));

            $status_valid = ['terkirim', 'dibaca', 'dibalas'];
            if (!in_array($status_baru, $status_valid, true)) {
                $status_baru = $balasan_teks !== '' ? 'dibalas' : 'dibaca';
            }

            if ($id_pesan_target <= 0) {
                $pesan_alert = 'Identifier pesan bantuan tidak valid.';
                $tipe_alert  = 'error';
            } elseif ($status_baru === 'dibalas' && $balasan_teks === '') {
                $pesan_alert = 'Teks tanggapan administrator wajib diisi sebelum menetapkan status menjadi dibalas.';
                $tipe_alert  = 'warning';
            } else {
                $balasan_param   = $balasan_teks !== '' ? $balasan_teks : null;
                $diperbarui_pada = date('Y-m-d H:i:s');

                $stmt_balas = mysqli_prepare(
                    $koneksi,
                    "UPDATE pesan_bantuan
                     SET balasan_admin = ?, status_pesan = ?, diperbarui_pada = ?
                     WHERE id_pesan = ?
                     LIMIT 1"
                );
                if ($stmt_balas) {
                    mysqli_stmt_bind_param($stmt_balas, 'sssi', $balasan_param, $status_baru, $diperbarui_pada, $id_pesan_target);
                    if (mysqli_stmt_execute($stmt_balas)) {
                        $pesan_alert = "Tanggapan untuk tiket bantuan #{$id_pesan_target} berhasil disimpan dengan status '{$status_baru}'.";
                        $tipe_alert  = 'success';
                    } else {
                        $pesan_alert = 'Gagal menyimpan tanggapan: ' . mysqli_stmt_error($stmt_balas);
                        $tipe_alert  = 'error';
                    }
                    mysqli_stmt_close($stmt_balas);
                } else {
                    $pesan_alert = 'Gagal menyiapkan pernyataan pembaruan tanggapan.';
                    $tipe_alert  = 'error';
                }
            }
        }
    } elseif (!$ada_tabel_aktif) {
        $pesan_alert = "Tabel {$tabel_aktif} belum tersedia pada basis data.";
        $tipe_alert  = 'error';
    } elseif ($aksi === 'tambah_data') {
        $fields_sql   = [];
        $placeholders = [];
        $types_bind   = '';
        $values_bind  = [];

        foreach ($kolom_aktif as $kol) {
            $nama_kol = $kol['field'];
            if ($kol['auto_increment']) {
                continue;
            }
            if (!array_key_exists($nama_kol, $_POST)) {
                continue;
            }

            $val_raw = $_POST[$nama_kol];
            $val_str = is_string($val_raw) ? trim($val_raw) : '';

            if ($val_str === '' && in_array($nama_kol, ['dibuat_pada', 'diperbarui_pada', 'tanggal_diperbarui'], true)) {
                continue;
            }

            if ($nama_kol === 'kata_sandi') {
                if ($val_str === '') {
                    continue;
                }
                if (!preg_match('/^\$2[ayb]\$/', $val_str)) {
                    $val_str = password_hash($val_str, PASSWORD_DEFAULT);
                }
            }

            if ($val_str === '' && $kol['nullable']) {
                $fields_sql[]   = "`{$nama_kol}`";
                $placeholders[] = "NULL";
            } else {
                $fields_sql[]   = "`{$nama_kol}`";
                $placeholders[] = "?";
                $t_bind         = tipe_bind_kolom($kol['type']);
                $types_bind    .= $t_bind;
                if ($t_bind === 'i') {
                    $values_bind[] = (int) $val_str;
                } elseif ($t_bind === 'd') {
                    $values_bind[] = (float) $val_str;
                } else {
                    $values_bind[] = $val_str;
                }
            }
        }

        if (!empty($fields_sql)) {
            $sql = "INSERT INTO `{$tabel_aktif}` (" . implode(', ', $fields_sql) . ") VALUES (" . implode(', ', $placeholders) . ")";
            $stmt = mysqli_prepare($koneksi, $sql);
            if ($stmt) {
                if ($types_bind !== '') {
                    mysqli_stmt_bind_param($stmt, $types_bind, ...$values_bind);
                }
                if (mysqli_stmt_execute($stmt)) {
                    $pesan_alert = "Rekaman baru berhasil ditambahkan ke tabel {$daftar_tabel_meta[$tabel_aktif]['label']}.";
                    $tipe_alert  = 'success';
                } else {
                    $pesan_alert = 'Gagal menambahkan rekaman: ' . mysqli_stmt_error($stmt);
                    $tipe_alert  = 'error';
                }
                mysqli_stmt_close($stmt);
            } else {
                $pesan_alert = 'Gagal menyiapkan kueri penambahan data: ' . mysqli_error($koneksi);
                $tipe_alert  = 'error';
            }
        }
    } elseif ($aksi === 'ubah_data' && $pk_aktif !== null) {
        $pk_nilai = trim((string) ($_POST['pk_nilai'] ?? ''));
        if ($pk_nilai === '') {
            $pesan_alert = 'Nilai kunci utama tidak ditemukan.';
            $tipe_alert  = 'error';
        } else {
            $set_clauses = [];
            $types_bind  = '';
            $values_bind = [];
            $pk_type     = 's';

            foreach ($kolom_aktif as $kol) {
                $nama_kol = $kol['field'];
                if ($nama_kol === $pk_aktif) {
                    $pk_type = tipe_bind_kolom($kol['type']);
                    continue;
                }
                if ($kol['auto_increment']) {
                    continue;
                }
                if (!array_key_exists($nama_kol, $_POST)) {
                    continue;
                }

                $val_raw = $_POST[$nama_kol];
                $val_str = is_string($val_raw) ? trim($val_raw) : '';

                if ($nama_kol === 'kata_sandi' && $val_str === '') {
                    continue;
                }
                if ($nama_kol === 'kata_sandi' && !preg_match('/^\$2[ayb]\$/', $val_str)) {
                    $val_str = password_hash($val_str, PASSWORD_DEFAULT);
                }

                if ($val_str === '' && $kol['nullable']) {
                    $set_clauses[] = "`{$nama_kol}` = NULL";
                } else {
                    $set_clauses[] = "`{$nama_kol}` = ?";
                    $t_bind        = tipe_bind_kolom($kol['type']);
                    $types_bind   .= $t_bind;
                    if ($t_bind === 'i') {
                        $values_bind[] = (int) $val_str;
                    } elseif ($t_bind === 'd') {
                        $values_bind[] = (float) $val_str;
                    } else {
                        $values_bind[] = $val_str;
                    }
                }
            }

            if (!empty($set_clauses)) {
                $types_bind   .= $pk_type;
                $values_bind[] = ($pk_type === 'i') ? (int) $pk_nilai : $pk_nilai;

                $sql = "UPDATE `{$tabel_aktif}` SET " . implode(', ', $set_clauses) . " WHERE `{$pk_aktif}` = ? LIMIT 1";
                $stmt = mysqli_prepare($koneksi, $sql);
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, $types_bind, ...$values_bind);
                    if (mysqli_stmt_execute($stmt)) {
                        $pesan_alert = "Rekaman #{$pk_nilai} pada tabel {$daftar_tabel_meta[$tabel_aktif]['label']} berhasil diperbarui.";
                        $tipe_alert  = 'success';
                    } else {
                        $pesan_alert = 'Gagal memperbarui rekaman: ' . mysqli_stmt_error($stmt);
                        $tipe_alert  = 'error';
                    }
                    mysqli_stmt_close($stmt);
                } else {
                    $pesan_alert = 'Gagal menyiapkan kueri pembaruan data: ' . mysqli_error($koneksi);
                    $tipe_alert  = 'error';
                }
            }
        }
    } elseif ($aksi === 'hapus_data' && $pk_aktif !== null) {
        $pk_nilai = trim((string) ($_POST['pk_nilai'] ?? ''));
        if ($pk_nilai === '') {
            $pesan_alert = 'Nilai kunci utama untuk penghapusan tidak ditemukan.';
            $tipe_alert  = 'error';
        } else {
            $pk_type = 's';
            foreach ($kolom_aktif as $kol) {
                if ($kol['field'] === $pk_aktif) {
                    $pk_type = tipe_bind_kolom($kol['type']);
                    break;
                }
            }
            $val_hapus = ($pk_type === 'i') ? (int) $pk_nilai : $pk_nilai;

            $daftar_file_terhapus = [];
            if ($tabel_aktif === 'pesan_bantuan') {
                $ada_kol_gb = false;
                foreach ($kolom_aktif as $kol) {
                    if ($kol['field'] === 'gambar_bantuan') {
                        $ada_kol_gb = true;
                        break;
                    }
                }
                if ($ada_kol_gb) {
                    $stmt_gb = mysqli_prepare($koneksi, "SELECT gambar_bantuan FROM `pesan_bantuan` WHERE `{$pk_aktif}` = ? LIMIT 1");
                    if ($stmt_gb) {
                        mysqli_stmt_bind_param($stmt_gb, $pk_type, $val_hapus);
                        mysqli_stmt_execute($stmt_gb);
                        $res_gb = mysqli_stmt_get_result($stmt_gb);
                        $row_gb = mysqli_fetch_assoc($res_gb);
                        mysqli_stmt_close($stmt_gb);
                        if ($row_gb) {
                            $daftar_file_terhapus = parse_daftar_gambar_bantuan_admin($row_gb['gambar_bantuan'] ?? null);
                        }
                    }
                }
            }

            $sql_del = "DELETE FROM `{$tabel_aktif}` WHERE `{$pk_aktif}` = ? LIMIT 1";
            $stmt_del = mysqli_prepare($koneksi, $sql_del);
            if ($stmt_del) {
                mysqli_stmt_bind_param($stmt_del, $pk_type, $val_hapus);
                if (mysqli_stmt_execute($stmt_del)) {
                    if (mysqli_stmt_affected_rows($stmt_del) > 0) {
                        foreach ($daftar_file_terhapus as $ft) {
                            hapus_file_gambar_bantuan_admin($ft);
                        }
                        $pesan_alert = "Rekaman #{$pk_nilai} pada tabel {$daftar_tabel_meta[$tabel_aktif]['label']} berhasil dihapus.";
                        $tipe_alert  = 'success';
                    } else {
                        $pesan_alert = "Rekaman #{$pk_nilai} tidak ditemukan atau telah dihapus sebelumnya.";
                        $tipe_alert  = 'info';
                    }
                } else {
                    $pesan_alert = 'Gagal menghapus rekaman: ' . mysqli_stmt_error($stmt_del);
                    $tipe_alert  = 'error';
                }
                mysqli_stmt_close($stmt_del);
            } else {
                $pesan_alert = 'Gagal menyiapkan kueri penghapusan data: ' . mysqli_error($koneksi);
                $tipe_alert  = 'error';
            }
        }
    }
}

// 6. Perhitungan ringkasan jumlah rekaman seluruh tabel
$statistik_tabel = [];
$total_seluruh_baris = 0;
foreach ($daftar_tabel_meta as $nama_tbl => $meta_tbl) {
    $jml = 0;
    if (isset($tabel_tersedia[$nama_tbl])) {
        $res_cnt = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM `{$nama_tbl}`");
        if ($res_cnt) {
            $row_cnt = mysqli_fetch_assoc($res_cnt);
            $jml     = (int) ($row_cnt['total'] ?? 0);
            mysqli_free_result($res_cnt);
        }
    }
    $statistik_tabel[$nama_tbl] = $jml;
    $total_seluruh_baris += $jml;
}

// 7. Pembacaan data, pencarian, dan paginasi tabel aktif
$kata_kunci  = trim((string) ($_GET['cari'] ?? ''));
$halaman_ke  = max(1, (int) ($_GET['hal'] ?? 1));
$per_halaman = 15;
$offset      = ($halaman_ke - 1) * $per_halaman;

$where_sql         = '';
$search_types      = '';
$search_vals       = [];
$baris_data        = [];
$total_data_filter = 0;
$total_halaman     = 1;

if ($ada_tabel_aktif) {
    if ($kata_kunci !== '' && !empty($kolom_aktif)) {
        $likes = [];
        $pola  = '%' . $kata_kunci . '%';
        foreach ($kolom_aktif as $kol) {
            $likes[]       = "CAST(`{$kol['field']}` AS CHAR) LIKE ?";
            $search_types .= 's';
            $search_vals[] = $pola;
        }
        $where_sql = 'WHERE ' . implode(' OR ', $likes);
    }

    $stmt_total = mysqli_prepare($koneksi, "SELECT COUNT(*) AS jml FROM `{$tabel_aktif}` {$where_sql}");
    if ($stmt_total) {
        if ($search_types !== '') {
            mysqli_stmt_bind_param($stmt_total, $search_types, ...$search_vals);
        }
        mysqli_stmt_execute($stmt_total);
        $res_tot = mysqli_stmt_get_result($stmt_total);
        $row_tot = mysqli_fetch_assoc($res_tot);
        $total_data_filter = (int) ($row_tot['jml'] ?? 0);
        mysqli_stmt_close($stmt_total);
    }

    $total_halaman = max(1, (int) ceil($total_data_filter / $per_halaman));
    if ($halaman_ke > $total_halaman) {
        $halaman_ke = $total_halaman;
        $offset     = ($halaman_ke - 1) * $per_halaman;
    }

    $order_clause = $pk_aktif ? "ORDER BY `{$pk_aktif}` DESC" : '';
    $sql_data     = "SELECT * FROM `{$tabel_aktif}` {$where_sql} {$order_clause} LIMIT {$per_halaman} OFFSET {$offset}";

    $stmt_data = mysqli_prepare($koneksi, $sql_data);
    if ($stmt_data) {
        if ($search_types !== '') {
            mysqli_stmt_bind_param($stmt_data, $search_types, ...$search_vals);
        }
        mysqli_stmt_execute($stmt_data);
        $res_data = mysqli_stmt_get_result($stmt_data);
        while ($r = mysqli_fetch_assoc($res_data)) {
            $baris_data[] = $r;
        }
        mysqli_stmt_close($stmt_data);
    }
}

// Pengambilan data pesan bantuan khusus saat halaman Pesan Bantuan aktif
$daftar_pesan_bantuan = [];
if ($halaman_pesan_bantuan && isset($tabel_tersedia['pesan_bantuan'])) {
    $ada_kolom_gambar_bantuan = false;
    $res_col_pb = mysqli_query($koneksi, "SHOW COLUMNS FROM `pesan_bantuan` LIKE 'gambar_bantuan'");
    if ($res_col_pb) {
        $ada_kolom_gambar_bantuan = (mysqli_num_rows($res_col_pb) > 0);
        mysqli_free_result($res_col_pb);
    }

    $kol_gambar_sql = $ada_kolom_gambar_bantuan ? 'pb.gambar_bantuan,' : 'NULL AS gambar_bantuan,';
    $sql_pb = "SELECT
                    pb.id_pesan,
                    pb.id_pengguna,
                    pb.subjek,
                    pb.kategori,
                    pb.pesan,
                    {$kol_gambar_sql}
                    pb.status_pesan,
                    pb.balasan_admin,
                    pb.dibuat_pada,
                    pb.diperbarui_pada,
                    u.nama_lengkap,
                    u.email
               FROM pesan_bantuan pb
               LEFT JOIN pengguna u ON u.id_pengguna = pb.id_pengguna
               ORDER BY FIELD(pb.status_pesan, 'terkirim', 'dibaca', 'dibalas'), pb.dibuat_pada DESC, pb.id_pesan DESC
               LIMIT 30";
    $res_pb = mysqli_query($koneksi, $sql_pb);
    if ($res_pb) {
        while ($row_pb = mysqli_fetch_assoc($res_pb)) {
            $row_pb['daftar_gambar'] = daftar_url_gambar_bantuan_admin($row_pb['gambar_bantuan'] ?? null);
            $daftar_pesan_bantuan[] = $row_pb;
        }
        mysqli_free_result($res_pb);
    }
}

$nama_admin_tampil = trim((string) ($data_admin['nama_lengkap'] ?: $data_admin['nama_panggilan'] ?: 'Administrator Studitman'));
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dasbor Admin - Studitman</title>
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
        }

        h1,
        h2,
        h3,
        .font-display {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        @media (max-width: 1023px) {
            #kontenDesktopAdmin {
                display: none !important;
            }

            #blokirNonDesktop {
                display: flex !important;
            }
        }
    </style>
</head>

<body class="bg-slate-100 text-slate-900 min-h-screen overflow-x-hidden">

    <!-- Pembatasan Akses Perangkat Non-Desktop -->
    <div id="blokirNonDesktop" class="<?= $is_mobile_ua ? 'flex' : 'hidden'; ?> fixed inset-0 z-50 bg-slate-900 text-white p-6 flex-col items-center justify-center text-center">
        <div class="max-w-md bg-slate-800/90 border border-slate-700 rounded-3xl p-8 shadow-2xl space-y-5">
            <div class="w-16 h-16 rounded-2xl bg-amber-500/15 border border-amber-400/30 text-amber-400 flex items-center justify-center mx-auto text-2xl">
                <i class="fa-solid fa-desktop"></i>
            </div>
            <h1 class="font-display text-2xl font-extrabold tracking-tight">
                Akses Khusus Perangkat Desktop
            </h1>
            <p class="text-sm text-slate-300 leading-relaxed">
                Halaman <strong>Dasbor Admin Studitman</strong> hanya diperuntukkan bagi perangkat komputer atau laptop (lebar layar minimal 1024 piksel) guna menjaga ketelitian pengelolaan basis data.
            </p>
            <div class="pt-2 flex items-center justify-center gap-3">
                <a href="dasbor.php" class="px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-semibold transition">
                    Ke Dasbor Pengguna
                </a>
                <a href="../autentikasi/keluar.php" class="px-4 py-2.5 rounded-xl bg-slate-700 hover:bg-slate-600 text-slate-200 text-xs font-semibold transition">
                    Keluar
                </a>
            </div>
        </div>
    </div>

    <?php if (!$is_mobile_ua): ?>
        <div id="kontenDesktopAdmin" class="min-h-screen">

            <!-- Bilah Navigasi Kiri Tetap (Fixed) -->
            <aside class="fixed inset-y-0 left-0 z-30 w-72 h-dvh bg-slate-900 text-slate-200 flex flex-col justify-between overflow-y-auto shrink-0 border-r border-slate-800">
                <div>
                    <div class="p-6 border-b border-slate-800 flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-white p-1.5 flex items-center justify-center shrink-0">
                            <img
                                src="../aset/logo_studitman.png"
                                alt="Logo Studitman"
                                class="w-full h-full object-contain"
                                onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden');">
                            <i class="fa-solid fa-shield-halved text-brand-700 text-lg hidden"></i>
                        </div>
                        <div class="min-w-0">
                            <p class="font-display font-extrabold text-white text-base tracking-tight truncate">
                                Studitman Admin
                            </p>
                            <p class="text-[11px] text-emerald-400 font-medium flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                <span>Basis Data Aktif</span>
                            </p>
                        </div>
                    </div>

                    <div class="p-4">
                        <nav class="space-y-1">
                            <?php foreach ($daftar_tabel_meta as $kode_tbl => $info_tbl): ?>
                                <?php
                                $aktif = ($kode_tbl === $tabel_aktif);
                                $jml_baris_tbl = $statistik_tabel[$kode_tbl] ?? 0;
                                ?>
                                <a
                                    href="dasbor_admin.php?tabel=<?= urlencode($kode_tbl); ?>"
                                    class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl text-sm font-medium transition <?= $aktif ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'; ?>">
                                    <span class="flex items-center gap-2.5 min-w-0">
                                        <i class="fa-solid <?= $info_tbl['ikon']; ?> w-4 text-center text-xs <?= $aktif ? 'text-white' : 'text-slate-400'; ?>"></i>
                                        <span class="truncate"><?= htmlspecialchars($info_tbl['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </span>
                                    <span class="text-[11px] px-2 py-0.5 rounded-full font-semibold <?= $aktif ? 'bg-white/20 text-white' : 'bg-slate-800 text-slate-400'; ?>">
                                        <?= $jml_baris_tbl; ?>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        </nav>
                    </div>
                </div>

                <div class="p-4 border-t border-slate-800 space-y-3">
                    <div class="px-3 py-2.5 rounded-xl bg-slate-800/70 border border-slate-700/70">
                        <p class="text-xs font-bold text-white truncate">
                            <?= htmlspecialchars($nama_admin_tampil, ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                        <p class="text-[11px] text-slate-400 truncate">
                            <?= htmlspecialchars((string) $data_admin['email'], ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                        <span class="inline-block mt-1.5 text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-brand-600/30 text-blue-300 border border-brand-500/30">
                            Peran: Administrator
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <a href="profil.php" class="px-3 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-medium text-center transition">
                            Profil
                        </a>
                        <a href="../autentikasi/keluar.php" class="px-3 py-2 rounded-xl bg-rose-600/20 hover:bg-rose-600/30 text-rose-300 border border-rose-500/30 font-medium text-center transition">
                            Keluar
                        </a>
                    </div>
                </div>
            </aside>

            <!-- Area Konten Utama -->
            <main class="flex-1 min-w-0 pl-72 flex flex-col">

                <header class="bg-white border-b border-slate-200 px-8 py-5 flex items-center justify-between gap-4">
                    <div>
                        <h1 class="font-display text-2xl font-extrabold text-slate-900 tracking-tight">
                            Pengelolaan <?= htmlspecialchars($daftar_tabel_meta[$tabel_aktif]['label'], ENT_QUOTES, 'UTF-8'); ?>
                        </h1>
                        <p class="text-xs text-slate-500 mt-0.5">
                            <?= htmlspecialchars($daftar_tabel_meta[$tabel_aktif]['desc'], ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                    </div>

                    <div class="flex items-center gap-3">
                        <div class="px-4 py-2 rounded-xl bg-slate-50 border border-slate-200 text-right">
                            <p class="text-[11px] text-slate-400 font-medium">Total Rekaman</p>
                            <p class="font-display text-base font-extrabold text-slate-800"><?= number_format($total_seluruh_baris, 0, ',', '.'); ?> baris</p>
                        </div>

                        <?php if ($ada_tabel_aktif): ?>
                            <button
                                type="button"
                                id="btnBukaModalTambah"
                                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold shadow-sm shadow-brand-600/20 transition cursor-pointer">
                                <i class="fa-solid fa-plus text-xs"></i>
                                <span>Tambah Data</span>
                            </button>
                        <?php endif; ?>
                    </div>
                </header>

                <div class="p-8 space-y-6">

                    <?php if ($pesan_alert !== ''): ?>
                        <?php
                        $alert_cls = match ($tipe_alert) {
                            'success' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                            'warning' => 'bg-amber-50 text-amber-800 border-amber-200',
                            'error'   => 'bg-rose-50 text-rose-800 border-rose-200',
                            default   => 'bg-blue-50 text-blue-800 border-blue-200',
                        };
                        ?>
                        <div class="px-4 py-3.5 rounded-2xl border text-sm flex items-center justify-between gap-3 <?= $alert_cls; ?>" role="alert">
                            <div class="flex items-center gap-2.5">
                                <i class="fa-solid fa-circle-info shrink-0"></i>
                                <span><?= htmlspecialchars($pesan_alert, ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!$ada_tabel_aktif): ?>
                        <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-2xl p-5 text-sm">
                            Tabel <strong><?= htmlspecialchars($tabel_aktif, ENT_QUOTES, 'UTF-8'); ?></strong> belum tersedia pada basis data. Silakan jalankan skrip migrasi struktur tabel terlebih dahulu.
                        </div>
                    <?php else: ?>
                        <!-- Bar Pencarian dan Informasi Jumlah Data -->
                        <div class="bg-white rounded-2xl border border-slate-200/90 p-4 flex items-center justify-between gap-4 shadow-sm">
                            <form method="GET" action="dasbor_admin.php" class="flex items-center gap-2.5 flex-1 max-w-xl">
                                <input type="hidden" name="tabel" value="<?= htmlspecialchars($tabel_aktif, ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="relative flex-1">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 text-xs">
                                        <i class="fa-solid fa-magnifying-glass"></i>
                                    </span>
                                    <input
                                        type="text"
                                        name="cari"
                                        value="<?= htmlspecialchars($kata_kunci, ENT_QUOTES, 'UTF-8'); ?>"
                                        placeholder="Pencarian pada seluruh kolom tabel <?= htmlspecialchars($tabel_aktif, ENT_QUOTES, 'UTF-8'); ?>..."
                                        class="w-full pl-9 pr-4 py-2 rounded-xl border border-slate-200 text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10">
                                </div>
                                <button
                                    type="submit"
                                    class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition cursor-pointer">
                                    Cari
                                </button>
                                <?php if ($kata_kunci !== ''): ?>
                                    <a
                                        href="dasbor_admin.php?tabel=<?= urlencode($tabel_aktif); ?>"
                                        class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition">
                                        Atur Ulang
                                    </a>
                                <?php endif; ?>
                            </form>

                            <div class="text-xs text-slate-500">
                                Menampilkan <strong class="text-slate-800"><?= count($baris_data); ?></strong> dari <strong class="text-slate-800"><?= $total_data_filter; ?></strong> rekaman
                            </div>
                        </div>

                        <!-- Tabel Data Utama -->
                        <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                            <th class="px-4 py-3.5 sticky left-0 bg-slate-50 z-10 border-r border-slate-200/70 w-36">
                                                Tindakan
                                            </th>
                                            <?php foreach ($kolom_aktif as $kol): ?>
                                                <th class="px-4 py-3.5 whitespace-nowrap">
                                                    <?= htmlspecialchars($kol['field'], ENT_QUOTES, 'UTF-8'); ?>
                                                    <?php if ($kol['field'] === $pk_aktif): ?>
                                                        <span class="ml-1 text-[9px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">PK</span>
                                                    <?php endif; ?>
                                                </th>
                                            <?php endforeach; ?>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 text-xs text-slate-700">
                                        <?php if (empty($baris_data)): ?>
                                            <tr>
                                                <td colspan="<?= count($kolom_aktif) + 1; ?>" class="px-6 py-12 text-center text-slate-400">
                                                    <i class="fa-regular fa-folder-open text-2xl mb-2 block"></i>
                                                    Belum terdapat rekaman pada tabel <strong><?= htmlspecialchars($tabel_aktif, ENT_QUOTES, 'UTF-8'); ?></strong>.
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($baris_data as $row): ?>
                                                <?php
                                                $pk_val = $pk_aktif !== null ? (string) ($row[$pk_aktif] ?? '') : '';
                                                $row_untuk_edit = $row;
                                                if (isset($row_untuk_edit['kata_sandi'])) {
                                                    $row_untuk_edit['kata_sandi'] = '';
                                                }
                                                $json_baris = htmlspecialchars(json_encode($row_untuk_edit, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                                ?>
                                                <tr class="hover:bg-blue-50/40 transition">
                                                    <td class="px-4 py-3 sticky left-0 bg-white border-r border-slate-100 whitespace-nowrap">
                                                        <div class="inline-flex items-center gap-1.5">
                                                            <button
                                                                type="button"
                                                                data-edit-row="<?= $json_baris; ?>"
                                                                data-pk-val="<?= htmlspecialchars($pk_val, ENT_QUOTES, 'UTF-8'); ?>"
                                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200/80 font-semibold text-[11px] transition cursor-pointer">
                                                                <i class="fa-solid fa-pen-to-square"></i>
                                                                <span>Edit</span>
                                                            </button>
                                                            <button
                                                                type="button"
                                                                data-hapus-pk="<?= htmlspecialchars($pk_val, ENT_QUOTES, 'UTF-8'); ?>"
                                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200/80 font-semibold text-[11px] transition cursor-pointer">
                                                                <i class="fa-solid fa-trash-can"></i>
                                                                <span>Hapus</span>
                                                            </button>
                                                        </div>
                                                    </td>
                                                    <?php foreach ($kolom_aktif as $kol): ?>
                                                        <?php
                                                        $f   = $kol['field'];
                                                        $val = $row[$f] ?? null;
                                                        ?>
                                                        <td class="px-4 py-3 max-w-xs truncate" title="<?= htmlspecialchars((string) ($val ?? 'NULL'), ENT_QUOTES, 'UTF-8'); ?>">
                                                            <?php if ($val === null): ?>
                                                                <span class="italic text-slate-400">NULL</span>
                                                            <?php elseif ($f === 'kata_sandi' || $f === 'token_hash' || $f === 'token_ingat_saya'): ?>
                                                                <span class="font-mono text-[11px] text-slate-400">•••••••• (terenkripsi)</span>
                                                            <?php elseif ($f === 'peran'): ?>
                                                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold <?= $val === 'admin' ? 'bg-brand-100 text-brand-800' : 'bg-slate-100 text-slate-700'; ?>">
                                                                    <?= htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8'); ?>
                                                                </span>
                                                            <?php elseif ($f === 'status_verifikasi'): ?>
                                                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold <?= $val === 'terverifikasi' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'; ?>">
                                                                    <?= htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8'); ?>
                                                                </span>
                                                            <?php elseif ($f === 'id_pengguna' && isset($opsi_pengguna[(int) $val])): ?>
                                                                <span class="font-medium text-slate-800">
                                                                    #<?= (int) $val; ?> — <?= htmlspecialchars($opsi_pengguna[(int) $val], ENT_QUOTES, 'UTF-8'); ?>
                                                                </span>
                                                            <?php else: ?>
                                                                <?= htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8'); ?>
                                                            <?php endif; ?>
                                                        </td>
                                                    <?php endforeach; ?>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>

                            <?php if ($total_halaman > 1): ?>
                                <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs">
                                    <span class="text-slate-500">
                                        Halaman <strong><?= $halaman_ke; ?></strong> dari <strong><?= $total_halaman; ?></strong>
                                    </span>
                                    <div class="flex items-center gap-1.5">
                                        <?php if ($halaman_ke > 1): ?>
                                            <a
                                                href="?tabel=<?= urlencode($tabel_aktif); ?>&cari=<?= urlencode($kata_kunci); ?>&hal=<?= $halaman_ke - 1; ?>"
                                                class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-medium">
                                                Sebelumnya
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($halaman_ke < $total_halaman): ?>
                                            <a
                                                href="?tabel=<?= urlencode($tabel_aktif); ?>&cari=<?= urlencode($kata_kunci); ?>&hal=<?= $halaman_ke + 1; ?>"
                                                class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-medium">
                                                Berikutnya
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Modul Khusus: Hanya Ditampilkan pada Halaman Pesan Bantuan -->
                    <?php if ($halaman_pesan_bantuan && isset($tabel_tersedia['pesan_bantuan'])): ?>
                        <section id="panelPesanBantuanAdmin" class="bg-white rounded-2xl border border-slate-200/90 p-6 shadow-sm space-y-5">
                            <div class="flex items-center justify-between gap-4 border-b border-slate-100 pb-4">
                                <div>
                                    <h2 class="font-display text-lg font-extrabold text-slate-900">
                                        Pesan Bantuan Pengguna &amp; Respon Admin
                                    </h2>
                                    <p class="text-xs text-slate-500 mt-0.5">
                                        Penelaahan pesan bantuan pengguna, pemeriksaan lampiran gambar, serta penyampaian tanggapan resmi secara langsung.
                                    </p>
                                </div>
                                <span class="px-3 py-1 rounded-full bg-brand-50 text-brand-700 text-xs font-bold border border-brand-100">
                                    <?= count($daftar_pesan_bantuan); ?> Tiket Terbaru
                                </span>
                            </div>

                            <?php if (empty($daftar_pesan_bantuan)): ?>
                                <div class="p-8 rounded-xl bg-slate-50 border border-slate-100 text-center text-xs text-slate-400">
                                    Belum terdapat pesan bantuan yang dikirimkan oleh pengguna.
                                </div>
                            <?php else: ?>
                                <div class="space-y-4">
                                    <?php foreach ($daftar_pesan_bantuan as $pb): ?>
                                        <?php
                                        $id_pb = (int) $pb['id_pesan'];
                                        $st_pb = (string) ($pb['status_pesan'] ?? 'terkirim');
                                        $badge_pb = match ($st_pb) {
                                            'dibalas' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                            'dibaca'  => 'bg-blue-50 text-blue-700 border-blue-200',
                                            default   => 'bg-amber-50 text-amber-700 border-amber-200',
                                        };
                                        $nama_pengirim  = trim((string) ($pb['nama_lengkap'] ?? ''));
                                        $email_pengirim = trim((string) ($pb['email'] ?? ''));
                                        $label_pengirim = $nama_pengirim !== ''
                                            ? $nama_pengirim . ($email_pengirim !== '' ? " ({$email_pengirim})" : '')
                                            : 'Pengguna #' . (int) ($pb['id_pengguna'] ?? 0);
                                        $daftar_img_pb  = $pb['daftar_gambar'] ?? [];
                                        ?>
                                        <div class="p-5 rounded-2xl border border-slate-200/80 bg-slate-50/40 space-y-4">
                                            <div class="flex flex-wrap items-start justify-between gap-3">
                                                <div class="space-y-1">
                                                    <div class="flex items-center gap-2 flex-wrap">
                                                        <span class="text-xs font-bold text-slate-400">#<?= $id_pb; ?></span>
                                                        <h3 class="text-sm font-bold text-slate-900">
                                                            <?= htmlspecialchars((string) $pb['subjek'], ENT_QUOTES, 'UTF-8'); ?>
                                                        </h3>
                                                        <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[11px] font-medium text-slate-600">
                                                            <?= htmlspecialchars((string) $pb['kategori'], ENT_QUOTES, 'UTF-8'); ?>
                                                        </span>
                                                        <span class="px-2.5 py-0.5 rounded-full border text-[11px] font-semibold capitalize <?= $badge_pb; ?>">
                                                            <?= htmlspecialchars($st_pb, ENT_QUOTES, 'UTF-8'); ?>
                                                        </span>
                                                    </div>
                                                    <p class="text-xs text-slate-500">
                                                        Pengirim: <strong class="text-slate-700"><?= htmlspecialchars($label_pengirim, ENT_QUOTES, 'UTF-8'); ?></strong>
                                                        &middot; Waktu Masuk: <?= htmlspecialchars((string) ($pb['dibuat_pada'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>
                                                    </p>
                                                </div>
                                            </div>

                                            <p class="text-xs sm:text-sm text-slate-700 whitespace-pre-line bg-white p-3.5 rounded-xl border border-slate-100">
                                                <?= htmlspecialchars((string) $pb['pesan'], ENT_QUOTES, 'UTF-8'); ?>
                                            </p>

                                            <?php if (!empty($daftar_img_pb)): ?>
                                                <div>
                                                    <p class="text-[11px] font-semibold text-slate-500 mb-1.5">
                                                        Lampiran Gambar (<?= count($daftar_img_pb); ?>):
                                                    </p>
                                                    <div class="flex flex-wrap gap-2.5">
                                                        <?php foreach ($daftar_img_pb as $img_pb): ?>
                                                            <a href="<?= htmlspecialchars((string) $img_pb['url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="inline-block">
                                                                <img
                                                                    src="<?= htmlspecialchars((string) $img_pb['url'], ENT_QUOTES, 'UTF-8'); ?>"
                                                                    alt="Lampiran pesan #<?= $id_pb; ?>"
                                                                    class="h-36 w-36 rounded-xl border border-slate-200 bg-white object-cover hover:opacity-95 transition">
                                                            </a>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                            <?php endif; ?>

                                            <form method="POST" action="dasbor_admin.php?tabel=pesan_bantuan" class="pt-3 border-t border-slate-200/70 space-y-3">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="tabel" value="pesan_bantuan">
                                                <input type="hidden" name="aksi" value="balas_pesan_bantuan">
                                                <input type="hidden" name="id_pesan" value="<?= $id_pb; ?>">

                                                <!-- Rekomendasi Balasan Cepat (Sekali Klik Masuk ke Kolom Balasan) -->
                                                <div class="space-y-1.5">
                                                    <span class="block text-[11px] font-semibold text-slate-600">
                                                        Rekomendasi Balasan Cepat (Klik untuk Memasukkan Teks):
                                                    </span>
                                                    <div class="flex flex-wrap gap-1.5">
                                                        <?php foreach ($rekomendasi_balasan_cepat as $idx_rek => $rek): ?>
                                                            <button
                                                                type="button"
                                                                data-target-balasan="balasan_<?= $id_pb; ?>"
                                                                data-target-status="status_<?= $id_pb; ?>"
                                                                data-teks-balasan="<?= htmlspecialchars($rek['teks'], ENT_QUOTES, 'UTF-8'); ?>"
                                                                class="btn-rekomendasi-balasan px-2.5 py-1 rounded-lg bg-white hover:bg-brand-50 text-slate-700 hover:text-brand-700 border border-slate-200 hover:border-brand-200 text-[11px] font-semibold transition cursor-pointer">
                                                                <i class="fa-solid fa-wand-magic-sparkles mr-1 text-brand-600"></i>
                                                                <?= htmlspecialchars($rek['judul'], ENT_QUOTES, 'UTF-8'); ?>
                                                            </button>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>

                                                <div>
                                                    <label for="balasan_<?= $id_pb; ?>" class="block text-xs font-semibold text-slate-700 mb-1">
                                                        Tanggapan Resmi Administrator
                                                    </label>
                                                    <textarea
                                                        id="balasan_<?= $id_pb; ?>"
                                                        name="balasan_admin"
                                                        rows="4"
                                                        maxlength="2000"
                                                        placeholder="Tuliskan tanggapan atau klarifikasi resmi kepada pengguna..."
                                                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-brand-600 resize-y"><?= htmlspecialchars((string) ($pb['balasan_admin'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                                                </div>

                                                <div class="flex items-center justify-between gap-3">
                                                    <div class="flex items-center gap-2">
                                                        <label for="status_<?= $id_pb; ?>" class="text-xs font-semibold text-slate-600">
                                                            Status Tiket:
                                                        </label>
                                                        <select
                                                            id="status_<?= $id_pb; ?>"
                                                            name="status_pesan"
                                                            class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-brand-600">
                                                            <option value="terkirim" <?= $st_pb === 'terkirim' ? 'selected' : ''; ?>>terkirim</option>
                                                            <option value="dibaca" <?= $st_pb === 'dibaca' ? 'selected' : ''; ?>>dibaca</option>
                                                            <option value="dibalas" <?= $st_pb === 'dibalas' ? 'selected' : ''; ?>>dibalas</option>
                                                        </select>
                                                    </div>

                                                    <button
                                                        type="submit"
                                                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-semibold shadow-sm transition cursor-pointer">
                                                        <i class="fa-solid fa-reply"></i>
                                                        <span>Kirim Tanggapan</span>
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </section>
                    <?php endif; ?>

                </div>
            </main>
        </div>

        <?php if ($ada_tabel_aktif): ?>
            <!-- Modal Penambahan dan Penyuntingan Data -->
            <div id="modalFormCRUD" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs items-center justify-center p-6">
                <div class="bg-white rounded-3xl border border-slate-200 shadow-2xl w-full max-w-2xl max-h-[88vh] flex flex-col overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                        <div>
                            <h2 id="judulModalCRUD" class="font-display text-lg font-extrabold text-slate-900">
                                Tambah Rekaman Baru
                            </h2>
                            <p class="text-xs text-slate-500">
                                Tabel: <strong><?= htmlspecialchars($tabel_aktif, ENT_QUOTES, 'UTF-8'); ?></strong>
                            </p>
                        </div>
                        <button type="button" id="btnTutupModalCRUD" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 flex items-center justify-center cursor-pointer">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>

                    <form method="POST" action="dasbor_admin.php?tabel=<?= urlencode($tabel_aktif); ?>" id="formDinamisCRUD" class="p-6 overflow-y-auto space-y-4">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="tabel" value="<?= htmlspecialchars($tabel_aktif, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="aksi" id="inputAksiCRUD" value="tambah_data">
                        <input type="hidden" name="pk_nilai" id="inputPkNilaiCRUD" value="">

                        <div class="grid grid-cols-2 gap-4">
                            <?php foreach ($kolom_aktif as $kol): ?>
                                <?php
                                $f = $kol['field'];
                                if ($kol['auto_increment']) {
                                    continue;
                                }
                                $tipe_lower = strtolower($kol['type']);
                                $is_textarea = str_contains($tipe_lower, 'text') || str_starts_with($f, 'deskripsi') || str_starts_with($f, 'isi_');
                                $col_span = $is_textarea ? 'col-span-2' : 'col-span-1';
                                ?>
                                <div class="<?= $col_span; ?>">
                                    <label for="field_<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                        <?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>
                                        <?php if (!$kol['nullable']): ?>
                                            <span class="text-rose-500">*</span>
                                        <?php else: ?>
                                            <span class="text-[11px] font-normal text-slate-400">(opsional)</span>
                                        <?php endif; ?>
                                    </label>

                                    <?php if ($f === 'id_pengguna' && !empty($opsi_pengguna)): ?>
                                        <select
                                            id="field_<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>"
                                            name="<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-field-input="<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>"
                                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600">
                                            <?php if ($kol['nullable']): ?>
                                                <option value="">-- NULL / Tidak dipilih --</option>
                                            <?php endif; ?>
                                            <?php foreach ($opsi_pengguna as $id_u => $label_u): ?>
                                                <option value="<?= $id_u; ?>">#<?= $id_u; ?> - <?= htmlspecialchars($label_u, ENT_QUOTES, 'UTF-8'); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php elseif (!empty($kol['enum_opsi'])): ?>
                                        <select
                                            id="field_<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>"
                                            name="<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-field-input="<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>"
                                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600">
                                            <?php if ($kol['nullable']): ?>
                                                <option value="">-- NULL --</option>
                                            <?php endif; ?>
                                            <?php foreach ($kol['enum_opsi'] as $opsi): ?>
                                                <option value="<?= htmlspecialchars($opsi, ENT_QUOTES, 'UTF-8'); ?>"><?= htmlspecialchars($opsi, ENT_QUOTES, 'UTF-8'); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php elseif ($is_textarea): ?>
                                        <textarea
                                            id="field_<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>"
                                            name="<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-field-input="<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>"
                                            rows="3"
                                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600"></textarea>
                                    <?php else: ?>
                                        <?php
                                        $input_type = 'text';
                                        if ($f === 'email') {
                                            $input_type = 'email';
                                        } elseif ($f === 'kata_sandi') {
                                            $input_type = 'password';
                                        } elseif ($tipe_lower === 'date') {
                                            $input_type = 'date';
                                        } elseif ($tipe_lower === 'time') {
                                            $input_type = 'time';
                                        } elseif (preg_match('/^(tinyint|smallint|mediumint|int|bigint|decimal|float|double)/', $tipe_lower)) {
                                            $input_type = 'number';
                                        }
                                        $step_attr = preg_match('/^(decimal|float|double)/', $tipe_lower) ? 'step="0.01"' : '';
                                        ?>
                                        <input
                                            type="<?= $input_type; ?>"
                                            <?= $step_attr; ?>
                                            id="field_<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>"
                                            name="<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-field-input="<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8'); ?>"
                                            placeholder="<?= $f === 'kata_sandi' ? 'Masukkan kata sandi (otomatis di-hash)' : htmlspecialchars($kol['type'], ENT_QUOTES, 'UTF-8'); ?>"
                                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600">
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="pt-4 border-t border-slate-200 flex items-center justify-end gap-2.5">
                            <button type="button" id="btnBatalModalCRUD" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer">
                                Batal
                            </button>
                            <button type="submit" id="btnSimpanModalCRUD" class="px-5 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-semibold shadow-sm cursor-pointer">
                                Simpan Data
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Modal Konfirmasi Penghapusan Data -->
            <div id="modalKonfirmasiHapus" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs items-center justify-center p-6">
                <div class="bg-white rounded-3xl border border-slate-200 shadow-2xl w-full max-w-md p-6 space-y-5">
                    <div class="flex items-start gap-3.5">
                        <div class="w-11 h-11 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0 text-base">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </div>
                        <div>
                            <h3 class="font-display text-lg font-extrabold text-slate-900">
                                Konfirmasi Penghapusan Rekaman
                            </h3>
                            <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                                Rekaman <strong id="labelPkHapus" class="text-slate-800"></strong> pada tabel <strong><?= htmlspecialchars($daftar_tabel_meta[$tabel_aktif]['label'], ENT_QUOTES, 'UTF-8'); ?></strong> akan dihapus secara permanen dan tidak dapat dipulihkan.
                            </p>
                        </div>
                    </div>

                    <form method="POST" action="dasbor_admin.php?tabel=<?= urlencode($tabel_aktif); ?>" id="formHapusDataCRUD" class="flex items-center justify-end gap-2.5 pt-2">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="tabel" value="<?= htmlspecialchars($tabel_aktif, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="aksi" value="hapus_data">
                        <input type="hidden" name="pk_nilai" id="inputPkHapusCRUD" value="">

                        <button type="button" id="btnBatalHapusCRUD" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer">
                            Batal
                        </button>
                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold shadow-sm cursor-pointer">
                            Ya, Hapus Rekaman
                        </button>
                    </form>
                </div>
            </div>

            <script>
                const modalCRUD = document.getElementById('modalFormCRUD');
                const judulModalCRUD = document.getElementById('judulModalCRUD');
                const inputAksiCRUD = document.getElementById('inputAksiCRUD');
                const inputPkNilaiCRUD = document.getElementById('inputPkNilaiCRUD');
                const formDinamisCRUD = document.getElementById('formDinamisCRUD');

                const modalHapus = document.getElementById('modalKonfirmasiHapus');
                const labelPkHapus = document.getElementById('labelPkHapus');
                const inputPkHapusCRUD = document.getElementById('inputPkHapusCRUD');

                function bukaModalCRUD() {
                    modalCRUD?.classList.remove('hidden');
                    modalCRUD?.classList.add('flex');
                }

                function tutupModalCRUD() {
                    modalCRUD?.classList.add('hidden');
                    modalCRUD?.classList.remove('flex');
                }

                function bukaModalHapus(pkVal) {
                    if (labelPkHapus) labelPkHapus.textContent = `#${pkVal}`;
                    if (inputPkHapusCRUD) inputPkHapusCRUD.value = pkVal;
                    modalHapus?.classList.remove('hidden');
                    modalHapus?.classList.add('flex');
                }

                function tutupModalHapus() {
                    modalHapus?.classList.add('hidden');
                    modalHapus?.classList.remove('flex');
                }

                document.getElementById('btnBukaModalTambah')?.addEventListener('click', () => {
                    formDinamisCRUD?.reset();
                    if (judulModalCRUD) judulModalCRUD.textContent = 'Tambah Rekaman Baru';
                    if (inputAksiCRUD) inputAksiCRUD.value = 'tambah_data';
                    if (inputPkNilaiCRUD) inputPkNilaiCRUD.value = '';
                    bukaModalCRUD();
                });

                document.querySelectorAll('[data-edit-row]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const raw = btn.getAttribute('data-edit-row');
                        const pkVal = btn.getAttribute('data-pk-val') || '';
                        if (!raw) return;

                        let data = {};
                        try {
                            data = JSON.parse(raw);
                        } catch (e) {
                            return;
                        }

                        formDinamisCRUD?.reset();
                        if (judulModalCRUD) judulModalCRUD.textContent = `Edit Rekaman #${pkVal}`;
                        if (inputAksiCRUD) inputAksiCRUD.value = 'ubah_data';
                        if (inputPkNilaiCRUD) inputPkNilaiCRUD.value = pkVal;

                        document.querySelectorAll('[data-field-input]').forEach((el) => {
                            const namaField = el.getAttribute('data-field-input');
                            if (!namaField || !(namaField in data)) return;
                            el.value = data[namaField] === null ? '' : String(data[namaField]);
                        });

                        bukaModalCRUD();
                    });
                });

                document.querySelectorAll('[data-hapus-pk]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const pkVal = btn.getAttribute('data-hapus-pk') || '';
                        if (!pkVal) return;
                        bukaModalHapus(pkVal);
                    });
                });

                document.getElementById('btnTutupModalCRUD')?.addEventListener('click', tutupModalCRUD);
                document.getElementById('btnBatalModalCRUD')?.addEventListener('click', tutupModalCRUD);
                document.getElementById('btnBatalHapusCRUD')?.addEventListener('click', tutupModalHapus);

                // Pengisian otomatis rekomendasi balasan cepat ke textarea tanggapan
                document.querySelectorAll('.btn-rekomendasi-balasan').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const targetId = btn.getAttribute('data-target-balasan') || '';
                        const statusId = btn.getAttribute('data-target-status') || '';
                        const teks = btn.getAttribute('data-teks-balasan') || '';
                        const textarea = targetId ? document.getElementById(targetId) : null;
                        const selectStatus = statusId ? document.getElementById(statusId) : null;

                        if (textarea) {
                            textarea.value = teks;
                            textarea.focus();
                        }
                        if (selectStatus) {
                            selectStatus.value = 'dibalas';
                        }
                    });
                });
            </script>
        <?php endif; ?>
    <?php endif; ?>
</body>

</html>