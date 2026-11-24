<?php
require_once __DIR__ . '/../config/database.php';
if (!isLoggedIn() || isAdmin()) redirect('../auth/login.php');

$userId = (int)$_SESSION['user_id'];

// Cek ketersediaan pada tanggal tertentu (opsional)
$tanggal = $_GET['tanggal'] ?? '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || strtotime($tanggal) === false || $tanggal < date('Y-m-d')) {
    $tanggal = '';
}

$kategoris = [];
$resKat = $conn->query("SELECT * FROM kategori ORDER BY nama_kategori");
while ($k = $resKat->fetch_assoc()) $kategoris[] = $k;

// Barang + status favorit
$stmt = $conn->prepare("
    SELECT b.*, k.nama_kategori, (f.user_id IS NOT NULL) AS is_fav
    FROM barang b
    LEFT JOIN kategori k ON b.kategori_id = k.id
    LEFT JOIN favorit f ON f.barang_id = b.id AND f.user_id = ?
    ORDER BY b.nama_barang
");
$stmt->bind_param('i', $userId);
$stmt->execute();
$barangRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Barang populer: 3 teratas berdasarkan total unit yang pernah disetujui/dipinjam/dikembalikan
$populer = [];
$resPop = $conn->query("
    SELECT pd.barang_id
    FROM peminjaman_detail pd JOIN peminjaman p ON p.id = pd.peminjaman_id
    WHERE p.status IN ('approved','borrowed','returned')
    GROUP BY pd.barang_id
    ORDER BY SUM(pd.jumlah) DESC
    LIMIT 3
");
while ($r = $resPop->fetch_assoc()) $populer[(int)$r['barang_id']] = true;

// Ketersediaan pada tanggal terpilih:
// tersedia(D) = stok_tersedia + (unit yang sedang keluar sekarang) - (unit yang masih keluar pada tanggal D)
$keluarSekarang = [];
$keluarPadaTanggal = [];
if ($tanggal !== '') {
    $res = $conn->query("
        SELECT pd.barang_id, SUM(pd.jumlah) AS n
        FROM peminjaman_detail pd JOIN peminjaman p ON p.id = pd.peminjaman_id
        WHERE p.status IN ('approved','borrowed')
        GROUP BY pd.barang_id
    ");
    while ($r = $res->fetch_assoc()) $keluarSekarang[(int)$r['barang_id']] = (int)$r['n'];

    $st = $conn->prepare("
        SELECT pd.barang_id, SUM(pd.jumlah) AS n
        FROM peminjaman_detail pd JOIN peminjaman p ON p.id = pd.peminjaman_id
        WHERE (p.status = 'borrowed' AND p.tanggal_pinjam <= ?)
           OR (p.status = 'approved' AND p.tanggal_pinjam <= ? AND p.tanggal_kembali_rencana >= ?)
        GROUP BY pd.barang_id
    ");
    $st->bind_param('sss', $tanggal, $tanggal, $tanggal);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) $keluarPadaTanggal[(int)$r['barang_id']] = (int)$r['n'];
    $st->close();
}

$tanggalLabel = $tanggal !== '' ? date('d/m/Y', strtotime($tanggal)) : '';
$token = csrfToken();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-table-cells-large"></i> Katalog Barang</h1>
    <a href="peminjaman.php" class="btn btn-outline"><i class="fas fa-hand-holding"></i> Ke Form Peminjaman</a>
</div>

<!-- Toolbar -->
<div class="card mb-2">
    <div class="card-body catalog-toolbar">
        <div class="catalog-toolbar-row">
            <div class="search-field">
                <i class="fas fa-search"></i>
                <input type="text" id="katSearch" placeholder="Cari barang, otomatis saat mengetik..." autocomplete="off">
            </div>
            <form method="GET" class="date-check" id="formTanggal">
                <label for="tanggal"><i class="fas fa-calendar-check"></i> Cek ketersediaan tanggal</label>
                <input type="date" id="tanggal" name="tanggal" min="<?= date('Y-m-d') ?>" value="<?= e($tanggal) ?>">
                <?php if ($tanggal !== ''): ?><a href="katalog.php" class="btn btn-outline btn-sm" title="Hapus tanggal"><i class="fas fa-xmark"></i></a><?php endif; ?>
            </form>
        </div>

        <div class="chip-row" id="chipRow">
            <button type="button" class="chip active" data-kat="0">Semua</button>
            <?php foreach ($kategoris as $kat): ?>
                <button type="button" class="chip" data-kat="<?= (int)$kat['id'] ?>"><?= e($kat['nama_kategori']) ?></button>
            <?php endforeach; ?>
            <span class="chip-sep"></span>
            <button type="button" class="chip chip-toggle" id="chipTersedia"><i class="fas fa-circle-check"></i> Hanya tersedia</button>
            <button type="button" class="chip chip-toggle" id="chipFav"><i class="fas fa-heart"></i> Favorit saya</button>
        </div>
        <?php if ($tanggal !== ''): ?>
        <p class="catalog-hint"><i class="fas fa-circle-info"></i> Menampilkan perkiraan stok yang tersedia pada <strong><?= e($tanggalLabel) ?></strong>, berdasarkan peminjaman yang sudah disetujui atau sedang berjalan.</p>
        <?php endif; ?>
        <p class="catalog-count" id="katCount" aria-live="polite"></p>
    </div>
</div>

<!-- Grid katalog -->
<div class="catalog-grid" id="katGrid">
    <?php foreach ($barangRows as $barang):
        $bid = (int)$barang['id'];
        if ($tanggal !== '') {
            $efektif = max(0, min((int)$barang['stok_total'], (int)$barang['stok_tersedia'] + ($keluarSekarang[$bid] ?? 0) - ($keluarPadaTanggal[$bid] ?? 0)));
        } else {
            $efektif = (int)$barang['stok_tersedia'];
        }
        $isFav = (int)$barang['is_fav'] === 1;
    ?>
    <div class="catalog-card"
         data-nama="<?= e(mb_strtolower($barang['nama_barang'])) ?>"
         data-desc="<?= e(mb_strtolower($barang['deskripsi'] ?? '')) ?>"
         data-kat="<?= (int)$barang['kategori_id'] ?>"
         data-stok="<?= $efektif ?>"
         data-fav="<?= $isFav ? '1' : '0' ?>">
        <div class="catalog-img">
            <?php if ($barang['gambar']): ?>
                <img src="../uploads/<?= e($barang['gambar']) ?>" alt="<?= e($barang['nama_barang']) ?>" loading="lazy">
            <?php else: ?>
                <i class="fas fa-box-open"></i>
            <?php endif; ?>
            <?php if (isset($populer[$bid])): ?>
                <span class="pop-badge"><i class="fas fa-fire"></i> Populer</span>
            <?php endif; ?>
            <button type="button" class="fav-btn<?= $isFav ? ' active' : '' ?>" data-id="<?= $bid ?>"
                    aria-label="Favorit" aria-pressed="<?= $isFav ? 'true' : 'false' ?>">
                <i class="fas fa-heart"></i>
            </button>
        </div>
        <div class="catalog-info">
            <h3><?= e($barang['nama_barang']) ?></h3>
            <p><?= e($barang['deskripsi'] ?: 'Tidak ada deskripsi') ?></p>
            <div class="catalog-meta">
                <span class="badge badge-<?= e($barang['kondisi']) ?>"><?= e(ucfirst(str_replace('_', ' ', $barang['kondisi']))) ?></span>
                <span class="stock-info <?= $efektif > 0 ? 'available' : 'empty' ?>">
                    <i class="fas fa-cubes"></i>
                    <?php if ($tanggal !== ''): ?>
                        Tersedia <?= $efektif ?>/<?= (int)$barang['stok_total'] ?>
                    <?php else: ?>
                        Stok: <?= (int)$barang['stok_tersedia'] ?>/<?= (int)$barang['stok_total'] ?>
                    <?php endif; ?>
                </span>
            </div>
            <div class="mt-1">
                <small style="color:var(--secondary);"><i class="fas fa-tag"></i> <?= e($barang['nama_kategori']) ?></small>
            </div>
            <?php if ($efektif > 0): ?>
            <button type="button" class="btn btn-primary btn-full mt-2 btn-add-cart"
                    data-id="<?= $bid ?>" data-nama="<?= e($barang['nama_barang']) ?>" data-stok="<?= $efektif ?>">
                <i class="fas fa-plus"></i> Tambah ke Peminjaman
            </button>
            <?php else: ?>
            <button type="button" class="btn btn-full mt-2" disabled style="background:var(--gray-light); color:var(--gray); cursor:not-allowed;">
                <i class="fas fa-ban"></i> <?= $tanggal !== '' ? 'Tidak tersedia di tanggal ini' : 'Stok Habis' ?>
            </button>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="card" id="katEmpty" hidden>
    <div class="card-body">
        <div class="empty-state">
            <i class="fas fa-search"></i>
            <h3>Barang tidak ditemukan</h3>
            <p id="katEmptyMsg">Coba ubah kata kunci atau filter</p>
        </div>
    </div>
</div>

<script>
(function () {
    var CSRF = <?= json_encode($token) ?>;
    var grid = document.getElementById('katGrid');
    var cards = Array.prototype.slice.call(grid.querySelectorAll('.catalog-card'));
    var search = document.getElementById('katSearch');
    var chipRow = document.getElementById('chipRow');
    var chipTersedia = document.getElementById('chipTersedia');
    var chipFav = document.getElementById('chipFav');
    var count = document.getElementById('katCount');
    var empty = document.getElementById('katEmpty');
    var emptyMsg = document.getElementById('katEmptyMsg');
    var state = { q: '', kat: '0', tersedia: false, fav: false };

    function apply() {
        var shown = 0;
        cards.forEach(function (c) {
            var ok = true;
            if (state.q && (c.dataset.nama + ' ' + c.dataset.desc).indexOf(state.q) === -1) ok = false;
            if (ok && state.kat !== '0' && c.dataset.kat !== state.kat) ok = false;
            if (ok && state.tersedia && parseInt(c.dataset.stok, 10) <= 0) ok = false;
            if (ok && state.fav && c.dataset.fav !== '1') ok = false;
            c.hidden = !ok;
            if (ok) shown++;
        });
        count.textContent = 'Menampilkan ' + shown + ' dari ' + cards.length + ' barang';
        empty.hidden = shown !== 0;
        grid.hidden = shown === 0;
        if (shown === 0) {
            emptyMsg.textContent = state.fav && !cards.some(function (c) { return c.dataset.fav === '1'; })
                ? 'Kamu belum punya barang favorit. Tekan ikon hati pada barang yang sering dipinjam.'
                : 'Coba ubah kata kunci atau filter';
        }
    }

    search.addEventListener('input', function () {
        state.q = search.value.trim().toLowerCase();
        apply();
    });

    chipRow.addEventListener('click', function (e) {
        var chip = e.target.closest('.chip');
        if (!chip) return;
        if (chip === chipTersedia) {
            state.tersedia = !state.tersedia;
            chip.classList.toggle('active', state.tersedia);
        } else if (chip === chipFav) {
            state.fav = !state.fav;
            chip.classList.toggle('active', state.fav);
        } else if (chip.dataset.kat !== undefined) {
            state.kat = chip.dataset.kat;
            chipRow.querySelectorAll('.chip[data-kat]').forEach(function (c) {
                c.classList.toggle('active', c === chip);
            });
        }
        apply();
    });

    // Tanggal: kirim otomatis saat dipilih
    var tanggal = document.getElementById('tanggal');
    tanggal.addEventListener('change', function () {
        if (tanggal.value) document.getElementById('formTanggal').submit();
    });

    // Tambah ke keranjang & favorit (delegasi klik)
    grid.addEventListener('click', function (e) {
        var add = e.target.closest('.btn-add-cart');
        if (add) {
            addToCart(add.dataset.id, add.dataset.nama, add.dataset.stok);
            return;
        }
        var fav = e.target.closest('.fav-btn');
        if (fav) toggleFav(fav);
    });

    function toggleFav(btn) {
        if (btn.disabled) return;
        btn.disabled = true;
        var body = new URLSearchParams();
        body.append('barang_id', btn.dataset.id);
        body.append('csrf_token', CSRF);
        fetch('favorit.php', { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.ok) { toast(data.message || 'Gagal menyimpan favorit.', 'danger'); return; }
                btn.classList.toggle('active', data.favorit);
                btn.setAttribute('aria-pressed', data.favorit ? 'true' : 'false');
                btn.closest('.catalog-card').dataset.fav = data.favorit ? '1' : '0';
                toast(data.favorit ? 'Ditambahkan ke favorit.' : 'Dihapus dari favorit.', data.favorit ? 'success' : 'info');
                apply();
            })
            .catch(function () { toast('Koneksi bermasalah. Coba lagi.', 'danger'); })
            .then(function () { btn.disabled = false; });
    }

    apply();
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
