<?php
date_default_timezone_set('Asia/Makassar');
session_start();

if (!isset($_SESSION['id_pengguna'])) {
    header("Location: ../autentikasi/login.php");
    exit;
}

require_once __DIR__ . '/../konfigurasi/koneksi.php';
require_once __DIR__ . '/notifikasi_bersama.php';
/** @var mysqli $koneksi */

$id_pengguna = (int) $_SESSION['id_pengguna'];
if (empty($_SESSION['csrf_dasbor_token'])) {
    $_SESSION['csrf_dasbor_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_dasbor_token'];
if (empty($_SESSION['csrf_tugas_token'])) {
    $_SESSION['csrf_tugas_token'] = bin2hex(random_bytes(32));
}
$csrf_tugas_token = $_SESSION['csrf_tugas_token'];
$pesan_alert = '';
$tipe_alert  = 'info';

$daftar_sumber_dana = [
    'Tunai & Umum' => [
        'Tunai / Dompet Fisik',
    ],
    'E-Wallet Indonesia' => [
        'GoPay',
        'OVO',
        'DANA',
        'ShopeePay',
        'LinkAja',
        'AstraPay',
        'i.Saku',
        'KasPro',
        'DOKU Wallet',
        'Paytren',
        'MotionPay',
        'Blu / QRIS',
    ],
    'Bank BUMN / Himbara' => [
        'Bank BRI',
        'Bank Mandiri',
        'Bank BNI',
        'Bank BTN',
        'Bank Syariah Indonesia (BSI)',
    ],
    'Bank Swasta Nasional' => [
        'Bank BCA',
        'Bank CIMB Niaga',
        'Bank Danamon',
        'Bank Permata',
        'Bank Panin',
        'Bank OCBC NISP',
        'Bank Maybank Indonesia',
        'Bank Mega',
        'Bank Sinarmas',
        'Bank Bukopin (KB Bank)',
        'Bank BTPN',
        'Bank Commonwealth',
        'Bank UOB Indonesia',
        'Bank HSBC Indonesia',
        'Bank DBS Indonesia',
        'Bank Woori Saudara',
        'Bank Hana (LINE Bank)',
        'Bank Muamalat',
        'Bank BCA Syariah',
        'Bank Mega Syariah',
        'Bank Aladin Syariah',
    ],
    'Bank Digital Indonesia' => [
        'Bank Jago',
        'SeaBank Indonesia',
        'blu by BCA Digital',
        'Bank Neo Commerce (BNC)',
        'Allo Bank',
        'Superbank',
        'Bank Raya Indonesia',
        'Krom Bank Indonesia',
        'Hibanks',
    ],
    'Bank Pembangunan Daerah (BPD)' => [
        'Bank SulutGo (BSG)',
        'Bank DKI',
        'Bank BJB',
        'Bank Jateng',
        'Bank Jatim',
        'Bank Sumut',
        'Bank Nagari',
        'Bank Riau Kepri Syariah',
        'Bank Sumsel Babel',
        'Bank Kalbar',
        'Bank Kaltimtara',
        'Bank Kalsel',
        'Bank Sulselbar',
        'Bank BPD Bali',
        'Bank NTB Syariah',
        'Bank NTT',
        'Bank Papua',
        'Bank Maluku Malut',
    ],
    'E-Wallet & Bank Internasional / Global' => [
        'PayPal',
        'Wise (TransferWise)',
        'Payoneer',
        'Apple Pay',
        'Google Pay',
        'Alipay',
        'WeChat Pay',
        'GrabPay',
        "Touch 'n Go eWallet",
        'Revolut',
        'Stripe',
        'Citibank',
        'Standard Chartered',
        'Bank of America',
        'JPMorgan Chase',
        'Bank Internasional Lainnya',
    ],
];
$sumber_dana_valid = array_merge(...array_values($daftar_sumber_dana));

function ambil_baris_stmt_dasbor(mysqli_stmt $stmt, string $konteks): array
{
    $baris = [];
    if (!mysqli_stmt_execute($stmt)) {
        error_log('Dashboard query gagal (' . $konteks . '): ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return $baris;
    }

    $hasil = mysqli_stmt_get_result($stmt);
    if ($hasil instanceof mysqli_result) {
        while ($row = mysqli_fetch_assoc($hasil)) {
            $baris[] = $row;
        }
        mysqli_free_result($hasil);
    } else {
        error_log('Dashboard query tidak mengembalikan mysqli_result (' . $konteks . '): ' . mysqli_stmt_error($stmt));
    }

    mysqli_stmt_close($stmt);
    return $baris;
}

function validasi_sumber_dana_dasbor(string $pilihan, string $kustom, array $daftar_valid): ?string
{
    $pilihan = trim($pilihan);
    if ($pilihan === '__custom__') {
        $pilihan = trim($kustom);
    } elseif (!in_array($pilihan, $daftar_valid, true)) {
        return null;
    }

    if ($pilihan === '' || mb_strlen($pilihan, 'UTF-8') > 100) {
        return null;
    }
    return $pilihan;
}

function render_opsi_sumber_dana_dasbor(array $daftar_sumber): void
{
    foreach ($daftar_sumber as $grup => $sumber_list) {
        echo '<optgroup label="' . htmlspecialchars($grup, ENT_QUOTES, 'UTF-8') . '">';
        foreach ($sumber_list as $sumber) {
            echo '<option value="' . htmlspecialchars($sumber, ENT_QUOTES, 'UTF-8') . '">' .
                htmlspecialchars($sumber, ENT_QUOTES, 'UTF-8') . '</option>';
        }
        echo '</optgroup>';
    }
    echo '<optgroup label="Sumber Dana Kustom"><option value="__custom__">Lainnya / Sumber Dana Kustom (Ketik Manual)</option></optgroup>';
}

function nilai_post_dasbor(string $kunci): string
{
    $nilai = $_POST[$kunci] ?? '';
    return is_string($nilai) ? $nilai : '';
}

function normalisasi_posisi_foto_dasbor(?string $pos_str): string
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

function normalisasi_zoom_foto_dasbor(float|int|string $zoom_val): float
{
    $z = (float) $zoom_val;
    if ($z < 1.0 || $z > 3.0) {
        return 1.0;
    }
    return round($z, 2);
}

function format_rupiah(float $angka): string
{
    $negatif = $angka < 0 ? '-' : '';
    return 'Rp ' . $negatif . number_format(abs($angka), 0, ',', '.');
}

function format_waktu_singkat_dasbor(?string $datetime_str): string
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

// Proses aksi POST: tambah_transaksi atau selesaikan_tugas
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token_post = $_POST['csrf_token'] ?? '';
    $token_valid = is_string($token_post) && hash_equals($csrf_token, $token_post);
    if (!$token_valid) {
        $pesan_alert = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
        $tipe_alert  = 'error';
    }
    $aksi = $token_valid ? trim(nilai_post_dasbor('aksi')) : '';

    if ($aksi === 'tambah_transaksi') {
        $jenis_raw   = strtolower(trim(nilai_post_dasbor('jenis_transaksi')));
        $tanggal     = trim(nilai_post_dasbor('tanggal'));
        $jam         = trim(nilai_post_dasbor('jam'));
        $nominal_raw = preg_replace('/[^0-9]/', '', nilai_post_dasbor('nominal'));
        $nominal     = (float) $nominal_raw;
        $keterangan  = mb_substr(trim(nilai_post_dasbor('keterangan')), 0, 255, 'UTF-8');
        $kategori_input = trim(nilai_post_dasbor('kategori'));
        $sumber_pilihan_post = nilai_post_dasbor('sumber_dana');
        $sumber_kustom_post = nilai_post_dasbor('sumber_dana_kustom');
        $sumber_dana = validasi_sumber_dana_dasbor(
            $sumber_pilihan_post,
            $sumber_kustom_post,
            $sumber_dana_valid
        );

        if ($tanggal === '') {
            $tanggal = date('Y-m-d');
        }
        if ($jam === '') {
            $jam = date('H:i:s');
        } elseif (preg_match('/^\d{2}:\d{2}$/', $jam)) {
            $jam .= ':00';
        }

        $jenis_valid = in_array($jenis_raw, ['masuk', 'keluar'], true) ? $jenis_raw : '';

        if ($jenis_valid === '' || $nominal <= 0 || $sumber_dana === null) {
            $pesan_alert = 'Mohon lengkapi jenis transaksi, nominal, dan sumber dana dengan benar.';
            $tipe_alert  = 'warning';
        } else {
            $tanggal_transaksi = $tanggal . ' ' . $jam;
            $kategori_default = $jenis_valid === 'masuk'
                ? 'Pemasukan'
                : (in_array($kategori_input, ['Makan', 'Transport', 'Kos', 'Kuota'], true) ? $kategori_input : 'Pengeluaran');
            $keterangan_simpan = $keterangan !== ''
                ? $keterangan
                : ($jenis_valid === 'masuk' ? 'Catat uang masuk' : 'Catat uang keluar');

            $stmt_ins = mysqli_prepare(
                $koneksi,
                "INSERT INTO transaksi (id_pengguna, jenis_transaksi, kategori, nominal, keterangan, tanggal_transaksi, sumber_dana)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            if ($stmt_ins) {
                mysqli_stmt_bind_param(
                    $stmt_ins,
                    'issdsss',
                    $id_pengguna,
                    $jenis_valid,
                    $kategori_default,
                    $nominal,
                    $keterangan_simpan,
                    $tanggal_transaksi,
                    $sumber_dana
                );
                if (mysqli_stmt_execute($stmt_ins)) {
                    mysqli_stmt_close($stmt_ins);
                    header("Location: dasbor.php?status_trx=berhasil");
                    exit;
                }
                mysqli_stmt_close($stmt_ins);
            }

            $pesan_alert = 'Gagal menyimpan transaksi ke database.';
            $tipe_alert  = 'error';
        }
    }
}

$status_trx_raw = $_GET['status_trx'] ?? '';
$status_tugas_raw = $_GET['status_tugas'] ?? '';
$status_trx   = is_string($status_trx_raw) ? $status_trx_raw : '';
$status_tugas = is_string($status_tugas_raw) ? $status_tugas_raw : '';
if ($status_trx === 'berhasil') {
    $pesan_alert = 'Transaksi berhasil disimpan dan ringkasan beranda telah diperbarui.';
    $tipe_alert  = 'success';
} elseif ($status_tugas === 'selesai') {
    $pesan_alert = 'Tugas berhasil ditandai sebagai selesai.';
    $tipe_alert  = 'success';
}

// Ambil data pengguna terbaru dari tabel pengguna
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
    $baris_user = ambil_baris_stmt_dasbor($stmt_user, 'profil pengguna');
    $row_user = $baris_user[0] ?? null;

    if ($row_user) {
        $nama_lengkap     = $row_user['nama_lengkap'] ?: $nama_lengkap;
        $nama_panggilan   = $row_user['nama_panggilan'] ?: $nama_panggilan;
        $info_kontak      = $row_user['email'] ?: $info_kontak;
        $peran_pengguna   = $row_user['peran'] ?: $peran_pengguna;
        $gambar_profil_db = trim((string) ($row_user['gambar_profil'] ?? 'default.png'));
    }
}

$is_admin    = (mb_strtolower(trim((string) $peran_pengguna), 'UTF-8') === 'admin');
$nama_sapaan = trim((string) ($nama_panggilan !== '' ? $nama_panggilan : $nama_lengkap));
$nama_sapaan = mb_convert_case(mb_strtolower($nama_sapaan, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
$posisi_foto = normalisasi_posisi_foto_dasbor((string) ($_SESSION['foto_profil_pos_' . $id_pengguna] ?? '50% 50%'));
$zoom_foto   = normalisasi_zoom_foto_dasbor($_SESSION['foto_profil_zoom_' . $id_pengguna] ?? 1.0);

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

// Hitung saldo saat ini, total masuk, dan total pengeluaran
$total_masuk  = 0.0;
$total_keluar = 0.0;

$stmt_trx = mysqli_prepare(
    $koneksi,
    "SELECT jenis_transaksi, kategori, COALESCE(SUM(nominal), 0) AS total_nominal
     FROM transaksi
     WHERE id_pengguna = ?
     GROUP BY jenis_transaksi, kategori"
);
if ($stmt_trx) {
    mysqli_stmt_bind_param($stmt_trx, 'i', $id_pengguna);
    foreach (ambil_baris_stmt_dasbor($stmt_trx, 'ringkasan transaksi') as $row_trx) {
        $jenis = strtolower(trim((string) $row_trx['jenis_transaksi']));
        $kategori = strtolower(trim((string) ($row_trx['kategori'] ?? '')));
        $nilai = (float) $row_trx['total_nominal'];
        if (in_array($kategori, ['transfer keluar', 'transfer masuk'], true)) {
            continue;
        }
        if (in_array($jenis, ['masuk', 'pemasukan', 'saldo_masuk', 'debit'], true)) {
            $total_masuk += $nilai;
        } elseif (in_array($jenis, ['keluar', 'pengeluaran', 'saldo_keluar', 'kredit'], true)) {
            $total_keluar += $nilai;
        }
    }
}

$saldo_saat_ini = $total_masuk - $total_keluar;

// Ambil transaksi terbaru (maksimal 6 agar sebagian awal tampil & sisanya lewat tombol lihat selengkapnya)
$transaksi_terbaru = [];
$stmt_trx_recent = mysqli_prepare(
    $koneksi,
    "SELECT id_transaksi, jenis_transaksi, kategori, nominal, keterangan, tanggal_transaksi, sumber_dana
     FROM transaksi
     WHERE id_pengguna = ?
     ORDER BY tanggal_transaksi DESC, id_transaksi DESC
     LIMIT 6"
);
if ($stmt_trx_recent) {
    mysqli_stmt_bind_param($stmt_trx_recent, 'i', $id_pengguna);
    foreach (ambil_baris_stmt_dasbor($stmt_trx_recent, 'transaksi terbaru') as $row_r) {
        $sumber = trim((string) ($row_r['sumber_dana'] ?? ''));
        $row_r['sumber_dana'] = $sumber !== '' ? $sumber : 'Tunai / Dompet Fisik';
        $transaksi_terbaru[] = $row_r;
    }
}

// Ambil jadwal kuliah hari ini sesuai zona waktu WITA
$nama_hari_id = [
    1 => 'Senin',
    2 => 'Selasa',
    3 => 'Rabu',
    4 => 'Kamis',
    5 => 'Jumat',
    6 => 'Sabtu',
    7 => 'Minggu',
];
$hari_ini_nama = $nama_hari_id[(int) date('N')] ?? 'Senin';

$jadwal_hari_ini = [];
$stmt_jdwl = mysqli_prepare(
    $koneksi,
    "SELECT id_data_mata_kuliah, kode_mata_kuliah, nama_mata_kuliah, jam_mulai, jam_selesai, sks
     FROM data_mata_kuliah
     WHERE id_pengguna = ? AND hari = ?
     ORDER BY jam_mulai ASC"
);
if ($stmt_jdwl) {
    mysqli_stmt_bind_param($stmt_jdwl, 'is', $id_pengguna, $hari_ini_nama);
    foreach (ambil_baris_stmt_dasbor($stmt_jdwl, 'jadwal hari ini') as $row_j) {
        $jadwal_hari_ini[] = $row_j;
    }
}

$jadwal_mingguan = [];
$stmt_jadwal_mingguan = mysqli_prepare(
    $koneksi,
    "SELECT hari, nama_mata_kuliah, jam_mulai, jam_selesai
     FROM data_mata_kuliah
     WHERE id_pengguna = ?
     ORDER BY jam_mulai ASC"
);
if ($stmt_jadwal_mingguan) {
    mysqli_stmt_bind_param($stmt_jadwal_mingguan, 'i', $id_pengguna);
    $jadwal_mingguan = ambil_baris_stmt_dasbor($stmt_jadwal_mingguan, 'jadwal mingguan untuk beranda');
}

$hari_ke_nomor = array_flip($nama_hari_id);
$waktu_sekarang = new DateTimeImmutable('now', new DateTimeZone('Asia/Makassar'));
$kelas_berlangsung = null;
$kelas_selanjutnya = null;
foreach ($jadwal_mingguan as $kelas) {
    $nomor_hari_kelas = (int) ($hari_ke_nomor[(string) ($kelas['hari'] ?? '')] ?? 0);
    if ($nomor_hari_kelas < 1) {
        continue;
    }

    $selisih_hari = ($nomor_hari_kelas - (int) $waktu_sekarang->format('N') + 7) % 7;
    $tanggal_kelas = $waktu_sekarang->setTime(0, 0)->modify('+' . $selisih_hari . ' days');
    $mulai_kelas = $tanggal_kelas->setTime(
        (int) substr((string) ($kelas['jam_mulai'] ?? '00:00:00'), 0, 2),
        (int) substr((string) ($kelas['jam_mulai'] ?? '00:00:00'), 3, 2)
    );
    $selesai_kelas = $tanggal_kelas->setTime(
        (int) substr((string) ($kelas['jam_selesai'] ?? '00:00:00'), 0, 2),
        (int) substr((string) ($kelas['jam_selesai'] ?? '00:00:00'), 3, 2)
    );

    if ($selisih_hari === 0 && $mulai_kelas <= $waktu_sekarang && $selesai_kelas > $waktu_sekarang) {
        if ($kelas_berlangsung === null || $selesai_kelas < $kelas_berlangsung['target']) {
            $kelas_berlangsung = ['data' => $kelas, 'target' => $selesai_kelas, 'sedang_berlangsung' => true];
        }
        continue;
    }

    if ($mulai_kelas <= $waktu_sekarang) {
        $mulai_kelas = $mulai_kelas->modify('+7 days');
    }
    if ($kelas_selanjutnya === null || $mulai_kelas < $kelas_selanjutnya['target']) {
        $kelas_selanjutnya = ['data' => $kelas, 'target' => $mulai_kelas, 'sedang_berlangsung' => false];
    }
}
$kelas_terdekat_hari_ini = $kelas_berlangsung ?? $kelas_selanjutnya;

// Ambil tugas aktif & hitung jumlah tugas belum selesai
$tugas_aktif = [];
$jumlah_tugas_aktif = 0;
$jumlah_tugas_mendesak = 0;
$jumlah_tugas_terlewat = 0;
$sekarang_ts = time();

$stmt_cnt_tgs = mysqli_prepare(
    $koneksi,
    "SELECT COUNT(*) AS jml
     FROM tugas
     WHERE id_pengguna = ? AND status_pengerjaan <> 'selesai'"
);
if ($stmt_cnt_tgs) {
    mysqli_stmt_bind_param($stmt_cnt_tgs, 'i', $id_pengguna);
    $baris_tugas_count = ambil_baris_stmt_dasbor($stmt_cnt_tgs, 'jumlah tugas aktif');
    $row_cnt_tgs = $baris_tugas_count[0] ?? [];
    $jumlah_tugas_aktif = (int) ($row_cnt_tgs['jml'] ?? 0);
}

$stmt_tgs = mysqli_prepare(
    $koneksi,
    "SELECT id_tugas, nama_mata_kuliah, deskripsi_tugas, prioritas, status_pengerjaan, tenggat_waktu
     FROM tugas
     WHERE id_pengguna = ? AND status_pengerjaan <> 'selesai'
     ORDER BY tenggat_waktu ASC, id_tugas DESC"
);
if ($stmt_tgs) {
    mysqli_stmt_bind_param($stmt_tgs, 'i', $id_pengguna);
    foreach (ambil_baris_stmt_dasbor($stmt_tgs, 'tugas aktif') as $row_t) {
        $ts_dl = !empty($row_t['tenggat_waktu']) ? strtotime((string) $row_t['tenggat_waktu']) : false;
        $status_dl = 'normal';
        $label_dl = 'Tanpa tenggat';

        if ($ts_dl !== false) {
            $sisa = $ts_dl - $sekarang_ts;
            if ($sisa <= 0) {
                $status_dl = 'terlewat';
                $label_dl  = 'Terlewat';
                $jumlah_tugas_terlewat++;
            } elseif ($sisa <= 172800) {
                $status_dl = 'mendesak';
                $label_dl  = 'Mendekati tenggat';
                $jumlah_tugas_mendesak++;
            } else {
                $status_dl = 'normal';
                $label_dl  = intdiv($sisa, 86400) . ' hari lagi';
            }
        }

        $row_t['status_dl'] = $status_dl;
        $row_t['label_dl']  = $label_dl;
        $tugas_aktif[] = $row_t;
    }
}

usort($tugas_aktif, static function (array $a, array $b): int {
    $prioritas = ['terlewat' => 0, 'mendesak' => 1, 'normal' => 2];
    $banding_status = ($prioritas[$a['status_dl']] ?? 2) <=> ($prioritas[$b['status_dl']] ?? 2);
    if ($banding_status !== 0) {
        return $banding_status;
    }
    return (strtotime((string) ($a['tenggat_waktu'] ?? '')) ?: PHP_INT_MAX)
        <=> (strtotime((string) ($b['tenggat_waktu'] ?? '')) ?: PHP_INT_MAX);
});
$tugas_aktif = array_slice($tugas_aktif, 0, 6);
$tugas_terdekat = $tugas_aktif[0] ?? null;

// Ambil catatan terbaru & total catatan
$catatan_terbaru = [];
$jumlah_catatan  = 0;

$stmt_cnt_cat = mysqli_prepare(
    $koneksi,
    "SELECT COUNT(*) AS jml FROM catatan WHERE id_pengguna = ?"
);
if ($stmt_cnt_cat) {
    mysqli_stmt_bind_param($stmt_cnt_cat, 'i', $id_pengguna);
    $baris_catatan_count = ambil_baris_stmt_dasbor($stmt_cnt_cat, 'jumlah catatan');
    $row_cnt_cat = $baris_catatan_count[0] ?? [];
    $jumlah_catatan = (int) ($row_cnt_cat['jml'] ?? 0);
}

$stmt_cat = mysqli_prepare(
    $koneksi,
    "SELECT id_catatan, judul_catatan, kategori_catatan, isi_catatan, diperbarui_pada
     FROM catatan
     WHERE id_pengguna = ?
     ORDER BY diperbarui_pada DESC, id_catatan DESC
     LIMIT 6"
);
if ($stmt_cat) {
    mysqli_stmt_bind_param($stmt_cat, 'i', $id_pengguna);
    foreach (ambil_baris_stmt_dasbor($stmt_cat, 'catatan terbaru') as $row_c) {
        $catatan_terbaru[] = $row_c;
    }
}

// Hitung badge notifikasi belum dibaca (sinkron dengan notifikasi.php)
$session_notif_key = 'studitman_notif_state_' . $id_pengguna;
$dibaca_session  = $_SESSION[$session_notif_key]['dibaca'] ?? [];
$dihapus_session = $_SESSION[$session_notif_key]['dihapus'] ?? [];

$kandidat_notif_ids = ['sistem_selamat_datang'];
foreach ($tugas_aktif as $t_n) {
    $kandidat_notif_ids[] = 'tugas_' . (int) $t_n['id_tugas'];
}
foreach ($jadwal_hari_ini as $j_n) {
    $kandidat_notif_ids[] = 'jadwal_' . (int) $j_n['id_data_mata_kuliah'] . '_' . date('Ymd');
}
foreach ($transaksi_terbaru as $tr_n) {
    $kandidat_notif_ids[] = 'trx_' . (int) $tr_n['id_transaksi'];
}
foreach ($catatan_terbaru as $c_n) {
    $kandidat_notif_ids[] = 'catatan_' . (int) $c_n['id_catatan'];
}

$jumlah_notif_belum_dibaca = hitung_notifikasi_belum_dibaca($koneksi, $id_pengguna);

// Inisial profil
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

$batas_awal_widget = 3;

$jumlah_mata_kuliah = 0;
$jumlah_tugas_tercatat = 0;
$jumlah_transaksi_tercatat = 0;
$stmt_jumlah_data_awal = mysqli_prepare(
    $koneksi,
    "SELECT
        (SELECT COUNT(*) FROM data_mata_kuliah WHERE id_pengguna = ?) AS jumlah_mata_kuliah,
        (SELECT COUNT(*) FROM tugas WHERE id_pengguna = ?) AS jumlah_tugas,
        (SELECT COUNT(*) FROM transaksi WHERE id_pengguna = ?) AS jumlah_transaksi"
);
if ($stmt_jumlah_data_awal) {
    mysqli_stmt_bind_param($stmt_jumlah_data_awal, 'iii', $id_pengguna, $id_pengguna, $id_pengguna);
    $hasil_jumlah_data_awal = ambil_baris_stmt_dasbor($stmt_jumlah_data_awal, 'cek panduan akun baru');
    $baris_jumlah_data_awal = $hasil_jumlah_data_awal[0] ?? [];
    $jumlah_mata_kuliah = (int) ($baris_jumlah_data_awal['jumlah_mata_kuliah'] ?? 0);
    $jumlah_tugas_tercatat = (int) ($baris_jumlah_data_awal['jumlah_tugas'] ?? 0);
    $jumlah_transaksi_tercatat = (int) ($baris_jumlah_data_awal['jumlah_transaksi'] ?? 0);
}
$tampilkan_panduan_awal = $jumlah_mata_kuliah === 0 && $jumlah_tugas_tercatat === 0 && $jumlah_transaksi_tercatat === 0;
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Beranda - Studitman</title>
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

        <!-- Overlay Mobile Sidebar -->
        <div id="sidebarOverlay" class="fixed inset-0 bg-slate-900/40 z-30 hidden lg:hidden"></div>

        <!-- Sidebar Kiri (tetap di satu layar pada desktop) -->
        <aside id="sidebar" class="fixed inset-y-0 left-0 z-40 w-64 max-w-[82vw] lg:max-w-none h-dvh bg-white border-r border-slate-200/80 flex flex-col justify-between overflow-y-auto transform -translate-x-full lg:translate-x-0 transition-transform duration-200 ease-out shrink-0">
            <div>
                <!-- Brand Header -->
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

                <!-- Navigasi -->
                <nav class="p-4 space-y-6 text-sm" aria-label="Navigasi utama">
                    <!-- Menu Utama -->
                    <div>
                        <p class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                            Menu Utama
                        </p>
                        <ul class="space-y-1">
                            <li>
                                <a href="dasbor.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl bg-brand-50 text-brand-700 font-semibold">
                                    <i class="fa-solid fa-house w-4 text-center text-brand-600"></i>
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
                                <a href="catatan.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition">
                                    <i class="fa-solid fa-book w-4 text-center text-slate-400"></i>
                                    <span>Catatan</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </nav>
            </div>

            <!-- Menu Bawah: Profil, Keluar -->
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
                    <span class="font-display text-base font-semibold text-slate-800 truncate">Beranda</span>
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

            <!-- Konten Beranda -->
            <main class="flex flex-col flex-1 px-4 sm:px-8 py-7 pb-24 lg:pb-7 max-w-6xl w-full mx-auto space-y-7">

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

                <!-- Header Sapaan & Tombol Aksi Utama -->
                <div class="order-1 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-xs font-medium text-slate-400 mb-1">
                            Selamat datang</p>
                        <h1 class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 break-words">
                            <?= htmlspecialchars($nama_sapaan, ENT_QUOTES, 'UTF-8'); ?>
                        </h1>
                        <p class="text-sm text-slate-400 mt-1 truncate">
                            <?= htmlspecialchars($info_kontak, ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                        <button
                            type="button"
                            id="openModalTransaksiBtn"
                            data-open-modal-transaksi
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                            <i class="fa-solid fa-plus text-xs"></i>
                            <span>Tambah transaksi</span>
                        </button>
                        <a
                            href="catatan.php?aksi=tambah"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-800 text-sm font-semibold transition">
                            <i class="fa-solid fa-book"></i>
                            <span>Catatan baru</span>
                        </a>
                    </div>
                </div>

                <?php if ($tampilkan_panduan_awal): ?>
                    <section class="order-2 rounded-2xl border border-brand-100 bg-gradient-to-br from-brand-50 to-white p-5 sm:p-7">
                        <div class="max-w-2xl">
                            <p class="text-xs font-bold uppercase tracking-wide text-brand-700">Mulai di sini</p>
                            <h2 class="mt-1 font-display text-xl sm:text-2xl font-extrabold text-slate-900">Siapkan ruang kuliahmu dalam 3 langkah</h2>
                            <p class="mt-2 text-sm text-slate-600">Tambahkan informasi dasar supaya jadwal, tugas, dan ringkasan uangmu langsung berguna.</p>
                        </div>
                        <ol class="mt-5 grid grid-cols-1 md:grid-cols-3 gap-3">
                            <li>
                                <a href="mata_kuliah.php?buat=matakuliah" class="flex h-full items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 hover:border-brand-300 hover:shadow-sm transition">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-50 text-sm font-bold text-brand-700">1</span>
                                    <span><strong class="block text-sm text-slate-900">Tambah mata kuliah</strong><span class="text-xs text-slate-500">Masukkan kelas dan jadwal.</span></span>
                                </a>
                            </li>
                            <li>
                                <a href="tugas.php?buat=tugas" class="flex h-full items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 hover:border-brand-300 hover:shadow-sm transition">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-50 text-sm font-bold text-brand-700">2</span>
                                    <span><strong class="block text-sm text-slate-900">Tambah tugas</strong><span class="text-xs text-slate-500">Catat instruksi dan tenggat.</span></span>
                                </a>
                            </li>
                            <li>
                                <a href="transaksi.php?buat=transaksi" class="flex h-full items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 hover:border-brand-300 hover:shadow-sm transition">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-50 text-sm font-bold text-brand-700">3</span>
                                    <span><strong class="block text-sm text-slate-900">Catat transaksi pertama</strong><span class="text-xs text-slate-500">Mulai pantau uang masuk dan keluar.</span></span>
                                </a>
                            </li>
                        </ol>
                    </section>
                <?php else: ?>
                    <section class="order-2 rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-2xs" aria-labelledby="heading-hari-ini">
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <div>
                                <h2 id="heading-hari-ini" class="font-display text-lg font-bold text-slate-900">Hari Ini</h2>
                                <p class="text-xs text-slate-500"><?= htmlspecialchars($hari_ini_nama, ENT_QUOTES, 'UTF-8'); ?>, <?= htmlspecialchars(format_tanggal_id_bersama(date('Y-m-d'), false), ENT_QUOTES, 'UTF-8'); ?></p>
                            </div>
                            <a href="jadwal_mata_kuliah.php" class="text-xs font-semibold text-brand-700 hover:underline">Buka jadwal</a>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="rounded-xl bg-slate-50 p-3.5">
                                <p class="text-xs font-semibold text-slate-500">Kuliah berikutnya</p>
                                <?php if ($kelas_terdekat_hari_ini !== null): ?>
                                    <p class="mt-1 text-sm font-bold text-slate-900 truncate"><?= htmlspecialchars((string) $kelas_terdekat_hari_ini['data']['nama_mata_kuliah'], ENT_QUOTES, 'UTF-8'); ?></p>
                                    <p class="text-xs text-slate-500"><?= htmlspecialchars((string) $kelas_terdekat_hari_ini['data']['hari'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars(substr((string) $kelas_terdekat_hari_ini['data']['jam_mulai'], 0, 5), ENT_QUOTES, 'UTF-8'); ?> WITA</p>
                                    <p class="mt-1 text-xs font-semibold text-brand-700" data-countdown-until="<?= (int) $kelas_terdekat_hari_ini['target']->getTimestamp(); ?>" data-countdown-kind="<?= $kelas_terdekat_hari_ini['sedang_berlangsung'] ? 'ends' : 'starts'; ?>">Menghitung waktu...</p>
                                <?php else: ?>
                                    <p class="mt-1 text-sm font-bold text-slate-900">Belum ada jadwal</p>
                                    <p class="text-xs text-slate-500">Tambahkan mata kuliah untuk melihat kelas berikutnya.</p>
                                <?php endif; ?>
                            </div>
                            <div class="rounded-xl bg-slate-50 p-3.5">
                                <p class="text-xs font-semibold text-slate-500">Tugas terdekat</p>
                                <?php if (is_array($tugas_terdekat)): ?>
                                    <?php $tenggat_terdekat_ts = !empty($tugas_terdekat['tenggat_waktu']) ? strtotime((string) $tugas_terdekat['tenggat_waktu']) : false; ?>
                                    <p class="mt-1 text-sm font-bold text-slate-900 truncate"><?= htmlspecialchars((string) ($tugas_terdekat['deskripsi_tugas'] ?? 'Tugas perkuliahan'), ENT_QUOTES, 'UTF-8'); ?></p>
                                    <p class="text-xs text-slate-500 truncate"><?= htmlspecialchars((string) ($tugas_terdekat['nama_mata_kuliah'] ?? 'Mata kuliah'), ENT_QUOTES, 'UTF-8'); ?></p>
                                    <?php if ($tenggat_terdekat_ts !== false): ?>
                                        <p class="mt-1 text-xs font-semibold <?= $tenggat_terdekat_ts < time() ? 'text-rose-700' : 'text-amber-700'; ?>" data-countdown-until="<?= (int) $tenggat_terdekat_ts; ?>" data-countdown-kind="deadline">Menghitung tenggat...</p>
                                    <?php else: ?>
                                        <p class="mt-1 text-xs text-slate-500">Tenggat belum diatur</p>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p class="mt-1 text-sm font-bold text-slate-900">Tidak ada tugas aktif</p>
                                    <p class="text-xs text-slate-500">Semua tugasmu sudah selesai.</p>
                                <?php endif; ?>
                            </div>
                            <a href="transaksi.php" class="rounded-xl bg-brand-700 p-3.5 text-white hover:bg-brand-800 transition">
                                <p class="text-xs font-semibold text-blue-100">Saldo saat ini</p>
                                <p class="mt-1 font-display text-xl font-extrabold"><?= htmlspecialchars(format_rupiah($saldo_saat_ini), ENT_QUOTES, 'UTF-8'); ?></p>
                                <p class="text-xs text-blue-100">Lihat ringkasan uang <i class="fa-solid fa-arrow-right ml-1" aria-hidden="true"></i></p>
                            </a>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- Kartu Ringkasan Saldo & Aktivitas -->
                <div class="order-3 grid grid-cols-1 md:grid-cols-3 gap-5">
                    <!-- Saldo Saat Ini -->
                    <div class="rounded-2xl bg-gradient-to-br from-brand-700 via-brand-600 to-brand-800 text-white p-6 shadow-md shadow-brand-700/15 flex flex-col justify-between min-h-[164px]">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-medium text-blue-100">Saldo saat ini</span>
                            <span class="w-9 h-9 rounded-lg bg-white/15 flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-wallet text-sm text-white"></i>
                            </span>
                        </div>
                        <div class="my-3">
                            <p class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight break-words">
                                <?= htmlspecialchars(format_rupiah($saldo_saat_ini), ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                        <p class="text-xs text-blue-100/85">
                            Masuk: <?= htmlspecialchars(format_rupiah($total_masuk), ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                    </div>

                    <!-- Total pengeluaran -->
                    <div class="rounded-2xl bg-white border border-slate-200/80 p-6 shadow-2xs flex flex-col justify-between min-h-[164px]">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-medium text-slate-500">Total pengeluaran</span>
                            <a href="transaksi.php?jenis=keluar" aria-label="Lihat detail saldo keluar" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-slate-200/70 text-slate-600 flex items-center justify-center transition shrink-0">
                                <i class="fa-solid fa-arrow-right text-sm"></i>
                            </a>
                        </div>
                        <div class="my-3">
                            <p class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 break-words">
                                <?= htmlspecialchars(format_rupiah($total_keluar), ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                        <p class="text-xs text-slate-400">Total uang yang dikeluarkan</p>
                    </div>

                    <!-- Ringkasan Akademik & Catatan -->
                    <div class="rounded-2xl bg-white border border-slate-200/80 p-6 shadow-2xs flex flex-col justify-between min-h-[164px]">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-medium text-slate-500">Ringkasan Kuliah</span>
                            <a href="tugas.php" aria-label="Buka daftar tugas" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-slate-200/70 text-slate-600 flex items-center justify-center transition shrink-0">
                                <i class="fa-solid fa-arrow-right text-sm"></i>
                            </a>
                        </div>
                        <div class="my-3 flex items-baseline gap-2.5">
                            <p class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900">
                                <?= $jumlah_tugas_aktif; ?>
                            </p>
                            <span class="text-xs font-medium text-slate-500">tugas aktif</span>
                            <?php if ($jumlah_tugas_terlewat > 0): ?>
                                <span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 text-[11px] font-semibold">
                                    <?= $jumlah_tugas_terlewat; ?> terlewat
                                </span>
                            <?php endif; ?>
                            <?php if ($jumlah_tugas_mendesak > 0): ?>
                                <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold">
                                    <?= $jumlah_tugas_mendesak; ?> mendekati tenggat
                                </span>
                            <?php endif; ?>
                        </div>
                        <p class="text-xs text-slate-400">
                            <?= count($jadwal_hari_ini); ?> jadwal hari ini &middot; <?= $jumlah_catatan; ?> catatan tersimpan
                        </p>
                    </div>
                </div>

                <!-- Grid Utama Fitur: Jadwal Hari Ini & Tugas Aktif -->
                <div class="order-2 grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">

                    <!-- Widget Jadwal Kuliah Hari Ini -->
                    <section class="rounded-2xl bg-white border border-slate-200/80 p-5 sm:p-6 shadow-2xs flex flex-col justify-between gap-4">
                        <div class="space-y-4">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <h2 class="font-display text-base sm:text-lg font-bold text-slate-900">
                                        Jadwal kuliah hari ini
                                    </h2>
                                    <p class="text-xs text-slate-400">
                                        Hari <?= htmlspecialchars($hari_ini_nama, ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                </div>
                                <a href="jadwal_mata_kuliah.php" class="text-xs font-semibold text-brand-600 hover:underline shrink-0">
                                    Lihat jadwal
                                </a>
                            </div>

                            <?php if (!empty($jadwal_hari_ini)): ?>
                                <div class="space-y-2.5">
                                    <?php foreach ($jadwal_hari_ini as $idx => $jdwl): ?>
                                        <?php
                                        $tersembunyi_awal = ($idx >= $batas_awal_widget);
                                        $jam_m = substr((string) ($jdwl['jam_mulai'] ?? '00:00:00'), 0, 5);
                                        $jam_s = substr((string) ($jdwl['jam_selesai'] ?? '00:00:00'), 0, 5);
                                        $kode_mk = trim((string) ($jdwl['kode_mata_kuliah'] ?? ''));
                                        $sks_mk = (int) ($jdwl['sks'] ?? 0);
                                        ?>
                                        <div
                                            data-widget-item="jadwal"
                                            class="<?= $tersembunyi_awal ? 'hidden ' : ''; ?>min-h-[86px] px-3.5 py-2.5 rounded-xl border border-slate-100 bg-slate-50/50 flex items-center justify-between gap-3">
                                            <div class="min-w-0 flex-1 space-y-0.5">
                                                <p class="text-xs font-bold text-brand-700 truncate">
                                                    <?= htmlspecialchars($jam_m . ' – ' . $jam_s, ENT_QUOTES, 'UTF-8'); ?> WITA
                                                </p>
                                                <p class="text-sm font-bold text-slate-900 truncate">
                                                    <?= htmlspecialchars((string) ($jdwl['nama_mata_kuliah'] ?? 'Mata Kuliah'), ENT_QUOTES, 'UTF-8'); ?>
                                                </p>
                                                <p class="text-xs text-slate-500 truncate">
                                                    <?= htmlspecialchars($kode_mk !== '' ? 'Kode: ' . $kode_mk : 'Mata kuliah terjadwal', ENT_QUOTES, 'UTF-8'); ?>
                                                </p>
                                            </div>
                                            <div class="text-right shrink-0">
                                                <span class="inline-block px-2.5 py-1 rounded-lg bg-white border border-slate-200/80 text-slate-700 text-[11px] font-semibold">
                                                    <?= $sks_mk; ?> SKS
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="min-h-[86px] rounded-xl bg-slate-50 border border-slate-100 p-6 flex flex-col items-center justify-center text-center space-y-1">
                                    <p class="text-sm font-semibold text-slate-700">Tidak ada jadwal kuliah hari ini</p>
                                    <p class="text-xs text-slate-400">Cek daftar mata kuliah atau jadwal mingguanmu.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (count($jadwal_hari_ini) > $batas_awal_widget): ?>
                            <div class="pt-1 flex items-center justify-between border-t border-slate-100">
                                <span class="text-[11px] text-slate-400">
                                    Menampilkan sebagian dari <?= count($jadwal_hari_ini); ?> jadwal
                                </span>
                                <button
                                    type="button"
                                    data-toggle-selengkapnya="jadwal"
                                    data-label-buka="Lihat selengkapnya"
                                    data-label-tutup="Tampilkan sedikit"
                                    class="text-xs font-semibold text-brand-600 hover:underline cursor-pointer">
                                    Lihat selengkapnya
                                </button>
                            </div>
                        <?php endif; ?>
                    </section>

                    <!-- Widget Tugas Aktif -->
                    <section class="rounded-2xl bg-white border border-slate-200/80 p-5 sm:p-6 shadow-2xs flex flex-col justify-between gap-4">
                        <div class="space-y-4">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <h2 class="font-display text-base sm:text-lg font-bold text-slate-900">Tugas aktif</h2>
                                    <p class="text-xs text-slate-400">Tenggat terdekat yang perlu diselesaikan.</p>
                                </div>
                                <a href="tugas.php" class="text-xs font-semibold text-brand-600 hover:underline shrink-0">
                                    Semua tugas
                                </a>
                            </div>

                            <?php if (!empty($tugas_aktif)): ?>
                                <div class="space-y-2.5">
                                    <?php $kelompok_tugas_terakhir = null; ?>
                                    <?php foreach ($tugas_aktif as $idx => $tgs): ?>
                                        <?php
                                        $tersembunyi_awal = ($idx >= $batas_awal_widget);
                                        $kelompok_tugas = match ($tgs['status_dl']) {
                                            'terlewat' => 'Tenggat terlewat',
                                            'mendesak' => 'Mendekati tenggat',
                                            default => 'Akan datang',
                                        };
                                        $badge_cls = match ($tgs['status_dl']) {
                                            'terlewat' => 'bg-rose-50 text-rose-700 border-rose-200',
                                            'mendesak' => 'bg-amber-50 text-amber-700 border-amber-200',
                                            default    => 'bg-slate-100 text-slate-600 border-slate-200',
                                        };
                                        ?>
                                        <?php if ($kelompok_tugas !== $kelompok_tugas_terakhir): ?>
                                            <h3 class="pt-2 text-[11px] font-semibold text-slate-500"><?= htmlspecialchars($kelompok_tugas, ENT_QUOTES, 'UTF-8'); ?></h3>
                                            <?php $kelompok_tugas_terakhir = $kelompok_tugas; ?>
                                        <?php endif; ?>
                                        <div
                                            data-widget-item="tugas"
                                            class="<?= $tersembunyi_awal ? 'hidden ' : ''; ?>min-h-[86px] px-3.5 py-2.5 rounded-xl border border-slate-100 bg-slate-50/50 flex items-center justify-between gap-3">
                                            <div class="min-w-0 flex-1 space-y-0.5">
                                                <div class="flex items-center gap-2">
                                                    <span class="text-xs font-bold text-brand-700 truncate">
                                                        <?= htmlspecialchars((string) ($tgs['nama_mata_kuliah'] ?? 'Mata Kuliah'), ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>
                                                    <span class="px-2 py-0.5 rounded-full border text-[10px] font-semibold shrink-0 <?= $badge_cls; ?>">
                                                        <?= htmlspecialchars((string) ($tgs['label_dl'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>
                                                </div>
                                                <p class="text-xs sm:text-sm text-slate-700 font-medium line-clamp-1">
                                                    <?= htmlspecialchars((string) ($tgs['deskripsi_tugas'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                                </p>
                                                <p class="text-[11px] text-slate-400 truncate">
                                                    <?= htmlspecialchars(!empty($tgs['tenggat_waktu']) ? format_waktu_singkat_dasbor((string) $tgs['tenggat_waktu']) : 'Tanpa tenggat waktu', ENT_QUOTES, 'UTF-8'); ?>
                                                </p>
                                            </div>

                                            <form method="POST" action="tugas.php" class="shrink-0">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_tugas_token, ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="aksi" value="selesaikan_tugas">
                                                <input type="hidden" name="id_tugas" value="<?= (int) $tgs['id_tugas']; ?>">
                                                <button
                                                    type="submit"
                                                    title="Tandai selesai"
                                                    class="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white hover:border-emerald-300 hover:bg-emerald-50 text-slate-600 hover:text-emerald-700 text-xs font-semibold transition cursor-pointer">
                                                    Selesai
                                                </button>
                                            </form>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="min-h-[86px] rounded-xl bg-slate-50 border border-slate-100 p-6 flex flex-col items-center justify-center text-center space-y-1">
                                    <p class="text-sm font-semibold text-slate-700">Tidak ada tugas aktif</p>
                                    <p class="text-xs text-slate-400">Semua tugas perkuliahanmu sudah beres.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (count($tugas_aktif) > $batas_awal_widget): ?>
                            <div class="pt-1 flex items-center justify-between border-t border-slate-100">
                                <span class="text-[11px] text-slate-400">
                                    Menampilkan sebagian dari <?= count($tugas_aktif); ?> tugas
                                </span>
                                <button
                                    type="button"
                                    data-toggle-selengkapnya="tugas"
                                    data-label-buka="Lihat selengkapnya"
                                    data-label-tutup="Tampilkan sedikit"
                                    class="text-xs font-semibold text-brand-600 hover:underline cursor-pointer">
                                    Lihat selengkapnya
                                </button>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

                <!-- Grid Bawah: Transaksi Terbaru & Catatan Terbaru -->
                <div class="order-4 grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">

                    <!-- Transaksi Terbaru -->
                    <section class="rounded-2xl bg-white border border-slate-200/80 p-5 sm:p-6 shadow-2xs flex flex-col justify-between gap-4">
                        <div class="space-y-4">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <h2 class="font-display text-base sm:text-lg font-bold text-slate-900">Transaksi terbaru</h2>
                                    <p class="text-xs text-slate-400">Mutasi uang masuk dan keluar terakhir.</p>
                                </div>
                                <a href="transaksi.php" class="text-xs font-semibold text-brand-600 hover:underline shrink-0">
                                    Riwayat lengkap
                                </a>
                            </div>

                            <?php if (!empty($transaksi_terbaru)): ?>
                                <div class="space-y-2.5">
                                    <?php foreach ($transaksi_terbaru as $idx => $trx): ?>
                                        <?php
                                        $tersembunyi_awal = ($idx >= $batas_awal_widget);
                                        $jenis_tr = strtolower(trim((string) ($trx['jenis_transaksi'] ?? 'masuk')));
                                        $is_masuk = in_array($jenis_tr, ['masuk', 'pemasukan', 'saldo_masuk', 'debit'], true);
                                        $nominal_tr = (float) ($trx['nominal'] ?? 0);
                                        ?>
                                        <div
                                            data-widget-item="transaksi"
                                            class="<?= $tersembunyi_awal ? 'hidden ' : ''; ?>min-h-[86px] px-3.5 py-2.5 rounded-xl border border-slate-100 bg-slate-50/50 flex items-center justify-between gap-3">
                                            <div class="flex items-center gap-3 min-w-0 flex-1">
                                                <span class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 <?= $is_masuk ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'; ?>">
                                                    <i class="fa-solid <?= $is_masuk ? 'fa-arrow-down' : 'fa-arrow-up'; ?> text-xs"></i>
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="text-xs sm:text-sm font-semibold text-slate-800 truncate">
                                                        <?= htmlspecialchars((string) ($trx['keterangan'] ?? 'Transaksi'), ENT_QUOTES, 'UTF-8'); ?>
                                                    </p>
                                                    <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                                        <span class="text-[11px] text-slate-400">
                                                            <?= htmlspecialchars((string) ($trx['kategori'] ?? ''), ENT_QUOTES, 'UTF-8'); ?> &middot; <?= htmlspecialchars(format_waktu_singkat_dasbor((string) ($trx['tanggal_transaksi'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>
                                                        </span>
                                                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-semibold">
                                                            <?= htmlspecialchars($trx['sumber_dana'] === 'Tunai / Dompet Fisik' ? 'Tunai' : (string) $trx['sumber_dana'], ENT_QUOTES, 'UTF-8'); ?>
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                            <span class="text-xs sm:text-sm font-bold shrink-0 <?= $is_masuk ? 'text-emerald-600' : 'text-rose-600'; ?>">
                                                <?= ($is_masuk ? '+' : '-') . ' ' . htmlspecialchars(format_rupiah($nominal_tr), ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="min-h-[86px] rounded-xl bg-slate-50 border border-slate-100 p-6 flex flex-col items-center justify-center text-center space-y-1">
                                    <p class="text-sm font-semibold text-slate-700">Belum ada transaksi</p>
                                    <p class="text-xs text-slate-400">Klik tombol Tambah transaksi untuk mulai mencatat.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (count($transaksi_terbaru) > $batas_awal_widget): ?>
                            <div class="pt-1 flex items-center justify-between border-t border-slate-100">
                                <span class="text-[11px] text-slate-400">
                                    Menampilkan sebagian dari <?= count($transaksi_terbaru); ?> transaksi
                                </span>
                                <button
                                    type="button"
                                    data-toggle-selengkapnya="transaksi"
                                    data-label-buka="Lihat selengkapnya"
                                    data-label-tutup="Tampilkan sedikit"
                                    class="text-xs font-semibold text-brand-600 hover:underline cursor-pointer">
                                    Lihat selengkapnya
                                </button>
                            </div>
                        <?php endif; ?>
                    </section>

                    <!-- Catatan Terbaru -->
                    <section class="rounded-2xl bg-white border border-slate-200/80 p-5 sm:p-6 shadow-2xs flex flex-col justify-between gap-4">
                        <div class="space-y-4">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <h2 class="font-display text-base sm:text-lg font-bold text-slate-900">Catatan terbaru</h2>
                                    <p class="text-xs text-slate-400">Materi dan poin penting yang baru diperbarui.</p>
                                </div>
                                <a href="catatan.php" class="text-xs font-semibold text-brand-600 hover:underline shrink-0">
                                    Semua catatan
                                </a>
                            </div>

                            <?php if (!empty($catatan_terbaru)): ?>
                                <div class="space-y-2.5">
                                    <?php foreach ($catatan_terbaru as $idx => $cat): ?>
                                        <?php
                                        $tersembunyi_awal = ($idx >= $batas_awal_widget);
                                        $cuplikan_isi = mb_substr(
                                            preg_replace('/\s+/', ' ', strip_tags((string) ($cat['isi_catatan'] ?? ''))),
                                            0,
                                            90,
                                            'UTF-8'
                                        );
                                        ?>
                                        <a
                                            href="catatan.php?id=<?= (int) $cat['id_catatan']; ?>"
                                            data-widget-item="catatan"
                                            class="<?= $tersembunyi_awal ? 'hidden ' : ''; ?>min-h-[86px] px-3.5 py-2.5 rounded-xl border border-slate-100 bg-slate-50/50 hover:bg-slate-100/70 transition flex flex-col justify-between">
                                            <div class="flex items-center justify-between gap-2">
                                                <p class="text-sm font-bold text-slate-900 truncate">
                                                    <?= htmlspecialchars((string) ($cat['judul_catatan'] ?? 'Catatan'), ENT_QUOTES, 'UTF-8'); ?>
                                                </p>
                                                <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200/80 text-slate-600 text-[10px] font-semibold shrink-0">
                                                    <?= htmlspecialchars((string) ($cat['kategori_catatan'] ?? 'Umum'), ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </div>
                                            <p class="text-xs text-slate-500 line-clamp-1">
                                                <?= htmlspecialchars($cuplikan_isi !== '' ? $cuplikan_isi : 'Tidak ada ringkasan isi catatan.', ENT_QUOTES, 'UTF-8'); ?>
                                            </p>
                                            <p class="text-[11px] text-slate-400 truncate">
                                                <?= htmlspecialchars(format_waktu_singkat_dasbor((string) ($cat['diperbarui_pada'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>
                                            </p>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="min-h-[86px] rounded-xl bg-slate-50 border border-slate-100 p-6 flex flex-col items-center justify-center text-center space-y-2">
                                    <p class="text-sm font-semibold text-slate-700">Belum ada catatan tersimpan</p>
                                    <a href="catatan.php?aksi=tambah" class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-600 hover:underline">
                                        <i class="fa-solid fa-plus text-[10px]"></i>
                                        <span>Tambahkan catatan Anda</span>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (count($catatan_terbaru) > $batas_awal_widget): ?>
                            <div class="pt-1 flex items-center justify-between border-t border-slate-100">
                                <span class="text-[11px] text-slate-400">
                                    Menampilkan sebagian dari <?= count($catatan_terbaru); ?> catatan
                                </span>
                                <button
                                    type="button"
                                    data-toggle-selengkapnya="catatan"
                                    data-label-buka="Lihat selengkapnya"
                                    data-label-tutup="Tampilkan sedikit"
                                    class="text-xs font-semibold text-brand-600 hover:underline cursor-pointer">
                                    Lihat selengkapnya
                                </button>
                            </div>
                        <?php endif; ?>
                    </section>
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

    <nav aria-label="Navigasi cepat" class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 backdrop-blur lg:hidden">
        <div class="grid grid-cols-4 max-w-lg mx-auto px-2 pb-[env(safe-area-inset-bottom)]">
            <a href="dasbor.php" aria-current="page" class="flex flex-col items-center gap-1 py-2 text-brand-700 text-[10px] font-semibold">
                <i class="fa-solid fa-house text-base" aria-hidden="true"></i><span>Beranda</span>
            </a>
            <a href="jadwal_mata_kuliah.php" class="flex flex-col items-center gap-1 py-2 text-slate-500 text-[10px] font-medium">
                <i class="fa-regular fa-calendar text-base" aria-hidden="true"></i><span>Jadwal</span>
            </a>
            <a href="tugas.php" class="flex flex-col items-center gap-1 py-2 text-slate-500 text-[10px] font-medium">
                <i class="fa-regular fa-file-lines text-base" aria-hidden="true"></i><span>Tugas</span>
            </a>
            <a href="transaksi.php" class="flex flex-col items-center gap-1 py-2 text-slate-500 text-[10px] font-medium">
                <i class="fa-solid fa-wallet text-base" aria-hidden="true"></i><span>Transaksi</span>
            </a>
        </div>
    </nav>

    <!-- Modal Tambah Transaksi -->
    <div
        id="modalTambahTransaksi"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalTransaksiTitle">
        <div id="modalTransaksiCard" class="w-full max-w-xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-6 sm:px-7 pt-6 pb-5 border-b border-slate-100 flex items-start justify-between gap-4 shrink-0">
                <div>
                    <h2 id="modalTransaksiTitle" class="font-display text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                        Tambah Transaksi
                    </h2>
                    <p class="text-sm text-slate-400 mt-1">
                        Catat uang masuk atau keluar.
                    </p>
                </div>
                <button
                    type="button"
                    id="closeModalTransaksiBtn"
                    aria-label="Tutup modal"
                    class="w-10 h-10 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <form action="dasbor.php" method="POST" id="formTambahTransaksi" class="flex flex-col overflow-hidden">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="aksi" value="tambah_transaksi">

                <div class="p-6 sm:p-7 space-y-5 overflow-y-auto">
                    <div>
                        <label class="block text-sm font-semibold text-slate-800 mb-2.5">
                            Jenis transaksi <span class="text-rose-500">*</span>
                        </label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <label id="cardJenisMasuk" class="flex items-center justify-between gap-3 px-4 py-3.5 rounded-2xl border border-slate-200 hover:border-brand-300 bg-white cursor-pointer transition select-none">
                                <span class="flex items-center gap-3">
                                    <span class="w-9 h-9 rounded-xl bg-blue-50 text-brand-600 flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-arrow-down text-sm"></i>
                                    </span>
                                    <span class="text-sm font-semibold text-slate-800">Uang masuk</span>
                                </span>
                                <input
                                    type="radio"
                                    name="jenis_transaksi"
                                    value="masuk"
                                    id="radioMasuk"
                                    required
                                    class="w-4 h-4 text-brand-600 border-slate-300 focus:ring-brand-600/20 cursor-pointer">
                            </label>

                            <label id="cardJenisKeluar" class="flex items-center justify-between gap-3 px-4 py-3.5 rounded-2xl border border-slate-200 hover:border-amber-300 bg-white cursor-pointer transition select-none">
                                <span class="flex items-center gap-3">
                                    <span class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-arrow-up text-sm"></i>
                                    </span>
                                    <span class="text-sm font-semibold text-slate-800">Uang keluar</span>
                                </span>
                                <input
                                    type="radio"
                                    name="jenis_transaksi"
                                    value="keluar"
                                    id="radioKeluar"
                                    required
                                    class="w-4 h-4 text-brand-600 border-slate-300 focus:ring-brand-600/20 cursor-pointer">
                            </label>
                        </div>
                    </div>

                    <div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="tanggalTransaksi" class="block text-sm font-semibold text-slate-800 mb-2">
                                    Tanggal
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                        <i class="fa-regular fa-calendar text-sm"></i>
                                    </span>
                                    <input
                                        type="date"
                                        id="tanggalTransaksi"
                                        name="tanggal"
                                        value="<?= htmlspecialchars($tanggal_bawaan, ENT_QUOTES, 'UTF-8'); ?>"
                                        class="w-full pl-10 pr-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                </div>
                            </div>

                            <div>
                                <label for="jamTransaksi" class="block text-sm font-semibold text-slate-800 mb-2">
                                    Jam
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                        <i class="fa-regular fa-clock text-sm"></i>
                                    </span>
                                    <input
                                        type="time"
                                        id="jamTransaksi"
                                        name="jam"
                                        value="<?= htmlspecialchars($jam_bawaan, ENT_QUOTES, 'UTF-8'); ?>"
                                        class="w-full pl-10 pr-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                </div>
                            </div>
                        </div>
                        <p class="text-xs text-slate-400 mt-1.5">
                            Jika tidak diisi, maka sistem akan mengisi secara otomatis
                        </p>
                    </div>

                    <div>
                        <label for="nominalTransaksi" class="block text-sm font-semibold text-slate-800 mb-2">
                            Nominal <span class="text-rose-500">*</span>
                        </label>
                        <div class="flex items-center rounded-xl border border-slate-200 bg-white focus-within:border-brand-600 focus-within:ring-4 focus-within:ring-brand-600/10 transition overflow-hidden">
                            <span class="px-4 py-3 text-sm font-bold text-slate-800 border-r border-slate-200 bg-slate-50/50 select-none">
                                Rp
                            </span>
                            <input
                                type="text"
                                inputmode="numeric"
                                id="nominalTransaksi"
                                name="nominal"
                                required
                                autocomplete="off"
                                placeholder="Masukkan nominal"
                                class="w-full px-4 py-3 text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none bg-transparent">
                        </div>
                        <div class="mt-2 flex flex-wrap gap-2" aria-label="Nominal cepat">
                            <button type="button" data-nominal-cepat="10000" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:border-brand-300 hover:text-brand-700">10rb</button>
                            <button type="button" data-nominal-cepat="20000" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:border-brand-300 hover:text-brand-700">20rb</button>
                            <button type="button" data-nominal-cepat="50000" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:border-brand-300 hover:text-brand-700">50rb</button>
                        </div>
                        <p id="peringatanNominalTransaksi" class="hidden mt-2 px-3.5 py-2.5 rounded-xl border border-amber-200 bg-amber-50 text-xs font-medium text-amber-800" role="alert" aria-live="assertive">
                            Masukkan nominal transaksi lebih dari Rp 0.
                        </p>
                    </div>

                    <div data-category-options>
                        <input type="hidden" name="kategori" value="Pengeluaran" data-category-input>
                        <p class="mb-2 text-sm font-semibold text-slate-800">Kategori pengeluaran</p>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <button type="button" data-category-value="Makan" class="rounded-xl border border-slate-200 p-2.5 text-xs font-semibold text-slate-600 hover:border-brand-300 hover:bg-brand-50"><i class="fa-solid fa-utensils mr-1.5 text-amber-600"></i>Makan</button>
                            <button type="button" data-category-value="Transport" class="rounded-xl border border-slate-200 p-2.5 text-xs font-semibold text-slate-600 hover:border-brand-300 hover:bg-brand-50"><i class="fa-solid fa-bus mr-1.5 text-blue-600"></i>Transport</button>
                            <button type="button" data-category-value="Kos" class="rounded-xl border border-slate-200 p-2.5 text-xs font-semibold text-slate-600 hover:border-brand-300 hover:bg-brand-50"><i class="fa-solid fa-house mr-1.5 text-violet-600"></i>Kos</button>
                            <button type="button" data-category-value="Kuota" class="rounded-xl border border-slate-200 p-2.5 text-xs font-semibold text-slate-600 hover:border-brand-300 hover:bg-brand-50"><i class="fa-solid fa-wifi mr-1.5 text-emerald-600"></i>Kuota</button>
                        </div>
                    </div>

                    <div>
                        <label for="sumberDanaTransaksi" class="block text-sm font-semibold text-slate-800 mb-2">
                            Sumber Dana <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                <!-- <i class="fa-solid fa-building-columns text-sm"></i> -->
                            </span>
                            <input
                                type="search"
                                id="cariSumberDanaTransaksi"
                                autocomplete="off"
                                placeholder="Cari bank atau e-wallet..."
                                aria-label="Cari sumber dana"
                                class="w-full pl-10 pr-4 py-2.5 mb-2 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            <select
                                id="sumberDanaTransaksi"
                                name="sumber_dana"
                                required
                                class="w-full px-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                <option value="">Pilih sumber dana</option>
                                <?php render_opsi_sumber_dana_dasbor($daftar_sumber_dana); ?>
                            </select>
                        </div>
                        <div id="wrapSumberDanaKustom" class="hidden mt-2">
                            <label for="sumberDanaKustom" class="block text-xs font-semibold text-slate-600 mb-1.5">Nama bank / e-wallet</label>
                            <input
                                type="text"
                                id="sumberDanaKustom"
                                name="sumber_dana_kustom"
                                maxlength="100"
                                placeholder="Ketik nama sumber dana"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                        </div>
                    </div>

                    <div>
                        <label for="keteranganTransaksi" class="block text-sm font-semibold text-slate-800 mb-2">
                            Keterangan
                        </label>
                        <div class="relative">
                            <span class="absolute top-3.5 left-3.5 text-slate-400 pointer-events-none">
                                <i class="fa-regular fa-pen-to-square text-sm"></i>
                            </span>
                            <textarea
                                id="keteranganTransaksi"
                                name="keterangan"
                                rows="2"
                                maxlength="255"
                                placeholder="Contoh: Uang saku bulanan, beli fotokopi materi, makan siang..."
                                class="w-full pl-10 pr-4 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition resize-none"></textarea>
                        </div>
                    </div>
                </div>

                <div class="px-6 sm:px-7 py-4 border-t border-slate-100 bg-slate-50/40 flex items-center justify-between gap-3 shrink-0">
                    <span class="text-xs text-slate-400">* Wajib diisi</span>
                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            id="batalModalTransaksiBtn"
                            class="px-5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-sm font-semibold text-slate-800 transition cursor-pointer">
                            Batal
                        </button>
                        <button
                            type="submit"
                            data-loading-text="Menyimpan..."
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
        const sidebar = document.getElementById('sidebar');
        const sidebarOverlay = document.getElementById('sidebarOverlay');
        const openSidebarBtn = document.getElementById('openSidebarBtn');
        const closeSidebarBtn = document.getElementById('closeSidebarBtn');

        document.addEventListener('click', (event) => {
            const target = event.target;
            const tombolBuka = target instanceof Element ?
                target.closest('#openModalTransaksiBtn, [data-open-modal-transaksi]') : null;
            if (!tombolBuka) return;

            event.preventDefault();
            const modal = document.getElementById('modalTambahTransaksi');
            if (!modal) {
                console.error('Modal tambah transaksi tidak ditemukan.');
                return;
            }

            try {
                if (typeof window.openModalTransaksi === 'function') {
                    window.openModalTransaksi();
                }
            } catch (error) {
                console.error('Gagal menjalankan inisialisasi modal transaksi.', error);
            }
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        });

        function openSidebar() {
            sidebar?.classList.remove('-translate-x-full');
            sidebarOverlay?.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function closeSidebar() {
            sidebar?.classList.add('-translate-x-full');
            sidebarOverlay?.classList.add('hidden');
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

        // Toggle "Lihat selengkapnya" pada widget Tugas, Jadwal, Transaksi, dan Catatan
        const BATAS_AWAL_ITEM = <?= (int) $batas_awal_widget; ?>;
        document.querySelectorAll('[data-toggle-selengkapnya]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const namaWidget = btn.getAttribute('data-toggle-selengkapnya');
                if (!namaWidget) return;
                const items = Array.from(document.querySelectorAll(`[data-widget-item="${namaWidget}"]`));
                const sedangTerbuka = btn.getAttribute('data-terbuka') === '1';
                const bukaBerikutnya = !sedangTerbuka;

                items.forEach((el, idx) => {
                    if (idx >= BATAS_AWAL_ITEM) {
                        el.classList.toggle('hidden', !bukaBerikutnya);
                    }
                });

                btn.setAttribute('data-terbuka', bukaBerikutnya ? '1' : '0');
                const labelBuka = btn.getAttribute('data-label-buka') || 'Lihat selengkapnya';
                const labelTutup = btn.getAttribute('data-label-tutup') || 'Tampilkan sedikit';
                btn.textContent = bukaBerikutnya ? labelTutup : labelBuka;
            });
        });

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

        // Kontrol Modal Tambah Transaksi
        const modalTransaksi = document.getElementById('modalTambahTransaksi');
        const closeModalTransaksiBtn = document.getElementById('closeModalTransaksiBtn');
        const batalModalTransaksiBtn = document.getElementById('batalModalTransaksiBtn');
        const formTambahTransaksi = document.getElementById('formTambahTransaksi');
        const radioMasuk = document.getElementById('radioMasuk');
        const radioKeluar = document.getElementById('radioKeluar');
        const cardJenisMasuk = document.getElementById('cardJenisMasuk');
        const cardJenisKeluar = document.getElementById('cardJenisKeluar');
        const nominalInput = document.getElementById('nominalTransaksi');
        const tanggalInput = document.getElementById('tanggalTransaksi');
        const jamInput = document.getElementById('jamTransaksi');
        const cariSumberDanaInput = document.getElementById('cariSumberDanaTransaksi');
        const sumberDanaSelect = document.getElementById('sumberDanaTransaksi');
        const sumberDanaKustomInput = document.getElementById('sumberDanaKustom');
        const sumberDanaKustomWrap = document.getElementById('wrapSumberDanaKustom');

        let tanggalDiubahManual = false;
        let jamDiubahManual = false;

        tanggalInput?.addEventListener('input', () => {
            tanggalDiubahManual = tanggalInput.value.trim() !== '';
        });

        jamInput?.addEventListener('input', () => {
            jamDiubahManual = jamInput.value.trim() !== '';
        });

        function sinkronWaktuSekarang() {
            const sekarang = new Date();
            const tahun = sekarang.getFullYear();
            const bulan = String(sekarang.getMonth() + 1).padStart(2, '0');
            const hari = String(sekarang.getDate()).padStart(2, '0');
            const jam = String(sekarang.getHours()).padStart(2, '0');
            const menit = String(sekarang.getMinutes()).padStart(2, '0');

            if (tanggalInput && (!tanggalDiubahManual || tanggalInput.value.trim() === '')) {
                tanggalInput.value = `${tahun}-${bulan}-${hari}`;
            }
            if (jamInput && (!jamDiubahManual || jamInput.value.trim() === '')) {
                jamInput.value = `${jam}:${menit}`;
            }
        }

        function updateJenisCardState() {
            const isMasuk = radioMasuk?.checked;
            const isKeluar = radioKeluar?.checked;

            cardJenisMasuk?.classList.toggle('border-brand-600', Boolean(isMasuk));
            cardJenisMasuk?.classList.toggle('bg-brand-50/40', Boolean(isMasuk));

            cardJenisKeluar?.classList.toggle('border-brand-600', Boolean(isKeluar));
            cardJenisKeluar?.classList.toggle('bg-brand-50/40', Boolean(isKeluar));
        }

        function aturSumberDana(sumber) {
            if (!sumberDanaSelect || !sumberDanaKustomInput) return;
            const adaDiDaftar = Array.from(sumberDanaSelect.options).some((option) => option.value === sumber);
            sumberDanaSelect.value = adaDiDaftar ? sumber : '__custom__';
            const kustomAktif = sumberDanaSelect.value === '__custom__';
            sumberDanaKustomInput.value = kustomAktif ? sumber : '';
            sumberDanaKustomInput.required = kustomAktif;
            sumberDanaKustomWrap?.classList.toggle('hidden', !kustomAktif);
        }

        function filterOpsiSumberDana() {
            if (!cariSumberDanaInput || !sumberDanaSelect) return;
            const kataKunci = cariSumberDanaInput.value.trim().toLocaleLowerCase('id');
            Array.from(sumberDanaSelect.options).forEach((option) => {
                option.hidden = Boolean(option.value && option.value !== '__custom__' &&
                    !option.textContent.toLocaleLowerCase('id').includes(kataKunci));
            });
            Array.from(sumberDanaSelect.querySelectorAll('optgroup')).forEach((grup) => {
                grup.hidden = !Array.from(grup.options).some((option) => !option.hidden);
            });
        }

        cariSumberDanaInput?.addEventListener('input', filterOpsiSumberDana);
        sumberDanaSelect?.addEventListener('change', () => {
            const kustomAktif = sumberDanaSelect.value === '__custom__';
            if (sumberDanaKustomInput) {
                sumberDanaKustomInput.required = kustomAktif;
                if (!kustomAktif) sumberDanaKustomInput.value = '';
            }
            sumberDanaKustomWrap?.classList.toggle('hidden', !kustomAktif);
        });

        function openModalTransaksi() {
            sinkronWaktuSekarang();
            aturSumberDana('Tunai / Dompet Fisik');
            if (cariSumberDanaInput) cariSumberDanaInput.value = '';
            filterOpsiSumberDana();
            updateJenisCardState();
            modalTransaksi?.classList.remove('hidden');
            modalTransaksi?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function closeModalTransaksi() {
            modalTransaksi?.classList.add('hidden');
            modalTransaksi?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
            formTambahTransaksi?.reset();
            tanggalDiubahManual = false;
            jamDiubahManual = false;
            if (cariSumberDanaInput) cariSumberDanaInput.value = '';
            aturSumberDana('Tunai / Dompet Fisik');
            filterOpsiSumberDana();
            updateJenisCardState();
        }

        closeModalTransaksiBtn?.addEventListener('click', closeModalTransaksi);
        batalModalTransaksiBtn?.addEventListener('click', closeModalTransaksi);

        modalTransaksi?.addEventListener('click', (e) => {
            if (e.target === modalTransaksi) {
                closeModalTransaksi();
            }
        });

        radioMasuk?.addEventListener('change', updateJenisCardState);
        radioKeluar?.addEventListener('change', updateJenisCardState);

        nominalInput?.addEventListener('input', () => {
            const angkaBersih = nominalInput.value.replace(/[^0-9]/g, '');
            if (angkaBersih === '') {
                nominalInput.value = '';
                return;
            }
            nominalInput.value = Number(angkaBersih).toLocaleString('id-ID');
            if (Number(angkaBersih) > 0) {
                document.getElementById('peringatanNominalTransaksi')?.classList.add('hidden');
            }
        });

        document.getElementById('formTambahTransaksi')?.addEventListener('submit', (e) => {
            const nominal = Number((nominalInput?.value || '').replace(/[^0-9]/g, ''));
            if (!Number.isFinite(nominal) || nominal <= 0) {
                e.preventDefault();
                document.getElementById('peringatanNominalTransaksi')?.classList.remove('hidden');
                nominalInput?.focus();
            }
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
                else if (modalTransaksi && !modalTransaksi.classList.contains('hidden')) closeModalTransaksi();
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
    </script>
    <?php require __DIR__ . '/komponen_ux.php'; ?>
</body>

</html>