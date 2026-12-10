<?php
session_start();

if (!isset($_SESSION['siswa'])) {
    header('Location: ../admin/login.php?role=siswa');
    exit;
}

include __DIR__ . "/../admin/koneksi.php";
function e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

$id     = (int) $_SESSION['siswa']['id'];
$pesan  = "";
$sukses = false;

if (($_GET['status'] ?? '') === 'ok') {
    $pesan  = "Profil berhasil diperbarui!";
    $sukses = true;
}

if (isset($_POST['simpan'])) {
    $nama        = trim($_POST['nama_siswa'] ?? '');
    $hp          = trim($_POST['no_hp'] ?? '');
    $email       = trim($_POST['email'] ?? '');
    $alamat      = trim($_POST['alamat'] ?? '');
    $ortu        = trim($_POST['nama_ortu'] ?? '');
    $kontak_ortu = trim($_POST['kontak_ortu'] ?? '');
    $pola_hp     = '/^[0-9+\-\s]{0,20}$/';

    if ($nama === "") {
        $pesan = "Nama lengkap wajib diisi.";
    } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pesan = "Format email tidak valid.";
    } elseif (!preg_match($pola_hp, $hp) || !preg_match($pola_hp, $kontak_ortu)) {
        $pesan = "Nomor telepon hanya boleh berisi angka (maksimal 20 karakter).";
    } else {
        $stmt = mysqli_prepare($koneksi,
            "UPDATE siswa
             SET nama_siswa = ?, no_hp = ?, email = ?, alamat = ?,
                 nama_ortu = ?, kontak_ortu = ?
             WHERE id_siswa = ?");
        mysqli_stmt_bind_param($stmt, "ssssssi",
            $nama, $hp, $email, $alamat, $ortu, $kontak_ortu, $id);

        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['siswa']['nama'] = $nama;
            $_SESSION['user']['nama'] = $nama;
            header("Location: profil.php?status=ok");
            exit;
        } else {
            $pesan = "Gagal menyimpan perubahan.";
        }
    }
}

$stmt = mysqli_prepare($koneksi,
    "SELECT s.*, k.nama_kelas
     FROM siswa s
     LEFT JOIN kelas k ON s.id_kelas = k.id_kelas
     WHERE s.id_siswa = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$s = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$s) {
    session_destroy();
    header('Location: ../admin/login.php?role=siswa');
    exit;
}

$val = function ($k) use ($s) {
    return $_POST[$k] ?? ($s[$k] ?? '');
};

$bagian = array_values(array_filter(explode(' ', trim($s['nama_siswa']))));
$inisial = '';
foreach (array_slice($bagian, 0, 2) as $kata) $inisial .= strtoupper(substr($kata, 0, 1));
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
<?php include __DIR__ . '/sidebar_siswa.php'; ?>

<main class="main">
  <div class="page-head">
    <div>
      <h1>Profil Saya</h1>
      <p>Perbarui data diri Anda. NIS, NISN, dan kelas dikunci dan hanya bisa diubah oleh Admin TU.</p>
    </div>
  </div>

  <?php if ($pesan !== ""): ?>
    <div class="<?= $sukses ? 'alert-info' : 'alert-err' ?>" style="max-width:860px"><?= e($pesan) ?></div>
  <?php endif; ?>

  <section class="card" style="max-width:860px">
    <div style="display:flex;align-items:center;gap:14px;margin-bottom:22px">
      <div class="profile-avatar" style="width:54px;height:54px;margin:0;font-size:18px"><?= e($inisial ?: 'SW') ?></div>
      <div>
        <b style="font-size:17px"><?= e($s['nama_siswa']) ?></b>
        <div class="sub">NIS <?= e($s['nis']) ?> · <?= e($s['nama_kelas'] ?? 'Belum ditentukan') ?></div>
      </div>
    </div>

    <div style="font-size:12px;font-weight:700;margin-bottom:10px;color:var(--muted)">
      <i class="bi bi-lock"></i> DATA IDENTITAS (TERKUNCI)
    </div>
    <div class="form-grid-3">
      <div class="field">
        <label>NIS</label>
        <input class="input locked" type="text" value="<?= e($s['nis']) ?>" disabled>
      </div>
      <div class="field">
        <label>NISN</label>
        <input class="input locked" type="text" value="<?= e($s['nisn'] ?? '—') ?>" disabled>
      </div>
      <div class="field">
        <label>Kelas</label>
        <input class="input locked" type="text" value="<?= e($s['nama_kelas'] ?? '—') ?>" disabled>
      </div>
    </div>

    <hr style="border:0;border-top:1px solid var(--line);margin:14px 0 18px">

    <form method="post">
      <div style="font-size:12px;font-weight:700;margin-bottom:12px;color:var(--muted)">DATA DIRI YANG BISA ANDA UBAH</div>

      <div class="field">
        <label>Nama lengkap</label>
        <input class="input" type="text" name="nama_siswa" value="<?= e($val('nama_siswa')) ?>" maxlength="100" required>
      </div>

      <div class="form-grid-2">
        <div class="field">
          <label>Nomor HP</label>
          <input class="input" type="text" name="no_hp" value="<?= e($val('no_hp')) ?>" maxlength="20">
        </div>
        <div class="field">
          <label>Email</label>
          <input class="input" type="text" name="email" value="<?= e($val('email')) ?>" maxlength="100">
        </div>
      </div>

      <div class="field">
        <label>Alamat</label>
        <input class="input" type="text" name="alamat" value="<?= e($val('alamat')) ?>" maxlength="255">
      </div>

      <div class="form-grid-2">
        <div class="field">
          <label>Nama orang tua / wali</label>
          <input class="input" type="text" name="nama_ortu" value="<?= e($val('nama_ortu')) ?>" maxlength="100">
        </div>
        <div class="field">
          <label>Kontak orang tua / wali</label>
          <input class="input" type="text" name="kontak_ortu" value="<?= e($val('kontak_ortu')) ?>" maxlength="20">
        </div>
      </div>

      <div class="form-actions">
        <a class="btn" href="profil.php">Batal</a>
        <button class="btn btn-primary" type="submit" name="simpan">Simpan Perubahan</button>
      </div>
    </form>
  </section>
</main>
</body>
</html>
