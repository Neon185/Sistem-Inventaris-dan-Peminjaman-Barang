// ============================================================
// AssetHub - Main JavaScript
// ============================================================

document.addEventListener('DOMContentLoaded', function() {

    // --- Sidebar: collapse (desktop) / slide-in (mobile) ---
    var toggleBtn = document.getElementById('sidebarToggle');
    var backdrop = document.getElementById('sidebarBackdrop');
    var isMobile = function() { return window.innerWidth <= 992; };

    try {
        if (localStorage.getItem('sidebarCollapsed') === '1') {
            document.body.classList.add('sidebar-collapsed');
        }
    } catch (err) {}

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function() {
            if (isMobile()) {
                document.body.classList.toggle('sidebar-open');
            } else {
                var collapsed = document.body.classList.toggle('sidebar-collapsed');
                try { localStorage.setItem('sidebarCollapsed', collapsed ? '1' : '0'); } catch (err) {}
            }
        });
    }
    if (backdrop) {
        backdrop.addEventListener('click', function() {
            document.body.classList.remove('sidebar-open');
        });
    }

    // --- Auto-hide alerts after 5 seconds ---
    document.querySelectorAll('.alert').forEach(function(alert) {
        setTimeout(function() {
            alert.style.transition = 'opacity 0.5s ease';
            alert.style.opacity = '0';
            setTimeout(function() { alert.remove(); }, 500);
        }, 5000);
    });

    // --- Confirm delete ---
    document.querySelectorAll('.btn-delete').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            if (!confirm('Apakah Anda yakin ingin menghapus data ini?')) {
                e.preventDefault();
            }
        });
    });

    // --- Modal open/close ---
    document.querySelectorAll('[data-modal]').forEach(function(trigger) {
        trigger.addEventListener('click', function() {
            var modalId = this.getAttribute('data-modal');
            var modal = document.getElementById(modalId);
            if (modal) modal.classList.add('active');
        });
    });

    document.querySelectorAll('.modal-close, .modal-cancel').forEach(function(btn) {
        btn.addEventListener('click', function() {
            this.closest('.modal-overlay').classList.remove('active');
        });
    });

    document.querySelectorAll('.modal-overlay').forEach(function(overlay) {
        overlay.addEventListener('click', function(e) {
            if (e.target === this) {
                this.classList.remove('active');
            }
        });
    });
});

// --- Cart functionality for peminjaman ---
var cart = [];

function addToCart(id, nama, stok) {
    var existing = cart.find(function(item) { return item.id === id; });
    if (existing) {
        alert('Barang sudah ada di keranjang peminjaman.');
        return;
    }
    cart.push({ id: id, nama: nama, stok: stok, jumlah: 1 });
    renderCart();
}

function removeFromCart(id) {
    cart = cart.filter(function(item) { return item.id !== id; });
    renderCart();
}

function updateQty(id, qty) {
    var item = cart.find(function(item) { return item.id === id; });
    if (item) {
        qty = parseInt(qty);
        if (qty < 1) qty = 1;
        if (qty > item.stok) {
            alert('Jumlah melebihi stok tersedia (' + item.stok + ')');
            qty = item.stok;
        }
        item.jumlah = qty;
    }
    renderCart();
}

function renderCart() {
    var container = document.getElementById('cart-items');
    var hiddenInputs = document.getElementById('cart-hidden-inputs');
    var cartCount = document.getElementById('cart-count');

    if (!container) return;

    if (cart.length === 0) {
        container.innerHTML = '<div class="empty-state"><i class="fas fa-shopping-cart"></i><p>Belum ada barang dipilih</p></div>';
        if (hiddenInputs) hiddenInputs.innerHTML = '';
        if (cartCount) cartCount.textContent = '0';
        return;
    }

    var html = '';
    var hiddenHtml = '';

    cart.forEach(function(item, index) {
        html += '<div class="cart-item">' +
            '<span class="cart-item-name">' + item.nama + '</span>' +
            '<div class="cart-item-qty">' +
            '<input type="number" min="1" max="' + item.stok + '" value="' + item.jumlah + '" onchange="updateQty(' + item.id + ', this.value)">' +
            '<button type="button" class="btn-remove" onclick="removeFromCart(' + item.id + ')"><i class="fas fa-times-circle"></i></button>' +
            '</div></div>';

        hiddenHtml += '<input type="hidden" name="barang_id[]" value="' + item.id + '">' +
            '<input type="hidden" name="jumlah[]" value="' + item.jumlah + '">';
    });

    container.innerHTML = html;
    if (hiddenInputs) hiddenInputs.innerHTML = hiddenHtml;
    if (cartCount) cartCount.textContent = cart.length;
}
