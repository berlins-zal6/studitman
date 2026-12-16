<?php
function default_preferensi_notifikasi_bersama(): array
{
    return [
        'tugas' => 1,
        'jadwal' => 0,
        'keuangan' => 0,
        'pengingat' => '1d',
    ];
}

function pastikan_tabel_preferensi_notifikasi_bersama(mysqli $koneksi): bool
{
    static $siap = null;
    if ($siap !== null) {
        return $siap;
    }

    $sql = "CREATE TABLE IF NOT EXISTS preferensi_notifikasi (
        id_pengguna INT NOT NULL PRIMARY KEY,
        tugas TINYINT(1) NOT NULL DEFAULT 1,
        jadwal TINYINT(1) NOT NULL DEFAULT 0,
        keuangan TINYINT(1) NOT NULL DEFAULT 0,
        pengingat ENUM('none','1d','3h','both') NOT NULL DEFAULT '1d',
        diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $siap = mysqli_query($koneksi, $sql) === true;
    if (!$siap) {
        error_log('Gagal memastikan tabel preferensi notifikasi: ' . mysqli_error($koneksi));
    }
    return $siap;
}

function ambil_preferensi_notifikasi_bersama(mysqli $koneksi, int $id_pengguna): array
{
    $default = default_preferensi_notifikasi_bersama();
    if (!pastikan_tabel_preferensi_notifikasi_bersama($koneksi)) {
        return $default;
    }

    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT tugas, jadwal, keuangan, pengingat FROM preferensi_notifikasi WHERE id_pengguna = ? LIMIT 1"
    );
    if (!$stmt) {
        error_log('Gagal membaca preferensi notifikasi: ' . mysqli_error($koneksi));
        return $default;
    }
    mysqli_stmt_bind_param($stmt, 'i', $id_pengguna);
    if (!mysqli_stmt_execute($stmt)) {
        error_log('Gagal membaca preferensi notifikasi: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return $default;
    }
    $result = mysqli_stmt_get_result($stmt);
    $row = $result instanceof mysqli_result ? mysqli_fetch_assoc($result) : null;
    if ($result instanceof mysqli_result) {
        mysqli_free_result($result);
    }
    mysqli_stmt_close($stmt);

    if (!is_array($row)) {
        return $default;
    }
    $row['tugas'] = (int) $row['tugas'] === 1 ? 1 : 0;
    $row['jadwal'] = (int) $row['jadwal'] === 1 ? 1 : 0;
    $row['keuangan'] = (int) $row['keuangan'] === 1 ? 1 : 0;
    if (!in_array($row['pengingat'], ['none', '1d', '3h', 'both'], true)) {
        $row['pengingat'] = '1d';
    }
    return $row;
}

function ambil_notifikasi_pengguna_bersama(mysqli $koneksi, int $id_pengguna, ?array $preferensi = null): array
{
    $preferensi = $preferensi ?? ambil_preferensi_notifikasi_bersama($koneksi, $id_pengguna);
    $notifikasi = [];
    $sekarang = time();
    $ambang_tugas = match ($preferensi['pengingat'] ?? '1d') {
        '3h' => 10800,
        'both' => 86400,
        'none' => 0,
        default => 86400,
    };

    if (($preferensi['tugas'] ?? 0) === 1 && $ambang_tugas > 0) {
        $stmt = mysqli_prepare(
            $koneksi,
            "SELECT id_tugas, nama_mata_kuliah, deskripsi_tugas, tenggat_waktu
             FROM tugas
             WHERE id_pengguna = ? AND status_pengerjaan <> 'selesai' AND tenggat_waktu IS NOT NULL
             ORDER BY tenggat_waktu ASC
             LIMIT 100"
        );
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $id_pengguna);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if ($result instanceof mysqli_result) {
                    while ($row = mysqli_fetch_assoc($result)) {
                        $deadline = strtotime((string) $row['tenggat_waktu']);
                        $selisih = $deadline === false ? PHP_INT_MAX : $deadline - $sekarang;
                        $pilihan_waktu = (string) ($preferensi['pengingat'] ?? '1d');
                        $fase_pengingat = '';
                        if ($pilihan_waktu === 'both' && $selisih > 10800 && $selisih <= 86400) {
                            $fase_pengingat = 'h1';
                        } elseif ($pilihan_waktu === 'both' && $selisih > 0 && $selisih <= 10800) {
                            $fase_pengingat = '3h';
                        } elseif ($pilihan_waktu !== 'both' && $selisih > 0 && $selisih <= $ambang_tugas) {
                            $fase_pengingat = $pilihan_waktu;
                        }
                        if ($fase_pengingat === '') {
                            continue;
                        }
                        $id_pengingat = 'tugas_' . (int) $row['id_tugas'] . '_' . $fase_pengingat;
                        $label_pengingat = $fase_pengingat === 'h1' ? 'H-1' : ($fase_pengingat === '3h' ? '3 jam lagi' : 'Mendekati tenggat');
                        $notifikasi[] = [
                            'id' => $id_pengingat,
                            'kategori' => 'tugas',
                            'tingkat' => $selisih <= 10800 ? 'mendesak' : 'perkuliahan',
                            'judul' => 'Pengingat ' . $label_pengingat . ' · ' . trim((string) ($row['nama_mata_kuliah'] ?? 'Mata Kuliah')),
                            'pesan' => trim((string) ($row['deskripsi_tugas'] ?? 'Tugas perkuliahan')) . ' · Tenggat ' . format_tanggal_id_bersama((string) $row['tenggat_waktu']) . ' WITA',
                            'waktu_raw' => (string) $row['tenggat_waktu'],
                            'sort_ts' => $deadline,
                            'tautan' => 'tugas.php?cari=' . rawurlencode(trim((string) ($row['nama_mata_kuliah'] ?? ''))),
                            'label_link' => 'Buka Tugas',
                        ];
                    }
                    mysqli_free_result($result);
                }
            } else {
                error_log('Gagal mengambil pengingat tugas: ' . mysqli_stmt_error($stmt));
            }
            mysqli_stmt_close($stmt);
        } else {
            error_log('Gagal menyiapkan pengingat tugas: ' . mysqli_error($koneksi));
        }
    }

    if (($preferensi['jadwal'] ?? 0) === 1) {
        $hari = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $hari_ini = $hari[(int) date('N')] ?? 'Senin';
        $stmt = mysqli_prepare(
            $koneksi,
            "SELECT id_data_mata_kuliah, nama_mata_kuliah, jam_mulai
             FROM data_mata_kuliah WHERE id_pengguna = ? AND hari = ? ORDER BY jam_mulai ASC"
        );
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'is', $id_pengguna, $hari_ini);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if ($result instanceof mysqli_result) {
                    while ($row = mysqli_fetch_assoc($result)) {
                        $mulai = strtotime(date('Y-m-d') . ' ' . (string) $row['jam_mulai']);
                        $selisih = $mulai === false ? -1 : $mulai - $sekarang;
                        if ($selisih < 0 || $selisih > 7200) {
                            continue;
                        }
                        $notifikasi[] = [
                            'id' => 'jadwal_' . (int) $row['id_data_mata_kuliah'] . '_' . date('Ymd'),
                            'kategori' => 'jadwal',
                            'tingkat' => 'perkuliahan',
                            'judul' => 'Kuliah segera · ' . trim((string) $row['nama_mata_kuliah']),
                            'pesan' => 'Mulai pukul ' . date('H:i', $mulai) . ' WITA.',
                            'waktu_raw' => date('Y-m-d H:i:s', $mulai),
                            'sort_ts' => $mulai,
                            'tautan' => 'jadwal_mata_kuliah.php',
                            'label_link' => 'Buka Jadwal',
                        ];
                    }
                    mysqli_free_result($result);
                }
            } else {
                error_log('Gagal mengambil pengingat jadwal: ' . mysqli_stmt_error($stmt));
            }
            mysqli_stmt_close($stmt);
        } else {
            error_log('Gagal menyiapkan pengingat jadwal: ' . mysqli_error($koneksi));
        }
    }

    if (($preferensi['keuangan'] ?? 0) === 1) {
        $stmt = mysqli_prepare(
            $koneksi,
            "SELECT id_transaksi, jenis_transaksi, kategori, nominal, keterangan, tanggal_transaksi
             FROM transaksi
             WHERE id_pengguna = ? AND kategori NOT IN ('Transfer Masuk', 'Transfer Keluar')
             ORDER BY tanggal_transaksi DESC LIMIT 100"
        );
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $id_pengguna);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                if ($result instanceof mysqli_result) {
                    while ($row = mysqli_fetch_assoc($result)) {
                        $waktu_transaksi = strtotime((string) $row['tanggal_transaksi']);
                        if ($waktu_transaksi === false || $waktu_transaksi < $sekarang - 86400) {
                            continue;
                        }
                        $jenis = mb_strtolower(trim((string) $row['jenis_transaksi']), 'UTF-8');
                        $arah = in_array($jenis, ['masuk', 'pemasukan', 'saldo_masuk', 'debit'], true) ? 'Masuk' : 'Keluar';
                        $notifikasi[] = [
                            'id' => 'trx_' . (int) $row['id_transaksi'],
                            'kategori' => 'keuangan',
                            'tingkat' => 'info',
                            'judul' => 'Transaksi ' . $arah . ' · Rp ' . number_format((float) $row['nominal'], 0, ',', '.'),
                            'pesan' => trim((string) ($row['keterangan'] ?? 'Transaksi')) . ' · ' . trim((string) ($row['kategori'] ?? '')),
                            'waktu_raw' => (string) $row['tanggal_transaksi'],
                            'sort_ts' => $waktu_transaksi,
                            'tautan' => 'transaksi.php',
                            'label_link' => 'Buka Transaksi',
                        ];
                    }
                    mysqli_free_result($result);
                }
            } else {
                error_log('Gagal mengambil notifikasi keuangan: ' . mysqli_stmt_error($stmt));
            }
            mysqli_stmt_close($stmt);
        } else {
            error_log('Gagal menyiapkan notifikasi keuangan: ' . mysqli_error($koneksi));
        }
    }

    return $notifikasi;
}

function hitung_notifikasi_belum_dibaca(mysqli $koneksi, int $id_pengguna): int
{
    $session_key = 'studitman_notif_state_' . $id_pengguna;
    $dibaca = $_SESSION[$session_key]['dibaca'] ?? [];
    $dihapus = $_SESSION[$session_key]['dihapus'] ?? [];
    $dibaca = is_array($dibaca) ? $dibaca : [];
    $dihapus = is_array($dihapus) ? $dihapus : [];

    $notifikasi = ambil_notifikasi_pengguna_bersama($koneksi, $id_pengguna);
    $jumlah = 0;
    foreach ($notifikasi as $item) {
        $id = (string) $item['id'];
        if (!in_array($id, $dihapus, true) && !in_array($id, $dibaca, true)) {
            $jumlah++;
        }
    }
    return $jumlah;
}

function format_tanggal_id_bersama(?string $tanggal, bool $dengan_waktu = true): string
{
    if ($tanggal === null || trim($tanggal) === '') {
        return '-';
    }
    $timestamp = strtotime($tanggal);
    if ($timestamp === false) {
        return '-';
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $hasil = date('d', $timestamp) . ' ' . $bulan[(int) date('n', $timestamp)] . ' ' . date('Y', $timestamp);
    return $dengan_waktu ? $hasil . ', ' . date('H:i', $timestamp) : $hasil;
}
