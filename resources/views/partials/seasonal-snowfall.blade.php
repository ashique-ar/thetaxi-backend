<div id="seasonal-snowfall" class="seasonal-snowfall" aria-hidden="true"></div>

<style>
    .seasonal-snowfall {
        position: fixed;
        inset: 0;
        z-index: 9990;
        overflow: hidden;
        pointer-events: none;
    }

    .seasonal-theme-one-garland {
        position: fixed;
        z-index: 9991;
        inset: 0 0 auto;
        height: 6px;
        background: repeating-linear-gradient(115deg, #b6202a 0 16px, #f5d98c 16px 22px, #176b4d 22px 38px);
        box-shadow: 0 2px 8px rgb(30 45 36 / 20%);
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

    .seasonal-hat {
        position: absolute;
        z-index: 5;
        width: 42px;
        height: 30px;
        pointer-events: none;
        transform: rotate(18deg);
    }

    .home4-banner-section { position: relative; }

    .seasonal-hat::before {
        position: absolute;
        right: 4px;
        bottom: 5px;
        width: 31px;
        height: 24px;
        border-radius: 90% 8% 0 0;
        background: #c32630;
        content: "";
        transform: skew(-12deg) rotate(-10deg);
    }

    .seasonal-hat::after {
        position: absolute;
        right: 0;
        bottom: 1px;
        width: 37px;
        height: 7px;
        border-radius: 8px;
        background: #fff;
        box-shadow: 28px -20px 0 -1px #fff;
        content: "";
    }

    .seasonal-hat--theme-one-hero { top: 18%; right: 8%; width: 56px; height: 40px; transform: rotate(24deg); }
    .home-vehicle-section__card { position: relative; }
    .seasonal-hat--theme-one-fleet { top: 8px; right: 12px; }
    .t4-header__frame,
    .t4-footer__cta-inner { position: relative; }
    .seasonal-hat--theme-four-header { top: -5px; left: 12%; width: 34px; height: 25px; transform: rotate(-18deg); }
    .seasonal-hat--theme-four-footer { top: -8px; right: 5%; width: 34px; height: 25px; transform: rotate(12deg); }

    .seasonal-winter-star {
        position: absolute;
        z-index: 2;
        color: #a88b58;
        pointer-events: none;
    }

    .seasonal-winter-star--hero { top: 29%; right: 8%; font-size: 25px; }
    .seasonal-winter-star--footer { top: 18px; right: 7%; font-size: 21px; }

    @keyframes seasonal-snowfall-drift {
        from { transform: translate3d(0, -5vh, 0) rotate(0deg); }
        to { transform: translate3d(5vw, 110vh, 0) rotate(360deg); }
    }

    @media (prefers-reduced-motion: reduce) {
        .seasonal-snowfall { display: none; }
    }

    body.theme-theme-04 .seasonal-snowfall__flake { font-size: 9px !important; opacity: .42 !important; }
    body.theme-theme-04 .seasonal-hat--theme-four-hero { opacity: .82; }
</style>

<script>
    (() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        const snowfall = document.getElementById('seasonal-snowfall');
        if (!snowfall) return;

        const flakeCount = document.body.classList.contains('theme-theme-04') ? 20 : 42;
        for (let index = 0; index < flakeCount; index += 1) {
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
