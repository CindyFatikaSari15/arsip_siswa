<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
mysqli_report(MYSQLI_REPORT_OFF);
$connInit = @new mysqli("localhost", "root", "", "", 3306);
if ($connInit && !$connInit->connect_error) {
    @$connInit->query("CREATE DATABASE IF NOT EXISTS `db_arsip_siswa` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $connInit->close();
}

$db = @new mysqli("localhost", "root", "", "db_arsip_siswa", 3306);
if ($db->connect_error) {
    die("Database tidak terhubung: " . htmlspecialchars($db->connect_error));
}
$db->set_charset("utf8mb4");

require_once __DIR__ . "/schema.php";
siarsip_sync_schema($db);

if (!function_exists('e')) {
    function e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
}
function q($sql, ...$p) {
    global $db;
    $s = $db->prepare($sql);
    if (!$s) {
        die("Query error: " . htmlspecialchars($db->error));
    }
    if ($p) {
        $s->bind_param(str_repeat("s", count($p)), ...$p);
    }
    $s->execute();
    return $s->get_result();
}
function satu($sql, ...$p) {
    $res = q($sql, ...$p);
    if (!$res) return 0;
    return $res->fetch_row()[0] ?? 0;
}
function wajib_login() {
    if (empty($_SESSION['user'])) {
        header("Location: login.php");
        exit;
    }
    return $_SESSION['user'];
}
function admin() {
    return ($_SESSION['user']['role'] ?? '') === 'admin';
}
function token() {
    return $_SESSION['token'] ??= bin2hex(random_bytes(16));
}
function cek_token() {
    if (!hash_equals(token(), $_POST['token'] ?? '')) {
        exit("Sesi tidak valid");
    }
}
function catat_aktivitas($jenis, $tabel, $id_data, $ket) {
    global $db;
    $id_user = (int) ($_SESSION['user']['id'] ?? 0);
    if ($id_user <= 0) return;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $stmt = @$db->prepare(
        "INSERT INTO log_aktivitas (id_pengguna, waktu_aktivitas, jenis_aktivitas, nama_tabel, id_data, keterangan, alamat_ip)
         VALUES (?, NOW(), ?, ?, ?, ?, ?)"
    );
    if ($stmt) {
        $id_d = (int) $id_data;
        $stmt->bind_param('ississ', $id_user, $jenis, $tabel, $id_d, $ket, $ip);
        @$stmt->execute();
    }
}
