<div id="seasonal-snowfall" class="seasonal-snowfall" aria-hidden="true"></div>

<style>
    .seasonal-snowfall {
        position: fixed;
        inset: 0;
        z-index: 9990;
        overflow: hidden;
        pointer-events: none;
    }

    .seasonal-snowfall__flake {
        position: absolute;
        top: -1.5rem;
        color: #fff;
        line-height: 1;
        text-shadow: 0 0 5px rgba(70, 110, 150, .65);
        animation: seasonal-snowfall-drift linear infinite;
        will-change: transform;
    }

    @keyframes seasonal-snowfall-drift {
        from { transform: translate3d(0, -5vh, 0) rotate(0deg); }
        to { transform: translate3d(5vw, 110vh, 0) rotate(360deg); }
    }

    @media (prefers-reduced-motion: reduce) {
        .seasonal-snowfall { display: none; }
    }
</style>

<script>
    (() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        const snowfall = document.getElementById('seasonal-snowfall');
        if (!snowfall) return;

        for (let index = 0; index < 42; index += 1) {
            const flake = document.createElement('span');
            flake.className = 'seasonal-snowfall__flake';
            flake.textContent = '❄';
            flake.style.left = `${Math.random() * 100}%`;
            flake.style.fontSize = `${8 + Math.random() * 12}px`;
            flake.style.opacity = `${0.35 + Math.random() * 0.6}`;
            flake.style.animationDuration = `${9 + Math.random() * 13}s`;
            flake.style.animationDelay = `${-Math.random() * 20}s`;
            snowfall.appendChild(flake);
        }
    })();
</script>
