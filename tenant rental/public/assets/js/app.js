// Interface behaviour: theme switch, collapsible sidebar, dismissible alerts, password visibility.
(function () {
    'use strict';

    var root = document.documentElement;
    var body = document.body;
    var wide = window.matchMedia('(min-width: 901px)');

    function store(key, value) {
        try { localStorage.setItem(key, value); } catch (e) { /* storage may be blocked */ }
    }
    function read(key) {
        try { return localStorage.getItem(key); } catch (e) { return null; }
    }

    if (wide.matches && read('trms.sidebar') === 'collapsed') {
        body.classList.add('sidebar-collapsed');
    }

    document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            store('trms.theme', next);
        });
    });

    document.querySelectorAll('[data-sidebar-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (wide.matches) {
                var collapsed = body.classList.toggle('sidebar-collapsed');
                store('trms.sidebar', collapsed ? 'collapsed' : 'open');
            } else {
                body.classList.toggle('sidebar-open');
            }
        });
    });

    document.querySelectorAll('[data-dismiss]').forEach(function (button) {
        button.addEventListener('click', function () {
            var alert = button.closest('.alert');
            if (alert) { alert.remove(); }
        });
    });

    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.getElementById(button.getAttribute('data-toggle-password'));
            if (!input) { return; }
            var reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            button.textContent = reveal ? 'Hide' : 'Show';
            button.setAttribute('aria-pressed', String(reveal));
        });
    });
})();
