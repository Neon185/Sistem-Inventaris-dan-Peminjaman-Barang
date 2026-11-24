<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || !isAdmin()) redirect('../auth/login.php');

if (!$conn->query("
    CREATE TABLE IF NOT EXISTS app_settings (
        setting_key VARCHAR(100) PRIMARY KEY,
        setting_value VARCHAR(255) NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB
")) {
    http_response_code(500);
    exit('Gagal menyiapkan penyimpanan pengaturan aplikasi.');
}

$adminId = (int)$_SESSION['user_id'];
$adminStmt = $conn->prepare("
    SELECT id, nama, email, password
    FROM users
    WHERE id = ? AND role = 'admin'
    LIMIT 1
");
if (!$adminStmt) {
    http_response_code(500);
    exit('Gagal memuat data administrator.');
}
$adminStmt->bind_param('i', $adminId);
if (!$adminStmt->execute()) {
    http_response_code(500);
    exit('Gagal memuat data administrator.');
}
$admin = $adminStmt->get_result()->fetch_assoc();
$adminStmt->close();
if (!$admin) {
    http_response_code(404);
    exit('Akun administrator tidak ditemukan.');
}

$siteSettings = getSiteSettings($conn);
$accountName = $admin['nama'];
$accountEmail = $admin['email'];
$siteForm = $siteSettings;
if (empty($_SESSION['settings_csrf'])) {
    $_SESSION['settings_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$success = flash('success');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($_SESSION['settings_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Token keamanan tidak valid. Muat ulang halaman dan coba lagi.');
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'save_account') {
        $nameInput = $_POST['nama'] ?? '';
        $emailInput = $_POST['email'] ?? '';
        if (!is_string($nameInput) || !is_string($emailInput)) {
            $error = 'Data akun administrator tidak valid.';
        } else {
            $accountName = trim($nameInput);
            $accountEmail = trim($emailInput);
        }

        if ($error === '') {
            if ($accountName === '' || mb_strlen($accountName) > 100) {
                $error = 'Nama wajib diisi dan maksimal 100 karakter.';
            } elseif (!filter_var($accountEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($accountEmail) > 100) {
                $error = 'Masukkan alamat email yang valid (maksimal 100 karakter).';
            } else {
                $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
                if (!$stmt) {
                    $error = 'Gagal memeriksa alamat email.';
                } else {
                    $stmt->bind_param('si', $accountEmail, $adminId);
                    if (!$stmt->execute()) {
                        $error = 'Gagal memeriksa alamat email.';
                    } elseif ($stmt->get_result()->num_rows > 0) {
                        $error = 'Email tersebut sudah digunakan akun lain.';
                    }
                    $stmt->close();
                }
            }
        }

        if ($error === '') {
            $stmt = $conn->prepare("UPDATE users SET nama = ?, email = ? WHERE id = ? AND role = 'admin'");
            if (!$stmt) {
                $error = 'Gagal menyiapkan perubahan akun.';
            } else {
                $stmt->bind_param('ssi', $accountName, $accountEmail, $adminId);
                $updated = false;
                try {
                    $updated = $stmt->execute();
                } catch (mysqli_sql_exception $exception) {
                    if ((int)$exception->getCode() === 1062) {
                        $error = 'Email tersebut sudah digunakan akun lain.';
                    } else {
                        throw $exception;
                    }
                }
                $stmt->close();
                if (!$updated && $error === '') {
                    $error = 'Gagal menyimpan data administrator.';
                } elseif ($updated) {
                    $_SESSION['nama'] = $accountName;
                    $_SESSION['email'] = $accountEmail;
                    flash('success', 'Data administrator berhasil diperbarui.');
                    redirect('settings.php');
                }
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (!is_string($currentPassword) || !is_string($newPassword) || !is_string($confirmPassword)) {
            $error = 'Data password tidak valid.';
        } elseif ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $error = 'Semua kolom password wajib diisi.';
        } elseif (!password_verify($currentPassword, $admin['password'])) {
            $error = 'Password saat ini tidak sesuai.';
        } elseif (strlen($newPassword) < 8) {
            $error = 'Password baru minimal 8 karakter.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'Konfirmasi password baru tidak cocok.';
        } elseif (password_verify($newPassword, $admin['password'])) {
            $error = 'Password baru harus berbeda dari password saat ini.';
        } else {
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ? AND role = 'admin'");
            if (!$stmt) {
                $error = 'Gagal menyiapkan perubahan password.';
            } else {
                $stmt->bind_param('si', $passwordHash, $adminId);
                if (!$stmt->execute()) {
                    $error = 'Gagal menyimpan password baru.';
                } else {
                    session_regenerate_id(true);
                    flash('success', 'Password administrator berhasil diubah.');
                    redirect('settings.php');
                }
                $stmt->close();
            }
        }
    } elseif ($action === 'save_site') {
        $siteInputs = [
            'site_name' => $_POST['site_name'] ?? '',
            'site_tagline' => $_POST['site_tagline'] ?? '',
            'site_description' => $_POST['site_description'] ?? '',
        ];
        if (count(array_filter($siteInputs, 'is_string')) !== count($siteInputs)) {
            $error = 'Data identitas website tidak valid.';
        } else {
            foreach ($siteInputs as $key => $value) {
                $siteForm[$key] = trim($value);
            }
        }

        if ($error === '') {
            if ($siteForm['site_name'] === '' || mb_strlen($siteForm['site_name']) > 100) {
                $error = 'Nama website wajib diisi dan maksimal 100 karakter.';
            } elseif ($siteForm['site_tagline'] === '' || mb_strlen($siteForm['site_tagline']) > 150) {
                $error = 'Tagline wajib diisi dan maksimal 150 karakter.';
            } elseif (mb_strlen($siteForm['site_description']) > 255) {
                $error = 'Deskripsi website maksimal 255 karakter.';
            } elseif (!$conn->begin_transaction()) {
                $error = 'Gagal memulai penyimpanan pengaturan website.';
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO app_settings (setting_key, setting_value)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
                if (!$stmt) {
                    $conn->rollback();
                    $error = 'Gagal menyiapkan penyimpanan pengaturan website.';
                } else {
                    foreach ($siteForm as $key => $value) {
                        $stmt->bind_param('ss', $key, $value);
                        if (!$stmt->execute()) {
                            $error = 'Gagal menyimpan pengaturan website.';
                            break;
                        }
                    }
                    $stmt->close();

                    if ($error !== '') {
                        $conn->rollback();
                    } elseif (!$conn->commit()) {
                        $conn->rollback();
                        $error = 'Gagal menyimpan pengaturan website.';
                    }
                }
            }
        }

        if ($error === '') {
            flash('success', 'Identitas website berhasil diperbarui.');
            redirect('settings.php');
        }
    } else {
        http_response_code(400);
        exit('Jenis pengaturan tidak valid.');
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-sliders"></i> Pengaturan</h1>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= e($error) ?></div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= e($success) ?></div>
<?php endif; ?>

<div class="settings-stack">
    <section class="card settings-card">
        <div class="card-header">
            <div>
                <h2><i class="fas fa-user-gear"></i> Akun Administrator</h2>
                <p class="card-title-sub">Perbarui nama dan email akun administrator.</p>
            </div>
        </div>
        <form method="POST">
            <div class="card-body">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['settings_csrf']) ?>">
                <input type="hidden" name="action" value="save_account">
                <div class="form-row">
                    <div class="form-group">
                        <label for="nama"><i class="fas fa-user"></i> Nama</label>
                        <input type="text" id="nama" name="nama" maxlength="100" required value="<?= e($accountName) ?>">
                    </div>
                    <div class="form-group">
                        <label for="email"><i class="fas fa-envelope"></i> Email</label>
                        <input type="email" id="email" name="email" maxlength="100" required value="<?= e($accountEmail) ?>">
                    </div>
                </div>
                <div class="settings-actions">
                    <p>Perubahan nama dan email juga diperbarui pada profil administrator.</p>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Akun</button>
                </div>
            </div>
        </form>
    </section>

    <section class="card settings-card">
        <div class="card-header">
            <div>
                <h2><i class="fas fa-lock"></i> Keamanan Akun</h2>
                <p class="card-title-sub">Ganti password untuk menjaga keamanan akun administrator.</p>
            </div>
        </div>
        <form method="POST">
            <div class="card-body">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['settings_csrf']) ?>">
                <input type="hidden" name="action" value="change_password">
                <div class="form-row">
                    <div class="form-group">
                        <label for="current_password">Password Saat Ini</label>
                        <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                    </div>
                    <div class="form-group">
                        <label for="new_password">Password Baru</label>
                        <input type="password" id="new_password" name="new_password" minlength="8" autocomplete="new-password" required>
                    </div>
                </div>
                <div class="form-group">
                    <label for="confirm_password">Konfirmasi Password Baru</label>
                    <input type="password" id="confirm_password" name="confirm_password" minlength="8" autocomplete="new-password" required>
                </div>
                <div class="settings-actions">
                    <p>Password baru harus terdiri dari minimal 8 karakter.</p>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-key"></i> Ganti Password</button>
                </div>
            </div>
        </form>
    </section>

    <section class="card settings-card">
        <div class="card-header">
            <div>
                <h2><i class="fas fa-globe"></i> Identitas Website</h2>
                <p class="card-title-sub">Atur nama, tagline, dan deskripsi yang ditampilkan di website.</p>
            </div>
        </div>
        <form method="POST">
            <div class="card-body">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['settings_csrf']) ?>">
                <input type="hidden" name="action" value="save_site">
                <div class="form-row">
                    <div class="form-group">
                        <label for="site_name">Nama Website</label>
                        <input type="text" id="site_name" name="site_name" maxlength="100" required value="<?= e($siteForm['site_name']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="site_tagline">Tagline</label>
                        <input type="text" id="site_tagline" name="site_tagline" maxlength="150" required value="<?= e($siteForm['site_tagline']) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label for="site_description">Deskripsi Website</label>
                    <textarea id="site_description" name="site_description" maxlength="255"><?= e($siteForm['site_description']) ?></textarea>
                </div>
                <div class="settings-actions">
                    <p>Nama dan tagline digunakan pada judul browser, navbar, dan footer.</p>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Identitas</button>
                </div>
            </div>
        </form>
    </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
