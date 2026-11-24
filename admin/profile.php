<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || !isAdmin()) redirect('../auth/login.php');

$adminId = (int)$_SESSION['user_id'];
$stmt = $conn->prepare("
    SELECT id, nama, email, role, created_at
    FROM users
    WHERE id = ? AND role = 'admin'
    LIMIT 1
");
$stmt->bind_param("i", $adminId);
if (!$stmt->execute()) {
    http_response_code(500);
    exit('Gagal memuat profil administrator.');
}

$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$admin) {
    http_response_code(404);
    exit('Profil administrator tidak ditemukan.');
}

$bulanId = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$registeredDate = strtotime($admin['created_at']);
$registeredLabel = date('j', $registeredDate) . ' ' . $bulanId[(int)date('n', $registeredDate)] . ' ' . date('Y', $registeredDate);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-user-circle"></i> Profil Administrator</h1>
</div>

<section class="card profile-card">
    <div class="card-body">
        <div class="profile-overview">
            <span class="avatar profile-avatar"><i class="fas fa-user-tie" aria-hidden="true"></i></span>
            <div>
                <span class="badge badge-approved">Administrator</span>
                <h2><?= e($admin['nama']) ?></h2>
                <p>Informasi akun administrator <?= e($siteSettings['site_name']) ?>.</p>
            </div>
        </div>

        <div class="detail-grid profile-details">
            <div class="detail-item">
                <label>Nama Lengkap</label>
                <p><?= e($admin['nama']) ?></p>
            </div>
            <div class="detail-item">
                <label>Email</label>
                <p><?= e($admin['email']) ?></p>
            </div>
            <div class="detail-item">
                <label>Peran</label>
                <p><?= e(ucfirst($admin['role'])) ?></p>
            </div>
            <div class="detail-item">
                <label>ID Akun</label>
                <p>#<?= (int)$admin['id'] ?></p>
            </div>
            <div class="detail-item">
                <label>Terdaftar Sejak</label>
                <p><?= e($registeredLabel) ?></p>
            </div>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
