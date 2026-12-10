<?php
require "config.php";
require "layout.php";
$u = wajib_login();
if (($u['role'] ?? '') === 'siswa') { header("Location: ../siswa/dokumen-saya.php"); exit; }
if (($u['role'] ?? '') === 'guru') { header("Location: ../guru/kelas.php"); exit; }

$pesan = "";
$pesan_tipe = "info";
if (isset($_GET['status'])) {
    if ($_GET['status'] === 'kategori_tambah') $pesan = "Kategori dokumen baru berhasil ditambahkan.";
    elseif ($_GET['status'] === 'kategori_edit') $pesan = "Nama kategori dokumen berhasil diperbarui.";
    elseif ($_GET['status'] === 'kategori_hapus') $pesan = "Kategori dokumen berhasil dihapus.";
    elseif ($_GET['status'] === 'upload') $pesan = "Dokumen arsip berhasil diunggah.";
    elseif ($_GET['status'] === 'edit') $pesan = "Data dokumen berhasil diperbarui.";
    elseif ($_GET['status'] === 'hapus') $pesan = "Dokumen dan berkasnya berhasil dihapus.";
    elseif ($_GET['status'] === 'setujui') $pesan = "Dokumen berhasil diverifikasi (Disetujui).";
    elseif ($_GET['status'] === 'tolak') $pesan = "Dokumen ditolak beserta catatan untuk siswa.";
}

// Pastikan kategori default ada jika tabel kategori masih kosong
$jml_kat_awal = (int) satu("SELECT COUNT(*) FROM kategori_dokumen");
if ($jml_kat_awal === 0) {
    foreach (['Identitas Siswa', 'Ijazah & Transkrip', 'Rapor', 'Lainnya'] as $kd) {
        q("INSERT INTO kategori_dokumen (nama_kategori) VALUES (?)", $kd);
    }
}

$buka_kelola_modal = isset($_GET['kelola']);

// TAMBAH KATEGORI
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_kategori'])) {
    $nama_kategori = trim($_POST['nama_kategori'] ?? '');
    if ($nama_kategori === '') {
        $pesan = "Nama kategori wajib diisi.";
        $pesan_tipe = "err";
        $buka_kelola_modal = true;
    } else {
        $ada = q("SELECT id_kategori FROM kategori_dokumen WHERE nama_kategori=? LIMIT 1", $nama_kategori)->fetch_row();
        if ($ada) {
            $pesan = "Kategori tersebut sudah tersedia.";
            $pesan_tipe = "err";
            $buka_kelola_modal = true;
        } else {
            q("INSERT INTO kategori_dokumen (nama_kategori) VALUES (?)", $nama_kategori);
            catat_aktivitas('INSERT', 'kategori_dokumen', $db->insert_id, "Menambahkan kategori $nama_kategori");
            header("Location: dokumen.php?kelola=1&status=kategori_tambah");
            exit;
        }
    }
}

// EDIT KATEGORI
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_kategori'])) {
    $id_kat_edit = (int) ($_POST['id_kategori'] ?? 0);
    $nama_baru = trim($_POST['nama_kategori'] ?? '');
    if ($id_kat_edit <= 0 || $nama_baru === '') {
        $pesan = "Nama kategori tidak boleh kosong.";
        $pesan_tipe = "err";
        $buka_kelola_modal = true;
    } else {
        $duplikat = q("SELECT id_kategori FROM kategori_dokumen WHERE nama_kategori=? AND id_kategori<>? LIMIT 1", $nama_baru, (string) $id_kat_edit)->fetch_row();
        if ($duplikat) {
            $pesan = "Nama kategori '$nama_baru' sudah digunakan.";
            $pesan_tipe = "err";
            $buka_kelola_modal = true;
        } else {
            $stmt = $db->prepare("UPDATE kategori_dokumen SET nama_kategori=? WHERE id_kategori=?");
            $stmt->bind_param('si', $nama_baru, $id_kat_edit);
            $stmt->execute();
            catat_aktivitas('UPDATE', 'kategori_dokumen', $id_kat_edit, "Mengubah kategori menjadi $nama_baru");
            header("Location: dokumen.php?kelola=1&status=kategori_edit");
            exit;
        }
    }
}

// HAPUS KATEGORI
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_kategori'])) {
    $id_kat_hapus = (int) ($_POST['id_kategori'] ?? 0);
    $kat_target = q("SELECT id_kategori, nama_kategori FROM kategori_dokumen WHERE id_kategori=? LIMIT 1", (string) $id_kat_hapus)->fetch_assoc();
    $total_kat = (int) satu("SELECT COUNT(*) FROM kategori_dokumen");

    if (!$kat_target) {
        $pesan = "Kategori tidak ditemukan.";
        $pesan_tipe = "err";
        $buka_kelola_modal = true;
    } elseif ($total_kat <= 1) {
        $pesan = "Minimal harus tersisa satu kategori dokumen.";
        $pesan_tipe = "err";
        $buka_kelola_modal = true;
    } else {
        $jml_dok_kat = (int) satu("SELECT COUNT(*) FROM dokumen_arsip WHERE id_kategori=?", (string) $id_kat_hapus);
        if ($jml_dok_kat > 0) {
            // Pindahkan dokumen ke kategori pengganti (utamakan 'Lainnya', atau kategori lain yang tersedia)
            $pengganti = q("SELECT id_kategori FROM kategori_dokumen WHERE nama_kategori='Lainnya' AND id_kategori<>? LIMIT 1", (string) $id_kat_hapus)->fetch_assoc();
            if (!$pengganti) {
                $pengganti = q("SELECT id_kategori FROM kategori_dokumen WHERE id_kategori<>? ORDER BY id_kategori ASC LIMIT 1", (string) $id_kat_hapus)->fetch_assoc();
            }
            if ($pengganti) {
                $id_pengganti = (int) $pengganti['id_kategori'];
                $stmtMove = $db->prepare("UPDATE dokumen_arsip SET id_kategori=? WHERE id_kategori=?");
                $stmtMove->bind_param('ii', $id_pengganti, $id_kat_hapus);
                $stmtMove->execute();
            }
        }
        $stmtDel = $db->prepare("DELETE FROM kategori_dokumen WHERE id_kategori=?");
        $stmtDel->bind_param('i', $id_kat_hapus);
        $stmtDel->execute();
        catat_aktivitas('DELETE', 'kategori_dokumen', $id_kat_hapus, "Menghapus kategori {$kat_target['nama_kategori']}");
        header("Location: dokumen.php?kelola=1&status=kategori_hapus");
        exit;
    }
}

// UPLOAD DOKUMEN BARU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_dokumen'])) {
    $id_s = (int) ($_POST['id_siswa'] ?? 0);
    $id_k = (int) ($_POST['id_kategori'] ?? 0);
    $nama_dok = trim($_POST['nama_dokumen'] ?? '');
    $nomor_dok = trim($_POST['nomor_dokumen'] ?? '');

    if ($id_s <= 0 || $id_k <= 0 || $nama_dok === '') {
        $pesan = "Siswa, kategori, dan nama dokumen wajib diisi.";
        $pesan_tipe = "err";
    } elseif (!isset($_FILES['dokumen']) || $_FILES['dokumen']['error'] !== 0) {
        $pesan = "Silakan pilih berkas PDF atau gambar.";
        $pesan_tipe = "err";
    } else {
        $ext = strtolower(pathinfo($_FILES['dokumen']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            $pesan = "Berkas harus berformat PDF, JPG, atau PNG.";
            $pesan_tipe = "err";
        } elseif ($_FILES['dokumen']['size'] > 5 * 1024 * 1024) {
            $pesan = "Ukuran berkas maksimal 5 MB.";
            $pesan_tipe = "err";
        } else {
            $uploads_dir = dirname(__DIR__) . "/uploads";
            if (!is_dir($uploads_dir)) @mkdir($uploads_dir, 0775, true);
            $nama_file = uniqid('arsip_') . '.' . $ext;
            $rel_path = 'uploads/' . $nama_file;
            if (move_uploaded_file($_FILES['dokumen']['tmp_name'], $uploads_dir . '/' . $nama_file)) {
                $size = (int) $_FILES['dokumen']['size'];
                $stmt = $db->prepare(
                    "INSERT INTO dokumen_arsip
                     (id_kategori, id_siswa, nama_dokumen, nomor_dokumen, tanggal_dokumen, status_verifikasi, file_dokumen, ukuran_file, tanggal_unggah)
                     VALUES (?, ?, ?, NULLIF(?,''), CURDATE(), 'Menunggu', ?, ?, NOW())"
                );
                $stmt->bind_param('iisssi', $id_k, $id_s, $nama_dok, $nomor_dok, $rel_path, $size);
                $stmt->execute();
                catat_aktivitas('INSERT', 'dokumen_arsip', $db->insert_id, "Upload dokumen $nama_dok");
                header("Location: dokumen.php?status=upload");
                exit;
            } else {
                $pesan = "Gagal mengunggah berkas.";
                $pesan_tipe = "err";
            }
        }
    }
}

// VERIFIKASI (SETUJUI / TOLAK)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['keputusan_verifikasi'])) {
    $id_d = (int) ($_POST['id_dokumen'] ?? 0);
    $keputusan = $_POST['keputusan_verifikasi'];
    $catatan = trim($_POST['catatan_admin'] ?? '');
    if ($keputusan === 'Ditolak' && $catatan === '') {
        $pesan = "Catatan untuk siswa wajib diisi jika dokumen ditolak.";
        $pesan_tipe = "err";
    } elseif ($id_d > 0 && in_array($keputusan, ['Terverifikasi', 'Ditolak'], true)) {
        $stmt = $db->prepare("UPDATE dokumen_arsip SET status_verifikasi=?, catatan_admin=NULLIF(?,'') WHERE id_dokumen=?");
        $stmt->bind_param('ssi', $keputusan, $catatan, $id_d);
        $stmt->execute();
        catat_aktivitas('VERIFY', 'dokumen_arsip', $id_d, "Verifikasi dokumen ID $id_d: $keputusan");
        $st = $keputusan === 'Terverifikasi' ? 'setujui' : 'tolak';
        header("Location: dokumen.php?lihat={$id_d}&status={$st}");
        exit;
    }
}

// EDIT DOKUMEN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_dokumen'])) {
    $id_d = (int) ($_POST['id_dokumen'] ?? 0);
    $nama_dok = trim($_POST['nama_dokumen'] ?? '');
    $id_k = (int) ($_POST['id_kategori'] ?? 0);
    $nomor_dok = trim($_POST['nomor_dokumen'] ?? '');
    $status_v = trim($_POST['status_verifikasi'] ?? 'Menunggu');
    if (!in_array($status_v, ['Menunggu', 'Terverifikasi', 'Ditolak'], true)) $status_v = 'Menunggu';
    $catatan = trim($_POST['catatan_admin'] ?? '');

    if ($id_d > 0 && $nama_dok !== '' && $id_k > 0) {
        $lama = q("SELECT file_dokumen, ukuran_file FROM dokumen_arsip WHERE id_dokumen=? LIMIT 1", (string) $id_d)->fetch_assoc();
        if ($lama) {
            $file_baru = $lama['file_dokumen'];
            $size_baru = (int) ($lama['ukuran_file'] ?? 0);
            $ganti = false;
            if (isset($_FILES['dokumen']) && $_FILES['dokumen']['error'] === 0) {
                $ext = strtolower(pathinfo($_FILES['dokumen']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
                    $uploads_dir = dirname(__DIR__) . "/uploads";
                    if (!is_dir($uploads_dir)) @mkdir($uploads_dir, 0775, true);
                    $nama_file = uniqid('arsip_') . '.' . $ext;
                    if (move_uploaded_file($_FILES['dokumen']['tmp_name'], $uploads_dir . '/' . $nama_file)) {
                        $file_baru = 'uploads/' . $nama_file;
                        $size_baru = (int) $_FILES['dokumen']['size'];
                        $ganti = true;
                    }
                }
            }
            $stmt = $db->prepare(
                "UPDATE dokumen_arsip
                 SET id_kategori=?, nama_dokumen=?, nomor_dokumen=NULLIF(?,''), status_verifikasi=?, catatan_admin=NULLIF(?,''), file_dokumen=?, ukuran_file=?
                 WHERE id_dokumen=?"
            );
            $stmt->bind_param('isssssii', $id_k, $nama_dok, $nomor_dok, $status_v, $catatan, $file_baru, $size_baru, $id_d);
            $stmt->execute();
            if ($ganti && strpos((string) $lama['file_dokumen'], 'uploads/') === 0) {
                $lok_lama = dirname(__DIR__) . "/uploads/" . basename($lama['file_dokumen']);
                if (is_file($lok_lama)) @unlink($lok_lama);
            }
            catat_aktivitas('UPDATE', 'dokumen_arsip', $id_d, "Mengubah data dokumen $nama_dok");
            header("Location: dokumen.php?lihat={$id_d}&status=edit");
            exit;
        }
    }
}

// HAPUS DOKUMEN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_dokumen'])) {
    $id_d = (int) ($_POST['id_dokumen'] ?? 0);
    $lama = q("SELECT file_dokumen FROM dokumen_arsip WHERE id_dokumen=? LIMIT 1", (string) $id_d)->fetch_assoc();
    if ($lama) {
        q("DELETE FROM dokumen_arsip WHERE id_dokumen=?", (string) $id_d);
        if (strpos((string) ($lama['file_dokumen'] ?? ''), 'uploads/') === 0) {
            $lok = dirname(__DIR__) . "/uploads/" . basename($lama['file_dokumen']);
            if (is_file($lok)) @unlink($lok);
        }
        catat_aktivitas('DELETE', 'dokumen_arsip', $id_d, "Menghapus dokumen ID $id_d");
        header("Location: dokumen.php?status=hapus");
        exit;
    }
}

$kategori = q(
    "SELECT c.id_kategori, c.nama_kategori, COUNT(d.id_dokumen) AS jumlah
     FROM kategori_dokumen c
     LEFT JOIN dokumen_arsip d ON d.id_kategori=c.id_kategori
     GROUP BY c.id_kategori, c.nama_kategori
     ORDER BY c.nama_kategori"
);
$kat_arr = [];
while ($kt = $kategori->fetch_assoc()) $kat_arr[] = $kt;

$lihat_id = (int) ($_GET['lihat'] ?? 0);

if ($lihat_id > 0) {
    $dok = q(
        "SELECT d.*, s.nama_siswa, s.nis, s.nisn, k.nama_kelas, c.nama_kategori
         FROM dokumen_arsip d
         LEFT JOIN siswa s ON s.id_siswa=d.id_siswa
         LEFT JOIN kelas k ON k.id_kelas=s.id_kelas
         LEFT JOIN kategori_dokumen c ON c.id_kategori=d.id_kategori
         WHERE d.id_dokumen=? LIMIT 1",
        (string) $lihat_id
    )->fetch_assoc();

    if (!$dok) {
        header("Location: dokumen.php");
        exit;
    }

    $file_rel = (string) ($dok['file_dokumen'] ?? '');
    $file_disk = $file_rel !== '' ? dirname(__DIR__) . '/' . ltrim($file_rel, '/') : '';
    $file_url = $file_rel !== '' ? '../' . ltrim($file_rel, '/') : '';
    $ext = strtoupper(pathinfo($file_rel, PATHINFO_EXTENSION) ?: 'PDF');
    $ukuran = (int) ($dok['ukuran_file'] ?? 0);
    if ($ukuran === 0 && $file_disk !== '' && is_file($file_disk)) {
        $ukuran = (int) filesize($file_disk);
    }
    $st = $dok['status_verifikasi'] ?: 'Menunggu';
    $st_cls = $st === 'Terverifikasi' ? 'b-ok' : ($st === 'Ditolak' ? 'b-no' : 'b-warn');

    atas('dokumen', 'Pratinjau & Verifikasi Dokumen');
?>
    <a class="back-link" href="dokumen.php"><i class="bi bi-arrow-left"></i> Kembali ke Dokumen Arsip</a>

    <div class="page-head">
      <div>
        <h1>PRATINJAU &amp; VERIFIKASI DOKUMEN</h1>
        <p>Periksa kejelasan pindaian berkas sebelum menyetujui status verifikasi arsip.</p>
      </div>
      <div class="head-actions">
        <button type="button" class="btn" onclick="document.getElementById('modalEditDok').showModal()">
          <i class="bi bi-pencil"></i> Edit
        </button>
        <?php if ($file_url !== ''): ?>
          <a class="btn" href="<?= e($file_url) ?>" download>
            <i class="bi bi-download"></i> Unduh Berkas
          </a>
        <?php endif; ?>
        <button type="button" class="btn btn-danger-outline" onclick="document.getElementById('modalHapusDok').showModal()">
          <i class="bi bi-trash"></i> Hapus
        </button>
      </div>
    </div>

    <?php if ($pesan !== ''): ?>
      <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>"><?= e($pesan) ?></div>
    <?php endif; ?>

    <div class="preview-grid">
      <div class="preview-pane">
        <div class="preview-filename"><?= e($dok['nama_dokumen'] . ($dok['nama_siswa'] ? ' — ' . $dok['nama_siswa'] : '')) ?></div>
        <div class="preview-frame">
          <?php if ($file_disk !== '' && is_file($file_disk)): ?>
            <?php if ($ext === 'PDF'): ?>
              <iframe src="<?= e($file_url) ?>" title="Pratinjau Dokumen PDF"></iframe>
            <?php else: ?>
              <img src="<?= e($file_url) ?>" alt="Pratinjau <?= e($dok['nama_dokumen']) ?>">
            <?php endif; ?>
          <?php else: ?>
            <div style="text-align:center;color:var(--muted);padding:32px">
              <i class="bi bi-file-earmark-text" style="font-size:48px;color:var(--green)"></i>
              <p style="margin:12px 0 4px;font-weight:600;color:var(--ink)"><?= e($dok['nama_dokumen']) ?></p>
              <small>Berkas fisik tidak ditemukan di server (<code><?= e($file_rel ?: 'kosong') ?></code>).</small>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="detail-col">
        <section class="card">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px">
            <h3 style="margin:0">Detail Berkas</h3>
            <span class="badge <?= $st_cls ?>"><?= e($st) ?></span>
          </div>
          <div class="detail-kv">
            <div class="detail-kv-row"><span>Pemilik</span><b><?= e($dok['nama_siswa'] ?: '—') ?></b></div>
            <div class="detail-kv-row"><span>Kelas</span><b><?= e($dok['nama_kelas'] ?: '—') ?></b></div>
            <div class="detail-kv-row"><span>Kategori</span><b><?= e($dok['nama_kategori'] ?: 'Lainnya') ?></b></div>
            <div class="detail-kv-row"><span>Nomor</span><b><?= e($dok['nomor_dokumen'] ?: '—') ?></b></div>
            <div class="detail-kv-row"><span>Diunggah</span><b><?= e(siarsip_tgl($dok['tanggal_unggah'] ?: $dok['tanggal_dokumen'])) ?></b></div>
            <div class="detail-kv-row"><span>Ukuran</span><b><?= e(siarsip_format_size($ukuran) . ' · ' . $ext) ?></b></div>
          </div>
        </section>

        <section class="card">
          <h3>Keputusan verifikasi</h3>
          <form method="post" style="margin-top:14px">
            <input type="hidden" name="id_dokumen" value="<?= $lihat_id ?>">
            <div class="field">
              <label for="catatanSiswa">Catatan untuk siswa</label>
              <textarea id="catatanSiswa" class="textarea" name="catatan_admin" placeholder="Contoh: Scan kurang jelas, mohon unggah ulang."><?= e($dok['catatan_admin'] ?? '') ?></textarea>
            </div>
            <p class="sub" style="margin:0 0 16px;font-size:12px">
              Wajib diisi jika dokumen ditolak. Catatan ini terlihat oleh siswa di halaman Dokumen Saya.
            </p>
            <div style="display:flex;flex-direction:column;gap:10px">
              <button type="submit" name="keputusan_verifikasi" value="Terverifikasi" class="btn btn-primary" style="width:100%">
                <i class="bi bi-check-lg"></i> Setujui
              </button>
              <button type="submit" name="keputusan_verifikasi" value="Ditolak" class="btn btn-danger-outline" style="width:100%"
                      onclick="if(!document.getElementById('catatanSiswa').value.trim()){alert('Mohon isi catatan untuk siswa terlebih dahulu sebelum menolak dokumen.');return false;}">
                <i class="bi bi-x-lg"></i> Tolak
              </button>
            </div>
          </form>
        </section>
      </div>
    </div>

    <dialog id="modalEditDok" class="modal">
      <h3>Edit Dokumen</h3>
      <p class="modal-sub">Perbarui metadata atau ganti berkas dokumen arsip</p>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="id_dokumen" value="<?= $lihat_id ?>">
        <div class="field">
          <label>Nama Dokumen</label>
          <input class="input" name="nama_dokumen" value="<?= e($dok['nama_dokumen']) ?>" required>
        </div>
        <div class="form-grid-2">
          <div class="field">
            <label>Kategori</label>
            <select class="select" name="id_kategori" required>
              <?php foreach ($kat_arr as $kt): ?>
                <option value="<?= (int) $kt['id_kategori'] ?>" <?= (int) $dok['id_kategori'] === (int) $kt['id_kategori'] ? 'selected' : '' ?>>
                  <?= e($kt['nama_kategori']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label>Nomor Dokumen</label>
            <input class="input" name="nomor_dokumen" value="<?= e($dok['nomor_dokumen'] ?? '') ?>" placeholder="Opsional">
          </div>
        </div>
        <div class="field">
          <label>Status Verifikasi</label>
          <select class="select" name="status_verifikasi">
            <?php foreach (['Menunggu', 'Terverifikasi', 'Ditolak'] as $sv): ?>
              <option value="<?= $sv ?>" <?= $st === $sv ? 'selected' : '' ?>><?= $sv ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Catatan</label>
          <textarea class="textarea" name="catatan_admin"><?= e($dok['catatan_admin'] ?? '') ?></textarea>
        </div>
        <div class="field">
          <label>Ganti Berkas (Kosongkan jika tidak diganti)</label>
          <input class="input" type="file" name="dokumen" accept=".pdf,.jpg,.jpeg,.png">
        </div>
        <div class="form-actions">
          <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
          <button type="submit" name="edit_dokumen" class="btn btn-primary">Simpan Perubahan</button>
        </div>
      </form>
    </dialog>

    <dialog id="modalHapusDok" class="modal">
      <h3>Hapus Dokumen Arsip</h3>
      <p class="modal-sub">Apakah Anda yakin ingin menghapus dokumen <b><?= e($dok['nama_dokumen']) ?></b>? Berkas fisik yang tersimpan juga akan dihapus permanen.</p>
      <form method="post">
        <input type="hidden" name="id_dokumen" value="<?= $lihat_id ?>">
        <div class="form-actions">
          <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
          <button type="submit" name="hapus_dokumen" class="btn btn-danger">Ya, Hapus</button>
        </div>
      </form>
    </dialog>
<?php
    bawah();
    exit;
}

$kategori_pilih = (int) ($_GET['kategori'] ?? 0);
$tingkat_pilih = trim($_GET['tingkat'] ?? '');
$tahun_pilih = (int) ($_GET['tahun'] ?? 0);
$cari = trim($_GET['q'] ?? '');
$halaman = max(1, (int) ($_GET['hal'] ?? 1));
$per_halaman = 8;

$where = [];
$params = [];
if ($kategori_pilih > 0) {
    $where[] = "d.id_kategori=?";
    $params[] = (string) $kategori_pilih;
}
if ($tingkat_pilih !== '') {
    $where[] = "k.tingkat=?";
    $params[] = $tingkat_pilih;
}
if ($tahun_pilih > 0) {
    $where[] = "YEAR(COALESCE(d.tanggal_unggah,d.tanggal_dokumen))=?";
    $params[] = (string) $tahun_pilih;
}
if ($cari !== '') {
    $where[] = "(d.nama_dokumen LIKE ? OR COALESCE(d.nomor_dokumen,'') LIKE ? OR s.nama_siswa LIKE ? OR s.nis LIKE ?)";
    for ($i = 0; $i < 4; $i++) $params[] = "%$cari%";
}
$where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";

$total = (int) q(
    "SELECT COUNT(*) FROM dokumen_arsip d
     LEFT JOIN siswa s ON s.id_siswa=d.id_siswa
     LEFT JOIN kelas k ON k.id_kelas=s.id_kelas
     $where_sql",
    ...$params
)->fetch_row()[0];

$jumlah_halaman = max(1, (int) ceil($total / $per_halaman));
$halaman = min($halaman, $jumlah_halaman);
$offset = ($halaman - 1) * $per_halaman;

$dokumen = q(
    "SELECT d.id_dokumen, d.nama_dokumen, d.nomor_dokumen, d.file_dokumen,
            d.status_verifikasi, COALESCE(d.tanggal_unggah,d.tanggal_dokumen) AS tanggal,
            s.nama_siswa, s.nis, k.tingkat, c.nama_kategori
     FROM dokumen_arsip d
     LEFT JOIN siswa s ON s.id_siswa=d.id_siswa
     LEFT JOIN kelas k ON k.id_kelas=s.id_kelas
     LEFT JOIN kategori_dokumen c ON c.id_kategori=d.id_kategori
     $where_sql
     ORDER BY d.id_dokumen DESC
     LIMIT $per_halaman OFFSET $offset",
    ...$params
);

$jumlah_semua = (int) satu("SELECT COUNT(*) FROM dokumen_arsip");
$tingkat_list = q("SELECT DISTINCT tingkat FROM kelas WHERE tingkat IS NOT NULL AND tingkat<>'' ORDER BY tingkat");
$tahun_list = q(
    "SELECT DISTINCT YEAR(COALESCE(tanggal_unggah,tanggal_dokumen)) AS tahun
     FROM dokumen_arsip
     WHERE COALESCE(tanggal_unggah,tanggal_dokumen) IS NOT NULL
     ORDER BY tahun DESC"
);
$siswa_all = q("SELECT id_siswa, nis, nama_siswa FROM siswa ORDER BY nama_siswa ASC");

$filter_url = $_GET;
unset($filter_url['hal'], $filter_url['status'], $filter_url['kelola']);

atas('dokumen', 'Dokumen Arsip');
?>
<div class="page-head">
  <div>
    <h1>DOKUMEN ARSIP</h1>
    <p>Arsip digital seluruh dokumen siswa berdasarkan kategori</p>
  </div>
  <button type="button" class="btn btn-primary" onclick="document.getElementById('modalUploadDok').showModal()">
    <i class="bi bi-plus-lg"></i> Upload Dokumen
  </button>
</div>

<?php if ($pesan !== ''): ?>
  <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>"><?= e($pesan) ?></div>
<?php endif; ?>

<div class="document-layout">
  <aside class="category-panel">
    <h2>Kategori Dokumen</h2>
    <div class="category-list">
      <a class="category-link <?= $kategori_pilih === 0 ? 'active' : '' ?>" href="dokumen.php">
        <span><i class="bi bi-folder"></i> Semua Dokumen</span>
        <b><?= $jumlah_semua ?></b>
      </a>
      <?php foreach ($kat_arr as $item): ?>
        <a class="category-link <?= $kategori_pilih === (int) $item['id_kategori'] ? 'active' : '' ?>" href="dokumen.php?kategori=<?= (int) $item['id_kategori'] ?>">
          <span><i class="bi bi-folder"></i> <?= e($item['nama_kategori']) ?></span>
          <b><?= (int) $item['jumlah'] ?></b>
        </a>
      <?php endforeach; ?>
    </div>
    <div class="category-manage">
      <button type="button" class="btn btn-outline-green" onclick="document.getElementById('modalKategori').showModal()">
        Kelola Kategori
      </button>
    </div>
  </aside>

  <section class="document-results">
    <form class="filters" method="get">
      <?php if ($kategori_pilih > 0): ?><input type="hidden" name="kategori" value="<?= $kategori_pilih ?>"><?php endif; ?>
      <div class="search-box">
        <i class="bi bi-search"></i>
        <input type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari nama atau nomor dokumen...">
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
        <span>Tahun:</span>
        <select name="tahun" onchange="this.form.submit()">
          <option value="0">Semua</option>
          <?php foreach ($tahun_list as $th): ?>
            <option value="<?= (int) $th['tahun'] ?>" <?= $tahun_pilih === (int) $th['tahun'] ? 'selected' : '' ?>><?= (int) $th['tahun'] ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </form>

    <div class="table-wrap">
      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>DOKUMEN</th>
              <th>SISWA</th>
              <th>STATUS</th>
              <th>AKSI</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($dokumen as $item):
              $st = $item['status_verifikasi'] ?: 'Menunggu';
              $b_cls = $st === 'Terverifikasi' ? 'b-ok' : ($st === 'Ditolak' ? 'b-no' : 'b-warn');
            ?>
              <tr>
                <td>
                  <div class="doc-cell">
                    <span class="doc-icon"><i class="bi bi-file-earmark-text"></i></span>
                    <div>
                      <span class="name"><?= e($item['nama_dokumen'] ?: 'Dokumen') ?></span>
                      <?php if (!empty($item['nama_kategori'])): ?>
                        <span class="sub"><?= e($item['nama_kategori']) ?></span>
                      <?php endif; ?>
                    </div>
                  </div>
                </td>
                <td>
                  <span class="name"><?= e($item['nama_siswa'] ?: 'Siswa tidak tersedia') ?></span>
                  <span class="sub"><?= e(siarsip_tgl($item['tanggal'])) ?></span>
                </td>
                <td><span class="badge <?= $b_cls ?>"><?= e($st) ?></span></td>
                <td>
                  <a class="icon-btn" href="dokumen.php?lihat=<?= (int) $item['id_dokumen'] ?>" title="Pratinjau &amp; Verifikasi">
                    <i class="bi bi-eye"></i>
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if ($dokumen->num_rows === 0): ?>
              <tr><td colspan="4" class="empty-state">Tidak ada dokumen yang cocok dengan filter.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <div class="pagination">
        <span>Menampilkan <?= $total ? ($offset + 1) : 0 ?>–<?= min($offset + $per_halaman, $total) ?> dari <?= $total ?> dokumen</span>
        <div class="pages">
          <a class="<?= $halaman <= 1 ? 'off' : '' ?>" href="?<?= e(http_build_query(array_merge($filter_url, ['hal' => max(1, $halaman - 1)]))) ?>"><i class="bi bi-chevron-left"></i></a>
          <?php for ($p = 1; $p <= $jumlah_halaman; $p++): ?>
            <a class="<?= $p === $halaman ? 'active' : '' ?>" href="?<?= e(http_build_query(array_merge($filter_url, ['hal' => $p]))) ?>"><?= $p ?></a>
          <?php endfor; ?>
          <a class="<?= $halaman >= $jumlah_halaman ? 'off' : '' ?>" href="?<?= e(http_build_query(array_merge($filter_url, ['hal' => min($jumlah_halaman, $halaman + 1)]))) ?>"><i class="bi bi-chevron-right"></i></a>
        </div>
      </div>
    </div>
  </section>
</div>

<!-- Modal Upload Dokumen Arsip -->
<dialog id="modalUploadDok" class="modal">
  <h3>Upload Dokumen Arsip</h3>
  <p class="modal-sub">Tambahkan berkas digital siswa</p>
  <form method="post" enctype="multipart/form-data">
    <div class="field">
      <label>Pilih Siswa</label>
      <select class="select" name="id_siswa" required>
        <option value="" disabled selected>— Pilih siswa —</option>
        <?php foreach ($siswa_all as $sa): ?>
          <option value="<?= (int) $sa['id_siswa'] ?>"><?= e($sa['nama_siswa'] . ' (NIS ' . $sa['nis'] . ')') ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-grid-2">
      <div class="field">
        <label>Kategori Dokumen</label>
        <select class="select" name="id_kategori" required>
          <?php foreach ($kat_arr as $kt): ?>
            <option value="<?= (int) $kt['id_kategori'] ?>"><?= e($kt['nama_kategori']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Nama Dokumen</label>
        <input class="input" name="nama_dokumen" placeholder="Contoh: Ijazah SD" required>
      </div>
    </div>
    <div class="field">
      <label>Nomor Dokumen</label>
      <input class="input" name="nomor_dokumen" placeholder="Contoh: DN-02 Dd 0184921">
    </div>
    <div class="field">
      <label>Berkas Dokumen</label>
      <label class="dropzone" for="uploadFileArsip">
        <div class="dropzone-icon"><i class="bi bi-file-earmark-arrow-up"></i></div>
        <p id="uploadDropText">Unggah Berkas PDF / Gambar</p>
        <small>Maksimal 5 MB</small>
        <span class="btn btn-sm">Pilih File</span>
        <input id="uploadFileArsip" type="file" name="dokumen" accept=".pdf,.jpg,.jpeg,.png" style="display:none" required onchange="document.getElementById('uploadDropText').textContent = this.files[0] ? 'Terpilih: ' + this.files[0].name : 'Unggah Berkas PDF / Gambar'">
      </label>
    </div>
    <div class="form-actions">
      <button type="button" class="btn" onclick="this.closest('dialog').close()">Batal</button>
      <button type="submit" name="upload_dokumen" class="btn btn-primary">Simpan &amp; Unggah</button>
    </div>
  </form>
</dialog>

<!-- Modal Kelola Kategori Dokumen (Tambah, Edit, Hapus) -->
<dialog id="modalKategori" class="modal" style="width:580px">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
    <h3>Kelola Kategori Dokumen</h3>
    <a class="icon-btn" href="dokumen.php" title="Tutup" onclick="if(!location.search.includes('kelola')){event.preventDefault();document.getElementById('modalKategori').close();}">
      <i class="bi bi-x-lg"></i>
    </a>
  </div>
  <p class="modal-sub">Tambah kategori baru, ubah nama kategori, atau hapus kategori yang tidak dipakai.</p>

  <?php if ($buka_kelola_modal && $pesan !== ''): ?>
    <div class="<?= $pesan_tipe === 'err' ? 'alert-err' : 'alert-info' ?>" style="margin-bottom:14px"><?= e($pesan) ?></div>
  <?php endif; ?>

  <form method="post" style="display:flex;gap:8px;align-items:flex-end;margin-bottom:14px">
    <div class="field" style="flex:1;margin:0">
      <label for="namaKategoriBaru">Tambah Kategori Baru</label>
      <input id="namaKategoriBaru" class="input" name="nama_kategori" placeholder="Contoh: Piagam Prestasi" required>
    </div>
    <button type="submit" name="tambah_kategori" class="btn btn-primary">
      <i class="bi bi-plus-lg"></i> Tambah
    </button>
  </form>

  <div style="font-size:12px;font-weight:700;color:var(--muted);margin-bottom:6px">DAFTAR KATEGORI SAAT INI</div>
  <div class="kat-manage-list">
    <?php foreach ($kat_arr as $kt): ?>
      <div class="kat-manage-row">
        <form method="post" class="kat-edit-form">
          <input type="hidden" name="id_kategori" value="<?= (int) $kt['id_kategori'] ?>">
          <input class="input" name="nama_kategori" value="<?= e($kt['nama_kategori']) ?>" aria-label="Nama kategori <?= e($kt['nama_kategori']) ?>" required>
          <span class="badge b-muted" title="Jumlah dokumen"><?= (int) $kt['jumlah'] ?> dok</span>
          <button type="submit" name="edit_kategori" class="btn btn-sm" title="Simpan perubahan nama kategori">
            <i class="bi bi-check-lg"></i> Simpan
          </button>
        </form>
        <?php if (count($kat_arr) > 1): ?>
          <form method="post" onsubmit="return confirm('Hapus kategori <?= e($kt['nama_kategori']) ?>? <?= (int) $kt['jumlah'] > 0 ? 'Dokumen di dalamnya akan dipindahkan ke kategori lain.' : '' ?>');">
            <input type="hidden" name="id_kategori" value="<?= (int) $kt['id_kategori'] ?>">
            <button type="submit" name="hapus_kategori" class="icon-btn danger" title="Hapus kategori">
              <i class="bi bi-trash"></i>
            </button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="form-actions" style="margin-top:16px">
    <a class="btn" href="dokumen.php" onclick="if(!location.search.includes('kelola')){event.preventDefault();document.getElementById('modalKategori').close();}">Selesai</a>
  </div>
</dialog>

<?php if ($buka_kelola_modal): ?>
<script>
document.getElementById('modalKategori').showModal();
</script>
<?php endif; ?>

<?php bawah(); ?>
