<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || !isAdmin()) redirect('../auth/login.php');

$error = '';
$success = '';

// Handle return
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $peminjamanId = intval($_POST['peminjaman_id'] ?? 0);

    if ($action === 'return' && $peminjamanId) {
        $catatan = trim($_POST['catatan_pengembalian'] ?? '');
        $tanggalKembali = date('Y-m-d');

        $conn->begin_transaction();
        try {
            // Restore stock
            $details = $conn->query("SELECT barang_id, jumlah FROM peminjaman_detail WHERE peminjaman_id = $peminjamanId");
            while ($d = $details->fetch_assoc()) {
                $conn->query("UPDATE barang SET stok_tersedia = stok_tersedia + {$d['jumlah']} WHERE id = {$d['barang_id']}");
            }

            // Update peminjaman status
            $stmt = $conn->prepare("UPDATE peminjaman SET status = 'returned', tanggal_kembali_aktual = ?, catatan_pengembalian = ? WHERE id = ? AND status = 'borrowed'");
            $stmt->bind_param("ssi", $tanggalKembali, $catatan, $peminjamanId);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            $success = "Pengembalian #$peminjamanId berhasil diproses. Stok otomatis ditambahkan kembali.";
        } catch (Exception $ex) {
            $conn->rollback();
            $error = 'Terjadi kesalahan saat memproses pengembalian.';
        }
    }
}

// Get borrowed items
$borrowedList = $conn->query("
    SELECT p.*, u.nama as user_nama, u.email as user_email,
    GROUP_CONCAT(CONCAT(b.nama_barang, ' (', pd.jumlah, ')') SEPARATOR ', ') as barang_list
    FROM peminjaman p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN peminjaman_detail pd ON p.id = pd.peminjaman_id
    LEFT JOIN barang b ON pd.barang_id = b.id
    WHERE p.status = 'borrowed'
    GROUP BY p.id
    ORDER BY p.tanggal_kembali_rencana ASC
");

// Get recently returned
$returnedList = $conn->query("
    SELECT p.*, u.nama as user_nama,
    GROUP_CONCAT(CONCAT(b.nama_barang, ' (', pd.jumlah, ')') SEPARATOR ', ') as barang_list
    FROM peminjaman p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN peminjaman_detail pd ON p.id = pd.peminjaman_id
    LEFT JOIN barang b ON pd.barang_id = b.id
    WHERE p.status = 'returned'
    GROUP BY p.id
    ORDER BY p.tanggal_kembali_aktual DESC
    LIMIT 10
");

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-undo"></i> Pengembalian Barang</h1>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= e($error) ?></div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= e($success) ?></div>
<?php endif; ?>

<!-- Currently Borrowed -->
<div class="card mb-2">
    <div class="card-header">
        <h3><i class="fas fa-hand-holding"></i> Barang Sedang Dipinjam</h3>
    </div>
    <div class="card-body">
        <?php if ($borrowedList->num_rows > 0): ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Tgl Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $borrowedList->fetch_assoc()):
                        $isOverdue = strtotime($row['tanggal_kembali_rencana']) < strtotime('today');
                    ?>
                    <tr style="<?= $isOverdue ? 'background: var(--danger-light);' : '' ?>">
                        <td><strong><?= $row['id'] ?></strong></td>
                        <td>
                            <?= e($row['user_nama']) ?>
                            <br><small style="color:var(--secondary)"><?= e($row['user_email']) ?></small>
                        </td>
                        <td><?= e($row['barang_list'] ?: '-') ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?></td>
                        <td>
                            <?= date('d/m/Y', strtotime($row['tanggal_kembali_rencana'])) ?>
                            <?php if ($isOverdue): ?>
                                <br><span class="badge badge-rejected"><i class="fas fa-exclamation-triangle"></i> Terlambat</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-borrowed">Borrowed</span></td>
                        <td>
                            <button class="btn btn-sm btn-success" onclick="showReturn(<?= $row['id'] ?>, '<?= e($row['user_nama']) ?>')">
                                <i class="fas fa-undo"></i> Kembalikan
                            </button>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-check-circle"></i>
            <h3>Tidak ada barang yang sedang dipinjam</h3>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Recently Returned -->
<div class="card">
    <div class="card-header">
        <h3><i class="fas fa-history"></i> Riwayat Pengembalian Terbaru</h3>
    </div>
    <div class="card-body">
        <?php if ($returnedList->num_rows > 0): ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Tgl Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Kembali Aktual</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $returnedList->fetch_assoc()): ?>
                    <tr>
                        <td><?= $row['id'] ?></td>
                        <td><?= e($row['user_nama']) ?></td>
                        <td><?= e($row['barang_list'] ?: '-') ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_kembali_rencana'])) ?></td>
                        <td><?= $row['tanggal_kembali_aktual'] ? date('d/m/Y', strtotime($row['tanggal_kembali_aktual'])) : '-' ?></td>
                        <td><?= e($row['catatan_pengembalian'] ?: '-') ?></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <h3>Belum ada riwayat pengembalian</h3>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Return -->
<div class="modal-overlay" id="modalReturn">
    <div class="modal">
        <div class="modal-header">
            <h3><i class="fas fa-undo"></i> Proses Pengembalian</h3>
            <button class="modal-close">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="return">
                <input type="hidden" name="peminjaman_id" id="return-id">

                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> Memproses pengembalian dari <strong id="return-user"></strong>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-sticky-note"></i> Catatan Pengembalian</label>
                    <textarea name="catatan_pengembalian" placeholder="Catatan kondisi barang saat dikembalikan (opsional)..."></textarea>
                </div>

                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i> Stok barang akan otomatis ditambahkan kembali setelah pengembalian diproses.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline modal-cancel">Batal</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Proses Pengembalian</button>
            </div>
        </form>
    </div>
</div>

<script>
function showReturn(id, userName) {
    document.getElementById('return-id').value = id;
    document.getElementById('return-user').textContent = userName;
    document.getElementById('modalReturn').classList.add('active');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
