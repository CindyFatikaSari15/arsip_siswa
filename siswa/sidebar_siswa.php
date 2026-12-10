<?php
$sw    = $_SESSION['siswa'];
$nama  = $sw['nama'] ?? 'Siswa';
$bagian = array_values(array_filter(explode(' ', trim($nama))));
$init = '';
foreach (array_slice($bagian, 0, 2) as $kata) $init .= strtoupper(substr($kata, 0, 1));
if ($init === '') $init = 'SW';

$page  = basename($_SERVER['PHP_SELF']);
$aktif = fn($f) => $f === $page ? 'active' : '';
?>
<aside class="sidebar">
  <a class="brand" href="dashboard.php">
    <span class="brand-logo"><i class="bi bi-mortarboard"></i></span>
    <span><b>SIARSIP</b><small>Arsip Digital Sekolah</small></span>
  </a>

  <div class="menu-group">
    <p class="menu-title">MENU UTAMA</p>
    <nav class="menu">
      <a href="dashboard.php" class="<?= $aktif('dashboard.php') ?>"><i class="bi bi-grid"></i> Beranda</a>
      <a href="profil.php" class="<?= $aktif('profil.php') ?>"><i class="bi bi-person"></i> Profil Saya</a>
      <a href="dokumen-saya.php" class="<?= $aktif('dokumen-saya.php') ?>"><i class="bi bi-file-earmark-text"></i> Dokumen Saya</a>
    </nav>
  </div>

  <div class="user-box">
    <span class="avatar"><?= htmlspecialchars($init) ?></span>
    <span class="user-info">
      <b><?= htmlspecialchars($nama) ?></b>
      <small>Siswa</small>
    </span>
    <a class="logout" href="logout.php" title="Keluar"><i class="bi bi-box-arrow-right"></i></a>
  </div>
</aside>
