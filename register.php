<?php
require "config.php";

$err = "";
$sukses = "";
$role_form = $_GET['role'] ?? 'siswa';
if (!in_array($role_form, ['admin', 'guru', 'siswa'], true)) {
    $role_form = 'siswa';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role_form = $_POST['role'] ?? 'siswa';
    if (!in_array($role_form, ['admin', 'guru', 'siswa'], true)) {
        $role_form = 'siswa';
    }

    $nama = trim($_POST['nama'] ?? '');
    $akun = trim($_POST['username'] ?? ''); // Username untuk Admin TU/Guru, NIS untuk Siswa
    $password = $_POST['password'] ?? '';
    $konfirmasi = $_POST['password_confirm'] ?? '';

    if ($nama === '' || $akun === '') {
        $err = $role_form === 'siswa' ? "Nama lengkap dan NIS wajib diisi." : "Nama lengkap dan username wajib diisi.";
    } elseif (strlen($password) < 6) {
        $err = "Kata sandi minimal 6 karakter.";
    } elseif ($password !== $konfirmasi) {
        $err = "Konfirmasi kata sandi tidak cocok.";
    } elseif ($role_form === 'siswa' && !preg_match('/^[0-9]{3,20}$/', $akun)) {
        $err = "NIS hanya boleh berisi angka (3–20 digit).";
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);

        if ($role_form === 'siswa') {
            $ada = q("SELECT id_siswa, password_hash FROM siswa WHERE nis=? LIMIT 1", $akun)->fetch_assoc();
            if ($ada && !empty($ada['password_hash'])) {
                $err = "NIS sudah terdaftar. Silakan masuk menggunakan NIS Anda.";
            } elseif ($ada) {
                $stmt = $db->prepare("UPDATE siswa SET nama_siswa=?, password_hash=? WHERE id_siswa=?");
                $stmt->bind_param('ssi', $nama, $hash, $ada['id_siswa']);
                if ($stmt->execute()) {
                    header("Location: login.php?role=siswa&daftar=ok");
                    exit;
                }
                $err = "Gagal menyimpan pendaftaran siswa.";
            } else {
                $stmt = $db->prepare("INSERT INTO siswa (nis, nama_siswa, tahun_masuk, status_siswa, password_hash) VALUES (?, ?, ?, 'Aktif', ?)");
                $thn = date('Y');
                $stmt->bind_param('ssss', $akun, $nama, $thn, $hash);
                if ($stmt->execute()) {
                    header("Location: login.php?role=siswa&daftar=ok");
                    exit;
                }
                $err = "Gagal mendaftarkan akun siswa.";
            }
        } else {
            $ada = q("SELECT id_pengguna FROM pengguna WHERE username=? LIMIT 1", $akun)->fetch_row();
            if ($ada) {
                $err = "Username sudah dipakai, silakan pilih username lain.";
            } else {
                $role_db = $role_form === 'guru' ? 'guru' : 'petugas';
                $stmt = $db->prepare("INSERT INTO pengguna (nama_lengkap, username, password_hash, role) VALUES (?, ?, ?, ?)");
                $stmt->bind_param('ssss', $nama, $akun, $hash, $role_db);
                if ($stmt->execute()) {
                    header("Location: login.php?role=" . urlencode($role_form) . "&daftar=ok");
                    exit;
                }
                $err = "Gagal menyimpan pendaftaran pengguna.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Daftar Akun | SIARSIP</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="style.css?v=<?= @filemtime(__DIR__ . '/style.css') ?: time() ?>" rel="stylesheet">
</head>
<body class="login">
  <section class="hero">
    <h1>Arsip sekolah SMP 01 Muhammadiyah Negara Batin</h1>
    <p>Buat akun baru untuk mengakses portal Admin TU, Guru Wali Kelas, atau Siswa dalam satu sistem terpadu.</p>
  </section>

  <section class="login-panel">
    <form method="post">
      <h2>Buat akun SIARSIP</h2>
      <p class="sub">Pilih peran Anda lalu lengkapi data pendaftaran.</p>

      <div class="roles" role="radiogroup" aria-label="Pilih peran pendaftaran">
        <?php foreach ([
          'admin' => ['bi-person-badge', 'Petugas TU'],
          'guru'  => ['bi-person', 'Guru'],
          'siswa' => ['bi-mortarboard', 'Siswa']
        ] as $val => [$icon, $label]): ?>
          <label>
            <input type="radio" name="role" value="<?= $val ?>" <?= $role_form === $val ? 'checked' : '' ?> onchange="ubahPeranDaftar(this.value)">
            <span><i class="bi <?= $icon ?>"></i> <?= $label ?></span>
          </label>
        <?php endforeach; ?>
      </div>

      <label class="f" for="nama">Nama lengkap</label>
      <input id="nama" name="nama" value="<?= e($_POST['nama'] ?? '') ?>" placeholder="Masukkan nama lengkap" autocomplete="name" required>

      <label class="f" for="username" id="lblAkunDaftar"><?= $role_form === 'siswa' ? 'NIS' : 'Username' ?></label>
      <input id="username" name="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="<?= $role_form === 'siswa' ? 'Masukkan NIS (angka)' : 'Masukkan username' ?>" autocomplete="username" required>

      <label class="f" for="password">Kata sandi</label>
      <input id="password" name="password" type="password" placeholder="Minimal 6 karakter" minlength="6" autocomplete="new-password" required>

      <label class="f" for="password_confirm">Konfirmasi kata sandi</label>
      <input id="password_confirm" name="password_confirm" type="password" placeholder="Ulangi kata sandi" minlength="6" autocomplete="new-password" required>

      <button class="btn btn-primary" type="submit">Daftar Sekarang</button>
      <div class="tunggu"><?= e($err) ?></div>

      <div class="login-links">
        Sudah punya akun? <a id="linkMasuk" href="login.php?role=<?= e($role_form) ?>">Masuk di sini</a>
      </div>
    </form>
  </section>

  <script>
    function ubahPeranDaftar(role) {
      var lbl = document.getElementById('lblAkunDaftar');
      var inp = document.getElementById('username');
      var lnk = document.getElementById('linkMasuk');
      if (role === 'siswa') {
        lbl.textContent = 'NIS';
        inp.placeholder = 'Masukkan NIS (angka)';
      } else {
        lbl.textContent = 'Username';
        inp.placeholder = 'Masukkan username';
      }
      lnk.href = 'login.php?role=' + encodeURIComponent(role);
    }
  </script>
</body>
</html>
