(function () {
    'use strict';

    var loader = document.querySelector('[data-site-loader]');
    if (!loader) return;

    var startedAt = Date.now();
    var finished = false;
    var minimumVisibleMs = 420;
    var maximumVisibleMs = 7000;

    function hideLoader() {
        if (finished) return;
        finished = true;
        var wait = Math.max(0, minimumVisibleMs - (Date.now() - startedAt));

        window.setTimeout(function () {
            loader.classList.add('is-leaving');
            document.documentElement.classList.remove('site-loader-enabled');
            window.setTimeout(function () {
                loader.remove();
            }, 300);
        }, wait);
    }

    if (document.readyState === 'complete') {
        hideLoader();
    } else {
        window.addEventListener('load', hideLoader, { once: true });
    }

    window.setTimeout(hideLoader, maximumVisibleMs);
})();
