@extends('layouts.app')

@section('title', 'Hotel Transfers')

@push('styles')
<style>
    .hotel-transfer-page { --ht-primary: var(--primary-color1, #bf2629); --ht-primary-dark: color-mix(in srgb, var(--ht-primary) 72%, #09111a); --ht-primary-darker: color-mix(in srgb, var(--ht-primary) 52%, #050a10); --ht-ink: #172033; --ht-muted: #64748b; --ht-border: #e2e8f0; --ht-surface: #fff; color: var(--ht-ink); background: #f6f8fb; padding-bottom: 3rem; }
    .hotel-transfer-hero { color: #fff; background: linear-gradient(135deg, var(--ht-primary) 0%, var(--ht-primary-dark) 58%, var(--ht-primary-darker) 100%); padding: 1.75rem 0; position:relative; overflow:hidden; }
    .hotel-transfer-hero::after { content:""; position:absolute; inset:0; background:radial-gradient(circle at 85% 20%,rgba(255,255,255,.12),transparent 55%); pointer-events:none; }
    .ht-hero-inner { position:relative; z-index:1; display:grid; grid-template-columns:minmax(0,1.35fr) minmax(17rem,.65fr); align-items:center; gap:2.5rem; }
    .ht-hero-copy { max-width:44rem; }
    .ht-hero-eyebrow { display:inline-flex; align-items:center; padding:.3rem .7rem; border-radius:9999px; background:rgba(255,255,255,.12); border:1px solid rgba(255,255,255,.2); color:#fff; font-size:.68rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; margin-bottom:.625rem; }
    .hotel-transfer-hero h1 { margin: 0 0 .625rem; color: #fff; font-size: clamp(1.8rem, 3.2vw, 2.5rem); font-weight: 700; letter-spacing: -.03em; line-height:1.12; }
    .hotel-transfer-hero p { margin: 0; color: rgba(255,255,255,.88); max-width: 42rem; font-size:1rem; line-height:1.5; }
    .ht-hero-trust { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.75rem 1rem; padding-left:1.5rem; border-left:1px solid rgba(255,255,255,.24); }
    .ht-hero-trust span { display:flex; align-items:center; gap:.5rem; font-size:.75rem; font-weight:500; color:rgba(255,255,255,.92); }
    .ht-hero-trust span::before { content:"✓"; font-weight:800; color:#fff; }
    .hotel-transfer-wrap { width: min(1160px, calc(100% - 2rem)); margin: 1.5rem auto; }
    .ht-grid { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(290px, .85fr); align-items: start; gap: 1.2rem; }
    .ht-panel, .ht-leg { background: var(--ht-surface); border: 1px solid var(--ht-border); border-radius: 1rem; box-shadow: 0 8px 28px #1720330a; }
    .ht-panel { padding: 1.15rem; margin-bottom: 1rem; }
    .ht-panel h2 { margin: 0; font-size: 1.05rem; font-weight: 700; }
    .ht-subtle { color: var(--ht-muted); font-size: .85rem; }
    .ht-party { display: grid; grid-template-columns: repeat(3, 1fr); gap: .65rem; margin-top: .85rem; }
    .ht-counter { display:flex; align-items:center; justify-content:space-between; gap:.35rem; border:1px solid var(--ht-border); border-radius:.75rem; padding:.65rem; }
    .ht-counter strong { display:block; font-size:.88rem; }
    .ht-counter small { color:var(--ht-muted); font-size:.72rem; }
    .ht-counter button { width:2rem; height:2rem; border:1px solid var(--ht-border); border-radius:.55rem; background:#fff; font-size:1.15rem; }
    .ht-leg { padding: 1rem; margin-bottom: .8rem; }
    .ht-leg-head { display:flex; align-items:center; justify-content:space-between; gap:.75rem; margin-bottom:.9rem; }
    .ht-leg-title { font-weight:700; }
    .ht-fields { display:grid; grid-template-columns: 1fr 1fr; gap:.75rem; }
    .ht-field label { display:block; color:#475569; font-size:.76rem; font-weight:650; margin-bottom:.35rem; }
    .ht-field input, .ht-field select { width:100%; min-height:2.75rem; border:1px solid #cbd5e1; border-radius:.7rem; padding:.65rem .75rem; color:var(--ht-ink); background:#fff; }
    .ht-field input:focus, .ht-field select:focus { outline:2px solid color-mix(in srgb, var(--ht-primary) 24%, transparent); border-color:var(--ht-primary); }
    .ht-place-field input, .ht-field input[type="date"], .ht-field input[type="time"] { min-height:43px; border-radius:.375rem; padding:.55rem .7rem; font-size:.9rem; line-height:1.35; transition:border-color .15s ease, box-shadow .15s ease; }
    .ht-place-field input { padding-left:2.2rem; background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='18' height='18' viewBox='0 0 24 24' fill='none' stroke='%2364758b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z'/%3E%3Ccircle cx='12' cy='10' r='2.5'/%3E%3C/svg%3E") no-repeat .7rem center; }
    .ht-field input:focus-visible { outline:0; box-shadow:0 0 0 .2rem color-mix(in srgb, var(--ht-primary) 16%, transparent); }
    .ht-vehicle-select { position:relative; grid-column:1/-1; }
    .ht-vehicle-trigger { display:flex; align-items:center; justify-content:space-between; gap:.75rem; width:100%; min-height:4.5rem; padding:.6rem .75rem; border:1px solid #cbd5e1; border-radius:.75rem; background:#fff; color:var(--ht-ink); text-align:left; cursor:pointer; }
    .ht-vehicle-trigger:hover,.ht-vehicle-select.is-open .ht-vehicle-trigger { border-color:var(--ht-primary); }
    .ht-vehicle-trigger:focus-visible { outline:2px solid color-mix(in srgb,var(--ht-primary) 28%,transparent); outline-offset:2px; }
    .ht-vehicle-trigger-copy { display:flex; align-items:center; gap:.7rem; min-width:0; }
    .ht-vehicle-chevron { flex:0 0 auto; color:var(--ht-muted); transition:transform .15s ease; }
    .ht-vehicle-select.is-open .ht-vehicle-chevron { transform:rotate(180deg); }
    .ht-vehicle-menu { position:absolute; z-index:30; top:calc(100% + .35rem); left:0; right:0; max-height:min(26rem,55vh); overflow:auto; padding:.45rem; border:1px solid #dbe3ed; border-radius:.75rem; background:#fff; box-shadow:0 12px 32px rgba(15,23,42,.16); }
    .ht-vehicle-menu[hidden] { display:none; }
    .ht-vehicle-search-wrap { position:sticky; z-index:1; top:0; padding-bottom:.45rem; background:#fff; }
    .ht-vehicle-search { width:100%; min-height:32px; padding:.3rem .5rem; border:1px solid #cbd5e1; border-radius:.375rem; color:var(--ht-ink); background:#fff; font-size:.76rem; }
    .ht-vehicle-search:focus { outline:2px solid color-mix(in srgb,var(--ht-primary) 22%,transparent); border-color:var(--ht-primary); }
    .ht-vehicle-options { display:grid; gap:.4rem; }
    .ht-vehicle-option { display:grid; grid-template-columns:4.5rem minmax(0,1fr); gap:.65rem; align-items:center; width:100%; min-width:0; padding:.55rem; border:1px solid #e2e8f0; border-radius:.7rem; background:#fff; text-align:left; cursor:pointer; transition:border-color .15s ease,background-color .15s ease; }
    .ht-vehicle-option:hover,.ht-vehicle-option[aria-selected="true"] { border-color:var(--ht-primary); background:color-mix(in srgb,var(--ht-primary) 4%,#fff); }
    .ht-vehicle-image { width:4.5rem; height:3.65rem; object-fit:cover; border-radius:.55rem; background:#eef2f6; }
    .ht-vehicle-placeholder { display:grid; place-items:center; color:#64748b; font-size:1.4rem; }
    .ht-vehicle-copy { display:block; min-width:0; }
    .ht-vehicle-title { display:block; overflow:hidden; color:#172033; font-size:.82rem; font-weight:700; line-height:1.25; text-overflow:ellipsis; white-space:nowrap; }
    .ht-vehicle-meta { display:flex; flex-wrap:wrap; gap:.25rem .6rem; margin-top:.3rem; color:var(--ht-muted); font-size:.68rem; }
    .ht-vehicle-meta span { display:inline-flex; align-items:center; gap:.22rem; }
    .ht-vehicle-price { display:block; margin-top:.35rem; color:var(--ht-primary); font-size:.74rem; font-weight:750; line-height:1.2; }
    .ht-vehicle-price small { display:block; margin-bottom:.1rem; color:var(--ht-muted); font-size:.57rem; font-weight:650; letter-spacing:.04em; }
    .ht-vehicle-badge { display:inline-block; margin-top:.28rem; padding:.12rem .38rem; border-radius:999px; background:#fff4e5; color:#8a4d0b; font-size:.62rem; font-weight:700; }
    .ht-place-field { position:relative; }
    .ht-place-suggestions { position:fixed; z-index:1100; width:max-content; min-width:min(14rem,calc(100vw - 1.5rem)); max-width:min(21rem,calc(100vw - 1.5rem)); max-height:min(14rem,40vh); overflow-y:auto; padding:.45rem; border:1px solid #dbe3ed; border-radius:.75rem; background:#fff; box-shadow:0 12px 32px rgba(15,23,42,.16); }
    .ht-place-suggestions[hidden] { display:none; }
    .ht-place-option { display:flex; width:100%; align-items:baseline; gap:.35rem; padding:.34rem .45rem; border:0; border-radius:.45rem; background:transparent; color:var(--ht-ink); text-align:left; cursor:pointer; }
    .ht-place-option:hover,.ht-place-option:focus-visible { outline:0; background:#eff6ff; color:var(--ht-primary-dark); }
    .ht-place-option span { min-width:0; overflow:hidden; font-size:.8rem; font-weight:600; text-overflow:ellipsis; white-space:nowrap; }
    .ht-place-option small { min-width:0; overflow:hidden; color:var(--ht-muted); font-size:.66rem; text-overflow:ellipsis; white-space:nowrap; }
    .ht-leg-price { border-top:1px solid #edf0f4; margin-top:.85rem; padding-top:.7rem; display:flex; justify-content:space-between; gap:.75rem; font-size:.9rem; }
    .ht-status { color:var(--ht-muted); }
    .ht-inquiry { color:#8a4d0b; font-weight:650; }
    .ht-actions { display:flex; flex-wrap:wrap; gap:.55rem; margin-top:.7rem; }
    .ht-button { border:0; border-radius:.7rem; padding:.72rem 1rem; color:#fff; background:var(--ht-primary); font-weight:700; cursor:pointer; }
    .ht-button.secondary { color:var(--ht-ink); background:#fff; border:1px solid var(--ht-border); }
    .ht-button:disabled { opacity:.55; cursor:not-allowed; }
    .ht-remove { color:#b4232a; border:0; background:transparent; font-size:.82rem; }
    .ht-summary { position:sticky; top:1rem; }
    .ht-summary-row { display:flex; justify-content:space-between; gap:1rem; padding:.6rem 0; border-bottom:1px solid #edf0f4; font-size:.84rem; }
    .ht-total { display:flex; justify-content:space-between; gap:1rem; padding-top:.9rem; font-size:1.15rem; font-weight:750; }
    .ht-map-panel { margin-top:.9rem; padding:.7rem; border:1px solid #edf0f4; border-radius:.75rem; background:#fff; }
    .ht-map-head { display:flex; align-items:center; justify-content:space-between; gap:.6rem; margin-bottom:.45rem; }
    .ht-map-head h3 { margin:0; color:var(--ht-ink); font-size:.9rem; font-weight:700; }
    .ht-map-toggle { padding:0; border:0; background:transparent; color:var(--ht-primary); font-size:.76rem; font-weight:700; cursor:pointer; }
    .ht-map-toggle:focus-visible { outline:2px solid var(--ht-primary); outline-offset:3px; border-radius:2px; }
    .ht-map-container[hidden] { display:none; }
    .ht-map { height:250px; border-radius:.65rem; overflow:hidden; background:#e9eef5; }
    .ht-error { color:#b4232a; font-size:.82rem; margin-top:.7rem; }
    .ht-empty { padding:1rem; border:1px dashed #cbd5e1; border-radius:.8rem; color:var(--ht-muted); text-align:center; }
    .ht-mobile-summary-toggle { display:none; }
    @media(max-width:820px) {
        .ht-grid { grid-template-columns:1fr; }
        .ht-summary { position:fixed; z-index:1050; left:0; right:0; bottom:0; top:auto; max-height:min(82dvh, 720px); overflow-y:auto; margin:0; padding:.65rem .85rem calc(.75rem + env(safe-area-inset-bottom)); border-radius:1rem 1rem 0 0; box-shadow:0 -10px 32px #17203326; }
        .ht-summary h2 { display:none; }
        .ht-mobile-summary-toggle { display:flex; align-items:center; justify-content:space-between; width:100%; min-height:2.75rem; padding:0; margin:0 0 .3rem; border:0; background:transparent; color:var(--ht-ink); text-align:left; font-weight:700; }
        .ht-mobile-summary-toggle-label { display:flex; flex-direction:column; gap:.1rem; }
        .ht-mobile-summary-toggle small { color:var(--ht-muted); font-size:.74rem; font-weight:500; }
        .ht-mobile-summary-chevron { color:var(--ht-primary); font-size:1.15rem; transition:transform .18s ease; }
        .ht-summary:not(.is-expanded) #ht-summary-party,
        .ht-summary:not(.is-expanded) #ht-summary-legs,
        .ht-summary:not(.is-expanded) #ht-inquiry-note,
        .ht-summary:not(.is-expanded) #ht-map-panel { display:none; }
        .ht-summary.is-expanded .ht-mobile-summary-chevron { transform:rotate(180deg); }
        .ht-summary .ht-total { padding-top:.25rem; font-size:1.05rem; }
        .ht-summary .ht-actions { margin-top:.55rem; }
        .ht-summary .ht-actions .ht-button { width:100%; min-height:2.85rem; }
        body.hotel-transfer-booking .whatsapp-float { bottom:calc(196px + env(safe-area-inset-bottom)); }
        body.hotel-transfer-booking .call-float { bottom:calc(248px + env(safe-area-inset-bottom)); }
        body.hotel-transfer-booking.hotel-transfer-summary-expanded .whatsapp-float,
        body.hotel-transfer-booking.hotel-transfer-summary-expanded .call-float { display:none; }
        .ht-party { grid-template-columns:1fr; }
        .ht-hero-inner { grid-template-columns:1fr; gap:1rem; }
        .ht-hero-trust { border-left:0; border-top:1px solid rgba(255,255,255,.24); padding:1rem 0 0; }
        .hotel-transfer-page { padding-bottom:9rem; }
    }
    @media(max-width:560px) { .hotel-transfer-wrap { width:calc(100% - 1rem); margin-top:.7rem; } .hotel-transfer-hero { padding:1.05rem 0 1.2rem; } .ht-fields { grid-template-columns:1fr; } .ht-panel,.ht-leg { border-radius:.8rem; padding:.85rem; } .ht-map { height:215px; } }
</style>
@endpush

@section('content')
<main class="hotel-transfer-page">
    <header class="hotel-transfer-hero">
        <div class="hotel-transfer-wrap ht-hero-inner" style="margin-top:0;margin-bottom:0">
            <div class="ht-hero-copy">
                <div class="ht-hero-eyebrow">Private transfers across Sri Lanka</div>
                <h1>Hotel Transfers, Planned Around You</h1>
                <p>Choose your locations, dates and vehicle for each ride. Add a return journey or as many hotel-to-hotel trips as you need.</p>
            </div>
            <div class="ht-hero-trust" aria-label="Transfer service benefits">
                <span>Experienced Drivers</span>
                <span>Clear Price for Every Trip</span>
                <span>Airport and Hotel Pickup</span>
                <span>Secure Shared Checkout</span>
            </div>
        </div>
    </header>
    <div class="hotel-transfer-wrap ht-grid">
        <section aria-label="Transfer itinerary">
            <div class="ht-panel">
                <h2>Your travellers</h2>
                <div class="ht-party" id="ht-party"></div>
            </div>
            <div id="ht-legs"></div>
            <div class="ht-actions">
                <button class="ht-button secondary" id="ht-add-leg" type="button">Add transfer</button>
                <button class="ht-button secondary" id="ht-add-return" type="button">Add return transfer</button>
            </div>
            <div id="ht-page-error" class="ht-error" role="alert"></div>
        </section>
        <aside class="ht-panel ht-summary" aria-label="Itinerary summary">
            <button class="ht-mobile-summary-toggle" id="ht-summary-toggle" type="button" aria-controls="ht-summary-content" aria-expanded="false">
                <span class="ht-mobile-summary-toggle-label"><span>View itinerary &amp; route map</span><small id="ht-summary-count">1 transfer</small></span>
                <span class="ht-mobile-summary-chevron" aria-hidden="true">⌃</span>
            </button>
            <div id="ht-summary-content">
            <h2>Itinerary summary</h2>
            <p class="ht-subtle" id="ht-summary-party"></p>
            <div id="ht-summary-legs"></div>
            <div class="ht-total"><span>Priced transfers</span><span id="ht-total">—</span></div>
            <p class="ht-subtle" id="ht-inquiry-note"></p>
            <section class="ht-map-panel" id="ht-map-panel" aria-labelledby="ht-map-title">
                <div class="ht-map-head"><h3 id="ht-map-title">Route map</h3><button class="ht-map-toggle" id="ht-map-toggle" type="button" aria-expanded="true" aria-controls="ht-map-container">Hide map</button></div>
                <div class="ht-map-container" id="ht-map-container"><div class="ht-map" id="ht-map" role="img" aria-label="Map showing transfer locations in journey order"></div><p class="ht-subtle" id="ht-map-help" aria-live="polite" style="margin:.45rem 0 0">Select locations to see them on the map.</p></div>
            </section>
            <div class="ht-actions"><button class="ht-button" id="ht-checkout" type="button" disabled>Continue to checkout</button></div>
            </div>
        </aside>
    </div>
</main>
@endsection

@push('scripts')
<script>
(() => {
    document.body.classList.add('hotel-transfer-booking');
    const apiBase = '/api/public/hotel-transfers';
    const displayCurrency = @json(app(\App\Services\CurrencyService::class)->getSelectedCurrency());
    const state = { adults: 2, children: 0, luggage: 2, groups: [], legs: [], map: null, markers: [], infoWindow: null, mapsReady: null };
    const $ = (id) => document.getElementById(id);
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const localDate = (date) => `${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;
    const asDate = (value) => { const d = new Date(value + 'T12:00:00'); d.setDate(d.getDate() + 1); return localDate(d); };
    const today = () => localDate(new Date());
    const money = (amount, currency) => new Intl.NumberFormat(undefined, { style:'currency', currency:currency || 'LKR', maximumFractionDigits:2 }).format(Number(amount || 0));
    const friendlyVehicleError = (message) => /fit|capacity|passengers|luggage/i.test(String(message || ''))
        ? 'This vehicle does not fit the number of travellers and bags selected.'
        : /unavailable|inactive|hidden|pricing|price/i.test(String(message || ''))
            ? 'This vehicle is unavailable for the selected trip.'
            : 'We could not check this vehicle. Please try another or try again.';
    const friendlyTripError = (message) => /location|place|hotel|pickup|drop.?off/i.test(String(message || ''))
        ? 'Please check the selected places and try again.'
        : 'We could not check this trip right now. Please try again.';
    const newLeg = (source, isReturn = false) => ({
        id: crypto.randomUUID(), isReturn,
        pickup: source?.dropoff ? {...source.dropoff} : null,
        dropoff: isReturn && state.legs[0]?.pickup ? {...state.legs[0].pickup} : null,
        date: source?.date ? asDate(source.date) : '', time: source?.time || '09:00',
        vehicle_group_id: source?.vehicle_group_id || '', quote: null, error: '',
        inheritedPickup: !!source, inheritedDate: !!source, inheritedVehicle: !!source,
        inheritedDropoff: !!(isReturn && state.legs[0]?.pickup),
    });
    const hotelOnly = (index, field) => field === 'pickup' ? index > 0 : index < state.legs.length - 1;

    async function loadOptions() {
        const response = await fetch(apiBase + '/options', { headers:{Accept:'application/json'} });
        const payload = await response.json();
        if (!response.ok || !payload.success) throw new Error(payload.message || 'Hotel Transfers are not available.');
        state.groups = payload.data.vehicle_groups || [];
        state.legs = [newLeg(null)];
        render();
    }

    async function loadMaps() {
        if (state.map) return state.map;
        if (state.mapsReady) return state.mapsReady;
        state.mapsReady = (async () => {
            if (!window.google?.maps) {
                const configResponse = await fetch('/api/places/config', {headers:{Accept:'application/json'}});
                const config = await configResponse.json();
                const key = config.api_key || config.data?.api_key || config.data?.maps_api_key;
                if (!configResponse.ok || !key) throw new Error('The map is unavailable right now. You can still continue with your booking.');
                await new Promise((resolve, reject) => {
                    const callback = 'hotelTransferMapsReady';
                    let timeout;
                    window[callback] = () => { clearTimeout(timeout); window.google?.maps ? resolve() : reject(new Error('Google Maps did not finish loading.')); };
                    const script = document.createElement('script');
                    script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(key)}&loading=async&callback=${callback}`;
                    script.async = true;
                    script.onerror = () => { clearTimeout(timeout); reject(new Error('The map could not be loaded. You can still continue with your booking.')); };
                    timeout = setTimeout(() => reject(new Error('The map is taking longer than expected. You can still continue with your booking.')), 15000);
                    document.head.appendChild(script);
                });
            }
            state.map = new google.maps.Map($('ht-map'), {center:{lat:7.8731,lng:80.7718},zoom:7,mapTypeControl:false,streetViewControl:false,fullscreenControl:true,gestureHandling:'cooperative'});
            state.infoWindow = new google.maps.InfoWindow();
            drawMap();
        })().catch(error => { state.mapsReady = null; throw error; });
        return state.mapsReady;
    }

    function applySelectedPlace(leg, field, selected) {
        const index = state.legs.indexOf(leg);
        leg[field] = selected;
        if (field === 'pickup') leg.inheritedPickup = false;
        if (field === 'pickup' && index === 0) {
            const returnLeg = state.legs.find(item => item.isReturn);
            if (returnLeg?.inheritedDropoff) { returnLeg.dropoff = {...selected}; returnLeg.quote = null; }
        }
        if (field === 'dropoff') {
            leg.inheritedDropoff = false;
            const returnLeg = state.legs.find(item => item.isReturn);
            if (returnLeg?.inheritedPickup && index === state.legs.length - 2) { returnLeg.pickup = {...selected}; returnLeg.quote = null; }
        }
        leg.quote = null; leg.polyline = ''; leg.error = '';
        render(); quoteLeg(leg);
        const returnLeg = state.legs.find(item => item.isReturn);
        if (returnLeg && returnLeg !== leg && !returnLeg.quote) quoteLeg(returnLeg);
    }

    function positionPlaceSuggestions(input, menu) {
        const rect = input.getBoundingClientRect();
        const width = Math.min(Math.max(rect.width, 224), window.innerWidth - 24);
        const left = Math.min(Math.max(12, rect.left), window.innerWidth - width - 12);
        const estimatedHeight = Math.min(230, window.innerHeight * .4);
        const top = rect.bottom + estimatedHeight + 12 > window.innerHeight
            ? Math.max(12, rect.top - estimatedHeight - 8)
            : rect.bottom + 8;
        menu.style.width = `${width}px`;
        menu.style.left = `${left}px`;
        menu.style.top = `${top}px`;
    }

    let placeSearchTimer;
    let placeSearchSequence = 0;
    async function searchTransferPlaces(input) {
        const query = input.value.trim(), sequence = ++placeSearchSequence;
        const menu = input.parentElement.querySelector('.ht-place-suggestions');
        const [legId, field] = input.dataset.place.split(':');
        const legIndex = state.legs.findIndex(item => item.id === legId);
        const hotelOnlySearch = hotelOnly(legIndex, field);
        clearTimeout(placeSearchTimer);
        menu.hidden = true; menu.innerHTML = '';
        if (query.length < 2) return;
        placeSearchTimer = setTimeout(async () => {
            try {
                const params = new URLSearchParams({query, limit:'5'});
                if (hotelOnlySearch) ['hotel','lodging','resort_hotel','motel','hostel'].forEach(type => params.append('place_types[]', type));
                const response = await fetch(`/api/places/search?${params.toString()}`, {headers:{Accept:'application/json'}});
                const result = await response.json();
                if (sequence !== placeSearchSequence || !input.isConnected) return;
                const matches = result.status === 'success' && Array.isArray(result.data) ? result.data : [];
                menu.innerHTML = matches.length ? matches.map(item => `<button class="ht-place-option" type="button" role="option" data-place-result="${esc(item.place_id)}"><span>${esc(item.main_text || item.description)}</span><small>${esc(item.secondary_text || item.description || 'Google location')}</small></button>`).join('') : '<div class="ht-place-option" role="status">No locations found. Try another search.</div>';
                menu.hidden = false;
                positionPlaceSuggestions(input, menu);
            } catch (_) {
                if (sequence === placeSearchSequence && input.isConnected) { menu.innerHTML = '<div class="ht-place-option" role="status">Location search is unavailable. Please try again.</div>'; menu.hidden = false; }
            }
        }, 250);
    }

    async function quoteLeg(leg) {
        if (!leg.pickup || !leg.dropoff || !leg.date || !leg.time || !state.groups.length) {
            leg.groupQuotes = {};
            leg.quote = null;
            leg.error = '';
            render();
            return;
        }
        const requestId = leg.quoteRequestId = (leg.quoteRequestId || 0) + 1;
        leg.groupQuotes = {};
        leg.quote = null;
        leg.error = '';
        render();
        try {
            await new Promise(resolve => setTimeout(resolve, 160));
            if (leg.quoteRequestId !== requestId) return;
            const response = await fetch(apiBase + '/quote-options', {
                method:'POST', headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content || ''},
                body:JSON.stringify({vehicle_group_ids:state.groups.map(group => group.id),pickup:leg.pickup,dropoff:leg.dropoff,date:leg.date,time:leg.time,passengers:state.adults+state.children,luggage:state.luggage,currency:displayCurrency}),
            });
            const payload = await response.json();
            if (!response.ok || !payload.success) throw new Error(friendlyTripError(payload.message || Object.values(payload.errors || {}).flat()[0]));
            if (leg.quoteRequestId === requestId) {
                leg.groupQuotes = payload.data?.quotes || {};
                leg.polyline = payload.data?.polyline || '';
                const selectedQuote = leg.groupQuotes[String(leg.vehicle_group_id)];
                leg.quote = selectedQuote?.status === 'priced' || selectedQuote?.status === 'inquiry_only' ? selectedQuote : null;
                if (selectedQuote?.status === 'unavailable') leg.error = friendlyVehicleError(selectedQuote.reason);
                render();
            }
        } catch (error) { if (leg.quoteRequestId === requestId) { leg.error = friendlyTripError(error.message); render(); } }
    }

    function getTotal() { return state.legs.reduce((sum, leg) => sum + (leg.quote?.status === 'priced' ? Number(leg.quote.total_amount || 0) : 0), 0); }
    function renderParty() {
        $('ht-party').innerHTML = [['adults','Adults',1],['children','Children',0],['luggage','Luggage',0]].map(([key,label,min]) => `
            <div class="ht-counter"><div><strong>${label}</strong><small>${state[key]} selected</small></div><div><button type="button" data-count="${key}" data-delta="-1" ${state[key] <= min ? 'disabled':''} aria-label="Remove ${label}">−</button> <button type="button" data-count="${key}" data-delta="1" aria-label="Add ${label}">+</button></div></div>`).join('');
        $('ht-summary-party').textContent = `${state.adults + state.children} travellers · ${state.luggage} bags`;
    }
    function renderLegs() {
        $('ht-legs').innerHTML = state.legs.map((leg,index) => {
            const selectedGroup = state.groups.find(group => String(group.id) === String(leg.vehicle_group_id));
            const vehicleCards = state.groups.map(group => {
                const selected = String(group.id) === String(leg.vehicle_group_id);
                const quote = leg.groupQuotes?.[String(group.id)];
                const thumbnail = group.thumbnail_url || (typeof group.thumbnail === 'string' ? group.thumbnail : group.thumbnail?.url || '');
                const routePrice = quote?.status === 'priced'
                    ? money(quote.total_amount, quote.currency || 'LKR')
                    : quote?.status === 'inquiry_only' || group.is_inquiry_only ? 'Price on request'
                        : quote?.status === 'unavailable' ? 'Doesn’t fit your travellers or bags'
                            : leg.pickup && leg.dropoff && leg.date ? 'Checking price…' : 'Enter both places and a date to see the price';
                const image = thumbnail
                    ? `<img class="ht-vehicle-image" src="${esc(thumbnail)}" alt="" loading="lazy" onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'ht-vehicle-image ht-vehicle-placeholder',textContent:'🚘'}))">`
                    : '<span class="ht-vehicle-image ht-vehicle-placeholder" aria-hidden="true">🚘</span>';
                return `<button class="ht-vehicle-option" type="button" role="option" aria-selected="${selected}" data-group-option="${esc(leg.id)}" data-group-value="${esc(group.id)}" data-group-search="${esc(group.name.toLowerCase())}">${image}<span class="ht-vehicle-copy"><span class="ht-vehicle-title">${esc(group.name)}</span><span class="ht-vehicle-meta"><span>♙ ${esc(group.max_passengers ?? '—')} passengers</span><span>▱ ${esc(group.max_luggage ?? '—')} bags</span></span><span class="ht-vehicle-price"><small>TRIP PRICE</small>${routePrice}</span>${group.is_inquiry_only ? '<span class="ht-vehicle-badge">Request a quote</span>' : ''}</span></button>`;
            }).join('');
            const currentThumbnail = selectedGroup?.thumbnail_url || (typeof selectedGroup?.thumbnail === 'string' ? selectedGroup.thumbnail : selectedGroup?.thumbnail?.url || '');
            const currentImage = currentThumbnail
                ? `<img class="ht-vehicle-image" src="${esc(currentThumbnail)}" alt="" loading="lazy" onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'ht-vehicle-image ht-vehicle-placeholder',textContent:'🚘'}))">`
                : '<span class="ht-vehicle-image ht-vehicle-placeholder" aria-hidden="true">🚘</span>';
            const selectedGroupQuote = selectedGroup ? leg.groupQuotes?.[String(selectedGroup.id)] : null;
            const selectedPrice = selectedGroupQuote?.status === 'priced'
                ? money(selectedGroupQuote.total_amount, selectedGroupQuote.currency || 'LKR')
                : selectedGroupQuote?.status === 'inquiry_only' || selectedGroup?.is_inquiry_only ? 'Price on request'
                : selectedGroupQuote?.status === 'unavailable' ? 'Doesn’t fit your travellers or bags'
                    : leg.pickup && leg.dropoff && leg.date && selectedGroup ? 'Checking price…' : '';
            const status = leg.error ? `<span class="ht-error">${esc(leg.error)}</span>`
                : !leg.pickup || !leg.dropoff || !leg.date || !leg.vehicle_group_id ? 'Complete locations and date to get a price.'
                : !leg.quote ? 'Checking your trip…'
                : leg.quote.status === 'inquiry_only' ? '<span class="ht-inquiry">Our team will confirm this price</span>'
                : money(leg.quote.total_amount, leg.quote.currency);
            return `<article class="ht-leg" data-leg="${leg.id}">
                <div class="ht-leg-head"><span class="ht-leg-title">${leg.isReturn ? 'Return transfer' : `Transfer ${index + 1}`}</span>${state.legs.length > 1 ? `<button class="ht-remove" type="button" data-remove="${leg.id}">Remove</button>`:''}</div>
                <div class="ht-fields">
                    <div class="ht-field"><label>Pickup ${hotelOnly(index,'pickup') ? '· Hotel' : ''}</label><div class="ht-place-field"><input data-place="${leg.id}:pickup" value="${esc(leg.pickup?.name || '')}" placeholder="Search an airport, hotel or place" autocomplete="off" aria-label="Pickup location" aria-autocomplete="list" aria-haspopup="listbox"><div class="ht-place-suggestions" role="listbox" hidden></div></div></div>
                    <div class="ht-field"><label>Drop-off ${hotelOnly(index,'dropoff') ? '· Hotel' : ''}</label><div class="ht-place-field"><input data-place="${leg.id}:dropoff" value="${esc(leg.dropoff?.name || '')}" placeholder="Search an airport, hotel or place" autocomplete="off" aria-label="Drop-off location" aria-autocomplete="list" aria-haspopup="listbox"><div class="ht-place-suggestions" role="listbox" hidden></div></div></div>
                    <div class="ht-field"><label>Date</label><input type="date" min="${today()}" data-date="${leg.id}" value="${esc(leg.date)}" aria-label="Transfer date. Choose a date from the calendar." title="Choose a date from the calendar" inputmode="none" autocomplete="off"></div>
                    <div class="ht-field"><label>Pickup time</label><input type="time" data-time="${leg.id}" value="${esc(leg.time)}" aria-label="Pickup time. Choose a time from the time picker." title="Choose a time from the time picker" inputmode="none" autocomplete="off"></div>
                    <div class="ht-field ht-vehicle-select" data-vehicle-select="${esc(leg.id)}">
                        <label>Choose a vehicle</label>
                        <button class="ht-vehicle-trigger" type="button" aria-haspopup="listbox" aria-expanded="false" aria-label="${selectedGroup ? `Selected vehicle, ${esc(selectedGroup.name)}` : 'Choose a vehicle'}" data-vehicle-trigger="${esc(leg.id)}">
                            <span class="ht-vehicle-trigger-copy">${selectedGroup ? `${currentImage}<span class="ht-vehicle-copy"><span class="ht-vehicle-title">${esc(selectedGroup.name)}</span><span class="ht-vehicle-meta"><span>♙ ${esc(selectedGroup.max_passengers ?? '—')} passengers</span><span>▱ ${esc(selectedGroup.max_luggage ?? '—')} bags</span></span>${selectedGroup.is_inquiry_only ? '<span class="ht-vehicle-badge">Request a quote</span>' : selectedPrice ? `<span class="ht-vehicle-price"><small>TRIP PRICE</small>${selectedPrice}</span>` : ''}</span>` : '<span class="ht-subtle">Choose a vehicle</span>'}</span>
                            <span class="ht-vehicle-chevron" aria-hidden="true">⌄</span>
                        </button>
                        <div class="ht-vehicle-menu" data-vehicle-menu="${esc(leg.id)}" hidden>
                            <div class="ht-vehicle-search-wrap"><input class="ht-vehicle-search" type="search" data-vehicle-search="${esc(leg.id)}" placeholder="Search vehicles" autocomplete="off" aria-label="Search vehicles" role="combobox" aria-expanded="true" aria-controls="ht-vehicle-options-${esc(leg.id)}"></div>
                            <div class="ht-vehicle-options" id="ht-vehicle-options-${esc(leg.id)}" role="listbox" aria-label="Available vehicles">${vehicleCards || '<div class="ht-empty">No vehicles are available.</div>'}</div>
                            <div class="ht-subtle ht-vehicle-empty" data-vehicle-empty="${esc(leg.id)}" hidden>No matching vehicles found.</div>
                        </div>
                    </div>
                </div>
                <div class="ht-leg-price"><span class="ht-status">${status}</span><span>${leg.quote?.status === 'inquiry_only' ? 'Price confirmed by our team' : (leg.quote?.distance_km ? `${Number(leg.quote.distance_km).toFixed(1)} km` : '')}</span></div>
            </article>`;
        }).join('');
    }
    function renderSummary() {
        $('ht-summary-legs').innerHTML = state.legs.map((leg,index) => `<div class="ht-summary-row"><span>${leg.isReturn ? 'Return' : `Transfer ${index+1}`}<br><small>${esc(leg.pickup?.name || 'Choose pickup')} → ${esc(leg.dropoff?.name || 'Choose drop-off')}</small></span><strong>${leg.quote?.status === 'priced' ? money(leg.quote.total_amount,leg.quote.currency) : leg.quote?.status === 'inquiry_only' ? 'Price on request' : '—'}</strong></div>`).join('');
        $('ht-summary-count').textContent = `${state.legs.length} transfer${state.legs.length === 1 ? '' : 's'}${state.legs.some(leg => leg.isReturn) ? ' · return included' : ''}`;
        const currency = state.legs.find(leg => leg.quote?.currency)?.quote.currency || 'LKR';
        $('ht-total').textContent = money(getTotal(), currency);
        const inquiries = state.legs.filter(leg => leg.quote?.status === 'inquiry_only').length;
        $('ht-inquiry-note').textContent = inquiries ? `Our team will confirm the price for ${inquiries} trip${inquiries === 1 ? '' : 's'}.` : 'Some vehicles need a quote. They are clearly marked.';
        $('ht-checkout').disabled = state.legs.some(leg => !leg.quote) || state.legs.length === 0;
        drawMap();
    }
    function drawMap() {
        if (!state.map || !window.google?.maps) return;
        state.markers.forEach(marker => marker.setMap(null)); state.markers = [];
        const places = [];
        state.legs.forEach(leg => [leg.pickup,leg.dropoff].forEach(place => {
            if (place && Number.isFinite(Number(place.latitude)) && Number.isFinite(Number(place.longitude)) && places.at(-1)?.place_id !== place.place_id) places.push(place);
        }));
        if (!places.length) { $('ht-map-help').textContent = 'Select locations to see them on the map.'; return; }
        const bounds = new google.maps.LatLngBounds();
        const colors = ['#bf2629','#126b9a','#23835b','#7650a0','#c27616'];
        state.legs.forEach((leg,index) => {
            const pickup = leg.pickup, dropoff = leg.dropoff;
            if (!pickup || !dropoff || !Number.isFinite(Number(pickup.latitude)) || !Number.isFinite(Number(pickup.longitude)) || !Number.isFinite(Number(dropoff.latitude)) || !Number.isFinite(Number(dropoff.longitude))) return;
            const routePath = decodeTransferPolyline(leg.polyline);
            const path = routePath.length > 1 ? routePath : [pickup,dropoff].map(place => ({lat:Number(place.latitude),lng:Number(place.longitude)}));
            path.forEach(point => bounds.extend(point));
            state.markers.push(new google.maps.Polyline({map:state.map,path,strokeColor:colors[index % colors.length],strokeOpacity:routePath.length > 1 ? .88 : .55,strokeWeight:routePath.length > 1 ? 4 : 3,geodesic:routePath.length < 2}));
        });
        places.forEach((place,index) => {
            const position = {lat:Number(place.latitude),lng:Number(place.longitude)};
            bounds.extend(position);
            const marker = new google.maps.Marker({map:state.map,position,title:`Stop ${index+1}: ${place.name}`,label:{text:String(index+1),color:'#fff',fontWeight:'700'},icon:{path:google.maps.SymbolPath.CIRCLE,scale:13,fillColor:colors[Math.min(index,colors.length-1)],fillOpacity:1,strokeColor:'#fff',strokeWeight:2}});
            marker.addListener('click', () => {
                state.infoWindow.setContent(`<div style="min-width:170px"><strong>${esc(place.name)}</strong><div style="font-size:12px;color:#64748b;margin-top:3px">Stop ${index+1} · ${esc(place.address || 'Transfer location')}</div></div>`);
                state.infoWindow.open({map:state.map,anchor:marker});
            });
            state.markers.push(marker);
        });
        if (places.length > 1) state.map.fitBounds(bounds,48);
        else { state.map.setCenter({lat:Number(places[0].latitude),lng:Number(places[0].longitude)}); state.map.setZoom(10); }
        const hasRoadRoute = state.legs.some(leg => decodeTransferPolyline(leg.polyline).length > 1);
        $('ht-map-help').textContent = `${places.length} places shown in trip order.${hasRoadRoute ? ' The road route is shown between your stops.' : ' Your road route will appear once your trip details are complete.'}`;
    }
    function decodeTransferPolyline(encoded) {
        if (!encoded) return [];
        const points=[]; let index=0, lat=0, lng=0;
        while(index<encoded.length) {
            let result=0, shift=0, byte;
            do { byte=encoded.charCodeAt(index++)-63; result|=(byte&0x1f)<<shift; shift+=5; } while(byte>=0x20 && index<encoded.length);
            lat += result&1 ? ~(result>>1) : result>>1;
            result=0; shift=0;
            do { byte=encoded.charCodeAt(index++)-63; result|=(byte&0x1f)<<shift; shift+=5; } while(byte>=0x20 && index<encoded.length);
            lng += result&1 ? ~(result>>1) : result>>1;
            points.push({lat:lat/1e5,lng:lng/1e5});
        }
        return points;
    }
    function render() { renderParty(); renderLegs(); renderSummary(); }

    $('ht-summary-toggle').addEventListener('click', event => {
        const summary = event.currentTarget.closest('.ht-summary');
        const expanded = summary.classList.toggle('is-expanded');
        document.body.classList.toggle('hotel-transfer-summary-expanded', expanded);
        event.currentTarget.setAttribute('aria-expanded', String(expanded));
        if (expanded) requestAnimationFrame(() => loadMaps().then(() => { google.maps.event.trigger(state.map, 'resize'); drawMap(); }).catch(error => { $('ht-map-help').textContent = error.message; }));
    });

    $('ht-map-toggle').addEventListener('click', event => {
        const container = $('ht-map-container');
        const button = event.currentTarget;
        const opening = container.hidden;
        container.hidden = !opening;
        button.textContent = opening ? 'Hide map' : 'Show map';
        button.setAttribute('aria-expanded', String(opening));
        if (opening) requestAnimationFrame(() => loadMaps().then(() => { google.maps.event.trigger(state.map, 'resize'); drawMap(); }).catch(error => { $('ht-map-help').textContent = error.message; }));
    });

    document.addEventListener('click', event => {
        const pickerField = event.target.closest('[data-date], [data-time]');
        if (pickerField && typeof pickerField.showPicker === 'function') {
            try { pickerField.showPicker(); } catch (_) { /* The browser may already have opened its native picker. */ }
        }
        const vehicleTrigger = event.target.closest('[data-vehicle-trigger]');
        if (vehicleTrigger) {
            const selector = vehicleTrigger.closest('.ht-vehicle-select');
            const menu = selector.querySelector('.ht-vehicle-menu');
            const opening = menu.hidden;
            document.querySelectorAll('.ht-vehicle-menu').forEach(item => { item.hidden = true; item.closest('.ht-vehicle-select')?.classList.remove('is-open'); });
            document.querySelectorAll('[data-vehicle-trigger]').forEach(item => item.setAttribute('aria-expanded', 'false'));
            if (opening) {
                menu.hidden = false;
                selector.classList.add('is-open');
                vehicleTrigger.setAttribute('aria-expanded', 'true');
                const search = menu.querySelector('[data-vehicle-search]');
                search.value = '';
                menu.querySelectorAll('[data-group-option]').forEach(option => option.hidden = false);
                menu.querySelector('[data-vehicle-empty]').hidden = true;
                search.focus();
            }
            return;
        }
        const vehicleOption = event.target.closest('[data-group-option]');
        if (vehicleOption) {
            const leg = state.legs.find(item => item.id === vehicleOption.dataset.groupOption);
            if (!leg) return;
            leg.vehicle_group_id = vehicleOption.dataset.groupValue;
            leg.inheritedVehicle = false;
            const selectedQuote = leg.groupQuotes?.[String(leg.vehicle_group_id)];
            leg.quote = selectedQuote?.status === 'priced' || selectedQuote?.status === 'inquiry_only' ? selectedQuote : null;
            leg.error = selectedQuote?.status === 'unavailable' ? friendlyVehicleError(selectedQuote.reason) : '';
            const index = state.legs.indexOf(leg), returnLeg = state.legs.find(item => item.isReturn);
            if (returnLeg?.inheritedVehicle && index === state.legs.length - 2) {
                returnLeg.vehicle_group_id = leg.vehicle_group_id;
                const returnQuote = returnLeg.groupQuotes?.[String(returnLeg.vehicle_group_id)];
                returnLeg.quote = returnQuote?.status === 'priced' || returnQuote?.status === 'inquiry_only' ? returnQuote : null;
                returnLeg.error = returnQuote?.status === 'unavailable' ? friendlyVehicleError(returnQuote.reason) : '';
            }
            render();
            return;
        }
        if (!event.target.closest('.ht-vehicle-select')) {
            document.querySelectorAll('.ht-vehicle-menu').forEach(item => { item.hidden = true; item.closest('.ht-vehicle-select')?.classList.remove('is-open'); });
            document.querySelectorAll('[data-vehicle-trigger]').forEach(item => item.setAttribute('aria-expanded', 'false'));
        }
        const placeResult = event.target.closest('[data-place-result]');
        if (placeResult) {
            const input = placeResult.closest('.ht-place-field').querySelector('[data-place]');
            const [legId, field] = input.dataset.place.split(':');
            const leg = state.legs.find(item => item.id === legId);
            const placeId = placeResult.dataset.placeResult;
            placeResult.closest('.ht-place-suggestions').hidden = true;
            fetch(`/api/places/details?place_id=${encodeURIComponent(placeId)}`, {headers:{Accept:'application/json'}})
                .then(response => response.json())
                .then(result => {
                    const place = result.data;
                    if (result.status !== 'success' || !place?.name || !Number.isFinite(Number(place.latitude)) || !Number.isFinite(Number(place.longitude))) throw new Error('We could not load that location. Please search again.');
                    const hotelTypes = ['lodging','hotel','resort_hotel','motel','hostel','guest_house','bed_and_breakfast','inn','extended_stay_hotel'];
                    const selected = {place_id:place.place_id || placeId,name:place.name,address:place.formatted_address || place.name,latitude:Number(place.latitude),longitude:Number(place.longitude),type:(place.types || []).some(type=>hotelTypes.includes(type))?'hotel':'place'};
                    if (hotelOnly(state.legs.indexOf(leg), field) && selected.type !== 'hotel') { leg.error = 'Choose a hotel for this intermediate transfer location.'; render(); return; }
                    applySelectedPlace(leg, field, selected);
                })
                .catch(error => { if (leg) { leg.error = error.message; render(); } });
            return;
        }
        if (!event.target.closest('.ht-place-field')) document.querySelectorAll('.ht-place-suggestions').forEach(menu => menu.hidden = true);
        const count = event.target.closest('[data-count]');
        if (count) { const key=count.dataset.count, min=key==='adults'?1:0; state[key]=Math.max(min,state[key]+Number(count.dataset.delta)); state.legs.forEach(quoteLeg); render(); return; }
        const remove = event.target.closest('[data-remove]');
        if (remove) {
            state.legs=state.legs.filter(leg=>leg.id!==remove.dataset.remove);
            const returnLeg=state.legs.find(leg=>leg.isReturn), returnIndex=returnLeg ? state.legs.indexOf(returnLeg) : -1;
            const previous=returnIndex > 0 ? state.legs[returnIndex-1] : null;
            if(returnLeg && previous) {
                if(returnLeg.inheritedPickup && previous.dropoff) returnLeg.pickup={...previous.dropoff};
                if(returnLeg.inheritedDate && previous.date) returnLeg.date=asDate(previous.date);
                if(returnLeg.inheritedVehicle) returnLeg.vehicle_group_id=previous.vehicle_group_id;
                returnLeg.quote=null;
            }
            render();
            state.legs.forEach(quoteLeg);
            return;
        }
        if (event.target.id === 'ht-add-leg') {
            const returned=state.legs.findIndex(leg=>leg.isReturn), previous=state.legs[returned === -1 ? state.legs.length-1 : returned-1];
            const leg=newLeg(previous); state.legs.splice(returned === -1 ? state.legs.length : returned,0,leg);
            const returnLeg=state.legs.find(item=>item.isReturn);
            if(returnLeg && previous) {
                if(returnLeg.inheritedPickup && previous.dropoff) returnLeg.pickup={...previous.dropoff};
                if(returnLeg.inheritedDate && previous.date) returnLeg.date=asDate(previous.date);
                if(returnLeg.inheritedVehicle) returnLeg.vehicle_group_id=previous.vehicle_group_id;
                returnLeg.quote=null;
            }
            render();
            quoteLeg(leg);
            if(returnLeg) quoteLeg(returnLeg);
            return;
        }
        if (event.target.id === 'ht-add-return' && !state.legs.some(leg=>leg.isReturn)) {
            const returnLeg = newLeg(state.legs.at(-1), true);
            state.legs.push(returnLeg);
            render();
            quoteLeg(returnLeg);
            return;
        }
    });
    document.addEventListener('keydown', event => {
        if (!event.target.matches('[data-date], [data-time]')) return;
        if (event.key === 'Tab' || event.key === 'Shift') return;
        if (event.key === 'Escape') return;
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            try { event.target.showPicker?.(); } catch (_) {}
            return;
        }
        event.preventDefault();
    });
    document.addEventListener('change', event => {
        const groupId=event.target.dataset.group, dateId=event.target.dataset.date, timeId=event.target.dataset.time;
        const leg=state.legs.find(item=>item.id===groupId||item.id===dateId||item.id===timeId);
        if(!leg) return;
        if(groupId) {
            leg.vehicle_group_id=event.target.value;
            leg.inheritedVehicle=false;
            const index=state.legs.indexOf(leg), returnLeg=state.legs.find(item=>item.isReturn);
            if(returnLeg?.inheritedVehicle && index===state.legs.length-2) returnLeg.vehicle_group_id=leg.vehicle_group_id;
            if(returnLeg?.inheritedVehicle && index===state.legs.length-2) returnLeg.quote=null;
        }
        if(dateId) {
            leg.date=event.target.value;
            leg.inheritedDate=false;
            const index=state.legs.indexOf(leg), returnLeg=state.legs.find(item=>item.isReturn);
            if(returnLeg?.inheritedDate && index===state.legs.length-2) returnLeg.date=asDate(leg.date);
            if(returnLeg?.inheritedDate && index===state.legs.length-2) returnLeg.quote=null;
        }
        if(timeId) leg.time=event.target.value;
        leg.quote=null; quoteLeg(leg);
        const index=state.legs.indexOf(leg), returnLeg=state.legs.find(item=>item.isReturn);
        if(returnLeg && index===state.legs.length-2 && (groupId || dateId)) quoteLeg(returnLeg);
    });
    document.addEventListener('input', event => {
        if (event.target.matches('[data-vehicle-search]')) {
            const menu = event.target.closest('.ht-vehicle-menu');
            const query = event.target.value.trim().toLocaleLowerCase();
            let visible = 0;
            menu.querySelectorAll('[data-group-option]').forEach(option => {
                const matches = option.dataset.groupSearch.includes(query);
                option.hidden = !matches;
                if (matches) visible++;
            });
            menu.querySelector('[data-vehicle-empty]').hidden = visible > 0;
            return;
        }
        if (event.target.matches('[data-place]')) {
            const [id,field]=event.target.dataset.place.split(':');
            const leg=state.legs.find(item=>item.id===id); if(leg) { leg[field]=null; leg.quote=null; leg.polyline=''; leg.error=''; renderSummary(); searchTransferPlaces(event.target); }
        }
    });
    $('ht-checkout').addEventListener('click', async event => {
        const button=event.currentTarget;
        button.disabled=true;
        $('ht-page-error').textContent='Checking your trip details…';
        try {
            const response=await fetch('/hotel-transfers/checkout/start', {
                method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content || ''},
                body:JSON.stringify({adults:state.adults,children:state.children,luggage:state.luggage,legs:state.legs.map(leg=>({is_return:leg.isReturn,vehicle_group_id:leg.vehicle_group_id,pickup:leg.pickup,dropoff:leg.dropoff,date:leg.date,time:leg.time}))}),
            });
            const payload=await response.json();
            if(!response.ok || !payload.success) throw new Error('We could not start checkout. Please check your trip details and try again.');
            window.location.assign(payload.data.checkout_url);
        } catch(error) {
            $('ht-page-error').textContent='We could not start checkout. Please check your trip details and try again.';
            button.disabled=false;
        }
    });
    loadOptions().then(() => {
        if (!window.matchMedia('(max-width: 820px)').matches) {
            loadMaps().catch(error => { $('ht-map-help').textContent = error.message; });
        }
    }).catch(error => { $('ht-page-error').textContent=error.message; $('ht-legs').innerHTML='<div class="ht-empty">Hotel Transfers are unavailable right now.</div>'; });
})();
</script>
@endpush
