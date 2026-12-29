// Loaded in <head> so the saved theme is applied before the page is painted.
(function () {
    'use strict';
    var theme = null;
    try { theme = localStorage.getItem('trms.theme'); } catch (e) { /* storage may be blocked */ }
    if (theme !== 'light' && theme !== 'dark') {
        theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    document.documentElement.setAttribute('data-theme', theme);
})();
