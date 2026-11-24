<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || !isAdmin()) redirect('../auth/login.php');

// Label dan ikon untuk setiap jenis aksi
$aksiMeta = [
    'pengajuan_baru'      => ['Pengajuan baru',     'fa-paper-plane'],
    'pengajuan_disetujui' => ['Pengajuan disetujui', 'fa-check'],
    'pengajuan_ditolak'   => ['Pengajuan ditolak',  'fa-xmark'],
    'serah_terima'        => ['Serah terima',       'fa-handshake'],
    'pengembalian'        => ['Pengembalian',       'fa-rotate-left'],
    'barang_ditambah'     => ['Barang ditambah',    'fa-plus'],
    'barang_diubah'       => ['Barang diubah',      'fa-pen'],
    'barang_dihapus'      => ['Barang dihapus',     'fa-trash'],
    'kategori_ditambah'   => ['Kategori ditambah',  'fa-plus'],
    'kategori_diubah'     => ['Kategori diubah',    'fa-pen'],
    'kategori_dihapus'    => ['Kategori dihapus',   'fa-trash'],
    'profil_diubah'       => ['Profil diubah',      'fa-user-pen'],
    'password_diubah'     => ['Password diubah',    'fa-key'],
];

$q = trim($_GET['q'] ?? '');
$aksi = $_GET['aksi'] ?? '';
if ($aksi !== '' && !isset($aksiMeta[$aksi])) $aksi = '';
$dari = $_GET['dari'] ?? '';
$sampai = $_GET['sampai'] ?? '';
$validDate = function ($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false; };
if (!$validDate($dari)) $dari = '';
if (!$validDate($sampai)) $sampai = '';

$where = "WHERE 1=1";
$types = '';
$params = [];
if ($q !== '') {
    $where .= " AND (nama LIKE ? OR detail LIKE ?)";
    $like = '%' . $q . '%';
    $types .= 'ss';
    array_push($params, $like, $like);
}
if ($aksi !== '') {
    $where .= " AND aksi = ?";
    $types .= 's';
    $params[] = $aksi;
}
if ($dari !== '') {
    $where .= " AND created_at >= ?";
    $types .= 's';
    $params[] = $dari . ' 00:00:00';
}
if ($sampai !== '') {
    $where .= " AND created_at <= ?";
    $types .= 's';
    $params[] = $sampai . ' 23:59:59';
}

$countStmt = $conn->prepare("SELECT COUNT(*) AS c FROM log_aktivitas $where");
if ($params) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$pg = paginate((int)$countStmt->get_result()->fetch_assoc()['c'], 15);
$countStmt->close();

$listStmt = $conn->prepare("SELECT * FROM log_aktivitas $where ORDER BY created_at DESC, id DESC LIMIT {$pg['perPage']} OFFSET {$pg['offset']}");
if ($params) $listStmt->bind_param($types, ...$params);
$listStmt->execute();
$logs = $listStmt->get_result();
$adaFilter = ($q !== '' || $aksi !== '' || $dari !== '' || $sampai !== '');

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-list-check"></i> Log Aktivitas</h1>
</div>

<div class="card mb-2">
    <div class="card-body">
        <form method="GET" class="filter-bar">
            <div class="search-field">
                <i class="fas fa-search"></i>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari pelaku atau detail aktivitas...">
            </div>
            <select name="aksi" aria-label="Jenis aktivitas">
                <option value="">Semua aktivitas</option>
                <?php foreach ($aksiMeta as $key => $meta): ?>
                    <option value="<?= e($key) ?>" <?= $aksi === $key ? 'selected' : '' ?>><?= e($meta[0]) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="dari" value="<?= e($dari) ?>" aria-label="Dari tanggal" title="Dari tanggal">
            <input type="date" name="sampai" value="<?= e($sampai) ?>" aria-label="Sampai tanggal" title="Sampai tanggal">
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Terapkan</button>
            <?php if ($adaFilter): ?><a href="log.php" class="btn btn-outline btn-sm"><i class="fas fa-xmark"></i> Reset</a><?php endif; ?>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <?php if ($logs->num_rows > 0): ?>
        <ul class="activity-list">
            <?php while ($row = $logs->fetch_assoc()):
                $meta = $aksiMeta[$row['aksi']] ?? [$row['aksi'], 'fa-circle-info'];
                $ts = strtotime($row['created_at']);
            ?>
            <li class="activity-item">
                <span class="activity-icon"><i class="fas <?= e($meta[1]) ?>"></i></span>
                <div class="activity-body">
                    <div class="activity-top">
                        <strong><?= e($row['nama']) ?></strong>
                        <span class="badge badge-approved"><?= e($meta[0]) ?></span>
                        <span class="badge badge-<?= $row['role'] === 'admin' ? 'borrowed' : 'pending' ?>"><?= $row['role'] === 'admin' ? 'Admin' : ($row['role'] === 'user' ? 'User' : 'Sistem') ?></span>
                    </div>
                    <p><?= e($row['detail'] ?: '-') ?></p>
                </div>
                <time class="activity-time" datetime="<?= e(date('c', $ts)) ?>"><?= date('d/m/Y', $ts) ?><br><small><?= date('H:i', $ts) ?></small></time>
            </li>
            <?php endwhile; ?>
        </ul>
        <?= renderPager($pg) ?>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-clock-rotate-left"></i>
            <h3><?= $adaFilter ? 'Aktivitas tidak ditemukan' : 'Belum ada aktivitas tercatat' ?></h3>
            <p><?= $adaFilter ? 'Coba ubah atau reset filter' : 'Aktivitas muncul saat ada pengajuan, perubahan data, atau pengembalian' ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
