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
        <span class="seasonal-t1-card-cap" aria-hidden="true">
            <svg viewBox="0 0 48 40" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M10 27C11 14 21 6 33 7C36 7 39 10 41 14C34 13 29 18 28 27H10Z" fill="#c81e2b"/>
                <path d="M16 25C18 15 24 10 33 9" stroke="#ef4444" stroke-width="2" stroke-linecap="round" opacity="0.65"/>
                <rect x="6" y="25" width="26" height="8" rx="4" fill="#ffffff"/>
                <circle cx="41" cy="15" r="5" fill="#ffffff"/>
                <circle cx="15" cy="24" r="2.2" fill="#176b4d"/>
                <circle cx="18.5" cy="24.5" r="2" fill="#ef4444"/>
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
            <span class="seasonal-t4-redline-pulse"></span>
            <div class="seasonal-t4-header-facets">
                @for ($i = 0; $i < 12; $i++)
                    <span class="seasonal-t4-facet seasonal-t4-facet--{{ ($i % 3) + 1 }}">◆</span>
                @endfor
            </div>
        </div>
        @break

    @case('t4-hero')
        <div class="seasonal-t4-hero-atmosphere" aria-hidden="true"></div>
        <div class="seasonal-t4-hero-emblem" aria-hidden="true">
            <svg viewBox="0 0 140 140" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="72" cy="68" r="50" stroke="#d4af37" stroke-width="1.2" stroke-dasharray="5 7" opacity="0.65"/>
                <circle cx="72" cy="68" r="36" stroke="#d91b24" stroke-width="1" stroke-dasharray="2 6" opacity="0.7"/>
                <path d="M72 10L79 61L130 68L79 75L72 126L65 75L14 68L65 61L72 10Z" fill="url(#t4EmblemGrad)"/>
                <path d="M38 34L72 62L106 34L78 68L106 102L72 74L38 102L66 68L38 34Z" stroke="#f3e5ab" stroke-width="1.5" opacity="0.85"/>
                <circle cx="72" cy="68" r="6" fill="#ffffff"/>
                <path d="M24 20L26 28L34 30L26 32L24 40L22 32L14 30L22 28L24 20Z" fill="#f3e5ab"/>
                <path d="M118 98L120 105L127 107L120 109L118 116L116 109L109 107L116 105L118 98Z" fill="#d91b24"/>
                <defs>
                    <linearGradient id="t4EmblemGrad" x1="14" y1="10" x2="130" y2="126" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#fffbeb"/>
                        <stop offset="0.45" stop-color="#d4af37"/>
                        <stop offset="1" stop-color="#d91b24"/>
                    </linearGradient>
                </defs>
            </svg>
        </div>
        <div class="seasonal-t4-hero-badge" aria-hidden="true">
            <span class="seasonal-t4-cap seasonal-t4-cap--hero">
                <svg viewBox="0 0 56 44" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M11 30C12 14 25 5 39 7C43 8 46 11 48 16C40 14 34 20 33 30H11Z" fill="url(#t4CapVelvetHero)"/>
                    <path d="M13 28C18 17 26 11 38 9" stroke="#f3e5ab" stroke-width="1.3" stroke-linecap="round" opacity="0.75"/>
                    <rect x="7" y="28" width="29" height="8.5" rx="4.25" fill="#f8fafc" stroke="#d4af37" stroke-width="1.2"/>
                    <circle cx="48" cy="17" r="5" fill="#f8fafc" stroke="#d4af37" stroke-width="1.2"/>
                    <path d="M22 25L23.2 27.4L25.8 27.8L23.9 29.6L24.4 32.2L22 31L19.6 32.2L20.1 29.6L18.2 27.8L20.8 27.4L22 25Z" fill="#d4af37"/>
                    <defs>
                        <linearGradient id="t4CapVelvetHero" x1="11" y1="7" x2="46" y2="30" gradientUnits="userSpaceOnUse">
                            <stop stop-color="#ef4444"/>
                            <stop offset="0.6" stop-color="#b91c1c"/>
                            <stop offset="1" stop-color="#450a0a"/>
                        </linearGradient>
                    </defs>
                </svg>
            </span>
            <span class="seasonal-t4-hero-badge__star">✦</span>
            <span>SEASON'S GREETINGS</span>
            <span class="seasonal-t4-hero-badge__star">✦</span>
        </div>
        @break

    @case('t4-card')
        <span class="seasonal-t4-cap seasonal-t4-cap--{{ $variant ?? 'card' }}" aria-hidden="true">
            <svg viewBox="0 0 56 44" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M11 30C12 14 25 5 39 7C43 8 46 11 48 16C40 14 34 20 33 30H11Z" fill="url(#t4CapVelvet{{ $variant ?? 'card' }})"/>
                <path d="M13 28C18 17 26 11 38 9" stroke="#f3e5ab" stroke-width="1.3" stroke-linecap="round" opacity="0.75"/>
                <rect x="7" y="28" width="29" height="8.5" rx="4.25" fill="#f8fafc" stroke="#d4af37" stroke-width="1.2"/>
                <circle cx="48" cy="17" r="5" fill="#f8fafc" stroke="#d4af37" stroke-width="1.2"/>
                <circle cx="22" cy="29" r="2.2" fill="#d4af37"/>
                <defs>
                    <linearGradient id="t4CapVelvet{{ $variant ?? 'card' }}" x1="11" y1="7" x2="46" y2="30" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#ef4444"/>
                        <stop offset="0.6" stop-color="#b91c1c"/>
                        <stop offset="1" stop-color="#111827"/>
                    </linearGradient>
                </defs>
            </svg>
        </span>
        @break

    @case('t4-footer')
        <div class="seasonal-t4-footer-accent" aria-hidden="true">
            <span class="seasonal-t4-footer-horizon"></span>
            <span class="seasonal-t4-footer-spark seasonal-t4-footer-spark--1">✦</span>
            <span class="seasonal-t4-footer-spark seasonal-t4-footer-spark--2">✧</span>
            <span class="seasonal-t4-footer-spark seasonal-t4-footer-spark--3">✴</span>
            <span class="seasonal-t4-footer-spark seasonal-t4-footer-spark--4">✦</span>
        </div>
        @break
@endswitch
