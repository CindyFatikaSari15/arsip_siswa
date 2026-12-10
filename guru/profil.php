<?php
session_start();
if (!isset($_SESSION['guru'])) {
    header('Location: ../admin/login.php?role=guru');
    exit;
}
include __DIR__ . "/../admin/koneksi.php";

function e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

$nama = $_SESSION['guru']['nama'];
$idg  = (int) $_SESSION['guru']['id'];
$ta   = date('n') >= 7 ? date('Y') . '/' . (date('Y') + 1) : (date('Y') - 1) . '/' . date('Y');

$bagian = array_values(array_filter(explode(' ', trim($nama))));
$init = '';
foreach (array_slice($bagian, 0, 2) as $kata) $init .= strtoupper(substr($kata, 0, 1));
if ($init === '') $init = 'GR';

// Kelas yang diampu
$stmt = mysqli_prepare($koneksi, "SELECT id_kelas, nama_kelas, tahun_ajaran FROM kelas WHERE id_wali_kelas = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $idg);
mysqli_stmt_execute($stmt);
$kelas = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if ($kelas && !empty($kelas['tahun_ajaran'])) {
    $ta = $kelas['tahun_ajaran'];
}

// Jumlah siswa di kelas
$jml_siswa = 0;
if ($kelas) {
    $st = mysqli_prepare($koneksi, "SELECT COUNT(*) FROM siswa WHERE id_kelas = ?");
    mysqli_stmt_bind_param($st, 'i', $kelas['id_kelas']);
    mysqli_stmt_execute($st);
    $jml_siswa = (int) mysqli_fetch_row(mysqli_stmt_get_result($st))[0];
}

// Data profil guru (tabel & kolom kunci dicari otomatis dari relasi kelas.id_wali_kelas)
$profil = [];
try {
    $tbl = 'guru'; $pk = 'id_guru';
    $rel = mysqli_query($koneksi, "SELECT REFERENCED_TABLE_NAME AS t, REFERENCED_COLUMN_NAME AS c
        FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kelas' AND COLUMN_NAME = 'id_wali_kelas'
          AND REFERENCED_TABLE_NAME IS NOT NULL LIMIT 1");
    if ($rel && ($rr = mysqli_fetch_assoc($rel))) { $tbl = $rr['t']; $pk = $rr['c']; }
    if (preg_match('/^\w+$/', $tbl) && preg_match('/^\w+$/', $pk)) {
        $stP = mysqli_prepare($koneksi, "SELECT * FROM `$tbl` WHERE `$pk` = ? LIMIT 1");
        mysqli_stmt_bind_param($stP, 'i', $idg);
        mysqli_stmt_execute($stP);
        $rowP = mysqli_fetch_assoc(mysqli_stmt_get_result($stP)) ?: [];
        foreach ($rowP as $k => $v) {
            if (preg_match('/pass|hash|token|reset|^id(_|$)|_id$/i', $k)) continue;
            if ($v === null || $v === '') continue;
            $profil[ucwords(str_replace('_', ' ', $k))] = $v;
        }
    }
} catch (Throwable $ex) {
    $profil = [];
}

$css_ver = @filemtime(dirname(__DIR__) . '/admin/style.css') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Profil Saya | SIARSIP</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../admin/style.css?v=<?= $css_ver ?>">
</head>
<body class="app">
<aside class="sidebar">
  <a class="brand" href="kelas.php">
    <span class="brand-logo"><i class="bi bi-mortarboard"></i></span>
    <span><b>SIARSIP</b><small>Arsip Digital Sekolah</small></span>
  </a>

  <div class="menu-group">
    <p class="menu-title">MENU UTAMA</p>
    <nav class="menu">
      <a href="kelas.php"><i class="bi bi-grid"></i> Beranda</a>
      <a href="kelas.php?h=kelas"><i class="bi bi-people"></i> Kelas Saya</a>
      <a href="profil.php" class="active"><i class="bi bi-person-circle"></i> Profil Saya</a>
    </nav>
  </div>

  <div class="user-box">
    <a href="profil.php" style="display:flex;align-items:center;gap:10px;flex:1;min-width:0;color:inherit;text-decoration:none" title="Profil saya">
      <span class="avatar"><?= e($init) ?></span>
      <span class="user-info">
        <b><?= e($nama) ?></b>
        <small>Guru</small>
      </span>
    </a>
    <a class="logout" href="logout.php" title="Keluar"><i class="bi bi-box-arrow-right"></i></a>
  </div>
</aside>

<main class="main">
  <div class="page-head">
    <div>
      <h1>Profil Saya</h1>
      <p>Informasi akun Anda di portal wali kelas SIARSIP.</p>
    </div>
  </div>

  <div class="banner-card">
    <div style="display:flex;align-items:center;gap:18px">
      <span class="avatar" style="width:68px;height:68px;font-size:24px;flex:none"><?= e($init) ?></span>
      <div>
        <b style="font-size:20px"><?= e($nama) ?></b>
        <div class="sub">Guru<?= $kelas ? ' · Wali Kelas ' . e($kelas['nama_kelas']) : '' ?></div>
      </div>
    </div>
    <a class="btn btn-primary" href="logout.php"><i class="bi bi-box-arrow-right"></i> Keluar</a>
  </div>

  <div class="cards">
    <div class="stat-card">
      <div class="stat-label"><span class="stat-icon blue"><i class="bi bi-building"></i></span>Kelas diampu</div>
      <b style="font-size:26px"><?= $kelas ? e($kelas['nama_kelas']) : '-' ?></b>
      <small>Tahun Ajaran <?= e($ta) ?></small>
    </div>
    <div class="stat-card">
      <div class="stat-label"><span class="stat-icon green"><i class="bi bi-people"></i></span>Jumlah siswa</div>
      <b><?= $jml_siswa ?></b>
      <small>Terdaftar di kelas Anda</small>
    </div>
  </div>

  <section class="card">
    <h2 style="margin-bottom:6px">Data akun</h2>
    <p class="sub" style="margin-bottom:12px">Perubahan data guru dilakukan oleh Admin TU.</p>
    <div class="list-row">
      <span class="sub" style="margin:0">Nama lengkap</span>
      <span class="name"><?= e($nama) ?></span>
    </div>
    <?php foreach ($profil as $label => $nilai): if (strcasecmp($label, 'Nama') === 0 || stripos($label, 'nama guru') === 0 || stripos($label, 'nama lengkap') === 0) continue; ?>
      <div class="list-row">
        <span class="sub" style="margin:0"><?= e($label) ?></span>
        <span class="name"><?= e($nilai) ?></span>
      </div>
    <?php endforeach; ?>
    <div class="list-row">
      <span class="sub" style="margin:0">Peran</span>
      <span class="name">Guru / Wali Kelas</span>
    </div>
  </section>
</main>
</body>
</html>