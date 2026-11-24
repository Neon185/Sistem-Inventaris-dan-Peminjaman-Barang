<?php
require_once __DIR__ . '/config/database.php';
if (!isLoggedIn()) redirect('auth/login.php');

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    die('ID Peminjaman tidak valid.');
}

$siteSettings = getSiteSettings($conn);
$userId = (int)$_SESSION['user_id'];

// Check permission
$whereUser = isAdmin() ? "" : " AND p.user_id = $userId";
$stmt = $conn->prepare("
    SELECT p.*, u.nama as user_nama, u.email as user_email
    FROM peminjaman p
    JOIN users u ON p.user_id = u.id
    WHERE p.id = ? $whereUser
    LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$peminjaman = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$peminjaman) {
    die('Data peminjaman tidak ditemukan atau Anda tidak memiliki akses.');
}

// Get detail items
$stmtItems = $conn->prepare("
    SELECT pd.jumlah, b.nama_barang, b.kondisi, k.nama_kategori
    FROM peminjaman_detail pd
    JOIN barang b ON pd.barang_id = b.id
    LEFT JOIN kategori k ON b.kategori_id = k.id
    WHERE pd.peminjaman_id = ?
");
$stmtItems->bind_param("i", $id);
$stmtItems->execute();
$items = $stmtItems->get_result();
$stmtItems->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Peminjaman #<?= $peminjaman['id'] ?> - <?= e($siteSettings['site_name']) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', Arial, sans-serif;
            background: #f4f6f8;
            color: #1e293b;
            padding: 2rem 1rem;
        }
        .invoice-box {
            max-width: 800px;
            margin: auto;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 2.5rem;
            box-shadow: 0 4px 14px rgba(0,0,0,0.06);
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #18764a;
            padding-bottom: 1.5rem;
            margin-bottom: 1.5rem;
        }
        .brand h2 { color: #18764a; font-size: 1.6rem; font-weight: 800; }
        .brand p { color: #64748b; font-size: 0.9rem; }
        .doc-title { text-align: right; }
        .doc-title h3 { font-size: 1.25rem; font-weight: 700; color: #0f172a; }
        .doc-title span { color: #64748b; font-size: 0.9rem; }
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 2rem;
            font-size: 0.9rem;
        }
        .info-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 1rem 1.25rem;
        }
        .info-card h4 { font-size: 0.85rem; text-transform: uppercase; color: #18764a; margin-bottom: 0.5rem; letter-spacing: 0.05em; }
        .info-card p { line-height: 1.6; }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 1.5rem;
            font-size: 0.9rem;
        }
        table th {
            background: #18764a;
            color: #ffffff;
            text-align: left;
            padding: 0.75rem 1rem;
            font-weight: 600;
        }
        table td {
            padding: 0.75rem 1rem;
            border-bottom: 1px solid #e2e8f0;
        }
        .badge {
            display: inline-block;
            padding: 0.2rem 0.6rem;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: capitalize;
        }
        .badge-pending { background: #fef3c7; color: #92400e; }
        .badge-approved { background: #dcfce7; color: #166534; }
        .badge-borrowed { background: #e0f2fe; color: #075985; }
        .badge-returned { background: #dcfce7; color: #166534; }
        .badge-rejected { background: #fee2e2; color: #991b1b; }
        .notes {
            background: #f8fafc;
            border-left: 4px solid #18764a;
            padding: 0.85rem 1.25rem;
            margin-bottom: 2.5rem;
            font-size: 0.88rem;
        }
        .signatures {
            display: flex;
            justify-content: space-between;
            margin-top: 3rem;
            padding-top: 1rem;
            text-align: center;
        }
        .sign-col { width: 220px; }
        .sign-line {
            margin-top: 4.5rem;
            border-top: 1px solid #334155;
            font-weight: 600;
            padding-top: 0.4rem;
        }
        .actions-bar {
            max-width: 800px;
            margin: 0 auto 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.6rem 1.2rem;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: none;
        }
        .btn-primary { background: #18764a; color: #fff; }
        .btn-outline { background: #fff; color: #334155; border: 1px solid #cbd5e1; }
        @media print {
            body { background: #fff; padding: 0; }
            .invoice-box { border: none; box-shadow: none; padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>

<div class="actions-bar no-print">
    <a href="javascript:history.back()" class="btn btn-outline"><i class="fas fa-arrow-left"></i> Kembali</a>
    <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> Cetak / Unduh PDF</button>
</div>

<div class="invoice-box">
    <div class="header">
        <div class="brand">
            <h2><?= e($siteSettings['site_name']) ?></h2>
            <p><?= e($siteSettings['site_tagline']) ?></p>
        </div>
        <div class="doc-title">
            <h3>SURAT BUKTI PEMINJAMAN</h3>
            <span>No: #PEM-<?= str_pad($peminjaman['id'], 5, '0', STR_PAD_LEFT) ?></span>
        </div>
    </div>

    <div class="info-grid">
        <div class="info-card">
            <h4>Identitas Peminjam</h4>
            <p><strong>Nama:</strong> <?= e($peminjaman['user_nama']) ?></p>
            <p><strong>Email:</strong> <?= e($peminjaman['user_email']) ?></p>
            <p><strong>Keperluan:</strong> <?= e($peminjaman['keperluan']) ?></p>
        </div>
        <div class="info-card">
            <h4>Detail Transaksi</h4>
            <p><strong>Tanggal Pinjam:</strong> <?= date('d F Y', strtotime($peminjaman['tanggal_pinjam'])) ?></p>
            <p><strong>Batas Kembali:</strong> <?= date('d F Y', strtotime($peminjaman['tanggal_kembali_rencana'])) ?></p>
            <p><strong>Kembali Aktual:</strong> <?= $peminjaman['tanggal_kembali_aktual'] ? date('d F Y', strtotime($peminjaman['tanggal_kembali_aktual'])) : '-' ?></p>
            <p><strong>Status:</strong> <span class="badge badge-<?= $peminjaman['status'] ?>"><?= ucfirst($peminjaman['status']) ?></span></p>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 50px;">No</th>
                <th>Nama Barang</th>
                <th>Kategori</th>
                <th>Kondisi</th>
                <th style="text-align: right; width: 100px;">Jumlah Unit</th>
            </tr>
        </thead>
        <tbody>
            <?php $no = 1; $totalQty = 0; while ($item = $items->fetch_assoc()): $totalQty += $item['jumlah']; ?>
            <tr>
                <td><?= $no++ ?></td>
                <td><strong><?= e($item['nama_barang']) ?></strong></td>
                <td><?= e($item['nama_kategori'] ?: '-') ?></td>
                <td><?= ucfirst(str_replace('_', ' ', $item['kondisi'])) ?></td>
                <td style="text-align: right; font-weight: 700;"><?= $item['jumlah'] ?> unit</td>
            </tr>
            <?php endwhile; ?>
        </tbody>
        <tfoot>
            <tr style="background:#f8fafc; font-weight:bold;">
                <td colspan="4" style="text-align: right;">Total Barang Dipinjam:</td>
                <td style="text-align: right; color:#18764a; font-size:1.05rem;"><?= $totalQty ?> unit</td>
            </tr>
        </tfoot>
    </table>

    <?php if ($peminjaman['catatan_pengembalian']): ?>
        <div class="notes">
            <strong>Catatan Pengembalian:</strong> <?= e($peminjaman['catatan_pengembalian']) ?>
        </div>
    <?php endif; ?>

    <div class="signatures">
        <div class="sign-col">
            <p>Yang Menyerahkan,</p>
            <p style="font-size:0.8rem; color:#64748b;">Petugas Inventaris</p>
            <div class="sign-line">( ............................................ )</div>
        </div>
        <div class="sign-col">
            <p>Yang Menerima,</p>
            <p style="font-size:0.8rem; color:#64748b;">Peminjam Barang</p>
            <div class="sign-line"><?= e($peminjaman['user_nama']) ?></div>
        </div>
    </div>
</div>

</body>
</html>
