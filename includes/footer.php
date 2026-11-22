<?php if (isLoggedIn()): ?>
        </main>
        <footer class="footer">
            <p>&copy; <?= date('Y') ?> SiPinjam - Sistem Peminjaman Barang</p>
        </footer>
    </div><!-- /.main-wrap -->
</div><!-- /.app-shell -->
<?php else: ?>
    </main>
    <footer class="footer">
        <p>&copy; <?= date('Y') ?> SiPinjam - Sistem Peminjaman Barang</p>
    </footer>
<?php endif; ?>
    <script src="<?= $prefix ?>assets/js/app.js"></script>
</body>
</html>
