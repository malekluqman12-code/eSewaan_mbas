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
