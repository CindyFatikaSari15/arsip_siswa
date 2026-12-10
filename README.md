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

## Dokumentasi Aplikasi
### Halaman Login
<img width="957" height="443" alt="image" src="https://github.com/user-attachments/assets/155372ea-e4a6-4c15-96cb-15031342e45b" />

### Halaman Daftar
<img width="959" height="446" alt="image" src="https://github.com/user-attachments/assets/93121891-b3c2-45c0-aa03-6390a5b86e75" />

### Halaman Admin TU
<img width="959" height="446" alt="image" src="https://github.com/user-attachments/assets/44991ee0-98c2-457c-96d4-e3981a4abad1" />

### Halaman Guru
<img width="959" height="448" alt="image" src="https://github.com/user-attachments/assets/95e42364-eb96-442e-ba06-8c4e45646b51" />

### Halaman Siswa
<img width="959" height="446" alt="image" src="https://github.com/user-attachments/assets/3cf6afdb-9a53-44a2-afae-1cb49ef8a8be" />

## Instalasi
1. Clone repo: `git clone https://github.com/CindyFatikaSari15/arsip_siswa.git`
2. Pindahkan folder ke `C:\xampp\htdocs\`
3. Jalankan Apache dan MySQL di XAMPP
4. Buka phpMyAdmin, buat database, lalu import file `.sql`
5. Sesuaikan koneksi database di file konfigurasi
6. Buka `http://localhost/arsip_siswa`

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
