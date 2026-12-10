<?php
require "config.php";
require "layout.php";
$u = wajib_login();
if (($u['role'] ?? '') === 'siswa') { header("Location: ../siswa/dashboard.php"); exit; }
if (($u['role'] ?? '') === 'guru') { header("Location: ../guru/kelas.php"); exit; }

$pesan = "";
$pesan_tipe = "info";
if (isset($_GET['status'])) {
    if ($_GET['status'] === 'tambah') $pesan = "Kelas baru berhasil ditambahkan.";
    elseif ($_GET['status'] === 'edit') $pesan = "Data kelas berhasil diperbarui.";
    elseif ($_GET['status'] === 'assign') $pesan = "Siswa berhasil dimasukkan ke dalam kelas.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_kelas'])) {
    $nama = trim($_POST['nama_kelas'] ?? '');
    $tingkat = trim($_POST['tingkat'] ?? '');
    $tahun = trim($_POST['tahun_ajaran'] ?? '');
    $status_k = trim($_POST['status_kelas'] ?? 'Aktif');
    if (!in_array($status_k, ['Aktif', 'Nonaktif'], true)) $status_k = 'Aktif';
    $id_wali = (int) ($_POST['id_wali_kelas'] ?? 0);

    if ($nama === '') {
        $pesan = "Nama kelas wajib diisi.";
        $pesan_tipe = "err";
    } else {
        $ada = q("SELECT id_kelas FROM kelas WHERE nama_kelas=? LIMIT 1", $nama)->fetch_row();
        if ($ada) {
            $pesan = "Nama kelas tersebut sudah terdaftar.";
            $pesan_tipe = "err";
        } else {
            q(
                "INSERT INTO kelas (nama_kelas, tingkat, tahun_ajaran, status_kelas, id_wali_kelas)
                 VALUES (?, NULLIF(?,''), NULLIF(?,''), ?, NULLIF(?, 0))",
                $nama, $tingkat, $tahun, $status_k, (string) $id_wali
            );
            catat_aktivitas('INSERT', 'kelas', $db->insert_id, "Menambahkan kelas $nama");
            header("Location: kelas.php?status=tambah");
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_kelas'])) {
    $id_k = (int) ($_POST['id_kelas'] ?? 0);
    $nama = trim($_POST['nama_kelas'] ?? '');
    $tingkat = trim($_POST['tingkat'] ?? '');
    $tahun = trim($_POST['tahun_ajaran'] ?? '');
    $status_k = trim($_POST['status_kelas'] ?? 'Aktif');
    if (!in_array($status_k, ['Aktif', 'Nonaktif'], true)) $status_k = 'Aktif';
    $id_wali = (int) ($_POST['id_wali_kelas'] ?? 0);

    if ($id_k > 0 && $nama !== '') {
        $stmt = $db->prepare(
            "UPDATE kelas
             SET nama_kelas=?, tingkat=NULLIF(?,''), tahun_ajaran=NULLIF(?,''), status_kelas=?, id_wali_kelas=NULLIF(?,0)
             WHERE id_kelas=?"
        );
        $stmt->bind_param('ssssii', $nama, $tingkat, $tahun, $status_k, $id_wali, $id_k);
        $stmt->execute();
        catat_aktivitas('UPDATE', 'kelas', $id_k, "Memperbarui kelas $nama");
        header("Location: kelas.php?lihat={$id_k}&status=edit");
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['masukkan_siswa'])) {
    $id_k = (int) ($_POST['id_kelas'] ?? 0);
    $id_s = (int) ($_POST['id_siswa'] ?? 0);
    if ($id_k > 0 && $id_s > 0) {
        $stmt = $db->prepare("UPDATE siswa SET id_kelas=? WHERE id_siswa=?");
        $stmt->bind_param('ii', $id_k, $id_s);
        $stmt->execute();
        header("Location: kelas.php?lihat={$id_k}&status=assign");
        exit;
    }
}

$guru_list = q("SELECT id_pengguna, nama_lengkap, username FROM pengguna WHERE role='guru' ORDER BY nama_lengkap");
$guru_arr = [];
while ($g = $guru_list->fetch_assoc()) $guru_arr[] = $g;

$lihat_id = (int) ($_GET['lihat'] ?? 0);

if ($lihat_id > 0) {
    $kelas_detail = q(
        "SELECT k.*, g.nama_lengkap AS wali_kelas, g.username AS wali_username
         FROM kelas k
         LEFT JOIN pengguna g ON g.id_pengguna=k.id_wali_kelas
         WHERE k.id_kelas=? LIMIT 1",
        (string) $lihat_id
    )->fetch_assoc();

    if (!$kelas_detail) {
        header("Location: kelas.php");
        exit;
    }

    $cari_siswa = trim($_GET['q_siswa'] ?? '');
    $where_s = "WHERE s.id_kelas=?";
    $params_s = [(string) $lihat_id];
    if ($cari_siswa !== '') {
        $where_s .= " AND (s.nama_siswa LIKE ? OR s.nis LIKE ? OR COALESCE(s.nisn,'') LIKE ?)";
        $params_s[] = "%$cari_siswa%";
        $params_s[] = "%$cari_siswa%";
        $params_s[] = "%$cari_siswa%";
    }

    $anggota_res = q(
        "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa,
                COALESCE(NULLIF(s.status_siswa,''),'Aktif') AS status_siswa,
                COUNT(d.id_dokumen) AS jml_dok,
                COALESCE(SUM(d.status_verifikasi='Terverifikasi'), 0) AS jml_ok
         FROM siswa s
         LEFT JOIN dokumen_arsip d ON d.id_siswa=s.id_siswa
         $where_s
         GROUP BY s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.status_siswa
         ORDER BY s.nama_siswa ASC",
        ...$params_s
    );
    $anggota = [];
    $total_dok = 0;
    $total_ok = 0;
    $siswa_lengkap = 0;
    while ($ar = $anggota_res->fetch_assoc()) {
        $anggota[] = $ar;
        $total_dok += (int) $ar['jml_dok'];
        $total_ok += (int) $ar['jml_ok'];
        if ((int) $ar['jml_dok'] > 0 && (int) $ar['jml_ok'] === (int) $ar['jml_dok']) {
            $siswa_lengkap++;
        }
    }

    $jumlah_terdaftar = (int) satu("SELECT COUNT(*) FROM siswa WHERE id_kelas=?", (string) $lihat_id);
    $persen_arsip = $total_dok > 0 ? (int) round($total_ok / $total_dok * 100) : 0;
    $kandidat_siswa = q("SELECT id_siswa, nis, nama_siswa FROM siswa WHERE id_kelas IS NULL OR id_kelas<>? ORDER BY (id_kelas IS NULL) DESC, nama_siswa ASC", (string) $lihat_id);

    atas('kelas', 'Detail Kelas ' . $kelas_detail['nama_kelas']);
?>
    <a class="back-link" href="kelas.php"><i class="bi bi-arrow-left"></i> Kembali ke Data Kelas</a>

    <div class="page-head">
      <div>
        <h1>DETAIL KELAS <?= e(strtoupper($kelas_detail['nama_kelas'])) ?></h1>
        <p>Tahun Ajaran <?= e($kelas_detail['tahun_ajaran'] ?: '—') ?> · Wali Kelas: <?= e($kelas_detail['wali_kelas'] ?: 'Belum ditentukan') ?></p>
      </div>
      <div class="head-actions">
        <button type="button" class="btn" onclick="document.getElementById('modalEditKelas').showModal()">
          <i class="bi bi-pencil"></i> Edit Kelas
        </button>
        <button type="button" class="btn btn-primary" onclick="document.getElementById('modalTambahKeKelas').showModal()">
          <i class="bi bi-person-plus"></i> Tambah Siswa ke Kelas
        </button>
      </div>
    </div>

    <?php if ($pesan !== ""): ?>
      <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>"><?= e($pesan) ?></div>
    <?php endif; ?>

    <div class="cards">
      <div class="stat-card">
        <div class="stat-label">Total Siswa Terdaftar</div>
        <b><?= $jumlah_terdaftar ?> Siswa</b>
        <small>Status Kelas: <?= e($kelas_detail['status_kelas'] ?: 'Aktif') ?></small>
      </div>
      <div class="stat-card">
        <div class="stat-label">Kelengkapan Arsip Kelas</div>
        <b><?= $persen_arsip ?>%</b>
        <small><?= $persen_arsip === 100 && $jumlah_terdaftar > 0 ? 'Seluruh dokumen terverifikasi' : "$siswa_lengkap dari $jumlah_terdaftar siswa arsip lengkap" ?></small>
      </div>
      <div class="stat-card">
        <div class="stat-label">Wali Kelas</div>
        <b style="font-size:22px"><?= e($kelas_detail['wali_kelas'] ?: 'Belum ditentukan') ?></b>
        <small class="muted"><?= $kelas_detail['wali_username'] ? 'Username: ' . e($kelas_detail['wali_username']) : 'Atur melalui tombol Edit Kelas' ?></small>
      </div>
    </div>

    <div class="filters" style="justify-content:space-between">
      <h2 style="margin:0;font-size:20px">Daftar Siswa (<?= count($anggota) ?>)</h2>
      <form method="get" class="search-box" style="max-width:520px">
        <input type="hidden" name="lihat" value="<?= $lihat_id ?>">
        <i class="bi bi-search"></i>
        <input type="search" name="q_siswa" value="<?= e($cari_siswa) ?>" placeholder="Cari siswa di kelas ini...">
      </form>
    </div>

    <div class="table-wrap">
      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>SISWA</th>
              <th>NISN</th>
              <th>STATUS SISWA</th>
              <th>STATUS ARSIP</th>
              <th>AKSI</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($anggota as $a):
              $lengkap = (int) $a['jml_dok'] > 0 && (int) $a['jml_ok'] === (int) $a['jml_dok'];
              $st = $a['status_siswa'] ?: 'Aktif';
            ?>
              <tr>
                <td>
                  <span class="name"><?= e($a['nama_siswa']) ?></span>
                  <span class="sub">NIS <?= e($a['nis']) ?></span>
                </td>
                <td><?= e($a['nisn'] ?: '—') ?></td>
                <td><span class="badge <?= $st === 'Aktif' ? 'b-ok' : 'b-info' ?>"><?= e($st) ?></span></td>
                <td><span class="badge <?= $lengkap ? 'b-ok' : 'b-warn' ?>"><?= $lengkap ? 'Lengkap' : 'Belum Lengkap' ?></span></td>
                <td>
                  <a class="icon-btn" href="siswa.php?aksi=detail&id=<?= (int) $a['id_siswa'] ?>" title="Lihat Detail Siswa">
                    <i class="bi bi-eye"></i>
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (count($anggota) === 0): ?>
              <tr><td colspan="5" class="empty-state">Belum ada siswa di kelas ini.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <dialog id="modalEditKelas" class="modal">
      <h3>Edit Data Kelas</h3>
      <p class="modal-sub">Perbarui informasi rombongan belajar dan wali kelas</p>
      <form method="post">
        <input type="hidden" name="id_kelas" value="<?= $lihat_id ?>">
        <div class="form-grid-2">
          <div class="field">
            <label>Nama Kelas</label>
            <input class="input" name="nama_kelas" value="<?= e($kelas_detail['nama_kelas']) ?>" required>
          </div>
          <div class="field">
            <label>Tingkat</label>
            <input class="input" name="tingkat" value="<?= e($kelas_detail['tingkat'] ?? '') ?>" placeholder="Contoh: VII / VIII / IX / X">
          </div>
        </div>
        <div class="field">
          <label>Wali Kelas</label>
          <select class="select" name="id_wali_kelas">
            <option value="0">— Belum ditentukan —</option>
            <?php foreach ($guru_arr as $g): ?>
              <option value="<?= (int) $g['id_pengguna'] ?>" <?= (int) ($kelas_detail['id_wali_kelas'] ?? 0) === (int) $g['id_pengguna'] ? 'selected' : '' ?>>
                <?= e($g['nama_lengkap']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-grid-2">
          <div class="field">
            <label>Tahun Ajaran</label>
            <input class="input" name="tahun_ajaran" value="<?= e($kelas_detail['tahun_ajaran'] ?: (date('Y') . '/' . (date('Y') + 1))) ?>">
          </div>
          <div class="field">
            <label>Status</label>
            <select class="select" name="status_kelas">
              <option value="Aktif" <?= ($kelas_detail['status_kelas'] ?: 'Aktif') === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
              <option value="Nonaktif" <?= ($kelas_detail['status_kelas'] ?? '') === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
          </div>
        </div>
        <div class="form-actions">
          <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
          <button type="submit" name="edit_kelas" class="btn btn-primary">Simpan Perubahan</button>
        </div>
      </form>
    </dialog>

    <dialog id="modalTambahKeKelas" class="modal">
      <h3>Tambah Siswa ke Kelas <?= e($kelas_detail['nama_kelas']) ?></h3>
      <p class="modal-sub">Pilih siswa yang sudah terdaftar untuk ditempatkan di kelas ini</p>
      <form method="post">
        <input type="hidden" name="id_kelas" value="<?= $lihat_id ?>">
        <div class="field">
          <label>Pilih Siswa</label>
          <select class="select" name="id_siswa" required>
            <option value="" disabled selected>— Pilih siswa —</option>
            <?php foreach ($kandidat_siswa as $ks): ?>
              <option value="<?= (int) $ks['id_siswa'] ?>"><?= e($ks['nama_siswa'] . ' (NIS ' . $ks['nis'] . ')') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-actions">
          <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
          <button type="submit" name="masukkan_siswa" class="btn btn-primary">Masukkan ke Kelas</button>
        </div>
      </form>
    </dialog>
<?php
    bawah();
    exit;
}

$tab = $_GET['status_kelas'] ?? 'semua';
if (!in_array($tab, ['semua', 'aktif', 'nonaktif'], true)) $tab = 'semua';
$cari = trim($_GET['q'] ?? '');
$tingkat_pilih = trim($_GET['tingkat'] ?? '');
$tahun_pilih = trim($_GET['tahun'] ?? '');
$status_pilih = trim($_GET['status_filter'] ?? '');

$conditions = [];
$params = [];
if ($tab === 'aktif' || $status_pilih === 'Aktif') $conditions[] = "COALESCE(NULLIF(k.status_kelas,''),'Aktif')='Aktif'";
if ($tab === 'nonaktif' || $status_pilih === 'Nonaktif') $conditions[] = "COALESCE(NULLIF(k.status_kelas,''),'Aktif')='Nonaktif'";
if ($cari !== '') {
    $conditions[] = "(k.nama_kelas LIKE ? OR COALESCE(g.nama_lengkap,'') LIKE ?)";
    $params[] = "%$cari%";
    $params[] = "%$cari%";
}
if ($tingkat_pilih !== '') {
    $conditions[] = "k.tingkat=?";
    $params[] = $tingkat_pilih;
}
if ($tahun_pilih !== '') {
    $conditions[] = "k.tahun_ajaran=?";
    $params[] = $tahun_pilih;
}
$where = $conditions ? "WHERE " . implode(" AND ", $conditions) : "";

$counts = q(
    "SELECT COUNT(*) AS semua,
            SUM(COALESCE(NULLIF(status_kelas,''),'Aktif')='Aktif') AS aktif,
            SUM(COALESCE(NULLIF(status_kelas,''),'Aktif')='Nonaktif') AS nonaktif
     FROM kelas"
)->fetch_assoc();

$tingkat_list = q("SELECT DISTINCT tingkat FROM kelas WHERE tingkat IS NOT NULL AND tingkat<>'' ORDER BY tingkat");
$tahun_list = q("SELECT DISTINCT tahun_ajaran FROM kelas WHERE tahun_ajaran IS NOT NULL AND tahun_ajaran<>'' ORDER BY tahun_ajaran DESC");

$kelas_list = q(
    "SELECT k.id_kelas, k.nama_kelas, k.tingkat, k.tahun_ajaran,
            COALESCE(NULLIF(k.status_kelas,''),'Aktif') AS status_kelas,
            g.nama_lengkap AS wali_kelas, COUNT(DISTINCT s.id_siswa) AS jumlah_siswa
     FROM kelas k
     LEFT JOIN pengguna g ON g.id_pengguna=k.id_wali_kelas
     LEFT JOIN siswa s ON s.id_kelas=k.id_kelas
     $where
     GROUP BY k.id_kelas, k.nama_kelas, k.tingkat, k.tahun_ajaran, k.status_kelas, g.nama_lengkap
     ORDER BY k.nama_kelas",
    ...$params
);

atas('kelas', 'Data Kelas');
?>
<div class="page-head">
  <div>
    <h1>DATA KELAS</h1>
    <p>Kelola data kelas, wali kelas, dan lihat siswa yang terdaftar di setiap kelas.</p>
  </div>
  <button type="button" class="btn btn-primary" onclick="document.getElementById('modalTambahKelas').showModal()">
    <i class="bi bi-plus-lg"></i> Tambah Kelas
  </button>
</div>

<?php if ($pesan !== ''): ?>
  <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>"><?= e($pesan) ?></div>
<?php endif; ?>

<nav class="tabs">
  <?php foreach (['semua' => 'Semua', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'] as $key => $label):
    $link = http_build_query(array_merge($_GET, ['status_kelas' => $key]));
  ?>
    <a class="tab <?= $tab === $key ? 'active' : '' ?>" href="?<?= e($link) ?>">
      <?= e($label) ?> <b><?= (int) ($counts[$key] ?? 0) ?></b>
    </a>
  <?php endforeach; ?>
</nav>

<form class="filters" method="get">
  <input type="hidden" name="status_kelas" value="<?= e($tab) ?>">
  <div class="search-box">
    <i class="bi bi-search"></i>
    <input type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari nama kelas atau wali kelas...">
  </div>
  <div class="filter-select">
    <span>Tingkat:</span>
    <select name="tingkat" onchange="this.form.submit()">
      <option value="">Semua</option>
      <?php foreach ($tingkat_list as $t): ?>
        <option value="<?= e($t['tingkat']) ?>" <?= $tingkat_pilih === $t['tingkat'] ? 'selected' : '' ?>><?= e($t['tingkat']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="filter-select">
    <span>Tahun Ajaran:</span>
    <select name="tahun" onchange="this.form.submit()">
      <option value="">Semua</option>
      <?php foreach ($tahun_list as $th): ?>
        <option value="<?= e($th['tahun_ajaran']) ?>" <?= $tahun_pilih === $th['tahun_ajaran'] ? 'selected' : '' ?>><?= e($th['tahun_ajaran']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="filter-select">
    <span>Status:</span>
    <select name="status_filter" onchange="this.form.submit()">
      <option value="">Semua</option>
      <option value="Aktif" <?= $status_pilih === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
      <option value="Nonaktif" <?= $status_pilih === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
    </select>
  </div>
</form>

<div class="table-wrap">
  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>NAMA KELAS</th>
          <th>TAHUN AJARAN</th>
          <th>WALI KELAS</th>
          <th>JUMLAH SISWA</th>
          <th>STATUS</th>
          <th>AKSI</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($kelas_list as $kelas): ?>
          <tr>
            <td><span class="name"><?= e($kelas['nama_kelas']) ?></span></td>
            <td><?= e($kelas['tahun_ajaran'] ?: '—') ?></td>
            <td><?= e($kelas['wali_kelas'] ?: 'Belum ditentukan') ?></td>
            <td><?= (int) $kelas['jumlah_siswa'] ?> Siswa</td>
            <td>
              <span class="badge <?= $kelas['status_kelas'] === 'Aktif' ? 'b-ok' : 'b-warn' ?>">
                <?= e($kelas['status_kelas']) ?>
              </span>
            </td>
            <td>
              <a class="icon-btn" href="kelas.php?lihat=<?= (int) $kelas['id_kelas'] ?>" title="Lihat detail kelas">
                <i class="bi bi-eye"></i>
              </a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if ($kelas_list->num_rows === 0): ?>
          <tr><td colspan="6" class="empty-state">Tidak ada kelas yang cocok dengan filter.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<dialog id="modalTambahKelas" class="modal">
  <h3>Tambah Kelas Baru</h3>
  <p class="modal-sub">Buat rombongan belajar tahun ajaran aktif</p>
  <form method="post">
    <div class="form-grid-2">
      <div class="field">
        <label>Nama Kelas</label>
        <input class="input" name="nama_kelas" placeholder="Contoh: Kelas IX-A" required>
      </div>
      <div class="field">
        <label>Tingkat</label>
        <select class="select" name="tingkat">
          <option value="VII">VII</option>
          <option value="VIII">VIII</option>
          <option value="IX">IX</option>
          <option value="X">X</option>
          <option value="XI">XI</option>
          <option value="XII">XII</option>
        </select>
      </div>
    </div>
    <div class="field">
      <label>Wali Kelas</label>
      <select class="select" name="id_wali_kelas">
        <option value="0">— Belum ditentukan —</option>
        <?php foreach ($guru_arr as $guru): ?>
          <option value="<?= (int) $guru['id_pengguna'] ?>"><?= e($guru['nama_lengkap']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-grid-2">
      <div class="field">
        <label>Tahun Ajaran</label>
        <input class="input" name="tahun_ajaran" value="<?= e(date('Y') . '/' . (date('Y') + 1)) ?>">
      </div>
      <div class="field">
        <label>Status</label>
        <select class="select" name="status_kelas">
          <option value="Aktif">Aktif</option>
          <option value="Nonaktif">Nonaktif</option>
        </select>
      </div>
    </div>
    <div class="form-actions">
      <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
      <button type="submit" name="tambah_kelas" class="btn btn-primary">Simpan Kelas</button>
    </div>
  </form>
</dialog>

<?php bawah(); ?>
