<?php
/**
 * Sinkronisasi skema database SIARSIP secara aman & idempoten.
 * Membuat tabel jika belum ada dan menambahkan kolom tambahan sesuai desain Figma.
 */
function siarsip_sync_schema(mysqli $db): void {
    static $synced = false;
    if ($synced) {
        return;
    }
    $synced = true;

    @$db->query(
        "CREATE TABLE IF NOT EXISTS `pengguna` (
            `id_pengguna` INT AUTO_INCREMENT PRIMARY KEY,
            `nama_lengkap` VARCHAR(100) NOT NULL,
            `username` VARCHAR(60) NOT NULL UNIQUE,
            `password_hash` VARCHAR(255) NOT NULL,
            `role` VARCHAR(20) NOT NULL DEFAULT 'petugas'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    @$db->query(
        "CREATE TABLE IF NOT EXISTS `kelas` (
            `id_kelas` INT AUTO_INCREMENT PRIMARY KEY,
            `nama_kelas` VARCHAR(50) NOT NULL,
            `tingkat` VARCHAR(20) NULL,
            `tahun_ajaran` VARCHAR(20) NULL,
            `status_kelas` VARCHAR(20) NOT NULL DEFAULT 'Aktif',
            `id_wali_kelas` INT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    @$db->query(
        "CREATE TABLE IF NOT EXISTS `siswa` (
            `id_siswa` INT AUTO_INCREMENT PRIMARY KEY,
            `nis` VARCHAR(30) NOT NULL UNIQUE,
            `nisn` VARCHAR(20) NULL,
            `nama_siswa` VARCHAR(100) NOT NULL,
            `id_kelas` INT NULL,
            `nik` VARCHAR(20) NULL,
            `tanggal_lahir` DATE NULL,
            `nama_ayah` VARCHAR(100) NULL,
            `nama_ibu` VARCHAR(100) NULL,
            `tahun_masuk` VARCHAR(10) NULL,
            `tahun_lulus` VARCHAR(10) NULL,
            `status_siswa` VARCHAR(20) NOT NULL DEFAULT 'Aktif',
            `no_hp` VARCHAR(25) NULL,
            `email` VARCHAR(100) NULL,
            `alamat` VARCHAR(255) NULL,
            `nama_ortu` VARCHAR(100) NULL,
            `kontak_ortu` VARCHAR(25) NULL,
            `password_hash` VARCHAR(255) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    @$db->query(
        "CREATE TABLE IF NOT EXISTS `kategori_dokumen` (
            `id_kategori` INT AUTO_INCREMENT PRIMARY KEY,
            `nama_kategori` VARCHAR(100) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    @$db->query(
        "CREATE TABLE IF NOT EXISTS `dokumen_arsip` (
            `id_dokumen` INT AUTO_INCREMENT PRIMARY KEY,
            `id_kategori` INT NOT NULL,
            `id_siswa` INT NOT NULL,
            `nama_dokumen` VARCHAR(150) NOT NULL,
            `nomor_dokumen` VARCHAR(100) NULL,
            `tanggal_dokumen` DATE NULL,
            `status_verifikasi` VARCHAR(30) NOT NULL DEFAULT 'Menunggu',
            `catatan_admin` TEXT NULL,
            `file_dokumen` VARCHAR(255) NOT NULL,
            `ukuran_file` INT NOT NULL DEFAULT 0,
            `tanggal_unggah` DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    @$db->query(
        "CREATE TABLE IF NOT EXISTS `log_aktivitas` (
            `id_log` INT AUTO_INCREMENT PRIMARY KEY,
            `id_pengguna` INT NULL,
            `waktu_aktivitas` DATETIME NOT NULL,
            `jenis_aktivitas` VARCHAR(50) NOT NULL,
            `nama_tabel` VARCHAR(50) NOT NULL,
            `id_data` INT NULL,
            `keterangan` TEXT NULL,
            `alamat_ip` VARCHAR(45) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    @$db->query(
        "CREATE TABLE IF NOT EXISTS `riwayat_backup` (
            `id_backup` INT AUTO_INCREMENT PRIMARY KEY,
            `waktu_mulai` DATETIME NOT NULL,
            `waktu_selesai` DATETIME NULL,
            `tipe_backup` VARCHAR(30) NOT NULL DEFAULT 'Penuh',
            `tujuan_penyimpanan` VARCHAR(80) NOT NULL DEFAULT 'Penyimpanan Lokal',
            `nama_file` VARCHAR(255) NOT NULL,
            `ukuran_bytes` BIGINT NOT NULL DEFAULT 0,
            `checksum` VARCHAR(64) NOT NULL DEFAULT '',
            `kadaluwarsa` DATE NULL,
            `status_backup` VARCHAR(30) NOT NULL DEFAULT 'Berhasil',
            `dibuat_oleh` INT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $addColumnIfMissing = function (string $table, string $column, string $definition) use ($db): void {
        $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $safeCol   = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
        $res = @$db->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeCol}'");
        if ($res && $res->num_rows === 0) {
            @$db->query("ALTER TABLE `{$safeTable}` ADD COLUMN `{$safeCol}` {$definition}");
        }
    };

    $addColumnIfMissing('siswa', 'nisn', "VARCHAR(20) NULL AFTER nis");
    $addColumnIfMissing('siswa', 'nik', "VARCHAR(20) NULL");
    $addColumnIfMissing('siswa', 'tanggal_lahir', "DATE NULL");
    $addColumnIfMissing('siswa', 'nama_ayah', "VARCHAR(100) NULL");
    $addColumnIfMissing('siswa', 'nama_ibu', "VARCHAR(100) NULL");
    $addColumnIfMissing('siswa', 'tahun_masuk', "VARCHAR(10) NULL");
    $addColumnIfMissing('siswa', 'tahun_lulus', "VARCHAR(10) NULL");
    $addColumnIfMissing('siswa', 'status_siswa', "VARCHAR(20) NOT NULL DEFAULT 'Aktif'");
    $addColumnIfMissing('siswa', 'no_hp', "VARCHAR(25) NULL");
    $addColumnIfMissing('siswa', 'email', "VARCHAR(100) NULL");
    $addColumnIfMissing('siswa', 'alamat', "VARCHAR(255) NULL");
    $addColumnIfMissing('siswa', 'nama_ortu', "VARCHAR(100) NULL");
    $addColumnIfMissing('siswa', 'kontak_ortu', "VARCHAR(25) NULL");
    $addColumnIfMissing('siswa', 'password_hash', "VARCHAR(255) NULL");

    $addColumnIfMissing('kelas', 'tingkat', "VARCHAR(20) NULL");
    $addColumnIfMissing('kelas', 'tahun_ajaran', "VARCHAR(20) NULL");
    $addColumnIfMissing('kelas', 'status_kelas', "VARCHAR(20) NOT NULL DEFAULT 'Aktif'");
    $addColumnIfMissing('kelas', 'id_wali_kelas', "INT NULL");

    $addColumnIfMissing('dokumen_arsip', 'nomor_dokumen', "VARCHAR(100) NULL");
    $addColumnIfMissing('dokumen_arsip', 'catatan_admin', "TEXT NULL");
    $addColumnIfMissing('dokumen_arsip', 'ukuran_file', "INT NOT NULL DEFAULT 0");

    // Seed akun admin default jika tabel pengguna masih kosong
    $cekUser = @$db->query("SELECT COUNT(*) FROM `pengguna`");
    if ($cekUser && (int) $cekUser->fetch_row()[0] === 0) {
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = @$db->prepare("INSERT INTO `pengguna` (nama_lengkap, username, password_hash, role) VALUES ('Riski Janu', 'admin', ?, 'admin')");
        if ($stmt) {
            $stmt->bind_param('s', $hash);
            @$stmt->execute();
        }
    }
}

function siarsip_dokumen_wajib(): array {
    return [
        'Ijazah SD'       => 'Ijazah & Transkrip',
        'Kartu Keluarga'  => 'Identitas Siswa',
        'Akta Kelahiran'  => 'Identitas Siswa',
        'Rapor SD'        => 'Rapor',
        'Rapor Kelas X'   => 'Rapor',
        'Rapor Kelas XI'  => 'Rapor',
        'Rapor Kelas XII' => 'Rapor',
        'Pas Foto 3x4'    => 'Identitas Siswa',
    ];
}

function siarsip_format_size(int $bytes): string {
    if ($bytes <= 0) return '0 B';
    if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 1, ',', '.') . ' GB';
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    if ($bytes >= 1024) return number_format($bytes / 1024, 0, ',', '.') . ' KB';
    return $bytes . ' B';
}

function siarsip_tgl(?string $tgl, bool $panjang = false): string {
    if (!$tgl) return '—';
    $ts = strtotime($tgl);
    if (!$ts) return '—';
    $blnPendek = [1=>'Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    $blnPanjang = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $m = (int) date('n', $ts);
    return date('j', $ts) . ' ' . ($panjang ? $blnPanjang[$m] : $blnPendek[$m]) . ' ' . date('Y', $ts);
}
