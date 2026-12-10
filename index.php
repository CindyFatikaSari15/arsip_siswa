<?php
session_start();

if (!empty($_SESSION['user'])) {
    $role = $_SESSION['user']['role'] ?? 'admin';
    if ($role === 'guru') {
        header('Location: guru/kelas.php');
        exit;
    }
    if ($role === 'siswa') {
        header('Location: siswa/dashboard.php');
        exit;
    }
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    if (isset($_GET['q']) || isset($_GET['kategori'])) {
        header('Location: admin/dokumen.php' . ($qs !== '' ? '?' . $qs : ''));
        exit;
    }
    header('Location: admin/dashboard.php');
    exit;
}
if (!empty($_SESSION['guru'])) {
    header('Location: guru/kelas.php');
    exit;
}
if (!empty($_SESSION['siswa'])) {
    header('Location: siswa/dashboard.php');
    exit;
}

header('Location: admin/login.php');
exit;
