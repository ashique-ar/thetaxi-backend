document.querySelectorAll('link[data-async-stylesheet]').forEach((stylesheet) => {
    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            stylesheet.media = 'all';
            stylesheet.removeAttribute('data-async-stylesheet');
        });
    });
});
