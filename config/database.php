<?php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'sistem_peminjaman');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function redirect($url) {
    header("Location: $url");
    exit;
}

function flash($key, $message = null) {
    if ($message) {
        $_SESSION['flash_' . $key] = $message;
    } else {
        $msg = $_SESSION['flash_' . $key] ?? null;
        unset($_SESSION['flash_' . $key]);
        return $msg;
    }
}

function e($str) {
    return htmlspecialchars((string)($str ?? ''), ENT_QUOTES, 'UTF-8');
}

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
            http_response_code(403);
            die('Token keamanan tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman dan coba lagi.');
        }
    }
}

function getSiteSettings($conn) {
    static $siteSettings = null;
    if ($siteSettings !== null) {
        return $siteSettings;
    }

    $siteSettings = [
        'site_name' => 'AssetHub',
        'site_tagline' => 'Peminjaman Barang',
        'site_description' => 'Sistem inventaris dan peminjaman barang.',
    ];
    $tableCheck = $conn->query("
        SELECT 1
        FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name = 'app_settings'
        LIMIT 1
    ");
    if (!$tableCheck) {
        throw new RuntimeException('Gagal memeriksa tabel pengaturan aplikasi: ' . $conn->error);
    }
    if ($tableCheck->num_rows === 0) {
        return $siteSettings;
    }

    $settings = $conn->query("
        SELECT setting_key, setting_value
        FROM app_settings
        WHERE setting_key IN ('site_name', 'site_tagline', 'site_description')
    ");
    if (!$settings) {
        throw new RuntimeException('Gagal memuat pengaturan aplikasi: ' . $conn->error);
    }
    while ($setting = $settings->fetch_assoc()) {
        if (array_key_exists($setting['setting_key'], $siteSettings)) {
            $siteSettings[$setting['setting_key']] = $setting['setting_value'];
        }
    }
    return $siteSettings;
}

function statusLabel($status) {
    $labels = [
        'pending'  => 'Menunggu',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'borrowed' => 'Dipinjam',
        'returned' => 'Dikembalikan',
    ];
    return $labels[$status] ?? ucfirst($status);
}

// Barang yang paling sering dipinjam (hanya pengajuan yang sudah disetujui / dipinjam / dikembalikan)
function topBarang($conn, $limit = 7) {
    $limit = max(1, (int)$limit);
    $res = $conn->query("
        SELECT b.nama_barang, SUM(pd.jumlah) AS total, COUNT(DISTINCT p.id) AS kali
        FROM peminjaman_detail pd
        JOIN peminjaman p ON p.id = pd.peminjaman_id
        JOIN barang b ON b.id = pd.barang_id
        WHERE p.status IN ('approved','borrowed','returned')
        GROUP BY b.id, b.nama_barang
        ORDER BY total DESC, kali DESC
        LIMIT $limit
    ");
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $rows[] = ['nama' => $r['nama_barang'], 'total' => (int)$r['total'], 'kali' => (int)$r['kali']];
    }
    return $rows;
}

// ============================================================
// Zona waktu, migrasi otomatis, dan helper tambahan
// ============================================================
date_default_timezone_set('Asia/Jakarta');

function dbColumnExists($conn, $table, $column) {
    $stmt = $conn->prepare("
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?
        LIMIT 1
    ");
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Menambah kolom/tabel baru secara otomatis (aman dijalankan berulang kali).
// Hanya dijalankan sekali per sesi login supaya tidak membebani setiap halaman.
function ensureSchema($conn) {
    $version = 2;
    if (($_SESSION['schema_version'] ?? 0) >= $version) {
        return;
    }
    try {
        if (!dbColumnExists($conn, 'users', 'foto')) {
            $conn->query("ALTER TABLE users ADD COLUMN foto VARCHAR(255) DEFAULT NULL");
        }
        if (!dbColumnExists($conn, 'peminjaman', 'disetujui_at')) {
            $conn->query("ALTER TABLE peminjaman ADD COLUMN disetujui_at DATETIME DEFAULT NULL");
        }
        if (!dbColumnExists($conn, 'peminjaman', 'diserahkan_at')) {
            $conn->query("ALTER TABLE peminjaman ADD COLUMN diserahkan_at DATETIME DEFAULT NULL");
        }
        if (!dbColumnExists($conn, 'peminjaman_detail', 'kondisi_kembali')) {
            $conn->query("ALTER TABLE peminjaman_detail ADD COLUMN kondisi_kembali ENUM('baik','rusak_ringan','rusak_berat') DEFAULT NULL");
        }
        $conn->query("
            CREATE TABLE IF NOT EXISTS favorit (
                user_id INT NOT NULL,
                barang_id INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, barang_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (barang_id) REFERENCES barang(id) ON DELETE CASCADE
            ) ENGINE=InnoDB
        ");
        $conn->query("
            CREATE TABLE IF NOT EXISTS log_aktivitas (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT DEFAULT NULL,
                nama VARCHAR(100) NOT NULL,
                role VARCHAR(20) NOT NULL DEFAULT '',
                aksi VARCHAR(40) NOT NULL,
                detail VARCHAR(255) NOT NULL DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_log_created (created_at),
                INDEX idx_log_aksi (aksi)
            ) ENGINE=InnoDB
        ");
        $_SESSION['schema_version'] = $version;
    } catch (Throwable $ex) {
        error_log('ensureSchema gagal: ' . $ex->getMessage());
    }
}
ensureSchema($conn);

// Catat aktivitas (admin maupun user). Kegagalan mencatat tidak boleh menghentikan aplikasi.
function logAktivitas($conn, $aksi, $detail = '') {
    try {
        $uid  = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
        $nama = $_SESSION['nama'] ?? 'Sistem';
        $role = $_SESSION['role'] ?? '';
        $detail = mb_substr($detail, 0, 255);
        $stmt = $conn->prepare("INSERT INTO log_aktivitas (user_id, nama, role, aksi, detail) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param('issss', $uid, $nama, $role, $aksi, $detail);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $ex) {
        error_log('logAktivitas gagal: ' . $ex->getMessage());
    }
}

// Selisih hari dari hari ini ke tanggal (negatif = sudah lewat)
function sisaHari($tanggal) {
    $today = new DateTime('today');
    $target = new DateTime(date('Y-m-d', strtotime($tanggal)));
    return (int)$today->diff($target)->format('%r%a');
}

// [kelas, teks, ikon] untuk penanda tenggat pengembalian
function tenggatInfo($tanggalRencana) {
    $d = sisaHari($tanggalRencana);
    if ($d < 0)  return ['late',  'Terlambat ' . abs($d) . ' hari', 'fa-triangle-exclamation'];
    if ($d === 0) return ['today', 'Jatuh tempo hari ini', 'fa-bell'];
    if ($d <= 2) return ['soon',  'H-' . $d, 'fa-hourglass-half'];
    return ['ok', 'H-' . $d, 'fa-calendar-check'];
}

function tenggatChip($tanggalRencana) {
    [$kelas, $teks, $ikon] = tenggatInfo($tanggalRencana);
    return '<span class="due-chip due-' . $kelas . '"><i class="fas ' . $ikon . '"></i> ' . e($teks) . '</span>';
}

// ---------- Paginasi ----------
function paginate($total, $perPage = 10, $param = 'page') {
    $pages = max(1, (int)ceil($total / $perPage));
    $page = (int)($_GET[$param] ?? 1);
    $page = min(max(1, $page), $pages);
    return ['page' => $page, 'pages' => $pages, 'perPage' => $perPage, 'total' => (int)$total, 'offset' => ($page - 1) * $perPage];
}

function renderPager($pg, $param = 'page') {
    if ($pg['total'] < 1) return '';
    $query = $_GET;
    $link = function ($p) use ($query, $param) {
        $query[$param] = $p;
        return '?' . e(http_build_query($query));
    };
    $from = $pg['offset'] + 1;
    $to = min($pg['offset'] + $pg['perPage'], $pg['total']);
    $html = '<div class="pager"><span class="pager-info">Menampilkan ' . $from . '&ndash;' . $to . ' dari ' . $pg['total'] . '</span>';
    if ($pg['pages'] > 1) {
        $html .= '<nav class="pager-links" aria-label="Halaman">';
        $html .= $pg['page'] > 1
            ? '<a href="' . $link($pg['page'] - 1) . '" aria-label="Sebelumnya"><i class="fas fa-chevron-left"></i></a>'
            : '<span class="disabled"><i class="fas fa-chevron-left"></i></span>';
        $last = 0;
        for ($i = 1; $i <= $pg['pages']; $i++) {
            if ($i === 1 || $i === $pg['pages'] || abs($i - $pg['page']) <= 1) {
                if ($last && $i - $last > 1) $html .= '<span class="gap">&hellip;</span>';
                $html .= $i === $pg['page']
                    ? '<span class="current" aria-current="page">' . $i . '</span>'
                    : '<a href="' . $link($i) . '">' . $i . '</a>';
                $last = $i;
            }
        }
        $html .= $pg['page'] < $pg['pages']
            ? '<a href="' . $link($pg['page'] + 1) . '" aria-label="Berikutnya"><i class="fas fa-chevron-right"></i></a>'
            : '<span class="disabled"><i class="fas fa-chevron-right"></i></span>';
        $html .= '</nav>';
    }
    return $html . '</div>';
}

// ---------- Foto profil ----------
function avatarInner($foto, $prefix, $icon = 'fa-user') {
    if ($foto) {
        return '<img src="' . e($prefix . 'uploads/profil/' . rawurlencode($foto)) . '" alt="">';
    }
    return '<i class="fas ' . $icon . '" aria-hidden="true"></i>';
}

// Menyimpan foto yang diunggah. Mengembalikan nama file baru, atau null (cek $error).
function simpanFotoProfil($file, $userId, &$error) {
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Unggah foto gagal. Coba lagi dengan file yang lebih kecil.';
        return null;
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        $error = 'Ukuran foto maksimal 2 MB.';
        return null;
    }
    $info = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    if (!$info || !isset($types[$info[2]])) {
        $error = 'Format foto tidak didukung. Gunakan JPG, PNG, WebP, atau GIF.';
        return null;
    }
    $dir = __DIR__ . '/../uploads/profil/';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        $error = 'Folder penyimpanan foto tidak bisa dibuat.';
        return null;
    }
    $name = 'u' . (int)$userId . '_' . bin2hex(random_bytes(6)) . '.' . $types[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], $dir . $name)) {
        $error = 'Foto gagal disimpan di server.';
        return null;
    }
    return $name;
}

function hapusFotoProfil($filename) {
    if (!$filename) return;
    $path = __DIR__ . '/../uploads/profil/' . basename($filename);
    if (is_file($path)) {
        @unlink($path);
    }
}

// Token CSRF sederhana untuk form baru
function csrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfValid($token) {
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
?>
