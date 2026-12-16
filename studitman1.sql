-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 16, 2026 at 04:08 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `studitman1`
--

-- --------------------------------------------------------

--
-- Table structure for table `catatan`
--

CREATE TABLE `catatan` (
  `id_catatan` int(11) NOT NULL,
  `id_pengguna` int(11) NOT NULL,
  `judul_catatan` varchar(255) NOT NULL,
  `isi_catatan` text DEFAULT NULL,
  `kategori_catatan` varchar(100) DEFAULT NULL,
  `diperbarui_pada` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `catatan`
--

INSERT INTO `catatan` (`id_catatan`, `id_pengguna`, `judul_catatan`, `isi_catatan`, `kategori_catatan`, `diperbarui_pada`) VALUES
(2, 3, 'XIWAE GEA', 'I\'M TIRED, \r\n\r\nBUTUH BREAK+LALAPAN 7+NASI 6 & KOPI + BODREX', 'Umum', '2026-12-03 06:48:00'),
(6, 2, 'Catatan 1', '<h2>Ini adalah <em>example</em> <strong>Catatan </strong>pertama <a href=\"https://berlins-zal6.github.io/profileq/\" target=\"_blank\" rel=\"noopener noreferrer\">berlin</a></h2><h1>ini adalah heading 1</h1><h2>ini adalah heading 2</h2><h3>ini adalah heading 3</h3><p>ini adalah normal</p><ol><li>ini adalah nomor 1</li></ol><ul><li>ini adalah poin pertama</li></ul><p><br></p><blockquote>ini adalah kutipan kata-kata</blockquote><p><br></p><p><strong>ini adalah catatan dengan gaya Bold (tebal)</strong></p><p><strong><em>ini adalah catatan dengan gaya italic (miring)</em></strong></p><p><strong><u>ini adalah catatan dengan garis bawah</u></strong></p>', 'Umum', '2026-12-11 11:12:00'),
(38, 2, 'Ringkasan Kuliah Basis Data', '<h2>Normalisasi Database</h2><p>Normalisasi bertujuan mengurangi <strong>redundansi data</strong> dan menjaga <em>integritas relasional</em>.</p><ul><li>1NF: Nilai atomik</li><li>2NF: Bebas ketergantungan parsial</li><li>3NF: Bebas ketergantungan transitif</li></ul>', 'Umum', '2026-12-11 00:15:00'),
(39, 3, 'Daftar Belanja Bulanan', '<h3>Kebutuhan Dapur &amp; Kos</h3><ol><li>Beras 5 kg</li><li>Minyak goreng 2 liter</li><li>Kopi bubuk &amp; gula pasir</li><li>Sabun mandi dan deterjen</li></ol><p><em>Catatan: Cek promo akhir pekan sebelum checkout.</em></p>', 'Pribadi', '2026-12-11 00:40:12'),
(40, 2, 'Ide Fitur Aplikasi Catatan', '<h2>Pengembangan Rich Text Editor</h2><p>Menambahkan dukungan <strong>slash command</strong> dan ekspor ke format <u>PDF</u> serta Markdown agar pengguna lebih fleksibel saat mencatat materi kuliah.</p>', 'Umum', '2026-12-11 01:05:00'),
(41, 3, 'Jadwal Olahraga Mingguan', '<p>Target kebugaran minggu ini:</p><ul><li><strong>Senin:</strong> Lari pagi 30 menit</li><li><strong>Rabu:</strong> Push-up, sit-up, dan plank</li><li><strong>Jumat:</strong> Bersepeda santai sore hari</li></ul><blockquote>Konsistensi jauh lebih penting daripada intensitas sesaat.</blockquote>', 'Kesehatan', '2026-12-11 01:30:00'),
(42, 2, 'Catatan Rapat Kelompok', '<h3>Evaluasi Progres Sistem</h3><p>Semua anggota telah menyelesaikan modul autentikasi. Tugas berikutnya adalah pengujian <strong>API CRUD</strong> dan validasi input pada sisi <em>frontend</em>.</p>', 'Akademik', '2026-12-11 02:12:00'),
(43, 3, 'Resep Nasi Goreng Spesial', '<h2>Bahan Utama</h2><ul><li>2 piring nasi putih dingin</li><li>2 siung bawang putih cincang</li><li>1 butir telur ayam</li><li>Kecap manis dan saus tiram secukupnya</li></ul><p><strong>Tips:</strong> Gunakan api besar saat menumis agar aroma lebih harum.</p>', 'Kuliner', '2026-12-11 02:50:10'),
(44, 2, 'Target Keuangan Desember', '<h3>Alokasi Anggaran</h3><p>Pemasukan bulanan dibagi ke dalam 3 pos utama:</p><ol><li>Kebutuhan pokok (50%)</li><li>Tabungan &amp; dana darurat (30%)</li><li>Hiburan &amp; pengembangan diri (20%)</li></ol>', 'Umum', '2026-12-11 03:20:00'),
(45, 3, 'Rekomendasi Buku Bacaan', '<p>Daftar buku non-fiksi yang ingin diselesaikan bulan ini:</p><ul><li><em>Atomic Habits</em> - James Clear</li><li><em>Deep Work</em> - Cal Newport</li><li><em>The Pragmatic Programmer</em> - Andrew Hunt</li></ul>', 'Hobi', '2026-12-11 04:05:18'),
(46, 2, 'Checklist Persiapan UAS', '<h2>Persiapan Ujian Akhir</h2><p>Pastikan semua hal berikut sudah siap sebelum hari ujian:</p><ul><li>Kartu peserta ujian dicetak</li><li>Rangkuman materi pertemuan 1-14</li><li><strong>Istirahat cukup</strong> minimal 7 jam</li></ul>', 'Umum', '2026-12-11 05:10:00'),
(47, 3, 'Catatan Perjalanan Tomohon', '<h3>Destinasi Wisata Alam</h3><p>Mengunjungi Danau Linow pada pagi hari memberikan pemandangan kabut tipis yang sejuk. Jangan lupa membawa <strong>jaket tebal</strong> dan kamera.</p>', 'Wisata', '2026-12-11 05:45:22'),
(48, 2, 'Snippet Query MySQL Penting', '<p>Contoh penggunaan JOIN untuk menggabungkan tabel catatan dan pengguna:</p>SELECT c.judul_catatan, p.nama FROM catatan c JOIN pengguna p ON c.id_pengguna = p.id_pengguna;', 'Pengembangan', '2026-12-11 06:15:00'),
(49, 3, 'Refleksi Akhir Tahun', '<blockquote>Setiap tantangan sepanjang tahun ini mengajarkan kesabaran dan ketekunan dalam melangkah.</blockquote><p>Fokus utama tahun depan adalah meningkatkan manajemen waktu dan menyelesaikan studi tepat waktu.</p>', 'Jurnal', '2026-12-11 06:55:40'),
(50, 2, 'Daftar Lagu Fokus Belajar', '<h3>Playlist Instrumental</h3><ol><li>Lo-Fi Beats to Study</li><li>Acoustic Piano Peaceful</li><li>Ambient Rain Sounds</li></ol><p>Membantu menjaga konsentrasi saat <em>coding</em> malam hari.</p>', 'Umum', '2026-12-11 07:25:00'),
(51, 3, 'Panduan Perawatan Laptop', '<p>Langkah rutin menjaga performa perangkat:</p><ul><li>Bersihkan ventilasi kipas dari debu</li><li>Hapus file <code>temp</code> secara berkala</li><li>Hindari memakai laptop di atas kasur</li></ul>', 'Teknologi', '2026-12-11 08:00:15'),
(52, 2, 'Rencana Bisnis Kecil', '<h2>Konsep Jasa Desain UI/UX</h2><p>Menawarkan pembuatan <strong>wireframe</strong> dan prototipe interaktif untuk UMKM serta mahasiswa yang sedang menyusun tugas akhir.</p>', 'Pengembangan', '2026-12-11 08:40:00'),
(53, 3, 'Pengingat Jadwal Servis Motor', '<p><strong>Wajib dilakukan minggu depan:</strong></p><ul><li>Ganti oli mesin &amp; oli gardan</li><li>Cek tekanan angin ban</li><li>Periksa kampas rem depan</li></ul>', 'Otomotif', '2026-12-11 09:10:33'),
(54, 2, 'Kosakata Bahasa Inggris Baru', '<h3>Phrasal Verbs</h3><ul><li><strong>Figure out:</strong> Memahami atau menemukan solusi</li><li><strong>Carry on:</strong> Melanjutkan sesuatu</li><li><strong>Look into:</strong> Menyelidiki lebih lanjut</li></ul>', 'Akademik', '2026-12-11 09:50:00'),
(55, 3, 'Ide Konten Media Sosial', '<p>Topik edukasi singkat seputar <em>web development</em>:</p><ol><li>Perbedaan HTML, CSS, dan JavaScript</li><li>Cara kerja REST API sederhana</li><li>Tips memilih palet warna aplikasi</li></ol>', 'Kreatif', '2026-12-11 10:20:45'),
(56, 2, 'Catatan Rapat Panitia Natal', '<h3>Pembagian Seksi Acara</h3><p>Seksi acara bertanggung jawab menyusun susunan liturgi dan pujian, sedangkan seksi konsumsi menyiapkan <strong>snack kotak</strong> untuk 150 jemaat.</p>', 'Umum', '2026-12-11 10:55:00'),
(57, 3, 'Evaluasi Tidur & Pola Makan', '<p>Minggu ini pola tidur sudah membaik, rata-rata tidur pukul <strong>22.30 WITA</strong>. Perlu mengurangi konsumsi kopi setelah pukul 16.00 agar kualitas tidur lebih nyenyak.</p>', 'Kesehatan', '2026-12-11 11:20:00'),
(58, 2, 'Prinsip Utama UI/UX', '<h2>Ingat ✅</h2><ol><li>Prinsip-prinsip Shneiderman\'s Eight Golden Rules</li><li>Prinsip 10 Heuristik Nielsen </li><li>Integrasikan rich texs editor pada catatan </li></ol>', 'Pengembangan', '2026-12-14 17:47:17');

-- --------------------------------------------------------

--
-- Table structure for table `data_dosen`
--

CREATE TABLE `data_dosen` (
  `id_dosen` int(11) NOT NULL,
  `nama_dosen` varchar(100) NOT NULL,
  `nip` varchar(30) DEFAULT NULL,
  `nomor_telepon` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `data_dosen`
--

INSERT INTO `data_dosen` (`id_dosen`, `nama_dosen`, `nip`, `nomor_telepon`) VALUES
(3, 'Prof. Dr. Herry Sumual, M.Si', '196110051986031003', '08124403757'),
(4, 'Prof. Dr. Ir. Verry Ronny Palilingan, M. Eng', '196707271993031003', '082192690015'),
(5, 'Dr. Christine Takarina Meitty Manoppo, M.AP', '196711111993032001', '081248879745'),
(6, 'Dr. Mario Tulenan Parinsi, S.Kom., MTI', '197903022005011003', '081280733713'),
(7, 'Dr. Alfrina Mewengkang, S.Kom., M.Eng', '198601152014042002', '081226629450'),
(8, 'Dr. Olivia Eunike Selvie Liando, ST, M.Sc, M.Pd', '198202032006042001', '082291744292'),
(9, 'Dr. Arje Cerullo Djamen, S.T, M.T', '198707122015041004', '085240087711'),
(10, 'Dr. Johan Reimon Batmetan, S.Pd., MT', '198304172009121004', '082292373989'),
(11, 'Dr. Kebri Kein Mopudy Pajung, S.Kom., M.T', '198409052014041002', '081340240388'),
(12, 'Indra Rianto, S.Kom., M.T', '198602182015041003', '08114321602'),
(13, 'Dr. Wensi Ronald Lesli Paat, S.T., M.T', '198706152015041001', '08124435803'),
(14, 'Daniel Riano Kaparang, S.Kom., M.Cs', '198612212015041001', '087778198831'),
(15, 'Rudy Harijadi Wibowo Pardamus, S.T., M.Eng', '197711192008121001', '082219111971'),
(16, 'Peggy Veronica Togas, S.T., DEA., M.Pd', '197010252002122001', '085256241974'),
(17, 'Dr. Keith Francis Ratumbuisang, S.Pd., M.Pd., M.Sc', '198605162015041002', '085132456596'),
(18, 'Trudi Komansilan, S.T., M.Sc', '198210062008121002', '081356069007'),
(19, 'Charmila Desria Heydemans, S.Pd, M.Pd', '199412122019032023', '082131321390'),
(20, 'Merriam Modeong, S.Pd., M.Pd', '199112172020122008', '082187879547'),
(21, 'Nadya V. V. Kamasi, S.Pd., M.Pd', '199210232020122008', '081241624997'),
(22, 'Ameliani Dienira Barahama, S.Pd., M.Pd', '199603062022032005', '082322003035'),
(23, 'Dedi Sorongan, S.Pd., M.Pd', '199002072022031009', '085298844660'),
(24, 'Ray Rivai Anugrah Aer Pelealu, S.Pd., M.Pd', NULL, '082348304173'),
(25, 'Abraham Yano Suharmanto, S.Kom., M.Kom', NULL, '0821-8844-4963'),
(26, 'Yosua Fitsgerald Ratumbuisang, S.Pd., M.Pd', NULL, '082191024465'),
(27, 'Hizkia Jefren Reppi, S.Pd', NULL, '0823-4513-8501'),
(30, 'Berlin Septenus Zalukhu', NULL, '082358478663'),
(32, 'Dr. Drs. Titof Tulaka, S.Th., S.H., M.AP', '', '0812-5355-1318');

-- --------------------------------------------------------

--
-- Table structure for table `data_mata_kuliah`
--

CREATE TABLE `data_mata_kuliah` (
  `id_data_mata_kuliah` int(11) NOT NULL,
  `id_pengguna` int(11) NOT NULL,
  `hari` enum('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu') NOT NULL,
  `kode_mata_kuliah` varchar(20) NOT NULL,
  `nama_mata_kuliah` varchar(150) NOT NULL,
  `nama_dosen` varchar(100) DEFAULT NULL,
  `nip` varchar(30) DEFAULT NULL,
  `nomor_telepon_dosen` varchar(20) DEFAULT NULL,
  `sks` tinyint(3) UNSIGNED NOT NULL,
  `jam_mulai` time NOT NULL,
  `jam_selesai` time NOT NULL,
  `tautan_grup_wa` varchar(255) DEFAULT NULL,
  `tautan_lms` varchar(255) DEFAULT NULL,
  `tautan_grup_kelompok` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `data_mata_kuliah`
--

INSERT INTO `data_mata_kuliah` (`id_data_mata_kuliah`, `id_pengguna`, `hari`, `kode_mata_kuliah`, `nama_mata_kuliah`, `nama_dosen`, `nip`, `nomor_telepon_dosen`, `sks`, `jam_mulai`, `jam_selesai`, `tautan_grup_wa`, `tautan_lms`, `tautan_grup_kelompok`) VALUES
(1, 2, 'Rabu', 'BITRA-001', 'Bahasa Inggris Teknik', 'Prof. Dr. Herry Sumual, M.Si | Dr. Alfrina Mewengkang, S.Kom., M.Eng', '196110051986031003 | 198601152', '08124403757 | 081226', 2, '13:00:00', '14:40:00', 'https://chat.whatsapp.com/IBeOgPN5rAl4fBCobboDpY?s=cl&p=a&iam=2', NULL, NULL),
(2, 2, 'Rabu', 'PPRA-002', 'Perencanaan Pembelajaran', 'Peggy Veronica Togas, S.T., DEA., M.Pd | Dr. Christine Takarina Meitty Manoppo, M.AP', '197010252002122001 | 196711111', '085256241974 | 08124', 2, '10:00:00', '11:40:00', 'https://chat.whatsapp.com/I7TeTHkw3m3AZluQXouzSQ?s=cl&p=a&iam=2', NULL, NULL),
(3, 2, 'Jumat', 'IMKJU-003', 'Interaksi Manusia dan Komputer', 'Abraham Yano Suharmanto, S.Kom., M.Kom | Dr. Arje Cerullo Djamen, S.T, M.T', '198707122015041004', '0821-8844-4963 | 085', 2, '08:00:00', '10:00:00', 'https://chat.whatsapp.com/GOY3wJh3hWp70ajQHY9Qp8?s=cl&p=a&iam=2', NULL, 'https://chat.whatsapp.com/FgMcWkdUeEwK3e6uJ92ApR?s=cl&p=a&iam=2'),
(4, 2, 'Kamis', 'PBOKA-004', 'Pemrograman Berbasis Objek', 'Dedi Sorongan, S.Pd., M.Pd | Hizkia Jefren Reppi, S.Pd', '199002072022031009', '085298844660 | 0823-', 2, '13:00:00', '14:40:00', 'https://chat.whatsapp.com/CWsq1f6j1Lf9RAGu9n8Au8?s=cl&p=a&iam=2', 'https://arje.ptik.unima.ac.id/', NULL),
(5, 2, 'Kamis', 'SPKKA-005', 'Sistem Pendukung Keputusan', 'Dr. Kebri Kein Mopudy Pajung, S.Kom., M.T | Ameliani Dienira Barahama, S.Pd., M.Pd', '198409052014041002 | 199603062', '081340240388 | 08232', 2, '12:00:00', '13:40:00', 'https://chat.whatsapp.com/KCMtsYjoQCN4hJo7FafzdD?s=cl&p=a&iam=2', NULL, 'https://chat.whatsapp.com/DnAnIJGSLcy2ZqEyq1KAqK?s=cl&p=a&iam=2'),
(6, 2, 'Kamis', 'BPMKA-006', 'Business Process Modeling', 'Dr. Alfrina Mewengkang, S.Kom., M.Eng | Nadya V. V. Kamasi, S.Pd., M.Pd', '198601152014042002 | 199210232', '081226629450 | 08124', 3, '15:00:00', '17:30:00', 'https://chat.whatsapp.com/KYTMgmKtjbrLWQu3BeyxrJ?s=cl&p=a&iam=2', NULL, 'https://chat.whatsapp.com/GlD2QNofPON5j9x5Zdo1We?s=cl&p=a&iam=2'),
(7, 3, 'Kamis', '0011', 'Bahasa Inggris', 'Dr. Keith Francis Ratumbuisang, S.Pd., M.Pd., M.Sc', '198605162015041002', '085132456596', 2, '12:00:00', '13:40:00', NULL, NULL, NULL),
(8, 3, 'Selasa', 'B1SE-008', 'BETON 1', 'Dr. Wensi Ronald Lesli Paat, S.T., M.T', '198706152015041001', '08124435803', 4, '10:00:00', '13:40:00', NULL, NULL, NULL),
(9, 2, 'Senin', 'PKSE-009', 'Pendidikan Kewarganegaraan', 'Dr. Drs. Titof Tulaka, S.Th., S.H., M.AP', NULL, '0812-5355-1318', 2, '10:00:00', '11:40:00', 'https://chat.whatsapp.com/ET8zqreZzFhGEUhCjHYsgj?s=cl&p=a&iam=2', NULL, NULL),
(10, 2, 'Senin', 'PBSE-010', 'Psikologi Belajar', 'Dr. Christine Takarina Meitty Manoppo, M.AP | Ameliani Dienira Barahama, S.Pd., M.Pd', '196711111993032001 | 199603062', '081248879745 | 08232', 2, '13:00:00', '14:40:00', 'https://chat.whatsapp.com/F7OYZ5KFgUrC0GQTiC7Ten?s=cl&p=a&iam=2', 'https://classroom.google.com/u/0/c/ODcwMDMxNjkyNjM5', 'https://chat.whatsapp.com/Csopgk2vpYrCmG097GB9Ws?s=cl&p=a&iam=2'),
(11, 2, 'Senin', 'PPSE-011', 'Pengantar Pendidikan', 'Dr. Olivia Eunike Selvie Liando, ST, M.Sc, M.Pd', '198202032006042001', '082291744292', 2, '15:09:00', '16:40:00', NULL, NULL, NULL),
(12, 2, 'Senin', 'BPSE-012', 'Belajar dan Pembelajaran', 'Dr. Christine Takarina Meitty Manoppo, M.AP | Merriam Modeong, S.Pd., M.Pd', '196711111993032001 | 199112172', '081248879745 | 08218', 2, '09:00:00', '10:40:00', NULL, NULL, 'https://chat.whatsapp.com/BKcyQnsTyPw63sbFG1U1Oh?s=cl&p=a&iam=2'),
(13, 2, 'Selasa', 'PKSE-013', 'Pengkajian Kurikulum', 'Dr. Johan Reimon Batmetan, S.Pd., MT', '198304172009121004', '082292373989', 2, '10:00:00', '11:40:00', NULL, NULL, NULL),
(15, 4, 'Selasa', 'UXTEST', 'Temporary class reminder', NULL, NULL, NULL, 1, '01:55:29', '02:55:29', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `pengguna`
--

CREATE TABLE `pengguna` (
  `id_pengguna` int(11) NOT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `nama_panggilan` varchar(50) DEFAULT NULL,
  `jenis_kelamin` enum('Laki-laki','Perempuan') DEFAULT NULL,
  `email` varchar(100) NOT NULL,
  `kata_sandi` varchar(255) NOT NULL,
  `peran` varchar(20) DEFAULT 'mahasiswa',
  `status_verifikasi` varchar(20) DEFAULT 'belum',
  `gambar_profil` varchar(255) DEFAULT 'default.png',
  `token_ingat_saya` varchar(255) DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `pertanyaan_keamanan` varchar(150) DEFAULT NULL,
  `jawaban_keamanan_hash` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pengguna`
--

INSERT INTO `pengguna` (`id_pengguna`, `nama_lengkap`, `nama_panggilan`, `jenis_kelamin`, `email`, `kata_sandi`, `peran`, `status_verifikasi`, `gambar_profil`, `token_ingat_saya`, `dibuat_pada`, `pertanyaan_keamanan`, `jawaban_keamanan_hash`) VALUES
(1, 'Admin Studitman', 'Admin Studit', 'Laki-laki', 'admin@studitman.com', '$2y$10$CtDEmKTlG11/ajcBtdl/IeWd/wDWcy4sAz9ut4GgVi7XKbp0aZ4i6', 'admin', 'terverifikasi', 'profil_1_20261212051603_481154e1.png', '407708480f93d58b10f43b70b22f9a3416fe8a9887668ef6542cb2d0fb0f347c', '2026-11-25 06:04:33', 'Apa nama tempat lahir anda sesuai KK', '$2y$10$F57kQr5GWQG/lqP4bxLveuzi0tb0Eva5ZrkAglWct3OI5OanKCW66'),
(2, 'Berlin Septenus Zalukhu', 'Berlin SZ', 'Laki-laki', 'berlinzal02@gmail.com', '$2y$10$kfHnm9MQP3MLbdW.xPdlxu4QWdAW5w1PNw0USnxXVr5x5rI3XW646', 'Mahasiswa', 'terverifikasi', 'profil_2_20261202192904_e6924ffc.jpg', '9cb2a197d7330742d46ffa550050a6274f9f2aaf6371231af9ef7396ad79863d', '2026-11-25 09:41:26', 'Siapa nama ayah anda?', '$2y$10$7C5H5uvkbfIkrbFb8pOhPeNLnDWy4dhXZMV9lMiG8DQx.OUPkUviy'),
(3, 'Walterus Gea', 'XIWAL', 'Laki-laki', 'walterganteng1@gmail.com', '$2y$10$oj6OgVLYZKPszEp0g08IrOyfx62iIyakYzu96d8HiNomvBu18FZPu', 'pengguna', 'terverifikasi', 'profil_3_20261203145910_9ce99dab.jpg', '6b475f042ff14190288d8910febfeed8c4410c3c939970d66dce8e2c7ca2d5bf', '2026-12-03 06:38:52', NULL, NULL),
(4, 'UX validation fixture', NULL, NULL, 'ux-test-00b9ce8a52ee@example.invalid', '$2y$10$nPWJams/752YlRRPwjneBOcrvNq.Hv08fxJnbCvK23ZqsXXXRU0o.', 'mahasiswa', 'belum', 'default.png', NULL, '2026-12-14 17:25:29', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `pesan_bantuan`
--

CREATE TABLE `pesan_bantuan` (
  `id_pesan` int(10) UNSIGNED NOT NULL,
  `id_pengguna` int(10) UNSIGNED NOT NULL,
  `subjek` varchar(120) NOT NULL,
  `kategori` varchar(60) NOT NULL DEFAULT 'Umum',
  `pesan` text NOT NULL,
  `gambar_bantuan` longtext DEFAULT NULL,
  `status_pesan` enum('terkirim','dibaca','dibalas') NOT NULL DEFAULT 'terkirim',
  `balasan_admin` text DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT current_timestamp(),
  `diperbarui_pada` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `preferensi_notifikasi`
--

CREATE TABLE `preferensi_notifikasi` (
  `id_pengguna` int(11) NOT NULL,
  `tugas` tinyint(1) NOT NULL DEFAULT 1,
  `jadwal` tinyint(1) NOT NULL DEFAULT 0,
  `keuangan` tinyint(1) NOT NULL DEFAULT 0,
  `pengingat` enum('none','1d','3h','both') NOT NULL DEFAULT '1d',
  `diperbarui_pada` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `preferensi_notifikasi`
--

INSERT INTO `preferensi_notifikasi` (`id_pengguna`, `tugas`, `jadwal`, `keuangan`, `pengingat`, `diperbarui_pada`) VALUES
(2, 1, 1, 0, '1d', '2026-12-16 14:45:40'),
(4, 1, 1, 1, 'both', '2026-12-14 17:25:29');

-- --------------------------------------------------------

--
-- Table structure for table `reset_kata_sandi`
--

CREATE TABLE `reset_kata_sandi` (
  `id_reset` int(10) UNSIGNED NOT NULL,
  `id_pengguna` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `kedaluwarsa_pada` datetime NOT NULL,
  `digunakan_pada` datetime DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `reset_kata_sandi`
--

INSERT INTO `reset_kata_sandi` (`id_reset`, `id_pengguna`, `token_hash`, `kedaluwarsa_pada`, `digunakan_pada`, `dibuat_pada`) VALUES
(25, 2, '00535a8ac21ab715378c6d9c3c32edfa50e96c12380a014ca9370059a26fb47e', '2026-12-14 18:35:14', NULL, '2026-12-14 18:30:14');

-- --------------------------------------------------------

--
-- Table structure for table `riwayat_penyelesaian_tugas`
--

CREATE TABLE `riwayat_penyelesaian_tugas` (
  `id_riwayat` int(11) NOT NULL,
  `id_pengguna` int(11) NOT NULL,
  `nama_mata_kuliah` varchar(150) NOT NULL,
  `deskripsi_tugas` text DEFAULT NULL,
  `tipe_tugas` varchar(20) NOT NULL DEFAULT 'mandiri',
  `tenggat_waktu` datetime DEFAULT NULL,
  `waktu_selesai` datetime NOT NULL,
  `status_ketepatan` varchar(20) NOT NULL DEFAULT 'tepat_waktu',
  `selisih_detik` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `riwayat_penyelesaian_tugas`
--

INSERT INTO `riwayat_penyelesaian_tugas` (`id_riwayat`, `id_pengguna`, `nama_mata_kuliah`, `deskripsi_tugas`, `tipe_tugas`, `tenggat_waktu`, `waktu_selesai`, `status_ketepatan`, `selisih_detik`) VALUES
(1, 2, 'Sistem Pendukung Keputusan', 'Contoh 7', 'mandiri', '2026-12-11 23:59:00', '2026-12-11 21:03:25', 'tepat_waktu', -10535),
(2, 2, 'Psikologi Belajar', 'contoh 6', 'mandiri', '2026-12-11 23:59:00', '2026-12-11 21:03:36', 'tepat_waktu', -10524),
(3, 2, 'Belajar dan Pembelajaran', '2. Membuat Laporan\r\nIsi laporan\r\n* BAB I Pendahuluan: \r\nLatar belakang pentingnya media simulasi untuk siswa TKJ, \r\nrumusan masalah, dan \r\ntujuan pembuatan media ajar.\r\n\r\n* BAB II Tinjauan Pustaka: Penjelasan konsep media pembelajaran, karakteristik praktikum TKJ, dan profil perangkat lunak Cisco Packet Tracer.\r\n* BAB III Perancangan & Pembuatan Media:\r\n	• Alat dan bahan (Laptop, Cisco Packet Tracer, aplikasi rekam layar seperti OBS Studio, dan aplikasi edit video).\r\n	• Desain topologi jaringan yang digunakan dalam video beserta tabel pengalamatan IP (IP Addressing).\r\n	• Naskah (storyboard) alur video tutorial.\r\n* BAB IV Hasil dan Pembahasan: Analisis kelebihan dan keterbatasan Cisco Packet Tracer saat digunakan untuk menjelaskan materi praktikum kepada siswa.\r\n* BAB V Penutup: Kesimpulan dan saran pengembangan media ke depannya.\r\n* Lampiran: Tautan (link) video YouTube yang dapat diklik, screenshot tampilan video di YouTube, serta file mentah topologi', 'kelompok', '2026-12-13 20:00:00', '2026-12-13 20:00:38', 'terlambat', 38);

-- --------------------------------------------------------

--
-- Table structure for table `simpan_pinjam`
--

CREATE TABLE `simpan_pinjam` (
  `id_simpan_pinjam` int(11) NOT NULL,
  `id_pengguna` int(11) NOT NULL,
  `kategori` varchar(50) DEFAULT NULL,
  `nama` varchar(150) NOT NULL,
  `nominal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `sisa_sekarang` decimal(15,2) NOT NULL DEFAULT 0.00,
  `keterangan` text DEFAULT NULL,
  `tanggal_mulai` date DEFAULT NULL,
  `tanggal_diperbarui` date DEFAULT NULL,
  `tanggal_estimasi` date DEFAULT NULL,
  `foto_bukti` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `transaksi`
--

CREATE TABLE `transaksi` (
  `id_transaksi` int(11) NOT NULL,
  `id_pengguna` int(11) NOT NULL,
  `jenis_transaksi` varchar(50) NOT NULL,
  `sumber_dana` varchar(100) NOT NULL DEFAULT 'Tunai / Dompet Fisik',
  `kategori` varchar(100) DEFAULT NULL,
  `nominal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `keterangan` text DEFAULT NULL,
  `tanggal_transaksi` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `transaksi`
--

INSERT INTO `transaksi` (`id_transaksi`, `id_pengguna`, `jenis_transaksi`, `sumber_dana`, `kategori`, `nominal`, `keterangan`, `tanggal_transaksi`) VALUES
(1, 2, 'masuk', 'DANA', 'Pemasukan', 200165.00, 'Catat uang masuk', '2026-11-26 00:00:00'),
(2, 2, 'keluar', 'DANA', 'Pengeluaran', 178335.00, 'Catat uang masuk', '2026-12-02 00:00:00'),
(10, 2, 'keluar', 'DANA', 'Pengeluaran', 21665.00, 'Mie Ayam', '2026-12-04 00:00:00'),
(11, 2, 'masuk', 'DANA', 'Pemasukan', 100000.00, 'Kiriman dari Wisni', '2026-12-06 00:00:00'),
(12, 2, 'keluar', 'DANA', 'Pengeluaran', 11000.00, 'beli lauk', '2026-12-06 00:00:00'),
(13, 2, 'keluar', 'DANA', 'Pengeluaran', 21000.00, 'Tunaikan', '2026-12-07 00:00:00'),
(14, 2, 'keluar', 'DANA', 'Pengeluaran', 26000.00, 'beli makanan', '2026-12-07 00:00:00'),
(15, 2, 'keluar', 'DANA', 'Pengeluaran', 12000.00, 'Catat uang keluar', '2026-12-08 00:00:00'),
(16, 2, 'keluar', 'DANA', 'Pengeluaran', 19050.00, 'Catat uang keluar', '2026-12-08 00:00:00'),
(22, 2, 'keluar', 'DANA', 'Pengeluaran', 11000.00, 'beli makan', '2026-12-11 00:00:00'),
(26, 2, 'masuk', 'Bank BRI', 'Pemasukan', 9337.00, 'Sisa Saldo', '2026-11-16 00:00:00'),
(32, 2, 'masuk', 'Tunai / Dompet Fisik', 'Pemasukan', 1000.00, 'Sisa Uang', '2026-12-12 04:41:00'),
(34, 2, 'masuk', 'Tunai / Dompet Fisik', 'Pemasukan', 121000.00, 'Uang dapat bador', '2026-12-12 17:23:00'),
(35, 2, 'masuk', 'DANA', 'Pemasukan', 20000.00, 'Tf uang bador', '2026-12-12 18:11:00'),
(36, 2, 'keluar', 'DANA', 'Pengeluaran', 12000.00, 'Beli jajan', '2026-12-12 18:56:00'),
(37, 2, 'keluar', 'Tunai / Dompet Fisik', 'Transfer Keluar', 20000.00, 'Pindah saldo ke DANA', '2026-12-13 09:28:21'),
(38, 2, 'masuk', 'DANA', 'Transfer Masuk', 20000.00, 'Pindah saldo dari Tunai / Dompet Fisik', '2026-12-13 09:28:21'),
(39, 2, 'keluar', 'DANA', 'Pengeluaran', 9000.00, 'Catat uang keluar', '2026-12-13 19:57:00'),
(40, 2, 'keluar', 'Tunai / Dompet Fisik', 'Pengeluaran', 9000.00, 'Catat uang keluar', '2026-12-13 19:57:00'),
(41, 2, 'keluar', 'DANA', 'Pengeluaran', 7000.00, 'Uang kebersihan kost', '2026-12-14 09:33:00'),
(42, 2, 'keluar', 'Tunai / Dompet Fisik', 'Pengeluaran', 66000.00, 'Catat uang keluar', '2026-12-14 18:56:00'),
(43, 4, 'keluar', 'Tunai / Dompet Fisik', 'Makan', 10000.00, 'Temporary transaction reminder', '2026-12-15 01:25:29'),
(45, 2, 'keluar', 'Tunai / Dompet Fisik', 'Makan', 20000.00, 'Catat uang keluar', '2026-12-15 20:41:00'),
(46, 2, 'keluar', 'Tunai / Dompet Fisik', 'Makan', 5000.00, 'Catat uang keluar', '2026-12-16 20:14:00');

-- --------------------------------------------------------

--
-- Table structure for table `tugas`
--

CREATE TABLE `tugas` (
  `id_tugas` int(11) NOT NULL,
  `id_pengguna` int(11) NOT NULL,
  `nama_mata_kuliah` varchar(150) DEFAULT NULL,
  `prioritas` varchar(50) DEFAULT NULL,
  `deskripsi_tugas` text DEFAULT NULL,
  `tipe_tugas` varchar(50) DEFAULT NULL,
  `tenggat_waktu` datetime DEFAULT NULL,
  `tautan_sumber_tugas` varchar(255) DEFAULT NULL,
  `gambar_keterangan_tugas` varchar(255) DEFAULT NULL,
  `nama_grup` varchar(100) DEFAULT NULL,
  `tautan_grup` varchar(255) DEFAULT NULL,
  `status_pengerjaan` varchar(50) DEFAULT 'belum',
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tugas`
--

INSERT INTO `tugas` (`id_tugas`, `id_pengguna`, `nama_mata_kuliah`, `prioritas`, `deskripsi_tugas`, `tipe_tugas`, `tenggat_waktu`, `tautan_sumber_tugas`, `gambar_keterangan_tugas`, `nama_grup`, `tautan_grup`, `status_pengerjaan`, `dibuat_pada`) VALUES
(2, 2, 'Pemrograman Berbasis Objek', 'sedang', 'Buatkan flayer untuk Aplikasi SiProNote', 'kelompok', '2026-12-16 23:59:00', NULL, NULL, 'Kelompok Pemrograman Berbasis Objek', 'https://chat.whatsapp.com/CWsq1f6j1Lf9RAGu9n8Au8?s=cl&p=a&iam=2', 'belum_selesai', '2026-12-02 14:39:07'),
(3, 2, 'Business Process Modeling', 'sedang', 'Buat artikel dengan template EduTIK sinta 5', 'kelompok', '2026-12-15 23:59:00', NULL, NULL, 'Kelompok Business Process Modeling', 'https://chat.whatsapp.com/GlD2QNofPON5j9x5Zdo1We?s=cl&p=a&iam=2', 'belum_selesai', '2026-12-02 14:40:37'),
(6, 3, 'BETON 1', 'sedang', 'Menggambar kaki beton rumah menggunkan autocad', 'mandiri', '2026-12-03 14:55:00', NULL, NULL, NULL, NULL, 'belum_selesai', '2026-12-03 06:47:55'),
(9, 2, 'Interaksi Manusia dan Komputer', 'sedang', 'UAS pada hari Kamis', 'kelompok', '2026-12-16 23:59:00', NULL, 'tgs_b32be99f015ee0021a59.png', 'Kelompok Interaksi Manusia dan Komputer', 'https://chat.whatsapp.com/FgMcWkdUeEwK3e6uJ92ApR?s=cl&p=a&iam=2', 'belum_selesai', '2026-12-10 23:01:06'),
(19, 4, 'UX validation test', 'sedang', 'Temporary task reminder', 'mandiri', '2026-12-15 02:25:29', NULL, NULL, NULL, NULL, 'belum_selesai', '2026-12-14 17:25:29');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `catatan`
--
ALTER TABLE `catatan`
  ADD PRIMARY KEY (`id_catatan`),
  ADD KEY `id_pengguna` (`id_pengguna`);

--
-- Indexes for table `data_dosen`
--
ALTER TABLE `data_dosen`
  ADD PRIMARY KEY (`id_dosen`);

--
-- Indexes for table `data_mata_kuliah`
--
ALTER TABLE `data_mata_kuliah`
  ADD PRIMARY KEY (`id_data_mata_kuliah`),
  ADD KEY `id_pengguna` (`id_pengguna`);

--
-- Indexes for table `pengguna`
--
ALTER TABLE `pengguna`
  ADD PRIMARY KEY (`id_pengguna`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `pesan_bantuan`
--
ALTER TABLE `pesan_bantuan`
  ADD PRIMARY KEY (`id_pesan`),
  ADD KEY `idx_pengguna_dibuat` (`id_pengguna`,`dibuat_pada`),
  ADD KEY `idx_status_pesan` (`status_pesan`);

--
-- Indexes for table `preferensi_notifikasi`
--
ALTER TABLE `preferensi_notifikasi`
  ADD PRIMARY KEY (`id_pengguna`);

--
-- Indexes for table `reset_kata_sandi`
--
ALTER TABLE `reset_kata_sandi`
  ADD PRIMARY KEY (`id_reset`),
  ADD KEY `idx_token_hash` (`token_hash`),
  ADD KEY `idx_id_pengguna` (`id_pengguna`);

--
-- Indexes for table `riwayat_penyelesaian_tugas`
--
ALTER TABLE `riwayat_penyelesaian_tugas`
  ADD PRIMARY KEY (`id_riwayat`),
  ADD KEY `idx_riwayat_pengguna` (`id_pengguna`,`waktu_selesai`);

--
-- Indexes for table `simpan_pinjam`
--
ALTER TABLE `simpan_pinjam`
  ADD PRIMARY KEY (`id_simpan_pinjam`),
  ADD KEY `id_pengguna` (`id_pengguna`);

--
-- Indexes for table `transaksi`
--
ALTER TABLE `transaksi`
  ADD PRIMARY KEY (`id_transaksi`),
  ADD KEY `id_pengguna` (`id_pengguna`);

--
-- Indexes for table `tugas`
--
ALTER TABLE `tugas`
  ADD PRIMARY KEY (`id_tugas`),
  ADD KEY `id_pengguna` (`id_pengguna`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `catatan`
--
ALTER TABLE `catatan`
  MODIFY `id_catatan` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=59;

--
-- AUTO_INCREMENT for table `data_dosen`
--
ALTER TABLE `data_dosen`
  MODIFY `id_dosen` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=33;

--
-- AUTO_INCREMENT for table `data_mata_kuliah`
--
ALTER TABLE `data_mata_kuliah`
  MODIFY `id_data_mata_kuliah` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `pengguna`
--
ALTER TABLE `pengguna`
  MODIFY `id_pengguna` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `pesan_bantuan`
--
ALTER TABLE `pesan_bantuan`
  MODIFY `id_pesan` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `reset_kata_sandi`
--
ALTER TABLE `reset_kata_sandi`
  MODIFY `id_reset` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `riwayat_penyelesaian_tugas`
--
ALTER TABLE `riwayat_penyelesaian_tugas`
  MODIFY `id_riwayat` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `simpan_pinjam`
--
ALTER TABLE `simpan_pinjam`
  MODIFY `id_simpan_pinjam` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `transaksi`
--
ALTER TABLE `transaksi`
  MODIFY `id_transaksi` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=47;

--
-- AUTO_INCREMENT for table `tugas`
--
ALTER TABLE `tugas`
  MODIFY `id_tugas` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `catatan`
--
ALTER TABLE `catatan`
  ADD CONSTRAINT `fk_catatan_pengguna` FOREIGN KEY (`id_pengguna`) REFERENCES `pengguna` (`id_pengguna`) ON DELETE CASCADE;

--
-- Constraints for table `data_mata_kuliah`
--
ALTER TABLE `data_mata_kuliah`
  ADD CONSTRAINT `fk_matkul_pengguna` FOREIGN KEY (`id_pengguna`) REFERENCES `pengguna` (`id_pengguna`) ON DELETE CASCADE;

--
-- Constraints for table `reset_kata_sandi`
--
ALTER TABLE `reset_kata_sandi`
  ADD CONSTRAINT `fk_reset_sandi_pengguna` FOREIGN KEY (`id_pengguna`) REFERENCES `pengguna` (`id_pengguna`) ON DELETE CASCADE;

--
-- Constraints for table `simpan_pinjam`
--
ALTER TABLE `simpan_pinjam`
  ADD CONSTRAINT `fk_simpan_pinjam_pengguna` FOREIGN KEY (`id_pengguna`) REFERENCES `pengguna` (`id_pengguna`) ON DELETE CASCADE;

--
-- Constraints for table `transaksi`
--
ALTER TABLE `transaksi`
  ADD CONSTRAINT `fk_transaksi_pengguna` FOREIGN KEY (`id_pengguna`) REFERENCES `pengguna` (`id_pengguna`) ON DELETE CASCADE;

--
-- Constraints for table `tugas`
--
ALTER TABLE `tugas`
  ADD CONSTRAINT `fk_tugas_pengguna` FOREIGN KEY (`id_pengguna`) REFERENCES `pengguna` (`id_pengguna`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
