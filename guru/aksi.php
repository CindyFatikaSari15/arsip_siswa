<?php
session_start();
if (!isset($_SESSION['guru'])) {
    header('Location: ../admin/login.php?role=guru');
    exit;
}
include __DIR__ . "/../admin/koneksi.php";
function e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

function jalankan($sql, $tipe, ...$p) {
    global $koneksi;
    $st = mysqli_prepare($koneksi, $sql);
    mysqli_stmt_bind_param($st, $tipe, ...$p);
    mysqli_stmt_execute($st);
    return mysqli_stmt_get_result($st);
}

$kelas = mysqli_fetch_assoc(jalankan(
    "SELECT id_kelas, nama_kelas FROM kelas WHERE id_wali_kelas=? LIMIT 1", 'i', (int) $_SESSION['guru']['id']));
if (!$kelas) {
    header('Location: kelas.php');
    exit;
}
$id_kelas = (int) $kelas['id_kelas'];
$token = $_SESSION['token'] ??= bin2hex(random_bytes(16));

// Siswa yang mau dihapus harus berasal dari kelas guru ini
$hapus = null;
$id_hapus = (int) ($_GET['hapus'] ?? 0);
if ($id_hapus > 0) {
    $hapus = mysqli_fetch_assoc(jalankan(
        "SELECT id_siswa, nis, nama_siswa FROM siswa WHERE id_siswa=? AND id_kelas=?", 'ii', $id_hapus, $id_kelas));
    if (!$hapus) {
        header('Location: kelas.php?h=kelas');
        exit;
    }
}

$err = "";
$nama = trim($_POST['nama_siswa'] ?? '');
$nis  = trim($_POST['nis'] ?? '');
$nisn = trim($_POST['nisn'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($token, $_POST['token'] ?? '')) exit('Sesi tidak valid');

    if ($hapus) {
        // DELETE
        $files = [];
        $res = jalankan("SELECT file_dokumen FROM dokumen_arsip WHERE id_siswa=?", 'i', $id_hapus);
        while ($f = mysqli_fetch_assoc($res)) $files[] = (string) $f['file_dokumen'];

        mysqli_begin_transaction($koneksi);
        jalankan("DELETE FROM dokumen_arsip WHERE id_siswa=?", 'i', $id_hapus);
        jalankan("DELETE FROM siswa WHERE id_siswa=? AND id_kelas=?", 'ii', $id_hapus, $id_kelas);
        mysqli_commit($koneksi);

        foreach ($files as $file) {
            $lok = dirname(__DIR__) . '/uploads/' . basename($file);
            if ($file !== '' && is_file($lok)) unlink($lok);
        }
        header('Location: kelas.php?h=kelas&status=hapus');
        exit;
    }

    // INSERT
    if ($nama === '' || $nis === '') {
        $err = "Nama dan NIS wajib diisi.";
    } elseif (mysqli_fetch_assoc(jalankan("SELECT id_siswa FROM siswa WHERE nis=?", 's', $nis))) {
        $err = "NIS sudah terdaftar. Minta Admin TU memasukkan siswa itu ke kelas Anda.";
    } else {
        $hash = password_hash($nis, PASSWORD_DEFAULT);
        jalankan(
            "INSERT INTO siswa (nis, nisn, nama_siswa, id_kelas, status_siswa, password_hash)
             VALUES (?, NULLIF(?,''), ?, ?, 'Aktif', ?)",
            'sssis', $nis, $nisn, $nama, $id_kelas, $hash);
        header('Location: kelas.php?h=kelas&status=tambah');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Kelola Siswa | SIARSIP</title>
  <link rel="stylesheet" href="../admin/style.css">
  <style>
    body.register-page { min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px; box-sizing:border-box; }
    .register-form { width:100%; max-width:460px; background:#fff; border:1px solid #e2e8e4; border-radius:16px; padding:28px; box-shadow:0 8px 30px rgba(15,23,42,.08); box-sizing:border-box; }
    .register-form h1 { font-size:22px; margin:0 0 18px; }
    .register-form p { margin:0 0 20px; line-height:1.5; }
    .register-form label { display:block; font-size:13px; font-weight:600; margin:14px 0 6px; }
    .register-form .input { width:100%; box-sizing:border-box; padding:10px 14px; }
    .register-form .alert-err { margin-bottom:6px; }
    .register-actions { display:flex; align-items:center; justify-content:flex-end; gap:16px; margin-top:24px; }
    .register-actions a { color:#475569; text-decoration:none; font-weight:500; }
    .register-actions a:hover { text-decoration:underline; }
  </style>
</head>
<body class="register-page">
  <form method="post" class="register-form">
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <?php if ($hapus): ?>
      <h1>Hapus Siswa</h1>
      <p>Yakin hapus <b><?= e($hapus['nama_siswa']) ?></b> (NIS <?= e($hapus['nis']) ?>) beserta semua dokumennya? Tidak bisa dibatalkan.</p>
      <div class="register-actions">
        <a href="kelas.php?h=kelas">Batal</a>
        <button class="btn btn-danger" type="submit">Ya, Hapus</button>
      </div>
    <?php else: ?>
      <h1>Tambah Siswa <?= e($kelas['nama_kelas']) ?></h1>
      <?php if ($err !== ""): ?><div class="alert-err"><?= e($err) ?></div><?php endif; ?>
      <label>Nama lengkap</label>
      <input class="input" name="nama_siswa" value="<?= e($nama) ?>" required>
      <label>NIS</label>
      <input class="input" name="nis" value="<?= e($nis) ?>" required>
      <label>NISN (opsional)</label>
      <input class="input" name="nisn" value="<?= e($nisn) ?>">
      <div class="register-actions">
        <a href="kelas.php?h=kelas">Batal</a>
        <button class="btn btn-primary" type="submit">Simpan</button>
      </div>
    <?php endif; ?>
  </form>
</body>
</html>