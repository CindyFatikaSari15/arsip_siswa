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
$h    = $_GET['h'] ?? 'beranda';
$ta   = date('n') >= 7 ? date('Y') . '/' . (date('Y') + 1) : (date('Y') - 1) . '/' . date('Y');

$bagian = array_values(array_filter(explode(' ', trim($nama))));
$init = '';
foreach (array_slice($bagian, 0, 2) as $kata) $init .= strtoupper(substr($kata, 0, 1));
if ($init === '') $init = 'GR';

$stmt = mysqli_prepare($koneksi, "SELECT id_kelas, nama_kelas, tahun_ajaran FROM kelas WHERE id_wali_kelas = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $idg);
mysqli_stmt_execute($stmt);
$kelas = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if ($kelas && !empty($kelas['tahun_ajaran'])) {
    $ta = $kelas['tahun_ajaran'];
}

// Unduh: daftar kelas (CSV) atau semua dokumen satu siswa (ZIP)
if ($kelas && isset($_GET['unduh'])) {
    $jenis = $_GET['unduh'];
    if ($jenis === 'csv') {
        $st = mysqli_prepare($koneksi, "SELECT nis, nisn, nama_siswa, COALESCE(NULLIF(status_siswa,''),'Aktif') AS status_siswa, no_hp, kontak_ortu, alamat FROM siswa WHERE id_kelas=? ORDER BY nama_siswa");
        mysqli_stmt_bind_param($st, 'i', $kelas['id_kelas']);
        mysqli_stmt_execute($st);
        $rs = mysqli_stmt_get_result($st);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="siswa-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $kelas['nama_kelas']) . '.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, ['NIS', 'NISN', 'Nama', 'Status', 'No HP', 'Kontak Ortu', 'Alamat']);
        while ($row = mysqli_fetch_row($rs)) {
            // cegah CSV injection
            $row = array_map(fn($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v, $row);
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }
    if ($jenis === 'siswa') {
        $id_u = (int) ($_GET['id'] ?? 0);
        $st = mysqli_prepare($koneksi, "SELECT d.nama_dokumen, d.file_dokumen, s.nama_siswa FROM dokumen_arsip d INNER JOIN siswa s ON s.id_siswa=d.id_siswa WHERE s.id_siswa=? AND s.id_kelas=?");
        mysqli_stmt_bind_param($st, 'ii', $id_u, $kelas['id_kelas']);
        mysqli_stmt_execute($st);
        $rs = mysqli_stmt_get_result($st);
        $berkas = [];
        $nm = 'siswa';
        while ($row = mysqli_fetch_assoc($rs)) {
            $nm = $row['nama_siswa'];
            $lok = dirname(__DIR__) . '/uploads/' . basename((string) $row['file_dokumen']);
            if ($row['file_dokumen'] !== '' && is_file($lok)) $berkas[] = [$row['nama_dokumen'], $lok];
        }
        if (!$berkas || !class_exists('ZipArchive')) {
            header("Location: kelas.php?h=kelas&status=tidak_ada_berkas");
            exit;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        foreach ($berkas as $i => [$judul, $lok]) {
            $ext = pathinfo($lok, PATHINFO_EXTENSION);
            $zip->addFile($lok, ($i + 1) . '-' . preg_replace('/[^A-Za-z0-9_ -]+/', '', $judul) . '.' . $ext);
        }
        $zip->close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="dokumen-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $nm) . '.zip"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        unlink($tmp);
        exit;
    }
}

$pesan = "";
$pesan_tipe = "info";
if (($_GET['status'] ?? '') === 'tambah') $pesan = "Siswa baru berhasil ditambahkan. Password awal sama dengan NIS.";
elseif (($_GET['status'] ?? '') === 'hapus') $pesan = "Siswa beserta dokumennya berhasil dihapus.";
elseif (($_GET['status'] ?? '') === 'tidak_ada_berkas') { $pesan = "Siswa ini belum memiliki berkas untuk diunduh."; $pesan_tipe = "err"; }
elseif (($_GET['status'] ?? '') === 'update') $pesan = "Data siswa berhasil diperbarui.";
elseif (($_GET['status'] ?? '') === 'dok_upload') $pesan = "Dokumen siswa berhasil diunggah dan menunggu verifikasi Admin TU.";
elseif (($_GET['status'] ?? '') === 'dok_edit') $pesan = "Data dokumen siswa berhasil diperbarui.";

// Pastikan kategori default tersedia
$cekKat = mysqli_query($koneksi, "SELECT COUNT(*) FROM kategori_dokumen");
if ($cekKat && (int) mysqli_fetch_row($cekKat)[0] === 0) {
    foreach (['Identitas Siswa', 'Ijazah & Transkrip', 'Rapor', 'Lainnya'] as $kd) {
        mysqli_query($koneksi, "INSERT INTO kategori_dokumen (nama_kategori) VALUES ('" . mysqli_real_escape_string($koneksi, $kd) . "')");
    }
}
$kat_res = mysqli_query($koneksi, "SELECT id_kategori, nama_kategori FROM kategori_dokumen ORDER BY nama_kategori");
$kat_arr = [];
while ($kr = mysqli_fetch_assoc($kat_res)) $kat_arr[] = $kr;

// Simpan perubahan biodata siswa oleh wali kelas
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_siswa_guru']) && $kelas) {
    $id_s = (int) ($_POST['id_siswa'] ?? 0);
    $nama_s = trim($_POST['nama_siswa'] ?? '');
    $nis_s = trim($_POST['nis'] ?? '');
    $nisn_s = trim($_POST['nisn'] ?? '');
    $status_s = trim($_POST['status_siswa'] ?? 'Aktif');
    if (!in_array($status_s, ['Aktif', 'Lulus', 'Pindah'], true)) $status_s = 'Aktif';
    $no_hp = trim($_POST['no_hp'] ?? '');
    $kontak_ortu = trim($_POST['kontak_ortu'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');

    if ($nama_s === '' || $nis_s === '') {
        $pesan = "Nama lengkap dan NIS wajib diisi.";
        $pesan_tipe = "err";
    } else {
        $stmtU = mysqli_prepare(
            $koneksi,
            "UPDATE siswa
             SET nama_siswa=?, nis=?, nisn=NULLIF(?,''), status_siswa=?, no_hp=NULLIF(?,''), kontak_ortu=NULLIF(?,''), alamat=NULLIF(?,'')
             WHERE id_siswa=? AND id_kelas=?"
        );
        mysqli_stmt_bind_param($stmtU, 'sssssssii', $nama_s, $nis_s, $nisn_s, $status_s, $no_hp, $kontak_ortu, $alamat, $id_s, $kelas['id_kelas']);
        if (mysqli_stmt_execute($stmtU)) {
            header("Location: kelas.php?h=siswa&id={$id_s}&status=update");
            exit;
        }
        $pesan = "Gagal memperbarui data siswa.";
        $pesan_tipe = "err";
    }
}

// Unggah dokumen siswa oleh wali kelas (Figma 2:2950)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unggah_dok_guru']) && $kelas) {
    $id_s = (int) ($_POST['id_siswa'] ?? 0);
    $nama_dok = trim($_POST['nama_dokumen'] ?? '');
    $id_kat = (int) ($_POST['id_kategori'] ?? 0);

    $cekMilik = mysqli_prepare($koneksi, "SELECT id_siswa FROM siswa WHERE id_siswa=? AND id_kelas=? LIMIT 1");
    mysqli_stmt_bind_param($cekMilik, 'ii', $id_s, $kelas['id_kelas']);
    mysqli_stmt_execute($cekMilik);
    $validSiswa = mysqli_fetch_assoc(mysqli_stmt_get_result($cekMilik));

    if (!$validSiswa || $nama_dok === '' || $id_kat <= 0) {
        $pesan = "Siswa, nama dokumen, dan kategori wajib diisi.";
        $pesan_tipe = "err";
    } elseif (!isset($_FILES['dokumen']) || $_FILES['dokumen']['error'] !== 0) {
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
            $nama_file = uniqid('gr_') . '.' . $ext;
            $rel_path = 'uploads/' . $nama_file;
            if (move_uploaded_file($_FILES['dokumen']['tmp_name'], $uploads_dir . '/' . $nama_file)) {
                $size = (int) $_FILES['dokumen']['size'];
                $stmtD = mysqli_prepare($koneksi,
                    "INSERT INTO dokumen_arsip (id_kategori, id_siswa, id_pengunggah, nama_dokumen, tanggal_dokumen, status_verifikasi, file_dokumen, ukuran_file, tanggal_unggah)
                     VALUES (?, ?, ?, ?, CURDATE(), 'Menunggu', ?, ?, NOW())");
                mysqli_stmt_bind_param($stmtD, 'iiissi', $id_kat, $id_s, $idg, $nama_dok, $rel_path, $size);
                mysqli_stmt_execute($stmtD);
                header("Location: kelas.php?h=siswa&id={$id_s}&status=dok_upload");
                exit;
            } else {
                $pesan = "Gagal menyimpan berkas.";
                $pesan_tipe = "err";
            }
        }
    }
}

// Edit metadata dokumen siswa oleh wali kelas (Figma 2:4415)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_dok_guru']) && $kelas) {
    $id_s = (int) ($_POST['id_siswa'] ?? 0);
    $id_dok = (int) ($_POST['id_dokumen'] ?? 0);
    $nama_dok = trim($_POST['nama_dokumen'] ?? '');
    $id_kat = (int) ($_POST['id_kategori'] ?? 0);

    if ($id_s > 0 && $id_dok > 0 && $nama_dok !== '' && $id_kat > 0) {
        $stmtC = mysqli_prepare($koneksi,
            "SELECT d.id_dokumen, d.file_dokumen, d.ukuran_file
             FROM dokumen_arsip d
             INNER JOIN siswa s ON s.id_siswa=d.id_siswa
             WHERE d.id_dokumen=? AND d.id_siswa=? AND s.id_kelas=? LIMIT 1");
        mysqli_stmt_bind_param($stmtC, 'iii', $id_dok, $id_s, $kelas['id_kelas']);
        mysqli_stmt_execute($stmtC);
        $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtC));
        if ($lama) {
            $file_baru = $lama['file_dokumen'];
            $size_baru = (int) ($lama['ukuran_file'] ?? 0);
            $ganti = false;
            if (isset($_FILES['dokumen']) && $_FILES['dokumen']['error'] === 0) {
                $ext = strtolower(pathinfo($_FILES['dokumen']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true) && $_FILES['dokumen']['size'] <= 5 * 1024 * 1024) {
                    $uploads_dir = dirname(__DIR__) . "/uploads";
                    if (!is_dir($uploads_dir)) @mkdir($uploads_dir, 0775, true);
                    $nama_file = uniqid('gr_') . '.' . $ext;
                    if (move_uploaded_file($_FILES['dokumen']['tmp_name'], $uploads_dir . '/' . $nama_file)) {
                        $file_baru = 'uploads/' . $nama_file;
                        $size_baru = (int) $_FILES['dokumen']['size'];
                        $ganti = true;
                    }
                }
            }
            if ($ganti) {
                $stmtE = mysqli_prepare($koneksi,
                    "UPDATE dokumen_arsip SET id_kategori=?, nama_dokumen=?, file_dokumen=?, ukuran_file=?, status_verifikasi='Menunggu', catatan_admin=NULL, tanggal_unggah=NOW() WHERE id_dokumen=?");
                mysqli_stmt_bind_param($stmtE, 'issii', $id_kat, $nama_dok, $file_baru, $size_baru, $id_dok);
            } else {
                $stmtE = mysqli_prepare($koneksi,
                    "UPDATE dokumen_arsip SET id_kategori=?, nama_dokumen=? WHERE id_dokumen=?");
                mysqli_stmt_bind_param($stmtE, 'isi', $id_kat, $nama_dok, $id_dok);
            }
            mysqli_stmt_execute($stmtE);
            if ($ganti && strpos((string) ($lama['file_dokumen'] ?? ''), 'uploads/') === 0) {
                $lok_lama = dirname(__DIR__) . "/uploads/" . basename($lama['file_dokumen']);
                if (is_file($lok_lama)) @unlink($lok_lama);
            }
            header("Location: kelas.php?h=siswa&id={$id_s}&status=dok_edit");
            exit;
        }
    }
}

$siswa = [];
if ($kelas) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.tahun_masuk, s.no_hp, s.kontak_ortu, s.alamat,
                COALESCE(NULLIF(s.status_siswa,''),'Aktif') AS status_siswa,
                COUNT(d.id_dokumen) AS jml,
                COALESCE(SUM(d.status_verifikasi = 'Terverifikasi'), 0) AS ok,
                COALESCE(SUM(d.status_verifikasi = 'Ditolak'), 0) AS ditolak
         FROM siswa s
         LEFT JOIN dokumen_arsip d ON d.id_siswa = s.id_siswa
         WHERE s.id_kelas = ?
         GROUP BY s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.tahun_masuk, s.no_hp, s.kontak_ortu, s.alamat, s.status_siswa
         ORDER BY s.nama_siswa");
    mysqli_stmt_bind_param($stmt, 'i', $kelas['id_kelas']);
    mysqli_stmt_execute($stmt);
    $hasil = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($hasil)) {
        $r['menunggu'] = $r['jml'] - $r['ok'] - $r['ditolak'];
        $r['lengkap']  = $r['jml'] > 0 && $r['ok'] == $r['jml'];
        $siswa[] = $r;
    }
}

function lencana($r) {
    if ($r['lengkap']) return '<span class="badge b-ok">Lengkap</span>';
    $o = '';
    if ($r['jml'] == 0)     $o .= '<span class="badge b-warn">Belum ada dokumen</span> ';
    if ($r['ditolak'] > 0)  $o .= '<span class="badge b-no">' . $r['ditolak'] . ' ditolak</span> ';
    if ($r['menunggu'] > 0) $o .= '<span class="badge b-warn">' . $r['menunggu'] . ' menunggu</span>';
    return $o;
}

$s = null;
$docs = null;
if ($h === 'siswa') {
    foreach ($siswa as $r) {
        if ($r['id_siswa'] == (int) ($_GET['id'] ?? 0)) $s = $r;
    }
    if (!$s) {
        header('Location: kelas.php?h=kelas');
        exit;
    }
    $stmt = mysqli_prepare($koneksi,
        "SELECT d.id_dokumen, d.id_kategori, d.nama_dokumen, d.file_dokumen, d.ukuran_file, d.status_verifikasi, d.catatan_admin,
                COALESCE(d.tanggal_unggah, d.tanggal_dokumen) AS tanggal, c.nama_kategori
         FROM dokumen_arsip d
         LEFT JOIN kategori_dokumen c ON d.id_kategori = c.id_kategori
         WHERE d.id_siswa = ? ORDER BY d.id_dokumen DESC");
    mysqli_stmt_bind_param($stmt, 'i', $s['id_siswa']);
    mysqli_stmt_execute($stmt);
    $docs = mysqli_stmt_get_result($stmt);
}

$q = trim($_GET['q'] ?? '');
$f = $_GET['f'] ?? 'semua';
$tampil = array_values(array_filter($siswa, function ($r) use ($q, $f) {
    if ($q !== '' && stripos($r['nama_siswa'], $q) === false && stripos((string) $r['nis'], $q) === false) return false;
    if ($f === 'lengkap') return $r['lengkap'];
    if ($f === 'belum')   return !$r['lengkap'];
    if ($f === 'ditolak') return $r['ditolak'] > 0;
    return true;
}));

$total   = count($siswa);
$lengkap = count(array_filter($siswa, fn($r) => $r['lengkap']));
$wajib_list = siarsip_dokumen_wajib();
$css_ver = @filemtime(dirname(__DIR__) . '/admin/style.css') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Portal Guru | SIARSIP</title>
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
      <a href="kelas.php" class="<?= $h === 'beranda' ? 'active' : '' ?>"><i class="bi bi-grid"></i> Beranda</a>
      <a href="kelas.php?h=kelas" class="<?= $h !== 'beranda' ? 'active' : '' ?>"><i class="bi bi-people"></i> Kelas Saya</a>
      <a href="profil.php"><i class="bi bi-person-circle"></i> Profil Saya</a>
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
  <?php if (!$kelas): ?>
    <div class="page-head">
      <div>
        <h1>Selamat datang, <?= e($nama) ?></h1>
        <p>Portal Wali Kelas SIARSIP</p>
      </div>
    </div>
    <div class="alert-warn">
      <span><i class="bi bi-info-circle"></i> Anda belum ditetapkan sebagai wali kelas. Hubungi Admin TU untuk mengatur kelas Anda.</span>
    </div>

  <?php elseif ($h === 'kelas'): ?>
    <div class="page-head">
      <div>
        <h1>KELAS <?= e(strtoupper($kelas['nama_kelas'])) ?></h1>
        <p>Tahun Ajaran <?= e($ta) ?> · Wali Kelas: <?= e($nama) ?> · <?= $total ?> siswa</p>
      </div>
      <div class="aksi-row">
        <a class="btn" href="kelas.php?unduh=csv"><i class="bi bi-download"></i> Unduh Daftar</a>
        <a class="btn btn-primary" href="aksi.php"><i class="bi bi-person-plus"></i> Tambah Siswa</a>
      </div>
    </div>

    <?php if ($pesan !== ""): ?>
      <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>"><?= e($pesan) ?></div>
    <?php endif; ?>

    <form method="get" class="filters" style="align-items:center">
      <input type="hidden" name="h" value="kelas">
      <input type="hidden" name="f" value="<?= e($f) ?>">
      <div class="search-box" style="max-width:360px">
        <i class="bi bi-search"></i>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama atau NIS siswa...">
      </div>
      <div class="chips">
        <?php foreach (['semua' => 'Semua', 'lengkap' => 'Lengkap', 'belum' => 'Belum lengkap', 'ditolak' => 'Ditolak'] as $k => $v): ?>
          <a class="chip <?= $f === $k ? 'active' : '' ?>" href="kelas.php?h=kelas&f=<?= $k ?>&q=<?= urlencode($q) ?>"><?= $v ?></a>
        <?php endforeach; ?>
      </div>
    </form>

    <div class="table-wrap">
      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>SISWA</th>
              <th>DOKUMEN</th>
              <th>AKSI</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($tampil as $r): ?>
              <tr>
                <td>
                  <span class="name"><?= e($r['nama_siswa']) ?></span>
                  <span class="sub">NIS <?= e($r['nis']) ?></span>
                </td>
                <td><?= lencana($r) ?></td>
                <td>
                  <div class="aksi-row">
                    <a class="btn btn-sm" href="kelas.php?h=siswa&id=<?= (int) $r['id_siswa'] ?>" title="Lihat detail">
                      <i class="bi bi-eye"></i> Lihat
                    </a>
                    <a class="btn btn-sm" href="kelas.php?h=siswa&id=<?= (int) $r['id_siswa'] ?>#form-siswa" title="Edit data siswa">
                      <i class="bi bi-pencil"></i> Edit
                    </a>
                    <?php if ($r['jml'] > 0): ?>
                      <a class="btn btn-sm" href="kelas.php?unduh=siswa&id=<?= (int) $r['id_siswa'] ?>" title="Unduh semua dokumen (ZIP)">
                        <i class="bi bi-download"></i> Unduh
                      </a>
                    <?php endif; ?>
                    <a class="btn btn-sm btn-danger" href="aksi.php?hapus=<?= (int) $r['id_siswa'] ?>" title="Hapus siswa">
                      <i class="bi bi-trash"></i> Hapus
                    </a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$tampil): ?>
              <tr><td colspan="3" class="empty-state">Tidak ada siswa yang sesuai filter.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <div class="pagination">
        <span>Menampilkan <?= count($tampil) ?> dari <?= $total ?> siswa</span>
      </div>
    </div>

  <?php elseif ($h === 'siswa'): ?>
    <a class="back-link" href="kelas.php?h=kelas"><i class="bi bi-arrow-left"></i> Kembali ke Kelas Saya</a>

    <div class="page-head">
      <div>
        <h1><?= e($s['nama_siswa']) ?></h1>
        <p>NIS <?= e($s['nis']) ?> · Kelas <?= e($kelas['nama_kelas']) ?><?= $s['tahun_masuk'] ? ' · Angkatan ' . e($s['tahun_masuk']) : '' ?></p>
      </div>
      <button type="button" class="btn btn-primary" onclick="document.getElementById('modalUnggahGuru').showModal()">
        <i class="bi bi-upload"></i> Unggah Dokumen
      </button>
    </div>

    <?php if ($pesan !== ""): ?>
      <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>"><?= e($pesan) ?></div>
    <?php endif; ?>

    <section class="card form-card" id="form-siswa">
      <form method="post">
        <input type="hidden" name="id_siswa" value="<?= (int) $s['id_siswa'] ?>">
        <div class="section-head" style="margin-bottom:12px">
          <div>
            <h2>Data siswa</h2>
            <p class="sub">Informasi dasar dan status akademik siswa di kelas Anda</p>
          </div>
          <a class="btn btn-sm btn-danger" href="aksi.php?hapus=<?= (int) $s['id_siswa'] ?>"><i class="bi bi-trash"></i> Hapus siswa</a>
        </div>

        <div class="form-grid-3">
          <div class="field">
            <label>Nama lengkap</label>
            <input class="input" name="nama_siswa" value="<?= e($s['nama_siswa']) ?>" required>
          </div>
          <div class="field">
            <label>NIS</label>
            <input class="input" name="nis" value="<?= e($s['nis']) ?>" required>
          </div>
          <div class="field">
            <label>NISN</label>
            <input class="input" name="nisn" value="<?= e($s['nisn'] ?? '') ?>">
          </div>
        </div>

        <div class="form-grid-2">
          <div class="field">
            <label>Kelas (hanya Admin TU)</label>
            <input class="input locked" value="<?= e($kelas['nama_kelas']) ?>" disabled>
          </div>
          <div class="field">
            <label>Status siswa</label>
            <select class="select" name="status_siswa">
              <?php foreach (['Aktif', 'Lulus', 'Pindah'] as $st): ?>
                <option value="<?= $st ?>" <?= ($s['status_siswa'] ?: 'Aktif') === $st ? 'selected' : '' ?>><?= $st ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <hr style="border:0;border-top:1px solid var(--line);margin:14px 0 18px">
        <h2 style="margin-bottom:12px">Kontak dan alamat</h2>

        <div class="form-grid-2">
          <div class="field">
            <label>Nomor HP siswa</label>
            <input class="input" name="no_hp" value="<?= e($s['no_hp'] ?? '') ?>">
          </div>
          <div class="field">
            <label>Kontak orang tua / wali</label>
            <input class="input" name="kontak_ortu" value="<?= e($s['kontak_ortu'] ?? '') ?>">
          </div>
        </div>

        <div class="field">
          <label>Alamat</label>
          <input class="input" name="alamat" value="<?= e($s['alamat'] ?? '') ?>">
        </div>

        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
          <small class="sub" style="margin:0">Anda hanya bisa mengubah data siswa di kelas Anda. Pemindahan kelas dilakukan oleh Admin TU.</small>
          <button type="submit" name="simpan_siswa_guru" class="btn btn-primary">Simpan Perubahan</button>
        </div>
      </form>
    </section>

    <section class="card">
      <div class="section-head" style="margin-bottom:12px">
        <div>
          <h2>Dokumen siswa</h2>
          <p class="sub">Persetujuan dan penolakan dokumen dilakukan oleh Admin TU.</p>
        </div>
        <div><?= lencana($s) ?></div>
      </div>

      <?php while ($d = mysqli_fetch_assoc($docs)):
        $st_d = $d['status_verifikasi'] ?: 'Menunggu';
        $b_d = $st_d === 'Terverifikasi' ? 'b-ok' : ($st_d === 'Ditolak' ? 'b-no' : 'b-warn');
        $file_rel = (string) ($d['file_dokumen'] ?? '');
        $file_url = '../' . ltrim($file_rel, '/');
        $ukuran = (int) ($d['ukuran_file'] ?? 0);
        if ($ukuran === 0 && $file_rel !== '' && is_file(dirname(__DIR__) . '/' . $file_rel)) {
            $ukuran = (int) filesize(dirname(__DIR__) . '/' . $file_rel);
        }
      ?>
        <div class="list-row">
          <div>
            <span class="name"><?= e($d['nama_dokumen']) ?></span>
            <span class="sub"><?= e($d['nama_kategori'] ?: 'Lainnya') ?> · <?= e(siarsip_tgl($d['tanggal'])) ?></span>
            <?php if ($st_d === 'Ditolak' && $d['catatan_admin']): ?>
              <div class="doc-note"><strong>Catatan Admin:</strong> <?= e($d['catatan_admin']) ?></div>
            <?php endif; ?>
          </div>
          <div class="aksi-row">
            <span class="badge <?= $b_d ?>"><?= e($st_d) ?></span>
            <?php if ($file_rel !== ''): ?>
              <button type="button" class="btn btn-sm"
                      onclick="bukaPratinjauGuru('<?= e($d['nama_dokumen']) ?>', '<?= e($file_url) ?>', '<?= e($d['nama_kategori'] ?: 'Lainnya') ?>', '<?= e(siarsip_format_size($ukuran)) ?>', '<?= e(siarsip_tgl($d['tanggal'])) ?>')">
                <i class="bi bi-eye"></i> Pratinjau
              </button>
            <?php endif; ?>
            <?php if ($file_rel !== ''): ?>
              <a class="btn btn-sm" href="<?= e($file_url) ?>" download><i class="bi bi-download"></i> Unduh</a>
            <?php endif; ?>
            <button type="button" class="btn btn-sm"
                    onclick="bukaEditDokGuru(<?= (int) $d['id_dokumen'] ?>, '<?= e($d['nama_dokumen']) ?>', <?= (int) $d['id_kategori'] ?>, '<?= e($st_d) ?>')">
              <i class="bi bi-pencil"></i> Edit
            </button>
          </div>
        </div>
      <?php endwhile; ?>
      <?php if (mysqli_num_rows($docs) === 0): ?>
        <p class="empty-state">Belum ada dokumen yang diunggah.</p>
      <?php endif; ?>
    </section>

    <!-- Modal Unggah Dokumen Siswa oleh Guru (Figma 2:2950) -->
    <dialog id="modalUnggahGuru" class="modal">
      <h3>Unggah Dokumen Siswa</h3>
      <p class="modal-sub">Untuk <?= e($s['nama_siswa']) ?> (NIS <?= e($s['nis']) ?>)</p>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="id_siswa" value="<?= (int) $s['id_siswa'] ?>">
        <div class="field">
          <label>Jenis / Nama dokumen</label>
          <input class="input" name="nama_dokumen" list="listWajibGuru" placeholder="Contoh: Akta Kelahiran" required>
          <datalist id="listWajibGuru">
            <?php foreach (array_keys($wajib_list) as $jw): ?>
              <option value="<?= e($jw) ?>">
            <?php endforeach; ?>
          </datalist>
        </div>
        <div class="field">
          <label>Kategori</label>
          <select class="select" name="id_kategori" required>
            <?php foreach ($kat_arr as $ka): ?>
              <option value="<?= (int) $ka['id_kategori'] ?>"><?= e($ka['nama_kategori']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Berkas pindaian (PDF / JPG / PNG, maks 5 MB)</label>
          <input class="input" type="file" name="dokumen" accept=".pdf,.jpg,.jpeg,.png" required>
        </div>
        <p class="sub" style="margin:0 0 14px">Setelah diunggah, dokumen berstatus Menunggu sampai diperiksa Admin TU.</p>
        <div class="form-actions">
          <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
          <button type="submit" name="unggah_dok_guru" class="btn btn-primary">Unggah Dokumen</button>
        </div>
      </form>
    </dialog>

    <!-- Modal Edit Dokumen Guru (Figma 2:4415) -->
    <dialog id="modalEditDokGuru" class="modal">
      <h3>Edit Dokumen</h3>
      <p class="modal-sub">Ubah nama, kategori, atau ganti berkas dokumen</p>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="id_siswa" value="<?= (int) $s['id_siswa'] ?>">
        <input type="hidden" name="id_dokumen" id="editGuruDokId">
        <div class="field">
          <label>Nama dokumen</label>
          <input class="input" name="nama_dokumen" id="editGuruDokNama" required>
        </div>
        <div class="field">
          <label>Kategori</label>
          <select class="select" name="id_kategori" id="editGuruDokKat" required>
            <?php foreach ($kat_arr as $ka): ?>
              <option value="<?= (int) $ka['id_kategori'] ?>"><?= e($ka['nama_kategori']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Status verifikasi</label>
          <div style="display:flex;align-items:center;gap:10px;padding:10px 14px;border:1px solid #cbd5e1;border-radius:10px;background:#eef2ef">
            <span id="editGuruDokStatus" class="badge b-warn">Menunggu</span>
            <small class="sub" style="margin:0">Hanya Admin TU yang dapat menyetujui/menolak</small>
          </div>
        </div>
        <div class="field">
          <label>Ganti berkas (opsional)</label>
          <input class="input" type="file" name="dokumen" accept=".pdf,.jpg,.jpeg,.png">
        </div>
        <div class="form-actions">
          <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
          <button type="submit" name="edit_dok_guru" class="btn btn-primary">Simpan Perubahan</button>
        </div>
      </form>
    </dialog>

    <!-- Modal Pratinjau Dokumen Guru (Figma 2:4334) -->
    <dialog id="modalPratinjauGuru" class="modal" style="width:760px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
        <div>
          <h3 id="prevGuruJudul">Pratinjau Dokumen</h3>
          <p class="modal-sub" id="prevGuruMeta" style="margin:2px 0 0"></p>
        </div>
        <button type="button" class="icon-btn" onclick="document.getElementById('modalPratinjauGuru').close()"><i class="bi bi-x-lg"></i></button>
      </div>
      <div id="prevGuruBody" class="preview-frame" style="min-height:380px"></div>
      <div class="form-actions" style="margin-top:14px">
        <button type="button" class="btn" onclick="document.getElementById('modalPratinjauGuru').close()">Tutup</button>
        <a id="prevGuruUnduh" class="btn btn-primary" href="#" download><i class="bi bi-download"></i> Unduh Berkas</a>
      </div>
    </dialog>

    <script>
    function bukaPratinjauGuru(judul, url, kat, ukuran, tgl) {
      document.getElementById('prevGuruJudul').textContent = judul;
      document.getElementById('prevGuruMeta').textContent = kat + ' · ' + tgl + ' · ' + ukuran;
      document.getElementById('prevGuruUnduh').href = url;
      var box = document.getElementById('prevGuruBody');
      if (url.toLowerCase().endsWith('.pdf')) {
        box.innerHTML = '<iframe src="' + url + '"></iframe>';
      } else {
        box.innerHTML = '<img src="' + url + '" alt="Pratinjau">';
      }
      document.getElementById('modalPratinjauGuru').showModal();
    }
    function bukaEditDokGuru(id, nama, idKat, status) {
      document.getElementById('editGuruDokId').value = id;
      document.getElementById('editGuruDokNama').value = nama;
      document.getElementById('editGuruDokKat').value = idKat;
      var stEl = document.getElementById('editGuruDokStatus');
      stEl.textContent = status;
      stEl.className = 'badge ' + (status === 'Terverifikasi' ? 'b-ok' : (status === 'Ditolak' ? 'b-no' : 'b-warn'));
      document.getElementById('modalEditDokGuru').showModal();
    }
    </script>

  <?php else: ?>
    <div class="page-head">
      <div>
        <h1>Selamat datang, <?= e($nama) ?></h1>
        <p>Pantau kelengkapan dokumen siswa di kelas yang Anda pegang.</p>
      </div>
    </div>

    <div class="banner-card">
      <div>
        <b style="font-size:18px">Kelas <?= e($kelas['nama_kelas']) ?></b>
        <div class="sub">Wali Kelas · Tahun Ajaran <?= e($ta) ?></div>
      </div>
      <a class="btn btn-primary" href="kelas.php?h=kelas">Lihat daftar siswa</a>
    </div>

    <div class="cards">
      <div class="stat-card">
        <div class="stat-label"><span class="stat-icon blue"><i class="bi bi-people"></i></span>Total siswa</div>
        <b><?= $total ?></b>
        <small>Siswa terdaftar di kelas Anda</small>
      </div>
      <div class="stat-card">
        <div class="stat-label"><span class="stat-icon green"><i class="bi bi-check-circle"></i></span>Dokumen lengkap</div>
        <b style="color:var(--ok)"><?= $lengkap ?></b>
        <small>Siap arsip</small>
      </div>
      <div class="stat-card">
        <div class="stat-label"><span class="stat-icon amber"><i class="bi bi-exclamation-circle"></i></span>Belum lengkap</div>
        <b style="color:var(--warn)"><?= $total - $lengkap ?></b>
        <small class="warn">Perlu ditindaklanjuti</small>
      </div>
    </div>

    <section class="card">
      <h2 style="margin-bottom:14px">Siswa yang perlu ditindaklanjuti</h2>
      <?php $n = 0; foreach ($siswa as $r): if ($r['lengkap'] || $n >= 5) continue; $n++; ?>
        <div class="list-row">
          <div>
            <span class="name"><?= e($r['nama_siswa']) ?></span>
            <span class="sub">NIS <?= e($r['nis']) ?></span>
          </div>
          <div class="aksi-row">
            <?= lencana($r) ?>
            <a class="btn btn-sm" href="kelas.php?h=siswa&id=<?= (int) $r['id_siswa'] ?>">Lihat</a>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if ($n === 0): ?>
        <p class="sub">Semua siswa di kelas Anda sudah memiliki dokumen lengkap.</p>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</main>
</body>
</html>