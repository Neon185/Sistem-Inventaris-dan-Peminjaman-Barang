<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || isAdmin()) redirect('../auth/login.php');

$userId = (int)$_SESSION['user_id'];

// ---------- Statistik milik user ----------
$totalPinjam = $conn->query("SELECT COUNT(*) as c FROM peminjaman WHERE user_id = $userId")->fetch_assoc()['c'];
$pending     = $conn->query("SELECT COUNT(*) as c FROM peminjaman WHERE user_id = $userId AND status = 'pending'")->fetch_assoc()['c'];
$borrowed    = $conn->query("SELECT COUNT(*) as c FROM peminjaman WHERE user_id = $userId AND status = 'borrowed'")->fetch_assoc()['c'];
$returned    = $conn->query("SELECT COUNT(*) as c FROM peminjaman WHERE user_id = $userId AND status = 'returned'")->fetch_assoc()['c'];

// Peminjaman yang sudah lewat batas kembali
$overdue = $conn->query("
    SELECT COUNT(*) as c FROM peminjaman
    WHERE user_id = $userId AND status = 'borrowed' AND tanggal_kembali_rencana < CURDATE()
")->fetch_assoc()['c'];

// Peminjaman yang segera jatuh tempo (hari ini sampai 2 hari lagi)
$dueSoon = $conn->query("
    SELECT p.id, p.tanggal_kembali_rencana,
    GROUP_CONCAT(b.nama_barang SEPARATOR ', ') AS barang_list
    FROM peminjaman p
    LEFT JOIN peminjaman_detail pd ON p.id = pd.peminjaman_id
    LEFT JOIN barang b ON pd.barang_id = b.id
    WHERE p.user_id = $userId AND p.status = 'borrowed'
      AND p.tanggal_kembali_rencana BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 2 DAY)
    GROUP BY p.id
    ORDER BY p.tanggal_kembali_rencana ASC
");

// ---------- Diagram: barang paling sering dipinjam (semua pengguna) ----------
$topItems = topBarang($conn, 6);

// ---------- Transaksi terbaru ----------
$recent = $conn->query("
    SELECT p.*, GROUP_CONCAT(b.nama_barang SEPARATOR ', ') as barang_list
    FROM peminjaman p
    LEFT JOIN peminjaman_detail pd ON p.id = pd.peminjaman_id
    LEFT JOIN barang b ON pd.barang_id = b.id
    WHERE p.user_id = $userId
    GROUP BY p.id
    ORDER BY p.created_at DESC
    LIMIT 5
");

$namaDepan = explode(' ', trim($_SESSION['nama']))[0];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Hero -->
<section class="hero">
    <div>
        <div class="hero-eyebrow">Selamat datang kembali</div>
        <h1>Halo, <?= e($namaDepan) ?>!</h1>
        <p>
            <?php if ($borrowed > 0): ?>
                Kamu sedang meminjam <strong><?= $borrowed ?></strong> transaksi. Jangan lupa kembalikan tepat waktu ya.
            <?php else: ?>
                Mau pinjam barang apa hari ini? Lihat katalog dan ajukan peminjaman dalam beberapa klik.
            <?php endif; ?>
        </p>
    </div>
    <div class="hero-actions">
        <a href="peminjaman.php" class="btn btn-light"><i class="fas fa-plus"></i> Pinjam Barang</a>
        <a href="katalog.php" class="btn btn-ghost"><i class="fas fa-table-cells-large"></i> Lihat Katalog</a>
    </div>
</section>

<?php if ($overdue > 0): ?>
<div class="alert alert-danger">
    <i class="fas fa-triangle-exclamation"></i>
    Ada <strong><?= $overdue ?></strong> peminjaman yang sudah melewati batas pengembalian. Segera kembalikan barangnya.
</div>
<?php endif; ?>

<?php while ($d = $dueSoon->fetch_assoc()): ?>
<div class="alert alert-warning">
    <i class="fas fa-hourglass-half"></i>
    <span>Peminjaman <strong>#<?= (int)$d['id'] ?></strong> (<?= e($d['barang_list'] ?: '-') ?>) harus dikembalikan <?= tenggatChip($d['tanggal_kembali_rencana']) ?></span>
</div>
<?php endwhile; ?>

<!-- Statistik -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon blue"><i class="fas fa-clipboard-list"></i></div>
        <div class="stat-info"><h3><?= $totalPinjam ?></h3><p>Total Peminjaman</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon yellow"><i class="fas fa-clock"></i></div>
        <div class="stat-info"><h3><?= $pending ?></h3><p>Menunggu Persetujuan</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon cyan"><i class="fas fa-hand-holding"></i></div>
        <div class="stat-info"><h3><?= $borrowed ?></h3><p>Sedang Dipinjam</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><i class="fas fa-check-circle"></i></div>
        <div class="stat-info"><h3><?= $returned ?></h3><p>Dikembalikan</p></div>
    </div>
</div>

<!-- Diagram + akses cepat -->
<div class="dash-grid">
    <div class="card">
        <div class="card-header">
            <div>
                <h3><i class="fas fa-ranking-star"></i> Barang Paling Sering Dipinjam</h3>
                <div class="card-title-sub">Barang favorit dari semua peminjam</div>
            </div>
        </div>
        <div class="card-body">
            <?php if (count($topItems) > 0): ?>
                <div class="chart-box"><canvas id="chartTopBarang"></canvas></div>
                <div class="chart-fallback" id="fallbackTop">
                    <ul class="rank-list" style="text-align:left">
                        <?php $maxTop = max(array_column($topItems, 'total')); ?>
                        <?php foreach ($topItems as $t): ?>
                        <li class="rank-item">
                            <div class="rank-top"><span><?= e($t['nama']) ?></span><small><?= $t['total'] ?> unit</small></div>
                            <div class="progress"><span style="width: <?= round($t['total'] / $maxTop * 100) ?>%"></span></div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-chart-simple"></i>
                    <h3>Belum ada data peminjaman</h3>
                    <p>Jadilah yang pertama meminjam barang</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-bolt"></i> Akses Cepat</h3>
        </div>
        <div class="card-body">
            <div class="quick-links">
                <a href="katalog.php" class="quick-link">
                    <i class="fas fa-table-cells-large"></i>
                    <span>Katalog Barang<small>Cari dan lihat stok tersedia</small></span>
                </a>
                <a href="peminjaman.php" class="quick-link">
                    <i class="fas fa-hand-holding"></i>
                    <span>Ajukan Peminjaman<small>Pilih barang dan tanggal</small></span>
                </a>
                <a href="riwayat.php" class="quick-link">
                    <i class="fas fa-clock-rotate-left"></i>
                    <span>Riwayat Saya<small>Pantau status pengajuan</small></span>
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Transaksi terbaru -->
<div class="card">
    <div class="card-header">
        <h3><i class="fas fa-history"></i> Transaksi Terbaru</h3>
        <a href="riwayat.php" class="btn btn-sm btn-outline">Lihat Semua</a>
    </div>
    <div class="card-body" style="padding:0">
        <?php if ($recent->num_rows > 0): ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Barang</th>
                        <th>Tgl Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $recent->fetch_assoc()): ?>
                    <tr>
                        <td><?= $row['id'] ?></td>
                        <td><?= e($row['barang_list'] ?: '-') ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_kembali_rencana'])) ?></td>
                        <td>
                            <span class="badge badge-<?= e($row['status']) ?>"><?= statusLabel($row['status']) ?></span>
                            <?php if ($row['status'] === 'borrowed'): ?> <?= tenggatChip($row['tanggal_kembali_rencana']) ?><?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <h3>Belum ada transaksi</h3>
            <p>Mulai pinjam barang dari katalog</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
(function () {
    var el = document.getElementById('chartTopBarang');
    if (!el) return;

    if (typeof Chart === 'undefined') {
        el.parentNode.style.display = 'none';
        var fb = document.getElementById('fallbackTop');
        if (fb) fb.style.display = 'block';
        return;
    }

    Chart.defaults.font.family = "'Plus Jakarta Sans', 'Segoe UI', sans-serif";
    Chart.defaults.color = '#52665a';

    var topItems = <?= json_encode($topItems, JSON_UNESCAPED_UNICODE) ?>;
    var grad = el.getContext('2d').createLinearGradient(0, 0, 400, 0);
    grad.addColorStop(0, '#145d3b');
    grad.addColorStop(1, '#45a66e');

    new Chart(el, {
        type: 'bar',
        data: {
            labels: topItems.map(function (t) { return t.nama; }),
            datasets: [{
                label: 'Unit dipinjam',
                data: topItems.map(function (t) { return t.total; }),
                backgroundColor: grad,
                borderRadius: 8,
                barThickness: 22
            }]
        },
        options: {
            indexAxis: 'y',
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { afterLabel: function (c) { return 'Diajukan ' + topItems[c.dataIndex].kali + ' kali'; } } }
            },
            scales: {
                x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#e4ede5' } },
                y: { grid: { display: false } }
            }
        }
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
