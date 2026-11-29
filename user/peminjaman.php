<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || isAdmin()) redirect('../auth/login.php');

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $userId = (int)$_SESSION['user_id'];
    $tanggalPinjam = $_POST['tanggal_pinjam'] ?? '';
    $tanggalKembali = $_POST['tanggal_kembali_rencana'] ?? '';
    $keperluan = trim($_POST['keperluan'] ?? '');
    $rawBarangIds = $_POST['barang_id'] ?? [];
    $rawJumlahs = $_POST['jumlah'] ?? [];

    if (empty($tanggalPinjam) || empty($tanggalKembali) || empty($keperluan)) {
        $error = 'Semua field (tanggal pinjam, rencana kembali, keperluan) wajib diisi.';
    } elseif (empty($rawBarangIds) || !is_array($rawBarangIds)) {
        $error = 'Pilih minimal satu barang untuk diajukan peminjamannya.';
    } elseif ($tanggalPinjam < date('Y-m-d')) {
        $error = 'Tanggal pinjam tidak boleh sebelum hari ini.';
    } elseif ($tanggalKembali < $tanggalPinjam) {
        $error = 'Tanggal kembali tidak boleh lebih awal dari tanggal pinjam.';
    } else {
        // Consolidate and validate items
        $requestedItems = [];
        for ($i = 0; $i < count($rawBarangIds); $i++) {
            $bid = intval($rawBarangIds[$i] ?? 0);
            $qty = intval($rawJumlahs[$i] ?? 0);
            if ($bid <= 0 || $qty <= 0) {
                $error = 'Jumlah unit barang yang dipinjam harus minimal 1.';
                break;
            }
            if (!isset($requestedItems[$bid])) {
                $requestedItems[$bid] = 0;
            }
            $requestedItems[$bid] += $qty;
        }

        if (!$error && empty($requestedItems)) {
            $error = 'Pilih minimal satu barang.';
        }

        if (!$error) {
            $conn->begin_transaction();
            try {
                // Validate stock against current database
                foreach ($requestedItems as $bid => $qty) {
                    $stmtCheck = $conn->prepare("SELECT stok_tersedia, nama_barang FROM barang WHERE id = ? FOR UPDATE");
                    $stmtCheck->bind_param("i", $bid);
                    $stmtCheck->execute();
                    $check = $stmtCheck->get_result()->fetch_assoc();
                    $stmtCheck->close();

                    if (!$check) {
                        $error = "Data barang #$bid tidak ditemukan.";
                        break;
                    }
                    if ($check['stok_tersedia'] < $qty) {
                        $error = "Stok '{$check['nama_barang']}' tidak mencukupi (Tersedia: {$check['stok_tersedia']}, Diajukan: $qty).";
                        break;
                    }
                }

                if (!$error) {
                    // Insert peminjaman header
                    $stmt = $conn->prepare("INSERT INTO peminjaman (user_id, tanggal_pinjam, tanggal_kembali_rencana, keperluan, status) VALUES (?, ?, ?, ?, 'pending')");
                    $stmt->bind_param("isss", $userId, $tanggalPinjam, $tanggalKembali, $keperluan);
                    $stmt->execute();
                    $peminjamanId = $conn->insert_id;
                    $stmt->close();

                    // Insert details
                    $stmtDetail = $conn->prepare("INSERT INTO peminjaman_detail (peminjaman_id, barang_id, jumlah) VALUES (?, ?, ?)");
                    foreach ($requestedItems as $bid => $qty) {
                        $stmtDetail->bind_param("iii", $peminjamanId, $bid, $qty);
                        $stmtDetail->execute();
                    }
                    $stmtDetail->close();

                    $conn->commit();
                    if (function_exists('logAktivitas')) {
                        logAktivitas($conn, 'pengajuan_baru', "Mengajukan peminjaman #$peminjamanId (" . count($requestedItems) . " jenis barang)");
                    }
                    $success = "Pengajuan peminjaman #$peminjamanId berhasil dibuat! Menunggu verifikasi dan persetujuan petugas.";
                } else {
                    $conn->rollback();
                }
            } catch (Exception $ex) {
                $conn->rollback();
                $error = 'Terjadi kesalahan sistem saat membuat pengajuan: ' . $ex->getMessage();
            }
        }
    }
}

// Get available items
$barangList = $conn->query("SELECT b.*, k.nama_kategori FROM barang b LEFT JOIN kategori k ON b.kategori_id = k.id WHERE b.stok_tersedia > 0 ORDER BY b.nama_barang");

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-hand-holding"></i> Ajukan Peminjaman</h1>
    <a href="katalog.php" class="btn btn-outline"><i class="fas fa-th-list"></i> Lihat Katalog</a>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= e($error) ?></div>
<?php endif; ?>

<?php if ($success): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= e($success) ?></div>
<?php endif; ?>

<div style="display:grid; grid-template-columns: 1fr 1fr; gap:1.5rem;">
    <!-- Pilih Barang -->
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-box"></i> Pilih Barang</h3>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Barang</th>
                            <th>Stok</th>
                            <th>Kondisi</th>
                            <th>Pilih</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($b = $barangList->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <strong><?= e($b['nama_barang']) ?></strong>
                                <br><small style="color:var(--secondary)"><?= e($b['nama_kategori'] ?: 'Tanpa Kategori') ?></small>
                            </td>
                            <td><span class="stock-info available"><?= $b['stok_tersedia'] ?></span></td>
                            <td><span class="badge badge-<?= $b['kondisi'] ?>"><?= ucfirst(str_replace('_', ' ', $b['kondisi'])) ?></span></td>
                            <td>
                                <button type="button" class="btn btn-sm btn-primary btn-add-cart" aria-label="Tambah ke keranjang"
                                    data-id="<?= (int)$b['id'] ?>" data-nama="<?= e($b['nama_barang']) ?>" data-stok="<?= (int)$b['stok_tersedia'] ?>">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Form Peminjaman -->
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-clipboard-list"></i> Form Peminjaman</h3>
            <span class="badge badge-pending" id="cart-count">0</span>
        </div>
        <div class="card-body">
            <form method="POST" id="form-peminjaman">
                <?= csrf_field() ?>
                <div id="cart-items">
                    <div class="empty-state">
                        <i class="fas fa-shopping-cart"></i>
                        <p>Belum ada barang dipilih</p>
                    </div>
                </div>
                <div id="cart-hidden-inputs"></div>

                <hr style="margin: 1.5rem 0; border: none; border-top: 1px solid var(--border);">

                <div class="form-row">
                    <div class="form-group">
                        <label for="tanggal_pinjam"><i class="fas fa-calendar"></i> Tanggal Pinjam</label>
                        <input type="date" id="tanggal_pinjam" name="tanggal_pinjam" required value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="form-group">
                        <label for="tanggal_kembali_rencana"><i class="fas fa-calendar-check"></i> Rencana Kembali</label>
                        <input type="date" id="tanggal_kembali_rencana" name="tanggal_kembali_rencana" required value="<?= date('Y-m-d', strtotime('+3 days')) ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="keperluan"><i class="fas fa-info-circle"></i> Keperluan Peminjaman</label>
                    <textarea id="keperluan" name="keperluan" required placeholder="Jelaskan keperluan dan lokasi peminjaman barang..."></textarea>
                </div>

                <button type="submit" class="btn btn-primary btn-full" onclick="return (typeof cart !== 'undefined' && cart.length > 0) || (alert('Pilih minimal satu barang di tabel sebelah kiri!'), false)">
                    <i class="fas fa-paper-plane"></i> Ajukan Peminjaman
                </button>
            </form>
        </div>
    </div>
</div>

<style>
@media (max-width: 768px) {
    div[style*="grid-template-columns: 1fr 1fr"] {
        grid-template-columns: 1fr !important;
    }
}
</style>

<script>
// Delegasi klik tombol + untuk menambah barang ke keranjang
document.addEventListener('DOMContentLoaded', function() {
    var table = document.querySelector('.table-responsive');
    if (table) {
        table.addEventListener('click', function(e) {
            var btn = e.target.closest('.btn-add-cart');
            if (btn) {
                addToCart(btn.dataset.id, btn.dataset.nama, btn.dataset.stok);
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
