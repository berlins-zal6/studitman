# Studitman

**Studitman** adalah aplikasi web manajemen perkuliahan, tugas, catatan, dan keuangan mahasiswa yang dirancang untuk membantu mahasiswa mengelola aktivitas akademik serta arus kas harian secara terpusat.

## Latar Belakang & Target Pengguna
* **Latar Belakang:** Mahasiswa sering menghadapi kesulitan ketika jadwal kuliah, tenggat tugas, catatan perkuliahan, dan pengeluaran/pemasukan harian tersebar di berbagai aplikasi atau catatan terpisah.
* **Target Pengguna:** Mahasiswa sebagai pengguna utama untuk mengatur jadwal, tugas, catatan, dan keuangan pribadi, serta peran pendukung/admin untuk mengelola bantuan/FAQ dan data sistem.

## Fitur Utama
* **Autentikasi & Keamanan Akun:** Registrasi, login, logout, dan pemulihan sandi (`autentikasi/`).
* **Dasbor Terpadu (`halaman/dasbor.php`):** Ringkasan kondisi keuangan, aktivitas perkuliahan, jadwal hari ini, tugas aktif, transaksi terbaru, catatan terbaru, serta akses cepat tambah transaksi.
* **Jadwal Mata Kuliah & Tugas (`halaman/jadwal_mata_kuliah.php`, `halaman/mata_kuliah.php`, `halaman/tugas.php`):** Pengelolaan mata kuliah, jadwal mingguan, hitung mundur waktu/tenggat, pencarian/filter, dan pembaruan status kelas.
* **Catatan Kuliah & Pribadi (`halaman/catatan.php`):** Pembuatan, penyuntingan, pencarian, penyaringan kategori, penyematan (*pin*), dan paginasi catatan.
* **Keuangan & Transaksi (`halaman/transaksi.php`, `halaman/simpan_pinjam.php`):** Pencatatan pemasukan, pengeluaran, dan pengelolaan keuangan mahasiswa.
* **Pusat Bantuan, Notifikasi & Profil (`halaman/bantuan.php`, `halaman/notifikasi.php`, `halaman/profil.php`, `halaman/dasbor_admin.php`):** FAQ, tiket/pesan bantuan dengan lampiran gambar, notifikasi status, pengaturan profil, dan panel admin.

## Prinsip UI/UX & IMK yang Diterapkan
* **Konsistensi & Hierarki Visual:** Tata letak terstruktur pada komponen bersama (`halaman/komponen_ux.php`, `halaman/ui-bersama.css`, `halaman/ui-bersama.js`) dengan navigasi yang konsisten di layar desktop maupun perangkat mobile.
* **Umpan Balik & Pencegahan Kesalahan:** Notifikasi/toast status, hitung mundur waktu, filter & pencarian instan, serta alur konfirmasi pada aksi penting agar pengguna tidak mudah keliru.
* **Aksesibilitas & Efisiensi Alur:** Memudahkan pengguna berpindah antarfitur akademik dan finansial dalam satu sistem terpadu.

## Teknologi yang Digunakan
* **Backend:** PHP (Native) & MySQL (`studitman1.sql`, `konfigurasi/koneksi.php`)
* **Frontend:** HTML5, CSS3, dan JavaScript

## Cara Menjalankan di Lokal (XAMPP)
1. Salin folder proyek ke direktori `htdocs` (misalnya `C:\xampp\htdocs\studitman1`).
2. Jalankan **Apache** dan **MySQL** melalui XAMPP Control Panel.
3. Buat database baru di `phpMyAdmin`, lalu impor file `studitman1.sql`.
4. Sesuaikan pengaturan koneksi database pada `konfigurasi/koneksi.php` bila diperlukan.
5. Akses aplikasi melalui browser di `http://localhost/studitman1/`.

## Anggota Kelompok
* [Beriln Septenus Zalukhu] — [25208057]
* [Walterus Gea] — [25208061]
* [Gabriel Kindangen Albert Rumangkang] — [25208005]
