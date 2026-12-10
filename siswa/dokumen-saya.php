<?php
session_start();
if (!isset($_SESSION['siswa'])) {
    header('Location: ../admin/login.php?role=siswa');
    exit;
}
include __DIR__ . "/../admin/koneksi.php";
function e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

$id = (int) $_SESSION['siswa']['id'];
$pesan = "";
$pesan_tipe = "info";
if (($_GET['status'] ?? '') === 'ok') $pesan = "Dokumen berhasil diunggah dan sedang menunggu verifikasi Admin TU.";
if (($_GET['status'] ?? '') === 'ganti') $pesan = "Berkas dokumen berhasil diperbarui dan dikirim ulang untuk verifikasi.";

$cekKat = mysqli_query($koneksi, "SELECT COUNT(*) FROM kategori_dokumen");
if ($cekKat && (int) mysqli_fetch_row($cekKat)[0] === 0) {
    foreach (['Identitas Siswa', 'Ijazah & Transkrip', 'Rapor', 'Lainnya'] as $kd) {
        mysqli_query($koneksi, "INSERT INTO kategori_dokumen (nama_kategori) VALUES ('" . mysqli_real_escape_string($koneksi, $kd) . "')");
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['unggah_baru']) || isset($_POST['ganti_file']))) {
    $is_ganti = isset($_POST['ganti_file']);
    $id_dok = (int) ($_POST['id_dokumen'] ?? 0);
    $nama_dok = trim($_POST['nama_dokumen'] ?? '');

    if (!isset($_FILES['dokumen']) || $_FILES['dokumen']['error'] !== 0) {
        $pesan = "Silakan pilih berkas pindaian (PDF, JPG, atau PNG).";
        $pesan_tipe = "err";
    } else {
        $ext = strtolower(pathinfo($_FILES['dokumen']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            $pesan = "Format berkas harus PDF, JPG, atau PNG.";
            $pesan_tipe = "err";
        } elseif ($_FILES['dokumen']['size'] > 5 * 1024 * 1024) {
            $pesan = "Ukuran berkas maksimal 5 MB.";
            $pesan_tipe = "err";
        } else {
            $uploads_dir = dirname(__DIR__) . "/uploads";
            if (!is_dir($uploads_dir)) @mkdir($uploads_dir, 0775, true);
            $nama_file = uniqid('sw_') . '.' . $ext;
            $rel_path = 'uploads/' . $nama_file;
            if (move_uploaded_file($_FILES['dokumen']['tmp_name'], $uploads_dir . '/' . $nama_file)) {
                $size = (int) $_FILES['dokumen']['size'];
                if ($is_ganti && $id_dok > 0) {
                    $lama = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT file_dokumen FROM dokumen_arsip WHERE id_dokumen=$id_dok AND id_siswa=$id LIMIT 1"));
                    if ($lama) {
                        $stmt = mysqli_prepare($koneksi,
                            "UPDATE dokumen_arsip SET file_dokumen=?, ukuran_file=?, status_verifikasi='Menunggu', catatan_admin=NULL, tanggal_unggah=NOW() WHERE id_dokumen=? AND id_siswa=?");
                        mysqli_stmt_bind_param($stmt, 'siii', $rel_path, $size, $id_dok, $id);
                        mysqli_stmt_execute($stmt);
                        if (strpos((string) ($lama['file_dokumen'] ?? ''), 'uploads/') === 0) {
                            $lok = $uploads_dir . '/' . basename($lama['file_dokumen']);
                            if (is_file($lok)) @unlink($lok);
                        }
                        header("Location: dokumen-saya.php?status=ganti");
                        exit;
                    }
                } elseif ($nama_dok !== '') {
                    $wajib_map = siarsip_dokumen_wajib();
                    $kat_nama = $wajib_map[$nama_dok] ?? 'Lainnya';
                    $kr = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT id_kategori FROM kategori_dokumen WHERE nama_kategori='" . mysqli_real_escape_string($koneksi, $kat_nama) . "' LIMIT 1"));
                    if (!$kr) {
                        $kr = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT id_kategori FROM kategori_dokumen ORDER BY id_kategori ASC LIMIT 1"));
                    }
                    $id_kat = (int) ($kr['id_kategori'] ?? 1);
                    $stmt = mysqli_prepare($koneksi,
                        "INSERT INTO dokumen_arsip (id_kategori, id_siswa, nama_dokumen, tanggal_dokumen, status_verifikasi, file_dokumen, ukuran_file, tanggal_unggah)
                         VALUES (?, ?, ?, CURDATE(), 'Menunggu', ?, ?, NOW())");
                    mysqli_stmt_bind_param($stmt, 'iissi', $id_kat, $id, $nama_dok, $rel_path, $size);
                    mysqli_stmt_execute($stmt);
                    header("Location: dokumen-saya.php?status=ok");
                    exit;
                }
            } else {
                $pesan = "Gagal mengunggah berkas.";
                $pesan_tipe = "err";
            }
        }
    }
}

$docs_res = mysqli_query($koneksi,
    "SELECT d.*, c.nama_kategori
     FROM dokumen_arsip d
     LEFT JOIN kategori_dokumen c ON c.id_kategori=d.id_kategori
     WHERE d.id_siswa=$id
     ORDER BY d.id_dokumen DESC");

$docs = [];
$uploaded_names = [];
while ($r = mysqli_fetch_assoc($docs_res)) {
    $docs[] = $r;
    $uploaded_names[] = strtolower($r['nama_dokumen'] ?? '');
}

$wajib = siarsip_dokumen_wajib();
$belum = [];
foreach ($wajib as $nw => $kw) {
    if (!in_array(strtolower($nw), $uploaded_names, true)) {
        $belum[] = ['nama' => $nw, 'kategori' => $kw];
    }
}

$f = $_GET['f'] ?? 'semua';
if (!in_array($f, ['semua', 'terverifikasi', 'menunggu', 'ditolak', 'belum'], true)) $f = 'semua';

$filtered_docs = array_filter($docs, function ($d) use ($f) {
    $st = $d['status_verifikasi'] ?: 'Menunggu';
    if ($f === 'terverifikasi') return $st === 'Terverifikasi';
    if ($f === 'menunggu') return $st === 'Menunggu';
    if ($f === 'ditolak') return $st === 'Ditolak';
    if ($f === 'belum') return false;
    return true;
});

$css_ver = @filemtime(dirname(__DIR__) . '/admin/style.css') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dokumen Saya | SIARSIP</title>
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
      <h1>Dokumen Saya</h1>
      <p>Unggah dan pantau status verifikasi berkas arsip pribadi Anda</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="bukaUnggahSiswa('')">
      <i class="bi bi-upload"></i> Unggah Dokumen
    </button>
  </div>

  <?php if ($pesan !== ""): ?>
    <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>"><?= e($pesan) ?></div>
  <?php endif; ?>

  <div class="chips" style="margin-bottom:18px">
    <?php foreach ([
      'semua' => 'Semua (' . (count($docs) + count($belum)) . ')',
      'terverifikasi' => 'Terverifikasi',
      'menunggu' => 'Menunggu',
      'ditolak' => 'Ditolak',
      'belum' => 'Belum diunggah (' . count($belum) . ')'
    ] as $key => $label): ?>
      <a class="chip <?= $f === $key ? 'active' : '' ?>" href="dokumen-saya.php?f=<?= $key ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>

  <?php foreach ($filtered_docs as $d):
    $st = $d['status_verifikasi'] ?: 'Menunggu';
    $b_cls = $st === 'Terverifikasi' ? 'b-ok' : ($st === 'Ditolak' ? 'b-no' : 'b-warn');
    $card_cls = $st === 'Ditolak' ? 'ditolak' : '';
    $file_rel = (string) ($d['file_dokumen'] ?? '');
    $file_url = '../' . ltrim($file_rel, '/');
    $ukuran = (int) ($d['ukuran_file'] ?? 0);
    if ($ukuran === 0 && $file_rel !== '' && is_file(dirname(__DIR__) . '/' . $file_rel)) {
        $ukuran = (int) filesize(dirname(__DIR__) . '/' . $file_rel);
    }
  ?>
    <div class="doc-card <?= $card_cls ?>">
      <div style="min-width:0;flex:1">
        <div style="display:flex;align-items:center;gap:12px">
          <span class="doc-icon"><i class="bi bi-file-earmark-text"></i></span>
          <div>
            <b style="font-size:15px"><?= e($d['nama_dokumen']) ?></b>
            <div class="sub"><?= e(basename($file_rel ?: 'berkas')) ?> · <?= e(siarsip_format_size($ukuran)) ?> · <?= e($d['nama_kategori'] ?: 'Lainnya') ?></div>
          </div>
        </div>
        <?php if ($st === 'Ditolak' && !empty($d['catatan_admin'])): ?>
          <div class="doc-note"><strong>Catatan Admin:</strong> <?= e($d['catatan_admin']) ?></div>
        <?php endif; ?>
      </div>
      <div class="aksi-row">
        <span class="badge <?= $b_cls ?>"><?= e($st) ?></span>
        <?php if ($file_rel !== ''): ?>
          <button type="button" class="btn btn-sm" onclick="bukaPratinjauSiswa('<?= e($d['nama_dokumen']) ?>', '<?= e($file_url) ?>')">
            <i class="bi bi-eye"></i> Pratinjau
          </button>
        <?php endif; ?>
        <?php if ($st !== 'Terverifikasi'): ?>
          <button type="button" class="btn btn-sm btn-primary" onclick="bukaGantiFile(<?= (int) $d['id_dokumen'] ?>, '<?= e($d['nama_dokumen']) ?>')">
            Ganti File
          </button>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if ($f === 'semua' || $f === 'belum'): ?>
    <?php foreach ($belum as $bw): ?>
      <div class="doc-card kosong">
        <div style="display:flex;align-items:center;gap:12px">
          <span class="doc-icon" style="background:#fff;color:var(--green)"><i class="bi bi-file-earmark-plus"></i></span>
          <div>
            <b style="font-size:15px"><?= e($bw['nama']) ?></b>
            <div class="sub">Dokumen wajib · Kategori: <?= e($bw['kategori']) ?></div>
          </div>
        </div>
        <div class="aksi-row">
          <span class="badge b-warn">Belum diunggah</span>
          <button type="button" class="btn btn-sm btn-primary" onclick="bukaUnggahSiswa('<?= e($bw['nama']) ?>')">
            <i class="bi bi-upload"></i> Unggah
          </button>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</main>

<dialog id="modalUnggahSiswa" class="modal">
  <h3>Unggah Dokumen</h3>
  <p class="modal-sub">Setelah diunggah, dokumen berstatus Menunggu sampai diperiksa Admin TU.</p>
  <form method="post" enctype="multipart/form-data">
    <div class="field">
      <label>Jenis dokumen</label>
      <input id="unggahJenis" class="input" name="nama_dokumen" list="listJenisSiswa" placeholder="Contoh: Akta Kelahiran" required>
      <datalist id="listJenisSiswa">
        <?php foreach (array_keys($wajib) as $jw): ?>
          <option value="<?= e($jw) ?>">
        <?php endforeach; ?>
      </datalist>
    </div>
    <div class="field">
      <label>Berkas pindaian (PDF / JPG / PNG, maks 5 MB)</label>
      <input class="input" type="file" name="dokumen" accept=".pdf,.jpg,.jpeg,.png" required>
    </div>
    <div class="form-actions">
      <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
      <button type="submit" name="unggah_baru" class="btn btn-primary">Unggah Dokumen</button>
    </div>
  </form>
</dialog>

<dialog id="modalGantiFile" class="modal">
  <h3>Ganti File Dokumen</h3>
  <p class="modal-sub">Unggah ulang berkas untuk <b id="gantiJudul"></b></p>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="id_dokumen" id="gantiId">
    <div class="field">
      <label>Berkas pindaian baru (PDF / JPG / PNG, maks 5 MB)</label>
      <input class="input" type="file" name="dokumen" accept=".pdf,.jpg,.jpeg,.png" required>
    </div>
    <div class="form-actions">
      <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
      <button type="submit" name="ganti_file" class="btn btn-primary">Simpan Berkas Baru</button>
    </div>
  </form>
</dialog>

<dialog id="modalPratinjauSiswa" class="modal" style="width:720px">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
    <h3 id="prevSiswaJudul">Pratinjau Dokumen</h3>
    <button type="button" class="icon-btn" onclick="document.getElementById('modalPratinjauSiswa').close()"><i class="bi bi-x-lg"></i></button>
  </div>
  <div id="prevSiswaBody" class="preview-frame" style="min-height:400px"></div>
</dialog>

<script>
function bukaUnggahSiswa(jenis) {
  document.getElementById('unggahJenis').value = jenis || '';
  document.getElementById('modalUnggahSiswa').showModal();
}
function bukaGantiFile(id, nama) {
  document.getElementById('gantiId').value = id;
  document.getElementById('gantiJudul').textContent = nama;
  document.getElementById('modalGantiFile').showModal();
}
function bukaPratinjauSiswa(judul, url) {
  document.getElementById('prevSiswaJudul').textContent = judul;
  var box = document.getElementById('prevSiswaBody');
  if (url.toLowerCase().endsWith('.pdf')) {
    box.innerHTML = '<iframe src="' + url + '"></iframe>';
  } else {
    box.innerHTML = '<img src="' + url + '" alt="Pratinjau">';
  }
  document.getElementById('modalPratinjauSiswa').showModal();
}
</script>
</body>
</html>
