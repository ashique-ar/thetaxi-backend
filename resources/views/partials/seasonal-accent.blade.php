@php($type = $type ?? '')
@switch($type)
    @case('t1-lights')
        <div class="seasonal-t1-lights" aria-hidden="true">
            <span class="seasonal-t1-lights__wire"></span>
            <div class="seasonal-t1-lights__bulbs">
                @for ($i = 0; $i < 18; $i++)
                    <span class="seasonal-t1-lights__bulb seasonal-t1-lights__bulb--{{ ($i % 4) + 1 }}"></span>
                @endfor
            </div>
        </div>
        @break

    @case('t1-hero')
        <div class="seasonal-t1-hero-ornament" aria-hidden="true">
            <svg viewBox="0 0 96 112" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M48 0V22" stroke="#f5c451" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M48 22C34 14 22 18 18 28C28 31 38 30 48 22Z" fill="#176b4d"/>
                <path d="M48 22C62 14 74 18 78 28C68 31 58 30 48 22Z" fill="#1e845f"/>
                <circle cx="43" cy="24" r="4" fill="#c81e2b"/>
                <circle cx="53" cy="24" r="4" fill="#c81e2b"/>
                <circle cx="48" cy="29" r="4" fill="#e11d48"/>
                <rect x="41" y="34" width="14" height="7" rx="2" fill="#f5c451"/>
                <circle cx="48" cy="70" r="30" fill="url(#t1BaubleGrad)"/>
                <path d="M24 66C36 74 60 74 72 66" stroke="#f5c451" stroke-width="2.5" stroke-linecap="round" opacity="0.85"/>
                <path d="M26 78C38 85 58 85 70 78" stroke="#fef3c7" stroke-width="1.5" stroke-linecap="round" opacity="0.6"/>
                <ellipse cx="37" cy="57" rx="6" ry="10" transform="rotate(-24 37 57)" fill="#ffffff" opacity="0.28"/>
                <defs>
                    <radialGradient id="t1BaubleGrad" cx="0" cy="0" r="1" gradientUnits="userSpaceOnUse" gradientTransform="translate(38 56) rotate(50) scale(48)">
                        <stop stop-color="#ef4444"/>
                        <stop offset="0.55" stop-color="#b91c1c"/>
                        <stop offset="1" stop-color="#7f1d1d"/>
                    </radialGradient>
                </defs>
            </svg>
        </div>
        @break

    @case('t1-card')
        <span class="seasonal-t1-card-ribbon" aria-hidden="true">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 11C7 7 3 9 2 13C6 15 9 14 12 11Z" fill="#176b4d"/>
                <path d="M12 11C17 7 21 9 22 13C18 15 15 14 12 11Z" fill="#1e845f"/>
                <circle cx="10.5" cy="12" r="2.2" fill="#ef4444"/>
                <circle cx="13.5" cy="12" r="2.2" fill="#ef4444"/>
                <circle cx="12" cy="14" r="2.2" fill="#f5c451"/>
            </svg>
        </span>
        @break

    @case('t2-hero')
        <div class="seasonal-t2-aurora" aria-hidden="true">
            <div class="seasonal-t2-crystal">
                <svg viewBox="0 0 80 80" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <g stroke="url(#t2IceGrad)" stroke-width="2" stroke-linecap="round">
                        <path d="M40 6V74M6 40H74M16 16L64 64M64 16L16 64"/>
                        <path d="M33 14L40 21L47 14M33 66L40 59L47 66M14 33L21 40L14 47M66 33L59 40L66 47"/>
                    </g>
                    <circle cx="40" cy="40" r="6" fill="#e0f2fe" opacity="0.9"/>
                    <defs>
                        <linearGradient id="t2IceGrad" x1="6" y1="6" x2="74" y2="74" gradientUnits="userSpaceOnUse">
                            <stop stop-color="#ffffff"/>
                            <stop offset="0.5" stop-color="#7dd3fc"/>
                            <stop offset="1" stop-color="#c4b5fd"/>
                        </linearGradient>
                    </defs>
                </svg>
            </div>
        </div>
        @break

    @case('t3-hero')
        <div class="seasonal-t3-lantern" aria-hidden="true">
            <svg viewBox="0 0 84 104" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M42 0V18" stroke="#c89d54" stroke-width="2"/>
                <polygon points="42,18 49,38 70,38 53,51 59,72 42,59 25,72 31,51 14,38 35,38" fill="url(#t3StarGrad)" stroke="#9a7230" stroke-width="1.5"/>
                <circle cx="42" cy="47" r="6" fill="#fffbeb" opacity="0.9"/>
                <path d="M42 72V96M36 70L34 88M48 70L50 88" stroke="#c89d54" stroke-width="1.5" stroke-linecap="round"/>
                <defs>
                    <linearGradient id="t3StarGrad" x1="14" y1="18" x2="70" y2="72" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#fde68a"/>
                        <stop offset="1" stop-color="#c89d54"/>
                    </linearGradient>
                </defs>
            </svg>
        </div>
        @break

    @case('t4-header')
        <div class="seasonal-t4-header-accent" aria-hidden="true">
            <span class="seasonal-t4-starburst">✦</span>
            <span class="seasonal-t4-redline-pulse"></span>
        </div>
        @break

    @case('t4-hero')
        <div class="seasonal-t4-hero-emblem" aria-hidden="true">
            <svg viewBox="0 0 88 88" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="44" cy="44" r="34" stroke="#d4af37" stroke-width="1" stroke-dasharray="4 6" opacity="0.55"/>
                <path d="M44 6L49 39L82 44L49 49L44 82L39 49L6 44L39 39L44 6Z" fill="url(#t4EmblemGrad)"/>
                <path d="M22 22L44 40L66 22L48 44L66 66L44 48L22 66L40 44L22 22Z" stroke="#e11d48" stroke-width="1.2" opacity="0.7"/>
                <circle cx="44" cy="44" r="4" fill="#ffffff"/>
                <defs>
                    <linearGradient id="t4EmblemGrad" x1="6" y1="6" x2="82" y2="82" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#f3e5ab"/>
                        <stop offset="0.5" stop-color="#d4af37"/>
                        <stop offset="1" stop-color="#b91c1c"/>
                    </linearGradient>
                </defs>
            </svg>
        </div>
        @break

    @case('t4-footer')
        <div class="seasonal-t4-footer-accent" aria-hidden="true">
            <span class="seasonal-t4-footer-horizon"></span>
            <span class="seasonal-t4-footer-spark seasonal-t4-footer-spark--1">✦</span>
            <span class="seasonal-t4-footer-spark seasonal-t4-footer-spark--2">✧</span>
        </div>
        @break
@endswitch
