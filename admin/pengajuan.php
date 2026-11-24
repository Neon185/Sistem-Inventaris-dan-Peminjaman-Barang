<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || !isAdmin()) redirect('../auth/login.php');

$error = '';
$success = '';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $peminjamanId = intval($_POST['peminjaman_id'] ?? 0);

    if ($action === 'approve' && $peminjamanId) {
        $conn->begin_transaction();
        try {
            $pCheck = $conn->query("SELECT id, status FROM peminjaman WHERE id = $peminjamanId FOR UPDATE")->fetch_assoc();
            if (!$pCheck || $pCheck['status'] !== 'pending') {
                $conn->rollback();
                $error = "Pengajuan #$peminjamanId sudah diproses sebelumnya.";
            } else {
                $details = $conn->query("SELECT pd.barang_id, pd.jumlah, b.stok_tersedia, b.nama_barang
                    FROM peminjaman_detail pd
                    JOIN barang b ON pd.barang_id = b.id
                    WHERE pd.peminjaman_id = $peminjamanId FOR UPDATE");

                $canApprove = true;
                $items = [];
                while ($d = $details->fetch_assoc()) {
                    if ($d['stok_tersedia'] < $d['jumlah']) {
                        $error = "Stok '{$d['nama_barang']}' tidak mencukupi (tersedia: {$d['stok_tersedia']}, diminta: {$d['jumlah']}).";
                        $canApprove = false;
                        break;
                    }
                    $items[] = $d;
                }

                if ($canApprove) {
                    $upd = $conn->query("UPDATE peminjaman SET status = 'approved', disetujui_at = NOW() WHERE id = $peminjamanId AND status = 'pending'");
                    if ($conn->affected_rows > 0) {
                        foreach ($items as $d) {
                            $conn->query("UPDATE barang SET stok_tersedia = GREATEST(0, stok_tersedia - {$d['jumlah']}) WHERE id = {$d['barang_id']}");
                        }
                        $conn->commit();
                        if (function_exists('logAktivitas')) {
                            logAktivitas($conn, 'pengajuan_disetujui', "Menyetujui pengajuan #$peminjamanId");
                        }
                        $success = "Pengajuan #$peminjamanId berhasil disetujui. Stok otomatis dikurangi.";
                    } else {
                        $conn->rollback();
                        $error = 'Gagal memperbarui status pengajuan.';
                    }
                } else {
                    $conn->rollback();
                }
            }
        } catch (Exception $ex) {
            $conn->rollback();
            $error = 'Terjadi kesalahan saat memproses persetujuan.';
        }
    } elseif ($action === 'reject' && $peminjamanId) {
        $alasan = trim($_POST['alasan_penolakan'] ?? '');
        if (empty($alasan)) {
            $error = 'Alasan penolakan wajib diisi.';
        } else {
            $stmt = $conn->prepare("UPDATE peminjaman SET status = 'rejected', alasan_penolakan = ? WHERE id = ? AND status = 'pending'");
            $stmt->bind_param("si", $alasan, $peminjamanId);
            if ($stmt->execute() && $stmt->affected_rows > 0) {
                if (function_exists('logAktivitas')) {
                    logAktivitas($conn, 'pengajuan_ditolak', "Menolak pengajuan #$peminjamanId: " . mb_substr($alasan, 0, 120));
                }
                $success = "Pengajuan #$peminjamanId telah ditolak.";
            } else {
                $error = "Pengajuan #$peminjamanId sudah diproses sebelumnya.";
            }
            $stmt->close();
        }
    } elseif ($action === 'cancel_approved' && $peminjamanId) {
        $conn->begin_transaction();
        try {
            $pCheck = $conn->query("SELECT id, status FROM peminjaman WHERE id = $peminjamanId FOR UPDATE")->fetch_assoc();
            if (!$pCheck || $pCheck['status'] !== 'approved') {
                $conn->rollback();
                $error = 'Hanya peminjaman dengan status disetujui (belum serah terima) yang dapat dibatalkan di sini.';
            } else {
                // Restore stock
                $details = $conn->query("SELECT barang_id, jumlah FROM peminjaman_detail WHERE peminjaman_id = $peminjamanId");
                while ($d = $details->fetch_assoc()) {
                    $conn->query("UPDATE barang SET stok_tersedia = LEAST(stok_total, stok_tersedia + {$d['jumlah']}) WHERE id = {$d['barang_id']}");
                }
                $alasan = trim($_POST['alasan_penolakan'] ?? 'Dibatalkan sebelum serah terima');
                $stmt = $conn->prepare("UPDATE peminjaman SET status = 'rejected', alasan_penolakan = ? WHERE id = ? AND status = 'approved'");
                $stmt->bind_param("si", $alasan, $peminjamanId);
                $stmt->execute();
                $stmt->close();
                $conn->commit();
                $success = "Peminjaman #$peminjamanId berhasil dibatalkan dan stok dikembalikan ke inventaris.";
            }
        } catch (Exception $ex) {
            $conn->rollback();
            $error = 'Gagal membatalkan pengajuan.';
        }
    } elseif ($action === 'handover' && $peminjamanId) {
        $conn->query("UPDATE peminjaman SET status = 'borrowed', diserahkan_at = NOW() WHERE id = $peminjamanId AND status = 'approved'");
        if ($conn->affected_rows > 0) {
            if (function_exists('logAktivitas')) {
                logAktivitas($conn, 'serah_terima', "Serah terima barang pengajuan #$peminjamanId");
            }
            $success = "Pengajuan #$peminjamanId: barang telah diserahterimakan (status: Sedang Dipinjam).";
        } else {
            $error = "Pengajuan #$peminjamanId tidak berstatus disetujui.";
        }
    }
}

// Filter + pencarian
$statusFilter = $_GET['status'] ?? 'pending';
$validStatuses = ['pending', 'approved', 'rejected', 'borrowed', 'returned', 'all'];
if (!in_array($statusFilter, $validStatuses)) $statusFilter = 'pending';
$q = trim($_GET['q'] ?? '');

$where = "WHERE 1=1";
$types = '';
$params = [];
if ($statusFilter !== 'all') {
    $where .= " AND p.status = ?";
    $types .= 's';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $like = '%' . $q . '%';
    $where .= " AND (CAST(p.id AS CHAR) = ? OR u.nama LIKE ? OR u.email LIKE ? OR p.keperluan LIKE ?
        OR EXISTS (SELECT 1 FROM peminjaman_detail d JOIN barang bb ON bb.id = d.barang_id
                   WHERE d.peminjaman_id = p.id AND bb.nama_barang LIKE ?))";
    $types .= 'sssss';
    array_push($params, ltrim($q, '#'), $like, $like, $like, $like);
}

$countStmt = $conn->prepare("SELECT COUNT(*) AS c FROM peminjaman p LEFT JOIN users u ON p.user_id = u.id $where");
if ($params) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = (int)$countStmt->get_result()->fetch_assoc()['c'];
$countStmt->close();
$pg = paginate($totalRows, 10);

$listStmt = $conn->prepare("
    SELECT p.*, u.nama as user_nama, u.email as user_email,
    GROUP_CONCAT(CONCAT(b.nama_barang, ' (', pd.jumlah, ')') SEPARATOR ', ') as barang_list
    FROM peminjaman p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN peminjaman_detail pd ON p.id = pd.peminjaman_id
    LEFT JOIN barang b ON pd.barang_id = b.id
    $where
    GROUP BY p.id
    ORDER BY p.created_at DESC
    LIMIT {$pg['perPage']} OFFSET {$pg['offset']}
");
if ($params) $listStmt->bind_param($types, ...$params);
$listStmt->execute();
$list = $listStmt->get_result();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-clipboard-list"></i> Verifikasi Pengajuan</h1>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= e($error) ?></div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= e($success) ?></div>
<?php endif; ?>

<!-- Filter Status -->
<div class="card mb-2">
    <div class="card-body">
        <form method="GET" class="filter-bar">
            <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
            <div class="search-field">
                <i class="fas fa-search"></i>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari ID, peminjam, email, barang, atau keperluan...">
            </div>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i> Cari</button>
            <?php if ($q !== ''): ?><a href="?status=<?= e($statusFilter) ?>" class="btn btn-outline btn-sm"><i class="fas fa-xmark"></i> Reset</a><?php endif; ?>
        </form>
        <div class="btn-group">
            <a href="?status=pending<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="btn <?= $statusFilter==='pending' ? 'btn-primary' : 'btn-outline' ?> btn-sm">
                <i class="fas fa-clock"></i> Pending
            </a>
            <a href="?status=approved<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="btn <?= $statusFilter==='approved' ? 'btn-primary' : 'btn-outline' ?> btn-sm">
                <i class="fas fa-check"></i> Approved
            </a>
            <a href="?status=borrowed<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="btn <?= $statusFilter==='borrowed' ? 'btn-primary' : 'btn-outline' ?> btn-sm">
                <i class="fas fa-hand-holding"></i> Borrowed
            </a>
            <a href="?status=returned<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="btn <?= $statusFilter==='returned' ? 'btn-primary' : 'btn-outline' ?> btn-sm">
                <i class="fas fa-undo"></i> Returned
            </a>
            <a href="?status=rejected<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="btn <?= $statusFilter==='rejected' ? 'btn-primary' : 'btn-outline' ?> btn-sm">
                <i class="fas fa-times"></i> Rejected
            </a>
            <a href="?status=all<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="btn <?= $statusFilter==='all' ? 'btn-primary' : 'btn-outline' ?> btn-sm">
                <i class="fas fa-list"></i> Semua
            </a>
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
                        <th>Peminjam</th>
                        <th>Barang Dipinjam</th>
                        <th>Tgl Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Keperluan</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $list->fetch_assoc()): ?>
                    <tr>
                        <td><strong>#<?= $row['id'] ?></strong></td>
                        <td>
                            <?= e($row['user_nama']) ?>
                            <br><small style="color:var(--secondary)"><?= e($row['user_email']) ?></small>
                        </td>
                        <td><?= e($row['barang_list'] ?: '-') ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_kembali_rencana'])) ?></td>
                        <td><?= e(mb_strimwidth($row['keperluan'], 0, 40, '...')) ?></td>
                        <td>
                            <span class="badge badge-<?= $row['status'] ?>"><?= statusLabel($row['status']) ?></span>
                            <?php if ($row['status'] === 'borrowed'): ?>
                                <br><?= tenggatChip($row['tanggal_kembali_rencana']) ?>
                            <?php endif; ?>
                            <?php if ($row['alasan_penolakan']): ?>
                                <br><small style="color:var(--danger)"><?= e($row['alasan_penolakan']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="btn-group">
                                <?php if ($row['status'] === 'pending'): ?>
                                    <form method="POST" style="display:inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="peminjaman_id" value="<?= $row['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-success" onclick="return confirm('Setujui pengajuan #<?= $row['id'] ?>?')">
                                            <i class="fas fa-check"></i> Setujui
                                        </button>
                                    </form>
                                    <button class="btn btn-sm btn-danger" onclick="showReject(<?= $row['id'] ?>, 'reject')">
                                        <i class="fas fa-times"></i> Tolak
                                    </button>
                                <?php elseif ($row['status'] === 'approved'): ?>
                                    <form method="POST" style="display:inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="handover">
                                        <input type="hidden" name="peminjaman_id" value="<?= $row['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-info" onclick="return confirm('Serah terima barang #<?= $row['id'] ?> ke peminjam?')">
                                            <i class="fas fa-handshake"></i> Serah Terima
                                        </button>
                                    </form>
                                    <button class="btn btn-sm btn-danger" onclick="showReject(<?= $row['id'] ?>, 'cancel_approved')">
                                        <i class="fas fa-ban"></i> Batal
                                    </button>
                                    <a href="../cetak.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-sm btn-outline" title="Cetak Surat Bukti">
                                        <i class="fas fa-print"></i>
                                    </a>
                                <?php elseif (in_array($row['status'], ['borrowed', 'returned'])): ?>
                                    <a href="../cetak.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-sm btn-outline" title="Cetak Surat Bukti">
                                        <i class="fas fa-print"></i> Cetak
                                    </a>
                                <?php else: ?>
                                    <span style="color:var(--gray)">-</span>
                                <?php endif; ?>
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
            <i class="fas fa-inbox"></i>
            <h3>Tidak ada data</h3>
            <p><?= $q !== '' ? 'Tidak ada pengajuan yang cocok dengan pencarian "' . e($q) . '"' : 'Belum ada pengajuan dengan status "' . e(statusLabel($statusFilter)) . '"' ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Reject / Cancel -->
<div class="modal-overlay" id="modalReject">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalRejectTitle"><i class="fas fa-times-circle"></i> Tolak Pengajuan</h3>
            <button class="modal-close">&times;</button>
        </div>
        <form method="POST">
            <?= csrf_field() ?>
            <div class="modal-body">
                <input type="hidden" name="action" id="reject-action" value="reject">
                <input type="hidden" name="peminjaman_id" id="reject-id">
                <div class="form-group">
                    <label id="reject-label">Alasan Penolakan</label>
                    <textarea name="alasan_penolakan" required placeholder="Jelaskan alasan..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline modal-cancel">Kembali</button>
                <button type="submit" class="btn btn-danger" id="reject-btn"><i class="fas fa-times"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
function showReject(id, action) {
    document.getElementById('reject-id').value = id;
    document.getElementById('reject-action').value = action || 'reject';
    if (action === 'cancel_approved') {
        document.getElementById('modalRejectTitle').innerHTML = '<i class="fas fa-ban"></i> Batalkan Peminjaman Disetujui';
        document.getElementById('reject-label').textContent = 'Alasan Pembatalan (stok akan dikembalikan)';
    } else {
        document.getElementById('modalRejectTitle').innerHTML = '<i class="fas fa-times-circle"></i> Tolak Pengajuan';
        document.getElementById('reject-label').textContent = 'Alasan Penolakan';
    }
    document.getElementById('modalReject').classList.add('active');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
