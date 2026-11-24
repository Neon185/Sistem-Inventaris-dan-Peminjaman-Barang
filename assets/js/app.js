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
    document.querySelectorAll('.alert:not(.alert-permanent)').forEach(function(alert) {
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
            var overlay = this.closest('.modal-overlay');
            if (overlay) overlay.classList.remove('active');
        });
    });

    document.querySelectorAll('.modal-overlay').forEach(function(overlay) {
        overlay.addEventListener('click', function(e) {
            if (e.target === this) {
                this.classList.remove('active');
            }
        });
    });

    // --- Load cart on initial page load ---
    loadCartFromStorage();
    renderCart();

    // Event delegation for items with data-action="add-to-cart"
    document.querySelectorAll('[data-action="add-to-cart"]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var id = parseInt(this.getAttribute('data-id'), 10);
            var nama = this.getAttribute('data-nama');
            var stok = parseInt(this.getAttribute('data-stok'), 10);
            addToCart(id, nama, stok);
        });
    });

    // Clear cart on successful form submission
    var formPeminjaman = document.getElementById('form-peminjaman');
    if (formPeminjaman) {
        formPeminjaman.addEventListener('submit', function() {
            try { localStorage.removeItem('assethub_cart'); } catch (e) {}
        });
    }
});

// --- Cart functionality for peminjaman ---
var cart = [];

function loadCartFromStorage() {
    try {
        var saved = localStorage.getItem('assethub_cart');
        if (saved) {
            var parsed = JSON.parse(saved);
            if (Array.isArray(parsed)) {
                cart = parsed;
            }
        }
    } catch (e) {
        cart = [];
    }
}

function saveCartToStorage() {
    try {
        localStorage.setItem('assethub_cart', JSON.stringify(cart));
    } catch (e) {}
}

function showToast(message, linkText, linkUrl) {
    var existingToast = document.getElementById('assethub-toast');
    if (existingToast) existingToast.remove();

    var toast = document.createElement('div');
    toast.id = 'assethub-toast';
    toast.style.position = 'fixed';
    toast.style.bottom = '24px';
    toast.style.right = '24px';
    toast.style.background = '#18764a';
    toast.style.color = '#ffffff';
    toast.style.padding = '12px 18px';
    toast.style.borderRadius = '10px';
    toast.style.boxShadow = '0 6px 20px rgba(0,0,0,0.2)';
    toast.style.zIndex = '9999';
    toast.style.display = 'flex';
    toast.style.alignItems = 'center';
    toast.style.gap = '12px';
    toast.style.fontSize = '0.9rem';
    toast.style.animation = 'fadeIn 0.3s ease';

    var text = document.createElement('span');
    text.innerHTML = '<i class="fas fa-check-circle"></i> ' + message;
    toast.appendChild(text);

    if (linkText && linkUrl) {
        var actionLink = document.createElement('a');
        actionLink.href = linkUrl;
        actionLink.textContent = linkText;
        actionLink.style.color = '#ffffff';
        actionLink.style.background = 'rgba(255,255,255,0.2)';
        actionLink.style.padding = '4px 10px';
        actionLink.style.borderRadius = '6px';
        actionLink.style.textDecoration = 'none';
        actionLink.style.fontWeight = 'bold';
        actionLink.style.marginLeft = '8px';
        toast.appendChild(actionLink);
    }

    document.body.appendChild(toast);
    setTimeout(function() {
        if (toast && toast.parentNode) {
            toast.style.transition = 'opacity 0.5s ease';
            toast.style.opacity = '0';
            setTimeout(function() { toast.remove(); }, 500);
        }
    }, 4000);
}

function addToCart(id, nama, stok) {
    loadCartFromStorage();
    var existing = cart.find(function(item) { return item.id === id; });
    if (existing) {
        showToast('"' + nama + '" sudah ada di daftar peminjaman.', 'Buka Form', 'peminjaman.php');
        return;
    }
    cart.push({ id: id, nama: nama, stok: stok, jumlah: 1 });
    saveCartToStorage();
    renderCart();
    showToast('"' + nama + '" ditambahkan ke peminjaman.', 'Lanjut Pinjam', 'peminjaman.php');
}

function removeFromCart(id) {
    cart = cart.filter(function(item) { return item.id !== id; });
    saveCartToStorage();
    renderCart();
}

function updateQty(id, qty) {
    var item = cart.find(function(item) { return item.id === id; });
    if (item) {
        qty = parseInt(qty, 10);
        if (isNaN(qty) || qty < 1) qty = 1;
        if (qty > item.stok) {
            alert('Jumlah melebihi stok yang tersedia (' + item.stok + ' unit)');
            qty = item.stok;
        }
        item.jumlah = qty;
        saveCartToStorage();
    }
    renderCart();
}

function renderCart() {
    var container = document.getElementById('cart-items');
    var hiddenInputs = document.getElementById('cart-hidden-inputs');
    var cartCount = document.getElementById('cart-count');

    if (cartCount) cartCount.textContent = cart.length;

    if (!container) return;

    if (cart.length === 0) {
        container.innerHTML = '<div class="empty-state"><i class="fas fa-shopping-cart"></i><p>Belum ada barang dipilih</p></div>';
        if (hiddenInputs) hiddenInputs.innerHTML = '';
        return;
    }

    var html = '';
    var hiddenHtml = '';

    cart.forEach(function(item) {
        html += '<div class="cart-item">' +
            '<span class="cart-item-name">' + item.nama + '</span>' +
            '<div class="cart-item-qty">' +
            '<input type="number" min="1" max="' + item.stok + '" value="' + item.jumlah + '" onchange="updateQty(' + item.id + ', this.value)">' +
            '<button type="button" class="btn-remove" onclick="removeFromCart(' + item.id + ')" title="Hapus"><i class="fas fa-times-circle"></i></button>' +
            '</div></div>';

        hiddenHtml += '<input type="hidden" name="barang_id[]" value="' + item.id + '">' +
            '<input type="hidden" name="jumlah[]" value="' + item.jumlah + '">';
    });

    container.innerHTML = html;
    if (hiddenInputs) hiddenInputs.innerHTML = hiddenHtml;
}
