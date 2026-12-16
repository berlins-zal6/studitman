<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['id_pengguna'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Sesi berakhir. Silakan masuk kembali.']);
    exit;
}

require_once __DIR__ . '/../konfigurasi/koneksi.php';

$query = trim((string) ($_GET['q'] ?? ''));
$query = mb_substr($query, 0, 80, 'UTF-8');
if (mb_strlen($query, 'UTF-8') < 2) {
    echo json_encode(['results' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$id_pengguna = (int) $_SESSION['id_pengguna'];
$needle = '%' . strtr($query, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
$results = [];
$searches = [
    [
        'sql' => "SELECT id_tugas AS id, nama_mata_kuliah AS title, deskripsi_tugas AS detail
                  FROM tugas
                  WHERE id_pengguna = ? AND status_pengerjaan <> 'selesai'
                    AND CONCAT_WS(' ', nama_mata_kuliah, deskripsi_tugas) LIKE ?
                  ORDER BY tenggat_waktu ASC LIMIT 5",
        'type' => 'Tugas',
        'url' => static fn(array $row): string => 'tugas.php?cari=' . rawurlencode($query),
    ],
    [
        'sql' => "SELECT id_catatan AS id, judul_catatan AS title, isi_catatan AS detail
                  FROM catatan
                  WHERE id_pengguna = ? AND CONCAT_WS(' ', judul_catatan, kategori_catatan, isi_catatan) LIKE ?
                  ORDER BY diperbarui_pada DESC LIMIT 5",
        'type' => 'Catatan',
        'url' => static fn(array $row): string => 'catatan.php?q=' . rawurlencode($query),
    ],
    [
        'sql' => "SELECT id_data_mata_kuliah AS id, nama_mata_kuliah AS title, kode_mata_kuliah AS detail
                  FROM data_mata_kuliah
                  WHERE id_pengguna = ? AND CONCAT_WS(' ', nama_mata_kuliah, kode_mata_kuliah, nama_dosen) LIKE ?
                  ORDER BY nama_mata_kuliah ASC LIMIT 5",
        'type' => 'Mata kuliah',
        'url' => static fn(array $row): string => 'mata_kuliah.php?q=' . rawurlencode($query),
    ],
];

foreach ($searches as $search) {
    $stmt = mysqli_prepare($koneksi, $search['sql']);
    if (!$stmt) {
        error_log('Gagal menyiapkan pencarian global: ' . mysqli_error($koneksi));
        http_response_code(500);
        echo json_encode(['error' => 'Pencarian belum dapat digunakan.']);
        exit;
    }
    mysqli_stmt_bind_param($stmt, 'is', $id_pengguna, $needle);
    if (!mysqli_stmt_execute($stmt)) {
        error_log('Gagal menjalankan pencarian global: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        http_response_code(500);
        echo json_encode(['error' => 'Pencarian belum dapat digunakan.']);
        exit;
    }
    $result = mysqli_stmt_get_result($stmt);
    if ($result instanceof mysqli_result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $detail = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($row['detail'] ?? ''))));
            $results[] = [
                'type' => $search['type'],
                'title' => trim((string) ($row['title'] ?? '')),
                'detail' => mb_substr($detail, 0, 120, 'UTF-8'),
                'url' => $search['url']($row),
            ];
        }
        mysqli_free_result($result);
    }
    mysqli_stmt_close($stmt);
}

echo json_encode(['results' => $results], JSON_UNESCAPED_UNICODE);
