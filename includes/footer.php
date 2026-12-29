    </main>
<?php if (!empty($FOOTER_MBAS) || in_array($ROLE ?? '', ['pemilik', 'admin'], true)): // Footer rasmi navy: Portal Pemohon & Admin MBAS ?>
    <footer class="app-footer-mbas">
        <svg class="afm-waves" viewBox="0 0 1600 120" preserveAspectRatio="none" aria-hidden="true" focusable="false">
            <path d="M0,0 H700 C520,10 300,16 0,40 Z" fill="#2F72D0" fill-opacity=".35"/>
            <path d="M0,40 C300,16 520,10 700,0" fill="none" stroke="#F2C230" stroke-width="3"/>
            <path d="M1050,120 C1300,116 1480,108 1600,96 L1600,120 Z" fill="#1E58B4" fill-opacity=".7"/>
            <path d="M1050,120 C1300,116 1480,108 1600,96" fill="none" stroke="#F2C230" stroke-width="4"/>
        </svg>
        <div class="afm-in">
            <div class="afm-org">
                <img src="assets/images/logo-rasmi-mbas.png" width="1280" height="1310" alt="<?= e(t('Logo rasmi')) ?> <?= ORG_NAME ?>">
                <div><strong><?= ORG_NAME ?></strong><span><?= e(t('Sistem eSewaan Rumah Kedai')) ?> &nbsp;&copy; <?= date('Y') ?></span></div>
            </div>
            <span class="afm-slogan">Bandar Sejahtera, Rakyat Sejahtera</span>
        </div>
    </footer>
<?php else: ?>
    <footer class="app-footer">
        <span>&copy; <?= date('Y') ?> <?= ORG_NAME ?>. <?= e(t('Hak cipta terpelihara.')) ?></span>
        <span><?= APP_NAME ?> v1.0</span>
    </footer>
<?php endif; ?>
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
