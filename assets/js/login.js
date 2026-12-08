/**
 * Login page — Admin / Employee
 */
(function () {
    var form = document.getElementById('loginForm');
    var btn = document.getElementById('btnLogin');
    var username = document.getElementById('username');
    var pwd = document.getElementById('password');
    var pwdToggle = document.getElementById('loginPwdToggle');

    if (form && btn) {
        form.addEventListener('submit', function () {
            btn.classList.add('is-loading');
            var text = btn.querySelector('.login-btn-text');
            var load = btn.querySelector('.login-btn-load');
            if (text) text.hidden = true;
            if (load) load.hidden = false;
        });
    }

    if (pwd && pwdToggle) {
        pwdToggle.addEventListener('click', function () {
            var show = pwd.getAttribute('type') === 'password';
            pwd.setAttribute('type', show ? 'text' : 'password');
            pwdToggle.setAttribute('aria-pressed', show ? 'true' : 'false');
            pwdToggle.setAttribute('title', show ? 'Hide password' : 'Show password');
            pwdToggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            var icon = pwdToggle.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-eye', !show);
                icon.classList.toggle('fa-eye-slash', show);
            }
        });
    }

    if (username && !username.value) {
        setTimeout(function () { username.focus(); }, 500);
    }
})();

