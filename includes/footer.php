    </main>
    <footer class="app-footer">
        <span>&copy; <?= date('Y') ?> <?= ORG_NAME ?>. <?= e(t('Hak cipta terpelihara.')) ?></span>
        <span><?= APP_NAME ?> v1.0</span>
    </footer>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js?v=5"></script>
<?php if (current_user()): ?>
<script>
/* Tamat sesi automatik (<?= SESI_TAMAT_MINIT ?> minit tanpa aktiviti — disemak di pelayan dalam includes/auth.php).
 * - Pengguna yang masih aktif (menaip / klik / tatal) dikekalkan: sesi disegarkan di pelayan sekurang-kurangnya setiap 5 minit.
 * - Halaman yang dibiarkan melebihi tempoh dimuat semula supaya pelayan membawa pengguna ke halaman log masuk. */
(function () {
    var HAD = <?= SESI_TAMAT_MINIT * 60 ?> * 1000, SEGAR = 5 * 60 * 1000, akhir = Date.now();
    function segar() {
        if (Date.now() - akhir < SEGAR) return;
        akhir = Date.now();
        fetch(location.href, { method: 'HEAD', credentials: 'same-origin', cache: 'no-store', redirect: 'manual' }).catch(function () {});
    }
    ['keydown', 'click', 'input', 'scroll', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, segar, { passive: true }); });
    setInterval(function () { if (Date.now() - akhir > HAD + 5000) location.href = location.href; }, 30000);
})();
</script>
<?php endif; ?>
</body>
</html>
