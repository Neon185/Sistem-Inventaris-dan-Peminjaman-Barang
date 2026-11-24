<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || isAdmin()) redirect('../auth/login.php');

$userId = (int)$_SESSION['user_id'];
$error = '';
$success = flash('success');

// Fetch user data
$stmt = $conn->prepare("SELECT id, nama, email, role, created_at, password FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    redirect('../auth/logout.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $nama = trim($_POST['nama'] ?? '');
        if (empty($nama) || mb_strlen($nama) > 100) {
            $error = 'Nama lengkap wajib diisi dan maksimal 100 karakter.';
        } else {
            $stmt = $conn->prepare("UPDATE users SET nama = ? WHERE id = ?");
            $stmt->bind_param("si", $nama, $userId);
            if ($stmt->execute()) {
                $_SESSION['nama'] = $nama;
                $user['nama'] = $nama;
                flash('success', 'Profil berhasil diperbarui.');
                redirect('profile.php');
            } else {
                $error = 'Gagal memperbarui profil.';
            }
            $stmt->close();
        }
    } elseif ($action === 'change_password') {
        $currentPass = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        if (empty($currentPass) || empty($newPass) || empty($confirmPass)) {
            $error = 'Semua field kata sandi wajib diisi.';
        } elseif (!password_verify($currentPass, $user['password'])) {
            $error = 'Kata sandi saat ini salah.';
        } elseif (strlen($newPass) < 6) {
            $error = 'Kata sandi baru minimal 6 karakter.';
        } elseif ($newPass !== $confirmPass) {
            $error = 'Konfirmasi kata sandi baru tidak cocok.';
        } else {
            $hashed = password_hash($newPass, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->bind_param("si", $hashed, $userId);
            if ($stmt->execute()) {
                $user['password'] = $hashed;
                flash('success', 'Kata sandi berhasil diubah.');
                redirect('profile.php');
            } else {
                $error = 'Gagal mengubah kata sandi.';
            }
            $stmt->close();
        }
    }
}

$bulanId = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$registeredDate = strtotime($user['created_at']);
$registeredLabel = date('j', $registeredDate) . ' ' . $bulanId[(int)date('n', $registeredDate)] . ' ' . date('Y', $registeredDate);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-user-circle"></i> Profil & Pengaturan Akun</h1>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= e($error) ?></div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= e($success) ?></div>
<?php endif; ?>

<div class="settings-stack">
    <!-- Info Profil -->
    <div class="card settings-card">
        <div class="card-body">
            <div class="profile-overview">
                <span class="avatar profile-avatar"><i class="fas fa-user" aria-hidden="true"></i></span>
                <div>
                    <span class="badge badge-borrowed">Peminjam</span>
                    <h2><?= e($user['nama']) ?></h2>
                    <p><?= e($user['email']) ?> &bull; Terdaftar sejak <?= e($registeredLabel) ?></p>
                </div>
            </div>

            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_profile">
                <div class="form-group">
                    <label for="nama"><i class="fas fa-user"></i> Nama Lengkap</label>
                    <input type="text" id="nama" name="nama" required value="<?= e($user['nama']) ?>" maxlength="100">
                </div>
                <div class="form-group">
                    <label for="email"><i class="fas fa-envelope"></i> Alamat Email (Permanen)</label>
                    <input type="email" id="email" value="<?= e($user['email']) ?>" disabled style="background:var(--gray-light); cursor:not-allowed;">
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Profil</button>
            </form>
        </div>
    </div>

    <!-- Ubah Kata Sandi -->
    <div class="card settings-card">
        <div class="card-header">
            <h3><i class="fas fa-lock"></i> Ubah Kata Sandi</h3>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">
                <div class="form-group">
                    <label for="current_password"><i class="fas fa-key"></i> Kata Sandi Saat Ini</label>
                    <input type="password" id="current_password" name="current_password" required placeholder="Masukkan kata sandi lama">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="new_password"><i class="fas fa-lock"></i> Kata Sandi Baru</label>
                        <input type="password" id="new_password" name="new_password" minlength="6" required placeholder="Minimal 6 karakter">
                    </div>
                    <div class="form-group">
                        <label for="confirm_password"><i class="fas fa-check"></i> Konfirmasi Kata Sandi Baru</label>
                        <input type="password" id="confirm_password" name="confirm_password" minlength="6" required placeholder="Ulangi kata sandi baru">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-shield-alt"></i> Perbarui Kata Sandi</button>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
