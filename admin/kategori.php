<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || !isAdmin()) redirect('../auth/login.php');

$error = '';
$success = '';

// Handle CRUD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $nama = trim($_POST['nama_kategori'] ?? '');
        $desc = trim($_POST['deskripsi'] ?? '');
        if (empty($nama)) {
            $error = 'Nama kategori wajib diisi.';
        } else {
            $stmt = $conn->prepare("INSERT INTO kategori (nama_kategori, deskripsi) VALUES (?, ?)");
            $stmt->bind_param("ss", $nama, $desc);
            if ($stmt->execute()) {
                logAktivitas($conn, 'kategori_ditambah', "Menambah kategori '$nama'");
                $success = 'Kategori berhasil ditambahkan.';
            } else {
                $error = 'Gagal menambahkan kategori.';
            }
            $stmt->close();
        }
    } elseif ($action === 'edit') {
        $id = intval($_POST['id'] ?? 0);
        $nama = trim($_POST['nama_kategori'] ?? '');
        $desc = trim($_POST['deskripsi'] ?? '');
        if (empty($nama) || $id <= 0) {
            $error = 'Nama kategori wajib diisi.';
        } else {
            $stmt = $conn->prepare("UPDATE kategori SET nama_kategori = ?, deskripsi = ? WHERE id = ?");
            $stmt->bind_param("ssi", $nama, $desc, $id);
            if ($stmt->execute()) {
                logAktivitas($conn, 'kategori_diubah', "Mengubah kategori '$nama'");
                $success = 'Kategori berhasil diperbarui.';
            } else {
                $error = 'Gagal memperbarui kategori.';
            }
            $stmt->close();
        }
    } elseif ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        // Check if category has items
        $check = $conn->query("SELECT COUNT(*) as c FROM barang WHERE kategori_id = $id")->fetch_assoc()['c'];
        if ($check > 0) {
            $error = "Kategori tidak bisa dihapus karena masih digunakan oleh $check barang inventaris.";
        } else {
            $oldName = $conn->query("SELECT nama_kategori FROM kategori WHERE id = $id")->fetch_assoc()['nama_kategori'] ?? "#$id";
            $stmt = $conn->prepare("DELETE FROM kategori WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                if (function_exists('logAktivitas')) {
                    logAktivitas($conn, 'kategori_dihapus', "Menghapus kategori '$oldName'");
                }
                $success = 'Kategori berhasil dihapus.';
            } else {
                $error = 'Gagal menghapus kategori.';
            }
            $stmt->close();
        }
    }
}

$kategoris = $conn->query("SELECT k.*, (SELECT COUNT(*) FROM barang WHERE kategori_id = k.id) as jumlah_barang FROM kategori k ORDER BY k.nama_kategori");

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-tags"></i> Manajemen Kategori</h1>
    <button class="btn btn-primary" data-modal="modalAdd"><i class="fas fa-plus"></i> Tambah Kategori</button>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= e($error) ?></div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= e($success) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <?php if ($kategoris->num_rows > 0): ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Kategori</th>
                        <th>Deskripsi</th>
                        <th>Jumlah Barang</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1; while ($row = $kategoris->fetch_assoc()): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><strong><?= e($row['nama_kategori']) ?></strong></td>
                        <td><?= e($row['deskripsi'] ?: '-') ?></td>
                        <td><span class="badge badge-approved"><?= $row['jumlah_barang'] ?> barang</span></td>
                        <td>
                            <div class="btn-group">
                                <button class="btn btn-sm btn-warning" onclick='editKategori(<?= htmlspecialchars(json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, "UTF-8") ?>)'>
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
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-tags"></i>
            <h3>Belum ada data kategori</h3>
            <p>Tambahkan kategori baru untuk memulai</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Add -->
<div class="modal-overlay" id="modalAdd">
    <div class="modal">
        <div class="modal-header">
            <h3><i class="fas fa-plus"></i> Tambah Kategori</h3>
            <button class="modal-close">&times;</button>
        </div>
        <form method="POST">
            <?= csrf_field() ?>
            <div class="modal-body">
                <input type="hidden" name="action" value="add">
                <div class="form-group">
                    <label>Nama Kategori</label>
                    <input type="text" name="nama_kategori" required placeholder="Contoh: Elektronik">
                </div>
                <div class="form-group">
                    <label>Deskripsi</label>
                    <textarea name="deskripsi" placeholder="Deskripsi kategori (opsional)"></textarea>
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
            <h3><i class="fas fa-edit"></i> Edit Kategori</h3>
            <button class="modal-close">&times;</button>
        </div>
        <form method="POST">
            <?= csrf_field() ?>
            <div class="modal-body">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="edit-id">
                <div class="form-group">
                    <label>Nama Kategori</label>
                    <input type="text" name="nama_kategori" id="edit-nama" required>
                </div>
                <div class="form-group">
                    <label>Deskripsi</label>
                    <textarea name="deskripsi" id="edit-deskripsi"></textarea>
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
function editKategori(data) {
    document.getElementById('edit-id').value = data.id;
    document.getElementById('edit-nama').value = data.nama_kategori;
    document.getElementById('edit-deskripsi').value = data.deskripsi || '';
    document.getElementById('modalEdit').classList.add('active');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
