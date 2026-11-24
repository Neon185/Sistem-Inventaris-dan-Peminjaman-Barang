<?php
// Endpoint JSON: tambah/hapus barang favorit milik user yang sedang login.
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json; charset=utf-8');

function jsonOut($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

if (!isLoggedIn() || isAdmin()) jsonOut(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonOut(['ok' => false, 'message' => 'Metode tidak valid.'], 405);
if (!csrfValid($_POST['csrf_token'] ?? '')) jsonOut(['ok' => false, 'message' => 'Token tidak valid. Muat ulang halaman.'], 403);

$userId = (int)$_SESSION['user_id'];
$barangId = (int)($_POST['barang_id'] ?? 0);
if ($barangId <= 0) jsonOut(['ok' => false, 'message' => 'Barang tidak valid.'], 422);

$cek = $conn->prepare("SELECT id FROM barang WHERE id = ?");
$cek->bind_param('i', $barangId);
$cek->execute();
if ($cek->get_result()->num_rows === 0) jsonOut(['ok' => false, 'message' => 'Barang tidak ditemukan.'], 404);
$cek->close();

$ada = $conn->prepare("SELECT 1 FROM favorit WHERE user_id = ? AND barang_id = ?");
$ada->bind_param('ii', $userId, $barangId);
$ada->execute();
$sudah = $ada->get_result()->num_rows > 0;
$ada->close();

if ($sudah) {
    $stmt = $conn->prepare("DELETE FROM favorit WHERE user_id = ? AND barang_id = ?");
} else {
    $stmt = $conn->prepare("INSERT INTO favorit (user_id, barang_id) VALUES (?, ?)");
}
$stmt->bind_param('ii', $userId, $barangId);
$stmt->execute();
$stmt->close();

jsonOut(['ok' => true, 'favorit' => !$sudah]);
