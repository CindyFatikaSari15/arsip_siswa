<?php
mysqli_report(MYSQLI_REPORT_OFF);
$connInit = @mysqli_connect("localhost", "root", "");
if ($connInit) {
    @mysqli_query($connInit, "CREATE DATABASE IF NOT EXISTS `db_arsip_siswa` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    mysqli_close($connInit);
}

$koneksi = mysqli_connect("localhost", "root", "", "db_arsip_siswa") or die('database tidak terhubung');
mysqli_set_charset($koneksi, 'utf8mb4');

require_once __DIR__ . "/schema.php";
siarsip_sync_schema($koneksi);

function catat_log($koneksi, $id_pengguna, $jenis, $keterangan) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $stmt = mysqli_prepare($koneksi,
        "INSERT INTO log_aktivitas (id_pengguna, waktu_aktivitas, jenis_aktivitas, nama_tabel, id_data, keterangan, alamat_ip)
         VALUES (?, NOW(), ?, 'pengguna', ?, ?, ?)");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ississ', $id_pengguna, $jenis, $id_pengguna, $keterangan, $ip);
        @mysqli_stmt_execute($stmt);
    }
}
