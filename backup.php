<?php
require "config.php";
require "layout.php";
$u = wajib_login();
if (!in_array($u['role'] ?? '', ['admin', 'petugas'], true)) {
    header("Location: dashboard.php");
    exit;
}

$backup_dir = dirname(__DIR__) . "/backups";
if (!is_dir($backup_dir)) {
    @mkdir($backup_dir, 0775, true);
}

if (isset($_GET['unduh'])) {
    $id_b = (int) $_GET['unduh'];
    $row = q("SELECT * FROM riwayat_backup WHERE id_backup=? LIMIT 1", (string) $id_b)->fetch_assoc();
    if ($row) {
        $path = $backup_dir . "/" . basename($row['nama_file']);
        if (is_file($path)) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . basename($path) . '"');
            header('Content-Length: ' . filesize($path));
            readfile($path);
            exit;
        }
    }
    header("Location: backup.php?status=notfound");
    exit;
}

function buat_sql_dump(mysqli $db): string {
    $out = "-- SIARSIP Database Backup\n-- Dibuat: " . date('Y-m-d H:i:s') . "\n\nSET FOREIGN_KEY_CHECKS=0;\n\n";
    $tablesRes = $db->query("SHOW TABLES");
    while ($tRow = $tablesRes->fetch_row()) {
        $table = $tRow[0];
        if ($table === 'riwayat_backup') continue;
        $createRes = $db->query("SHOW CREATE TABLE `{$table}`")->fetch_row();
        $out .= "DROP TABLE IF EXISTS `{$table}`;\n" . $createRes[1] . ";\n\n";
        $dataRes = $db->query("SELECT * FROM `{$table}`");
        while ($row = $dataRes->fetch_assoc()) {
            $cols = array_map(fn($c) => "`{$c}`", array_keys($row));
            $vals = array_map(function ($v) use ($db) {
                if ($v === null) return 'NULL';
                return "'" . $db->real_escape_string((string) $v) . "'";
            }, array_values($row));
            $out .= "INSERT INTO `{$table}` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ");\n";
        }
        $out .= "\n";
    }
    $out .= "SET FOREIGN_KEY_CHECKS=1;\n";
    return $out;
}

$pesan = "";
$pesan_tipe = "info";
if (isset($_GET['status'])) {
    if ($_GET['status'] === 'sukses') $pesan = "Backup data berhasil dibuat dan disimpan!";
    elseif ($_GET['status'] === 'pulih') $pesan = "Data berhasil dipulihkan dari file backup!";
    elseif ($_GET['status'] === 'notfound') {
        $pesan = "File backup tidak ditemukan di penyimpanan.";
        $pesan_tipe = "err";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'buat_backup') {
    $metode = trim($_POST['metode'] ?? 'Penuh');
    if (!in_array($metode, ['Penuh', 'Inkremental'], true)) $metode = 'Penuh';
    $tujuan = trim($_POST['tujuan'] ?? 'Penyimpanan Lokal');
    if ($tujuan === '') $tujuan = 'Penyimpanan Lokal';

    $mulai = date('Y-m-d H:i:s');
    $stamp = date('Ymd_His');
    $sql_content = buat_sql_dump($db);

    $nama_file = "siarsip_backup_{$stamp}.sql";
    $path = $backup_dir . "/" . $nama_file;

    if ($metode === 'Penuh' && class_exists('ZipArchive')) {
        $zip_name = "siarsip_backup_{$stamp}.zip";
        $zip_path = $backup_dir . "/" . $zip_name;
        $zip = new ZipArchive();
        if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            $zip->addFromString('database.sql', $sql_content);
            $uploads_dir = dirname(__DIR__) . "/uploads";
            if (is_dir($uploads_dir)) {
                foreach (scandir($uploads_dir) as $f) {
                    if ($f !== '.' && $f !== '..' && is_file($uploads_dir . '/' . $f)) {
                        $zip->addFile($uploads_dir . '/' . $f, 'uploads/' . $f);
                    }
                }
            }
            $zip->close();
            $nama_file = $zip_name;
            $path = $zip_path;
        } else {
            file_put_contents($path, $sql_content);
        }
    } else {
        file_put_contents($path, $sql_content);
    }

    $ukuran = is_file($path) ? (int) filesize($path) : strlen($sql_content);
    $checksum = is_file($path) ? substr(hash_file('sha256', $path), 0, 12) : substr(hash('sha256', $sql_content), 0, 12);
    $selesai = date('Y-m-d H:i:s');
    $kadaluwarsa = date('Y-m-d', strtotime('+30 days'));
    $id_user = (int) ($u['id'] ?? 0);

    $stmt = $db->prepare(
        "INSERT INTO riwayat_backup (waktu_mulai, waktu_selesai, tipe_backup, tujuan_penyimpanan, nama_file, ukuran_bytes, checksum, kadaluwarsa, status_backup, dibuat_oleh)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Berhasil', ?)"
    );
    $stmt->bind_param('sssssissi', $mulai, $selesai, $metode, $tujuan, $nama_file, $ukuran, $checksum, $kadaluwarsa, $id_user);
    $stmt->execute();
    catat_aktivitas('BACKUP', 'riwayat_backup', $db->insert_id, "Membuat backup {$metode} ({$nama_file})");
    header("Location: backup.php?status=sukses");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'pulihkan') {
    $id_b = (int) ($_POST['id_backup'] ?? 0);
    $row = q("SELECT * FROM riwayat_backup WHERE id_backup=? LIMIT 1", (string) $id_b)->fetch_assoc();
    if ($row) {
        $path = $backup_dir . "/" . basename($row['nama_file']);
        $sql_content = '';
        if (is_file($path)) {
            if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'zip' && class_exists('ZipArchive')) {
                $zip = new ZipArchive();
                if ($zip->open($path) === true) {
                    $sql_content = (string) $zip->getFromName('database.sql');
                    $zip->close();
                }
            } else {
                $sql_content = (string) file_get_contents($path);
            }
        }
        if ($sql_content !== '') {
            $db->multi_query($sql_content);
            while ($db->more_results()) {
                $db->next_result();
            }
            catat_aktivitas('RESTORE', 'riwayat_backup', $id_b, "Memulihkan data dari {$row['nama_file']}");
            header("Location: backup.php?status=pulih");
            exit;
        }
    }
    $pesan = "Gagal memulihkan: file backup tidak tersedia atau rusak.";
    $pesan_tipe = "err";
}

$filter_status = trim($_GET['status_filter'] ?? '');
$where = "";
$params = [];
if ($filter_status !== '' && $filter_status !== 'Semua') {
    $where = "WHERE status_backup=?";
    $params[] = $filter_status;
}

$riwayat = q("SELECT * FROM riwayat_backup $where ORDER BY id_backup DESC", ...$params);
$terakhir = q("SELECT * FROM riwayat_backup ORDER BY id_backup DESC LIMIT 1")->fetch_assoc();
$total_ukuran = (int) satu("SELECT COALESCE(SUM(ukuran_bytes), 0) FROM riwayat_backup");
$total_count = (int) satu("SELECT COUNT(*) FROM riwayat_backup");

$label_terakhir = 'Belum ada';
$sub_terakhir = 'Klik Backup Sekarang untuk mencadangkan data';
if ($terakhir) {
    $ts = strtotime($terakhir['waktu_mulai']);
    $label_terakhir = date('Y-m-d', $ts) === date('Y-m-d')
        ? 'Hari ini, ' . date('H:i', $ts)
        : siarsip_tgl($terakhir['waktu_mulai']) . ', ' . date('H:i', $ts);
    $sub_terakhir = ($terakhir['status_backup'] ?? 'Berhasil') . ' · ' . siarsip_format_size((int) $terakhir['ukuran_bytes']) . ' · ' . ($terakhir['tipe_backup'] ?? 'Penuh');
}

atas('backup', 'Backup Data');
?>
<div class="page-head">
  <div>
    <h1>BACKUP DATA</h1>
    <p>Jadwalkan dan pantau pencadangan data arsip sekolah</p>
  </div>
  <button class="btn btn-primary" type="button" onclick="document.getElementById('modalBackup').showModal()">
    <i class="bi bi-database-add"></i> Backup Sekarang
  </button>
</div>

<?php if ($pesan !== ""): ?>
  <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>">
    <span><i class="bi <?= $pesan_tipe === 'err' ? 'bi-exclamation-circle' : 'bi-check-circle' ?>"></i> <?= e($pesan) ?></span>
  </div>
<?php endif; ?>

<div class="cards-2">
  <div class="stat-card">
    <div class="stat-label">Backup Terakhir</div>
    <b><?= e($label_terakhir) ?></b>
    <small><?= e($sub_terakhir) ?></small>
  </div>
  <div class="stat-card">
    <div class="stat-label">Total Ukuran Backup</div>
    <b><?= e(siarsip_format_size($total_ukuran)) ?></b>
    <small><?= $total_count ?> cadangan tersimpan di server</small>
  </div>
</div>

<section class="card" style="padding:0;overflow:hidden">
  <div class="section-head" style="padding:22px 24px;margin:0">
    <div>
      <h2>Riwayat Backup</h2>
      <p class="sub">Daftar proses pencadangan terbaru</p>
    </div>
    <form method="get" class="filter-select" style="background:var(--surface-alt)">
      <span>Status:</span>
      <select name="status_filter" onchange="this.form.submit()">
        <option value="">Semua</option>
        <option value="Berhasil" <?= $filter_status === 'Berhasil' ? 'selected' : '' ?>>Berhasil</option>
        <option value="Gagal" <?= $filter_status === 'Gagal' ? 'selected' : '' ?>>Gagal</option>
      </select>
    </form>
  </div>

  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>WAKTU</th>
          <th>TIPE</th>
          <th>TITIK PENYIMPANAN</th>
          <th>UKURAN</th>
          <th>CHECKSUM</th>
          <th>KADALUWARSA</th>
          <th>STATUS</th>
          <th>AKSI</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($riwayat as $r):
          $mulai = strtotime($r['waktu_mulai']);
          $selesai = $r['waktu_selesai'] ? strtotime($r['waktu_selesai']) : $mulai;
          $short_hash = strlen($r['checksum']) > 8 ? substr($r['checksum'], 0, 4) . '…' . substr($r['checksum'], -4) : $r['checksum'];
        ?>
          <tr>
            <td>
              <span class="name"><?= e(siarsip_tgl($r['waktu_mulai'])) ?></span>
              <span class="sub"><?= date('H:i', $mulai) ?> – <?= date('H:i', $selesai) ?></span>
            </td>
            <td><?= e($r['tipe_backup']) ?></td>
            <td><?= e($r['tujuan_penyimpanan']) ?></td>
            <td><?= e(siarsip_format_size((int) $r['ukuran_bytes'])) ?></td>
            <td><code><?= e($short_hash ?: '—') ?></code></td>
            <td><?= e(siarsip_tgl($r['kadaluwarsa'])) ?></td>
            <td>
              <span class="badge <?= $r['status_backup'] === 'Berhasil' ? 'b-ok' : 'b-no' ?>">
                <?= e($r['status_backup']) ?>
              </span>
            </td>
            <td>
              <div class="aksi-row">
                <button type="button" class="badge b-ok" style="border:0;cursor:pointer;color:var(--ink)"
                        onclick="bukaPulihkan(<?= (int) $r['id_backup'] ?>, '<?= e(siarsip_tgl($r['waktu_mulai']) . ' (' . $r['tipe_backup'] . ')') ?>')">
                  Pulihkan
                </button>
                <a class="icon-btn" href="backup.php?unduh=<?= (int) $r['id_backup'] ?>" title="Unduh file backup">
                  <i class="bi bi-download"></i>
                </a>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if ($riwayat->num_rows === 0): ?>
          <tr>
            <td colspan="8" class="empty-state">Belum ada riwayat backup. Klik tombol <b>Backup Sekarang</b> untuk memulai pencadangan.</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<dialog id="modalBackup" class="modal">
  <h3>Mulai Backup Sekarang</h3>
  <p class="modal-sub">Pilih jenis dan tujuan penyimpanan cadangan</p>
  <form method="post">
    <input type="hidden" name="aksi" value="buat_backup">
    <div class="field">
      <label for="metodeBackup">Metode Backup</label>
      <select id="metodeBackup" class="select" name="metode">
        <option value="Penuh">Backup Penuh (Seluruh Database &amp; Berkas Arsip)</option>
        <option value="Inkremental">Backup Inkremental (Database SQL)</option>
      </select>
    </div>
    <div class="field">
      <label for="tujuanBackup">Tujuan Penyimpanan</label>
      <select id="tujuanBackup" class="select" name="tujuan">
        <option value="Penyimpanan Lokal">Penyimpanan Lokal Server</option>
        <option value="Google Drive Sekolah">Google Drive Sekolah (Salinan Lokal)</option>
      </select>
    </div>
    <div class="form-actions">
      <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
      <button type="submit" class="btn btn-primary">Mulai Backup</button>
    </div>
  </form>
</dialog>

<dialog id="modalPulihkan" class="modal">
  <h3>Pemulihan Data</h3>
  <p class="modal-sub">Apakah Anda yakin ingin memulihkan database ke titik cadangan <b id="pulihLabel"></b>? Perubahan terbaru setelah waktu tersebut akan ditimpa.</p>
  <form method="post">
    <input type="hidden" name="aksi" value="pulihkan">
    <input type="hidden" name="id_backup" id="pulihId">
    <div class="form-actions">
      <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
      <button type="submit" class="btn btn-primary">Ya, Pulihkan Data</button>
    </div>
  </form>
</dialog>

<script>
function bukaPulihkan(id, label) {
  document.getElementById('pulihId').value = id;
  document.getElementById('pulihLabel').textContent = label;
  document.getElementById('modalPulihkan').showModal();
}
</script>

<?php bawah(); ?>
