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

    .seasonal-t1-card-cap {
        position: absolute;
        top: -12px;
        right: -6px;
        z-index: 6;
        width: 46px;
        height: 38px;
        pointer-events: none;
        transform: rotate(18deg);
        filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.22));
        transition: transform 0.3s ease;
    }

    .home-vehicle-section__card:hover .seasonal-t1-card-cap {
        transform: rotate(24deg) scale(1.08);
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
        height: 12px;
        pointer-events: none;
        overflow: visible;
    }

    .seasonal-t4-redline-pulse {
        position: absolute;
        inset: auto 0 0 0;
        display: block;
        width: 100%;
        height: 3px;
        background: linear-gradient(90deg, transparent 0%, #d91b24 20%, #d4af37 50%, #d91b24 80%, transparent 100%);
        background-size: 200% 100%;
        animation: seasonal-t4-shimmer 4s linear infinite;
    }

    .seasonal-t4-header-facets {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 0 24px;
        transform: translateY(3px);
    }

    .seasonal-t4-facet {
        font-size: 9px;
        line-height: 1;
        animation: seasonal-t4-star-pulse 2.8s ease-in-out infinite;
    }

    .seasonal-t4-facet--1 { color: #d91b24; animation-delay: 0s; }
    .seasonal-t4-facet--2 { color: #b8860b; animation-delay: 0.7s; }
    .seasonal-t4-facet--3 { color: #111827; animation-delay: 1.4s; }

    .seasonal-t4-hero-atmosphere {
        position: absolute;
        inset: 0;
        z-index: 2;
        pointer-events: none;
        background:
            radial-gradient(circle at 86% 22%, rgba(212, 175, 55, 0.24) 0%, rgba(217, 27, 36, 0.12) 24%, transparent 52%),
            radial-gradient(circle at 12% 18%, rgba(217, 27, 36, 0.16) 0%, transparent 38%);
    }

    .seasonal-t4-hero-emblem {
        position: absolute;
        top: 11%;
        right: 5%;
        z-index: 4;
        width: 118px;
        height: 118px;
        pointer-events: none;
        animation: seasonal-t4-emblem-spin 24s linear infinite;
        filter: drop-shadow(0 0 22px rgba(212, 175, 55, 0.55));
    }

    .seasonal-t4-hero-badge {
        position: absolute;
        top: 26px;
        right: 5%;
        z-index: 5;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 7px 14px;
        border-radius: 999px;
        background: rgba(15, 23, 42, 0.78);
        border: 1px solid rgba(212, 175, 55, 0.65);
        color: #fef3c7;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.16em;
        backdrop-filter: blur(8px);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
        pointer-events: none;
    }

    .seasonal-t4-hero-badge__star {
        color: #d91b24;
        font-size: 12px;
        animation: seasonal-t4-star-pulse 2.2s ease-in-out infinite;
    }

    .seasonal-t4-footer-accent {
        position: absolute;
        inset: 0 0 auto 0;
        height: 4px;
        pointer-events: none;
        z-index: 3;
    }

    .seasonal-t4-footer-horizon {
        display: block;
        width: 100%;
        height: 3px;
        background: linear-gradient(90deg, transparent 2%, #d91b24 22%, #f3e5ab 50%, #d91b24 78%, transparent 98%);
        background-size: 200% 100%;
        animation: seasonal-t4-shimmer 5s linear infinite;
    }

    .seasonal-t4-footer-spark {
        position: absolute;
        color: #f3e5ab;
        pointer-events: none;
        text-shadow: 0 0 12px rgba(212, 175, 55, 0.75);
        animation: seasonal-t4-star-pulse 3.2s ease-in-out infinite;
    }

    .seasonal-t4-footer-spark--1 { top: 20px; right: 6%; font-size: 22px; }
    .seasonal-t4-footer-spark--2 { top: 44px; right: 9%; font-size: 15px; color: #ef4444; animation-delay: 0.9s; }
    .seasonal-t4-footer-spark--3 { top: 24px; left: 6%; font-size: 18px; color: #d4af37; animation-delay: 1.5s; }
    .seasonal-t4-footer-spark--4 { top: 48px; left: 8.5%; font-size: 13px; color: #ef4444; animation-delay: 2.1s; }

    body.theme-theme-04 .seasonal-snowfall__particle {
        text-shadow: 0 1px 6px rgba(15, 23, 42, 0.42), 0 0 10px rgba(212, 175, 55, 0.45);
        animation: seasonal-t4-frost-glide linear infinite;
    }

    body.theme-theme-04 .seasonal-snowfall__particle--streak {
        width: 2.5px !important;
        border-radius: 999px;
        background: linear-gradient(180deg, rgba(212, 175, 55, 0), rgba(212, 175, 55, 0.95), rgba(217, 27, 36, 0.7));
        box-shadow: 0 0 8px rgba(212, 175, 55, 0.45);
    }

    /* Theme 4 End-to-End Sections & Cards */
    body.theme-theme-04 .t4-booking-panel__card {
        position: relative;
        overflow: hidden;
        border-top: 3px solid #d91b24;
        box-shadow: 0 18px 42px rgba(15, 23, 42, 0.14), 0 0 0 1px rgba(212, 175, 55, 0.25);
    }

    body.theme-theme-04 .t4-booking-panel__card::before {
        content: "";
        position: absolute;
        inset: 0 0 auto 0;
        height: 3px;
        background: linear-gradient(90deg, #d91b24 0%, #d4af37 50%, #d91b24 100%);
        background-size: 200% 100%;
        animation: seasonal-t4-shimmer 4s linear infinite;
        z-index: 2;
        pointer-events: none;
    }

    body.theme-theme-04 .t4-booking-panel__card::after {
        content: "✦ HOLIDAY EDITION";
        position: absolute;
        top: 14px;
        right: 18px;
        font-size: 10px;
        font-weight: 700;
        letter-spacing: 0.14em;
        color: #b8860b;
        background: rgba(212, 175, 55, 0.12);
        border: 1px solid rgba(212, 175, 55, 0.4);
        padding: 3px 10px;
        border-radius: 999px;
        pointer-events: none;
    }

    body.theme-theme-04 .t4-fleet__card,
    body.theme-theme-04 .home-vehicle-section__card {
        position: relative;
    }

    body.theme-theme-04 .t4-fleet__card:hover .vehicle-card,
    body.theme-theme-04 .home-vehicle-section__card:hover {
        box-shadow: 0 14px 32px rgba(217, 27, 36, 0.12), 0 0 0 1px rgba(212, 175, 55, 0.45);
    }

    .seasonal-t4-cap {
        position: absolute;
        z-index: 7;
        pointer-events: none;
        filter: drop-shadow(0 6px 12px rgba(15, 23, 42, 0.32));
        transition: transform 0.3s ease;
    }

    .seasonal-t4-cap svg {
        display: block;
        width: 100%;
        height: 100%;
    }

    body.theme-theme-04 .t4-header__logo {
        position: relative;
    }

    .seasonal-t4-cap--logo {
        top: 2px;
        left: -10px;
        width: 34px;
        height: 27px;
        transform: rotate(-18deg);
    }

    .seasonal-t4-cap--hero {
        top: -17px;
        left: -12px;
        width: 36px;
        height: 28px;
        transform: rotate(-16deg);
    }

    .seasonal-t4-cap--booking {
        top: -14px;
        left: 16px;
        width: 44px;
        height: 35px;
        transform: rotate(-14deg);
    }

    .seasonal-t4-cap--card {
        top: -11px;
        right: 6px;
        width: 44px;
        height: 35px;
        transform: rotate(16deg);
    }

    body.theme-theme-04 .t4-fleet__card:hover .seasonal-t4-cap--card,
    body.theme-theme-04 .home-vehicle-section__card:hover .seasonal-t4-cap--card {
        transform: rotate(22deg) scale(1.08);
    }

    .seasonal-t4-cap--footer {
        top: -18px;
        left: -8px;
        width: 48px;
        height: 38px;
        transform: rotate(-15deg);
    }

    body.theme-theme-04 .t4-section-heading .t4-kicker {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    body.theme-theme-04 .t4-section-heading .t4-kicker::before {
        content: "✦";
        color: #d91b24;
        font-size: 11px;
        animation: seasonal-t4-star-pulse 2.8s ease-in-out infinite;
    }

    body.theme-theme-04 .t4-testimonial-card {
        position: relative;
        border-top: 2px solid rgba(212, 175, 55, 0.65);
    }

    body.theme-theme-04 .t4-testimonial-card::after {
        content: "✦";
        position: absolute;
        top: 12px;
        right: 14px;
        color: #d4af37;
        font-size: 13px;
        opacity: 0.75;
        pointer-events: none;
    }

    body.theme-theme-04 .t4-offers {
        border-top: 2px solid rgba(217, 27, 36, 0.25);
        border-bottom: 2px solid rgba(212, 175, 55, 0.35);
    }

    body.theme-theme-04 .t4-proof {
        background-image: radial-gradient(circle at 88% 18%, rgba(212, 175, 55, 0.14), transparent 42%);
    }

    body.theme-theme-04 .t4-faq__item:hover,
    body.theme-theme-04 .t4-faq__item:focus-within {
        border-left: 3px solid #d91b24;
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
        .seasonal-t4-hero-atmosphere,
        .seasonal-t4-hero-emblem,
        .seasonal-t4-hero-badge,
        .seasonal-t4-cap,
        .seasonal-t1-card-cap,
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
                count: 44,
                glyphs: ['✦', '◆', '✴', '✧'],
                colors: ['#d4af37', '#d91b24', '#f3e5ab', '#e2e8f0'],
                minSize: 10,
                maxSize: 20,
                minOpacity: 0.55,
                maxOpacity: 0.95,
                minDuration: 9,
                maxDuration: 17,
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
