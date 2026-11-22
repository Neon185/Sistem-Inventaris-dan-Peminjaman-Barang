<?php
$root = str_replace('\\', '/', dirname(__DIR__));
$currentFile = str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME']);
$depth = substr_count(str_replace($root, '', $currentFile), '/') - 1;
$prefix = str_repeat('../', max(0, $depth));
$currentPage = basename($_SERVER['SCRIPT_NAME']);

// Menu sidebar (berbeda untuk admin dan user)
$menu = [];
$pendingBadge = 0;
if (isLoggedIn()) {
    if (isAdmin()) {
        if (isset($conn)) {
            $pendingBadge = (int)$conn->query("SELECT COUNT(*) AS c FROM peminjaman WHERE status='pending'")->fetch_assoc()['c'];
        }
        $menu = [
            ['section' => 'Utama'],
            ['admin/dashboard.php',   'fa-gauge-high',       'Dashboard'],
            ['section' => 'Data Master'],
            ['admin/kategori.php',    'fa-tags',             'Kategori'],
            ['admin/barang.php',      'fa-box',              'Barang'],
            ['section' => 'Transaksi'],
            ['admin/pengajuan.php',   'fa-clipboard-list',   'Pengajuan', $pendingBadge],
            ['admin/pengembalian.php','fa-rotate-left',      'Pengembalian'],
        ];
    } else {
        $menu = [
            ['section' => 'Utama'],
            ['user/dashboard.php',  'fa-gauge-high',          'Dashboard'],
            ['section' => 'Peminjaman'],
            ['user/katalog.php',    'fa-table-cells-large',   'Katalog Barang'],
            ['user/peminjaman.php', 'fa-hand-holding',        'Pinjam Barang'],
            ['user/riwayat.php',    'fa-clock-rotate-left',   'Riwayat'],
        ];
    }
}

$pageTitles = [
    'dashboard.php' => 'Dashboard', 'kategori.php' => 'Kategori', 'barang.php' => 'Barang',
    'pengajuan.php' => 'Pengajuan', 'pengembalian.php' => 'Pengembalian',
    'katalog.php' => 'Katalog Barang', 'peminjaman.php' => 'Pinjam Barang', 'riwayat.php' => 'Riwayat',
];
$topTitle = $pageTitles[$currentPage] ?? 'SiPinjam';

$bulanId = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$todayLabel = date('j') . ' ' . $bulanId[(int)date('n')] . ' ' . date('Y');

$initials = '';
if (isLoggedIn()) {
    foreach (array_slice(preg_split('/\s+/', trim($_SESSION['nama'])), 0, 2) as $w) {
        $initials .= mb_strtoupper(mb_substr($w, 0, 1));
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SiPinjam - Sistem Peminjaman Barang</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?= $prefix ?>assets/css/style.css">
</head>
<?php if (isLoggedIn()): ?>
<body class="app">
<div class="app-shell">

    <!-- ===== SIDEBAR ===== -->
    <aside class="sidebar" id="sidebar">
        <a href="<?= $prefix ?>index.php" class="sidebar-brand">
            <span class="brand-logo"><i class="fas fa-boxes-stacked"></i></span>
            <span class="brand-text"><strong>SiPinjam</strong><small>Peminjaman Barang</small></span>
        </a>

        <nav class="sidebar-nav">
            <?php foreach ($menu as $item): ?>
                <?php if (isset($item['section'])): ?>
                    <div class="nav-section"><?= e($item['section']) ?></div>
                <?php else:
                    $active = basename($item[0]) === $currentPage;
                ?>
                    <a href="<?= $prefix . $item[0] ?>" class="nav-item<?= $active ? ' active' : '' ?>" title="<?= e($item[2]) ?>">
                        <i class="fas <?= $item[1] ?>"></i>
                        <span class="nav-text"><?= e($item[2]) ?></span>
                        <?php if (!empty($item[3])): ?><span class="nav-badge"><?= (int)$item[3] ?></span><?php endif; ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <div class="sidebar-user">
                <span class="avatar"><?= e($initials) ?></span>
                <div class="sidebar-user-info">
                    <strong><?= e($_SESSION['nama']) ?></strong>
                    <small><?= isAdmin() ? 'Administrator' : 'Peminjam' ?></small>
                </div>
            </div>
            <a href="<?= $prefix ?>auth/logout.php" class="logout-btn" title="Logout">
                <i class="fas fa-arrow-right-from-bracket"></i><span>Logout</span>
            </a>
        </div>
    </aside>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <!-- ===== MAIN ===== -->
    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="icon-btn" id="sidebarToggle" aria-label="Buka/tutup menu">
                    <i class="fas fa-bars-staggered"></i>
                </button>
                <div class="topbar-title">
                    <small><?= isAdmin() ? 'Panel Admin' : 'Area Peminjam' ?></small>
                    <h2><?= e($topTitle) ?></h2>
                </div>
            </div>
            <div class="topbar-right">
                <div class="date-chip"><i class="fas fa-calendar-day"></i> <?= $todayLabel ?></div>
                <div class="user-chip">
                    <span class="avatar"><?= e($initials) ?></span>
                    <span><?= e(explode(' ', trim($_SESSION['nama']))[0]) ?></span>
                </div>
            </div>
        </header>
        <main class="content">
<?php else: ?>
<body class="guest">
    <header class="guest-bar">
        <a href="<?= $prefix ?>index.php">
            <span class="brand-logo"><i class="fas fa-boxes-stacked"></i></span> SiPinjam
        </a>
    </header>
    <main class="guest-main">
<?php endif; ?>
