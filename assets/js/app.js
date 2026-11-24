// ============================================================
// AssetHub - Main JavaScript
// ============================================================

// --- Toast notification (pengganti alert) ---
function toast(message, type, action) {
    var wrap = document.getElementById('toastWrap');
    if (!wrap) {
        wrap = document.createElement('div');
        wrap.id = 'toastWrap';
        wrap.className = 'toast-wrap';
        wrap.setAttribute('aria-live', 'polite');
        document.body.appendChild(wrap);
    }
    var el = document.createElement('div');
    el.className = 'toast toast-' + (type || 'info');
    var icons = { success: 'fa-circle-check', danger: 'fa-circle-exclamation', warning: 'fa-triangle-exclamation', info: 'fa-circle-info' };
    var icon = document.createElement('i');
    icon.className = 'fas ' + (icons[type] || icons.info);
    var text = document.createElement('span');
    text.textContent = message;
    el.appendChild(icon);
    el.appendChild(text);
    if (action && action.href) {
        var a = document.createElement('a');
        a.href = action.href;
        a.textContent = action.label || 'Lihat';
        el.appendChild(a);
    }
    wrap.appendChild(el);
    requestAnimationFrame(function () { el.classList.add('show'); });
    setTimeout(function () {
        el.classList.remove('show');
        setTimeout(function () { el.remove(); }, 300);
    }, 4000);
}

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

// --- Keranjang peminjaman (tersimpan di sessionStorage agar tidak hilang saat pindah halaman) ---
var CART_KEY = 'assethub_cart';
var cart = [];

function loadCart() {
    try {
        var raw = sessionStorage.getItem(CART_KEY);
        var data = raw ? JSON.parse(raw) : [];
        cart = Array.isArray(data) ? data : [];
    } catch (err) { cart = []; }
}

function saveCart() {
    try { sessionStorage.setItem(CART_KEY, JSON.stringify(cart)); } catch (err) {}
}

function clearCart() {
    cart = [];
    try { sessionStorage.removeItem(CART_KEY); } catch (err) {}
    renderCart();
}

function escapeHtml(str) {
    return String(str).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function addToCart(id, nama, stok) {
    id = parseInt(id, 10);
    stok = parseInt(stok, 10);
    var existing = cart.find(function (item) { return item.id === id; });
    if (existing) {
        toast('"' + nama + '" sudah ada di keranjang peminjaman.', 'warning');
        return;
    }
    cart.push({ id: id, nama: nama, stok: stok, jumlah: 1 });
    saveCart();
    renderCart();
    var onPinjam = !!document.getElementById('cart-items');
    toast('"' + nama + '" ditambahkan ke keranjang.', 'success',
        onPinjam ? null : { href: 'peminjaman.php', label: 'Lihat keranjang' });
}

function removeFromCart(id) {
    cart = cart.filter(function (item) { return item.id !== id; });
    saveCart();
    renderCart();
}

function updateQty(id, qty) {
    var item = cart.find(function (item) { return item.id === id; });
    if (item) {
        qty = parseInt(qty, 10);
        if (isNaN(qty) || qty < 1) qty = 1;
        if (qty > item.stok) {
            toast('Jumlah melebihi stok tersedia (' + item.stok + ').', 'warning');
            qty = item.stok;
        }
        item.jumlah = qty;
    }
    saveCart();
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

    cart.forEach(function (item) {
        html += '<div class="cart-item">' +
            '<span class="cart-item-name">' + escapeHtml(item.nama) + '</span>' +
            '<div class="cart-item-qty">' +
            '<input type="number" min="1" max="' + item.stok + '" value="' + item.jumlah + '" onchange="updateQty(' + item.id + ', this.value)">' +
            '<button type="button" class="btn-remove" onclick="removeFromCart(' + item.id + ')" aria-label="Hapus"><i class="fas fa-times-circle"></i></button>' +
            '</div></div>';

        hiddenHtml += '<input type="hidden" name="barang_id[]" value="' + item.id + '">' +
            '<input type="hidden" name="jumlah[]" value="' + item.jumlah + '">';
    });

    container.innerHTML = html;
    if (hiddenInputs) hiddenInputs.innerHTML = hiddenHtml;
    if (cartCount) cartCount.textContent = cart.length;
}

loadCart();
document.addEventListener('DOMContentLoaded', renderCart);
