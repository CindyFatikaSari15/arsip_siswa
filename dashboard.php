<?php
require "config.php";
require "layout.php";
$u = wajib_login();
if (($u['role'] ?? '') === 'siswa') { header("Location: ../siswa/dashboard.php"); exit; }
if (($u['role'] ?? '') === 'guru') { header("Location: ../guru/kelas.php"); exit; }

$hari = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
$bulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

$total_siswa = (int) satu("SELECT COUNT(*) FROM siswa");
$siswa_tahun_ini = (int) satu("SELECT COUNT(*) FROM siswa WHERE tahun_masuk=?", date('Y'));
$siswa_aktif = (int) satu("SELECT COUNT(*) FROM siswa WHERE COALESCE(NULLIF(status_siswa,''),'Aktif')='Aktif'");

$total_dokumen = (int) satu("SELECT COUNT(*) FROM dokumen_arsip");
$dok_bulan_ini = (int) satu("SELECT COUNT(*) FROM dokumen_arsip WHERE DATE_FORMAT(COALESCE(tanggal_unggah,tanggal_dokumen),'%Y-%m')=?", date('Y-m'));

$backup_akhir = q("SELECT * FROM riwayat_backup ORDER BY id_backup DESC LIMIT 1")->fetch_assoc();
$backup_waktu = 'Belum ada';
$backup_info = 'Belum pernah dicadangkan';
if ($backup_akhir) {
    $ts = strtotime($backup_akhir['waktu_mulai']);
    $backup_waktu = date('Y-m-d', $ts) === date('Y-m-d')
        ? 'Hari ini, ' . date('H:i', $ts)
        : siarsip_tgl($backup_akhir['waktu_mulai']) . ', ' . date('H:i', $ts);
    $backup_info = ($backup_akhir['status_backup'] ?? 'Berhasil') . ' · ' . siarsip_format_size((int) $backup_akhir['ukuran_bytes']) . ' · ' . ($backup_akhir['tipe_backup'] ?? 'Penuh');
}

$kelas = q(
    "SELECT k.id_kelas, k.nama_kelas, COUNT(d.id_dokumen) AS total,
            COALESCE(SUM(d.status_verifikasi='Terverifikasi'), 0) AS terverifikasi
     FROM kelas k
     LEFT JOIN siswa s ON s.id_kelas=k.id_kelas
     LEFT JOIN dokumen_arsip d ON d.id_siswa=s.id_siswa
     GROUP BY k.id_kelas, k.nama_kelas
     ORDER BY k.nama_kelas"
);
$warna = ['#2563eb', '#5b8def', '#f59e0b'];
$n = 0;

atas('dashboard', 'Dashboard');
?>
<div class="page-head">
  <div>
    <h1>Selamat datang, <?= e($u['nama']) ?></h1>
    <p>Ringkasan arsip digital · <?= $hari[date('w')] . ', ' . date('j') . ' ' . $bulan[date('n')] . ' ' . date('Y') ?></p>
  </div>
</div>

<div class="cards">
  <div class="stat-card">
    <div class="stat-label">
      <span class="stat-icon blue"><i class="bi bi-people"></i></span>
      Total Siswa
    </div>
    <b><?= number_format($total_siswa, 0, ',', '.') ?></b>
    <small><?= $siswa_tahun_ini > 0 ? "+$siswa_tahun_ini siswa tahun ajaran ini" : "$siswa_aktif siswa berstatus aktif" ?></small>
  </div>

  <div class="stat-card">
    <div class="stat-label">
      <span class="stat-icon purple"><i class="bi bi-file-earmark-text"></i></span>
      Total Dokumen
    </div>
    <b><?= number_format($total_dokumen, 0, ',', '.') ?></b>
    <small>+<?= $dok_bulan_ini ?> dokumen bulan ini</small>
  </div>

  <a class="stat-card" href="backup.php">
    <div class="stat-label">
      <span class="stat-icon green"><i class="bi bi-database"></i></span>
      Backup Terakhir
    </div>
    <b style="font-size:26px"><?= e($backup_waktu) ?></b>
    <small><?= e($backup_info) ?></small>
  </a>
</div>

<section class="card completion-card">
  <h2>Kelengkapan Arsip per Kelas</h2>
  <p class="sub">Persentase siswa dengan dokumen wajib lengkap &amp; terverifikasi</p>

  <?php foreach ($kelas as $k):
    $persen = $k['total'] ? (int) round($k['terverifikasi'] / $k['total'] * 100) : 0;
    $bar_color = $warna[$n++ % count($warna)];
  ?>
    <div class="bar">
      <span><?= e($k['nama_kelas']) ?></span>
      <div class="bar-track">
        <div class="bar-fill" style="width:<?= $persen ?>%;background:<?= e($bar_color) ?>"></div>
      </div>
      <b><?= $persen ?>%</b>
    </div>
  <?php endforeach; ?>

  <?php if ($kelas->num_rows === 0): ?>
    <p class="empty-state">Belum ada data kelas. Tambahkan kelas di menu Data Kelas.</p>
  <?php endif; ?>
</section>

<?php bawah(); ?>
