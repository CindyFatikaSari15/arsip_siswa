<?php
function atas($aktif, $judul = 'SIARSIP') {
    $u = $_SESSION['user'];
    $nama = $u['nama'] ?? 'Pengguna';
    $bagian = array_values(array_filter(explode(' ', trim($nama))));
    $inisial = '';
    foreach (array_slice($bagian, 0, 2) as $kata) {
        $inisial .= strtoupper(substr($kata, 0, 1));
    }
    if ($inisial === '') $inisial = 'AD';

    $halaman_admin = basename(dirname($_SERVER['SCRIPT_FILENAME'])) === 'admin';
    $prefix = $halaman_admin ? '' : 'admin/';
    $css_ver = @filemtime(__DIR__ . '/style.css') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($judul) ?> | SIARSIP</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e($prefix) ?>style.css?v=<?= $css_ver ?>" rel="stylesheet">
</head>
<body class="app">
<aside class="sidebar">
  <a class="brand" href="<?= e($prefix) ?>dashboard.php">
    <span class="brand-logo"><i class="bi bi-mortarboard"></i></span>
    <span><b>SIARSIP</b><small>Arsip Digital Sekolah</small></span>
  </a>

  <div class="menu-group">
    <p class="menu-title">MENU UTAMA</p>
    <nav class="menu">
      <a class="<?= $aktif === 'dashboard' ? 'active' : '' ?>" href="<?= e($prefix) ?>dashboard.php">
        <i class="bi bi-grid"></i> Dashboard
      </a>
      <a class="<?= $aktif === 'siswa' ? 'active' : '' ?>" href="<?= e($prefix) ?>siswa.php">
        <i class="bi bi-people"></i> Data Siswa
      </a>
      <a class="<?= $aktif === 'kelas' ? 'active' : '' ?>" href="<?= e($prefix) ?>kelas.php">
        <i class="bi bi-book"></i> Data Kelas
      </a>
      <a class="<?= $aktif === 'dokumen' ? 'active' : '' ?>" href="<?= e($prefix) ?>dokumen.php">
        <i class="bi bi-file-earmark-text"></i> Dokumen Arsip
      </a>
      <a class="<?= $aktif === 'profil' ? 'active' : '' ?>" href="<?= e($prefix) ?>profil.php">
        <i class="bi bi-person-circle"></i> Profil Saya
      </a>
    </nav>
  </div>

  <?php if (in_array($u['role'] ?? '', ['admin', 'petugas'], true)): ?>
    <div class="menu-group">
      <p class="menu-title">KEAMANAN DATA</p>
      <nav class="menu">
        <a class="<?= $aktif === 'backup' ? 'active' : '' ?>" href="<?= e($prefix) ?>backup.php">
          <i class="bi bi-database"></i> Backup Data
        </a>
      </nav>
    </div>
  <?php endif; ?>

  <div class="user-box">
    <a href="<?= e($prefix) ?>profil.php" style="display:flex;align-items:center;gap:10px;flex:1;min-width:0;color:inherit" title="Profil saya">
      <span class="avatar"><?= e($inisial) ?></span>
      <span class="user-info">
        <b><?= e($nama) ?></b>
        <small><?= ($u['role'] ?? '') === 'admin' ? 'Admin Arsip' : 'Petugas TU' ?></small>
      </span>
    </a>
    <a class="logout" href="<?= e($prefix) ?>logout.php" title="Keluar"><i class="bi bi-box-arrow-right"></i></a>
  </div>
</aside>
<main class="main">
<?php
}

function bawah() {
?>
</main>
<script>
document.addEventListener('click', function(e) {
  document.querySelectorAll('.dropdown.open').forEach(function(dd) {
    if (!dd.contains(e.target)) dd.classList.remove('open');
  });
});
</script>
</body>
</html>
<?php
}