(function () {
    'use strict';

    var loader = document.querySelector('[data-site-loader]');
    if (!loader) return;

    var finished = false;
    var revealTimer = window.__siteLoaderRevealTimer;
    var maximumVisibleMs = 7000;

    function hideLoader() {
        if (finished) return;
        finished = true;
        if (revealTimer) window.clearTimeout(revealTimer);

        if (!document.documentElement.classList.contains('site-loader-enabled')) {
            loader.remove();
            return;
        }

        loader.classList.add('is-leaving');
        document.documentElement.classList.remove('site-loader-enabled');
        window.setTimeout(function () { loader.remove(); }, 300);
    }

    if (document.readyState === 'complete') {
        hideLoader();
    } else {
        window.addEventListener('load', hideLoader, { once: true });
    }

    window.setTimeout(hideLoader, maximumVisibleMs);
})();
