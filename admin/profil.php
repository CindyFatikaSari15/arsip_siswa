<?php
require "config.php";
require "layout.php";
$u = wajib_login();
if (($u['role'] ?? '') === 'siswa') { header("Location: ../siswa/dashboard.php"); exit; }
if (($u['role'] ?? '') === 'guru') { header("Location: ../guru/kelas.php"); exit; }

$id_user = (int) ($u['id'] ?? 0);
$p = q(
    "SELECT id_pengguna, nama_lengkap, username, role FROM pengguna WHERE id_pengguna=? LIMIT 1",
    (string) $id_user
)->fetch_assoc();

$nama = $p['nama_lengkap'] ?? ($u['nama'] ?? 'Pengguna');
$username = $p['username'] ?? ($u['username'] ?? '-');
$role = $p['role'] ?? ($u['role'] ?? 'petugas');
$role_label = $role === 'admin' ? 'Admin Arsip' : 'Petugas TU';

$bagian = array_values(array_filter(explode(' ', trim($nama))));
$inisial = '';
foreach (array_slice($bagian, 0, 2) as $kata) $inisial .= strtoupper(substr($kata, 0, 1));
if ($inisial === '') $inisial = 'AD';

$total_aktivitas = (int) satu("SELECT COUNT(*) FROM log_aktivitas WHERE id_pengguna=?", (string) $id_user);
$aktivitas = q(
    "SELECT waktu_aktivitas, jenis_aktivitas, keterangan
     FROM log_aktivitas WHERE id_pengguna=? ORDER BY id_log DESC LIMIT 5",
    (string) $id_user
);
$aktivitas_arr = [];
while ($ak = $aktivitas->fetch_assoc()) $aktivitas_arr[] = $ak;

$terakhir_label = 'Belum ada';
if ($aktivitas_arr) {
    $ts = strtotime($aktivitas_arr[0]['waktu_aktivitas']);
    $terakhir_label = date('Y-m-d', $ts) === date('Y-m-d')
        ? 'Hari ini, ' . date('H:i', $ts)
        : siarsip_tgl($aktivitas_arr[0]['waktu_aktivitas']) . ', ' . date('H:i', $ts);
}

atas('profil', 'Profil Saya');
?>
<div class="page-head">
  <div>
    <h1>PROFIL SAYA</h1>
    <p>Informasi akun Anda di sistem arsip digital SIARSIP.</p>
  </div>
</div>

<div class="banner-card">
  <div style="display:flex;align-items:center;gap:18px">
    <span class="avatar" style="width:68px;height:68px;font-size:24px;flex:none"><?= e($inisial) ?></span>
    <div>
      <b style="font-size:20px"><?= e($nama) ?></b>
      <div class="sub"><?= e($role_label) ?> · @<?= e($username) ?></div>
    </div>
  </div>
  <a class="btn btn-primary" href="logout.php"><i class="bi bi-box-arrow-right"></i> Keluar</a>
</div>

<div class="cards">
  <div class="stat-card">
    <div class="stat-label"><span class="stat-icon blue"><i class="bi bi-person-badge"></i></span>Peran</div>
    <b style="font-size:26px"><?= e($role_label) ?></b>
    <small class="muted">Hak akses pengelolaan arsip</small>
  </div>
  <div class="stat-card">
    <div class="stat-label"><span class="stat-icon green"><i class="bi bi-activity"></i></span>Total Aktivitas</div>
    <b><?= number_format($total_aktivitas, 0, ',', '.') ?></b>
    <small>Tercatat di log sistem</small>
  </div>
  <div class="stat-card">
    <div class="stat-label"><span class="stat-icon purple"><i class="bi bi-clock-history"></i></span>Aktivitas Terakhir</div>
    <b style="font-size:22px"><?= e($terakhir_label) ?></b>
    <small class="muted"><?= $aktivitas_arr ? e($aktivitas_arr[0]['jenis_aktivitas']) : 'Belum ada aktivitas' ?></small>
  </div>
</div>

<div class="detail-grid" style="grid-template-columns:minmax(0,1fr) minmax(0,1fr)">
  <section class="card">
    <h2 style="margin-bottom:6px">Data Akun</h2>
    <p class="sub" style="margin-bottom:6px">Informasi dasar akun yang sedang digunakan.</p>
    <div class="kv-list">
      <div class="kv-row"><span>Nama lengkap</span><b><?= e($nama) ?></b></div>
      <div class="kv-row"><span>Username</span><b><?= e($username) ?></b></div>
      <div class="kv-row"><span>Peran</span><b><?= e($role_label) ?></b></div>
    </div>
  </section>

  <section class="card">
    <h2 style="margin-bottom:6px">Aktivitas Terbaru</h2>
    <p class="sub" style="margin-bottom:6px">5 aktivitas terakhir yang Anda lakukan.</p>
    <?php foreach ($aktivitas_arr as $ak): ?>
      <div class="list-row">
        <div>
          <span class="name"><?= e($ak['keterangan'] ?: $ak['jenis_aktivitas']) ?></span>
          <span class="sub"><?= e(siarsip_tgl($ak['waktu_aktivitas'])) ?>, <?= e(date('H:i', strtotime($ak['waktu_aktivitas']))) ?></span>
        </div>
        <span class="badge b-info"><?= e($ak['jenis_aktivitas']) ?></span>
      </div>
    <?php endforeach; ?>
    <?php if (!$aktivitas_arr): ?>
      <p class="empty-state" style="padding:18px 0 !important">Belum ada aktivitas tercatat.</p>
    <?php endif; ?>
  </section>
</div>

<?php bawah(); ?>