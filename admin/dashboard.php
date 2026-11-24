<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || !isAdmin()) redirect('../auth/login.php');

// ---------- Statistik ----------
$totalBarang    = $conn->query("SELECT COUNT(*) as c FROM barang")->fetch_assoc()['c'];
$totalKategori  = $conn->query("SELECT COUNT(*) as c FROM kategori")->fetch_assoc()['c'];
$totalUser      = $conn->query("SELECT COUNT(*) as c FROM users WHERE role='user'")->fetch_assoc()['c'];
$pendingCount   = $conn->query("SELECT COUNT(*) as c FROM peminjaman WHERE status='pending'")->fetch_assoc()['c'];
$borrowedCount  = $conn->query("SELECT COUNT(*) as c FROM peminjaman WHERE status='borrowed'")->fetch_assoc()['c'];
$returnedCount  = $conn->query("SELECT COUNT(*) as c FROM peminjaman WHERE status='returned'")->fetch_assoc()['c'];

// ---------- Tenggat pengembalian ----------
$lateCount = (int)$conn->query("SELECT COUNT(*) as c FROM peminjaman WHERE status='borrowed' AND tanggal_kembali_rencana < CURDATE()")->fetch_assoc()['c'];
$soonCount = (int)$conn->query("SELECT COUNT(*) as c FROM peminjaman WHERE status='borrowed' AND tanggal_kembali_rencana BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 2 DAY)")->fetch_assoc()['c'];
$attention = $conn->query("
    SELECT p.id, p.tanggal_kembali_rencana, u.nama AS user_nama,
    GROUP_CONCAT(CONCAT(b.nama_barang, ' (', pd.jumlah, ')') SEPARATOR ', ') AS barang_list
    FROM peminjaman p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN peminjaman_detail pd ON p.id = pd.peminjaman_id
    LEFT JOIN barang b ON pd.barang_id = b.id
    WHERE p.status = 'borrowed' AND p.tanggal_kembali_rencana <= DATE_ADD(CURDATE(), INTERVAL 2 DAY)
    GROUP BY p.id
    ORDER BY p.tanggal_kembali_rencana ASC, p.id ASC
    LIMIT 5
");

// ---------- Aktivitas terbaru ----------
$recentLogs = $conn->query("SELECT nama, role, aksi, detail, created_at FROM log_aktivitas ORDER BY created_at DESC, id DESC LIMIT 5");

// ---------- Diagram: barang paling sering dipinjam ----------
$topItems = topBarang($conn, 7);

// ---------- Diagram: komposisi status ----------
$statusData = ['pending' => 0, 'approved' => 0, 'borrowed' => 0, 'returned' => 0, 'rejected' => 0];
$resStatus = $conn->query("SELECT status, COUNT(*) AS c FROM peminjaman GROUP BY status");
while ($r = $resStatus->fetch_assoc()) {
    $statusData[$r['status']] = (int)$r['c'];
}

// ---------- Diagram: tren pengajuan 6 bulan terakhir ----------
$bulanId = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$trend = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime("first day of -$i month");
    $trend[date('Y-m', $ts)] = ['label' => $bulanId[(int)date('n', $ts)], 'total' => 0];
}
$resTrend = $conn->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c
    FROM peminjaman
    WHERE created_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
    GROUP BY ym
");
while ($r = $resTrend->fetch_assoc()) {
    if (isset($trend[$r['ym']])) $trend[$r['ym']]['total'] = (int)$r['c'];
}

// ---------- Stok menipis ----------
$lowStock = $conn->query("
    SELECT nama_barang, stok_tersedia, stok_total
    FROM barang
    ORDER BY (stok_tersedia / GREATEST(stok_total, 1)) ASC, stok_tersedia ASC
    LIMIT 5
");

// ---------- Pengajuan pending terbaru ----------
$recentPending = $conn->query("
    SELECT p.*, u.nama as user_nama,
    GROUP_CONCAT(CONCAT(b.nama_barang, ' (', pd.jumlah, ')') SEPARATOR ', ') as barang_list
    FROM peminjaman p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN peminjaman_detail pd ON p.id = pd.peminjaman_id
    LEFT JOIN barang b ON pd.barang_id = b.id
    WHERE p.status = 'pending'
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
        <div class="hero-eyebrow">Ringkasan hari ini</div>
        <h1>Halo, <?= e($namaDepan) ?>!</h1>
        <p>
            <?php if ($pendingCount > 0): ?>
                Ada <strong><?= $pendingCount ?></strong> pengajuan yang menunggu persetujuanmu, dan <strong><?= $borrowedCount ?></strong> barang sedang dipinjam<?= $lateCount > 0 ? ', <strong>' . $lateCount . '</strong> di antaranya terlambat' : '' ?>.
            <?php else: ?>
                Semua pengajuan sudah diproses. Saat ini ada <strong><?= $borrowedCount ?></strong> peminjaman yang masih berjalan.
            <?php endif; ?>
        </p>
    </div>
    <div class="hero-actions">
        <a href="pengajuan.php" class="btn btn-light"><i class="fas fa-clipboard-check"></i> Proses Pengajuan</a>
        <a href="barang.php" class="btn btn-ghost"><i class="fas fa-box"></i> Kelola Barang</a>
    </div>
</section>

<?php if ($lateCount > 0): ?>
<div class="alert alert-danger">
    <i class="fas fa-triangle-exclamation"></i>
    Ada <strong><?= $lateCount ?></strong> peminjaman yang melewati batas pengembalian.
    <a href="pengembalian.php?f=late" style="margin-left:.5rem; text-decoration:underline;">Lihat yang terlambat</a>
</div>
<?php endif; ?>

<!-- Statistik -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon blue"><i class="fas fa-box"></i></div>
        <div class="stat-info"><h3><?= $totalBarang ?></h3><p>Total Barang</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><i class="fas fa-tags"></i></div>
        <div class="stat-info"><h3><?= $totalKategori ?></h3><p>Kategori</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon cyan"><i class="fas fa-users"></i></div>
        <div class="stat-info"><h3><?= $totalUser ?></h3><p>Total User</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon yellow"><i class="fas fa-clock"></i></div>
        <div class="stat-info"><h3><?= $pendingCount ?></h3><p>Pengajuan Pending</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon red"><i class="fas fa-hand-holding"></i></div>
        <div class="stat-info"><h3><?= $borrowedCount ?></h3><p>Sedang Dipinjam</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><i class="fas fa-check-double"></i></div>
        <div class="stat-info"><h3><?= $returnedCount ?></h3><p>Dikembalikan</p></div>
    </div>
    <a href="pengembalian.php?f=late" class="stat-card stat-link">
        <div class="stat-icon red"><i class="fas fa-triangle-exclamation"></i></div>
        <div class="stat-info"><h3><?= $lateCount ?></h3><p>Terlambat</p></div>
    </a>
    <a href="pengembalian.php?f=soon" class="stat-card stat-link">
        <div class="stat-icon yellow"><i class="fas fa-hourglass-half"></i></div>
        <div class="stat-info"><h3><?= $soonCount ?></h3><p>Jatuh Tempo &le; 2 Hari</p></div>
    </a>
</div>

<!-- Diagram baris 1 -->
<div class="dash-grid">
    <div class="card">
        <div class="card-header">
            <div>
                <h3><i class="fas fa-ranking-star"></i> Barang Paling Sering Dipinjam</h3>
                <div class="card-title-sub">Total unit dipinjam (pengajuan disetujui, dipinjam, dan dikembalikan)</div>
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
                    <p>Diagram muncul setelah ada pengajuan yang disetujui</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3><i class="fas fa-chart-pie"></i> Status Peminjaman</h3>
                <div class="card-title-sub">Komposisi seluruh pengajuan</div>
            </div>
        </div>
        <div class="card-body">
            <?php if (array_sum($statusData) > 0): ?>
                <div class="chart-box"><canvas id="chartStatus"></canvas></div>
            <?php else: ?>
                <div class="empty-state"><i class="fas fa-chart-pie"></i><p>Belum ada pengajuan</p></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Diagram baris 2 -->
<div class="dash-grid">
    <div class="card">
        <div class="card-header">
            <div>
                <h3><i class="fas fa-chart-line"></i> Tren Pengajuan</h3>
                <div class="card-title-sub">6 bulan terakhir</div>
            </div>
        </div>
        <div class="card-body">
            <div class="chart-box sm"><canvas id="chartTren"></canvas></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3><i class="fas fa-triangle-exclamation"></i> Stok Menipis</h3>
                <div class="card-title-sub">Persentase stok yang masih tersedia</div>
            </div>
            <a href="barang.php" class="btn btn-sm btn-outline">Kelola</a>
        </div>
        <div class="card-body">
            <?php if ($lowStock->num_rows > 0): ?>
            <ul class="rank-list">
                <?php while ($b = $lowStock->fetch_assoc()):
                    $pct = $b['stok_total'] > 0 ? round($b['stok_tersedia'] / $b['stok_total'] * 100) : 0;
                ?>
                <li class="rank-item">
                    <div class="rank-top">
                        <span><?= e($b['nama_barang']) ?></span>
                        <small><?= $b['stok_tersedia'] ?> / <?= $b['stok_total'] ?></small>
                    </div>
                    <div class="progress <?= $pct <= 30 ? 'warn' : '' ?>"><span style="width: <?= $pct ?>%"></span></div>
                </li>
                <?php endwhile; ?>
            </ul>
            <?php else: ?>
                <div class="empty-state"><i class="fas fa-box-open"></i><p>Belum ada data barang</p></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Perlu perhatian + aktivitas -->
<div class="dash-grid">
    <div class="card">
        <div class="card-header">
            <div>
                <h3><i class="fas fa-bell"></i> Perlu Perhatian</h3>
                <div class="card-title-sub">Terlambat atau jatuh tempo dalam 2 hari</div>
            </div>
            <a href="pengembalian.php" class="btn btn-sm btn-outline">Kelola</a>
        </div>
        <div class="card-body">
            <?php if ($attention->num_rows > 0): ?>
            <ul class="attention-list">
                <?php while ($a = $attention->fetch_assoc()): ?>
                <li>
                    <div>
                        <strong>#<?= (int)$a['id'] ?> &middot; <?= e($a['user_nama']) ?></strong>
                        <small><?= e($a['barang_list'] ?: '-') ?></small>
                    </div>
                    <?= tenggatChip($a['tanggal_kembali_rencana']) ?>
                </li>
                <?php endwhile; ?>
            </ul>
            <?php else: ?>
                <div class="empty-state"><i class="fas fa-circle-check"></i><p>Tidak ada yang terlambat atau segera jatuh tempo</p></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3><i class="fas fa-list-check"></i> Aktivitas Terbaru</h3>
                <div class="card-title-sub">Lima kejadian terakhir di sistem</div>
            </div>
            <a href="log.php" class="btn btn-sm btn-outline">Semua</a>
        </div>
        <div class="card-body">
            <?php if ($recentLogs && $recentLogs->num_rows > 0): ?>
            <ul class="activity-list compact">
                <?php while ($l = $recentLogs->fetch_assoc()): $lts = strtotime($l['created_at']); ?>
                <li class="activity-item">
                    <span class="activity-icon"><i class="fas fa-circle-dot"></i></span>
                    <div class="activity-body">
                        <div class="activity-top"><strong><?= e($l['nama']) ?></strong></div>
                        <p><?= e($l['detail'] ?: $l['aksi']) ?></p>
                    </div>
                    <time class="activity-time"><?= date('d/m', $lts) ?><br><small><?= date('H:i', $lts) ?></small></time>
                </li>
                <?php endwhile; ?>
            </ul>
            <?php else: ?>
                <div class="empty-state"><i class="fas fa-clock-rotate-left"></i><p>Belum ada aktivitas tercatat</p></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Pengajuan pending -->
<div class="card">
    <div class="card-header">
        <h3><i class="fas fa-clock"></i> Pengajuan Terbaru (Pending)</h3>
        <a href="pengajuan.php" class="btn btn-sm btn-outline">Lihat Semua</a>
    </div>
    <div class="card-body" style="padding:0">
        <?php if ($recentPending->num_rows > 0): ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Tgl Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $recentPending->fetch_assoc()): ?>
                    <tr>
                        <td><?= $row['id'] ?></td>
                        <td><?= e($row['user_nama']) ?></td>
                        <td><?= e($row['barang_list'] ?: '-') ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tanggal_kembali_rencana'])) ?></td>
                        <td><a href="pengajuan.php" class="btn btn-sm btn-primary"><i class="fas fa-eye"></i> Review</a></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-check-circle"></i>
            <h3>Tidak ada pengajuan pending</h3>
            <p>Semua pengajuan sudah diproses</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Chart.js -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
(function () {
    if (typeof Chart === 'undefined') {
        // Tidak ada internet: tampilkan daftar progress sebagai pengganti diagram batang
        var box = document.querySelector('#chartTopBarang');
        if (box) { box.parentNode.style.display = 'none'; }
        var fb = document.getElementById('fallbackTop');
        if (fb) { fb.style.display = 'block'; }
        return;
    }

    Chart.defaults.font.family = "'Plus Jakarta Sans', 'Segoe UI', sans-serif";
    Chart.defaults.color = '#52665a';

    var topItems = <?= json_encode($topItems, JSON_UNESCAPED_UNICODE) ?>;
    var statusData = <?= json_encode(array_values($statusData)) ?>;
    var trend = <?= json_encode(array_values($trend), JSON_UNESCAPED_UNICODE) ?>;

    // 1. Barang paling sering dipinjam (bar horizontal)
    var elTop = document.getElementById('chartTopBarang');
    if (elTop && topItems.length) {
        var ctx = elTop.getContext('2d');
        var grad = ctx.createLinearGradient(0, 0, 400, 0);
        grad.addColorStop(0, '#145d3b');
        grad.addColorStop(1, '#45a66e');
        new Chart(elTop, {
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
                    tooltip: {
                        callbacks: {
                            afterLabel: function (c) { return 'Diajukan ' + topItems[c.dataIndex].kali + ' kali'; }
                        }
                    }
                },
                scales: {
                    x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#e4ede5' } },
                    y: { grid: { display: false } }
                }
            }
        });
    }

    // 2. Status peminjaman (doughnut)
    var elStatus = document.getElementById('chartStatus');
    if (elStatus) {
        new Chart(elStatus, {
            type: 'doughnut',
            data: {
                labels: ['Menunggu', 'Disetujui', 'Dipinjam', 'Dikembalikan', 'Ditolak'],
                datasets: [{
                    data: statusData,
                    backgroundColor: ['#d69a32', '#65b987', '#18764a', '#2f9e66', '#c2414d'],
                    borderWidth: 3,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                maintainAspectRatio: false,
                cutout: '66%',
                plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } } }
            }
        });
    }

    // 3. Tren pengajuan (line)
    var elTren = document.getElementById('chartTren');
    if (elTren) {
        new Chart(elTren, {
            type: 'line',
            data: {
                labels: trend.map(function (t) { return t.label; }),
                datasets: [{
                    label: 'Pengajuan',
                    data: trend.map(function (t) { return t.total; }),
                    borderColor: '#18764a',
                    backgroundColor: 'rgba(24,118,74,0.12)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 4,
                    pointBackgroundColor: '#18764a'
                }]
            },
            options: {
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#e4ede5' } },
                    x: { grid: { display: false } }
                }
            }
        });
    }
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
