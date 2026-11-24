<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || isAdmin()) redirect('../auth/login.php');

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = $_SESSION['user_id'];
    $tanggalPinjam = $_POST['tanggal_pinjam'] ?? '';
    $tanggalKembali = $_POST['tanggal_kembali_rencana'] ?? '';
    $keperluan = trim($_POST['keperluan'] ?? '');
    $barangIds = $_POST['barang_id'] ?? [];
    $jumlahs = $_POST['jumlah'] ?? [];

    if (empty($tanggalPinjam) || empty($tanggalKembali) || empty($keperluan)) {
        $error = 'Semua field wajib diisi.';
    } elseif (empty($barangIds)) {
        $error = 'Pilih minimal satu barang untuk dipinjam.';
    } elseif ($tanggalPinjam < date('Y-m-d')) {
        $error = 'Tanggal pinjam tidak boleh sebelum hari ini.';
    } elseif ($tanggalKembali <= $tanggalPinjam) {
        $error = 'Tanggal kembali harus setelah tanggal pinjam.';
    } else {
        // Validate stock
        $valid = true;
        for ($i = 0; $i < count($barangIds); $i++) {
            $bid = intval($barangIds[$i]);
            $qty = intval($jumlahs[$i]);
            $check = $conn->query("SELECT stok_tersedia, nama_barang FROM barang WHERE id = $bid")->fetch_assoc();
            if (!$check) {
                $error = 'Ada barang yang tidak ditemukan. Muat ulang halaman lalu coba lagi.';
                $valid = false;
                break;
            }
            if ($qty < 1 || $check['stok_tersedia'] < $qty) {
                $error = "Jumlah atau stok '{$check['nama_barang']}' tidak mencukupi.";
                $valid = false;
                break;
            }
        }

        if ($valid) {
            $conn->begin_transaction();
            try {
                // Insert peminjaman header
                $stmt = $conn->prepare("INSERT INTO peminjaman (user_id, tanggal_pinjam, tanggal_kembali_rencana, keperluan, status) VALUES (?, ?, ?, ?, 'pending')");
                $stmt->bind_param("isss", $userId, $tanggalPinjam, $tanggalKembali, $keperluan);
                $stmt->execute();
                $peminjamanId = $conn->insert_id;
                $stmt->close();

                // Insert details
                $stmtDetail = $conn->prepare("INSERT INTO peminjaman_detail (peminjaman_id, barang_id, jumlah) VALUES (?, ?, ?)");
                for ($i = 0; $i < count($barangIds); $i++) {
                    $bid = intval($barangIds[$i]);
                    $qty = intval($jumlahs[$i]);
                    $stmtDetail->bind_param("iii", $peminjamanId, $bid, $qty);
                    $stmtDetail->execute();
                }
                $stmtDetail->close();

                $conn->commit();
                logAktivitas($conn, 'pengajuan_baru', "Mengajukan peminjaman #$peminjamanId (" . count($barangIds) . " jenis barang)");
                $success = "Pengajuan peminjaman #$peminjamanId berhasil dibuat! Menunggu persetujuan admin.";
            } catch (Exception $ex) {
                $conn->rollback();
                $error = 'Terjadi kesalahan. Coba lagi.';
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
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($b = $barangList->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <strong><?= e($b['nama_barang']) ?></strong>
                                <br><small style="color:var(--secondary)"><?= e($b['nama_kategori']) ?></small>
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
                        <input type="date" id="tanggal_kembali_rencana" name="tanggal_kembali_rencana" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="keperluan"><i class="fas fa-info-circle"></i> Keperluan Peminjaman</label>
                    <textarea id="keperluan" name="keperluan" required placeholder="Jelaskan keperluan peminjaman barang..."></textarea>
                </div>

                <button type="submit" class="btn btn-primary btn-full" onclick="return cart.length > 0 || (toast('Pilih minimal satu barang!', 'warning'), false)">
                    <i class="fas fa-paper-plane"></i> Ajukan Peminjaman
                </button>
            </form>
        </div>
    </div>
</div>

<script>
<?php if ($success): ?>
clearCart();
<?php endif; ?>
document.querySelectorAll('.btn-add-cart').forEach(function (btn) {
    btn.addEventListener('click', function () {
        addToCart(btn.dataset.id, btn.dataset.nama, btn.dataset.stok);
    });
});
// Tanggal kembali minimal sehari setelah tanggal pinjam
(function () {
    var pinjam = document.getElementById('tanggal_pinjam');
    var kembali = document.getElementById('tanggal_kembali_rencana');
    if (!pinjam || !kembali) return;
    function sync() {
        pinjam.min = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
        if (!pinjam.value) return;
        var d = new Date(pinjam.value + 'T00:00:00');
        d.setDate(d.getDate() + 1);
        var min = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        kembali.min = min;
        if (kembali.value && kembali.value < min) kembali.value = min;
    }
    pinjam.addEventListener('change', sync);
    sync();
})();
</script>

<style>
@media (max-width: 768px) {
    div[style*="grid-template-columns: 1fr 1fr"] {
        grid-template-columns: 1fr !important;
    }
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
