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
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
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
