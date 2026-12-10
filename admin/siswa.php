<?php
require "config.php";
require "layout.php";
$u = wajib_login();
if (($u['role'] ?? '') === 'siswa') { header("Location: ../siswa/dashboard.php"); exit; }
if (($u['role'] ?? '') === 'guru') { header("Location: ../guru/kelas.php"); exit; }

$pesan = "";
$pesan_tipe = "info";
if (isset($_GET['status'])) {
    if ($_GET['status'] === 'tambah') $pesan = "Data siswa baru berhasil disimpan!";
    elseif ($_GET['status'] === 'update') $pesan = "Data siswa berhasil diperbarui!";
    elseif ($_GET['status'] === 'hapus') $pesan = "Data siswa dan seluruh dokumennya berhasil dihapus!";
    elseif ($_GET['status'] === 'unggah') $pesan = "Dokumen siswa berhasil diunggah!";
    elseif ($_GET['status'] === 'impor') $pesan = "Impor data siswa selesai (" . (int) ($_GET['jml'] ?? 0) . " baris diproses).";
}

$aksi = $_GET['aksi'] ?? 'daftar';
$id_siswa = (int) ($_GET['id'] ?? 0);

foreach (['Identitas Siswa', 'Ijazah & Transkrip', 'Rapor', 'Lainnya'] as $kd) {
    if (!q("SELECT id_kategori FROM kategori_dokumen WHERE nama_kategori=? LIMIT 1", $kd)->fetch_row()) {
        q("INSERT INTO kategori_dokumen (nama_kategori) VALUES (?)", $kd);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_siswa'])) {
    $id_hapus = (int) ($_POST['id_siswa'] ?? 0);
    $docs = q("SELECT file_dokumen FROM dokumen_arsip WHERE id_siswa=?", (string) $id_hapus);
    while ($f = $docs->fetch_assoc()) {
        $file = (string) ($f['file_dokumen'] ?? '');
        if (strpos($file, 'uploads/') === 0) {
            $lok = dirname(__DIR__) . "/uploads/" . basename($file);
            if (is_file($lok)) @unlink($lok);
        }
    }
    q("DELETE FROM dokumen_arsip WHERE id_siswa=?", (string) $id_hapus);
    q("DELETE FROM siswa WHERE id_siswa=?", (string) $id_hapus);
    catat_aktivitas('DELETE', 'siswa', $id_hapus, "Menghapus data siswa ID $id_hapus");
    header("Location: siswa.php?status=hapus");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['impor_csv'])) {
    if (!isset($_FILES['file_csv']) || $_FILES['file_csv']['error'] !== 0) {
        $pesan = "Silakan pilih file CSV yang valid.";
        $pesan_tipe = "err";
    } else {
        $fh = fopen($_FILES['file_csv']['tmp_name'], 'r');
        $count = 0;
        if ($fh) {
            fgetcsv($fh, 2000, ',');
            while (($row = fgetcsv($fh, 2000, ',')) !== false) {
                if (count($row) < 2) continue;
                $nis = trim($row[0] ?? '');
                $nisn = trim($row[1] ?? '');
                $nama = trim($row[2] ?? '');
                $nama_kelas = trim($row[3] ?? '');
                $tahun_masuk = trim($row[4] ?? date('Y'));
                $status_s = trim($row[5] ?? 'Aktif');
                if ($nis === '' || $nama === '') continue;

                $id_kelas = null;
                if ($nama_kelas !== '') {
                    $k = q("SELECT id_kelas FROM kelas WHERE nama_kelas=? LIMIT 1", $nama_kelas)->fetch_assoc();
                    if ($k) {
                        $id_kelas = (int) $k['id_kelas'];
                    } else {
                        q("INSERT INTO kelas (nama_kelas, status_kelas) VALUES (?, 'Aktif')", $nama_kelas);
                        $id_kelas = (int) $db->insert_id;
                    }
                }
                $ada = q("SELECT id_siswa FROM siswa WHERE nis=? LIMIT 1", $nis)->fetch_assoc();
                if ($ada) {
                    $stmt = $db->prepare("UPDATE siswa SET nama_siswa=?, nisn=NULLIF(?,''), id_kelas=?, tahun_masuk=NULLIF(?,''), status_siswa=? WHERE id_siswa=?");
                    $stmt->bind_param('ssissi', $nama, $nisn, $id_kelas, $tahun_masuk, $status_s, $ada['id_siswa']);
                    $stmt->execute();
                } else {
                    $pass_def = password_hash($nis, PASSWORD_DEFAULT);
                    $stmt = $db->prepare("INSERT INTO siswa (nis, nisn, nama_siswa, id_kelas, tahun_masuk, status_siswa, password_hash) VALUES (?, NULLIF(?,''), ?, ?, NULLIF(?,''), ?, ?)");
                    $stmt->bind_param('sssisss', $nis, $nisn, $nama, $id_kelas, $tahun_masuk, $status_s, $pass_def);
                    $stmt->execute();
                }
                $count++;
            }
            fclose($fh);
        }
        header("Location: siswa.php?status=impor&jml=" . $count);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_siswa'])) {
    $mode_edit = (int) ($_POST['id_siswa'] ?? 0);
    $nama = trim($_POST['nama_siswa'] ?? '');
    $nik = trim($_POST['nik'] ?? '');
    $tgl_lahir = trim($_POST['tanggal_lahir'] ?? '');
    $nama_ayah = trim($_POST['nama_ayah'] ?? '');
    $nama_ibu = trim($_POST['nama_ibu'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $nis = trim($_POST['nis'] ?? '');
    $nisn = trim($_POST['nisn'] ?? '');
    $id_kelas = (int) ($_POST['id_kelas'] ?? 0);
    $tahun_masuk = trim($_POST['tahun_masuk'] ?? '');
    $tahun_lulus = trim($_POST['tahun_lulus'] ?? '');
    $status_siswa = trim($_POST['status_siswa'] ?? 'Aktif');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $email = trim($_POST['email'] ?? '');

    if ($nama === '' || $nis === '') {
        $pesan = "Nama lengkap dan NIS wajib diisi.";
        $pesan_tipe = "err";
        $aksi = $mode_edit > 0 ? 'edit' : 'tambah';
        $id_siswa = $mode_edit;
    } else {
        $cek_nis = q("SELECT id_siswa FROM siswa WHERE nis=? AND id_siswa<>? LIMIT 1", $nis, (string) $mode_edit)->fetch_row();
        if ($cek_nis) {
            $pesan = "NIS sudah digunakan oleh siswa lain.";
            $pesan_tipe = "err";
            $aksi = $mode_edit > 0 ? 'edit' : 'tambah';
            $id_siswa = $mode_edit;
        } else {
            $kelas_val = $id_kelas > 0 ? $id_kelas : null;
            if ($mode_edit > 0) {
                $stmt = $db->prepare(
                    "UPDATE siswa
                     SET nis=?, nisn=NULLIF(?,''), nama_siswa=?, nik=NULLIF(?,''), tanggal_lahir=NULLIF(?,''),
                         nama_ayah=NULLIF(?,''), nama_ibu=NULLIF(?,''), alamat=NULLIF(?,''),
                         id_kelas=?, tahun_masuk=NULLIF(?,''), tahun_lulus=NULLIF(?,''), status_siswa=?,
                         no_hp=NULLIF(?,''), email=NULLIF(?,'')
                     WHERE id_siswa=?"
                );
                $stmt->bind_param(
                    'ssssssssisssssi',
                    $nis, $nisn, $nama, $nik, $tgl_lahir,
                    $nama_ayah, $nama_ibu, $alamat,
                    $kelas_val, $tahun_masuk, $tahun_lulus, $status_siswa,
                    $no_hp, $email, $mode_edit
                );
                $stmt->execute();
                catat_aktivitas('UPDATE', 'siswa', $mode_edit, "Memperbarui data siswa $nama");
                header("Location: siswa.php?aksi=detail&id={$mode_edit}&status=update");
                exit;
            } else {
                $pass_awal = trim($_POST['password_awal'] ?? '') ?: $nis;
                $hash = password_hash($pass_awal, PASSWORD_DEFAULT);
                $stmt = $db->prepare(
                    "INSERT INTO siswa
                     (nis, nisn, nama_siswa, nik, tanggal_lahir, nama_ayah, nama_ibu, alamat,
                      id_kelas, tahun_masuk, tahun_lulus, status_siswa, no_hp, email, password_hash)
                     VALUES (?, NULLIF(?,''), ?, NULLIF(?,''), NULLIF(?,''), NULLIF(?,''), NULLIF(?,''), NULLIF(?,''),
                             ?, NULLIF(?,''), NULLIF(?,''), ?, NULLIF(?,''), NULLIF(?,''), ?)"
                );
                $stmt->bind_param(
                    'ssssssssissssss',
                    $nis, $nisn, $nama, $nik, $tgl_lahir, $nama_ayah, $nama_ibu, $alamat,
                    $kelas_val, $tahun_masuk, $tahun_lulus, $status_siswa, $no_hp, $email, $hash
                );
                $stmt->execute();
                $new_id = (int) $db->insert_id;
                catat_aktivitas('INSERT', 'siswa', $new_id, "Menambahkan siswa baru $nama ($nis)");
                header("Location: siswa.php?aksi=detail&id={$new_id}&status=tambah");
                exit;
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unggah_dokumen_siswa'])) {
    $id_s = (int) ($_POST['id_siswa'] ?? 0);
    $nama_dok = trim($_POST['nama_dokumen'] ?? '');
    $id_kat = (int) ($_POST['id_kategori'] ?? 0);
    $tgl_dok = trim($_POST['tanggal_dokumen'] ?? date('Y-m-d'));
    $status_awal = trim($_POST['status_verifikasi'] ?? 'Menunggu');
    if (!in_array($status_awal, ['Menunggu', 'Terverifikasi'], true)) $status_awal = 'Menunggu';
    $catatan = trim($_POST['catatan_admin'] ?? '');

    if ($id_s <= 0 || $nama_dok === '' || $id_kat <= 0) {
        $pesan = "Jenis dokumen dan kategori wajib diisi.";
        $pesan_tipe = "err";
        $aksi = 'unggah';
        $id_siswa = $id_s;
    } elseif (!isset($_FILES['dokumen']) || $_FILES['dokumen']['error'] !== 0) {
        $pesan = "Silakan pilih berkas pindaian (PDF, JPG, atau PNG).";
        $pesan_tipe = "err";
        $aksi = 'unggah';
        $id_siswa = $id_s;
    } else {
        $ext = strtolower(pathinfo($_FILES['dokumen']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            $pesan = "Format berkas harus PDF, JPG, atau PNG.";
            $pesan_tipe = "err";
            $aksi = 'unggah';
            $id_siswa = $id_s;
        } elseif ($_FILES['dokumen']['size'] > 10 * 1024 * 1024) {
            $pesan = "Ukuran berkas maksimal 10 MB.";
            $pesan_tipe = "err";
            $aksi = 'unggah';
            $id_siswa = $id_s;
        } else {
            $uploads_dir = dirname(__DIR__) . "/uploads";
            if (!is_dir($uploads_dir)) @mkdir($uploads_dir, 0775, true);
            $nama_file = uniqid('dok_') . '.' . $ext;
            $rel_path = 'uploads/' . $nama_file;
            if (move_uploaded_file($_FILES['dokumen']['tmp_name'], $uploads_dir . '/' . $nama_file)) {
                $size = (int) $_FILES['dokumen']['size'];
                $stmt = $db->prepare(
                    "INSERT INTO dokumen_arsip
                     (id_kategori, id_siswa, nama_dokumen, tanggal_dokumen, status_verifikasi, catatan_admin, file_dokumen, ukuran_file, tanggal_unggah)
                     VALUES (?, ?, ?, NULLIF(?,''), ?, NULLIF(?,''), ?, ?, NOW())"
                );
                $stmt->bind_param('iisssssi', $id_kat, $id_s, $nama_dok, $tgl_dok, $status_awal, $catatan, $rel_path, $size);
                $stmt->execute();
                catat_aktivitas('INSERT', 'dokumen_arsip', $db->insert_id, "Mengunggah dokumen $nama_dok untuk siswa ID $id_s");
                header("Location: siswa.php?aksi=detail&id={$id_s}&status=unggah");
                exit;
            } else {
                $pesan = "Gagal menyimpan berkas ke folder uploads.";
                $pesan_tipe = "err";
                $aksi = 'unggah';
                $id_siswa = $id_s;
            }
        }
    }
}

$daftar_kelas = q(
    "SELECT k.id_kelas, k.nama_kelas, k.tahun_ajaran, g.nama_lengkap AS wali_kelas
     FROM kelas k
     LEFT JOIN pengguna g ON g.id_pengguna=k.id_wali_kelas
     ORDER BY k.nama_kelas"
);
$kelas_arr = [];
while ($kr = $daftar_kelas->fetch_assoc()) $kelas_arr[] = $kr;

$daftar_kategori = q("SELECT id_kategori, nama_kategori FROM kategori_dokumen ORDER BY nama_kategori");
$kat_arr = [];
while ($kt = $daftar_kategori->fetch_assoc()) $kat_arr[] = $kt;

$wajib_list = siarsip_dokumen_wajib();
$jumlah_wajib = count($wajib_list);

if ($aksi === 'tambah' || ($aksi === 'edit' && $id_siswa > 0)) {
    $edit_data = null;
    if ($aksi === 'edit') {
        $edit_data = q("SELECT * FROM siswa WHERE id_siswa=? LIMIT 1", (string) $id_siswa)->fetch_assoc();
        if (!$edit_data) {
            header("Location: siswa.php");
            exit;
        }
    }
    $val = fn($key, $def = '') => $_POST[$key] ?? ($edit_data[$key] ?? $def);
    $judul_hal = $aksi === 'edit' ? 'Edit Data Siswa' : 'Tambah Siswa Baru';
    atas('siswa', $judul_hal);
?>
    <a class="back-link" href="<?= $aksi === 'edit' ? 'siswa.php?aksi=detail&id=' . $id_siswa : 'siswa.php' ?>">
      <i class="bi bi-arrow-left"></i> <?= $aksi === 'edit' ? 'Kembali ke Detail Siswa' : 'Kembali ke Data Siswa' ?>
    </a>

    <div class="page-head">
      <div>
        <h1><?= $aksi === 'edit' ? 'EDIT DATA SISWA' : 'TAMBAH SISWA BARU' ?></h1>
        <p><?= $aksi === 'edit'
          ? e(($edit_data['nama_siswa'] ?? '') . ' · NIS ' . ($edit_data['nis'] ?? ''))
          : 'Lengkapi data induk, identitas kependudukan, dan penempatan kelas siswa SMP 01 Muhammadiyah Negara Batin.' ?></p>
      </div>
      <?php if ($aksi === 'edit'): ?>
        <button type="button" class="btn btn-danger-outline" onclick="document.getElementById('modalHapusSiswa').showModal()">
          <i class="bi bi-trash"></i> Hapus Siswa
        </button>
      <?php endif; ?>
    </div>

    <?php if ($pesan !== ""): ?>
      <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>"><?= e($pesan) ?></div>
    <?php endif; ?>

    <form method="post">
      <input type="hidden" name="id_siswa" value="<?= $aksi === 'edit' ? $id_siswa : 0 ?>">

      <section class="card form-card">
        <h2>Data Pribadi</h2>
        <p class="sub">Identitas resmi siswa sesuai akta kelahiran dan kartu keluarga.</p>

        <div class="field">
          <label for="nama_siswa">Nama Lengkap Siswa</label>
          <input id="nama_siswa" class="input" name="nama_siswa" value="<?= e($val('nama_siswa')) ?>" placeholder="Masukkan nama lengkap siswa" required>
        </div>

        <div class="form-grid-2">
          <div class="field">
            <label for="nik">NIK (16 Digit)</label>
            <input id="nik" class="input" name="nik" value="<?= e($val('nik')) ?>" placeholder="Contoh: 1871021201080003" maxlength="20">
          </div>
          <div class="field">
            <label for="tanggal_lahir">Tanggal Lahir</label>
            <input id="tanggal_lahir" class="input" type="date" name="tanggal_lahir" value="<?= e($val('tanggal_lahir')) ?>">
          </div>
        </div>

        <div class="form-grid-2">
          <div class="field">
            <label for="nama_ayah">Nama Ayah Kandung</label>
            <input id="nama_ayah" class="input" name="nama_ayah" value="<?= e($val('nama_ayah')) ?>" placeholder="Masukkan nama ayah">
          </div>
          <div class="field">
            <label for="nama_ibu">Nama Ibu Kandung</label>
            <input id="nama_ibu" class="input" name="nama_ibu" value="<?= e($val('nama_ibu')) ?>" placeholder="Masukkan nama ibu">
          </div>
        </div>

        <div class="form-grid-2">
          <div class="field">
            <label for="no_hp">Nomor HP</label>
            <input id="no_hp" class="input" name="no_hp" value="<?= e($val('no_hp')) ?>" placeholder="08xxxxxxxxxx">
          </div>
          <div class="field">
            <label for="email">Email</label>
            <input id="email" class="input" type="email" name="email" value="<?= e($val('email')) ?>" placeholder="email@siswa.sch.id">
          </div>
        </div>

        <div class="field" style="margin-bottom:0">
          <label for="alamat">Alamat Lengkap</label>
          <textarea id="alamat" class="textarea" name="alamat" placeholder="Jl. Negara Batin No. 18, Way Kanan"><?= e($val('alamat')) ?></textarea>
        </div>
      </section>

      <section class="card form-card">
        <h2>Data Akademik</h2>
        <p class="sub">Nomor induk sekolah dan penempatan rombongan belajar aktif.</p>

        <div class="form-grid-3">
          <div class="field">
            <label for="nis">NIS</label>
            <input id="nis" class="input" name="nis" value="<?= e($val('nis')) ?>" placeholder="Contoh: 20260215" required>
          </div>
          <div class="field">
            <label for="nisn">NISN</label>
            <input id="nisn" class="input" name="nisn" value="<?= e($val('nisn')) ?>" placeholder="Contoh: 0081234567">
          </div>
          <div class="field">
            <label for="id_kelas">Kelas Penempatan</label>
            <select id="id_kelas" class="select" name="id_kelas">
              <option value="0">— Belum ditentukan —</option>
              <?php foreach ($kelas_arr as $k): ?>
                <option value="<?= (int) $k['id_kelas'] ?>" <?= (int) $val('id_kelas', 0) === (int) $k['id_kelas'] ? 'selected' : '' ?>>
                  <?= e($k['nama_kelas'] . ($k['tahun_ajaran'] ? ' — ' . $k['tahun_ajaran'] : '')) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="form-grid-3">
          <div class="field">
            <label for="tahun_masuk">Tahun Masuk</label>
            <input id="tahun_masuk" class="input" name="tahun_masuk" value="<?= e($val('tahun_masuk', date('Y'))) ?>" placeholder="2026">
          </div>
          <div class="field">
            <label for="tahun_lulus">Tahun Lulus (Opsional)</label>
            <input id="tahun_lulus" class="input" name="tahun_lulus" value="<?= e($val('tahun_lulus')) ?>" placeholder="—">
          </div>
          <div class="field">
            <label for="status_siswa">Status Siswa</label>
            <select id="status_siswa" class="select" name="status_siswa">
              <?php foreach (['Aktif', 'Lulus', 'Pindah'] as $st): ?>
                <option value="<?= $st ?>" <?= $val('status_siswa', 'Aktif') === $st ? 'selected' : '' ?>><?= $st ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <?php if ($aksi === 'tambah'): ?>
          <div class="field" style="max-width:340px;margin-bottom:0">
            <label for="password_awal">Kata Sandi Akun Siswa (Default: sama dengan NIS)</label>
            <input id="password_awal" class="input" type="password" name="password_awal" placeholder="Kosongkan untuk gunakan NIS">
          </div>
        <?php endif; ?>
      </section>

      <div class="form-actions">
        <a class="btn" href="<?= $aksi === 'edit' ? 'siswa.php?aksi=detail&id=' . $id_siswa : 'siswa.php' ?>">Batal</a>
        <button class="btn btn-primary" type="submit" name="simpan_siswa">
          <i class="bi bi-person-check"></i> <?= $aksi === 'edit' ? 'Simpan Perubahan' : 'Simpan Data Siswa' ?>
        </button>
      </div>
    </form>

    <?php if ($aksi === 'edit'): ?>
      <dialog id="modalHapusSiswa" class="modal">
        <h3>Hapus Data Siswa</h3>
        <p class="modal-sub">Yakin ingin menghapus data <b><?= e($edit_data['nama_siswa']) ?></b> beserta seluruh dokumen arsip miliknya? Tindakan ini tidak dapat dibatalkan.</p>
        <form method="post">
          <input type="hidden" name="id_siswa" value="<?= $id_siswa ?>">
          <div class="form-actions">
            <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
            <button type="submit" name="hapus_siswa" class="btn btn-danger">Ya, Hapus Data</button>
          </div>
        </form>
      </dialog>
    <?php endif; ?>
<?php
    bawah();
    exit;
}

if ($aksi === 'unggah' && $id_siswa > 0) {
    $s = q(
        "SELECT s.*, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id_kelas=s.id_kelas WHERE s.id_siswa=? LIMIT 1",
        (string) $id_siswa
    )->fetch_assoc();
    if (!$s) {
        header("Location: siswa.php");
        exit;
    }

    $uploaded_docs = q("SELECT nama_dokumen FROM dokumen_arsip WHERE id_siswa=?", (string) $id_siswa);
    $uploaded_names = [];
    while ($ud = $uploaded_docs->fetch_assoc()) $uploaded_names[] = strtolower($ud['nama_dokumen']);

    $belum = [];
    foreach ($wajib_list as $nama_wajib => $kat_wajib) {
        if (!in_array(strtolower($nama_wajib), $uploaded_names, true)) {
            $belum[] = $nama_wajib;
        }
    }
    $jenis_pilih = trim($_GET['jenis'] ?? ($belum[0] ?? ''));
    $bagian = array_values(array_filter(explode(' ', trim($s['nama_siswa']))));
    $init = '';
    foreach (array_slice($bagian, 0, 2) as $k) $init .= strtoupper(substr($k, 0, 1));

    atas('siswa', 'Unggah Dokumen Baru');
?>
    <a class="back-link" href="siswa.php?aksi=detail&id=<?= $id_siswa ?>">
      <i class="bi bi-arrow-left"></i> Kembali ke Detail Siswa
    </a>

    <div class="page-head">
      <div>
        <h1>UNGGAH DOKUMEN BARU</h1>
        <p>Tambahkan pindaian berkas arsip untuk melengkapi dokumen wajib siswa.</p>
      </div>
    </div>

    <?php if ($pesan !== ""): ?>
      <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>"><?= e($pesan) ?></div>
    <?php endif; ?>

    <div class="banner-card">
      <div class="banner-left">
        <div class="profile-avatar" style="width:48px;height:48px;margin:0;font-size:16px"><?= e($init ?: 'SW') ?></div>
        <div>
          <b style="font-size:16px"><?= e($s['nama_siswa']) ?></b>
          <div class="sub">NIS <?= e($s['nis']) ?> · NISN <?= e($s['nisn'] ?: '—') ?> · <?= e($s['nama_kelas'] ?: 'Belum ada kelas') ?></div>
        </div>
      </div>
      <?php if (count($belum) > 0): ?>
        <span class="badge b-warn"><?= count($belum) ?> Dokumen Wajib Belum Diunggah</span>
      <?php else: ?>
        <span class="badge b-ok">Dokumen Wajib Lengkap</span>
      <?php endif; ?>
    </div>

    <section class="card">
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="id_siswa" value="<?= $id_siswa ?>">
        <div class="form-grid-2">
          <div class="field">
            <label for="nama_dokumen">Jenis Dokumen</label>
            <input id="nama_dokumen" class="input" name="nama_dokumen" list="daftarJenisWajib" value="<?= e($_POST['nama_dokumen'] ?? $jenis_pilih) ?>" placeholder="Contoh: Rapor Kelas XI" required>
            <datalist id="daftarJenisWajib">
              <?php foreach (array_keys($wajib_list) as $jw): ?>
                <option value="<?= e($jw) ?>">
              <?php endforeach; ?>
            </datalist>
          </div>
          <div class="field">
            <label for="id_kategori">Kategori Arsip</label>
            <select id="id_kategori" class="select" name="id_kategori" required>
              <?php foreach ($kat_arr as $kat): ?>
                <option value="<?= (int) $kat['id_kategori'] ?>"><?= e($kat['nama_kategori']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="form-grid-2">
          <div class="field">
            <label for="tanggal_dokumen">Tanggal Dokumen</label>
            <input id="tanggal_dokumen" class="input" type="date" name="tanggal_dokumen" value="<?= e($_POST['tanggal_dokumen'] ?? date('Y-m-d')) ?>">
          </div>
          <div class="field">
            <label for="status_verifikasi">Status Awal</label>
            <select id="status_verifikasi" class="select" name="status_verifikasi">
              <option value="Menunggu">Menunggu Verifikasi</option>
              <option value="Terverifikasi">Terverifikasi</option>
            </select>
          </div>
        </div>

        <div class="field">
          <label>Berkas Pindaian (PDF / JPG / PNG)</label>
          <label class="dropzone" for="fileDokumen">
            <div class="dropzone-icon"><i class="bi bi-cloud-arrow-up"></i></div>
            <p id="dropLabel">Seret berkas ke sini atau klik untuk memilih dari komputer</p>
            <small>Maksimal ukuran berkas 10 MB · Format PDF, JPG, atau PNG</small>
            <span class="btn btn-sm">Pilih Berkas</span>
            <input id="fileDokumen" type="file" name="dokumen" accept=".pdf,.jpg,.jpeg,.png" style="display:none" required onchange="document.getElementById('dropLabel').textContent = this.files[0] ? 'Terpilih: ' + this.files[0].name : 'Seret berkas ke sini atau klik untuk memilih dari komputer'">
          </label>
        </div>

        <div class="field">
          <label for="catatan_admin">Catatan Admin (Opsional)</label>
          <input id="catatan_admin" class="input" name="catatan_admin" value="<?= e($_POST['catatan_admin'] ?? '') ?>" placeholder="Contoh: Rapor semester ganjil &amp; genap sudah dilegalisir">
        </div>

        <div class="form-actions">
          <a class="btn" href="siswa.php?aksi=detail&id=<?= $id_siswa ?>">Batal</a>
          <button class="btn btn-primary" type="submit" name="unggah_dokumen_siswa">
            <i class="bi bi-upload"></i> Unggah Dokumen
          </button>
        </div>
      </form>
    </section>
<?php
    bawah();
    exit;
}

if ($aksi === 'detail' && $id_siswa > 0) {
    $s = q(
        "SELECT s.*, k.nama_kelas, g.nama_lengkap AS wali_kelas
         FROM siswa s
         LEFT JOIN kelas k ON k.id_kelas=s.id_kelas
         LEFT JOIN pengguna g ON g.id_pengguna=k.id_wali_kelas
         WHERE s.id_siswa=? LIMIT 1",
        (string) $id_siswa
    )->fetch_assoc();
    if (!$s) {
        header("Location: siswa.php");
        exit;
    }

    $docs_res = q(
        "SELECT d.*, c.nama_kategori
         FROM dokumen_arsip d
         LEFT JOIN kategori_dokumen c ON c.id_kategori=d.id_kategori
         WHERE d.id_siswa=?
         ORDER BY d.id_dokumen DESC",
        (string) $id_siswa
    );
    $docs = [];
    $uploaded_names = [];
    while ($dr = $docs_res->fetch_assoc()) {
        $docs[] = $dr;
        $uploaded_names[] = strtolower($dr['nama_dokumen'] ?? '');
    }

    $belum = [];
    foreach ($wajib_list as $nw => $kw) {
        if (!in_array(strtolower($nw), $uploaded_names, true)) {
            $belum[] = $nw;
        }
    }
    $terunggah_wajib = $jumlah_wajib - count($belum);
    $persen_lengkap = $jumlah_wajib > 0 ? (int) round($terunggah_wajib / $jumlah_wajib * 100) : 0;

    $bagian = array_values(array_filter(explode(' ', trim($s['nama_siswa']))));
    $init = '';
    foreach (array_slice($bagian, 0, 2) as $k) $init .= strtoupper(substr($k, 0, 1));
    $st_siswa = $s['status_siswa'] ?: 'Aktif';
    $st_badge = $st_siswa === 'Aktif' ? 'b-ok' : ($st_siswa === 'Lulus' ? 'b-info' : 'b-muted');

    atas('siswa', 'Detail Siswa');
?>
    <a class="back-link" href="siswa.php"><i class="bi bi-arrow-left"></i> Kembali ke Data Siswa</a>

    <div class="page-head">
      <div>
        <h1>DETAIL SISWA</h1>
        <p>Informasi lengkap dan arsip dokumen siswa</p>
      </div>
      <div class="head-actions">
        <a class="btn" href="siswa.php?aksi=edit&id=<?= $id_siswa ?>"><i class="bi bi-pencil"></i> Edit Data</a>
        <a class="btn btn-primary" href="siswa.php?aksi=unggah&id=<?= $id_siswa ?>"><i class="bi bi-plus-lg"></i> Unggah Dokumen</a>
      </div>
    </div>

    <?php if ($pesan !== ""): ?>
      <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>"><?= e($pesan) ?></div>
    <?php endif; ?>

    <div class="detail-grid">
      <div class="detail-col">
        <section class="card profile-card">
          <div class="profile-avatar"><?= e($init ?: 'SW') ?></div>
          <h2><?= e($s['nama_siswa']) ?></h2>
          <div class="meta">NIS <?= e($s['nis']) ?> · NISN <?= e($s['nisn'] ?: '—') ?></div>
          <div class="profile-badges">
            <span class="badge <?= $st_badge ?>"><?= e($st_siswa) ?></span>
            <span class="badge b-ok">Arsip <?= $persen_lengkap ?>% lengkap</span>
          </div>
        </section>

        <section class="card">
          <h3>Data Pribadi</h3>
          <div class="kv-list">
            <div class="kv-row"><span>NIK</span><b><?= e($s['nik'] ?: '—') ?></b></div>
            <div class="kv-row"><span>Tanggal Lahir</span><b><?= e($s['tanggal_lahir'] ? siarsip_tgl($s['tanggal_lahir'], true) : '—') ?></b></div>
            <div class="kv-row"><span>Alamat</span><b><?= e($s['alamat'] ?: '—') ?></b></div>
            <div class="kv-row"><span>Nama Ayah</span><b><?= e($s['nama_ayah'] ?: ($s['nama_ortu'] ?: '—')) ?></b></div>
            <div class="kv-row"><span>Nama Ibu</span><b><?= e($s['nama_ibu'] ?: '—') ?></b></div>
          </div>
        </section>

        <section class="card">
          <h3>Data Akademik</h3>
          <div class="kv-list">
            <div class="kv-row"><span>Kelas</span><b><?= e($s['nama_kelas'] ?: 'Belum dikelompokkan') ?></b></div>
            <div class="kv-row"><span>Wali Kelas</span><b><?= e($s['wali_kelas'] ?: 'Belum ditentukan') ?></b></div>
            <div class="kv-row"><span>Tahun Masuk</span><b><?= e($s['tahun_masuk'] ?: '—') ?></b></div>
            <div class="kv-row"><span>Tahun Lulus</span><b><?= e($s['tahun_lulus'] ?: '—') ?></b></div>
            <div class="kv-row"><span>Status Siswa</span><b><?= e($st_siswa) ?></b></div>
          </div>
        </section>
      </div>

      <div class="detail-col">
        <section class="card">
          <h2>Kelengkapan Dokumen</h2>
          <p class="sub"><?= $terunggah_wajib ?> dari <?= $jumlah_wajib ?> dokumen wajib telah diunggah</p>
          <div style="display:flex;align-items:center;gap:14px;margin-top:12px">
            <div class="bar-track" style="flex:1">
              <div class="bar-fill" style="width:<?= $persen_lengkap ?>%;background:#2563eb"></div>
            </div>
            <b><?= $persen_lengkap ?>%</b>
          </div>

          <?php if (count($belum) > 0): ?>
            <div class="missing-chips">
              <span class="sub" style="margin:0">Belum diunggah:</span>
              <?php foreach ($belum as $bw): ?>
                <a class="missing-chip" href="siswa.php?aksi=unggah&id=<?= $id_siswa ?>&jenis=<?= urlencode($bw) ?>">
                  <?= e($bw) ?>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>

        <section class="card" style="padding:0;overflow:hidden">
          <div class="section-head" style="padding:20px 22px;margin:0">
            <div>
              <h2>Dokumen Siswa</h2>
              <p class="sub">Arsip digital milik siswa</p>
            </div>
            <div class="head-actions">
              <a class="btn btn-sm" href="siswa.php?aksi=edit&id=<?= $id_siswa ?>"><i class="bi bi-pencil"></i> Edit</a>
              <a class="btn btn-primary btn-sm" href="siswa.php?aksi=unggah&id=<?= $id_siswa ?>"><i class="bi bi-plus-lg"></i> Unggah Baru</a>
            </div>
          </div>

          <div class="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>DOKUMEN</th>
                  <th>TANGGAL</th>
                  <th>STATUS</th>
                  <th>AKSI</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($docs as $d):
                  $st_dok = $d['status_verifikasi'] ?: 'Menunggu';
                  $b_dok = $st_dok === 'Terverifikasi' ? 'b-ok' : ($st_dok === 'Ditolak' ? 'b-no' : 'b-warn');
                  $file_url = '../' . ltrim((string) ($d['file_dokumen'] ?? ''), '/');
                ?>
                  <tr>
                    <td>
                      <div class="doc-cell">
                        <span class="doc-icon"><i class="bi bi-file-earmark-text"></i></span>
                        <div>
                          <span class="name"><?= e($d['nama_dokumen']) ?></span>
                          <span class="sub"><?= e($d['nama_kategori'] ?: 'Lainnya') ?></span>
                        </div>
                      </div>
                    </td>
                    <td><?= e(siarsip_tgl($d['tanggal_unggah'] ?: $d['tanggal_dokumen'])) ?></td>
                    <td><span class="badge <?= $b_dok ?>"><?= e($st_dok) ?></span></td>
                    <td>
                      <div class="aksi-row">
                        <a class="icon-btn" href="dokumen.php?lihat=<?= (int) $d['id_dokumen'] ?>" title="Pratinjau &amp; Verifikasi">
                          <i class="bi bi-eye"></i>
                        </a>
                        <?php if (!empty($d['file_dokumen'])): ?>
                          <a class="icon-btn" href="<?= e($file_url) ?>" download title="Unduh berkas">
                            <i class="bi bi-download"></i>
                          </a>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
                <?php if (count($docs) === 0): ?>
                  <tr>
                    <td colspan="4" class="empty-state">Belum ada dokumen yang diunggah untuk siswa ini.</td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>
      </div>
    </div>
<?php
    bawah();
    exit;
}

$tab = $_GET['tab'] ?? 'semua';
if (!in_array($tab, ['semua', 'aktif', 'lulus', 'pindah'], true)) $tab = 'semua';
$cari = trim($_GET['q'] ?? '');
$filter_kelas = (int) ($_GET['kelas'] ?? 0);
$filter_masuk = trim($_GET['masuk'] ?? '');
$filter_arsip = trim($_GET['arsip'] ?? '');
$hal = max(1, (int) ($_GET['hal'] ?? 1));
$per_hal = 8;

$counts = q(
    "SELECT COUNT(*) AS semua,
            SUM(COALESCE(NULLIF(status_siswa,''),'Aktif')='Aktif') AS aktif,
            SUM(COALESCE(NULLIF(status_siswa,''),'Aktif')='Lulus') AS lulus,
            SUM(COALESCE(NULLIF(status_siswa,''),'Aktif')='Pindah') AS pindah
     FROM siswa"
)->fetch_assoc();

$tahun_masuk_list = q("SELECT DISTINCT tahun_masuk FROM siswa WHERE tahun_masuk IS NOT NULL AND tahun_masuk<>'' ORDER BY tahun_masuk DESC");

$where = [];
$params = [];
if ($tab === 'aktif') $where[] = "COALESCE(NULLIF(s.status_siswa,''),'Aktif')='Aktif'";
elseif ($tab === 'lulus') $where[] = "COALESCE(NULLIF(s.status_siswa,''),'Aktif')='Lulus'";
elseif ($tab === 'pindah') $where[] = "COALESCE(NULLIF(s.status_siswa,''),'Aktif')='Pindah'";

if ($cari !== '') {
    $where[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ? OR COALESCE(s.nisn,'') LIKE ?)";
    $params[] = "%$cari%";
    $params[] = "%$cari%";
    $params[] = "%$cari%";
}
if ($filter_kelas > 0) {
    $where[] = "s.id_kelas=?";
    $params[] = (string) $filter_kelas;
}
if ($filter_masuk !== '') {
    $where[] = "s.tahun_masuk=?";
    $params[] = $filter_masuk;
}

$having = "";
if ($filter_arsip === 'lengkap') {
    $having = "HAVING COUNT(d.id_dokumen) > 0 AND SUM(d.status_verifikasi='Terverifikasi') = COUNT(d.id_dokumen)";
} elseif ($filter_arsip === 'belum') {
    $having = "HAVING COUNT(d.id_dokumen) = 0 OR SUM(d.status_verifikasi='Terverifikasi') < COUNT(d.id_dokumen)";
}

$where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";

$all_matching = q(
    "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.tahun_masuk,
            COALESCE(NULLIF(s.status_siswa,''),'Aktif') AS status_siswa,
            k.nama_kelas,
            COUNT(d.id_dokumen) AS jml_dok,
            COALESCE(SUM(d.status_verifikasi='Terverifikasi'), 0) AS jml_ok
     FROM siswa s
     LEFT JOIN kelas k ON k.id_kelas=s.id_kelas
     LEFT JOIN dokumen_arsip d ON d.id_siswa=s.id_siswa
     $where_sql
     GROUP BY s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.tahun_masuk, s.status_siswa, k.nama_kelas
     $having
     ORDER BY s.nama_siswa ASC",
    ...$params
);

$rows_all = [];
while ($r = $all_matching->fetch_assoc()) $rows_all[] = $r;
$total_data = count($rows_all);
$total_hal = max(1, (int) ceil($total_data / $per_hal));
$hal = min($hal, $total_hal);
$offset = ($hal - 1) * $per_hal;
$rows_page = array_slice($rows_all, $offset, $per_hal);

$base_get = $_GET;
unset($base_get['hal'], $base_get['status'], $base_get['jml']);

atas('siswa', 'Data Siswa');
?>
<div class="page-head">
  <div>
    <h1>Data Siswa</h1>
    <p>Kelola data induk siswa dan pantau kelengkapan arsip masing-masing siswa</p>
  </div>
  <div class="head-actions">
    <button type="button" class="btn" onclick="document.getElementById('modalImpor').showModal()">
      <i class="bi bi-upload"></i> Impor Data
    </button>
    <a class="btn btn-primary" href="siswa.php?aksi=tambah">
      <i class="bi bi-plus-lg"></i> Tambah Siswa
    </a>
  </div>
</div>

<?php if ($pesan !== ""): ?>
  <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>">
    <span><?= e($pesan) ?></span>
  </div>
<?php endif; ?>

<nav class="tabs-pills">
  <?php foreach (['semua' => 'Semua', 'aktif' => 'Aktif', 'lulus' => 'Lulus', 'pindah' => 'Pindah'] as $k => $lbl):
    $url = http_build_query(array_merge($base_get, ['tab' => $k, 'hal' => 1]));
  ?>
    <a class="tab-pill <?= $tab === $k ? 'active' : '' ?>" href="?<?= e($url) ?>">
      <span><?= $lbl ?></span>
      <b><?= number_format((int) ($counts[$k] ?? 0), 0, ',', '.') ?></b>
    </a>
  <?php endforeach; ?>
</nav>

<form class="filters" method="get">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <div class="search-box">
    <i class="bi bi-search"></i>
    <input type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari nama, NIS, atau NISN...">
  </div>
  <div class="filter-select">
    <span>Kelas:</span>
    <select name="kelas" onchange="this.form.submit()">
      <option value="0">Semua</option>
      <?php foreach ($kelas_arr as $k): ?>
        <option value="<?= (int) $k['id_kelas'] ?>" <?= $filter_kelas === (int) $k['id_kelas'] ? 'selected' : '' ?>>
          <?= e($k['nama_kelas']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="filter-select">
    <span>Tahun Masuk:</span>
    <select name="masuk" onchange="this.form.submit()">
      <option value="">Semua</option>
      <?php foreach ($tahun_masuk_list as $tm): ?>
        <option value="<?= e($tm['tahun_masuk']) ?>" <?= $filter_masuk === $tm['tahun_masuk'] ? 'selected' : '' ?>>
          <?= e($tm['tahun_masuk']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="filter-select">
    <span>Status Arsip:</span>
    <select name="arsip" onchange="this.form.submit()">
      <option value="">Semua</option>
      <option value="lengkap" <?= $filter_arsip === 'lengkap' ? 'selected' : '' ?>>Lengkap</option>
      <option value="belum" <?= $filter_arsip === 'belum' ? 'selected' : '' ?>>Belum Lengkap</option>
    </select>
  </div>
</form>

<div class="table-wrap">
  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>SISWA</th>
          <th>NISN</th>
          <th>KELAS</th>
          <th>MASUK</th>
          <th>STATUS SISWA</th>
          <th>STATUS ARSIP</th>
          <th>AKSI</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows_page as $s):
          $lengkap = (int) $s['jml_dok'] > 0 && (int) $s['jml_ok'] === (int) $s['jml_dok'];
          $st = $s['status_siswa'] ?: 'Aktif';
          $st_cls = $st === 'Aktif' ? 'b-ok' : ($st === 'Lulus' ? 'b-info' : 'b-muted');
        ?>
          <tr>
            <td>
              <span class="name"><?= e($s['nama_siswa']) ?></span>
              <span class="sub">NIS <?= e($s['nis']) ?></span>
            </td>
            <td><?= e($s['nisn'] ?: '—') ?></td>
            <td><?= e($s['nama_kelas'] ?: 'Belum ditentukan') ?></td>
            <td><?= e($s['tahun_masuk'] ?: '—') ?></td>
            <td><span class="badge <?= $st_cls ?>"><?= e($st) ?></span></td>
            <td><span class="badge <?= $lengkap ? 'b-ok' : 'b-warn' ?>"><?= $lengkap ? 'Lengkap' : 'Belum Lengkap' ?></span></td>
            <td>
              <div class="aksi-row">
                <a class="icon-btn" href="siswa.php?aksi=detail&id=<?= (int) $s['id_siswa'] ?>" title="Lihat Detail Siswa">
                  <i class="bi bi-eye"></i>
                </a>
                <div class="dropdown">
                  <button type="button" class="icon-btn" title="Menu Lainnya" onclick="this.parentElement.classList.toggle('open')">
                    <i class="bi bi-three-dots"></i>
                  </button>
                  <div class="dropdown-menu">
                    <a class="dropdown-item" href="siswa.php?aksi=detail&id=<?= (int) $s['id_siswa'] ?>"><i class="bi bi-person-vcard"></i> Detail Siswa</a>
                    <a class="dropdown-item" href="siswa.php?aksi=edit&id=<?= (int) $s['id_siswa'] ?>"><i class="bi bi-pencil"></i> Edit Data</a>
                    <a class="dropdown-item" href="siswa.php?aksi=unggah&id=<?= (int) $s['id_siswa'] ?>"><i class="bi bi-upload"></i> Unggah Dokumen</a>
                    <form method="post" onsubmit="return confirm('Yakin hapus siswa <?= e($s['nama_siswa']) ?> beserta semua dokumennya?');">
                      <input type="hidden" name="id_siswa" value="<?= (int) $s['id_siswa'] ?>">
                      <button type="submit" name="hapus_siswa" class="dropdown-item danger"><i class="bi bi-trash"></i> Hapus Siswa</button>
                    </form>
                  </div>
                </div>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (count($rows_page) === 0): ?>
          <tr><td colspan="7" class="empty-state">Tidak ada data siswa yang cocok dengan filter.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="pagination">
    <span>Menampilkan <?= $total_data ? ($offset + 1) : 0 ?>–<?= min($offset + $per_hal, $total_data) ?> dari <?= $total_data ?> siswa</span>
    <div class="pages">
      <a class="<?= $hal <= 1 ? 'off' : '' ?>" href="?<?= e(http_build_query(array_merge($base_get, ['hal' => max(1, $hal - 1)]))) ?>"><i class="bi bi-chevron-left"></i></a>
      <?php for ($p = 1; $p <= $total_hal; $p++): ?>
        <a class="<?= $p === $hal ? 'active' : '' ?>" href="?<?= e(http_build_query(array_merge($base_get, ['hal' => $p]))) ?>"><?= $p ?></a>
      <?php endfor; ?>
      <a class="<?= $hal >= $total_hal ? 'off' : '' ?>" href="?<?= e(http_build_query(array_merge($base_get, ['hal' => min($total_hal, $hal + 1)]))) ?>"><i class="bi bi-chevron-right"></i></a>
    </div>
  </div>
</div>

<dialog id="modalImpor" class="modal">
  <h3>Impor Data Siswa (CSV)</h3>
  <p class="modal-sub">Unggah berkas CSV dengan urutan kolom: <code>nis, nisn, nama_siswa, kelas, tahun_masuk, status_siswa</code></p>
  <form method="post" enctype="multipart/form-data">
    <div class="field">
      <label for="fileCsv">Pilih File CSV</label>
      <input id="fileCsv" class="input" type="file" name="file_csv" accept=".csv" required>
    </div>
    <div class="form-actions">
      <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
      <button type="submit" name="impor_csv" class="btn btn-primary">Impor Sekarang</button>
    </div>
  </form>
</dialog>

<?php bawah(); ?>
