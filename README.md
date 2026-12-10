# Sistem Informasi Pengelolaan Arsip Dokumen Administrasi Siswa

## Deskripsi

Aplikasi web untuk mengelola arsip dokumen administrasi siswa di SMP 1 Muhammadiyah Negara Batin, yaitu dokumen identitas (akta kelahiran, kartu keluarga, KTP orang tua) dan dokumen akademik (ijazah, rapor, sertifikat). Dokumen disimpan secara digital dan terpusat, dapat dicari dan diverifikasi, serta diakses sesuai peran pengguna: admin, guru wali kelas, dan siswa. Aplikasi ini juga mencatat aktivitas pengguna dan menyediakan backup serta pemulihan data.

## Teknologi

- HTML, CSS, PHP, JavaScript
- Bootstrap
- MySQL
- XAMPP (Apache dan MySQL) untuk pengembangan lokal
- InfinityFree untuk hosting aplikasi
- Git dan GitHub

## Fitur

- Login dan logout dengan tiga peran (admin, guru, siswa) dan dashboard sesuai peran
- CRUD data siswa, kelas, kategori dokumen, dan pengguna
- Unggah, lihat, ubah, dan hapus dokumen (PDF, JPG, PNG)
- Verifikasi dokumen (menunggu, terverifikasi, ditolak)
- Pencarian, filter, dan indikator kelengkapan berkas
- Log aktivitas pengguna
- Backup dan pemulihan data
- Validasi input dan tampilan responsif

## Instalasi

### A. Menjalankan Secara Lokal

1. Pasang XAMPP, lalu jalankan Apache dan MySQL.
2. Clone repositori ke folder `htdocs`:
   ```bash
   git clone https://github.com/CindyFatikaSari15/arsip-sekolah.git C:/xampp/htdocs/arsip-siswa
   ```
3. Buka `http://localhost/phpmyadmin`, buat database sesuai konfigurasi aplikasi, lalu impor file SQL database.
4. Sesuaikan pengaturan koneksi database pada file konfigurasi untuk lingkungan lokal.
5. Pastikan folder `uploads/` dapat ditulis oleh server.
6. Buka `http://localhost/arsip-siswa/` di browser.

### B. Menjalankan Secara Online

1. Buat akun hosting di InfinityFree.
2. Buat database melalui menu **MySQL Databases** pada Control Panel.
3. Impor file SQL database melalui phpMyAdmin.
4. Sesuaikan pengaturan koneksi database pada file `config.php` dan `koneksi.php` menggunakan hostname, username, password, dan nama database dari InfinityFree.
5. Unggah seluruh file aplikasi ke folder `htdocs` pada File Manager InfinityFree.
6. Pastikan folder `uploads/` tersedia dan dapat digunakan untuk penyimpanan dokumen.
7. Buka aplikasi melalui alamat:
   https://arsipsiswa.wuaze.com

## Penggunaan

Akun demo (data dummy):

| Peran | Username | Password |
|---|---|---|
| Admin | siqi | siqi1234 |
| Guru | cyn | cyn123 |
| Siswa | 012345 | ines123 |

- **Admin:** isi data kelas, guru, siswa, dan kategori dokumen. Verifikasi dokumen lewat menu *Verifikasi Dokumen*, lalu jalankan backup lewat *Backup & Pemulihan*.
- **Guru:** buka *Data Siswa Kelas*, lalu unggah dokumen lewat *Arsip Dokumen*.
- **Siswa:** buka *Dokumen Saya*, lalu unggah dokumen yang belum lengkap.
