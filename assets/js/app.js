// eSewaan MBAS — interaksi UI asas
document.addEventListener('DOMContentLoaded', function () {
    var body = document.body;
    document.querySelectorAll('[data-sidebar-open]').forEach(function (b) {
        b.addEventListener('click', function () { body.classList.add('sidebar-open'); });
    });
    document.querySelectorAll('[data-sidebar-close]').forEach(function (b) {
        b.addEventListener('click', function () { body.classList.remove('sidebar-open'); });
    });

    // Togol papar kata laluan (login)
    document.querySelectorAll('[data-toggle-password]').forEach(function (b) {
        b.addEventListener('click', function () {
            var input = document.getElementById(b.getAttribute('data-toggle-password'));
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            b.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    });
});

/* ==========================================================================
   Penambahbaikan UX (tema formal) — tidak mengubah fungsi sedia ada
   ========================================================================== */

/** Terjemahan mesej (BM → bahasa semasa). Kamus disediakan oleh includes/lang.php dalam mod EN. */
window.mbasT = function (s) { var d = window.MBAS_I18N || {}; return d[s] || s; };

/** Mesej berjaya / gagal (toast). Contoh: mbasToast('Rekod disimpan.', true) */
window.mbasToast = function (msg, ok, title) {
    var wrap = document.querySelector('.mbas-toast-wrap');
    if (!wrap) { wrap = document.createElement('div'); wrap.className = 'mbas-toast-wrap'; wrap.setAttribute('aria-live', 'polite'); document.body.appendChild(wrap); }
    var t = document.createElement('div');
    t.className = 'mbas-toast' + (ok === false ? ' err' : '');
    t.setAttribute('role', ok === false ? 'alert' : 'status');
    t.innerHTML = '<i class="bi ' + (ok === false ? 'bi-x-circle-fill' : 'bi-check-circle-fill') + '"></i>'
        + '<div><strong></strong><span></span></div><button type="button" class="x" aria-label="' + mbasT('Tutup') + '"><i class="bi bi-x-lg"></i></button>';
    t.querySelector('strong').textContent = title || mbasT(ok === false ? 'Tidak berjaya' : 'Berjaya');
    t.querySelector('span').textContent = msg;
    t.querySelector('.x').onclick = function () { t.remove(); };
    wrap.appendChild(t);
    setTimeout(function () { t.remove(); }, 5000);
};

/** Dialog pengesahan standard (Bootstrap modal). */
window.mbasConfirm = function (opts, onYes) {
    var m = document.getElementById('mbasConfirm');
    if (!m) {
        m = document.createElement('div');
        m.className = 'modal fade'; m.id = 'mbasConfirm'; m.tabIndex = -1;
        m.innerHTML = '<div class="modal-dialog modal-dialog-centered" style="max-width:440px"><div class="modal-content">'
            + '<div class="modal-header"><h5 class="modal-title"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>'
            + '<div class="modal-body"><p class="mb-0"></p></div>'
            + '<div class="modal-footer"><button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">' + mbasT('Batal') + '</button>'
            + '<button type="button" class="btn btn-danger" data-yes></button></div></div></div>';
        document.body.appendChild(m);
    }
    m.querySelector('.modal-title').textContent = opts.title || mbasT('Pengesahan');
    m.querySelector('.modal-body p').textContent = opts.text || mbasT('Adakah anda pasti?');
    var yes = m.querySelector('[data-yes]');
    yes.className = 'btn ' + (opts.btn || 'btn-danger');
    yes.innerHTML = '<i class="bi ' + (opts.icon || 'bi-trash') + '"></i> ' + (opts.yes || mbasT('Ya, Padam'));
    var modal = bootstrap.Modal.getOrCreateInstance(m);
    yes.onclick = function () { modal.hide(); onYes(); };
    modal.show();
};

document.addEventListener('DOMContentLoaded', function () {

    // 1) Validasi borang + mesej. Borang paparan (tanpa backend) ditanda data-demo-save.
    document.querySelectorAll('form.needs-validation').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (!form.checkValidity()) {
                ev.preventDefault(); ev.stopPropagation();
                form.classList.add('was-validated');
                var first = form.querySelector(':invalid'); if (first) first.focus();
                mbasToast(mbasT('Sila lengkapkan semua medan wajib yang bertanda *.'), false);
                return;
            }
            if (form.hasAttribute('data-demo-save')) {
                ev.preventDefault();
                form.classList.remove('was-validated');
                var modalEl = form.closest('.modal');
                if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                if (form.hasAttribute('data-reset')) form.reset();
                mbasToast(form.getAttribute('data-demo-save') || mbasT('Maklumat telah berjaya disimpan.'), true);
            }
        });
        form.querySelectorAll('[type=reset], [data-cancel]').forEach(function (b) {
            b.addEventListener('click', function () { form.classList.remove('was-validated'); });
        });
    });

    // 2) Pengesahan sebelum padam (butang Padam dalam jadual)
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('.row-actions .btn-icon.danger');
        // Butang dalam <form> sebenar (cth. Nyahaktifkan / Batalkan jemputan Admin) dihantar
        // ke pelayan seperti biasa — jangan pintas.
        if (!b || b.closest('form')) return;
        ev.preventDefault();
        var row = b.closest('tr, .list-row');
        var name = row ? (row.querySelector('.cell-main, .mono, .title') || {}).textContent : '';
        mbasConfirm({ title: mbasT('Padam Rekod'), text: mbasT('Adakah anda pasti mahu memadam rekod') + (name ? ' "' + name.trim() + '"' : '') + mbasT('? Tindakan ini tidak boleh dibatalkan.') }, function () {
            if (row) { row.style.transition = 'opacity .25s'; row.style.opacity = 0; setTimeout(function () { row.remove(); }, 250); }
            mbasToast(mbasT('Rekod telah dipadam.'), true);
        });
    });

    // 3) Carian & penapis jadual (sisi pelanggan) pada setiap .filter-bar
    // (Bar bertanda data-server-filter ditapis oleh pelayan melalui GET — tidak disentuh di sini.)
    document.querySelectorAll('.filter-bar:not([data-server-filter])').forEach(function (bar) {
        var card = bar.closest('.card-mbas') || bar.parentElement;
        var tbody = card && card.querySelector('table tbody');
        if (!tbody) return;
        var search = bar.querySelector('input[type=search], .search-box input');
        var selects = Array.prototype.slice.call(bar.querySelectorAll('select'));
        var cols = (tbody.closest('table').querySelectorAll('thead th') || []).length || 1;
        function apply() {
            var q = search ? search.value.trim().toLowerCase() : '';
            var picks = selects.filter(function (s) { return s.selectedIndex > 0; }).map(function (s) { return s.value.toLowerCase(); });
            var shown = 0;
            tbody.querySelectorAll('tr:not(.table-empty)').forEach(function (tr) {
                var txt = tr.textContent.toLowerCase();
                var ok = (!q || txt.indexOf(q) > -1) && picks.every(function (p) { return txt.indexOf(p) > -1; });
                tr.classList.toggle('tr-hidden', !ok); if (ok) shown++;
            });
            var empty = tbody.querySelector('.table-empty');
            if (!shown && !empty) { empty = document.createElement('tr'); empty.className = 'table-empty'; empty.innerHTML = '<td colspan="' + cols + '"><i class="bi bi-search me-1"></i> ' + mbasT('Tiada rekod sepadan dengan carian atau penapis.') + '</td>'; tbody.appendChild(empty); }
            if (empty) empty.style.display = shown ? 'none' : '';
        }
        if (search) search.addEventListener('input', apply);
        selects.forEach(function (s) { s.addEventListener('change', apply); });
        bar.querySelectorAll('.btn').forEach(function (b) { if (b.type !== 'submit') b.addEventListener('click', function (e) { e.preventDefault(); apply(); }); });
    });
});
