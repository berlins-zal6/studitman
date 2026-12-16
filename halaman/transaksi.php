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
if (empty($_SESSION['csrf_transaksi_token'])) {
    $_SESSION['csrf_transaksi_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_transaksi_token'];
$pesan_alert = '';
$tipe_alert  = 'info';
$csrf_post_valid = true;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $token_post = $_POST['csrf_token'] ?? '';
    $csrf_post_valid = is_string($token_post) && hash_equals($csrf_token, $token_post);
    if (!$csrf_post_valid) {
        $pesan_alert = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
        $tipe_alert  = 'error';
    }
}

function normalisasi_posisi_foto_trx(?string $pos_str): string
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

function normalisasi_zoom_foto_trx(float|int|string $zoom_val): float
{
    $z = (float) $zoom_val;
    if ($z < 1.0 || $z > 3.0) {
        return 1.0;
    }
    return round($z, 2);
}

function normalisasi_tanggal_input(string $tgl, string $fallback_tgl): string
{
    $tgl = trim($tgl);
    if ($tgl !== '' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tgl, $bagian)) {
        if (checkdate((int) $bagian[2], (int) $bagian[3], (int) $bagian[1])) {
            return $tgl;
        }
    }
    return $fallback_tgl;
}

function normalisasi_jam_input(string $jam, string $fallback_jam): string
{
    $jam = trim($jam);
    if ($jam !== '') {
        if (
            preg_match('/^(\d{2}):(\d{2})$/', $jam, $bagian) &&
            (int) $bagian[1] <= 23 && (int) $bagian[2] <= 59
        ) {
            return $jam . ':00';
        }
        if (
            preg_match('/^(\d{2}):(\d{2}):(\d{2})$/', $jam, $bagian) &&
            (int) $bagian[1] <= 23 && (int) $bagian[2] <= 59 && (int) $bagian[3] <= 59
        ) {
            return $jam;
        }
    }
    return $fallback_jam;
}

function ambil_semua_baris_stmt_transaksi(mysqli_stmt $stmt, string $konteks): array
{
    $baris = [];
    if (!mysqli_stmt_execute($stmt)) {
        error_log('Query transaksi gagal (' . $konteks . '): ' . mysqli_stmt_error($stmt));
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
        error_log('Query transaksi tidak mengembalikan mysqli_result (' . $konteks . '): ' . mysqli_stmt_error($stmt));
    }

    mysqli_stmt_close($stmt);
    return $baris;
}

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

function validasi_sumber_dana_transaksi(string $pilihan, string $kustom, array $daftar_valid): ?string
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

function render_opsi_sumber_dana_transaksi(array $daftar_sumber): void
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

$label_sumber_dana = static function (string $sumber): string {
    return $sumber === 'Tunai / Dompet Fisik' ? 'Tunai' : $sumber;
};

// CREATE: Proses simpan transaksi baru dari modal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $csrf_post_valid && ($_POST['aksi'] ?? '') === 'tambah_transaksi') {
    $jenis_raw      = strtolower(trim((string) ($_POST['jenis_transaksi'] ?? '')));
    $tgl_perangkat = normalisasi_tanggal_input((string) ($_POST['tanggal_perangkat'] ?? ''), date('Y-m-d'));
    $jam_perangkat = normalisasi_jam_input((string) ($_POST['jam_perangkat'] ?? ''), date('H:i:s'));

    $tanggal     = normalisasi_tanggal_input((string) ($_POST['tanggal'] ?? ''), $tgl_perangkat);
    $jam         = normalisasi_jam_input((string) ($_POST['jam'] ?? ''), $jam_perangkat);
    $nominal_raw = preg_replace('/[^0-9]/', '', (string) ($_POST['nominal'] ?? ''));
    $nominal     = (float) $nominal_raw;
    $keterangan  = mb_substr(trim((string) ($_POST['keterangan'] ?? '')), 0, 255, 'UTF-8');
    $kategori_input = is_string($_POST['kategori'] ?? null) ? trim($_POST['kategori']) : '';
    $sumber_pilihan_post = $_POST['sumber_dana'] ?? '';
    $sumber_kustom_post = $_POST['sumber_dana_kustom'] ?? '';
    $sumber_dana = validasi_sumber_dana_transaksi(
        is_string($sumber_pilihan_post) ? $sumber_pilihan_post : '',
        is_string($sumber_kustom_post) ? $sumber_kustom_post : '',
        $sumber_dana_valid
    );

    $jenis_valid = in_array($jenis_raw, ['masuk', 'keluar'], true) ? $jenis_raw : '';

    if ($jenis_valid === '' || $nominal <= 0 || $sumber_dana === null) {
        $pesan_alert = 'Mohon lengkapi jenis, nominal, dan sumber dana dengan benar.';
        $tipe_alert  = 'warning';
    } else {
        $tanggal_transaksi = $tanggal . ' ' . $jam;
        $kategori_default  = $jenis_valid === 'masuk'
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
                header("Location: transaksi.php?status_trx=ditambah");
                exit;
            }
            error_log('Gagal menyimpan transaksi: ' . mysqli_stmt_error($stmt_ins));
            mysqli_stmt_close($stmt_ins);
        } else {
            error_log('Gagal menyiapkan INSERT transaksi: ' . mysqli_error($koneksi));
        }

        $pesan_alert = 'Gagal menyimpan transaksi ke database.';
        $tipe_alert  = 'error';
    }
}

// UPDATE: Proses edit transaksi milik pengguna aktif
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $csrf_post_valid && ($_POST['aksi'] ?? '') === 'edit_transaksi') {
    $id_transaksi   = (int) ($_POST['id_transaksi'] ?? 0);
    $jenis_raw      = strtolower(trim((string) ($_POST['jenis_transaksi'] ?? '')));
    $tgl_perangkat = normalisasi_tanggal_input((string) ($_POST['tanggal_perangkat'] ?? ''), date('Y-m-d'));
    $jam_perangkat = normalisasi_jam_input((string) ($_POST['jam_perangkat'] ?? ''), date('H:i:s'));

    $tanggal     = normalisasi_tanggal_input((string) ($_POST['tanggal'] ?? ''), $tgl_perangkat);
    $jam         = normalisasi_jam_input((string) ($_POST['jam'] ?? ''), $jam_perangkat);
    $nominal_raw = preg_replace('/[^0-9]/', '', (string) ($_POST['nominal'] ?? ''));
    $nominal     = (float) $nominal_raw;
    $keterangan  = mb_substr(trim((string) ($_POST['keterangan'] ?? '')), 0, 255, 'UTF-8');
    $kategori_input = is_string($_POST['kategori'] ?? null) ? trim($_POST['kategori']) : '';
    $sumber_pilihan_post = $_POST['sumber_dana'] ?? '';
    $sumber_kustom_post = $_POST['sumber_dana_kustom'] ?? '';
    $sumber_dana = validasi_sumber_dana_transaksi(
        is_string($sumber_pilihan_post) ? $sumber_pilihan_post : '',
        is_string($sumber_kustom_post) ? $sumber_kustom_post : '',
        $sumber_dana_valid
    );

    $jenis_valid = in_array($jenis_raw, ['masuk', 'keluar'], true) ? $jenis_raw : '';

    if ($id_transaksi <= 0 || $jenis_valid === '' || $nominal <= 0 || $sumber_dana === null) {
        $pesan_alert = 'Data perubahan transaksi tidak valid. Pastikan jenis, nominal, dan sumber dana sudah diisi.';
        $tipe_alert  = 'warning';
    } else {
        $tanggal_transaksi = $tanggal . ' ' . $jam;
        $kategori_default  = $jenis_valid === 'masuk'
            ? 'Pemasukan'
            : (in_array($kategori_input, ['Makan', 'Transport', 'Kos', 'Kuota'], true) ? $kategori_input : 'Pengeluaran');
        if ($kategori_input === '') {
            $stmt_kategori_lama = mysqli_prepare(
                $koneksi,
                "SELECT jenis_transaksi, kategori FROM transaksi WHERE id_transaksi = ? AND id_pengguna = ? LIMIT 1"
            );
            if ($stmt_kategori_lama) {
                mysqli_stmt_bind_param($stmt_kategori_lama, 'ii', $id_transaksi, $id_pengguna);
                if (mysqli_stmt_execute($stmt_kategori_lama)) {
                    $hasil_kategori_lama = mysqli_stmt_get_result($stmt_kategori_lama);
                    $baris_kategori_lama = $hasil_kategori_lama instanceof mysqli_result ? mysqli_fetch_assoc($hasil_kategori_lama) : null;
                    if ($hasil_kategori_lama instanceof mysqli_result) {
                        mysqli_free_result($hasil_kategori_lama);
                    }
                    if (
                        is_array($baris_kategori_lama)
                        && strtolower(trim((string) $baris_kategori_lama['jenis_transaksi'])) === $jenis_valid
                    ) {
                        $kategori_lama = trim((string) ($baris_kategori_lama['kategori'] ?? ''));
                        if ($kategori_lama !== '' && !in_array($kategori_lama, ['Transfer Masuk', 'Transfer Keluar'], true)) {
                            $kategori_default = $kategori_lama;
                        }
                    }
                } else {
                    error_log('Gagal mempertahankan kategori transaksi: ' . mysqli_stmt_error($stmt_kategori_lama));
                }
                mysqli_stmt_close($stmt_kategori_lama);
            } else {
                error_log('Gagal menyiapkan pembacaan kategori transaksi: ' . mysqli_error($koneksi));
            }
        }
        $keterangan_simpan = $keterangan !== ''
            ? $keterangan
            : ($jenis_valid === 'masuk' ? 'Catat uang masuk' : 'Catat uang keluar');

        $stmt_upd = mysqli_prepare(
            $koneksi,
            "UPDATE transaksi
             SET jenis_transaksi = ?, kategori = ?, nominal = ?, keterangan = ?, tanggal_transaksi = ?, sumber_dana = ?
             WHERE id_transaksi = ? AND id_pengguna = ?"
        );
        if ($stmt_upd) {
            mysqli_stmt_bind_param(
                $stmt_upd,
                'ssdsssii',
                $jenis_valid,
                $kategori_default,
                $nominal,
                $keterangan_simpan,
                $tanggal_transaksi,
                $sumber_dana,
                $id_transaksi,
                $id_pengguna
            );
            if (mysqli_stmt_execute($stmt_upd)) {
                mysqli_stmt_close($stmt_upd);
                header("Location: transaksi.php?status_trx=diperbarui");
                exit;
            }
            error_log('Gagal memperbarui transaksi: ' . mysqli_stmt_error($stmt_upd));
            mysqli_stmt_close($stmt_upd);
        } else {
            error_log('Gagal menyiapkan UPDATE transaksi: ' . mysqli_error($koneksi));
        }

        $pesan_alert = 'Gagal memperbarui transaksi di database.';
        $tipe_alert  = 'error';
    }
}

// DELETE: Proses hapus transaksi milik pengguna aktif
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $csrf_post_valid && ($_POST['aksi'] ?? '') === 'hapus_transaksi') {
    $id_transaksi = (int) ($_POST['id_transaksi'] ?? 0);

    if ($id_transaksi <= 0) {
        $pesan_alert = 'ID transaksi tidak valid untuk dihapus.';
        $tipe_alert  = 'warning';
    } else {
        $stmt_del = mysqli_prepare(
            $koneksi,
            "DELETE FROM transaksi WHERE id_transaksi = ? AND id_pengguna = ?"
        );
        if ($stmt_del) {
            mysqli_stmt_bind_param($stmt_del, 'ii', $id_transaksi, $id_pengguna);
            if (mysqli_stmt_execute($stmt_del)) {
                $terhapus = mysqli_stmt_affected_rows($stmt_del);
                mysqli_stmt_close($stmt_del);
                if ($terhapus > 0) {
                    header("Location: transaksi.php?status_trx=dihapus");
                    exit;
                }
                $pesan_alert = 'Transaksi tidak ditemukan atau sudah dihapus.';
                $tipe_alert  = 'warning';
            } else {
                error_log('Gagal menghapus transaksi: ' . mysqli_stmt_error($stmt_del));
                mysqli_stmt_close($stmt_del);
                $pesan_alert = 'Gagal menghapus transaksi dari database.';
                $tipe_alert  = 'error';
            }
        } else {
            error_log('Gagal menyiapkan DELETE transaksi: ' . mysqli_error($koneksi));
            $pesan_alert = 'Gagal menghapus transaksi dari database.';
            $tipe_alert  = 'error';
        }
    }
}

// TRANSFER: Pindahkan saldo antar sumber dana sebagai dua transaksi berpasangan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $csrf_post_valid && ($_POST['aksi'] ?? '') === 'pindah_saldo') {
    $asal_pilihan = $_POST['sumber_dana_asal'] ?? '';
    $asal_kustom = $_POST['sumber_dana_asal_kustom'] ?? '';
    $tujuan_pilihan = $_POST['sumber_dana_tujuan'] ?? '';
    $tujuan_kustom = $_POST['sumber_dana_tujuan_kustom'] ?? '';
    $sumber_dana_asal = validasi_sumber_dana_transaksi(
        is_string($asal_pilihan) ? $asal_pilihan : '',
        is_string($asal_kustom) ? $asal_kustom : '',
        $sumber_dana_valid
    );
    $sumber_dana_tujuan = validasi_sumber_dana_transaksi(
        is_string($tujuan_pilihan) ? $tujuan_pilihan : '',
        is_string($tujuan_kustom) ? $tujuan_kustom : '',
        $sumber_dana_valid
    );
    $nominal_input = is_string($_POST['nominal'] ?? null) ? trim($_POST['nominal']) : '';
    $nominal_format_valid = $nominal_input !== '' && preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:\.[0-9]{3})+)$/D', $nominal_input) === 1;
    $nominal_raw = preg_replace('/[^0-9]/', '', $nominal_input);
    $nominal_transfer = (float) $nominal_raw;
    $tanggal_perangkat = normalisasi_tanggal_input(
        is_string($_POST['tanggal_perangkat'] ?? null) ? $_POST['tanggal_perangkat'] : '',
        date('Y-m-d')
    );
    $jam_perangkat = normalisasi_jam_input(
        is_string($_POST['jam_perangkat'] ?? null) ? $_POST['jam_perangkat'] : '',
        date('H:i:s')
    );
    $tanggal_transfer = normalisasi_tanggal_input(
        is_string($_POST['tanggal'] ?? null) ? $_POST['tanggal'] : '',
        $tanggal_perangkat
    );
    $jam_transfer = normalisasi_jam_input(
        is_string($_POST['jam'] ?? null) ? $_POST['jam'] : '',
        $jam_perangkat
    );
    $catatan_transfer = mb_substr(
        trim(is_string($_POST['keterangan'] ?? null) ? $_POST['keterangan'] : ''),
        0,
        255,
        'UTF-8'
    );

    if ($sumber_dana_asal === null || $sumber_dana_tujuan === null || !$nominal_format_valid || $nominal_transfer <= 0) {
        $pesan_alert = 'Pilih sumber dana asal dan tujuan, lalu masukkan nominal lebih dari Rp 0.';
        $tipe_alert = 'warning';
    } elseif (mb_strtolower($sumber_dana_asal, 'UTF-8') === mb_strtolower($sumber_dana_tujuan, 'UTF-8')) {
        $pesan_alert = 'Sumber dana asal dan tujuan tidak boleh sama.';
        $tipe_alert = 'warning';
    } else {
        try {
            $stmt_saldo_asal = mysqli_prepare(
                $koneksi,
                "SELECT COALESCE(SUM(
                    CASE
                        WHEN LOWER(TRIM(jenis_transaksi)) IN ('masuk', 'pemasukan', 'saldo_masuk', 'debit') THEN nominal
                        ELSE -nominal
                    END
                 ), 0) AS saldo
                 FROM transaksi
                 WHERE id_pengguna = ?
                   AND COALESCE(NULLIF(TRIM(sumber_dana), ''), 'Tunai / Dompet Fisik') = ?"
            );
        } catch (mysqli_sql_exception $error) {
            error_log('Gagal menyiapkan query saldo transfer: ' . $error->getMessage());
            $stmt_saldo_asal = false;
        }

        if (!$stmt_saldo_asal) {
            error_log('Gagal menyiapkan query saldo transfer: ' . mysqli_error($koneksi));
            $pesan_alert = 'Saldo sumber dana asal tidak dapat diperiksa. Silakan coba kembali.';
            $tipe_alert = 'error';
        } else {
            try {
                mysqli_stmt_bind_param($stmt_saldo_asal, 'is', $id_pengguna, $sumber_dana_asal);
                $baris_saldo_asal = ambil_semua_baris_stmt_transaksi($stmt_saldo_asal, 'saldo sumber dana transfer');
            } catch (mysqli_sql_exception $error) {
                error_log('Gagal membaca saldo sumber dana transfer: ' . $error->getMessage());
                mysqli_stmt_close($stmt_saldo_asal);
                $baris_saldo_asal = [];
            }

            if ($baris_saldo_asal === []) {
                $pesan_alert = 'Saldo sumber dana asal tidak dapat diperiksa. Silakan coba kembali.';
                $tipe_alert = 'error';
            } else {
                $saldo_asal = (float) ($baris_saldo_asal[0]['saldo'] ?? 0);
                if ($saldo_asal < $nominal_transfer) {
                    $pesan_alert = 'Saldo ' . $sumber_dana_asal . ' tidak mencukupi. Saldo tersedia: ' . format_rupiah($saldo_asal) . '.';
                    $tipe_alert = 'warning';
                } else {
                    $tanggal_transaksi = $tanggal_transfer . ' ' . $jam_transfer;
                    $keterangan_keluar = 'Pindah saldo ke ' . $sumber_dana_tujuan;
                    $keterangan_masuk = 'Pindah saldo dari ' . $sumber_dana_asal;
                    if ($catatan_transfer !== '') {
                        $keterangan_keluar .= ' - ' . $catatan_transfer;
                        $keterangan_masuk .= ' - ' . $catatan_transfer;
                    }
                    $keterangan_keluar = mb_substr($keterangan_keluar, 0, 255, 'UTF-8');
                    $keterangan_masuk = mb_substr($keterangan_masuk, 0, 255, 'UTF-8');
                    $transfer_dimulai = false;

                    try {
                        if (!mysqli_begin_transaction($koneksi)) {
                            throw new RuntimeException('Gagal memulai transaksi database: ' . mysqli_error($koneksi));
                        }
                        $transfer_dimulai = true;

                        $stmt_transfer_keluar = mysqli_prepare(
                            $koneksi,
                            "INSERT INTO transaksi (id_pengguna, jenis_transaksi, kategori, nominal, keterangan, tanggal_transaksi, sumber_dana)
                             VALUES (?, 'keluar', 'Transfer Keluar', ?, ?, ?, ?)"
                        );
                        if (!$stmt_transfer_keluar) {
                            throw new RuntimeException('Gagal menyiapkan transaksi keluar: ' . mysqli_error($koneksi));
                        }
                        try {
                            if (!mysqli_stmt_bind_param(
                                $stmt_transfer_keluar,
                                'idsss',
                                $id_pengguna,
                                $nominal_transfer,
                                $keterangan_keluar,
                                $tanggal_transaksi,
                                $sumber_dana_asal
                            )) {
                                throw new RuntimeException('Gagal mengikat parameter transaksi keluar: ' . mysqli_stmt_error($stmt_transfer_keluar));
                            }
                            if (!mysqli_stmt_execute($stmt_transfer_keluar)) {
                                throw new RuntimeException('Gagal menyimpan transaksi keluar: ' . mysqli_stmt_error($stmt_transfer_keluar));
                            }
                        } finally {
                            mysqli_stmt_close($stmt_transfer_keluar);
                        }

                        $stmt_transfer_masuk = mysqli_prepare(
                            $koneksi,
                            "INSERT INTO transaksi (id_pengguna, jenis_transaksi, kategori, nominal, keterangan, tanggal_transaksi, sumber_dana)
                             VALUES (?, 'masuk', 'Transfer Masuk', ?, ?, ?, ?)"
                        );
                        if (!$stmt_transfer_masuk) {
                            throw new RuntimeException('Gagal menyiapkan transaksi masuk: ' . mysqli_error($koneksi));
                        }
                        try {
                            if (!mysqli_stmt_bind_param(
                                $stmt_transfer_masuk,
                                'idsss',
                                $id_pengguna,
                                $nominal_transfer,
                                $keterangan_masuk,
                                $tanggal_transaksi,
                                $sumber_dana_tujuan
                            )) {
                                throw new RuntimeException('Gagal mengikat parameter transaksi masuk: ' . mysqli_stmt_error($stmt_transfer_masuk));
                            }
                            if (!mysqli_stmt_execute($stmt_transfer_masuk)) {
                                throw new RuntimeException('Gagal menyimpan transaksi masuk: ' . mysqli_stmt_error($stmt_transfer_masuk));
                            }
                        } finally {
                            mysqli_stmt_close($stmt_transfer_masuk);
                        }

                        if (!mysqli_commit($koneksi)) {
                            throw new RuntimeException('Gagal menyelesaikan transaksi transfer: ' . mysqli_error($koneksi));
                        }
                        $transfer_dimulai = false;
                        header('Location: transaksi.php?status_trx=dipindah');
                        exit;
                    } catch (RuntimeException $error) {
                        if ($transfer_dimulai) {
                            try {
                                mysqli_rollback($koneksi);
                            } catch (mysqli_sql_exception $rollback_error) {
                                error_log('Rollback transfer gagal: ' . $rollback_error->getMessage());
                            }
                        }
                        error_log('Transfer saldo gagal: ' . $error->getMessage());
                        $pesan_alert = 'Pindah saldo gagal disimpan. Tidak ada transaksi yang diubah.';
                        $tipe_alert = 'error';
                    }
                }
            }
        }
    }
}

if (isset($_GET['status_trx'])) {
    $status_trx = $_GET['status_trx'];
    if ($status_trx === 'ditambah' || $status_trx === 'berhasil') {
        $pesan_alert = 'Transaksi baru berhasil disimpan dan saldo telah diperbarui.';
        $tipe_alert  = 'success';
    } elseif ($status_trx === 'diperbarui') {
        $pesan_alert = 'Perubahan transaksi berhasil disimpan dan saldo telah diperbarui.';
        $tipe_alert  = 'success';
    } elseif ($status_trx === 'dihapus') {
        $pesan_alert = 'Transaksi berhasil dihapus dan saldo telah diperbarui.';
        $tipe_alert  = 'success';
    } elseif ($status_trx === 'dipindah') {
        $pesan_alert = 'Saldo berhasil dipindahkan dari sumber dana asal ke tujuan.';
        $tipe_alert  = 'success';
    }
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
    $row_user = ambil_semua_baris_stmt_transaksi($stmt_user, 'profil pengguna')[0] ?? null;

    if ($row_user) {
        $nama_lengkap     = $row_user['nama_lengkap'] ?: $nama_lengkap;
        $nama_panggilan   = $row_user['nama_panggilan'] ?: $nama_panggilan;
        $info_kontak      = $row_user['email'] ?: $info_kontak;
        $gambar_profil_db = trim((string) ($row_user['gambar_profil'] ?? 'default.png'));
    }
} else {
    error_log('Gagal menyiapkan query profil transaksi: ' . mysqli_error($koneksi));
}

$posisi_foto = normalisasi_posisi_foto_trx((string) ($_SESSION['foto_profil_pos_' . $id_pengguna] ?? '50% 50%'));
$zoom_foto   = normalisasi_zoom_foto_trx($_SESSION['foto_profil_zoom_' . $id_pengguna] ?? 1.0);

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

// READ Riwayat Transaksi & Hitung Saldo
$total_masuk      = 0.0;
$total_keluar     = 0.0;
$daftar_transaksi = [];
$daftar_tahun     = [date('Y')];
$saldo_per_sumber_dana = [];
$sumber_dana_terpakai = [];

function format_rupiah(float $angka): string
{
    $negatif = $angka < 0 ? '-' : '';
    return 'Rp ' . $negatif . number_format(abs($angka), 0, ',', '.');
}

function format_tanggal_waktu_id(?string $datetime_str): string
{
    if (!$datetime_str) {
        return '-';
    }
    $ts = strtotime($datetime_str);
    if ($ts === false) {
        return $datetime_str;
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
    $jam = date('H:i', $ts);
    return "{$tgl} {$bln} {$thn}, {$jam}";
}

$stmt_list = mysqli_prepare(
    $koneksi,
    "SELECT id_transaksi, jenis_transaksi, kategori, nominal, keterangan, tanggal_transaksi, sumber_dana
     FROM transaksi
     WHERE id_pengguna = ?
     ORDER BY tanggal_transaksi DESC, id_transaksi DESC"
);
if ($stmt_list) {
    mysqli_stmt_bind_param($stmt_list, 'i', $id_pengguna);
    foreach (ambil_semua_baris_stmt_transaksi($stmt_list, 'riwayat transaksi') as $row) {
        $jenis_raw = strtolower(trim((string) ($row['jenis_transaksi'] ?? '')));
        $nilai     = (float) ($row['nominal'] ?? 0);
        $sumber_dana = trim((string) ($row['sumber_dana'] ?? ''));
        if ($sumber_dana === '') {
            $sumber_dana = 'Tunai / Dompet Fisik';
        }

        $kategori_transaksi = trim((string) ($row['kategori'] ?? ''));
        $is_transfer = in_array($kategori_transaksi, ['Transfer Keluar', 'Transfer Masuk'], true);

        if (in_array($jenis_raw, ['masuk', 'pemasukan', 'saldo_masuk', 'debit'], true)) {
            $jenis_norm = 'masuk';
            if (!$is_transfer) {
                $total_masuk += $nilai;
            }
            $saldo_per_sumber_dana[$sumber_dana] = ($saldo_per_sumber_dana[$sumber_dana] ?? 0) + $nilai;
        } else {
            $jenis_norm = 'keluar';
            if (!$is_transfer) {
                $total_keluar += $nilai;
            }
            $saldo_per_sumber_dana[$sumber_dana] = ($saldo_per_sumber_dana[$sumber_dana] ?? 0) - $nilai;
        }
        $sumber_dana_terpakai[] = $sumber_dana;

        $ts = strtotime((string) ($row['tanggal_transaksi'] ?? ''));
        $thn_item = $ts !== false ? date('Y', $ts) : date('Y');
        $bln_item = $ts !== false ? date('m', $ts) : date('m');

        if (!in_array($thn_item, $daftar_tahun, true)) {
            $daftar_tahun[] = $thn_item;
        }

        $label_ket_item = trim((string) ($row['keterangan'] ?? '')) ?: ($jenis_norm === 'masuk' ? 'Uang masuk' : 'Uang keluar');

        $row['jenis_norm']       = $jenis_norm;
        $row['sumber_dana']      = $sumber_dana;
        $row['nominal_num']      = $nilai;
        $row['tanggal_input']    = $ts !== false ? date('Y-m-d', $ts) : date('Y-m-d');
        $row['jam_input']        = $ts !== false ? date('H:i', $ts) : date('H:i');
        $row['tahun_item']       = $thn_item;
        $row['bulan_item']       = $bln_item;
        $row['label_keterangan'] = $label_ket_item;
        $row['tanggal_tampil']   = format_tanggal_waktu_id($row['tanggal_transaksi'] ?? '');
        $row['nominal_tampil']   = ($jenis_norm === 'masuk' ? '+ ' : '- ') . format_rupiah($nilai);
        $daftar_transaksi[]      = $row;
    }
} else {
    error_log('Gagal menyiapkan query riwayat transaksi: ' . mysqli_error($koneksi));
}

rsort($daftar_tahun);

$saldo_saat_ini   = $total_masuk - $total_keluar;
$jumlah_transaksi = count($daftar_transaksi);
$sumber_dana_terpakai = array_values(array_unique($sumber_dana_terpakai));
$sumber_dana_filter_options = array_values(array_unique(array_merge(
    $sumber_dana_valid,
    array_filter($sumber_dana_terpakai, static function ($sumber) use ($sumber_dana_valid) {
        return !in_array($sumber, $sumber_dana_valid, true);
    })
)));

// Data JSON untuk filter klien, grafik SPK, laporan & paginasi
$data_transaksi_json = array_map(static function ($trx) {
    return [
        'id_transaksi'   => (int) $trx['id_transaksi'],
        'jenis'          => (string) $trx['jenis_norm'],
        'sumber_dana'    => (string) $trx['sumber_dana'],
        'kategori'       => (string) ($trx['kategori'] ?? ''),
        'nominal'        => (float) $trx['nominal_num'],
        'keterangan'     => (string) $trx['label_keterangan'],
        'tanggal_input'  => (string) $trx['tanggal_input'],
        'jam_input'      => (string) $trx['jam_input'],
        'tahun'          => (string) $trx['tahun_item'],
        'bulan'          => (string) $trx['bulan_item'],
        'tanggal_tampil' => (string) $trx['tanggal_tampil'],
        'nominal_tampil' => (string) $trx['nominal_tampil'],
        'cari'           => strtolower(trim(
            $trx['label_keterangan'] . ' ' .
                ($trx['kategori'] ?? '') . ' ' .
                $trx['sumber_dana'] . ' ' .
                ($trx['jenis_norm'] === 'masuk' ? 'uang masuk pemasukan' : 'uang keluar pengeluaran')
        )),
    ];
}, $daftar_transaksi);

// Hitung badge notifikasi belum dibaca untuk topbar transaksi.php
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
    foreach (ambil_semua_baris_stmt_transaksi($stmt_nt, 'notifikasi tugas') as $row_nt) {
        $kandidat_notif_ids[] = 'tugas_' . (int) $row_nt['id_tugas'];
    }
} else {
    error_log('Gagal menyiapkan query notifikasi tugas: ' . mysqli_error($koneksi));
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
    foreach (ambil_semua_baris_stmt_transaksi($stmt_nj, 'notifikasi jadwal') as $row_nj) {
        $kandidat_notif_ids[] = 'jadwal_' . (int) $row_nj['id_data_mata_kuliah'] . '_' . date('Ymd');
    }
} else {
    error_log('Gagal menyiapkan query notifikasi jadwal: ' . mysqli_error($koneksi));
}

foreach (array_slice($daftar_transaksi, 0, 8) as $trx_item) {
    $kandidat_notif_ids[] = 'trx_' . (int) ($trx_item['id_transaksi'] ?? 0);
}

$stmt_nc = mysqli_prepare(
    $koneksi,
    "SELECT id_catatan FROM catatan WHERE id_pengguna = ?"
);
if ($stmt_nc) {
    mysqli_stmt_bind_param($stmt_nc, 'i', $id_pengguna);
    foreach (ambil_semua_baris_stmt_transaksi($stmt_nc, 'notifikasi catatan') as $row_nc) {
        $kandidat_notif_ids[] = 'catatan_' . (int) $row_nc['id_catatan'];
    }
} else {
    error_log('Gagal menyiapkan query notifikasi catatan: ' . mysqli_error($koneksi));
}

$jumlah_notif_belum_dibaca = 0;
foreach (array_unique($kandidat_notif_ids) as $nid) {
    if (!in_array($nid, $dihapus_session, true) && !in_array($nid, $dibaca_session, true)) {
        $jumlah_notif_belum_dibaca++;
    }
}
$jumlah_notif_belum_dibaca = hitung_notifikasi_belum_dibaca($koneksi, $id_pengguna);

$filter_awal = strtolower(trim((string) ($_GET['jenis'] ?? 'semua')));
if (!in_array($filter_awal, ['semua', 'masuk', 'keluar'], true)) {
    $filter_awal = 'semua';
}
$filter_sumber_param = $_GET['sumber_dana'] ?? 'semua';
$filter_sumber_awal = is_string($filter_sumber_param) ? trim($filter_sumber_param) : 'semua';
if (!in_array($filter_sumber_awal, $sumber_dana_filter_options, true)) {
    $filter_sumber_awal = 'semua';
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
    <title>Transaksi - Studitman</title>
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

            #areaCetakLaporan,
            #areaCetakLaporan * {
                visibility: visible !important;
            }

            #areaCetakLaporan {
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

<body class="bg-slate-50 text-slate-900 min-h-screen overflow-x-hidden">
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
                                        <a href="transaksi.php" class="block px-3 py-1.5 rounded-lg text-brand-700 font-semibold hover:bg-brand-50/60">
                                            Uang Masuk – Keluar
                                        </a>
                                    </li>
                                    <li>
                                        <a href="simpan_pinjam.php" class="block px-3 py-1.5 rounded-lg text-slate-500 hover:bg-slate-50 hover:text-slate-800">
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
                        <span class="text-slate-400 font-medium truncate">Uang Masuk – Keluar</span>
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

            <!-- Konten Transaksi -->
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
                            Uang Masuk – Keluar
                        </h1>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                        <button
                            type="button"
                            id="btnLihatLaporan"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-sm font-semibold shadow-2xs transition cursor-pointer">
                            <i class="fa-regular fa-file-lines text-xs text-brand-700"></i>
                            <span>Lihat Laporan</span>
                        </button>
                        <button
                            type="button"
                            data-open-modal-transaksi
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                            <i class="fa-solid fa-plus text-xs"></i>
                            <span>Tambah transaksi</span>
                        </button>
                    </div>
                </div>

                <!-- Kartu Ringkasan Saldo -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div class="rounded-2xl bg-gradient-to-br from-brand-700 via-brand-800 to-brand-900 text-white p-6 sm:p-7 shadow-md shadow-brand-800/15 flex flex-col justify-between min-h-[164px]">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-medium text-blue-100">Saldo saat ini</span>
                            <span class="w-9 h-9 rounded-lg bg-white/15 flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-wallet text-sm text-white"></i>
                            </span>
                        </div>
                        <div class="my-3">
                            <p id="ringkasanSaldoSaatIni" class="font-display text-2xl sm:text-4xl font-extrabold tracking-tight break-words">
                                <?= htmlspecialchars(format_rupiah($saldo_saat_ini), ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                        <p class="text-xs text-blue-100/80">Saldo yang tersedia</p>
                    </div>

                    <div class="rounded-2xl bg-white border border-slate-200/80 p-6 sm:p-7 shadow-2xs flex flex-col justify-between min-h-[164px]">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-medium text-slate-500">Total pengeluaran</span>
                            <button
                                type="button"
                                onclick="pilihFilter('keluar')"
                                aria-label="Filter saldo keluar"
                                class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-slate-200/70 text-slate-600 flex items-center justify-center transition shrink-0 cursor-pointer">
                                <i class="fa-solid fa-arrow-right text-sm"></i>
                            </button>
                        </div>
                        <div class="my-3">
                            <p id="ringkasanSaldoKeluar" class="font-display text-2xl sm:text-4xl font-extrabold tracking-tight text-slate-900 break-words">
                                <?= htmlspecialchars(format_rupiah($total_keluar), ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                        <p class="text-xs text-slate-400">Total uang yang dikeluarkan</p>
                    </div>
                </div>

                <section aria-labelledby="heading-saldo-sumber-dana" class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs p-5 sm:p-6">
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div>
                            <h2 id="heading-saldo-sumber-dana" class="font-display text-base font-bold text-slate-900">Saldo per Sumber Dana</h2>
                            <p class="text-xs text-slate-400 mt-1">Pilih sumber dana untuk memfilter riwayat transaksi.</p>
                        </div>
                        <button
                            type="button"
                            id="btnPindahSaldoCepat"
                            class="relative z-40 inline-flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition cursor-pointer shrink-0">
                            <i class="fa-solid fa-right-left text-brand-700" aria-hidden="true"></i>
                            <span>Pindah Saldo</span>
                        </button>
                    </div>
                    <div id="ringkasanSaldoSumberDana" class="flex gap-3 overflow-x-auto pb-2">
                        <?php if ($saldo_per_sumber_dana === []): ?>
                            <p class="text-sm text-slate-400 py-2">Saldo sumber dana akan tampil setelah transaksi dicatat.</p>
                        <?php else: ?>
                            <?php foreach ($saldo_per_sumber_dana as $sumber => $saldo_sumber): ?>
                                <button
                                    type="button"
                                    data-wallet-source="<?= htmlspecialchars($sumber, ENT_QUOTES, 'UTF-8'); ?>"
                                    class="min-w-[180px] text-left p-4 rounded-xl border border-slate-200 hover:border-brand-300 hover:bg-brand-50/40 transition shrink-0">
                                    <span class="block text-xs font-semibold text-slate-500 truncate"><?= htmlspecialchars($label_sumber_dana($sumber), ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="block mt-2 text-sm font-bold <?= $saldo_sumber >= 0 ? 'text-brand-700' : 'text-rose-600'; ?>"><?= htmlspecialchars(format_rupiah((float) $saldo_sumber), ENT_QUOTES, 'UTF-8'); ?></span>
                                </button>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- Grafik & Analisis Sistem Pendukung Keputusan (SPK) Berdasarkan Filter -->
                <section aria-labelledby="heading-grafik-spk" class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs p-6">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-slate-100">
                        <div>
                            <h2 id="heading-grafik-spk" class="font-display text-lg font-bold text-slate-900">
                                Grafik &amp; Analisis Transaksi
                            </h2>
                            <p id="subjudulSpkFilter" class="text-xs text-slate-400 mt-1">Evaluasi mengikuti filter aktif.</p>
                        </div>
                        <span id="badgeStatusSpk" class="px-3 py-1 rounded-full bg-brand-50 text-brand-700 text-xs font-semibold shrink-0 self-start sm:self-auto">
                            Mode SPK Aktif
                        </span>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 pt-5 items-center">
                        <div class="lg:col-span-7">
                            <div class="relative h-60 w-full">
                                <canvas id="chartTransaksiSpk"></canvas>
                            </div>
                        </div>

                        <div class="lg:col-span-5 space-y-3">
                            <div class="grid grid-cols-2 gap-3">
                                <div class="p-3.5 rounded-xl border border-slate-100 bg-slate-50/70">
                                    <p class="text-[11px] font-medium text-slate-400">Uang Masuk</p>
                                    <p id="spkTotalMasuk" class="font-display text-sm sm:text-base font-bold text-brand-700 mt-1 break-words">
                                        Rp 0
                                    </p>
                                </div>
                                <div class="p-3.5 rounded-xl border border-slate-100 bg-slate-50/70">
                                    <p class="text-[11px] font-medium text-slate-400">Uang Keluar</p>
                                    <p id="spkTotalKeluar" class="font-display text-sm sm:text-base font-bold text-amber-600 mt-1 break-words">
                                        Rp 0
                                    </p>
                                </div>
                            </div>

                            <div class="p-3.5 rounded-xl border border-slate-100 bg-slate-50/70 flex items-center justify-between gap-3">
                                <div>
                                    <p class="text-[11px] font-medium text-slate-400">Selisih Arus Kas Bersih</p>
                                    <p id="spkSelisihBersih" class="font-display text-sm sm:text-base font-bold text-slate-900 mt-0.5">
                                        Rp 0
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p class="text-[11px] font-medium text-slate-400">Rasio Keluar / Masuk</p>
                                    <p id="spkRasioKeluar" class="font-display text-sm sm:text-base font-bold text-brand-700 mt-0.5">
                                        0%
                                    </p>
                                </div>
                            </div>

                            <div id="kotakRekomendasiSpk" class="p-4 rounded-xl border border-brand-100 bg-brand-50/50">
                                <p class="text-xs font-bold text-brand-800 flex items-center gap-1.5">
                                    <i class="fa-solid fa-lightbulb text-brand-600"></i>
                                    <span>Rekomendasi Keputusan Keuangan</span>
                                </p>
                                <p id="teksRekomendasiSpk" class="text-xs text-slate-600 mt-1 leading-relaxed">
                                    Tambahkan atau sesuaikan filter transaksi untuk melihat rekomendasi arus kas.
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Card Riwayat Transaksi -->
                <section aria-labelledby="heading-riwayat-transaksi" class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs overflow-hidden">
                    <div class="p-6 pb-4 flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <h2 id="heading-riwayat-transaksi" class="font-display text-lg font-bold text-slate-900">
                                Riwayat Transaksi
                            </h2>
                        </div>
                        <span id="badgeTotalTransaksi" class="px-3 py-1 rounded-full bg-slate-100 text-slate-600 text-xs font-medium shrink-0">
                            <?= $jumlah_transaksi; ?> transaksi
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
                                    id="inputCariTransaksi"
                                    autocomplete="off"
                                    placeholder="Cari Transaksi anda"
                                    class="w-full pl-9 pr-4 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            </div>

                            <div class="flex flex-wrap items-center gap-2.5">
                                <!-- Filter Bulan -->
                                <select
                                    id="filterBulan"
                                    aria-label="Filter berdasarkan bulan"
                                    class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                    <option value="semua">Semua Bulan</option>
                                    <?php foreach ($daftar_bulan_id as $kode_bln => $nama_bln): ?>
                                        <option value="<?= htmlspecialchars($kode_bln, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?= htmlspecialchars($nama_bln, ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <!-- Filter Tahun -->
                                <select
                                    id="filterTahun"
                                    aria-label="Filter berdasarkan tahun"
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
                                    id="filterJenis"
                                    aria-label="Filter jenis transaksi"
                                    class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                    <option value="semua" <?= $filter_awal === 'semua' ? 'selected' : ''; ?>>Semua Jenis</option>
                                    <option value="masuk" <?= $filter_awal === 'masuk' ? 'selected' : ''; ?>>Uang masuk</option>
                                    <option value="keluar" <?= $filter_awal === 'keluar' ? 'selected' : ''; ?>>Uang keluar</option>
                                </select>

                                <select
                                    id="filterSumberDana"
                                    aria-label="Filter sumber dana"
                                    class="max-w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition cursor-pointer">
                                    <option value="semua">Semua Sumber Dana</option>
                                    <?php foreach ($daftar_sumber_dana as $grup_sumber => $daftar_grup): ?>
                                        <optgroup label="<?= htmlspecialchars($grup_sumber, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php foreach ($daftar_grup as $sumber): ?>
                                                <option value="<?= htmlspecialchars($sumber, ENT_QUOTES, 'UTF-8'); ?>" <?= $filter_sumber_awal === $sumber ? 'selected' : ''; ?>>
                                                    <?= htmlspecialchars($label_sumber_dana($sumber), ENT_QUOTES, 'UTF-8'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endforeach; ?>
                                    <?php
                                    $sumber_kustom_filter = array_filter($sumber_dana_terpakai, static function ($sumber) use ($sumber_dana_valid) {
                                        return !in_array($sumber, $sumber_dana_valid, true);
                                    });
                                    ?>
                                    <?php if ($sumber_kustom_filter !== []): ?>
                                        <optgroup label="Sumber Dana Kustom Tersimpan">
                                            <?php foreach ($sumber_kustom_filter as $sumber): ?>
                                                <option value="<?= htmlspecialchars($sumber, ENT_QUOTES, 'UTF-8'); ?>" <?= $filter_sumber_awal === $sumber ? 'selected' : ''; ?>>
                                                    <?= htmlspecialchars($sumber, ENT_QUOTES, 'UTF-8'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <?php if ($jumlah_transaksi === 0): ?>
                        <div class="border-t border-slate-100 px-6 py-16 text-center flex flex-col items-center justify-center">
                            <div class="w-12 h-12 rounded-xl bg-slate-100 text-brand-700 flex items-center justify-center mb-4">
                                <i class="fa-regular fa-file-lines text-xl"></i>
                            </div>
                            <h3 class="font-display text-base font-bold text-slate-900">
                                Belum ada transaksi
                            </h3>
                            <p class="text-sm text-slate-400 mt-1 max-w-sm">
                                Catat uang masuk atau keluar pertamamu. Semua riwayat transaksi akan muncul di sini.
                            </p>
                            <button
                                type="button"
                                data-open-modal-transaksi
                                class="mt-5 inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold shadow-sm transition cursor-pointer">
                                <i class="fa-solid fa-plus text-xs"></i>
                                <span>Tambah transaksi</span>
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="border-t border-slate-100 divide-y divide-slate-100" id="daftarRiwayatTransaksi">
                            <?php foreach ($daftar_transaksi as $trx): ?>
                                <?php
                                $is_masuk    = $trx['jenis_norm'] === 'masuk';
                                $label_ket   = $trx['label_keterangan'];
                                $teks_cari   = strtolower(
                                    trim(
                                        $label_ket . ' ' .
                                            ($trx['kategori'] ?? '') . ' ' .
                                            $trx['sumber_dana'] . ' ' .
                                            ($is_masuk ? 'uang masuk pemasukan' : 'uang keluar pengeluaran')
                                    )
                                );
                                $nominal_int = (int) round($trx['nominal_num']);
                                ?>
                                <div
                                    class="item-transaksi px-6 py-4 hover:bg-slate-50/70 transition flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                                    data-id="<?= (int) $trx['id_transaksi']; ?>"
                                    data-jenis="<?= htmlspecialchars($trx['jenis_norm'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-bulan="<?= htmlspecialchars($trx['bulan_item'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-tahun="<?= htmlspecialchars($trx['tahun_item'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-sumber-dana="<?= htmlspecialchars($trx['sumber_dana'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-cari="<?= htmlspecialchars($teks_cari, ENT_QUOTES, 'UTF-8'); ?>">
                                    <div class="flex items-start sm:items-center gap-3.5 min-w-0">
                                        <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 <?= $is_masuk ? 'bg-blue-50 text-brand-600' : 'bg-amber-50 text-amber-600'; ?>">
                                            <i class="fa-solid <?= $is_masuk ? 'fa-arrow-down' : 'fa-arrow-up'; ?> text-sm"></i>
                                        </span>
                                        <div class="min-w-0">
                                            <p class="text-sm font-semibold text-slate-800 truncate">
                                                <?= htmlspecialchars($label_ket, ENT_QUOTES, 'UTF-8'); ?>
                                            </p>
                                            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-400 mt-0.5">
                                                <span class="font-medium <?= $is_masuk ? 'text-brand-600' : 'text-amber-600'; ?>">
                                                    <?= $is_masuk ? 'Uang masuk' : 'Uang keluar'; ?>
                                                </span>
                                                <?php if (in_array((string) ($trx['kategori'] ?? ''), ['Transfer Keluar', 'Transfer Masuk'], true)): ?>
                                                    <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 font-semibold">Transfer</span>
                                                <?php endif; ?>
                                                <span>&bull;</span>
                                                <span><?= htmlspecialchars($trx['tanggal_tampil'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-medium">
                                                    <?= htmlspecialchars($label_sumber_dana($trx['sumber_dana']), ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex items-center justify-between sm:justify-end gap-4 sm:pl-0 shrink-0">
                                        <p class="font-display text-sm sm:text-base font-bold <?= $is_masuk ? 'text-brand-700' : 'text-slate-900'; ?>">
                                            <?= htmlspecialchars($trx['nominal_tampil'], ENT_QUOTES, 'UTF-8'); ?>
                                        </p>

                                        <div class="flex items-center gap-1.5">
                                            <button
                                                type="button"
                                                data-aksi="edit"
                                                data-id="<?= (int) $trx['id_transaksi']; ?>"
                                                data-jenis="<?= htmlspecialchars($trx['jenis_norm'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-tanggal="<?= htmlspecialchars($trx['tanggal_input'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-jam="<?= htmlspecialchars($trx['jam_input'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-nominal="<?= $nominal_int; ?>"
                                                data-keterangan="<?= htmlspecialchars($trx['keterangan'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                                data-sumber-dana="<?= htmlspecialchars($trx['sumber_dana'], ENT_QUOTES, 'UTF-8'); ?>"
                                                title="Edit transaksi"
                                                aria-label="Edit transaksi"
                                                class="w-8 h-8 rounded-lg border border-slate-200 bg-white hover:bg-brand-50 hover:border-brand-200 text-slate-500 hover:text-brand-700 flex items-center justify-center transition cursor-pointer">
                                                <i class="fa-regular fa-pen-to-square text-xs"></i>
                                            </button>

                                            <button
                                                type="button"
                                                data-aksi="hapus"
                                                data-id="<?= (int) $trx['id_transaksi']; ?>"
                                                data-judul="<?= htmlspecialchars($label_ket, ENT_QUOTES, 'UTF-8'); ?>"
                                                data-nominal="<?= htmlspecialchars(format_rupiah($trx['nominal_num']), ENT_QUOTES, 'UTF-8'); ?>"
                                                title="Hapus transaksi"
                                                aria-label="Hapus transaksi"
                                                class="w-8 h-8 rounded-lg border border-slate-200 bg-white hover:bg-rose-50 hover:border-rose-200 text-slate-500 hover:text-rose-600 flex items-center justify-center transition cursor-pointer">
                                                <i class="fa-regular fa-trash-can text-xs"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div id="emptyFilterState" class="hidden border-t border-slate-100 px-6 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-700">Tidak ada transaksi yang cocok</p>
                            <p class="text-xs text-slate-400 mt-1">Coba ubah kata kunci pencarian atau pilih filter bulan, tahun, atau jenis lain.</p>
                        </div>
                    <?php endif; ?>

                    <!-- Baris Info & Kontrol Paginasi (10 transaksi per halaman) -->
                    <div class="px-6 py-3.5 border-t border-slate-100 bg-slate-50/40 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-slate-400">
                        <div class="flex flex-wrap items-center gap-2">
                            <span id="infoTampilanTransaksi">
                                <?= min(10, $jumlah_transaksi); ?> dari <?= $jumlah_transaksi; ?> transaksi ditampilkan
                            </span>
                            <span>&bull;</span>
                            <span id="labelFilterAktif">Semua transaksi</span>
                        </div>

                        <div id="kontrolPaginasi" class="flex items-center gap-1.5 self-start sm:self-auto">
                            <button
                                type="button"
                                id="btnHalamanSebelumnya"
                                class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 disabled:pointer-events-none text-slate-600 font-semibold transition cursor-pointer">
                                Sebelumnya
                            </button>
                            <div id="daftarNomorHalaman" class="flex items-center gap-1"></div>
                            <button
                                type="button"
                                id="btnHalamanBerikutnya"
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

    <!-- Modal Lihat & Cetak/Unduh PDF Laporan Berdasarkan Filter -->
    <div
        id="modalLaporanTransaksi"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalLaporanTitle">
        <div class="w-full max-w-3xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-6 sm:px-7 pt-6 pb-4 border-b border-slate-100 flex items-start justify-between gap-4 shrink-0 no-print">
                <div>
                    <h2 id="modalLaporanTitle" class="font-display text-xl font-bold text-slate-900 tracking-tight">
                        Laporan Keuangan Transaksi
                    </h2>
                    <p id="laporanPeriodeInfo" class="text-xs sm:text-sm text-slate-400 mt-1">
                        Periode: Semua Bulan &bull; Semua Tahun
                    </p>
                </div>
                <button
                    type="button"
                    id="closeModalLaporanBtn"
                    aria-label="Tutup modal laporan"
                    class="w-10 h-10 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <div id="areaCetakLaporan" class="p-6 sm:p-7 space-y-5 overflow-y-auto">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60">
                        <p class="text-xs text-slate-500">Total Uang Masuk</p>
                        <p id="laporanTotalMasuk" class="font-display text-base font-bold text-brand-700 mt-1">Rp 0</p>
                    </div>
                    <div class="p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60">
                        <p class="text-xs text-slate-500">Total Uang Keluar</p>
                        <p id="laporanTotalKeluar" class="font-display text-base font-bold text-amber-600 mt-1">Rp 0</p>
                    </div>
                    <div class="p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60">
                        <p class="text-xs text-slate-500">Arus Kas Bersih</p>
                        <p id="laporanSaldoBersih" class="font-display text-base font-bold text-slate-900 mt-1">Rp 0</p>
                    </div>
                </div>

                <div class="overflow-x-auto border border-slate-200/80 rounded-xl">
                    <table class="w-full text-left border-collapse text-xs sm:text-sm">
                        <thead class="bg-slate-50 text-slate-600 border-b border-slate-200/80">
                            <tr>
                                <th class="py-2.5 px-3.5 font-semibold">No</th>
                                <th class="py-2.5 px-3.5 font-semibold">Tanggal</th>
                                <th class="py-2.5 px-3.5 font-semibold">Keterangan</th>
                                <th class="py-2.5 px-3.5 font-semibold">Sumber Dana</th>
                                <th class="py-2.5 px-3.5 font-semibold">Jenis</th>
                                <th class="py-2.5 px-3.5 font-semibold text-right">Nominal</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyLaporanTransaksi" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>

                <div class="p-3.5 rounded-xl border border-brand-100 bg-brand-50/40 text-xs text-slate-700">
                    <span class="font-bold text-brand-800">Catatan SPK:</span>
                    <span id="laporanCatatanSpk">—</span>
                </div>
            </div>

            <div class="px-6 sm:px-7 py-4 border-t border-slate-100 bg-white flex items-center justify-end gap-3 shrink-0 no-print">
                <button
                    type="button"
                    id="batalModalLaporanBtn"
                    class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-sm font-semibold text-slate-800 transition cursor-pointer">
                    Tutup
                </button>
                <button
                    type="button"
                    id="btnCetakPdfLaporan"
                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-brand-700 hover:bg-brand-800 text-sm font-semibold text-white shadow-sm transition cursor-pointer">
                    <i class="fa-solid fa-file-pdf text-xs"></i>
                    <span>Unduh / Cetak PDF</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Transaksi (CREATE) -->
    <div
        id="modalTambahTransaksi"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalTransaksiTitle">
        <div class="w-full max-w-xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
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

            <form action="transaksi.php" method="POST" id="formTambahTransaksi" class="flex flex-col overflow-hidden">
                <input type="hidden" name="aksi" value="tambah_transaksi">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="tanggal_perangkat" class="input-tanggal-perangkat" value="<?= htmlspecialchars($tanggal_bawaan, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="jam_perangkat" class="input-jam-perangkat" value="<?= htmlspecialchars($jam_bawaan . ':00', ENT_QUOTES, 'UTF-8'); ?>">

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
                        <label for="sumberDanaTambah" class="block text-sm font-semibold text-slate-800 mb-2">
                            Sumber Dana <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                <!-- <i class="fa-solid fa-building-columns text-sm"></i> -->
                            </span>
                            <input
                                type="search"
                                id="cariSumberDanaTambah"
                                autocomplete="off"
                                placeholder="Cari bank atau e-wallet..."
                                aria-label="Cari sumber dana"
                                class="w-full pl-10 pr-4 py-2.5 mb-2 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            <select
                                id="sumberDanaTambah"
                                name="sumber_dana"
                                required
                                class="w-full px-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                <option value="">Pilih sumber dana</option>
                                <?php render_opsi_sumber_dana_transaksi($daftar_sumber_dana); ?>
                            </select>
                        </div>
                        <div id="wrapSumberDanaKustomTambah" class="hidden mt-2">
                            <label for="sumberDanaKustomTambah" class="block text-xs font-semibold text-slate-600 mb-1.5">Nama bank / e-wallet</label>
                            <input
                                type="text"
                                id="sumberDanaKustomTambah"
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

                <!-- Footer Modal -->
                <div class="px-6 sm:px-7 py-4 border-t border-slate-100 bg-white flex items-center justify-between gap-3 shrink-0">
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

    <!-- Modal Pindah Saldo (TRANSFER) -->
    <div
        id="modalPindahSaldo"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalPindahSaldoTitle">
        <div class="w-full max-w-2xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-6 sm:px-7 pt-6 pb-5 border-b border-slate-100 flex items-start justify-between gap-4 shrink-0">
                <div>
                    <h2 id="modalPindahSaldoTitle" class="font-display text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                        Pindah Saldo
                    </h2>
                    <p class="text-sm text-slate-400 mt-1">Pindahkan dana antar dompet atau rekening milikmu.</p>
                </div>
                <button
                    type="button"
                    id="closeModalPindahSaldoBtn"
                    aria-label="Tutup modal pindah saldo"
                    class="w-10 h-10 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <form action="transaksi.php" method="POST" id="formPindahSaldo" class="flex flex-col overflow-hidden">
                <input type="hidden" name="aksi" value="pindah_saldo">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="tanggal_perangkat" class="input-tanggal-perangkat" value="<?= htmlspecialchars($tanggal_bawaan, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="jam_perangkat" class="input-jam-perangkat" value="<?= htmlspecialchars($jam_bawaan . ':00', ENT_QUOTES, 'UTF-8'); ?>">

                <div class="p-6 sm:p-7 space-y-5 overflow-y-auto">
                    <div>
                        <label for="tanggalPindahSaldo" class="block text-sm font-semibold text-slate-800 mb-2">
                            Tanggal <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="date"
                            id="tanggalPindahSaldo"
                            name="tanggal"
                            required
                            value="<?= htmlspecialchars($tanggal_bawaan, ENT_QUOTES, 'UTF-8'); ?>"
                            class="w-full px-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-[1fr_auto_1fr] items-end gap-3">
                        <div>
                            <label for="sumberDanaAsal" class="block text-sm font-semibold text-slate-800 mb-2">
                                Sumber Dana <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="search"
                                id="cariSumberDanaAsal"
                                autocomplete="off"
                                placeholder="Cari bank atau e-wallet..."
                                aria-label="Cari sumber dana asal"
                                class="w-full px-3.5 py-2.5 mb-2 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            <select
                                id="sumberDanaAsal"
                                name="sumber_dana_asal"
                                required
                                class="w-full px-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                <option value="">Pilih sumber dana asal</option>
                                <?php render_opsi_sumber_dana_transaksi($daftar_sumber_dana); ?>
                            </select>
                            <div id="wrapSumberDanaAsalKustom" class="hidden mt-2">
                                <label for="sumberDanaAsalKustom" class="block text-xs font-semibold text-slate-600 mb-1.5">Nama bank / e-wallet</label>
                                <input
                                    type="text"
                                    id="sumberDanaAsalKustom"
                                    name="sumber_dana_asal_kustom"
                                    maxlength="100"
                                    placeholder="Ketik nama sumber dana"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            </div>
                            <p id="saldoTersediaPindah" class="text-xs text-slate-500 mt-2" aria-live="polite">
                                Saldo tersedia: pilih sumber dana asal.
                            </p>
                        </div>

                        <button
                            type="button"
                            id="btnSwapSumberDana"
                            title="Tukar sumber dana asal dan tujuan"
                            aria-label="Tukar sumber dana asal dan tujuan"
                            class="w-10 h-10 sm:mb-1 rounded-xl border border-slate-200 bg-white hover:bg-brand-50 hover:border-brand-200 text-brand-700 flex items-center justify-center transition cursor-pointer justify-self-center">
                            <i class="fa-solid fa-right-left"></i>
                        </button>

                        <div>
                            <label for="sumberDanaTujuan" class="block text-sm font-semibold text-slate-800 mb-2">
                                Dana Tujuan <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="search"
                                id="cariSumberDanaTujuan"
                                autocomplete="off"
                                placeholder="Cari bank atau e-wallet..."
                                aria-label="Cari sumber dana tujuan"
                                class="w-full px-3.5 py-2.5 mb-2 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            <select
                                id="sumberDanaTujuan"
                                name="sumber_dana_tujuan"
                                required
                                class="w-full px-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                <option value="">Pilih sumber dana tujuan</option>
                                <?php render_opsi_sumber_dana_transaksi($daftar_sumber_dana); ?>
                            </select>
                            <div id="wrapSumberDanaTujuanKustom" class="hidden mt-2">
                                <label for="sumberDanaTujuanKustom" class="block text-xs font-semibold text-slate-600 mb-1.5">Nama bank / e-wallet</label>
                                <input
                                    type="text"
                                    id="sumberDanaTujuanKustom"
                                    name="sumber_dana_tujuan_kustom"
                                    maxlength="100"
                                    placeholder="Ketik nama sumber dana"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="nominalPindahSaldo" class="block text-sm font-semibold text-slate-800 mb-2">
                            Nominal <span class="text-rose-500">*</span>
                        </label>
                        <div class="flex items-center rounded-xl border border-slate-200 bg-white focus-within:border-brand-600 focus-within:ring-4 focus-within:ring-brand-600/10 transition overflow-hidden">
                            <span class="px-4 py-3 text-sm font-bold text-slate-800 border-r border-slate-200 bg-slate-50/50 select-none">Rp</span>
                            <input
                                type="text"
                                inputmode="numeric"
                                id="nominalPindahSaldo"
                                name="nominal"
                                required
                                autocomplete="off"
                                placeholder="Masukkan nominal"
                                class="w-full px-4 py-3 text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none bg-transparent">
                        </div>
                        <p id="peringatanNominalPindahSaldo" class="hidden mt-2 px-3.5 py-2.5 rounded-xl border border-amber-200 bg-amber-50 text-xs font-medium text-amber-800" role="alert" aria-live="assertive"></p>
                    </div>

                    <div>
                        <label for="keteranganPindahSaldo" class="block text-sm font-semibold text-slate-800 mb-2">Keterangan</label>
                        <textarea
                            id="keteranganPindahSaldo"
                            name="keterangan"
                            rows="2"
                            maxlength="255"
                            placeholder="Tambahkan catatan transfer"
                            class="w-full px-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition resize-none"></textarea>
                    </div>
                </div>

                <div class="px-6 sm:px-7 py-4 border-t border-slate-100 bg-white flex items-center justify-between gap-3 shrink-0">
                    <span class="text-xs text-slate-400">* Wajib diisi</span>
                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            id="batalModalPindahSaldoBtn"
                            class="px-5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-sm font-semibold text-slate-800 transition cursor-pointer">
                            Batal
                        </button>
                        <button
                            type="submit"
                            data-loading-text="Memindahkan..."
                            class="px-6 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-sm font-semibold text-white shadow-sm transition cursor-pointer">
                            Pindahkan Saldo
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Transaksi (UPDATE) -->
    <div
        id="modalEditTransaksi"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalEditTitle">
        <div class="w-full max-w-xl bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden max-h-[92dvh] flex flex-col">
            <div class="px-6 sm:px-7 pt-6 pb-5 border-b border-slate-100 flex items-start justify-between gap-4 shrink-0">
                <div>
                    <h2 id="modalEditTitle" class="font-display text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                        Edit Transaksi
                    </h2>
                    <p class="text-sm text-slate-400 mt-1">
                        Perbarui detail uang masuk atau keluar.
                    </p>
                </div>
                <button
                    type="button"
                    id="closeModalEditBtn"
                    aria-label="Tutup modal edit"
                    class="w-10 h-10 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <form action="transaksi.php" method="POST" id="formEditTransaksi" class="flex flex-col overflow-hidden">
                <input type="hidden" name="aksi" value="edit_transaksi">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="id_transaksi" id="editIdTransaksi" value="">
                <input type="hidden" name="tanggal_perangkat" class="input-tanggal-perangkat" value="<?= htmlspecialchars($tanggal_bawaan, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="jam_perangkat" class="input-jam-perangkat" value="<?= htmlspecialchars($jam_bawaan . ':00', ENT_QUOTES, 'UTF-8'); ?>">

                <div class="p-6 sm:p-7 space-y-5 overflow-y-auto">
                    <div>
                        <label class="block text-sm font-semibold text-slate-800 mb-2.5">
                            Jenis transaksi <span class="text-rose-500">*</span>
                        </label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <label id="editCardJenisMasuk" class="flex items-center justify-between gap-3 px-4 py-3.5 rounded-2xl border border-slate-200 hover:border-brand-300 bg-white cursor-pointer transition select-none">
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
                                    id="editRadioMasuk"
                                    required
                                    class="w-4 h-4 text-brand-600 border-slate-300 focus:ring-brand-600/20 cursor-pointer">
                            </label>

                            <label id="editCardJenisKeluar" class="flex items-center justify-between gap-3 px-4 py-3.5 rounded-2xl border border-slate-200 hover:border-amber-300 bg-white cursor-pointer transition select-none">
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
                                    id="editRadioKeluar"
                                    required
                                    class="w-4 h-4 text-brand-600 border-slate-300 focus:ring-brand-600/20 cursor-pointer">
                            </label>
                        </div>
                    </div>

                    <div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="editTanggalTransaksi" class="block text-sm font-semibold text-slate-800 mb-2">
                                    Tanggal
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                        <i class="fa-regular fa-calendar text-sm"></i>
                                    </span>
                                    <input
                                        type="date"
                                        id="editTanggalTransaksi"
                                        name="tanggal"
                                        class="w-full pl-10 pr-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                </div>
                            </div>

                            <div>
                                <label for="editJamTransaksi" class="block text-sm font-semibold text-slate-800 mb-2">
                                    Jam
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                        <i class="fa-regular fa-clock text-sm"></i>
                                    </span>
                                    <input
                                        type="time"
                                        id="editJamTransaksi"
                                        name="jam"
                                        class="w-full pl-10 pr-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                </div>
                            </div>
                        </div>
                        <p class="text-xs text-slate-400 mt-1.5">
                            Jika tidak diisi, maka sistem akan mengisi secara otomatis
                        </p>
                    </div>

                    <div>
                        <label for="editNominalTransaksi" class="block text-sm font-semibold text-slate-800 mb-2">
                            Nominal <span class="text-rose-500">*</span>
                        </label>
                        <div class="flex items-center rounded-xl border border-slate-200 bg-white focus-within:border-brand-600 focus-within:ring-4 focus-within:ring-brand-600/10 transition overflow-hidden">
                            <span class="px-4 py-3 text-sm font-bold text-slate-800 border-r border-slate-200 bg-slate-50/50 select-none">
                                Rp
                            </span>
                            <input
                                type="text"
                                inputmode="numeric"
                                id="editNominalTransaksi"
                                name="nominal"
                                required
                                autocomplete="off"
                                placeholder="Masukkan nominal"
                                class="w-full px-4 py-3 text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none bg-transparent">
                        </div>
                    </div>

                    <div>
                        <label for="editSumberDana" class="block text-sm font-semibold text-slate-800 mb-2">
                            Sumber Dana <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 pointer-events-none">
                                <!-- <i class="fa-solid fa-building-columns text-sm"></i> -->
                            </span>
                            <input
                                type="search"
                                id="cariSumberDanaEdit"
                                autocomplete="off"
                                placeholder="Cari bank atau e-wallet..."
                                aria-label="Cari sumber dana"
                                class="w-full pl-10 pr-4 py-2.5 mb-2 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                            <select
                                id="editSumberDana"
                                name="sumber_dana"
                                required
                                class="w-full px-3.5 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                                <option value="">Pilih sumber dana</option>
                                <?php render_opsi_sumber_dana_transaksi($daftar_sumber_dana); ?>
                            </select>
                        </div>
                        <div id="wrapSumberDanaKustomEdit" class="hidden mt-2">
                            <label for="sumberDanaKustomEdit" class="block text-xs font-semibold text-slate-600 mb-1.5">Nama bank / e-wallet</label>
                            <input
                                type="text"
                                id="sumberDanaKustomEdit"
                                name="sumber_dana_kustom"
                                maxlength="100"
                                placeholder="Ketik nama sumber dana"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition">
                        </div>
                    </div>

                    <div>
                        <label for="editKeteranganTransaksi" class="block text-sm font-semibold text-slate-800 mb-2">
                            Keterangan
                        </label>
                        <div class="relative">
                            <span class="absolute top-3.5 left-3.5 text-slate-400 pointer-events-none">
                                <i class="fa-regular fa-pen-to-square text-sm"></i>
                            </span>
                            <textarea
                                id="editKeteranganTransaksi"
                                name="keterangan"
                                rows="2"
                                maxlength="255"
                                placeholder="Contoh: Uang saku bulanan, beli fotokopi materi, makan siang..."
                                class="w-full pl-10 pr-4 py-3 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 focus:ring-4 focus:ring-brand-600/10 transition resize-none"></textarea>
                        </div>
                    </div>
                </div>

                <!-- Footer Modal -->
                <div class="px-6 sm:px-7 py-4 border-t border-slate-100 bg-white flex items-center justify-between gap-3 shrink-0">
                    <span class="text-xs text-slate-400">* Wajib diisi</span>
                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            id="batalModalEditBtn"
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

    <!-- Modal Konfirmasi Hapus Transaksi (DELETE) -->
    <div
        id="modalHapusTransaksi"
        class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/45 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalHapusTitle">
        <div class="w-full max-w-md bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden">
            <div class="p-6 sm:p-7">
                <div class="w-12 h-12 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center mb-4">
                    <i class="fa-regular fa-trash-can text-lg"></i>
                </div>
                <h2 id="modalHapusTitle" class="font-display text-xl font-bold text-slate-900">
                    Hapus Transaksi?
                </h2>
                <p class="text-sm text-slate-500 mt-1.5 leading-relaxed">
                    Transaksi <strong id="hapusJudulTransaksi" class="text-slate-800"></strong> (<span id="hapusNominalTransaksi" class="font-semibold text-slate-800"></span>) akan dihapus permanen dan saldo akan dihitung ulang.
                </p>

                <form action="transaksi.php" method="POST" id="formHapusTransaksi" class="mt-6 flex items-center justify-end gap-3">
                    <input type="hidden" name="aksi" value="hapus_transaksi">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="id_transaksi" id="hapusIdTransaksi" value="">
                    <button
                        type="button"
                        id="batalModalHapusBtn"
                        class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-sm font-semibold text-slate-800 transition cursor-pointer">
                        Batal
                    </button>
                    <button
                        type="submit"
                        data-loading-text="Menghapus..."
                        class="px-5 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-sm font-semibold text-white shadow-sm transition cursor-pointer">
                        Ya, Hapus
                    </button>
                </form>
            </div>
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
        document.addEventListener('click', (event) => {
            const target = event.target;
            const tombolPindah = target instanceof Element ?
                target.closest('#btnPindahSaldo, #btnPindahSaldoCepat') : null;
            if (!tombolPindah) return;

            event.preventDefault();
            event.stopPropagation();
            const modal = document.getElementById('modalPindahSaldo');
            if (!modal) {
                console.error('Modal pindah saldo tidak ditemukan.');
                return;
            }

            try {
                if (typeof window.openModalPindahSaldo !== 'function') {
                    throw new Error('Handler pindah saldo belum tersedia.');
                }
                window.openModalPindahSaldo();
            } catch (error) {
                console.error('Gagal menginisialisasi modal pindah saldo; modal dibuka dengan fallback.', error);
            } finally {
                try {
                    document.querySelectorAll('[role="dialog"].fixed').forEach((dialog) => {
                        if (dialog !== modal) {
                            dialog.classList.add('hidden');
                            dialog.classList.remove('flex');
                        }
                    });
                    document.getElementById('profileDropdown')?.classList.add('hidden');
                    document.getElementById('sidebarOverlay')?.classList.add('hidden');
                    if (window.innerWidth < 1024) {
                        document.getElementById('sidebar')?.classList.add('-translate-x-full');
                    }
                } catch (error) {
                    console.error('Gagal menutup overlay sebelum modal pindah saldo dibuka.', error);
                }

                const now = new Date();
                const twoDigits = (number) => String(number).padStart(2, '0');
                const dateInput = modal.querySelector('#tanggalPindahSaldo');
                const deviceDate = `${now.getFullYear()}-${twoDigits(now.getMonth() + 1)}-${twoDigits(now.getDate())}`;
                const deviceTime = `${twoDigits(now.getHours())}:${twoDigits(now.getMinutes())}:${twoDigits(now.getSeconds())}`;
                if (dateInput) dateInput.value = deviceDate;
                const deviceDateInput = modal.querySelector('input[name="tanggal_perangkat"]');
                const deviceTimeInput = modal.querySelector('input[name="jam_perangkat"]');
                if (deviceDateInput) deviceDateInput.value = deviceDate;
                if (deviceTimeInput) deviceTimeInput.value = deviceTime;
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                document.body.classList.add('overflow-hidden');
            }
        }, true);

        const semuaTransaksiData = <?= json_encode($data_transaksi_json, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const sumberDanaCash = 'Tunai / Dompet Fisik';

        function labelSumberDana(sumber) {
            return sumber === sumberDanaCash ? 'Tunai' : sumber;
        }

        document.addEventListener('click', (event) => {
            const target = event.target;
            const tombolBuka = target instanceof Element ? target.closest('[data-open-modal-transaksi]') : null;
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
                console.error('Gagal menjalankan inisialisasi modal tambah transaksi.', error);
            }
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        });

        document.addEventListener('click', (event) => {
            const target = event.target;
            if (!(target instanceof Element)) return;

            const tombolEdit = target.closest(
                '[data-aksi="edit"], .item-transaksi button[data-id][data-nominal]:not([data-judul])'
            );
            const tombolHapus = target.closest(
                '[data-aksi="hapus"], .item-transaksi button[data-judul]'
            );
            const tombolAksi = tombolEdit || tombolHapus;
            if (!tombolAksi) return;

            event.preventDefault();
            event.stopPropagation();

            try {
                if (tombolEdit) {
                    const bukaEdit = typeof window.bukaModalEdit === 'function' ? window.bukaModalEdit : bukaModalEdit;
                    bukaEdit(tombolEdit);
                } else if (tombolHapus) {
                    const bukaHapus = typeof window.bukaModalHapus === 'function' ? window.bukaModalHapus : bukaModalHapus;
                    bukaHapus(tombolHapus);
                }
            } catch (error) {
                console.error('Gagal membuka modal transaksi.', error);
            } finally {
                const modalAktif = document.getElementById(
                    tombolEdit ? 'modalEditTransaksi' : 'modalHapusTransaksi'
                );
                if (modalAktif) {
                    document.querySelectorAll('[role="dialog"].fixed').forEach((modal) => {
                        if (modal !== modalAktif) {
                            modal.classList.add('hidden');
                            modal.classList.remove('flex');
                        }
                    });
                    modalAktif.classList.remove('hidden');
                    modalAktif.classList.add('flex');
                    document.body.classList.add('overflow-hidden');
                }
            }
        }, true);

        const namaBulanMap = {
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

        function formatRupiahJs(angka) {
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

        // Grafik SPK (Chart.js)
        let chartSpkInstance = null;
        const canvasSpk = document.getElementById('chartTransaksiSpk');

        function renderChartSpk(labels, dataMasuk, dataKeluar) {
            if (!canvasSpk || typeof Chart === 'undefined') return;
            try {
                if (chartSpkInstance) {
                    chartSpkInstance.destroy();
                }
                chartSpkInstance = new Chart(canvasSpk.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels,
                        datasets: [{
                                label: 'Uang Masuk',
                                data: dataMasuk,
                                backgroundColor: '#1d4ed8',
                                borderRadius: 6,
                                maxBarThickness: 28,
                            },
                            {
                                label: 'Uang Keluar',
                                data: dataKeluar,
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
                                    label: (ctx) => `${ctx.dataset.label}: ${formatRupiahJs(ctx.parsed.y)}`,
                                },
                            },
                        },
                        layout: {
                            padding: {
                                left: 24
                            }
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
            } catch (error) {
                chartSpkInstance = null;
                console.error('Grafik transaksi gagal dimuat; filter dan modal tetap dapat digunakan.', error);
            }
        }

        function perbaruiSpkDanGrafik(itemsCocok, bulanVal, tahunVal, jenisVal, sumberDanaVal) {
            let sumMasuk = 0;
            let sumKeluar = 0;
            const grupBulan = {};
            const itemsUntukAnalisis = itemsCocok.filter((item) => {
                const isTransfer = ['Transfer Keluar', 'Transfer Masuk'].includes(item.kategori);
                return sumberDanaVal !== 'semua' || !isTransfer;
            });

            itemsUntukAnalisis.forEach((item) => {
                if (item.jenis === 'masuk') {
                    sumMasuk += item.nominal;
                } else {
                    sumKeluar += item.nominal;
                }

                const kunci = `${item.tahun}-${item.bulan}`;
                if (!grupBulan[kunci]) {
                    const labelBln = `${(namaBulanMap[item.bulan] || item.bulan).slice(0, 3)} ${item.tahun}`;
                    grupBulan[kunci] = {
                        label: labelBln,
                        masuk: 0,
                        keluar: 0
                    };
                }
                if (item.jenis === 'masuk') {
                    grupBulan[kunci].masuk += item.nominal;
                } else {
                    grupBulan[kunci].keluar += item.nominal;
                }
            });

            const selisih = sumMasuk - sumKeluar;
            const rasioPersen = sumMasuk > 0 ? Math.round((sumKeluar / sumMasuk) * 100) : (sumKeluar > 0 ? 100 : 0);

            const elMasuk = document.getElementById('spkTotalMasuk');
            const elKeluar = document.getElementById('spkTotalKeluar');
            const elSelisih = document.getElementById('spkSelisihBersih');
            const elRasio = document.getElementById('spkRasioKeluar');
            const elRekomendasi = document.getElementById('teksRekomendasiSpk');
            const elBadgeSpk = document.getElementById('badgeStatusSpk');
            const elSubjudulSpk = document.getElementById('subjudulSpkFilter');

            if (elMasuk) elMasuk.textContent = formatRupiahJs(sumMasuk);
            if (elKeluar) elKeluar.textContent = formatRupiahJs(sumKeluar);
            if (elSelisih) {
                elSelisih.textContent = formatRupiahJs(selisih);
                elSelisih.className = 'font-display text-sm sm:text-base font-bold mt-0.5 ' +
                    (selisih >= 0 ? 'text-emerald-700' : 'text-rose-600');
            }
            if (elRasio) {
                elRasio.textContent = `${rasioPersen}%`;
                elRasio.className = 'font-display text-sm sm:text-base font-bold mt-0.5 ' +
                    (rasioPersen <= 70 ? 'text-brand-700' : (rasioPersen <= 100 ? 'text-amber-600' : 'text-rose-600'));
            }

            const labelSumber = sumberDanaVal === 'semua' ? 'Semua Sumber Dana' : labelSumberDana(sumberDanaVal);
            const ketPeriode = `${bulanVal === 'semua' ? 'Semua Bulan' : namaBulanMap[bulanVal]} · ${tahunVal === 'semua' ? 'Semua Tahun' : tahunVal} · ${jenisVal === 'semua' ? 'Semua Jenis' : (jenisVal === 'masuk' ? 'Uang Masuk' : 'Uang Keluar')} · ${labelSumber}`;
            if (elSubjudulSpk) elSubjudulSpk.textContent = `Evaluasi berdasarkan filter: ${ketPeriode}.`;

            let rekomendasi = 'Belum ada transaksi pada filter ini untuk dianalisis.';
            let statusLabel = 'Data Kosong';
            if (itemsUntukAnalisis.length > 0) {
                if (sumMasuk === 0 && sumKeluar > 0) {
                    statusLabel = 'Perlu Perhatian';
                    rekomendasi = 'Terdapat pengeluaran tanpa pemasukan tercatat pada periode ini. Prioritaskan kebutuhan pokok kuliah dan evaluasi pengeluaran non-esensial.';
                } else if (selisih >= 0 && rasioPersen <= 70) {
                    statusLabel = 'Sehat / Surplus';
                    rekomendasi = `Arus kas surplus (${rasioPersen}% terpakai). Kondisi keuangan aman untuk dialokasikan ke tabungan atau dana cadangan kebutuhan akademik.`;
                } else if (selisih >= 0 && rasioPersen <= 100) {
                    statusLabel = 'Waspada Ringan';
                    rekomendasi = `Pengeluaran menyerap ${rasioPersen}% pemasukan. Pertahankan batas belanja harian agar sisa saldo tetap mencukupi hingga akhir periode.`;
                } else {
                    statusLabel = 'Defisit';
                    rekomendasi = `Pengeluaran melampaui pemasukan (${rasioPersen}%). Tekan biaya konsumtif dan tinjau kembali transaksi terbesar pada periode ini.`;
                }
            }

            if (elBadgeSpk) elBadgeSpk.textContent = statusLabel;
            if (elRekomendasi) elRekomendasi.textContent = rekomendasi;

            const keysSorted = Object.keys(grupBulan).sort();
            const labelsChart = keysSorted.length > 0 ?
                keysSorted.map((k) => grupBulan[k].label) : [bulanVal === 'semua' ? 'Periode Aktif' : namaBulanMap[bulanVal]];
            const masukChart = keysSorted.length > 0 ?
                keysSorted.map((k) => grupBulan[k].masuk) : [sumMasuk];
            const keluarChart = keysSorted.length > 0 ?
                keysSorted.map((k) => grupBulan[k].keluar) : [sumKeluar];

            renderChartSpk(labelsChart, masukChart, keluarChart);
        }

        // Filter, Pencarian & Paginasi (10 transaksi per halaman)
        const PER_HALAMAN = 10;
        let halamanAktif = 1;

        const inputCari = document.getElementById('inputCariTransaksi');
        const selectBulan = document.getElementById('filterBulan');
        const selectTahun = document.getElementById('filterTahun');
        const selectJenis = document.getElementById('filterJenis');
        const selectSumberDana = document.getElementById('filterSumberDana');
        const itemTransaksiEls = Array.from(document.querySelectorAll('.item-transaksi'));
        const emptyFilterState = document.getElementById('emptyFilterState');
        const infoTampilan = document.getElementById('infoTampilanTransaksi');
        const labelFilterAktif = document.getElementById('labelFilterAktif');
        const badgeTotalTransaksi = document.getElementById('badgeTotalTransaksi');
        const btnPrevPage = document.getElementById('btnHalamanSebelumnya');
        const btnNextPage = document.getElementById('btnHalamanBerikutnya');
        const daftarNomorHalaman = document.getElementById('daftarNomorHalaman');
        const kontrolPaginasi = document.getElementById('kontrolPaginasi');

        let itemCocokTerakhir = [];

        function getJenisAktif() {
            return selectJenis?.value || 'semua';
        }

        function renderPaginasi(totalCocok) {
            const totalHalaman = Math.max(1, Math.ceil(totalCocok / PER_HALAMAN));
            if (halamanAktif > totalHalaman) halamanAktif = totalHalaman;
            if (halamanAktif < 1) halamanAktif = 1;

            if (kontrolPaginasi) {
                kontrolPaginasi.classList.toggle('hidden', totalCocok === 0);
            }
            if (btnPrevPage) btnPrevPage.disabled = halamanAktif <= 1;
            if (btnNextPage) btnNextPage.disabled = halamanAktif >= totalHalaman;

            if (daftarNomorHalaman) {
                daftarNomorHalaman.innerHTML = '';
                for (let p = 1; p <= totalHalaman; p++) {
                    const btnHal = document.createElement('button');
                    btnHal.type = 'button';
                    btnHal.textContent = String(p);
                    btnHal.className = p === halamanAktif ?
                        'w-8 h-8 rounded-lg bg-brand-700 text-white font-semibold transition cursor-pointer' :
                        'w-8 h-8 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-semibold transition cursor-pointer';
                    btnHal.addEventListener('click', () => {
                        halamanAktif = p;
                        terapkanFilterDanCari(false);
                    });
                    daftarNomorHalaman.appendChild(btnHal);
                }
            }
        }

        function terapkanFilterDanCari(resetHalaman = true) {
            if (resetHalaman) {
                halamanAktif = 1;
            }

            const kataKunci = (inputCari?.value || '').trim().toLowerCase();
            const bulanVal = selectBulan?.value || 'semua';
            const tahunVal = selectTahun?.value || 'semua';
            const jenisVal = getJenisAktif();
            const sumberDanaVal = selectSumberDana?.value || 'semua';

            const cocokElemen = [];
            const cocokData = [];

            itemTransaksiEls.forEach((el) => {
                const jenisItem = el.getAttribute('data-jenis') || '';
                const bulanItem = el.getAttribute('data-bulan') || '';
                const tahunItem = el.getAttribute('data-tahun') || '';
                const sumberItem = el.getAttribute('data-sumber-dana') || '';
                const teksItem = el.getAttribute('data-cari') || '';
                const idItem = Number(el.getAttribute('data-id') || 0);

                const cocokJenis = jenisVal === 'semua' || jenisItem === jenisVal;
                const cocokBulan = bulanVal === 'semua' || bulanItem === bulanVal;
                const cocokTahun = tahunVal === 'semua' || tahunItem === tahunVal;
                const cocokSumberDana = sumberDanaVal === 'semua' || sumberItem === sumberDanaVal;
                const cocokCari = kataKunci === '' || teksItem.includes(kataKunci);

                if (cocokJenis && cocokBulan && cocokTahun && cocokSumberDana && cocokCari) {
                    cocokElemen.push(el);
                    const rawObj = semuaTransaksiData.find((d) => d.id_transaksi === idItem);
                    if (rawObj) cocokData.push(rawObj);
                }
            });

            itemCocokTerakhir = cocokData;

            const totalCocok = cocokElemen.length;
            const totalHalaman = Math.max(1, Math.ceil(totalCocok / PER_HALAMAN));
            if (halamanAktif > totalHalaman) halamanAktif = totalHalaman;

            const startIdx = (halamanAktif - 1) * PER_HALAMAN;
            const endIdx = startIdx + PER_HALAMAN;

            itemTransaksiEls.forEach((el) => {
                el.classList.add('hidden');
                el.classList.remove('flex');
            });

            const tampilHalamanIni = cocokElemen.slice(startIdx, endIdx);
            tampilHalamanIni.forEach((el) => {
                el.classList.remove('hidden');
                el.classList.add('flex');
            });

            if (emptyFilterState) {
                emptyFilterState.classList.toggle('hidden', totalCocok > 0 || itemTransaksiEls.length === 0);
            }

            if (badgeTotalTransaksi) {
                badgeTotalTransaksi.textContent = `${totalCocok} transaksi`;
            }

            if (infoTampilan) {
                if (totalCocok === 0) {
                    infoTampilan.textContent = '0 transaksi ditampilkan';
                } else {
                    infoTampilan.textContent = `Menampilkan ${startIdx + 1}–${Math.min(endIdx, totalCocok)} dari ${totalCocok} transaksi (Hal. ${halamanAktif}/${totalHalaman})`;
                }
            }

            if (labelFilterAktif) {
                const bagianJenis = jenisVal === 'masuk' ? 'Uang masuk' : (jenisVal === 'keluar' ? 'Uang keluar' : 'Semua transaksi');
                const bagianBulan = bulanVal === 'semua' ? 'Semua Bulan' : namaBulanMap[bulanVal];
                const bagianTahun = tahunVal === 'semua' ? 'Semua Tahun' : tahunVal;
                const bagianSumber = sumberDanaVal === 'semua' ? 'Semua Sumber Dana' : labelSumberDana(sumberDanaVal);
                labelFilterAktif.textContent = `${bagianJenis} • ${bagianBulan} • ${bagianTahun} • ${bagianSumber}`;
            }

            renderPaginasi(totalCocok);
            perbaruiSpkDanGrafik(cocokData, bulanVal, tahunVal, jenisVal, sumberDanaVal);
        }

        function pilihFilter(jenis) {
            if (selectJenis) {
                selectJenis.value = ['semua', 'masuk', 'keluar'].includes(jenis) ? jenis : 'semua';
            }
            terapkanFilterDanCari(true);
        }

        btnPrevPage?.addEventListener('click', () => {
            if (halamanAktif > 1) {
                halamanAktif--;
                terapkanFilterDanCari(false);
            }
        });

        btnNextPage?.addEventListener('click', () => {
            const totalHalaman = Math.max(1, Math.ceil(itemCocokTerakhir.length / PER_HALAMAN));
            if (halamanAktif < totalHalaman) {
                halamanAktif++;
                terapkanFilterDanCari(false);
            }
        });

        inputCari?.addEventListener('input', () => terapkanFilterDanCari(true));
        selectBulan?.addEventListener('change', () => terapkanFilterDanCari(true));
        selectTahun?.addEventListener('change', () => terapkanFilterDanCari(true));
        selectJenis?.addEventListener('change', () => terapkanFilterDanCari(true));
        selectSumberDana?.addEventListener('change', () => terapkanFilterDanCari(true));

        function pilihFilterSumberDana(sumber) {
            if (!selectSumberDana) return;
            const opsiAda = Array.from(selectSumberDana.options).some((option) => option.value === sumber);
            if (opsiAda) {
                selectSumberDana.value = sumber;
                terapkanFilterDanCari(true);
            }
        }

        const ringkasanSaldoSumberDana = document.getElementById('ringkasanSaldoSumberDana');

        function renderSaldoSumberDana() {
            if (!ringkasanSaldoSumberDana) return;
            const saldoBySumber = new Map();
            semuaTransaksiData.forEach((transaksi) => {
                const sumber = transaksi.sumber_dana || sumberDanaCash;
                const selisih = transaksi.jenis === 'masuk' ? transaksi.nominal : -transaksi.nominal;
                saldoBySumber.set(sumber, (saldoBySumber.get(sumber) || 0) + selisih);
            });

            ringkasanSaldoSumberDana.replaceChildren();
            if (saldoBySumber.size === 0) {
                const kosong = document.createElement('p');
                kosong.className = 'text-sm text-slate-400 py-2';
                kosong.textContent = 'Saldo sumber dana akan tampil setelah transaksi dicatat.';
                ringkasanSaldoSumberDana.appendChild(kosong);
                return;
            }

            Array.from(saldoBySumber.entries())
                .sort(([sumberA], [sumberB]) => sumberA.localeCompare(sumberB, 'id'))
                .forEach(([sumber, saldo]) => {
                    const kartu = document.createElement('button');
                    kartu.type = 'button';
                    kartu.dataset.walletSource = sumber;
                    kartu.className = 'min-w-[180px] text-left p-4 rounded-xl border border-slate-200 hover:border-brand-300 hover:bg-brand-50/40 transition shrink-0';
                    kartu.setAttribute('aria-label', `Filter transaksi sumber dana ${labelSumberDana(sumber)}`);

                    const nama = document.createElement('span');
                    nama.className = 'block text-xs font-semibold text-slate-500 truncate';
                    nama.textContent = labelSumberDana(sumber);
                    const nilai = document.createElement('span');
                    nilai.className = `block mt-2 text-sm font-bold ${saldo >= 0 ? 'text-brand-700' : 'text-rose-600'}`;
                    nilai.textContent = formatRupiahJs(saldo);
                    kartu.append(nama, nilai);
                    ringkasanSaldoSumberDana.appendChild(kartu);
                });
        }
        ringkasanSaldoSumberDana?.addEventListener('click', (event) => {
            const kartu = event.target.closest('[data-wallet-source]');
            if (kartu) pilihFilterSumberDana(kartu.dataset.walletSource);
        });
        try {
            renderSaldoSumberDana();
        } catch (error) {
            console.error('Gagal merender ringkasan saldo per sumber dana.', error);
        }

        // Modal Laporan & Unduh PDF
        const modalLaporan = document.getElementById('modalLaporanTransaksi');
        const btnLihatLaporan = document.getElementById('btnLihatLaporan');
        const btnUnduhPdfLangsung = document.getElementById('btnUnduhPdfLangsung');
        const btnCetakPdfLaporan = document.getElementById('btnCetakPdfLaporan');
        const closeModalLaporanBtn = document.getElementById('closeModalLaporanBtn');
        const batalModalLaporanBtn = document.getElementById('batalModalLaporanBtn');

        function isiKontenLaporan() {
            const bulanVal = selectBulan?.value || 'semua';
            const tahunVal = selectTahun?.value || 'semua';
            const jenisVal = getJenisAktif();
            const sumberDanaVal = selectSumberDana?.value || 'semua';
            const labelSumber = sumberDanaVal === 'semua' ? 'Semua Sumber Dana' : labelSumberDana(sumberDanaVal);
            const labelPeriode = `Periode: ${bulanVal === 'semua' ? 'Semua Bulan' : namaBulanMap[bulanVal]} • ${tahunVal === 'semua' ? 'Semua Tahun' : tahunVal} • Jenis: ${jenisVal === 'semua' ? 'Semua' : (jenisVal === 'masuk' ? 'Uang Masuk' : 'Uang Keluar')} • Sumber dana: ${labelSumber}`;

            const elPeriodeInfo = document.getElementById('laporanPeriodeInfo');
            if (elPeriodeInfo) elPeriodeInfo.textContent = labelPeriode;

            let masuk = 0;
            let keluar = 0;
            itemCocokTerakhir.forEach((d) => {
                if (d.jenis === 'masuk') masuk += d.nominal;
                else keluar += d.nominal;
            });

            const bersih = masuk - keluar;
            const elLapMasuk = document.getElementById('laporanTotalMasuk');
            const elLapKeluar = document.getElementById('laporanTotalKeluar');
            const elLapBersih = document.getElementById('laporanSaldoBersih');
            const elLapSpk = document.getElementById('laporanCatatanSpk');
            const tbodyLap = document.getElementById('tbodyLaporanTransaksi');

            if (elLapMasuk) elLapMasuk.textContent = formatRupiahJs(masuk);
            if (elLapKeluar) elLapKeluar.textContent = formatRupiahJs(keluar);
            if (elLapBersih) elLapBersih.textContent = formatRupiahJs(bersih);
            if (elLapSpk) elLapSpk.textContent = document.getElementById('teksRekomendasiSpk')?.textContent || '-';

            if (tbodyLap) {
                tbodyLap.replaceChildren();
                if (itemCocokTerakhir.length === 0) {
                    const row = document.createElement('tr');
                    const cell = document.createElement('td');
                    cell.colSpan = 6;
                    cell.className = 'py-6 px-4 text-center text-slate-400';
                    cell.textContent = 'Tidak ada data transaksi pada filter ini.';
                    row.appendChild(cell);
                    tbodyLap.appendChild(row);
                } else {
                    itemCocokTerakhir.forEach((item, idx) => {
                        const isMasuk = item.jenis === 'masuk';
                        const row = document.createElement('tr');
                        const cells = [{
                                text: String(idx + 1),
                                className: 'py-2.5 px-3.5 text-slate-500'
                            },
                            {
                                text: item.tanggal_tampil,
                                className: 'py-2.5 px-3.5 text-slate-600'
                            },
                            {
                                text: item.keterangan,
                                className: 'py-2.5 px-3.5 font-medium text-slate-800'
                            },
                            {
                                text: labelSumberDana(item.sumber_dana || sumberDanaCash),
                                className: 'py-2.5 px-3.5 text-slate-600'
                            },
                            {
                                text: isMasuk ? 'Uang masuk' : 'Uang keluar',
                                className: `py-2.5 px-3.5 ${isMasuk ? 'text-brand-700 font-semibold' : 'text-amber-600 font-semibold'}`
                            },
                            {
                                text: item.nominal_tampil,
                                className: `py-2.5 px-3.5 text-right font-semibold ${isMasuk ? 'text-brand-700' : 'text-slate-900'}`
                            },
                        ];
                        cells.forEach(({
                            text,
                            className
                        }) => {
                            const cell = document.createElement('td');
                            cell.className = className;
                            cell.textContent = text || '';
                            row.appendChild(cell);
                        });
                        tbodyLap.appendChild(row);
                    });
                }
            }
        }

        function bukaModalLaporan() {
            isiKontenLaporan();
            modalLaporan?.classList.remove('hidden');
            modalLaporan?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalLaporan() {
            modalLaporan?.classList.add('hidden');
            modalLaporan?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        btnLihatLaporan?.addEventListener('click', bukaModalLaporan);
        closeModalLaporanBtn?.addEventListener('click', tutupModalLaporan);
        batalModalLaporanBtn?.addEventListener('click', tutupModalLaporan);

        btnUnduhPdfLangsung?.addEventListener('click', () => {
            isiKontenLaporan();
            window.print();
        });

        btnCetakPdfLaporan?.addEventListener('click', () => {
            window.print();
        });

        // Sinkronisasi Waktu Perangkat Saat Ini
        const nominalInput = document.getElementById('nominalTransaksi');
        const tanggalInput = document.getElementById('tanggalTransaksi');
        const jamInput = document.getElementById('jamTransaksi');
        const inputsTanggalPerangkat = document.querySelectorAll('.input-tanggal-perangkat');
        const inputsJamPerangkat = document.querySelectorAll('.input-jam-perangkat');

        let tanggalDiubahManual = false;
        let jamDiubahManual = false;

        tanggalInput?.addEventListener('input', () => {
            tanggalDiubahManual = tanggalInput.value.trim() !== '';
        });

        jamInput?.addEventListener('input', () => {
            jamDiubahManual = jamInput.value.trim() !== '';
        });

        function ambilWaktuPerangkat() {
            const sekarang = new Date();
            const tahun = sekarang.getFullYear();
            const bulan = String(sekarang.getMonth() + 1).padStart(2, '0');
            const hari = String(sekarang.getDate()).padStart(2, '0');
            const jam = String(sekarang.getHours()).padStart(2, '0');
            const menit = String(sekarang.getMinutes()).padStart(2, '0');
            const detik = String(sekarang.getSeconds()).padStart(2, '0');

            return {
                tanggal: `${tahun}-${bulan}-${hari}`,
                jamMenit: `${jam}:${menit}`,
                jamLengkap: `${jam}:${menit}:${detik}`
            };
        }

        function sinkronWaktuSekarang(paksa = false) {
            const waktu = ambilWaktuPerangkat();

            inputsTanggalPerangkat.forEach((el) => {
                el.value = waktu.tanggal;
            });
            inputsJamPerangkat.forEach((el) => {
                el.value = waktu.jamLengkap;
            });

            if (tanggalInput && (paksa || !tanggalDiubahManual || tanggalInput.value.trim() === '')) {
                tanggalInput.value = waktu.tanggal;
            }
            if (jamInput && (paksa || !jamDiubahManual || jamInput.value.trim() === '')) {
                jamInput.value = waktu.jamMenit;
            }
        }

        const modalTransaksi = document.getElementById('modalTambahTransaksi');
        setInterval(() => {
            const modalTerbuka = modalTransaksi && !modalTransaksi.classList.contains('hidden');
            if (modalTerbuka) {
                sinkronWaktuSekarang(false);
            }
        }, 15000);

        // Modal Tambah Transaksi (CREATE)
        const closeModalTransaksiBtn = document.getElementById('closeModalTransaksiBtn');
        const batalModalTransaksiBtn = document.getElementById('batalModalTransaksiBtn');
        const radioMasuk = document.getElementById('radioMasuk');
        const radioKeluar = document.getElementById('radioKeluar');
        const cardJenisMasuk = document.getElementById('cardJenisMasuk');
        const cardJenisKeluar = document.getElementById('cardJenisKeluar');

        function updateJenisCardState() {
            const isMasuk = radioMasuk?.checked;
            const isKeluar = radioKeluar?.checked;

            cardJenisMasuk?.classList.toggle('border-brand-600', Boolean(isMasuk));
            cardJenisMasuk?.classList.toggle('bg-brand-50/40', Boolean(isMasuk));

            cardJenisKeluar?.classList.toggle('border-brand-600', Boolean(isKeluar));
            cardJenisKeluar?.classList.toggle('bg-brand-50/40', Boolean(isKeluar));
        }

        function openModalTransaksi() {
            tanggalDiubahManual = false;
            jamDiubahManual = false;
            sinkronWaktuSekarang(true);
            const sumberAktif = selectSumberDana?.value && selectSumberDana.value !== 'semua' ?
                selectSumberDana.value : sumberDanaCash;
            aturSumberDanaModal(sumberDanaTambah, sumberDanaKustomTambah, sumberAktif);
            if (cariSumberDanaTambah) cariSumberDanaTambah.value = '';
            filterOpsiSumberDana(cariSumberDanaTambah, sumberDanaTambah);
            updateJenisCardState();
            modalTransaksi?.classList.remove('hidden');
            modalTransaksi?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function closeModalTransaksi() {
            modalTransaksi?.classList.add('hidden');
            modalTransaksi?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        closeModalTransaksiBtn?.addEventListener('click', closeModalTransaksi);
        batalModalTransaksiBtn?.addEventListener('click', closeModalTransaksi);

        radioMasuk?.addEventListener('change', updateJenisCardState);
        radioKeluar?.addEventListener('change', updateJenisCardState);

        nominalInput?.addEventListener('input', () => {
            const angkaBersih = nominalInput.value.replace(/[^0-9]/g, '');
            if (angkaBersih === '') {
                nominalInput.value = '';
                return;
            }
            nominalInput.value = Number(angkaBersih).toLocaleString('id-ID');
        });

        // Modal Edit Transaksi (UPDATE)
        const modalEdit = document.getElementById('modalEditTransaksi');
        const closeModalEditBtn = document.getElementById('closeModalEditBtn');
        const batalModalEditBtn = document.getElementById('batalModalEditBtn');
        const editIdInput = document.getElementById('editIdTransaksi');
        const editRadioMasuk = document.getElementById('editRadioMasuk');
        const editRadioKeluar = document.getElementById('editRadioKeluar');
        const editCardMasuk = document.getElementById('editCardJenisMasuk');
        const editCardKeluar = document.getElementById('editCardJenisKeluar');
        const editTanggalInput = document.getElementById('editTanggalTransaksi');
        const editJamInput = document.getElementById('editJamTransaksi');
        const editNominalInput = document.getElementById('editNominalTransaksi');
        const editKeteranganInput = document.getElementById('editKeteranganTransaksi');
        const sumberDanaTambah = document.getElementById('sumberDanaTambah');
        const sumberDanaKustomTambah = document.getElementById('sumberDanaKustomTambah');
        const wrapSumberDanaKustomTambah = document.getElementById('wrapSumberDanaKustomTambah');
        const cariSumberDanaTambah = document.getElementById('cariSumberDanaTambah');
        const sumberDanaEdit = document.getElementById('editSumberDana');
        const sumberDanaKustomEdit = document.getElementById('sumberDanaKustomEdit');
        const wrapSumberDanaKustomEdit = document.getElementById('wrapSumberDanaKustomEdit');
        const cariSumberDanaEdit = document.getElementById('cariSumberDanaEdit');

        function aturSumberDanaModal(select, inputKustom, sumber) {
            if (!select || !inputKustom) return;
            const pilihanTersedia = Array.from(select.options).some((option) => option.value === sumber);
            select.value = pilihanTersedia ? sumber : '__custom__';
            inputKustom.value = pilihanTersedia ? '' : sumber;
            const kustomAktif = select.value === '__custom__';
            const wrap = select.id === 'sumberDanaTambah' ? wrapSumberDanaKustomTambah : wrapSumberDanaKustomEdit;
            wrap?.classList.toggle('hidden', !kustomAktif);
            inputKustom.required = kustomAktif;
        }

        function filterOpsiSumberDana(input, select) {
            if (!input || !select) return;
            const query = input.value.trim().toLocaleLowerCase('id');
            Array.from(select.options).forEach((option) => {
                if (!option.value || option.value === '__custom__') {
                    option.hidden = false;
                    return;
                }
                option.hidden = query !== '' && !option.textContent.toLocaleLowerCase('id').includes(query);
            });
            Array.from(select.querySelectorAll('optgroup')).forEach((group) => {
                group.hidden = !Array.from(group.options).some((option) => !option.hidden);
            });
        }

        function sambungkanPencarianSumberDana(input, select, inputKustom, wrap) {
            input?.addEventListener('input', () => filterOpsiSumberDana(input, select));
            select?.addEventListener('change', () => {
                const kustomAktif = select.value === '__custom__';
                wrap?.classList.toggle('hidden', !kustomAktif);
                if (inputKustom) {
                    inputKustom.required = kustomAktif;
                    if (!kustomAktif) inputKustom.value = '';
                }
            });
        }

        sambungkanPencarianSumberDana(cariSumberDanaTambah, sumberDanaTambah, sumberDanaKustomTambah, wrapSumberDanaKustomTambah);
        sambungkanPencarianSumberDana(cariSumberDanaEdit, sumberDanaEdit, sumberDanaKustomEdit, wrapSumberDanaKustomEdit);

        // Modal Pindah Saldo (TRANSFER)
        const modalPindahSaldo = document.getElementById('modalPindahSaldo');
        const formPindahSaldo = document.getElementById('formPindahSaldo');
        const closeModalPindahSaldoBtn = document.getElementById('closeModalPindahSaldoBtn');
        const batalModalPindahSaldoBtn = document.getElementById('batalModalPindahSaldoBtn');
        const btnSwapSumberDana = document.getElementById('btnSwapSumberDana');
        const sumberDanaAsal = document.getElementById('sumberDanaAsal');
        const sumberDanaTujuan = document.getElementById('sumberDanaTujuan');
        const sumberDanaAsalKustom = document.getElementById('sumberDanaAsalKustom');
        const sumberDanaTujuanKustom = document.getElementById('sumberDanaTujuanKustom');
        const wrapSumberDanaAsalKustom = document.getElementById('wrapSumberDanaAsalKustom');
        const wrapSumberDanaTujuanKustom = document.getElementById('wrapSumberDanaTujuanKustom');
        const cariSumberDanaAsal = document.getElementById('cariSumberDanaAsal');
        const cariSumberDanaTujuan = document.getElementById('cariSumberDanaTujuan');
        const saldoTersediaPindah = document.getElementById('saldoTersediaPindah');
        const nominalPindahSaldo = document.getElementById('nominalPindahSaldo');
        const peringatanNominalPindahSaldo = document.getElementById('peringatanNominalPindahSaldo');
        const tanggalPindahSaldo = document.getElementById('tanggalPindahSaldo');

        function sumberEfektifPindah(select, inputKustom) {
            if (!select) return '';
            return select.value === '__custom__' ? (inputKustom?.value || '').trim() : select.value;
        }

        function aturSumberPindah(select, inputKustom, wrap, sumber) {
            if (!select || !inputKustom) return;
            const adaDiDaftar = Array.from(select.options).some((option) => option.value === sumber);
            select.value = sumber === '' ? '' : (adaDiDaftar ? sumber : '__custom__');
            const manual = select.value === '__custom__';
            inputKustom.value = manual ? sumber : '';
            inputKustom.required = manual;
            wrap?.classList.toggle('hidden', !manual);
        }

        function saldoSumberDanaTerpilih(sumber) {
            const sumberNormal = sumber.toLocaleLowerCase('id');
            const transaksiSumber = semuaTransaksiData.filter((transaksi) =>
                (transaksi.sumber_dana || sumberDanaCash).toLocaleLowerCase('id') === sumberNormal
            );
            const saldo = transaksiSumber.reduce((total, transaksi) =>
                total + (transaksi.jenis === 'masuk' ? Number(transaksi.nominal) : -Number(transaksi.nominal)), 0
            );
            return {
                saldo,
                tercatat: transaksiSumber.length > 0
            };
        }

        function perbaruiSaldoDanValidasiPindah() {
            const asal = sumberEfektifPindah(sumberDanaAsal, sumberDanaAsalKustom);
            const tujuan = sumberEfektifPindah(sumberDanaTujuan, sumberDanaTujuanKustom);
            const infoSaldo = saldoSumberDanaTerpilih(asal);
            const nominal = Number((nominalPindahSaldo?.value || '').replace(/[^0-9]/g, '')) || 0;

            if (saldoTersediaPindah) {
                saldoTersediaPindah.textContent = asal ?
                    `Saldo tersedia: ${formatRupiahJs(infoSaldo.saldo)}${infoSaldo.tercatat ? '' : ' (belum ada riwayat)'}` :
                    'Saldo tersedia: pilih sumber dana asal.';
            }

            let pesan = '';
            if (asal && tujuan && asal.toLocaleLowerCase('id') === tujuan.toLocaleLowerCase('id')) {
                pesan = 'Sumber dana asal dan tujuan tidak boleh sama.';
            } else if (nominal > 0 && (!infoSaldo.tercatat || nominal > infoSaldo.saldo)) {
                pesan = `Nominal melebihi saldo tersedia (${formatRupiahJs(infoSaldo.saldo)}).`;
            }
            if (peringatanNominalPindahSaldo) {
                peringatanNominalPindahSaldo.textContent = pesan;
                peringatanNominalPindahSaldo.classList.toggle('hidden', pesan === '');
            }
            return {
                asal,
                tujuan,
                nominal,
                saldo: infoSaldo.saldo,
                tercatat: infoSaldo.tercatat,
                pesan
            };
        }

        function sinkronSumberPindah(select, inputKustom, wrap) {
            const manual = select?.value === '__custom__';
            wrap?.classList.toggle('hidden', !manual);
            if (inputKustom) {
                inputKustom.required = manual;
                if (!manual) inputKustom.value = '';
            }
            perbaruiSaldoDanValidasiPindah();
        }

        sambungkanPencarianSumberDana(cariSumberDanaAsal, sumberDanaAsal, sumberDanaAsalKustom, wrapSumberDanaAsalKustom);
        sambungkanPencarianSumberDana(cariSumberDanaTujuan, sumberDanaTujuan, sumberDanaTujuanKustom, wrapSumberDanaTujuanKustom);
        sumberDanaAsal?.addEventListener('change', () => sinkronSumberPindah(sumberDanaAsal, sumberDanaAsalKustom, wrapSumberDanaAsalKustom));
        sumberDanaTujuan?.addEventListener('change', () => sinkronSumberPindah(sumberDanaTujuan, sumberDanaTujuanKustom, wrapSumberDanaTujuanKustom));
        sumberDanaAsalKustom?.addEventListener('input', perbaruiSaldoDanValidasiPindah);
        sumberDanaTujuanKustom?.addEventListener('input', perbaruiSaldoDanValidasiPindah);
        nominalPindahSaldo?.addEventListener('input', () => {
            const angka = nominalPindahSaldo.value.replace(/[^0-9]/g, '');
            nominalPindahSaldo.value = angka === '' ? '' : Number(angka).toLocaleString('id-ID');
            perbaruiSaldoDanValidasiPindah();
        });

        btnSwapSumberDana?.addEventListener('click', () => {
            const asal = sumberEfektifPindah(sumberDanaAsal, sumberDanaAsalKustom);
            const tujuan = sumberEfektifPindah(sumberDanaTujuan, sumberDanaTujuanKustom);
            aturSumberPindah(sumberDanaAsal, sumberDanaAsalKustom, wrapSumberDanaAsalKustom, tujuan);
            aturSumberPindah(sumberDanaTujuan, sumberDanaTujuanKustom, wrapSumberDanaTujuanKustom, asal);
            perbaruiSaldoDanValidasiPindah();
        });

        function openModalPindahSaldo() {
            tutupModalLainnya(modalPindahSaldo);
            formPindahSaldo?.reset();
            aturSumberPindah(sumberDanaAsal, sumberDanaAsalKustom, wrapSumberDanaAsalKustom, '');
            aturSumberPindah(sumberDanaTujuan, sumberDanaTujuanKustom, wrapSumberDanaTujuanKustom, '');
            if (cariSumberDanaAsal) cariSumberDanaAsal.value = '';
            if (cariSumberDanaTujuan) cariSumberDanaTujuan.value = '';
            filterOpsiSumberDana(cariSumberDanaAsal, sumberDanaAsal);
            filterOpsiSumberDana(cariSumberDanaTujuan, sumberDanaTujuan);
            const waktu = ambilWaktuPerangkat();
            if (tanggalPindahSaldo) tanggalPindahSaldo.value = waktu.tanggal;
            const inputTanggalPerangkat = formPindahSaldo?.querySelector('.input-tanggal-perangkat');
            const inputJamPerangkat = formPindahSaldo?.querySelector('.input-jam-perangkat');
            if (inputTanggalPerangkat) inputTanggalPerangkat.value = waktu.tanggal;
            if (inputJamPerangkat) inputJamPerangkat.value = waktu.jamLengkap;
            if (peringatanNominalPindahSaldo) {
                peringatanNominalPindahSaldo.textContent = '';
                peringatanNominalPindahSaldo.classList.add('hidden');
            }
            perbaruiSaldoDanValidasiPindah();
            modalPindahSaldo?.classList.remove('hidden');
            modalPindahSaldo?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        window.openModalPindahSaldo = openModalPindahSaldo;

        function closeModalPindahSaldo() {
            modalPindahSaldo?.classList.add('hidden');
            modalPindahSaldo?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        closeModalPindahSaldoBtn?.addEventListener('click', closeModalPindahSaldo);
        batalModalPindahSaldoBtn?.addEventListener('click', closeModalPindahSaldo);

        formPindahSaldo?.addEventListener('submit', (event) => {
            const transfer = perbaruiSaldoDanValidasiPindah();
            if (!transfer.asal || !transfer.tujuan || transfer.nominal <= 0 ||
                !transfer.tercatat || transfer.nominal > transfer.saldo || transfer.pesan !== '') {
                event.preventDefault();
                event.stopImmediatePropagation();
                if (peringatanNominalPindahSaldo && transfer.pesan === '') {
                    peringatanNominalPindahSaldo.textContent = 'Pilih dua sumber dana yang berbeda dan masukkan nominal yang valid serta tersedia.';
                    peringatanNominalPindahSaldo.classList.remove('hidden');
                }
            }
        });

        function updateEditJenisCardState() {
            const isMasuk = editRadioMasuk?.checked;
            const isKeluar = editRadioKeluar?.checked;

            editCardMasuk?.classList.toggle('border-brand-600', Boolean(isMasuk));
            editCardMasuk?.classList.toggle('bg-brand-50/40', Boolean(isMasuk));

            editCardKeluar?.classList.toggle('border-brand-600', Boolean(isKeluar));
            editCardKeluar?.classList.toggle('bg-brand-50/40', Boolean(isKeluar));
        }

        function tutupModalLainnya(modalAktif) {
            document.querySelectorAll('[role="dialog"].fixed').forEach((modal) => {
                if (modal !== modalAktif) {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                }
            });
        }

        function bukaModalEdit(tombol) {
            if (!(tombol instanceof Element)) return;
            try {
                tutupModalLainnya(modalEdit);
            } catch (error) {
                console.error('Gagal menutup modal lain sebelum edit transaksi.', error);
            }

            const id = tombol.getAttribute('data-id') || '';
            const jenis = tombol.getAttribute('data-jenis') || 'keluar';
            const tanggal = tombol.getAttribute('data-tanggal') || '';
            const jam = tombol.getAttribute('data-jam') || '';
            const nominal = tombol.getAttribute('data-nominal') || '0';
            const keterangan = tombol.getAttribute('data-keterangan') || '';
            const sumberDana = tombol.getAttribute('data-sumber-dana') || sumberDanaCash;

            if (editIdInput) editIdInput.value = id;
            if (sumberDanaEdit) {
                const pilihanTersedia = Array.from(sumberDanaEdit.options).some((option) => option.value === sumberDana);
                sumberDanaEdit.value = pilihanTersedia ? sumberDana : '__custom__';
            }
            if (sumberDanaKustomEdit) {
                sumberDanaKustomEdit.value = sumberDanaEdit?.value === '__custom__' ? sumberDana : '';
                sumberDanaKustomEdit.required = sumberDanaEdit?.value === '__custom__';
            }
            wrapSumberDanaKustomEdit?.classList.toggle('hidden', sumberDanaEdit?.value !== '__custom__');
            if (cariSumberDanaEdit) cariSumberDanaEdit.value = '';
            if (editRadioMasuk) editRadioMasuk.checked = jenis === 'masuk';
            if (editRadioKeluar) editRadioKeluar.checked = jenis !== 'masuk';
            if (editTanggalInput) editTanggalInput.value = tanggal;
            if (editJamInput) editJamInput.value = jam;
            if (editNominalInput) {
                const angka = String(nominal).replace(/[^0-9]/g, '');
                editNominalInput.value = angka ? Number(angka).toLocaleString('id-ID') : '';
            }
            if (editKeteranganInput) editKeteranganInput.value = keterangan;

            modalEdit?.classList.remove('hidden');
            modalEdit?.classList.add('flex');
            document.body.classList.add('overflow-hidden');

            try {
                sinkronWaktuSekarang(false);
            } catch (error) {
                console.error('Gagal menyinkronkan waktu saat membuka edit transaksi.', error);
            }
            try {
                aturSumberDanaModal(sumberDanaEdit, sumberDanaKustomEdit, sumberDana);
            } catch (error) {
                console.error('Gagal mengatur sumber dana edit transaksi.', error);
            }
            try {
                filterOpsiSumberDana(cariSumberDanaEdit, sumberDanaEdit);
            } catch (error) {
                console.error('Gagal memfilter opsi sumber dana edit transaksi.', error);
            }
            try {
                updateEditJenisCardState();
            } catch (error) {
                console.error('Gagal memperbarui tampilan jenis edit transaksi.', error);
            }
        }

        window.bukaModalEdit = bukaModalEdit;

        function tutupModalEdit() {
            modalEdit?.classList.add('hidden');
            modalEdit?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        closeModalEditBtn?.addEventListener('click', tutupModalEdit);
        batalModalEditBtn?.addEventListener('click', tutupModalEdit);
        editRadioMasuk?.addEventListener('change', updateEditJenisCardState);
        editRadioKeluar?.addEventListener('change', updateEditJenisCardState);

        editNominalInput?.addEventListener('input', () => {
            const angkaBersih = editNominalInput.value.replace(/[^0-9]/g, '');
            if (angkaBersih === '') {
                editNominalInput.value = '';
                return;
            }
            editNominalInput.value = Number(angkaBersih).toLocaleString('id-ID');
        });

        // Modal Hapus Transaksi (DELETE)
        const modalHapus = document.getElementById('modalHapusTransaksi');
        const batalModalHapusBtn = document.getElementById('batalModalHapusBtn');
        const hapusIdInput = document.getElementById('hapusIdTransaksi');
        const hapusJudulEl = document.getElementById('hapusJudulTransaksi');
        const hapusNominalEl = document.getElementById('hapusNominalTransaksi');
        const formTambahTransaksi = document.getElementById('formTambahTransaksi');
        const formEditTransaksi = document.getElementById('formEditTransaksi');
        const formHapusTransaksi = document.getElementById('formHapusTransaksi');

        function bukaModalHapus(tombol) {
            if (!(tombol instanceof Element)) return;
            try {
                tutupModalLainnya(modalHapus);
            } catch (error) {
                console.error('Gagal menutup modal lain sebelum hapus transaksi.', error);
            }

            const id = tombol.getAttribute('data-id') || '';
            const judul = tombol.getAttribute('data-judul') || 'Transaksi';
            const nominal = tombol.getAttribute('data-nominal') || '';

            if (hapusIdInput) hapusIdInput.value = id;
            if (hapusJudulEl) hapusJudulEl.textContent = judul;
            if (hapusNominalEl) hapusNominalEl.textContent = nominal;

            modalHapus?.classList.remove('hidden');
            modalHapus?.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        window.bukaModalHapus = bukaModalHapus;

        function tutupModalHapus() {
            modalHapus?.classList.add('hidden');
            modalHapus?.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        batalModalHapusBtn?.addEventListener('click', tutupModalHapus);

        [formTambahTransaksi, formEditTransaksi, formHapusTransaksi, formPindahSaldo].forEach((form) => {
            form?.addEventListener('submit', (event) => {
                if (form.dataset.submitting === 'true') {
                    event.preventDefault();
                    return;
                }
                form.dataset.submitting = 'true';
                const tombol = form.querySelector('button[type="submit"]');
                if (tombol) {
                    tombol.disabled = true;
                    tombol.setAttribute('aria-busy', 'true');
                    tombol.innerHTML = `<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>${tombol.dataset.loadingText || 'Memproses...'}</span>`;
                }
            });
        });

        [modalTransaksi, modalEdit, modalHapus, modalPindahSaldo, modalKontributor, modalLaporan].forEach((m) => {
            m?.addEventListener('click', (e) => {
                if (e.target === m) {
                    closeModalTransaksi();
                    tutupModalEdit();
                    tutupModalHapus();
                    closeModalPindahSaldo();
                    closeModalKontributor();
                    tutupModalLaporan();
                }
            });
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeModalTransaksi();
                tutupModalEdit();
                tutupModalHapus();
                closeModalPindahSaldo();
                closeModalKontributor();
                tutupModalLaporan();
            }
        });

        // Inisialisasi awal filter, SPK & paginasi
        try {
            terapkanFilterDanCari(true);
        } catch (error) {
            console.error('Gagal menginisialisasi filter dan analisis transaksi.', error);
        }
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