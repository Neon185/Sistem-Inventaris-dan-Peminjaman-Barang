<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || !isAdmin()) redirect('../auth/login.php');

$error = '';
$success = '';
$kondisiOpsi = ['baik' => 'Baik', 'rusak_ringan' => 'Rusak ringan', 'rusak_berat' => 'Rusak berat'];

// ---------- Proses pengembalian ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $peminjamanId = intval($_POST['peminjaman_id'] ?? 0);

    if ($action === 'return' && $peminjamanId) {
        $catatan = trim($_POST['catatan_pengembalian'] ?? '');
        $kondisiInput = $_POST['kondisi'] ?? [];
        $tanggalKembali = date('Y-m-d');

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("UPDATE peminjaman SET status = 'returned', tanggal_kembali_aktual = ?, catatan_pengembalian = ? WHERE id = ? AND status = 'borrowed'");
            $stmt->bind_param("ssi", $tanggalKembali, $catatan, $peminjamanId);
            $stmt->execute();
            $diproses = $stmt->affected_rows > 0;
            $stmt->close();

            if (!$diproses) {
                $conn->rollback();
                $error = "Pengembalian #$peminjamanId sudah diproses sebelumnya.";
            } else {
                $rusak = [];
                $tidakDikembalikan = 0;
                $details = $conn->query("
                    SELECT pd.id, pd.barang_id, pd.jumlah, b.nama_barang
                    FROM peminjaman_detail pd JOIN barang b ON b.id = pd.barang_id
                    WHERE pd.peminjaman_id = $peminjamanId
                ");
                $updDetail = $conn->prepare("UPDATE peminjaman_detail SET kondisi_kembali = ? WHERE id = ?");
                $updStok = $conn->prepare("UPDATE barang SET stok_tersedia = stok_tersedia + ? WHERE id = ?");
                $updKondisi = $conn->prepare("
                    UPDATE barang SET kondisi = ?
                    WHERE id = ? AND FIELD(kondisi, 'baik', 'rusak_ringan', 'rusak_berat') < FIELD(?, 'baik', 'rusak_ringan', 'rusak_berat')
                ");
                while ($d = $details->fetch_assoc()) {
                    $kondisi = $kondisiInput[$d['id']] ?? 'baik';
                    if (!isset($kondisiOpsi[$kondisi])) $kondisi = 'baik';

                    $updDetail->bind_param('si', $kondisi, $d['id']);
                    $updDetail->execute();

                    // Unit rusak berat tidak dikembalikan ke stok tersedia
                    if ($kondisi !== 'rusak_berat') {
                        $updStok->bind_param('ii', $d['jumlah'], $d['barang_id']);
                        $updStok->execute();
                    } else {
                        $tidakDikembalikan++;
                    }
                    if ($kondisi !== 'baik') {
                        $updKondisi->bind_param('sis', $kondisi, $d['barang_id'], $kondisi);
                        $updKondisi->execute();
                        $rusak[] = $d['nama_barang'] . ' (' . strtolower($kondisiOpsi[$kondisi]) . ')';
                    }
                }
                $updDetail->close();
                $updStok->close();
                $updKondisi->close();

                $conn->commit();
                $detailLog = "Memproses pengembalian #$peminjamanId" . ($rusak ? '; kondisi tidak baik: ' . implode(', ', $rusak) : '');
                logAktivitas($conn, 'pengembalian', $detailLog);
                $success = "Pengembalian #$peminjamanId berhasil diproses. Stok ditambahkan kembali.";
                if ($rusak) {
                    $success .= ' Kondisi barang diperbarui: ' . implode(', ', $rusak) . '.';
                }
                if ($tidakDikembalikan) {
                    $success .= ' Unit rusak berat tidak dimasukkan ke stok tersedia; perbaiki lewat menu Barang bila sudah layak.';
                }
            }
        } catch (Exception $ex) {
            $conn->rollback();
            $error = 'Terjadi kesalahan saat memproses pengembalian.';
        }
    }
}

// ---------- Filter daftar dipinjam ----------
$q = trim($_GET['q'] ?? '');
$f = $_GET['f'] ?? 'all';
if (!in_array($f, ['all', 'late', 'soon'], true)) $f = 'all';

$where = "WHERE p.status = 'borrowed'";
$types = '';
$params = [];
if ($f === 'late') {
    $where .= " AND p.tanggal_kembali_rencana < CURDATE()";
} elseif ($f === 'soon') {
    $where .= " AND p.tanggal_kembali_rencana BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 2 DAY)";
}
if ($q !== '') {
    $like = '%' . $q . '%';
    $where .= " AND (CAST(p.id AS CHAR) = ? OR u.nama LIKE ? OR u.email LIKE ?
        OR EXISTS (SELECT 1 FROM peminjaman_detail d JOIN barang bb ON bb.id = d.barang_id
                   WHERE d.peminjaman_id = p.id AND bb.nama_barang LIKE ?))";
    $types .= 'ssss';
    array_push($params, ltrim($q, '#'), $like, $like, $like);
}

$countStmt = $conn->prepare("SELECT COUNT(*) AS c FROM peminjaman p LEFT JOIN users u ON p.user_id = u.id $where");
if ($params) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$pg = paginate((int)$countStmt->get_result()->fetch_assoc()['c'], 8);
$countStmt->close();

$listStmt = $conn->prepare("
    SELECT p.*, u.nama as user_nama, u.email as user_email,
    GROUP_CONCAT(CONCAT(b.nama_barang, ' (', pd.jumlah, ')') SEPARATOR ', ') as barang_list
    FROM peminjaman p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN peminjaman_detail pd ON p.id = pd.peminjaman_id
    LEFT JOIN barang b ON pd.barang_id = b.id
    $where
    GROUP BY p.id
    ORDER BY p.tanggal_kembali_rencana ASC, p.id ASC
    LIMIT {$pg['perPage']} OFFSET {$pg['offset']}
");
if ($params) $listStmt->bind_param($types, ...$params);
$listStmt->execute();
$borrowedRows = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$listStmt->close();

// Item per peminjaman (untuk form kondisi saat pengembalian)
$itemsByLoan = [];
if ($borrowedRows) {
    $ids = implode(',', array_map('intval', array_column($borrowedRows, 'id')));
    $resItems = $conn->query("
        SELECT pd.id, pd.peminjaman_id, pd.jumlah, b.nama_barang
        FROM peminjaman_detail pd JOIN barang b ON b.id = pd.barang_id
        WHERE pd.peminjaman_id IN ($ids)
    ");
    while ($it = $resItems->fetch_assoc()) {
        $itemsByLoan[$it['peminjaman_id']][] = ['id' => (int)$it['id'], 'nama' => $it['nama_barang'], 'jumlah' => (int)$it['jumlah']];
    }
}

// Ringkasan angka
$cntLate = (int)$conn->query("SELECT COUNT(*) c FROM peminjaman WHERE status='borrowed' AND tanggal_kembali_rencana < CURDATE()")->fetch_assoc()['c'];
$cntSoon = (int)$conn->query("SELECT COUNT(*) c FROM peminjaman WHERE status='borrowed' AND tanggal_kembali_rencana BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 2 DAY)")->fetch_assoc()['c'];
$cntAll = (int)$conn->query("SELECT COUNT(*) c FROM peminjaman WHERE status='borrowed'")->fetch_assoc()['c'];

// Pengembalian terbaru
$returnedList = $conn->query("
    SELECT p.*, u.nama as user_nama,
    GROUP_CONCAT(CONCAT(b.nama_barang, ' (', pd.jumlah, ')') SEPARATOR ', ') as barang_list,
    GROUP_CONCAT(CASE WHEN pd.kondisi_kembali IS NOT NULL AND pd.kondisi_kembali <> 'baik'
        THEN CONCAT(b.nama_barang, ' - ', REPLACE(pd.kondisi_kembali, '_', ' ')) END SEPARATOR ', ') as kerusakan
    FROM peminjaman p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN peminjaman_detail pd ON p.id = pd.peminjaman_id
    LEFT JOIN barang b ON pd.barang_id = b.id
    WHERE p.status = 'returned'
    GROUP BY p.id
    ORDER BY p.tanggal_kembali_aktual DESC, p.id DESC
    LIMIT 10
");

require_once __DIR__ . '/../includes/header.php';

$filterUrl = function ($ff) use ($q) {
    return '?f=' . $ff . ($q !== '' ? '&q=' . urlencode($q) : '');
};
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

<!-- Barang sedang dipinjam -->
<div class="card mb-2">
    <div class="card-header">
        <h3><i class="fas fa-hand-holding"></i> Barang Sedang Dipinjam</h3>
    </div>
    <div class="card-body">
        <form method="GET" class="filter-bar">
            <input type="hidden" name="f" value="<?= e($f) ?>">
            <div class="search-field">
                <i class="fas fa-search"></i>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari ID, peminjam, email, atau barang...">
            </div>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i> Cari</button>
            <?php if ($q !== ''): ?><a href="?f=<?= e($f) ?>" class="btn btn-outline btn-sm"><i class="fas fa-xmark"></i> Reset</a><?php endif; ?>
        </form>
        <div class="btn-group mb-2">
            <a href="<?= e($filterUrl('all')) ?>" class="btn btn-sm <?= $f === 'all' ? 'btn-primary' : 'btn-outline' ?>">Semua (<?= $cntAll ?>)</a>
            <a href="<?= e($filterUrl('late')) ?>" class="btn btn-sm <?= $f === 'late' ? 'btn-primary' : 'btn-outline' ?>"><i class="fas fa-triangle-exclamation"></i> Terlambat (<?= $cntLate ?>)</a>
            <a href="<?= e($filterUrl('soon')) ?>" class="btn btn-sm <?= $f === 'soon' ? 'btn-primary' : 'btn-outline' ?>"><i class="fas fa-hourglass-half"></i> Jatuh tempo &le; 2 hari (<?= $cntSoon ?>)</a>
        </div>

        <?php if ($borrowedRows): ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Tgl Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Tenggat</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($borrowedRows as $row):
                        $isOverdue = sisaHari($row['tanggal_kembali_rencana']) < 0;
                    ?>
                    <tr class="<?= $isOverdue ? 'row-late' : '' ?>">
                        <td><strong><?= $row['id'] ?></strong></td>
                        <td>
                            <?= e($row['user_nama']) ?>
                            <br><small style="color:var(--secondary)"><?= e($row['user_email']) ?></small>
                        </td>
                        <td><?= e($row['barang_list'] ?: '-') ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_kembali_rencana'])) ?></td>
                        <td><?= tenggatChip($row['tanggal_kembali_rencana']) ?></td>
                        <td>
                            <button type="button" class="btn btn-sm btn-success btn-return"
                                data-id="<?= (int)$row['id'] ?>"
                                data-user="<?= e($row['user_nama']) ?>"
                                data-items="<?= e(json_encode($itemsByLoan[$row['id']] ?? [], JSON_UNESCAPED_UNICODE)) ?>">
                                <i class="fas fa-undo"></i> Kembalikan
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= renderPager($pg) ?>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-check-circle"></i>
            <h3><?= ($q !== '' || $f !== 'all') ? 'Tidak ada data yang cocok' : 'Tidak ada barang yang sedang dipinjam' ?></h3>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Pengembalian terbaru -->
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
                        <th>Rencana Kembali</th>
                        <th>Kembali Aktual</th>
                        <th>Kondisi</th>
                        <th>Catatan</th><th>Cetak</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $returnedList->fetch_assoc()):
                        $telat = 0;
                        if ($row['tanggal_kembali_aktual']) {
                            $telat = (int)((strtotime($row['tanggal_kembali_aktual']) - strtotime($row['tanggal_kembali_rencana'])) / 86400);
                        }
                    ?>
                    <tr>
                        <td><?= $row['id'] ?></td>
                        <td><?= e($row['user_nama']) ?></td>
                        <td><?= e($row['barang_list'] ?: '-') ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_kembali_rencana'])) ?></td>
                        <td>
                            <?= $row['tanggal_kembali_aktual'] ? date('d/m/Y', strtotime($row['tanggal_kembali_aktual'])) : '-' ?>
                            <?php if ($telat > 0): ?><br><span class="due-chip due-late"><i class="fas fa-triangle-exclamation"></i> Telat <?= $telat ?> hari</span><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($row['kerusakan']): ?>
                                <span class="badge badge-rusak_ringan"><?= e($row['kerusakan']) ?></span>
                            <?php else: ?>
                                <span class="badge badge-baik">Baik</span>
                            <?php endif; ?>
                        </td>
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

<!-- Modal pengembalian -->
<div class="modal-overlay" id="modalReturn">
    <div class="modal">
        <div class="modal-header">
            <h3><i class="fas fa-undo"></i> Proses Pengembalian</h3>
            <button type="button" class="modal-close">&times;</button>
        </div>
        <form method="POST">
            <?= csrf_field() ?>
            <div class="modal-body">
                <input type="hidden" name="action" value="return">
                <input type="hidden" name="peminjaman_id" id="return-id">

                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> Memproses pengembalian dari <strong id="return-user"></strong>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-clipboard-check"></i> Kondisi Barang Saat Dikembalikan</label>
                    <div id="return-items" class="return-items"></div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-sticky-note"></i> Catatan Pengembalian</label>
                    <textarea name="catatan_pengembalian" placeholder="Catatan tambahan (opsional)..."></textarea>
                </div>

                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i> Stok otomatis ditambahkan kembali, kecuali unit yang dinyatakan <strong>rusak berat</strong>. Kondisi barang di katalog ikut diperbarui jika ada yang rusak.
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
document.querySelectorAll('.btn-return').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('return-id').value = btn.dataset.id;
        document.getElementById('return-user').textContent = btn.dataset.user;
        var items = [];
        try { items = JSON.parse(btn.dataset.items || '[]'); } catch (e) {}
        var box = document.getElementById('return-items');
        box.innerHTML = '';
        items.forEach(function (it) {
            var row = document.createElement('div');
            row.className = 'return-item';
            var name = document.createElement('span');
            name.textContent = it.nama + ' (' + it.jumlah + ')';
            var sel = document.createElement('select');
            sel.name = 'kondisi[' + it.id + ']';
            [['baik', 'Baik'], ['rusak_ringan', 'Rusak ringan'], ['rusak_berat', 'Rusak berat']].forEach(function (o) {
                var opt = document.createElement('option');
                opt.value = o[0];
                opt.textContent = o[1];
                sel.appendChild(opt);
            });
            row.appendChild(name);
            row.appendChild(sel);
            box.appendChild(row);
        });
        document.getElementById('modalReturn').classList.add('active');
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
