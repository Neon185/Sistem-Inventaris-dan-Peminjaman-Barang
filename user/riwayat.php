<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || isAdmin()) redirect('../auth/login.php');

$userId = (int)$_SESSION['user_id'];

// Handle cancel pending
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    verify_csrf();
    $pId = intval($_POST['peminjaman_id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM peminjaman WHERE id = ? AND user_id = ? AND status = 'pending'");
    $stmt->bind_param("ii", $pId, $userId);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        flash('success', "Pengajuan #$pId berhasil dibatalkan.");
    } else {
        flash('error', "Gagal membatalkan pengajuan #$pId (hanya pengajuan pending yang dapat dibatalkan).");
    }
    $stmt->close();
    redirect('riwayat.php');
}

$statusFilter = $_GET['status'] ?? '';
$where = "WHERE p.user_id = $userId";
if ($statusFilter && in_array($statusFilter, ['pending','approved','rejected','borrowed','returned'])) {
    $where .= " AND p.status = '" . $conn->real_escape_string($statusFilter) . "'";
}

$list = $conn->query("
    SELECT p.*, GROUP_CONCAT(CONCAT(b.nama_barang, ' (', pd.jumlah, ')') SEPARATOR ', ') as barang_list
    FROM peminjaman p
    LEFT JOIN peminjaman_detail pd ON p.id = pd.peminjaman_id
    LEFT JOIN barang b ON pd.barang_id = b.id
    $where
    GROUP BY p.id
    ORDER BY p.created_at DESC
");

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-history"></i> Riwayat Peminjaman</h1>
</div>

<?php if ($msg = flash('success')): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= e($msg) ?></div>
<?php endif; ?>
<?php if ($msg = flash('error')): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= e($msg) ?></div>
<?php endif; ?>

<!-- Filter Status -->
<div class="card mb-2">
    <div class="card-body">
        <div class="btn-group">
            <a href="riwayat.php" class="btn <?= !$statusFilter ? 'btn-primary' : 'btn-outline' ?> btn-sm">Semua</a>
            <a href="?status=pending" class="btn <?= $statusFilter==='pending' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Pending</a>
            <a href="?status=approved" class="btn <?= $statusFilter==='approved' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Approved</a>
            <a href="?status=borrowed" class="btn <?= $statusFilter==='borrowed' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Borrowed</a>
            <a href="?status=returned" class="btn <?= $statusFilter==='returned' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Returned</a>
            <a href="?status=rejected" class="btn <?= $statusFilter==='rejected' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Rejected</a>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <?php if ($list->num_rows > 0): ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Barang</th>
                        <th>Tgl Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Kembali Aktual</th>
                        <th>Keperluan</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $list->fetch_assoc()):
                        $todayTs = strtotime(date('Y-m-d'));
                        $dueTs = strtotime($row['tanggal_kembali_rencana']);
                        $isOverdue = ($row['status'] === 'borrowed' && $todayTs > $dueTs);
                    ?>
                    <tr>
                        <td><strong>#<?= $row['id'] ?></strong></td>
                        <td><?= e($row['barang_list'] ?: '-') ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?></td>
                        <td>
                            <?= date('d/m/Y', $dueTs) ?>
                            <?php if ($isOverdue): ?>
                                <br><span class="badge badge-rejected"><i class="fas fa-triangle-exclamation"></i> Terlambat</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $row['tanggal_kembali_aktual'] ? date('d/m/Y', strtotime($row['tanggal_kembali_aktual'])) : '-' ?></td>
                        <td><?= e(mb_strimwidth($row['keperluan'], 0, 50, '...')) ?></td>
                        <td>
                            <span class="badge badge-<?= $row['status'] ?>"><?= ucfirst($row['status']) ?></span>
                            <?php if ($row['status'] === 'rejected' && $row['alasan_penolakan']): ?>
                                <br><small style="color:var(--danger)"><?= e($row['alasan_penolakan']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="btn-group">
                                <?php if ($row['status'] === 'pending'): ?>
                                    <form method="POST" style="display:inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="peminjaman_id" value="<?= $row['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Batalkan pengajuan #<?= $row['id'] ?>?')">
                                            <i class="fas fa-trash"></i> Batal
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if (in_array($row['status'], ['approved', 'borrowed', 'returned'])): ?>
                                    <a href="../cetak.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-sm btn-outline" title="Cetak Bukti Peminjaman">
                                        <i class="fas fa-print"></i> Cetak
                                    </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <h3>Tidak ada data</h3>
            <p>Belum ada riwayat peminjaman<?= $statusFilter ? " dengan status '$statusFilter'" : '' ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
