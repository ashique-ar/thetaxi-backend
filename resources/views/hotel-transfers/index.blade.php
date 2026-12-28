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
    .ht-place-field input, .ht-field input[type="date"], .ht-field input[type="time"] { min-height:3.05rem; border-radius:.72rem; padding:.72rem .8rem; font-size:.92rem; transition:border-color .15s ease, box-shadow .15s ease; }
    .ht-place-field input { padding-left:2.45rem; background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='18' height='18' viewBox='0 0 24 24' fill='none' stroke='%2364758b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z'/%3E%3Ccircle cx='12' cy='10' r='2.5'/%3E%3C/svg%3E") no-repeat .8rem center; }
    .ht-field input:focus-visible { outline:0; box-shadow:0 0 0 .2rem color-mix(in srgb, var(--ht-primary) 16%, transparent); }
    .ht-vehicle-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.6rem; grid-column:1/-1; }
    .ht-vehicle-card { display:grid; grid-template-columns:4.5rem minmax(0,1fr); gap:.65rem; align-items:center; min-width:0; padding:.6rem; border:1px solid #dbe3ec; border-radius:.8rem; background:#fff; cursor:pointer; transition:border-color .15s ease,background-color .15s ease,box-shadow .15s ease; }
    .ht-vehicle-card:hover { border-color:#aebccc; background:#fbfcfe; }
    .ht-vehicle-card:has(input:checked) { border-color:var(--ht-primary); background:color-mix(in srgb,var(--ht-primary) 4%,#fff); box-shadow:0 0 0 2px color-mix(in srgb,var(--ht-primary) 12%,transparent); }
    .ht-vehicle-card:focus-within { outline:2px solid color-mix(in srgb,var(--ht-primary) 28%,transparent); outline-offset:2px; }
    .ht-vehicle-card input { position:absolute; opacity:0; pointer-events:none; }
    .ht-vehicle-image { width:4.5rem; height:3.65rem; object-fit:cover; border-radius:.55rem; background:#eef2f6; }
    .ht-vehicle-placeholder { display:grid; place-items:center; color:#64748b; font-size:1.4rem; }
    .ht-vehicle-copy { min-width:0; }
    .ht-vehicle-title { display:block; overflow:hidden; color:#172033; font-size:.82rem; font-weight:700; line-height:1.25; text-overflow:ellipsis; white-space:nowrap; }
    .ht-vehicle-meta { display:flex; flex-wrap:wrap; gap:.25rem .6rem; margin-top:.3rem; color:var(--ht-muted); font-size:.68rem; }
    .ht-vehicle-meta span { display:inline-flex; align-items:center; gap:.22rem; }
    .ht-vehicle-price { display:block; margin-top:.35rem; color:var(--ht-primary); font-size:.74rem; font-weight:750; line-height:1.2; }
    .ht-vehicle-price small { display:block; margin-bottom:.1rem; color:var(--ht-muted); font-size:.57rem; font-weight:650; letter-spacing:.04em; }
    .ht-vehicle-badge { display:inline-block; margin-top:.28rem; padding:.12rem .38rem; border-radius:999px; background:#fff4e5; color:#8a4d0b; font-size:.62rem; font-weight:700; }
    .ht-place-field { position:relative; }
    .ht-place-suggestions { position:absolute; z-index:20; top:100%; left:0; right:0; max-height:15rem; overflow:auto; background:#fff; border:1px solid var(--ht-border); border-radius:.7rem; box-shadow:0 12px 28px #1720331c; }
    .ht-place-suggestions[hidden] { display:none; }
    .ht-place-option { display:block; width:100%; padding:.65rem .75rem; border:0; border-bottom:1px solid #edf0f4; background:#fff; color:var(--ht-ink); text-align:left; cursor:pointer; }
    .ht-place-option:hover,.ht-place-option:focus { background:#f6f8fb; }
    .ht-place-option small { display:block; color:var(--ht-muted); margin-top:.12rem; }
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
    .ht-map { height:250px; border-radius:.8rem; overflow:hidden; background:#e9eef5; margin-top:.85rem; }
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
        .ht-summary:not(.is-expanded) #ht-map,
        .ht-summary:not(.is-expanded) #ht-map-help { display:none; }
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
    @media(max-width:560px) { .hotel-transfer-wrap { width:calc(100% - 1rem); margin-top:.7rem; } .hotel-transfer-hero { padding:1.05rem 0 1.2rem; } .ht-fields { grid-template-columns:1fr; } .ht-vehicle-grid { grid-template-columns:1fr; } .ht-panel,.ht-leg { border-radius:.8rem; padding:.85rem; } .ht-map { height:215px; } }
</style>
@endpush

@section('content')
<main class="hotel-transfer-page">
    <header class="hotel-transfer-hero">
        <div class="hotel-transfer-wrap ht-hero-inner" style="margin-top:0;margin-bottom:0">
            <div class="ht-hero-copy">
                <div class="ht-hero-eyebrow">Private transfers across Sri Lanka</div>
                <h1>Hotel Transfers, Planned Around You</h1>
                <p>Choose your locations, dates and vehicle group for every transfer. Add a return journey or as many hotel-to-hotel legs as you need.</p>
            </div>
            <div class="ht-hero-trust" aria-label="Transfer service benefits">
                <span>Experienced Drivers</span>
                <span>Clear Per-leg Pricing</span>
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
            <div class="ht-map" id="ht-map" aria-label="Map of selected transfer locations"></div>
            <div class="ht-subtle" id="ht-map-help" style="margin-top:.45rem">Select locations to see them on the map.</div>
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
    const state = { adults: 2, children: 0, luggage: 2, groups: [], legs: [], map: null, markers: [], mapsReady: null, request: 0 };
    const $ = (id) => document.getElementById(id);
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const localDate = (date) => `${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;
    const asDate = (value) => { const d = new Date(value + 'T12:00:00'); d.setDate(d.getDate() + 1); return localDate(d); };
    const today = () => localDate(new Date());
    const money = (amount, currency) => new Intl.NumberFormat(undefined, { style:'currency', currency:currency || 'LKR', maximumFractionDigits:2 }).format(Number(amount || 0));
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
        if (state.mapsReady) return state.mapsReady;
        state.mapsReady = (async () => {
            const configResponse = await fetch('/api/places/config', {headers:{Accept:'application/json'}});
            const config = await configResponse.json();
            const key = config.api_key || config.data?.api_key || config.data?.maps_api_key;
            if (!key) throw new Error('Google Places is unavailable.');
            await new Promise((resolve, reject) => {
                const callback = 'hotelTransferMapsReady';
                window[callback] = resolve;
                const script = document.createElement('script');
                script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(key)}&loading=async&callback=${callback}`;
                script.async = true;
                script.onerror = reject;
                document.head.appendChild(script);
            });
            state.map = new google.maps.Map($('ht-map'), {center:{lat:7.8731,lng:80.7718},zoom:7,mapTypeControl:false,streetViewControl:false,fullscreenControl:false});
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
        leg.quote = null; leg.error = '';
        render(); quoteLeg(leg);
        const returnLeg = state.legs.find(item => item.isReturn);
        if (returnLeg && returnLeg !== leg && !returnLeg.quote) quoteLeg(returnLeg);
    }

    let placeSearchTimer;
    let placeSearchSequence = 0;
    async function searchTransferPlaces(input) {
        const query = input.value.trim(), sequence = ++placeSearchSequence;
        const menu = input.parentElement.querySelector('.ht-place-suggestions');
        clearTimeout(placeSearchTimer);
        menu.hidden = true; menu.innerHTML = '';
        if (query.length < 2) return;
        placeSearchTimer = setTimeout(async () => {
            try {
                const response = await fetch(`/api/places/search?query=${encodeURIComponent(query)}&limit=5`, {headers:{Accept:'application/json'}});
                const result = await response.json();
                if (sequence !== placeSearchSequence || !input.isConnected) return;
                const matches = result.status === 'success' && Array.isArray(result.data) ? result.data : [];
                menu.innerHTML = matches.length ? matches.map(item => `<button class="ht-place-option" type="button" role="option" data-place-result="${esc(item.place_id)}"><span>${esc(item.main_text || item.description)}</span><small>${esc(item.secondary_text || item.description || 'Google location')}</small></button>`).join('') : '<div class="ht-place-option" role="status">No locations found. Try another search.</div>';
                menu.hidden = false;
            } catch (_) {
                if (sequence === placeSearchSequence && input.isConnected) { menu.innerHTML = '<div class="ht-place-option" role="status">Location search is unavailable. Please try again.</div>'; menu.hidden = false; }
            }
        }, 250);
    }

    async function quoteLeg(leg) {
        if (!leg.pickup || !leg.dropoff || !leg.vehicle_group_id || !leg.date || !leg.time) { render(); return; }
        const requestId = ++state.request;
        leg.requestId = requestId;
        leg.quote = null; leg.error = '';
        render();
        try {
            const response = await fetch(apiBase + '/quote', {
                method:'POST', headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content || ''},
                body:JSON.stringify({vehicle_group_id:leg.vehicle_group_id,pickup:leg.pickup,dropoff:leg.dropoff,date:leg.date,time:leg.time,passengers:state.adults+state.children,luggage:state.luggage,currency:displayCurrency}),
            });
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.message || Object.values(payload.errors || {}).flat()[0] || 'Could not calculate this transfer.');
            if (leg.requestId === requestId) { leg.quote = payload.data; render(); }
        } catch (error) { if (leg.requestId === requestId) { leg.error = error.message; render(); } }
    }

    function getTotal() { return state.legs.reduce((sum, leg) => sum + (leg.quote?.status === 'priced' ? Number(leg.quote.total_amount || 0) : 0), 0); }
    function renderParty() {
        $('ht-party').innerHTML = [['adults','Adults',1],['children','Children',0],['luggage','Luggage',0]].map(([key,label,min]) => `
            <div class="ht-counter"><div><strong>${label}</strong><small>${state[key]} selected</small></div><div><button type="button" data-count="${key}" data-delta="-1" ${state[key] <= min ? 'disabled':''} aria-label="Remove ${label}">−</button> <button type="button" data-count="${key}" data-delta="1" aria-label="Add ${label}">+</button></div></div>`).join('');
        $('ht-summary-party').textContent = `${state.adults + state.children} travellers · ${state.luggage} bags`;
    }
    function renderLegs() {
        $('ht-legs').innerHTML = state.legs.map((leg,index) => {
            const vehicleCards = state.groups.map((group, groupIndex) => {
                const selected = String(group.id) === String(leg.vehicle_group_id);
                const thumbnail = group.thumbnail_url || (typeof group.thumbnail === 'string' ? group.thumbnail : group.thumbnail?.url || '');
                const routePrice = selected && leg.quote?.status === 'priced'
                    ? money(leg.quote.total_amount, leg.quote.currency || 'LKR')
                    : group.is_inquiry_only ? 'Price on request' : selected && leg.pickup && leg.dropoff && leg.date && !leg.quote ? 'Calculating route price…' : 'Select to calculate route price';
                const image = thumbnail
                    ? `<img class="ht-vehicle-image" src="${esc(thumbnail)}" alt="" loading="lazy" onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'ht-vehicle-image ht-vehicle-placeholder',textContent:'🚘'}))">`
                    : '<span class="ht-vehicle-image ht-vehicle-placeholder" aria-hidden="true">🚘</span>';
                return `<label class="ht-vehicle-card"><input type="radio" name="vehicle-${esc(leg.id)}" data-group="${esc(leg.id)}" value="${esc(group.id)}" ${selected ? 'checked' : ''} aria-label="${esc(group.name)}${group.is_inquiry_only ? ', inquiry required' : ''}">${image}<span class="ht-vehicle-copy"><span class="ht-vehicle-title">${esc(group.name)}</span><span class="ht-vehicle-meta"><span aria-label="Passengers">♙ ${esc(group.max_passengers ?? '—')} passengers</span><span aria-label="Luggage">▱ ${esc(group.max_luggage ?? '—')} bags</span></span><span class="ht-vehicle-price"><small>${selected && leg.quote?.status === 'priced' ? 'ROUTE PRICE' : 'ESTIMATE'}</small>${routePrice}</span>${group.is_inquiry_only ? '<span class="ht-vehicle-badge">Inquiry only</span>' : ''}</span></label>`;
            }).join('');
            const status = leg.error ? `<span class="ht-error">${esc(leg.error)}</span>`
                : !leg.pickup || !leg.dropoff || !leg.date || !leg.vehicle_group_id ? 'Complete locations and date to get a price.'
                : !leg.quote ? 'Calculating transfer…'
                : leg.quote.status === 'inquiry_only' ? '<span class="ht-inquiry">Inquiry required</span>'
                : money(leg.quote.total_amount, leg.quote.currency);
            return `<article class="ht-leg" data-leg="${leg.id}">
                <div class="ht-leg-head"><span class="ht-leg-title">${leg.isReturn ? 'Return transfer' : `Transfer ${index + 1}`}</span>${state.legs.length > 1 ? `<button class="ht-remove" type="button" data-remove="${leg.id}">Remove</button>`:''}</div>
                <div class="ht-fields">
                    <div class="ht-field"><label>Pickup ${hotelOnly(index,'pickup') ? '· Hotel' : ''}</label><div class="ht-place-field"><input data-place="${leg.id}:pickup" value="${esc(leg.pickup?.name || '')}" placeholder="Search an airport, hotel or place" autocomplete="off" aria-label="Pickup location" aria-autocomplete="list" aria-haspopup="listbox"><div class="ht-place-suggestions" role="listbox" hidden></div></div></div>
                    <div class="ht-field"><label>Drop-off ${hotelOnly(index,'dropoff') ? '· Hotel' : ''}</label><div class="ht-place-field"><input data-place="${leg.id}:dropoff" value="${esc(leg.dropoff?.name || '')}" placeholder="Search an airport, hotel or place" autocomplete="off" aria-label="Drop-off location" aria-autocomplete="list" aria-haspopup="listbox"><div class="ht-place-suggestions" role="listbox" hidden></div></div></div>
                    <div class="ht-field"><label>Date</label><input type="date" min="${today()}" data-date="${leg.id}" value="${esc(leg.date)}" aria-label="Transfer date"></div>
                    <div class="ht-field"><label>Pickup time</label><input type="time" data-time="${leg.id}" value="${esc(leg.time)}" aria-label="Pickup time"></div>
                    <div class="ht-vehicle-grid" role="radiogroup" aria-label="Choose a vehicle group for transfer ${index + 1}">${vehicleCards || '<div class="ht-empty">No vehicle groups are available.</div>'}</div>
                </div>
                <div class="ht-leg-price"><span class="ht-status">${status}</span><span>${leg.quote?.status === 'inquiry_only' ? 'Price confirmed by our team' : (leg.quote?.distance_km ? `${Number(leg.quote.distance_km).toFixed(1)} km` : '')}</span></div>
            </article>`;
        }).join('');
    }
    function renderSummary() {
        $('ht-summary-legs').innerHTML = state.legs.map((leg,index) => `<div class="ht-summary-row"><span>${leg.isReturn ? 'Return' : `Transfer ${index+1}`}<br><small>${esc(leg.pickup?.name || 'Choose pickup')} → ${esc(leg.dropoff?.name || 'Choose drop-off')}</small></span><strong>${leg.quote?.status === 'priced' ? money(leg.quote.total_amount,leg.quote.currency) : leg.quote?.status === 'inquiry_only' ? 'Inquiry' : '—'}</strong></div>`).join('');
        $('ht-summary-count').textContent = `${state.legs.length} transfer${state.legs.length === 1 ? '' : 's'}${state.legs.some(leg => leg.isReturn) ? ' · return included' : ''}`;
        const currency = state.legs.find(leg => leg.quote?.currency)?.quote.currency || 'LKR';
        $('ht-total').textContent = money(getTotal(), currency);
        const inquiries = state.legs.filter(leg => leg.quote?.status === 'inquiry_only').length;
        $('ht-inquiry-note').textContent = inquiries ? `${inquiries} transfer${inquiries === 1 ? '' : 's'} will be sent to our team for a quote.` : 'Inquiry-only vehicle groups are clearly marked.';
        $('ht-checkout').disabled = state.legs.some(leg => !leg.quote) || state.legs.length === 0;
        drawMap();
    }
    function drawMap() {
        if (!state.map || !window.google?.maps) return;
        state.markers.forEach(marker => marker.setMap(null)); state.markers = [];
        const places = [];
        state.legs.forEach(leg => [leg.pickup,leg.dropoff].forEach(place => {
            if (place?.latitude && place?.longitude && places.at(-1)?.place_id !== place.place_id) places.push(place);
        }));
        if (!places.length) { $('ht-map-help').textContent = 'Select locations to see them on the map.'; return; }
        const bounds = new google.maps.LatLngBounds();
        places.forEach((place,index) => {
            const position = {lat:Number(place.latitude),lng:Number(place.longitude)};
            bounds.extend(position);
            state.markers.push(new google.maps.Marker({map:state.map,position,label:String(index+1),title:place.name}));
        });
        if (places.length > 1) state.markers.push(new google.maps.Polyline({map:state.map,path:places.map(place => ({lat:Number(place.latitude),lng:Number(place.longitude)})),strokeColor:getComputedStyle(document.documentElement).getPropertyValue('--primary-color1').trim() || '#bf2629',strokeWeight:4}));
        state.map.fitBounds(bounds,32);
        $('ht-map-help').textContent = `${places.length} locations shown in transfer order.`;
    }
    function render() { renderParty(); renderLegs(); renderSummary(); }

    $('ht-summary-toggle').addEventListener('click', event => {
        const summary = event.currentTarget.closest('.ht-summary');
        const expanded = summary.classList.toggle('is-expanded');
        document.body.classList.toggle('hotel-transfer-summary-expanded', expanded);
        event.currentTarget.setAttribute('aria-expanded', String(expanded));
    });

    document.addEventListener('click', event => {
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
                    const selected = {place_id:place.place_id || placeId,name:place.name,address:place.formatted_address || place.name,latitude:Number(place.latitude),longitude:Number(place.longitude),type:(place.types || []).some(type=>['lodging','hotel'].includes(type))?'hotel':'place'};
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
        if (event.target.id === 'ht-add-return' && !state.legs.some(leg=>leg.isReturn)) { state.legs.push(newLeg(state.legs.at(-1),true)); render(); return; }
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
        if (event.target.matches('[data-place]')) {
            const [id,field]=event.target.dataset.place.split(':');
            const leg=state.legs.find(item=>item.id===id); if(leg) { leg[field]=null; leg.quote=null; leg.error=''; renderSummary(); searchTransferPlaces(event.target); }
        }
    });
    $('ht-checkout').addEventListener('click', async event => {
        const button=event.currentTarget;
        button.disabled=true;
        $('ht-page-error').textContent='Refreshing transfer prices…';
        try {
            const response=await fetch('/hotel-transfers/checkout/start', {
                method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content || ''},
                body:JSON.stringify({adults:state.adults,children:state.children,luggage:state.luggage,legs:state.legs.map(leg=>({is_return:leg.isReturn,vehicle_group_id:leg.vehicle_group_id,pickup:leg.pickup,dropoff:leg.dropoff,date:leg.date,time:leg.time}))}),
            });
            const payload=await response.json();
            if(!response.ok || !payload.success) throw new Error(payload.message || Object.values(payload.errors || {}).flat()[0] || 'Could not start checkout.');
            window.location.assign(payload.data.checkout_url);
        } catch(error) {
            $('ht-page-error').textContent=error.message;
            button.disabled=false;
        }
    });
    loadOptions().then(loadMaps).catch(error => { $('ht-page-error').textContent=error.message; $('ht-legs').innerHTML='<div class="ht-empty">Hotel Transfers are unavailable right now.</div>'; });
})();
</script>
@endpush
