<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || !isAdmin()) redirect('../auth/login.php');

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $kategoriId = intval($_POST['kategori_id']);
        $nama = trim($_POST['nama_barang'] ?? '');
        $desc = trim($_POST['deskripsi'] ?? '');
        $stokTotal = intval($_POST['stok_total']);
        $kondisi = $_POST['kondisi'] ?? 'baik';

        if (empty($nama) || $kategoriId <= 0 || $stokTotal < 0) {
            $error = 'Data barang tidak valid.';
        } else {
            // Handle image upload
            $gambar = $_POST['existing_gambar'] ?? null;
            if (isset($_FILES['gambar']) && $_FILES['gambar']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['gambar']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg','jpeg','png','gif','webp'];
                if (in_array($ext, $allowed)) {
                    $filename = 'barang_' . time() . '_' . rand(1000,9999) . '.' . $ext;
                    $uploadDir = __DIR__ . '/../uploads/';
                    if (move_uploaded_file($_FILES['gambar']['tmp_name'], $uploadDir . $filename)) {
                        $gambar = $filename;
                    }
                } else {
                    $error = 'Format gambar tidak didukung. Gunakan JPG, PNG, GIF, atau WebP.';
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
                        $error = 'Gagal menambahkan barang.';
                    }
                    $stmt->close();
                } else {
                    $id = intval($_POST['id']);
                    // Calculate stok_tersedia adjustment
                    $old = $conn->query("SELECT stok_total, stok_tersedia FROM barang WHERE id = $id")->fetch_assoc();
                    $diff = $stokTotal - $old['stok_total'];
                    $stokTersedia = max(0, $old['stok_tersedia'] + $diff);

                    $stmt = $conn->prepare("UPDATE barang SET kategori_id=?, nama_barang=?, deskripsi=?, stok_total=?, stok_tersedia=?, kondisi=?, gambar=? WHERE id=?");
                    $stmt->bind_param("issiissi", $kategoriId, $nama, $desc, $stokTotal, $stokTersedia, $kondisi, $gambar, $id);
                    if ($stmt->execute()) {
                        logAktivitas($conn, 'barang_diubah', "Mengubah barang '$nama' (stok total $stokTotal, kondisi $kondisi)");
                        $success = 'Barang berhasil diperbarui.';
                    } else {
                        $error = 'Gagal memperbarui barang.';
                    }
                    $stmt->close();
                }
            }
        }
    } elseif ($action === 'delete') {
        $id = intval($_POST['id']);
        // Check if any active borrowing
        $check = $conn->query("SELECT COUNT(*) as c FROM peminjaman_detail pd JOIN peminjaman p ON pd.peminjaman_id = p.id WHERE pd.barang_id = $id AND p.status IN ('pending','approved','borrowed')")->fetch_assoc()['c'];
        if ($check > 0) {
            $error = "Barang tidak bisa dihapus karena masih ada $check peminjaman aktif.";
        } else {
            $namaHapus = $conn->query("SELECT nama_barang FROM barang WHERE id = $id")->fetch_assoc()['nama_barang'] ?? "#$id";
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
                        <th>Stok Total</th>
                        <th>Stok Tersedia</th>
                        <th>Kondisi</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $barangList->fetch_assoc()): ?>
                    <tr>
                        <td>
                            <?php if ($row['gambar']): ?>
                                <img src="../uploads/<?= e($row['gambar']) ?>" alt="<?= e($row['nama_barang']) ?>">
                            <?php else: ?>
                                <div style="width:50px;height:50px;background:var(--gray-light);border-radius:var(--radius);display:flex;align-items:center;justify-content:center;color:var(--gray);"><i class="fas fa-image"></i></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?= e($row['nama_barang']) ?></strong>
                            <?php if ($row['deskripsi']): ?>
                                <br><small style="color:var(--secondary)"><?= e(mb_strimwidth($row['deskripsi'], 0, 60, '...')) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-approved"><?= e($row['nama_kategori']) ?></span></td>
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
            <h3><i class="fas fa-plus"></i> Tambah Barang</h3>
            <button class="modal-close">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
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
                    <textarea name="deskripsi" placeholder="Deskripsi barang"></textarea>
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
                    <label>Gambar (opsional)</label>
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
                    <label>Gambar Baru (kosongkan jika tidak diganti)</label>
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
