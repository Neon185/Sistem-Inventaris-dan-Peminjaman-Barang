<?php
// Halaman profil yang dipakai bersama oleh admin dan user.
// Dipanggil dari admin/profile.php dan user/profile.php setelah pengecekan login.

$profileId = (int)$_SESSION['user_id'];
$profileIsAdmin = isAdmin();
$errorProfile = '';
$errorPassword = '';
$success = flash('success');

function muatPengguna($conn, $id) {
    $stmt = $conn->prepare("SELECT id, nama, email, role, password, foto, created_at FROM users WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

$akun = muatPengguna($conn, $profileId);
if (!$akun) {
    http_response_code(404);
    exit('Akun tidak ditemukan.');
}

$namaInput = $akun['nama'];
$emailInput = $akun['email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValid($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Token keamanan tidak valid. Muat ulang halaman dan coba lagi.');
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'save_profile') {
        $namaInput = trim((string)($_POST['nama'] ?? ''));
        $emailInput = trim((string)($_POST['email'] ?? ''));
        $hapusFoto = !empty($_POST['hapus_foto']);

        if ($namaInput === '' || mb_strlen($namaInput) > 100) {
            $errorProfile = 'Nama wajib diisi dan maksimal 100 karakter.';
        } elseif (!filter_var($emailInput, FILTER_VALIDATE_EMAIL) || mb_strlen($emailInput) > 100) {
            $errorProfile = 'Masukkan alamat email yang valid (maksimal 100 karakter).';
        } else {
            $cek = $conn->prepare("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
            $cek->bind_param('si', $emailInput, $profileId);
            $cek->execute();
            if ($cek->get_result()->num_rows > 0) {
                $errorProfile = 'Email sudah dipakai akun lain.';
            }
            $cek->close();
        }

        $fotoBaru = null;
        if ($errorProfile === '' && isset($_FILES['foto'])) {
            $fotoBaru = simpanFotoProfil($_FILES['foto'], $profileId, $errorProfile);
        }

        if ($errorProfile === '') {
            $fotoSimpan = $akun['foto'];
            if ($fotoBaru) {
                $fotoSimpan = $fotoBaru;
            } elseif ($hapusFoto) {
                $fotoSimpan = null;
            }
            $upd = $conn->prepare("UPDATE users SET nama = ?, email = ?, foto = ? WHERE id = ?");
            $upd->bind_param('sssi', $namaInput, $emailInput, $fotoSimpan, $profileId);
            if ($upd->execute()) {
                if ($akun['foto'] && $akun['foto'] !== $fotoSimpan) {
                    hapusFotoProfil($akun['foto']);
                }
                $_SESSION['nama'] = $namaInput;
                $_SESSION['email'] = $emailInput;
                logAktivitas($conn, 'profil_diubah', 'Memperbarui profil' . ($fotoBaru ? ' dan foto' : ''));
                flash('success', 'Profil berhasil diperbarui.');
                redirect(basename($_SERVER['SCRIPT_NAME']));
            } else {
                if ($fotoBaru) hapusFotoProfil($fotoBaru);
                $errorProfile = 'Gagal menyimpan profil. Coba lagi.';
            }
            $upd->close();
        } elseif ($fotoBaru) {
            hapusFotoProfil($fotoBaru);
        }
    } elseif ($action === 'change_password') {
        $lama = (string)($_POST['current_password'] ?? '');
        $baru = (string)($_POST['new_password'] ?? '');
        $konfirmasi = (string)($_POST['confirm_password'] ?? '');

        if ($lama === '' || $baru === '' || $konfirmasi === '') {
            $errorPassword = 'Semua kolom password wajib diisi.';
        } elseif (!password_verify($lama, $akun['password'])) {
            $errorPassword = 'Password saat ini salah.';
        } elseif (strlen($baru) < 6) {
            $errorPassword = 'Password baru minimal 6 karakter.';
        } elseif ($baru !== $konfirmasi) {
            $errorPassword = 'Konfirmasi password baru tidak cocok.';
        } elseif (password_verify($baru, $akun['password'])) {
            $errorPassword = 'Password baru harus berbeda dari password saat ini.';
        } else {
            $hash = password_hash($baru, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $upd->bind_param('si', $hash, $profileId);
            if ($upd->execute()) {
                logAktivitas($conn, 'password_diubah', 'Mengganti password akun');
                flash('success', 'Password berhasil diganti.');
                redirect(basename($_SERVER['SCRIPT_NAME']));
            }
            $errorPassword = 'Gagal menyimpan password baru.';
            $upd->close();
        }
    }
}

// Ringkasan aktivitas (khusus user)
$ringkasan = null;
if (!$profileIsAdmin) {
    $q = $conn->prepare("
        SELECT COUNT(*) AS total,
               SUM(status = 'borrowed') AS dipinjam,
               SUM(status = 'returned') AS selesai
        FROM peminjaman WHERE user_id = ?
    ");
    $q->bind_param('i', $profileId);
    $q->execute();
    $ringkasan = $q->get_result()->fetch_assoc();
    $q->close();
}

$bulanLengkap = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$ts = strtotime($akun['created_at']);
$terdaftar = date('j', $ts) . ' ' . $bulanLengkap[(int)date('n', $ts)] . ' ' . date('Y', $ts);
$token = csrfToken();
$formAction = basename($_SERVER['SCRIPT_NAME']);

require_once __DIR__ . '/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-user-circle"></i> <?= $profileIsAdmin ? 'Profil Administrator' : 'Profil Saya' ?></h1>
</div>

<?php if ($success): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= e($success) ?></div>
<?php endif; ?>

<section class="card profile-card mb-2">
    <div class="card-body">
        <div class="profile-overview">
            <span class="avatar profile-avatar"><?= avatarInner($akun['foto'], $prefix, $profileIsAdmin ? 'fa-user-tie' : 'fa-user') ?></span>
            <div>
                <span class="badge badge-approved"><?= $profileIsAdmin ? 'Administrator' : 'Peminjam' ?></span>
                <h2><?= e($akun['nama']) ?></h2>
                <p><?= e($akun['email']) ?> &middot; Bergabung sejak <?= e($terdaftar) ?></p>
            </div>
        </div>

        <?php if ($ringkasan): ?>
        <div class="profile-stats">
            <div><strong><?= (int)$ringkasan['total'] ?></strong><span>Total peminjaman</span></div>
            <div><strong><?= (int)$ringkasan['dipinjam'] ?></strong><span>Sedang dipinjam</span></div>
            <div><strong><?= (int)$ringkasan['selesai'] ?></strong><span>Selesai</span></div>
        </div>
        <?php endif; ?>
    </div>
</section>

<div class="profile-grid">
    <!-- Edit profil + foto -->
    <section class="card">
        <div class="card-header">
            <div>
                <h3><i class="fas fa-id-card"></i> Edit Profil</h3>
                <div class="card-title-sub">Perbarui nama, email, dan foto profil.</div>
            </div>
        </div>
        <div class="card-body">
            <?php if ($errorProfile): ?>
                <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= e($errorProfile) ?></div>
            <?php endif; ?>
            <form method="POST" action="<?= e($formAction) ?>" enctype="multipart/form-data" id="formProfil">
                <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="save_profile">

                <div class="photo-field">
                    <span class="avatar profile-avatar" id="fotoPreview"><?= avatarInner($akun['foto'], $prefix, $profileIsAdmin ? 'fa-user-tie' : 'fa-user') ?></span>
                    <div class="photo-actions">
                        <label class="btn btn-outline btn-sm" for="foto"><i class="fas fa-camera"></i> Pilih Foto</label>
                        <input type="file" id="foto" name="foto" accept="image/png,image/jpeg,image/webp,image/gif" hidden>
                        <?php if ($akun['foto']): ?>
                        <label class="check-inline"><input type="checkbox" name="hapus_foto" value="1" id="hapusFoto"> Hapus foto saat ini</label>
                        <?php endif; ?>
                        <small>JPG, PNG, WebP, atau GIF. Maksimal 2 MB.</small>
                    </div>
                </div>

                <div class="form-group">
                    <label for="nama"><i class="fas fa-user"></i> Nama Lengkap</label>
                    <input type="text" id="nama" name="nama" maxlength="100" required value="<?= e($namaInput) ?>">
                </div>
                <div class="form-group">
                    <label for="email"><i class="fas fa-envelope"></i> Email</label>
                    <input type="email" id="email" name="email" maxlength="100" required value="<?= e($emailInput) ?>">
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Perubahan</button>
            </form>
        </div>
    </section>

    <!-- Ganti password -->
    <section class="card">
        <div class="card-header">
            <div>
                <h3><i class="fas fa-lock"></i> Ubah Password</h3>
                <div class="card-title-sub">Gunakan password minimal 6 karakter.</div>
            </div>
        </div>
        <div class="card-body">
            <?php if ($errorPassword): ?>
                <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= e($errorPassword) ?></div>
            <?php endif; ?>
            <form method="POST" action="<?= e($formAction) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="change_password">
                <div class="form-group">
                    <label for="current_password">Password Saat Ini</label>
                    <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                </div>
                <div class="form-group">
                    <label for="new_password">Password Baru</label>
                    <input type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="6" required>
                </div>
                <div class="form-group">
                    <label for="confirm_password">Konfirmasi Password Baru</label>
                    <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" minlength="6" required>
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-key"></i> Ganti Password</button>
            </form>
        </div>
    </section>
</div>

<script>
(function () {
    var input = document.getElementById('foto');
    var preview = document.getElementById('fotoPreview');
    var hapus = document.getElementById('hapusFoto');
    if (!input || !preview) return;
    var asli = preview.innerHTML;
    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (!file) { preview.innerHTML = asli; return; }
        if (file.size > 2 * 1024 * 1024) {
            if (window.toast) toast('Ukuran foto maksimal 2 MB.', 'danger');
            input.value = '';
            preview.innerHTML = asli;
            return;
        }
        var reader = new FileReader();
        reader.onload = function (e) {
            preview.innerHTML = '';
            var img = document.createElement('img');
            img.src = e.target.result;
            img.alt = '';
            preview.appendChild(img);
        };
        reader.readAsDataURL(file);
        if (hapus) hapus.checked = false;
    });
})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
