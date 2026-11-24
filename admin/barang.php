<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || !isAdmin()) redirect('../auth/login.php');

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $kategoriId = intval($_POST['kategori_id'] ?? 0);
        $nama = trim($_POST['nama_barang'] ?? '');
        $desc = trim($_POST['deskripsi'] ?? '');
        $stokTotal = intval($_POST['stok_total'] ?? 0);
        $kondisi = $_POST['kondisi'] ?? 'baik';
        if (!in_array($kondisi, ['baik', 'rusak_ringan', 'rusak_berat'])) {
            $kondisi = 'baik';
        }

        if (empty($nama) || $kategoriId <= 0 || $stokTotal < 0) {
            $error = 'Nama barang, kategori, dan stok total wajib diisi dengan benar.';
        } else {
            // Handle image upload
            $gambar = $_POST['existing_gambar'] ?? null;
            $uploadDir = __DIR__ . '/../uploads/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            if (isset($_FILES['gambar']) && $_FILES['gambar']['error'] === UPLOAD_ERR_OK) {
                if ($_FILES['gambar']['size'] > 2 * 1024 * 1024) {
                    $error = 'Ukuran gambar maksimal 2 MB.';
                } else {
                    $ext = strtolower(pathinfo($_FILES['gambar']['name'], PATHINFO_EXTENSION));
                    $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                    
                    $mime = '';
                    if (function_exists('finfo_open')) {
                        $finfo = finfo_open(FILEINFO_MIME_TYPE);
                        $mime = finfo_file($finfo, $_FILES['gambar']['tmp_name']);
                        finfo_close($finfo);
                    } elseif (function_exists('mime_content_type')) {
                        $mime = mime_content_type($_FILES['gambar']['tmp_name']);
                    }
                    $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

                    if (in_array($ext, $allowedExts) && ($mime === '' || in_array($mime, $allowedMimes))) {
                        $filename = 'barang_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                        if (move_uploaded_file($_FILES['gambar']['tmp_name'], $uploadDir . $filename)) {
                            // Delete old image if edit
                            if ($action === 'edit' && !empty($_POST['existing_gambar'])) {
                                $oldFile = $uploadDir . basename($_POST['existing_gambar']);
                                if (is_file($oldFile)) {
                                    @unlink($oldFile);
                                }
                            }
                            $gambar = $filename;
                        } else {
                            $error = 'Gagal menyimpan file gambar ke server.';
                        }
                    } else {
                        $error = 'Format file gambar tidak valid. Gunakan JPG, PNG, GIF, atau WebP.';
                    }
                }
            }

            if (!$error) {
                if ($action === 'add') {
                    $stmt = $conn->prepare("INSERT INTO barang (kategori_id, nama_barang, deskripsi, stok_total, stok_tersedia, kondisi, gambar) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("issiiss", $kategoriId, $nama, $desc, $stokTotal, $stokTotal, $kondisi, $gambar);
                    if ($stmt->execute()) {
                        logAktivitas($conn, 'barang_ditambah', "Menambah barang '$nama' (stok $stokTotal)");
                        $success = 'Barang berhasil ditambahkan.';
                    } else {
                        $error = 'Gagal menambahkan barang ke database.';
                    }
                    $stmt->close();
                } else {
                    $id = intval($_POST['id'] ?? 0);
                    $old = $conn->query("SELECT stok_total, stok_tersedia FROM barang WHERE id = $id")->fetch_assoc();
                    if (!$old) {
                        $error = 'Data barang tidak ditemukan.';
                    } else {
                        $currentlyBorrowed = $old['stok_total'] - $old['stok_tersedia'];
                        if ($stokTotal < $currentlyBorrowed) {
                            $error = "Stok total tidak boleh lebih kecil dari jumlah unit yang sedang dipinjam ($currentlyBorrowed unit).";
                        } else {
                            $stokTersedia = $stokTotal - $currentlyBorrowed;
                            $stmt = $conn->prepare("UPDATE barang SET kategori_id=?, nama_barang=?, deskripsi=?, stok_total=?, stok_tersedia=?, kondisi=?, gambar=? WHERE id=?");
                            $stmt->bind_param("issiissi", $kategoriId, $nama, $desc, $stokTotal, $stokTersedia, $kondisi, $gambar, $id);
                            if ($stmt->execute()) {
                                if (function_exists('logAktivitas')) {
                                    logAktivitas($conn, 'barang_diubah', "Mengubah barang '$nama' (stok total $stokTotal, kondisi $kondisi)");
                                }
                                $success = 'Barang berhasil diperbarui.';
                            } else {
                                $error = 'Gagal memperbarui barang.';
                            }
                            $stmt->close();
                        }
                    }
                }
            }
        }
    } elseif ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        $check = $conn->query("SELECT COUNT(*) as c FROM peminjaman_detail pd JOIN peminjaman p ON pd.peminjaman_id = p.id WHERE pd.barang_id = $id AND p.status IN ('pending','approved','borrowed')")->fetch_assoc()['c'];
        if ($check > 0) {
            $error = "Barang tidak bisa dihapus karena masih ada $check transaksi peminjaman aktif.";
        } else {
            $getImg = $conn->query("SELECT nama_barang, gambar FROM barang WHERE id = $id")->fetch_assoc();
            $namaHapus = $getImg['nama_barang'] ?? "#$id";
            if (!empty($getImg['gambar'])) {
                $fileToDelete = __DIR__ . '/../uploads/' . basename($getImg['gambar']);
                if (is_file($fileToDelete)) {
                    @unlink($fileToDelete);
                }
            }
            $conn->query("DELETE FROM barang WHERE id = $id");
            logAktivitas($conn, 'barang_dihapus', "Menghapus barang '$namaHapus'");
            $success = 'Barang berhasil dihapus.';
        }
    }
}

$kategoris = $conn->query("SELECT * FROM kategori ORDER BY nama_kategori");
$kategoriList = [];
while ($k = $kategoris->fetch_assoc()) {
    $kategoriList[] = $k;
}

// Pencarian + filter + paginasi
$q = trim($_GET['q'] ?? '');
$fKategori = intval($_GET['kategori'] ?? 0);
$fKondisi = $_GET['kondisi'] ?? '';
$fStok = $_GET['stok'] ?? '';
if (!in_array($fKondisi, ['baik', 'rusak_ringan', 'rusak_berat'], true)) $fKondisi = '';
if (!in_array($fStok, ['tersedia', 'habis', 'menipis'], true)) $fStok = '';

$where = "WHERE 1=1";
$types = '';
$params = [];
if ($q !== '') {
    $where .= " AND (b.nama_barang LIKE ? OR b.deskripsi LIKE ?)";
    $like = '%' . $q . '%';
    $types .= 'ss';
    array_push($params, $like, $like);
}
if ($fKategori > 0) {
    $where .= " AND b.kategori_id = ?";
    $types .= 'i';
    $params[] = $fKategori;
}
if ($fKondisi !== '') {
    $where .= " AND b.kondisi = ?";
    $types .= 's';
    $params[] = $fKondisi;
}
if ($fStok === 'tersedia') {
    $where .= " AND b.stok_tersedia > 0";
} elseif ($fStok === 'habis') {
    $where .= " AND b.stok_tersedia = 0";
} elseif ($fStok === 'menipis') {
    $where .= " AND b.stok_total > 0 AND b.stok_tersedia > 0 AND (b.stok_tersedia / b.stok_total) <= 0.3";
}

$countStmt = $conn->prepare("SELECT COUNT(*) AS c FROM barang b $where");
if ($params) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$pg = paginate((int)$countStmt->get_result()->fetch_assoc()['c'], 10);
$countStmt->close();

$listStmt = $conn->prepare("SELECT b.*, k.nama_kategori FROM barang b LEFT JOIN kategori k ON b.kategori_id = k.id $where ORDER BY b.nama_barang LIMIT {$pg['perPage']} OFFSET {$pg['offset']}");
if ($params) $listStmt->bind_param($types, ...$params);
$listStmt->execute();
$barangList = $listStmt->get_result();
$adaFilter = ($q !== '' || $fKategori > 0 || $fKondisi !== '' || $fStok !== '');

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-box"></i> Manajemen Barang</h1>
    <button class="btn btn-primary" data-modal="modalAdd"><i class="fas fa-plus"></i> Tambah Barang</button>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= e($error) ?></div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= e($success) ?></div>
<?php endif; ?>

<div class="card mb-2">
    <div class="card-body">
        <form method="GET" class="filter-bar">
            <div class="search-field">
                <i class="fas fa-search"></i>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama atau deskripsi barang...">
            </div>
            <select name="kategori" aria-label="Kategori">
                <option value="0">Semua kategori</option>
                <?php foreach ($kategoriList as $kat): ?>
                    <option value="<?= $kat['id'] ?>" <?= $fKategori == $kat['id'] ? 'selected' : '' ?>><?= e($kat['nama_kategori']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="kondisi" aria-label="Kondisi">
                <option value="">Semua kondisi</option>
                <option value="baik" <?= $fKondisi === 'baik' ? 'selected' : '' ?>>Baik</option>
                <option value="rusak_ringan" <?= $fKondisi === 'rusak_ringan' ? 'selected' : '' ?>>Rusak ringan</option>
                <option value="rusak_berat" <?= $fKondisi === 'rusak_berat' ? 'selected' : '' ?>>Rusak berat</option>
            </select>
            <select name="stok" aria-label="Stok">
                <option value="">Semua stok</option>
                <option value="tersedia" <?= $fStok === 'tersedia' ? 'selected' : '' ?>>Tersedia</option>
                <option value="menipis" <?= $fStok === 'menipis' ? 'selected' : '' ?>>Menipis (&le; 30%)</option>
                <option value="habis" <?= $fStok === 'habis' ? 'selected' : '' ?>>Habis</option>
            </select>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Terapkan</button>
            <?php if ($adaFilter): ?><a href="barang.php" class="btn btn-outline btn-sm"><i class="fas fa-xmark"></i> Reset</a><?php endif; ?>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <?php if ($barangList->num_rows > 0): ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Gambar</th>
                        <th>Nama Barang</th>
                        <th>Kategori</th>
                        <th>Total</th>
                        <th>Tersedia</th>
                        <th>Kondisi</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $barangList->fetch_assoc()): ?>
                    <tr>
                        <td>
                            <?php if ($row['gambar']): ?>
                                <img src="../uploads/<?= e($row['gambar']) ?>" alt="<?= e($row['nama_barang']) ?>" style="width:50px; height:50px; object-fit:cover; border-radius:8px; border:1px solid var(--border);">
                            <?php else: ?>
                                <div style="width:50px; height:50px; background:var(--gray-light); border-radius:8px; display:grid; place-items:center; color:var(--gray);">
                                    <i class="fas fa-image"></i>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?= e($row['nama_barang']) ?></strong>
                            <?php if ($row['deskripsi']): ?>
                                <br><small style="color:var(--secondary)"><?= e(mb_strimwidth($row['deskripsi'], 0, 60, '...')) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-approved"><?= e($row['nama_kategori'] ?: 'Tanpa Kategori') ?></span></td>
                        <td><?= $row['stok_total'] ?></td>
                        <td>
                            <span class="stock-info <?= $row['stok_tersedia'] > 0 ? 'available' : 'empty' ?>">
                                <?= $row['stok_tersedia'] ?>
                            </span>
                        </td>
                        <td><span class="badge badge-<?= $row['kondisi'] ?>"><?= ucfirst(str_replace('_', ' ', $row['kondisi'])) ?></span></td>
                        <td>
                            <div class="btn-group">
<button type="button" class="btn btn-sm btn-warning btn-edit-barang" data-barang="<?= e(json_encode($row, JSON_UNESCAPED_UNICODE)) ?>" aria-label="Edit">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <form method="POST" style="display:inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger btn-delete"><i class="fas fa-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <?= renderPager($pg) ?>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-box-open"></i>
<h3><?= $adaFilter ? 'Barang tidak ditemukan' : 'Belum ada barang' ?></h3>
            <p><?= $adaFilter ? 'Coba ubah atau reset filter pencarian' : 'Tambahkan barang baru untuk memulai' ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Add -->
<div class="modal-overlay" id="modalAdd">
    <div class="modal">
        <div class="modal-header">
            <h3><i class="fas fa-plus-circle"></i> Tambah Barang</h3>
            <button class="modal-close">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="modal-body">
                <input type="hidden" name="action" value="add">
                <div class="form-group">
                    <label>Kategori</label>
                    <select name="kategori_id" required>
                        <option value="">-- Pilih Kategori --</option>
                        <?php foreach ($kategoriList as $kat): ?>
                            <option value="<?= $kat['id'] ?>"><?= e($kat['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Nama Barang</label>
                    <input type="text" name="nama_barang" required placeholder="Nama barang">
                </div>
                <div class="form-group">
                    <label>Deskripsi</label>
                    <textarea name="deskripsi" placeholder="Deskripsi barang (opsional)"></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Stok Total</label>
                        <input type="number" name="stok_total" min="0" required value="1">
                    </div>
                    <div class="form-group">
                        <label>Kondisi</label>
                        <select name="kondisi">
                            <option value="baik">Baik</option>
                            <option value="rusak_ringan">Rusak Ringan</option>
                            <option value="rusak_berat">Rusak Berat</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Gambar (maks 2MB)</label>
                    <input type="file" name="gambar" accept="image/*">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline modal-cancel">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit -->
<div class="modal-overlay" id="modalEdit">
    <div class="modal">
        <div class="modal-header">
            <h3><i class="fas fa-edit"></i> Edit Barang</h3>
            <button class="modal-close">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="modal-body">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="eb-id">
                <input type="hidden" name="existing_gambar" id="eb-gambar">
                <div class="form-group">
                    <label>Kategori</label>
                    <select name="kategori_id" id="eb-kategori" required>
                        <?php foreach ($kategoriList as $kat): ?>
                            <option value="<?= $kat['id'] ?>"><?= e($kat['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Nama Barang</label>
                    <input type="text" name="nama_barang" id="eb-nama" required>
                </div>
                <div class="form-group">
                    <label>Deskripsi</label>
                    <textarea name="deskripsi" id="eb-deskripsi"></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Stok Total</label>
                        <input type="number" name="stok_total" id="eb-stok" min="0" required>
                    </div>
                    <div class="form-group">
                        <label>Kondisi</label>
                        <select name="kondisi" id="eb-kondisi">
                            <option value="baik">Baik</option>
                            <option value="rusak_ringan">Rusak Ringan</option>
                            <option value="rusak_berat">Rusak Berat</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Gambar Baru (maks 2MB, kosongkan jika tidak diganti)</label>
                    <input type="file" name="gambar" accept="image/*">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline modal-cancel">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('.btn-edit-barang').forEach(function (btn) {
    btn.addEventListener('click', function () {
        try { editBarang(JSON.parse(btn.dataset.barang)); } catch (e) {}
    });
});
function editBarang(data) {
    document.getElementById('eb-id').value = data.id;
    document.getElementById('eb-nama').value = data.nama_barang;
    document.getElementById('eb-deskripsi').value = data.deskripsi || '';
    document.getElementById('eb-kategori').value = data.kategori_id;
    document.getElementById('eb-stok').value = data.stok_total;
    document.getElementById('eb-kondisi').value = data.kondisi;
    document.getElementById('eb-gambar').value = data.gambar || '';
    document.getElementById('modalEdit').classList.add('active');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
