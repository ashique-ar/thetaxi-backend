<div id="seasonal-snowfall" class="seasonal-snowfall" aria-hidden="true"></div>

<style>
    .seasonal-snowfall {
        position: fixed;
        inset: 0;
        z-index: 9990;
        overflow: hidden;
        pointer-events: none;
    }

    .seasonal-snowfall__particle {
        position: absolute;
        top: -2rem;
        line-height: 1;
        will-change: transform, opacity;
        pointer-events: none;
    }

    /* =========================================================
       THEME 1 (default): Classic Warm Holiday Cheer
       ========================================================= */
    .seasonal-t1-lights {
        position: fixed;
        inset: 0 0 auto;
        z-index: 9991;
        height: 24px;
        pointer-events: none;
        overflow: hidden;
    }

    .seasonal-t1-lights__wire {
        position: absolute;
        inset: 0 0 auto;
        height: 5px;
        background: linear-gradient(90deg, #14532d 0%, #176b4d 50%, #14532d 100%);
        box-shadow: 0 2px 6px rgba(20, 83, 45, 0.35);
    }

    .seasonal-t1-lights__bulbs {
        display: flex;
        justify-content: space-around;
        align-items: flex-start;
        padding: 3px 12px 0;
    }

    .seasonal-t1-lights__bulb {
        width: 9px;
        height: 13px;
        border-radius: 50% 50% 45% 45%;
        animation: seasonal-t1-twinkle 2.4s ease-in-out infinite;
    }

    .seasonal-t1-lights__bulb--1 { background: #ef4444; box-shadow: 0 2px 10px #ef4444; animation-delay: 0s; }
    .seasonal-t1-lights__bulb--2 { background: #f5c451; box-shadow: 0 2px 10px #f5c451; animation-delay: 0.6s; }
    .seasonal-t1-lights__bulb--3 { background: #22c55e; box-shadow: 0 2px 10px #22c55e; animation-delay: 1.2s; }
    .seasonal-t1-lights__bulb--4 { background: #38bdf8; box-shadow: 0 2px 10px #38bdf8; animation-delay: 1.8s; }

    .home4-banner-section { position: relative; }

    .seasonal-t1-hero-ornament {
        position: absolute;
        top: 0;
        right: 6%;
        z-index: 6;
        width: 78px;
        height: 92px;
        pointer-events: none;
        transform-origin: top center;
        animation: seasonal-t1-swing 4.8s ease-in-out infinite;
        filter: drop-shadow(0 8px 14px rgba(0, 0, 0, 0.28));
    }

    .home-vehicle-section__card { position: relative; }

    .seasonal-t1-card-ribbon {
        position: absolute;
        top: 10px;
        right: 10px;
        z-index: 5;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.92);
        border: 1px solid rgba(200, 30, 43, 0.25);
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.14);
        pointer-events: none;
        transition: transform 0.3s ease;
    }

    .home-vehicle-section__card:hover .seasonal-t1-card-ribbon {
        transform: scale(1.12) rotate(10deg);
    }

    body.theme-default .footer-section {
        border-top: 3px solid #176b4d;
        box-shadow: inset 0 3px 0 #c81e2b;
    }

    body.theme-default .seasonal-snowfall__particle {
        color: #ffffff;
        text-shadow: 0 0 8px rgba(186, 230, 253, 0.8);
        animation: seasonal-t1-snow-sway linear infinite;
    }

    body.theme-default .seasonal-snowfall__particle--orb {
        border-radius: 999px;
        background: radial-gradient(circle, rgba(255, 255, 255, 0.95) 0%, rgba(255, 255, 255, 0) 70%);
    }

    /* =========================================================
       THEME 2 (theme-02): Frosted Aurora Glass-Morphism
       ========================================================= */
    body.theme-theme-02 .t2-header {
        border-bottom: 1px solid rgba(125, 211, 252, 0.35);
        box-shadow: 0 4px 20px rgba(56, 189, 248, 0.12);
    }

    .seasonal-t2-aurora {
        position: absolute;
        inset: 0;
        z-index: 3;
        pointer-events: none;
        background: radial-gradient(ellipse at 85% 15%, rgba(56, 189, 248, 0.18), transparent 45%),
                    radial-gradient(ellipse at 15% 85%, rgba(167, 139, 250, 0.14), transparent 45%);
    }

    .seasonal-t2-crystal {
        position: absolute;
        top: 14%;
        right: 6%;
        width: 68px;
        height: 68px;
        opacity: 0.85;
        animation: seasonal-t2-float 7s ease-in-out infinite;
        filter: drop-shadow(0 0 12px rgba(125, 211, 252, 0.55));
    }

    body.theme-theme-02 .t2-footer {
        border-top: 2px solid rgba(125, 211, 252, 0.4);
    }

    body.theme-theme-02 .seasonal-snowfall__particle {
        color: #e0f2fe;
        text-shadow: 0 0 8px rgba(56, 189, 248, 0.7);
        animation: seasonal-t2-drift linear infinite;
    }

    body.theme-theme-02 .seasonal-snowfall__particle--orb {
        border-radius: 999px;
        background: radial-gradient(circle, rgba(186, 230, 253, 0.85) 0%, rgba(167, 139, 250, 0) 72%);
    }

    /* =========================================================
       THEME 3 (theme-03): Ceylon Modernist Warm Gold Starlight
       ========================================================= */
    body.theme-theme-03 .t3-header__frame {
        border-bottom: 1px dashed rgba(200, 157, 84, 0.55);
    }

    .t3-hero { position: relative; }

    .seasonal-t3-lantern {
        position: absolute;
        top: 0;
        right: 5%;
        z-index: 4;
        width: 68px;
        height: 86px;
        pointer-events: none;
        transform-origin: top center;
        animation: seasonal-t3-lantern-sway 6s ease-in-out infinite;
        filter: drop-shadow(0 6px 14px rgba(200, 157, 84, 0.35));
    }

    body.theme-theme-03 .t3-footer {
        border-top: 2px solid rgba(200, 157, 84, 0.55);
    }

    body.theme-theme-03 .seasonal-snowfall__particle {
        color: #f6d365;
        text-shadow: 0 0 7px rgba(251, 191, 36, 0.55);
        animation: seasonal-t3-starlight linear infinite;
    }

    /* =========================================================
       THEME 4 (theme-04): Executive Redline Luxury Frost
       (Zero overlap with Theme 1: no hats, no snow orbs, no ❄)
       ========================================================= */
    .t4-header__frame,
    .t4-hero,
    .t4-footer,
    .t4-footer__cta-inner { position: relative; }

    .seasonal-t4-header-accent {
        position: absolute;
        inset: auto 0 0 0;
        height: 2px;
        pointer-events: none;
        overflow: visible;
    }

    .seasonal-t4-redline-pulse {
        display: block;
        width: 100%;
        height: 2px;
        background: linear-gradient(90deg, transparent 0%, #d91b24 25%, #f3e5ab 50%, #d91b24 75%, transparent 100%);
        background-size: 200% 100%;
        animation: seasonal-t4-shimmer 4.5s linear infinite;
    }

    .seasonal-t4-starburst {
        position: absolute;
        top: -22px;
        left: 11%;
        color: #d4af37;
        font-size: 16px;
        line-height: 1;
        text-shadow: 0 0 10px rgba(212, 175, 55, 0.65);
        animation: seasonal-t4-star-pulse 3.2s ease-in-out infinite;
    }

    .seasonal-t4-hero-emblem {
        position: absolute;
        top: 16%;
        right: 6%;
        z-index: 4;
        width: 72px;
        height: 72px;
        pointer-events: none;
        animation: seasonal-t4-emblem-spin 22s linear infinite;
        filter: drop-shadow(0 0 14px rgba(212, 175, 55, 0.35));
    }

    .seasonal-t4-footer-accent {
        position: absolute;
        inset: 0 0 auto 0;
        height: 2px;
        pointer-events: none;
    }

    .seasonal-t4-footer-horizon {
        display: block;
        width: 100%;
        height: 2px;
        background: linear-gradient(90deg, transparent 5%, rgba(212, 175, 55, 0.7) 50%, transparent 95%);
    }

    .seasonal-t4-footer-spark {
        position: absolute;
        top: 16px;
        color: #d4af37;
        pointer-events: none;
        animation: seasonal-t4-star-pulse 3.6s ease-in-out infinite;
    }

    .seasonal-t4-footer-spark--1 { right: 6%; font-size: 18px; }
    .seasonal-t4-footer-spark--2 { right: 9%; top: 34px; font-size: 13px; color: #e11d48; animation-delay: 1.4s; }

    body.theme-theme-04 .seasonal-snowfall__particle {
        animation: seasonal-t4-frost-glide linear infinite;
    }

    body.theme-theme-04 .seasonal-snowfall__particle--streak {
        width: 1.5px !important;
        border-radius: 999px;
        background: linear-gradient(180deg, rgba(243, 229, 171, 0), rgba(243, 229, 171, 0.85), rgba(217, 27, 36, 0.4));
    }

    /* =========================================================
       KEYFRAMES
       ========================================================= */
    @keyframes seasonal-t1-twinkle {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.45; transform: scale(0.88); }
    }

    @keyframes seasonal-t1-swing {
        0%, 100% { transform: rotate(-4deg); }
        50% { transform: rotate(5deg); }
    }

    @keyframes seasonal-t1-snow-sway {
        0% { transform: translate3d(0, -6vh, 0) rotate(0deg); }
        50% { transform: translate3d(4vw, 52vh, 0) rotate(180deg); }
        100% { transform: translate3d(-2vw, 110vh, 0) rotate(360deg); }
    }

    @keyframes seasonal-t2-float {
        0%, 100% { transform: translateY(0) rotate(0deg); }
        50% { transform: translateY(-8px) rotate(12deg); }
    }

    @keyframes seasonal-t2-drift {
        from { transform: translate3d(-3vw, -6vh, 0) rotate(0deg); }
        to { transform: translate3d(7vw, 110vh, 0) rotate(240deg); }
    }

    @keyframes seasonal-t3-lantern-sway {
        0%, 100% { transform: rotate(-3deg) translateY(0); }
        50% { transform: rotate(3deg) translateY(3px); }
    }

    @keyframes seasonal-t3-starlight {
        0% { transform: translate3d(0, -5vh, 0) scale(0.85); opacity: 0.25; }
        35% { opacity: 0.9; }
        100% { transform: translate3d(2vw, 108vh, 0) scale(1.1); opacity: 0.15; }
    }

    @keyframes seasonal-t4-shimmer {
        0% { background-position: 200% 0; }
        100% { background-position: -200% 0; }
    }

    @keyframes seasonal-t4-star-pulse {
        0%, 100% { opacity: 0.95; transform: scale(1); }
        50% { opacity: 0.45; transform: scale(0.8); }
    }

    @keyframes seasonal-t4-emblem-spin {
        from { transform: rotate(0deg); }
        to { transform: rotate(360deg); }
    }

    @keyframes seasonal-t4-frost-glide {
        from { transform: translate3d(0, -6vh, 0); }
        to { transform: translate3d(2vw, 108vh, 0); }
    }

    @media (prefers-reduced-motion: reduce) {
        .seasonal-snowfall,
        .seasonal-t1-lights,
        .seasonal-t1-hero-ornament,
        .seasonal-t2-aurora,
        .seasonal-t3-lantern,
        .seasonal-t4-header-accent,
        .seasonal-t4-hero-emblem,
        .seasonal-t4-footer-accent {
            display: none !important;
        }
    }
</style>

<script>
    (() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        const snowfall = document.getElementById('seasonal-snowfall');
        if (!snowfall) return;

        const bodyClasses = document.body.classList;
        const isTheme04 = bodyClasses.contains('theme-theme-04');
        const isTheme03 = bodyClasses.contains('theme-theme-03');
        const isTheme02 = bodyClasses.contains('theme-theme-02');

        const profile = isTheme04
            ? {
                count: 24,
                glyphs: ['◆', '✦', '✧'],
                colors: ['#f3e5ab', '#d4af37', '#e11d48', '#f8fafc'],
                minSize: 6,
                maxSize: 11,
                minOpacity: 0.28,
                maxOpacity: 0.62,
                minDuration: 10,
                maxDuration: 18,
                streaks: true,
            }
            : isTheme03
            ? {
                count: 32,
                glyphs: ['✶', '✧', '·'],
                colors: ['#f6d365', '#c89d54', '#fffbeb'],
                minSize: 8,
                maxSize: 15,
                minOpacity: 0.35,
                maxOpacity: 0.8,
                minDuration: 11,
                maxDuration: 20,
                orbs: false,
            }
            : isTheme02
            ? {
                count: 36,
                glyphs: ['❆', '❄', '❅'],
                colors: ['#ffffff', '#bae6fd', '#e0f2fe'],
                minSize: 8,
                maxSize: 17,
                minOpacity: 0.35,
                maxOpacity: 0.85,
                minDuration: 9,
                maxDuration: 18,
                orbs: true,
            }
            : {
                count: 48,
                glyphs: ['❄', '❅'],
                colors: ['#ffffff'],
                minSize: 9,
                maxSize: 20,
                minOpacity: 0.4,
                maxOpacity: 0.92,
                minDuration: 8,
                maxDuration: 19,
                orbs: true,
            };

        const fragment = document.createDocumentFragment();
        for (let i = 0; i < profile.count; i += 1) {
            const particle = document.createElement('span');
            particle.className = 'seasonal-snowfall__particle';

            const size = profile.minSize + Math.random() * (profile.maxSize - profile.minSize);
            if (profile.streaks && i % 3 === 0) {
                particle.classList.add('seasonal-snowfall__particle--streak');
                particle.style.height = `${12 + Math.random() * 16}px`;
            } else if (profile.orbs && i % 3 === 0) {
                particle.classList.add('seasonal-snowfall__particle--orb');
                particle.style.width = `${size}px`;
                particle.style.height = `${size}px`;
            } else {
                particle.textContent = profile.glyphs[i % profile.glyphs.length];
                particle.style.fontSize = `${size}px`;
                particle.style.color = profile.colors[i % profile.colors.length];
            }

            particle.style.left = `${Math.random() * 100}%`;
            particle.style.opacity = `${profile.minOpacity + Math.random() * (profile.maxOpacity - profile.minOpacity)}`;
            particle.style.animationDuration = `${profile.minDuration + Math.random() * (profile.maxDuration - profile.minDuration)}s`;
            particle.style.animationDelay = `${-Math.random() * 18}s`;
            fragment.appendChild(particle);
        }
        snowfall.appendChild(fragment);
    })();
</script>
