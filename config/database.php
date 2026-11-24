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
?>
