<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || isAdmin()) redirect('../auth/login.php');

// Filter
$search = trim($_GET['search'] ?? '');
$kategoriFilter = intval($_GET['kategori'] ?? 0);

$where = "WHERE 1=1";
$params = [];
$types = "";

if ($search) {
    $where .= " AND (b.nama_barang LIKE ? OR b.deskripsi LIKE ?)";
    $searchParam = "%$search%";
    $params[] = &$searchParam;
    $params[] = &$searchParam;
    $types .= "ss";
}
if ($kategoriFilter) {
    $where .= " AND b.kategori_id = ?";
    $params[] = &$kategoriFilter;
    $types .= "i";
}

$sql = "SELECT b.*, k.nama_kategori FROM barang b LEFT JOIN kategori k ON b.kategori_id = k.id $where ORDER BY b.nama_barang";

if ($params) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $barangList = $stmt->get_result();
} else {
    $barangList = $conn->query($sql);
}

$kategoris = $conn->query("SELECT * FROM kategori ORDER BY nama_kategori");

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-th-list"></i> Katalog Barang</h1>
    <a href="peminjaman.php" class="btn btn-primary">
        <i class="fas fa-hand-holding"></i> Buka Form Peminjaman
    </a>
</div>

<!-- Filter -->
<div class="card mb-2">
    <div class="card-body">
        <form method="GET" style="display:flex; gap:1rem; flex-wrap:wrap; align-items:flex-end;">
            <div class="form-group" style="margin-bottom:0; flex:1; min-width:200px;">
                <label><i class="fas fa-search"></i> Cari Barang</label>
                <input type="text" name="search" placeholder="Nama barang..." value="<?= e($search) ?>">
            </div>
            <div class="form-group" style="margin-bottom:0; min-width:180px;">
                <label><i class="fas fa-filter"></i> Kategori</label>
                <select name="kategori">
                    <option value="0">Semua Kategori</option>
                    <?php while ($kat = $kategoris->fetch_assoc()): ?>
                        <option value="<?= $kat['id'] ?>" <?= $kategoriFilter == $kat['id'] ? 'selected' : '' ?>><?= e($kat['nama_kategori']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filter</button>
            <?php if ($search || $kategoriFilter): ?>
                <a href="katalog.php" class="btn btn-outline"><i class="fas fa-rotate-left"></i> Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Catalog Grid -->
<?php if ($barangList->num_rows > 0): ?>
<div class="catalog-grid">
    <?php while ($barang = $barangList->fetch_assoc()): ?>
    <div class="catalog-card">
        <div class="catalog-img">
            <?php if ($barang['gambar']): ?>
                <img src="../uploads/<?= e($barang['gambar']) ?>" alt="<?= e($barang['nama_barang']) ?>">
            <?php else: ?>
                <i class="fas fa-box-open"></i>
            <?php endif; ?>
        </div>
        <div class="catalog-info">
            <h3><?= e($barang['nama_barang']) ?></h3>
            <p><?= e($barang['deskripsi'] ?: 'Tidak ada deskripsi') ?></p>
            <div class="catalog-meta">
                <span class="badge badge-<?= $barang['kondisi'] ?>"><?= ucfirst(str_replace('_', ' ', $barang['kondisi'])) ?></span>
                <span class="stock-info <?= $barang['stok_tersedia'] > 0 ? 'available' : 'empty' ?>">
                    <i class="fas fa-cubes"></i> Stok: <?= $barang['stok_tersedia'] ?>/<?= $barang['stok_total'] ?>
                </span>
            </div>
            <div class="mt-1">
                <small style="color:var(--secondary);"><i class="fas fa-tag"></i> <?= e($barang['nama_kategori'] ?: 'Tanpa Kategori') ?></small>
            </div>
            <?php if ($barang['stok_tersedia'] > 0): ?>
            <button type="button" class="btn btn-primary btn-full mt-2"
                data-action="add-to-cart"
                data-id="<?= $barang['id'] ?>"
                data-nama="<?= e($barang['nama_barang']) ?>"
                data-stok="<?= $barang['stok_tersedia'] ?>">
                <i class="fas fa-plus"></i> Tambah ke Peminjaman
            </button>
            <?php else: ?>
            <button class="btn btn-full mt-2" disabled style="background:var(--gray-light); color:var(--gray); cursor:not-allowed;">
                <i class="fas fa-ban"></i> Stok Habis
            </button>
            <?php endif; ?>
        </div>
    </div>
    <?php endwhile; ?>
</div>
<?php else: ?>
<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <i class="fas fa-search"></i>
            <h3>Barang tidak ditemukan</h3>
            <p>Coba ubah filter pencarian Anda</p>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
