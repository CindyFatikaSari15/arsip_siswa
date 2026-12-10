<?php
require "config.php";

$err = "";
$info = ($_GET['daftar'] ?? '') === 'ok' ? "Pendaftaran berhasil! Silakan masuk dengan akun yang baru dibuat." : "";
$role_form = $_GET['role'] ?? 'admin';
if (!in_array($role_form, ['admin', 'guru', 'siswa'], true)) {
    $role_form = 'admin';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role_form = $_POST['role'] ?? 'admin';
    if (!in_array($role_form, ['admin', 'guru', 'siswa'], true)) {
        $role_form = 'admin';
    }
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $u = null;

    if ($role_form === 'admin') {
        $u = q(
            "SELECT id_pengguna AS id, nama_lengkap AS nama, username, password_hash AS password, role
             FROM pengguna WHERE username=? AND role IN ('admin','petugas') LIMIT 1",
            $username
        )->fetch_assoc();
    } elseif ($role_form === 'guru') {
        $u = q(
            "SELECT id_pengguna AS id, nama_lengkap AS nama, username, password_hash AS password, role
             FROM pengguna WHERE username=? AND role='guru' LIMIT 1",
            $username
        )->fetch_assoc();
    } elseif ($role_form === 'siswa') {
        $u = q(
            "SELECT id_siswa AS id, nama_siswa AS nama, nis AS username, password_hash AS password, 'siswa' AS role
             FROM siswa WHERE nis=? LIMIT 1",
            $username
        )->fetch_assoc();
    }

    if ($u && password_verify($password, $u['password'] ?? '')) {
        session_regenerate_id(true);
        unset($u['password']);
        $_SESSION['user'] = $u;

        if ($role_form === 'guru') {
            $_SESSION['guru'] = ['id' => (int) $u['id'], 'nama' => $u['nama']];
            header("Location: ../guru/kelas.php");
            exit;
        }
        if ($role_form === 'siswa') {
            $_SESSION['siswa'] = ['id' => (int) $u['id'], 'nama' => $u['nama']];
            header("Location: ../siswa/dashboard.php");
            exit;
        }
        $next = (($_POST['next'] ?? '') === 'siswa') ? 'siswa.php' : 'dashboard.php';
        header("Location: $next");
        exit;
    }
    $err = "Username/NIS, kata sandi, atau peran salah.";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Masuk | SIARSIP</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="style.css?v=<?= @filemtime(__DIR__ . '/style.css') ?: time() ?>" rel="stylesheet">
</head>
<body class="login">
  <section class="hero">
    <h1>Arsip sekolah SMP 01 Muhammadiyah Negara Batin</h1>
    <p>Kelola dokumen siswa, verifikasi berkas, dan lindungi data sekolah dalam satu sistem terpadu.</p>
  </section>

  <section class="login-panel">
    <form method="post">
      <h2>Selamat datang kembali</h2>
      <p class="sub">Masuk untuk mengelola arsip digital sekolah.</p>

      <?php if ($info !== ''): ?>
        <div class="alert-info" style="margin-bottom:4px"><?= e($info) ?></div>
      <?php endif; ?>

      <?php if (($_GET['next'] ?? '') === 'siswa'): ?>
        <input type="hidden" name="next" value="siswa">
      <?php endif; ?>

      <div class="roles" role="radiogroup" aria-label="Pilih peran pengguna">
        <?php foreach ([
          'admin' => ['bi-person-badge', 'Admin TU'],
          'guru'  => ['bi-person', 'Guru'],
          'siswa' => ['bi-mortarboard', 'Siswa']
        ] as $val => [$icon, $label]): ?>
          <label>
            <input type="radio" name="role" value="<?= $val ?>" <?= $role_form === $val ? 'checked' : '' ?> onchange="ubahLabelRole(this.value)">
            <span><i class="bi <?= $icon ?>"></i> <?= $label ?></span>
          </label>
        <?php endforeach; ?>
      </div>

      <label class="f" for="username" id="labelUsername"><?= $role_form === 'siswa' ? 'NIS' : 'Username' ?></label>
      <input id="username" name="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="<?= $role_form === 'siswa' ? 'Masukkan NIS siswa' : 'Masukkan username' ?>" autocomplete="username" required>

      <label class="f" for="password">Kata sandi</label>
      <input id="password" name="password" type="password" placeholder="••••••••••" autocomplete="current-password" required>

      <button class="btn btn-primary" type="submit">Masuk</button>
      <div class="tunggu"><?= e($err) ?></div>

      <div class="login-links">
        Belum punya akun? <a id="linkDaftar" href="register.php?role=<?= e($role_form) ?>">Daftar di sini</a>
      </div>
    </form>
  </section>

  <script>
    function ubahLabelRole(role) {
      var lbl = document.getElementById('labelUsername');
      var inp = document.getElementById('username');
      var lnk = document.getElementById('linkDaftar');
      if (role === 'siswa') {
        lbl.textContent = 'NIS';
        inp.placeholder = 'Masukkan NIS siswa';
      } else {
        lbl.textContent = 'Username';
        inp.placeholder = 'Masukkan username';
      }
      lnk.href = 'register.php?role=' + encodeURIComponent(role);
    }
  </script>
</body>
</html>
