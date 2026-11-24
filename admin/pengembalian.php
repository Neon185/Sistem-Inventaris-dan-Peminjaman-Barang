<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || !isAdmin()) redirect('../auth/login.php');

$error = '';
$success = '';

// Handle return
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $peminjamanId = intval($_POST['peminjaman_id'] ?? 0);

    if ($action === 'return' && $peminjamanId) {
        $catatan = trim($_POST['catatan_pengembalian'] ?? '');
        $tanggalKembali = date('Y-m-d');

        $conn->begin_transaction();
        try {
            $pCheck = $conn->query("SELECT id, status FROM peminjaman WHERE id = $peminjamanId FOR UPDATE")->fetch_assoc();
            if (!$pCheck || $pCheck['status'] !== 'borrowed') {
                $conn->rollback();
                $error = 'Peminjaman tidak valid atau barang sudah pernah diproses kembali.';
            } else {
                // Restore stock safely
                $details = $conn->query("SELECT pd.barang_id, pd.jumlah, b.stok_total FROM peminjaman_detail pd JOIN barang b ON pd.barang_id = b.id WHERE pd.peminjaman_id = $peminjamanId");
                while ($d = $details->fetch_assoc()) {
                    $conn->query("UPDATE barang SET stok_tersedia = LEAST(stok_total, stok_tersedia + {$d['jumlah']}) WHERE id = {$d['barang_id']}");
                }

                // Update peminjaman status
                $stmt = $conn->prepare("UPDATE peminjaman SET status = 'returned', tanggal_kembali_aktual = ?, catatan_pengembalian = ? WHERE id = ? AND status = 'borrowed'");
                $stmt->bind_param("ssi", $tanggalKembali, $catatan, $peminjamanId);
                if ($stmt->execute() && $stmt->affected_rows > 0) {
                    $conn->commit();
                    $success = "Pengembalian #$peminjamanId berhasil diproses. Stok otomatis ditambahkan kembali ke inventaris.";
                } else {
                    $conn->rollback();
                    $error = 'Gagal memperbarui status pengembalian.';
                }
                $stmt->close();
            }
        } catch (Exception $ex) {
            $conn->rollback();
            $error = 'Terjadi kesalahan saat memproses pengembalian: ' . $ex->getMessage();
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
    ORDER BY p.tanggal_kembali_aktual DESC, p.id DESC
    LIMIT 15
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

<!-- Borrowed Items -->
<div class="card mb-3">
    <div class="card-header">
        <h3><i class="fas fa-clock"></i> Barang yang Sedang Dipinjam</h3>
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
                        <th>Batas Kembali</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $borrowedList->fetch_assoc()):
                        $todayTs = strtotime(date('Y-m-d'));
                        $dueTs = strtotime($row['tanggal_kembali_rencana']);
                        $diffDays = (int)round(($todayTs - $dueTs) / 86400);
                        $isOverdue = $diffDays > 0;
                    ?>
                    <tr style="<?= $isOverdue ? 'background: rgba(194, 65, 77, 0.08);' : '' ?>">
                        <td><strong>#<?= $row['id'] ?></strong></td>
                        <td>
                            <?= e($row['user_nama']) ?>
                            <br><small style="color:var(--secondary)"><?= e($row['user_email']) ?></small>
                        </td>
                        <td><?= e($row['barang_list'] ?: '-') ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?></td>
                        <td>
                            <?= date('d/m/Y', $dueTs) ?>
                            <?php if ($isOverdue): ?>
                                <br><span class="badge badge-rejected"><i class="fas fa-triangle-exclamation"></i> Terlambat <?= $diffDays ?> hari</span>
                            <?php elseif ($diffDays === 0): ?>
                                <br><span class="badge badge-pending"><i class="fas fa-clock"></i> Jatuh tempo hari ini</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-borrowed">Borrowed</span></td>
                        <td>
                            <div class="btn-group">
                                <button type="button" class="btn btn-sm btn-success btn-return"
                                    data-id="<?= $row['id'] ?>"
                                    data-user="<?= e($row['user_nama']) ?>">
                                    <i class="fas fa-undo"></i> Kembalikan
                                </button>
                                <a href="../cetak.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-sm btn-outline" title="Cetak Bukti">
                                    <i class="fas fa-print"></i>
                                </a>
                            </div>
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
            <p>Semua peminjaman telah dikembalikan atau belum ada peminjaman aktif.</p>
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
                        <th>Cetak</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $returnedList->fetch_assoc()): ?>
                    <tr>
                        <td><strong>#<?= $row['id'] ?></strong></td>
                        <td><?= e($row['user_nama']) ?></td>
                        <td><?= e($row['barang_list'] ?: '-') ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_kembali_rencana'])) ?></td>
                        <td><?= $row['tanggal_kembali_aktual'] ? date('d/m/Y', strtotime($row['tanggal_kembali_aktual'])) : '-' ?></td>
                        <td><?= e($row['catatan_pengembalian'] ?: '-') ?></td>
                        <td>
                            <a href="../cetak.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-sm btn-outline">
                                <i class="fas fa-print"></i>
                            </a>
                        </td>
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
            <?= csrf_field() ?>
            <div class="modal-body">
                <input type="hidden" name="action" value="return">
                <input type="hidden" name="peminjaman_id" id="return-id">

                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> Memproses pengembalian dari peminjam: <strong id="return-user"></strong>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-sticky-note"></i> Catatan Kondisi Saat Pengembalian</label>
                    <textarea name="catatan_pengembalian" placeholder="Contoh: Barang dalam kondisi baik dan lengkap (opsional)..."></textarea>
                </div>

                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i> Stok barang akan otomatis ditambahkan kembali ke inventaris.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline modal-cancel">Batal</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Konfirmasi Pengembalian</button>
            </div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('.btn-return').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var id = this.getAttribute('data-id');
        var user = this.getAttribute('data-user');
        document.getElementById('return-id').value = id;
        document.getElementById('return-user').textContent = user;
        document.getElementById('modalReturn').classList.add('active');
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
