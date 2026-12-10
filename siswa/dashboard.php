<?php
session_start();
if (!isset($_SESSION['siswa'])) {
    header('Location: ../admin/login.php?role=siswa');
    exit;
}
include __DIR__ . "/../admin/koneksi.php";
function e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

$id = (int) $_SESSION['siswa']['id'];
$stmt = mysqli_prepare($koneksi,
    "SELECT s.*, k.nama_kelas
     FROM siswa s
     LEFT JOIN kelas k ON s.id_kelas = k.id_kelas
     WHERE s.id_siswa = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$s = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$s) {
    session_destroy();
    header('Location: ../admin/login.php?role=siswa');
    exit;
}

$docs_res = mysqli_query($koneksi,
    "SELECT d.*, c.nama_kategori
     FROM dokumen_arsip d
     LEFT JOIN kategori_dokumen c ON c.id_kategori=d.id_kategori
     WHERE d.id_siswa = $id
     ORDER BY d.id_dokumen DESC");

$terverifikasi = 0;
$menunggu = 0;
$ditolak = 0;
$uploaded_names = [];
$ditolak_list = [];

while ($d = mysqli_fetch_assoc($docs_res)) {
    $st = $d['status_verifikasi'] ?: 'Menunggu';
    if ($st === 'Terverifikasi') $terverifikasi++;
    elseif ($st === 'Ditolak') {
        $ditolak++;
        $ditolak_list[] = $d;
    } else {
        $menunggu++;
    }
    $uploaded_names[] = strtolower($d['nama_dokumen'] ?? '');
}

$wajib = siarsip_dokumen_wajib();
$belum = [];
foreach ($wajib as $nw => $kw) {
    if (!in_array(strtolower($nw), $uploaded_names, true)) {
        $belum[] = $nw;
    }
}

$bagian = array_values(array_filter(explode(' ', trim($s['nama_siswa']))));
$nama_depan = $bagian[0] ?? $s['nama_siswa'];
$init = '';
foreach (array_slice($bagian, 0, 2) as $k) $init .= strtoupper(substr($k, 0, 1));
$css_ver = @filemtime(dirname(__DIR__) . '/admin/style.css') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Beranda Siswa | SIARSIP</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../admin/style.css?v=<?= $css_ver ?>">
</head>
<body class="app">
<?php include __DIR__ . '/sidebar_siswa.php'; ?>

<main class="main">
  <div class="page-head">
    <div>
      <h1>Selamat datang, <?= e($nama_depan) ?></h1>
      <p>Pantau kelengkapan dan status verifikasi dokumen arsip Anda.</p>
    </div>
  </div>

  <div class="banner-card">
    <div class="banner-left">
      <div class="profile-avatar" style="width:48px;height:48px;margin:0;font-size:16px"><?= e($init ?: 'SW') ?></div>
      <div>
        <b style="font-size:16px"><?= e($s['nama_siswa']) ?></b>
        <div class="sub">NIS <?= e($s['nis']) ?> · <?= e($s['nama_kelas'] ?: 'Belum ditentukan') ?></div>
      </div>
    </div>
    <span class="badge b-ok"><?= e($s['status_siswa'] ?: 'Aktif') ?></span>
  </div>

  <?php if (count($belum) > 0): ?>
    <div class="banner-warn">
      <div>
        <h3><?= count($belum) ?> dokumen wajib belum diunggah</h3>
        <p>Segera lengkapi: <?= e(implode(', ', array_slice($belum, 0, 3))) ?><?= count($belum) > 3 ? ', dan lainnya' : '' ?></p>
      </div>
      <a class="btn btn-primary" href="dokumen-saya.php">Lihat Dokumen</a>
    </div>
  <?php endif; ?>

  <div class="cards">
    <div class="stat-card">
      <div class="stat-label"><span class="stat-icon green"><i class="bi bi-check-circle"></i></span>Terverifikasi</div>
      <b><?= $terverifikasi ?></b>
      <small>Dokumen disetujui Admin TU</small>
    </div>
    <div class="stat-card">
      <div class="stat-label"><span class="stat-icon amber"><i class="bi bi-hourglass-split"></i></span>Menunggu</div>
      <b><?= $menunggu ?></b>
      <small class="warn">Sedang diperiksa</small>
    </div>
    <div class="stat-card">
      <div class="stat-label"><span class="stat-icon red"><i class="bi bi-x-circle"></i></span>Ditolak</div>
      <b><?= $ditolak ?></b>
      <small style="color:var(--no)">Perlu unggah ulang</small>
    </div>
  </div>

  <?php if (count($ditolak_list) > 0): ?>
    <section class="card">
      <h2 style="margin-bottom:12px">Perlu tindakan</h2>
      <?php foreach ($ditolak_list as $dl): ?>
        <div class="list-row">
          <div>
            <span class="name"><strong><?= e($dl['nama_dokumen']) ?></strong> ditolak.</span>
            <?php if (!empty($dl['catatan_admin'])): ?>
              <span class="sub" style="color:var(--no)">Catatan: <?= e($dl['catatan_admin']) ?></span>
            <?php endif; ?>
          </div>
          <a class="btn btn-sm btn-primary" href="dokumen-saya.php?f=ditolak">Ganti File</a>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
</main>
</body>
</html>
