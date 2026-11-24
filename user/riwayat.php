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
        if (function_exists('logAktivitas')) {
            logAktivitas($conn, 'pengajuan_batal', "Membatalkan pengajuan #$pId");
        }
        flash('success', "Pengajuan #$pId berhasil dibatalkan.");
    } else {
        flash('error', "Gagal membatalkan pengajuan #$pId (hanya pengajuan pending yang dapat dibatalkan).");
    }
    $stmt->close();
    redirect('riwayat.php');
}

$statusFilter = $_GET['status'] ?? '';
$validStatus = ['pending', 'approved', 'borrowed', 'returned', 'rejected'];
if (!in_array($statusFilter, $validStatus, true)) $statusFilter = '';
$q = trim($_GET['q'] ?? '');

$where = "WHERE p.user_id = ?";
$types = 'i';
$params = [$userId];
if ($statusFilter !== '') {
    $where .= " AND p.status = ?";
    $types .= 's';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $like = '%' . $q . '%';
    $where .= " AND (CAST(p.id AS CHAR) = ? OR p.keperluan LIKE ?
        OR EXISTS (SELECT 1 FROM peminjaman_detail d JOIN barang bb ON bb.id = d.barang_id
                   WHERE d.peminjaman_id = p.id AND bb.nama_barang LIKE ?))";
    $types .= 'sss';
    array_push($params, ltrim($q, '#'), $like, $like);
}

$countStmt = $conn->prepare("SELECT COUNT(*) AS c FROM peminjaman p $where");
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$pg = paginate((int)$countStmt->get_result()->fetch_assoc()['c'], 6);
$countStmt->close();

$listStmt = $conn->prepare("
    SELECT p.*, GROUP_CONCAT(CONCAT(b.nama_barang, ' (', pd.jumlah, ')') ORDER BY b.nama_barang SEPARATOR '||') as barang_list
    FROM peminjaman p
    LEFT JOIN peminjaman_detail pd ON p.id = pd.peminjaman_id
    LEFT JOIN barang b ON pd.barang_id = b.id
    $where
    GROUP BY p.id
    ORDER BY p.created_at DESC, p.id DESC
    LIMIT {$pg['perPage']} OFFSET {$pg['offset']}
");
$listStmt->bind_param($types, ...$params);
$listStmt->execute();
$rows = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$listStmt->close();

function fmtWaktu($dt, $withTime = true) {
    if (!$dt) return null;
    return date($withTime ? 'd/m/Y H:i' : 'd/m/Y', strtotime($dt));
}

// Langkah timeline untuk satu peminjaman
function langkahTimeline($row) {
    $created = fmtWaktu($row['created_at']);
    if ($row['status'] === 'rejected') {
        return [
            ['Diajukan', $created, 'done', 'fa-paper-plane'],
            ['Ditolak', null, 'fail', 'fa-xmark'],
        ];
    }
    $idx = ['pending' => 0, 'approved' => 1, 'borrowed' => 2, 'returned' => 3][$row['status']] ?? 0;
    $labels = [
        ['Diajukan',      $created,                                  'fa-paper-plane'],
        ['Disetujui',     fmtWaktu($row['disetujui_at']),            'fa-check'],
        ['Dipinjam',      fmtWaktu($row['diserahkan_at']),           'fa-hand-holding'],
        ['Dikembalikan',  fmtWaktu($row['tanggal_kembali_aktual'], false), 'fa-box-archive'],
    ];
    $out = [];
    foreach ($labels as $i => $l) {
        $state = $i < $idx ? 'done' : ($i === $idx ? ($idx === 3 ? 'done' : 'current') : 'todo');
        $out[] = [$l[0], $state === 'todo' ? null : $l[1], $state, $l[2]];
    }
    return $out;
}

$filterUrl = function ($st) use ($q) {
    $params = [];
    if ($st !== '') $params['status'] = $st;
    if ($q !== '') $params['q'] = $q;
    return 'riwayat.php' . ($params ? '?' . http_build_query($params) : '');
};

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-history"></i> Riwayat Peminjaman</h1>
    <a href="peminjaman.php" class="btn btn-primary"><i class="fas fa-plus"></i> Pinjam Barang</a>
</div>

<?php if ($msg = flash('success')): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= e($msg) ?></div>
<?php endif; ?>
<?php if ($msg = flash('error')): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= e($msg) ?></div>
<?php endif; ?>

<div class="card mb-2">
    <div class="card-body">
        <form method="GET" class="filter-bar">
            <?php if ($statusFilter !== ''): ?><input type="hidden" name="status" value="<?= e($statusFilter) ?>"><?php endif; ?>
            <div class="search-field">
                <i class="fas fa-search"></i>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari ID, nama barang, atau keperluan...">
            </div>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i> Cari</button>
            <?php if ($q !== ''): ?><a href="riwayat.php<?= $statusFilter ? '?status=' . e($statusFilter) : '' ?>" class="btn btn-outline btn-sm"><i class="fas fa-xmark"></i> Reset</a><?php endif; ?>
        </form>
        <div class="btn-group">
            <a href="<?= e($filterUrl('')) ?>" class="btn <?= $statusFilter === '' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Semua</a>
            <?php foreach ($validStatus as $st): ?>
                <a href="<?= e($filterUrl($st)) ?>" class="btn <?= $statusFilter === $st ? 'btn-primary' : 'btn-outline' ?> btn-sm"><?= e(statusLabel($st)) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php if ($rows): ?>
<div class="loan-list">
    <?php foreach ($rows as $row):
        $items = $row['barang_list'] ? explode('||', $row['barang_list']) : [];
        $langkah = langkahTimeline($row);
    ?>
    <article class="loan-card">
        <header class="loan-head">
            <div>
                <strong>Peminjaman #<?= (int)$row['id'] ?></strong>
                <small>Diajukan <?= e(fmtWaktu($row['created_at'])) ?></small>
            </div>
            <div class="loan-head-right">
                <?php if ($row['status'] === 'borrowed'): ?><?= tenggatChip($row['tanggal_kembali_rencana']) ?><?php endif; ?>
                <span class="badge badge-<?= e($row['status']) ?>"><?= e(statusLabel($row['status'])) ?></span>
            </div>
        </header>

        <ol class="stepper" aria-label="Status peminjaman">
            <?php foreach ($langkah as $step): ?>
            <li class="step step-<?= $step[2] ?>">
                <span class="step-dot"><i class="fas <?= e($step[3]) ?>"></i></span>
                <span class="step-label"><?= e($step[0]) ?></span>
                <small><?= $step[1] ? e($step[1]) : '&nbsp;' ?></small>
            </li>
            <?php endforeach; ?>
        </ol>

        <?php if ($row['status'] === 'rejected' && $row['alasan_penolakan']): ?>
            <div class="loan-note loan-note-danger"><i class="fas fa-circle-info"></i> <span><strong>Alasan penolakan:</strong> <?= e($row['alasan_penolakan']) ?></span></div>
        <?php endif; ?>
        <?php if ($row['status'] === 'returned' && $row['catatan_pengembalian']): ?>
            <div class="loan-note"><i class="fas fa-sticky-note"></i> <span><strong>Catatan pengembalian:</strong> <?= e($row['catatan_pengembalian']) ?></span></div>
        <?php endif; ?>

        <dl class="loan-meta">
            <div><dt>Barang</dt><dd><?php foreach ($items as $it): ?><span class="item-chip"><?= e($it) ?></span><?php endforeach; ?><?= $items ? '' : '-' ?></dd></div>
            <div><dt>Tanggal pinjam</dt><dd><?= e(fmtWaktu($row['tanggal_pinjam'], false)) ?></dd></div>
            <div><dt>Rencana kembali</dt><dd><?= e(fmtWaktu($row['tanggal_kembali_rencana'], false)) ?></dd></div>
            <div><dt>Keperluan</dt><dd><?= e($row['keperluan']) ?></dd></div>
        </dl>

        <div style="display:flex; justify-content:flex-end; gap:0.5rem; margin-top:1rem; padding-top:0.75rem; border-top:1px solid var(--border);">
            <?php if ($row['status'] === 'pending'): ?>
                <form method="POST" style="display:inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="peminjaman_id" value="<?= $row['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Batalkan pengajuan peminjaman #<?= $row['id'] ?>?')">
                        <i class="fas fa-trash"></i> Batalkan Pengajuan
                    </button>
                </form>
            <?php endif; ?>
            <?php if (in_array($row['status'], ['approved', 'borrowed', 'returned'])): ?>
                <a href="../cetak.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-sm btn-outline">
                    <i class="fas fa-print"></i> Cetak Bukti Peminjaman
                </a>
            <?php endif; ?>
        </div>
    </article>
    <?php endforeach; ?>
</div>
<?= renderPager($pg) ?>
<?php else: ?>
<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <h3>Tidak ada data</h3>
            <p><?= ($statusFilter || $q !== '') ? 'Tidak ada peminjaman yang cocok dengan filter' : 'Belum ada riwayat peminjaman. Mulai dari katalog barang.' ?></p>
            <a href="katalog.php" class="btn btn-primary mt-2"><i class="fas fa-table-cells-large"></i> Lihat Katalog</a>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
