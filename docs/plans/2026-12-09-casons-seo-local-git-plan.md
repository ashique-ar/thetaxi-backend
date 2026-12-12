# Casons SEO Fix Plan

**Updated:** 12 December 2026
**Rule:** Make and review all source changes in the local Git projects. Release manually: update the backend checkout with a fast-forward Git pull, and build the Angular portal locally before publishing its static files. Do not use Docker or CI jobs for this work. Never copy edits into live source files by hand.

## Why this plan exists

The SEO report is a snapshot from 8 December 2026. Some items have already changed. Check the live site again before making a change.

The product is used by Casons, TheTaxi, and customers in other countries. Shared code must work from each customer's settings. Do not put a Casons domain, tracking ID, page text, legal text, or business details into shared code.

## Full supplied report review (2026-12-12)

The complete folder `D:\Downloads\Casons_SEO_REport` was reviewed, including all PDFs, both Excel workbooks, the dashboard HTML, the 75 Screaming Frog CSV exports, and the merged 1,748-URL crawl inventory. The files include the full audit register of 24 issues and the 20-item 90-day work plan. The source crawl is dated 8 Dec and is a baseline, not a current crawl. It does not include `internal_all.csv`, so it cannot prove crawl depth or that every clean page/link was checked.

| Audit issue | Current plan status |
| --- | --- |
| ISS-001 host and HTTPS split | Done for the four main address versions; live one-hop redirects were checked. |
| ISS-002 staging links and exposure | Done for public production links and staging response; checked service pages no longer link to `dev`, and `dev` returns 410. |
| ISS-003 sitemap | Done for the current 69 sitemap URLs; all use the apex HTTPS address and returned 200. Search Console shows the sitemap succeeded. |
| ISS-004 missing legal, contact, self-drive and old links | Main links are fixed and tested. A 119-path check found no internal 404, but the full 38-URL report needs a fresh sitewide crawl before claiming zero broken links. Legacy media files remain to check. |
| ISS-005 Core Web Vitals and page speed | Open. Mobile field data still fails; anonymous HTML is still `no-cache, private`/dynamic. Image and CSS work and a fresh post-release PageSpeed run remain. |
| ISS-006 duplicate GA4 and conversion events | Partly done. One GTM page view and no direct GA4 loader were seen; booking event code and GTM tag are live. A real paid booking event is not yet confirmed in GA4. |
| ISS-007 static assets, images and render-blocking CSS | Partly done. Versioned CSS/JS use one-year cache headers, and image dimensions were confirmed on sitemap pages. Full image coverage, unversioned assets, CSS loading and the speed target still need a new crawl/run. |
| ISS-008 internal redirects | Partly checked. Priority old URLs work, but a full crawl is needed to prove internal links point directly to final URLs and have no redirect chains. |
| ISS-009 filter/sort crawl traps | Open. No current crawl proves the parameter URLs and noindex/canonical conflict were fixed. |
| ISS-010 thin or duplicate page content | Open. Contact, inquiry and main commercial page text still need a content review and approved edits. |
| ISS-011 overlapping search topics | Open. Needs query data and a page-by-page content decision; do not redirect pages on guesswork. |
| ISS-012 structured data | Open. Search Console screenshots show an invalid Review snippet item (“Either offers, review or aggregateRating should be specified”) and a separate Unparsable structured data report. Get the affected URLs and exact parser messages from each report, inspect the rendered JSON-LD on those URLs, then correct or remove only the invalid markup. |
| ISS-013 accessibility and agent browsing | Open/unverified. Run a fresh mobile accessibility check and correct any remaining keyboard, screen-reader or form-role problems. |
| ISS-014 titles, H1s and heading order | Open/unverified. Need a current full crawl to count duplicate titles, multiple H1s, encoding and heading-order issues. |
| ISS-015 security headers | Partly done. HTTPS, TLS 1.2 and HSTS were checked; confirm all requested headers on page and asset responses. Keep CSP report-only until booking, maps and payment paths are checked. |
| ISS-016 mixed content and old third-party images | Partly done. The public crawl found no old hosts in the checked pages; listed missing legacy media and external images still need path-by-path review. |
| ISS-017 mobile booking flow | Partly done. Maps loading and repeated cart summary calls have shared fixes. Mobile device booking flows, popup delay and conversion measures still need verification. |
| ISS-018 internal link labels | Open. No fresh crawl has measured the reported empty and generic link labels after the changes. |
| ISS-019 image alt text and formats | Partly done. Dimensions were checked on sitemap pages and some legacy image handling improved; missing alt text and sitewide modern image coverage remain to verify. |
| ISS-020 route pages, rates and fleet categories | Partly done. The old `/tours` path now goes to the approved Things to Do page. Airport route pages, clear rates and dedicated vehicle-category pages remain content work. |
| ISS-021 trust, reviews and rental terms | Open. Check approved business details, customer review proof, deposit/mileage/CDW explanations and where they appear in the booking journey. |
| ISS-022 URL format | Partly done. Redirects cover approved old paths; apply lowercase hyphenated names to new URLs and review legacy paths only when a safe redirect is available. |
| ISS-023 search and AI discovery | Open. Review which crawlers each customer wants to allow, check non-Google search/AI visibility where tools provide evidence, and keep optional `llms.txt` as a documented choice rather than a ranking requirement. |
| ISS-024 measurement and reporting | Partly done. Search Console and GA4 access were used. Bing, desktop PageSpeed, complete crawl-depth data and confirmed booking conversion reporting remain. |

This covers the audit and workbooks; it does not mean all 20 tasks are complete. Remaining work is listed by issue above and in Steps 2–4 below. Do not close the SEO project until a fresh full crawl, post-release mobile/desktop performance checks, and safe conversion-event verification are recorded.

## Recommended execution order (2026-12-12)

Use this order so each stage has evidence before the next one begins. Do not treat “implemented in shared code” as “fixed for Casons”: a fix is complete only after release and a live check. Keep production changes limited to approved Git releases and reviewed account settings.

1. **Get exact Search Console evidence.** Export the affected URLs and full messages from Review snippets and Unparsable structured data. Also save the current Page indexing, sitemap, and Core Web Vitals reports. The supplied screenshots do not identify URLs, so do not guess which page or markup block is responsible.
2. **Investigate the search decline first.** Compare matching date ranges in Search Console. Export daily clicks/impressions/CTR/position by page, query, country and device; separate branded from non-branded searches; compare landing-page changes and indexing/coverage dates. Check for manual actions or security issues. Do not attribute the decline to Core Web Vitals or a code release until the affected pages and dates line up.
3. **Recheck the production baseline.** Run a complete crawl including `internal_all.csv`; record canonical/redirect chains, sitemap URLs, broken internal links, booking targets, response headers, schema errors, mobile/desktop PageSpeed, and Search Console counts. Keep the 8 December crawl as the old baseline, not proof of today's state.
4. **Fix shared-source issues locally.** Review each open issue against the shared Laravel and Angular source. Use existing per-site settings for addresses, SEO text, redirects, tracking, countries, and business data. Add a setting or migration only when existing settings cannot safely represent the required behavior. Do not add Casons or TheTaxi names, URLs, IDs, legal text, prices, airports, ratings, or review totals as shared defaults.
5. **Resolve structured data from the affected pages.** Inspect rendered JSON-LD and correct syntax and fields. Use `Product`/`Offer` only when a real, current price is displayed and the page meets Google's product requirements. Use review markup only for real, visible, page-specific reviews with a valid source. No fake reviews, copied third-party ratings, or invented price/rating values. Where eligibility is not real, remove the invalid `Product`/review markup or use an accurate non-review service description. Vehicle comparison details (seats, luggage, transmission, mileage and terms) may be shown as factual page content; a customer review system is optional and is not required to clear this error.
6. **Check data and settings before release.** Use read-only database checks first. Compare each required setting with its admin form, validation, API response, and Angular form. Prepare reversible migrations only if needed; do not edit production data or run migrations until the reviewed release and backup are ready. Do not remove legacy `.env` fallbacks until every client installation has confirmed database values and the transition is safe.
7. **Release in small manual steps.** Review and commit only scoped changes in the local Git projects. Build the Angular portal locally when portal files change. On the server, preserve existing local changes, confirm branch/commit/status and backups, then use the agreed fast-forward Git pull and documented manual portal publish. No Docker or CI jobs; never edit production source by hand.
8. **Verify each live release.** Check critical pages, legal pages, redirects, sitemap, JSON-LD with Rich Results Test, Search Console URL Inspection, guest booking flow, analytics events, mobile layout, cache/security headers, and logs. Do not submit a real payment just to test tracking. Request Search Console validation only after the affected live pages pass checks.
9. **Measure and close with evidence.** Save before/after crawl exports, Search Console and GA4 dates/counts, PageSpeed reports, live commit IDs, settings checked, and unresolved issues. Recheck after Google recrawls; clicks and rankings will not recover immediately. Close only issues whose acceptance checks pass; list any blocked account or client-content work plainly.

### Review snippets and vehicle content decision

The business does not expect visitors to use Casons as a general review site. Do not build fake ratings or make a customer-review feature a dependency of SEO work. First fix the invalid markup shown in Search Console. Add an on-site review feature only if Casons later agrees how to invite real renters, obtain permission, moderate abuse, show dates and vehicle group, and handle removal requests. Until then, use factual vehicle specifications and rental terms to help shoppers compare vehicles; these facts do not replace Google review markup and should not be marked up as reviews.

## Search and discovery coverage (2026-12-12)

The plan already covers technical SEO, crawling/indexing, local business details, content, structured data, mobile experience, booking conversion, analytics, and search reporting. To make the scope clear, use these labels as connected parts of the same work rather than separate “optimization hacks”:

| Area | What we will cover for this product | Evidence / limits |
| --- | --- | --- |
| SEO — normal search | Crawl/index health, correct URLs/canonicals/sitemap, helpful page content, titles, internal links, images, speed, and search performance. | Search Console, complete crawl, analytics and page checks. |
| Search providers | Check Google Search and Bing separately; include other providers only when a client's target countries, traffic, or customer research make them relevant. Verify indexing, sitemaps, crawl access, brand queries, and landing-page traffic in each available webmaster account. | Google Search Console and Bing Webmaster Tools are named checks; do not assume one engine's report represents all engines. |
| Local SEO | Correct business name, service area, contact details, opening hours and location data per client; keep profiles and site details consistent. | Each client supplies/approves its own facts. Never claim a location where it does not operate. |
| AEO — answer-style searches | Write clear pages that directly answer real customer questions about vehicle types, airport transfers, rental terms, routes, and booking. Keep answers useful and sourced to each client's approved facts. | Measure query/page visibility and qualified enquiries; no promise of featured answers. |
| GEO — generative search | Apply the same technical SEO and trust basics; publish useful, original, first-hand service information and keep it current. Track AI-driven referrals/citations where the platform reports them. | Google's current guidance says core SEO still applies and warns against “AEO/GEO hacks”, unnecessary AI text files, and inauthentic mentions. No special AI schema or ranking promise. |
| AI answer platforms | Check Google AI search reporting and Bing Webmaster Tools AI Performance when enabled. Sample important customer questions in other answer tools only as a dated manual snapshot; record cited URLs and whether facts are accurate. | These tools may change answers, provide incomplete reporting, or not show why a source was selected. Samples are not ranking proof. |
| AXO — AI/agent readiness | Treat this as a practical, evolving label rather than a standard Google ranking system: make prices/terms, vehicle facts, availability limits, contact methods, and booking steps readable and consistent for people and automated tools. Keep booking actions safe and require normal confirmation before reservations/payments. | Validate accessibility and structured data where supported; do not expose private data or add an unapproved public booking API. Revisit as standards and client needs become clearer. |
| SXO — search-to-book experience | Make search landing pages fast, readable on phones, accessible, trustworthy, and easy to book or enquire from. Fix dead ends, confusing redirects, form errors and unexpected fees. | Check the full guest journey and compare organic visits to enquiries/bookings, not rankings alone. |
| Image/video discovery | Use approved, useful images/video with descriptive names/text, valid dimensions, crawlable URLs and correct page context. Add video markup only for real on-page videos that meet the search feature rules. | Verify actual assets and pages; do not create thin pages just to target image/video search. |
| Measurement | Compare Search Console and analytics by page, query, country, device and date; separate brand/non-brand and AI referrals where data exists. | Some AI experiences may not have a separate, reliable report. Record gaps rather than inventing attribution. |

“AEO”, “GEO”, “AXO” and “SXO” are not one official checklist shared by all search engines, and definitions vary. This plan covers the useful work behind them without duplicating tasks or promising rankings. Google says useful, unique content and foundational SEO remain central for its AI search features; structured data helps with supported rich results but is not a special requirement for generative AI visibility. See [Google's AI search guidance](https://developers.google.com/search/docs/fundamentals/ai-optimization-guide) and [structured data policies](https://developers.google.com/search/docs/appearance/structured-data/sd-policies). Bing Webmaster Tools' AI Performance report can be included in the measurement pass when the client account exposes it; see [Bing's AI Performance announcement](https://blogs.bing.com/webmaster/2026/2/Introducing-AI-Performance-in-Bing-Webmaster-Tools-Public-Preview/).

### Search and Core Web Vitals decline shown in new screenshots (2026-12-12)

- The Search Console Performance card covers about 11 Sep–10 Dec 2026 and shows 8,395 clicks in total. Its daily line falls from roughly 100–170 clicks earlier in the period to roughly 40–60 near the end. This is a clear warning signal, but the screenshot alone does not show which queries, pages, countries, or devices lost clicks, nor the exact percentage change.
- The Core Web Vitals cards show mobile at 2 poor, 11 needing improvement, and 0 good URLs; desktop shows 0 poor, 13 needing improvement, and 0 good. These are page-status counts, not visitor counts or search clicks. The chart changes sharply around late November; open the full reports and affected URL examples to confirm report dates, groups, and page changes before interpreting that movement.
- Priority follow-up: export daily Search Console data for matching 28-day and 90-day periods; compare page/query/country/device, branded versus non-branded searches, indexing and sitemap changes, and the timing of releases/redirects. Save the top losing pages and queries, then check those exact pages for 404/redirect/canonical changes, title/content changes, booking errors, and mobile performance. Compare with analytics bookings and enquiries to see whether fewer visits or a lower booking rate is the bigger problem.
- Do not claim that the speed report caused the click decline. Treat traffic, indexing, structured data, and Core Web Vitals as separate checks until the page-level and date evidence connects them. Record the findings and next action in this plan before implementing any ranking-related change.

### Completion checkpoints

- **Checkpoint A — Baseline confirmed:** exact Search Console affected URLs/messages, search-loss breakdown, and a fresh complete crawl are saved.
- **Checkpoint B — Source ready:** each code change is client-neutral, settings are represented safely, focused verification passes, and changes are reviewed in Git.
- **Checkpoint C — Release verified:** manual backend/Angular release is recorded; live pages, redirects, booking, tracking, and schema pass their checks.
- **Checkpoint D — Outcome measured:** post-release crawl, PageSpeed, Search Console and conversion measures are compared against the saved baseline; unresolved items remain open rather than being called fixed.

## Current check

| Item | Current result |
| --- | --- |
| Main website address | Fresh redirect-chain check after the Cloudflare rule: apex HTTP and both www versions reach `https://casons.lk` in one redirect; apex HTTPS is direct. |
| Staging site | `dev.casons.lk` returns 410. Three key service pages checked no longer link to it. |
| Old legal/contact/self-drive links | Privacy, terms, contact, and self-drive links reach working pages. |
| Sitemap | Fresh check: all 69 sitemap links use the main HTTPS address and all 69 returned 200 without redirects. The broken `/tours` page is not listed. This checks sitemap URLs only, not every page link on the site. |
| Shared SEO and tracking changes | The shared SEO template uses each site's configured address. Optional GA4-through-Tag-Manager support defaults off. These changes are in the server checkout at the reported commit; verify the live page and each customer's settings. |
| Shared security and speed changes | Per-site CSP report-only support, a smaller default Theme 04 footer image, delayed Maps loading on location-field focus, and one-year caching for versioned CSS/JavaScript are in the server checkout at the reported commit. Browser and booking checks are still needed. |
| Shared customer-isolation changes | CORS and Sanctum use each installation's `APP_URL` and `PORTAL_URL`, with optional per-site extra hosts. Shared source no longer lists TheTaxi, Casons, or Casons staging domains. New corporate accounts no longer inherit a TheTaxi notification address. |
| Shared admin-seeder safety | The optional admin seeder has no Casons email or fixed password. It only creates an account when that installation supplies a valid email and a password of at least 16 characters. Existing admin accounts are not changed. |
| Shared code release | Read-only SSH recheck on 11 Dec: production `/home/bitnami/htdocs/casons-public` is on `c142c7c3` (`main`), matching GitHub `origin/main`. Five known untracked backup files remain; production source changes are committed, and no source file was edited directly. |
| Current local source status | Local `main`, `origin/main`, and production are at `c142c7c3`. Production has no pending source changes. The local working tree currently has this plan plus edits in Theme 04 homepage CSS, the homepage vehicle section Blade partial, and its coverage test; I did not alter those edits. |
| Casons portal setting | `PORTAL_URL=https://dash.casons.lk` is set on the server, and Laravel reports that effective value. A dated `.env` backup was made before the change. No application source was edited directly on the server. |
| Live CORS check | The API preflight allows `https://dash.casons.lk`; it does not return an allow-origin header for `https://dev.casons.lk` or `https://thetaxi.lk`. Laravel's live CORS and Sanctum settings contain Casons hosts and localhost only. |
| Server PHP | Casons runs PHP 8.5 through its web service. The default command-line `php` is PHP 8.3 and fails the app's PHP requirement; use `php8.5 artisan` for server checks. |
| Live page error | On 9 December, the home and key pages briefly returned 500 and showed part of a Blade template. The cause was an inline PHP assignment in the shared page layout. Commit `41f157c3` changed it to a normal PHP block; the live homepage returns 200 and the template text is no longer visible. |
| Key-page recheck | Privacy, terms, contact, and self-drive return 200. `/ride_now` now redirects to the approved booking form, `/tours` redirects to `/things-to-do`, and `dev.casons.lk` returns 410. |
| Casons airport master data | `default_country_code` is `LK`. The country-guarded seeder now provides five active Sri Lanka airport records. The live booking page contains all five airport names/codes. |
| Live analytics check | A current read-only production database check confirms `google_analytics_via_tag_manager=true`. The public site previously verified one `page_view` through the GTM Google tag and no direct GA4 loader. The booking/enquiry event still needs Tag Manager Preview or GA4 DebugView and a safe test flow. Do not connect an extra destination just to get page views working. |
| Angular analytics settings | The shared portal includes the Google Analytics mode switch, per-site Clarity field, search-indexing toggle, legacy redirect editor, and booking-search settings. Portal commit `5a944c49` is live, and the served settings bundle contains the redirect query/anchor help. Saving each setting still needs an authenticated admin check. |
| Versioned asset cache | Apache `headers_module` and `rewrite_module` are enabled, and the deployed `.htaccess` contains the one-year cache rule for versioned CSS/JS. A fresh versioned CSS request returned `Cache-Control: public, max-age=31536000, immutable`; Cloudflare reported `EXPIRED` on that request. The PageSpeed report found several unversioned assets with four-hour browser caching. |
| Shared speed code | Shared layout assets use the existing `assetVersion()` helper. Backend commit `d556d994` is live; the homepage serves versioned CSS and the Bootstrap CSS response returns `Cache-Control: public, max-age=31536000, immutable`. Cloudflare reports `MISS`, so edge caching is not proven. No client-specific value was added. |
| Cloudflare TLS and certificate | `Always Use HTTPS` is on. Cloudflare has an active managed edge certificate through 16 January 2027 and a backup through 16 February 2027. The origin has a valid Let's Encrypt certificate through 9 March 2027. Its daily Certbot timer is active, and a `certbot renew --dry-run` check passed on 9 December. The zone default is `Full`; an active Configuration Rule applies `Full (strict)` to `casons.lk`, `www`, `dev`, `dash`, and `fleet`. The origin certificate covers those hosts, but not the old `cdnv3` and `cndv2` media hosts. |
| Cloudflare rules | One active Single Redirect now matches the exact `www.casons.lk` host and sends HTTP and HTTPS requests to HTTPS apex with a 301, keeping the path and query string. The active Page Rule sends `cdnv3.casons.lk` to SSL Flexible for its S3 website origin. The active Full (strict) Configuration Rule was reviewed and covers the main website and its portal/fleet hosts. Four Cache Rules only bypass cache for Reverb WebSocket paths on `dev` and the main site. |
| Cloudflare security options | A read-only dashboard check confirmed Always Use HTTPS is on, the HSTS control says Enable HSTS (off), minimum TLS is TLS 1.0 (default), and TLS 1.3 is on. The public apex and sitemap send `Strict-Transport-Security: max-age=31536000`; shared Laravel `WebsiteSettingsSecurity` sets that exact header for HTTPS when security headers are enabled, which matches the observed origin response. No Cloudflare settings were changed. Review client compatibility before raising minimum TLS; do not add `includeSubDomains` or preload before checking every subdomain. |
| Old media hosts | `https://cdnv3.casons.lk/` returns 200, but this does not prove all old image files work. `https://cndv2.casons.lk/` timed out during the check. Keep the S3 links and Cloudflare Page Rule until the listed image paths are checked and replaced. |
| Server log secret issue | The same server's Apache log showed a neighboring Casons fleet app printing its database connection details. Local commits `1d1742b` (fleet app, based on `main`), `31f6356` (travels app, based on live `new-fixes`), and `65750a31` (taxi app, based on `main`) each remove the three sensitive `error_log` calls; each branch is one commit ahead of its base. Reviewed diffs and source searches confirm those calls are gone locally. The server checkouts had 348, 2, and 30 changed/untracked paths when checked; do not pull into them or clean them. First preserve/reconcile their files and review each branch, then release by manual pull. Identify every database consumer before rotating the exposed credential, update each app, and confirm new logs stay clean. Do not copy the secret into this plan or a ticket. |
| Internal link crawl | Latest read-only crawl: all 69 sitemap pages returned 200. A first-party host scan found no `www`, `dev`, `cdnv3`, or `cndv2` references. Of 119 unique internal anchor paths, none returned 404; the Privacy, Terms, and About links that previously redirected were changed to their current pages and confirmed 200. An empty `/checkout` still redirects home. This is not a full asset or search-index crawl. |
| Old pages | `/ride_now` and `/tours` do not appear in the sitemap or the links found in the crawl. Their approved 301 destinations are now saved and publicly verified, as recorded below. |
| Mobile speed | Latest [PageSpeed mobile run](https://pagespeed.web.dev/analysis/https-casons-lk/62tnegoi95onbv781xbgtg?form_factor=mobile), 11 Dec 2026, Lighthouse 70. Field Core Web Vitals still fail: LCP 3.9 s, INP 269 ms, CLS 0, TTFB 2.4 s. Lab LCP 6.4 s, TBT 150 ms, CLS 0.001. Findings include 1,060 ms render-blocking savings and 397 KiB image savings. This report predates local commits `6acceaf2` and `5dad10d5`; measure after release. Do not cache booking sessions or private pages. |
| Server load and response | The previous read-only check found low host load and available memory. Fresh Cloudflare homepage requests returned 200 with 2.95/1.81/1.95 s TTFB; direct origin returned 200 with 1.67 s. Cloudflare reports `DYNAMIC`, and the page is `no-cache, private`. The response remains slow; inspect PHP/database timings before changing shared limits or adding page cache. |
| Homepage query cache change | Backend commit `c1cf356e` caches the homepage's public CMS/FAQ data for five minutes per configured site address, while copying the search object before attaching this request's booking inputs. It is in the live backend release. The latest homepage response is `200`, says `no-cache, private`, and includes one hero-image preload. PageSpeed has not been rerun successfully after release; verify TTFB, edited homepage freshness, and booking values over time. |
| Booking flow check | The live homepage has six booking forms; each uses its configured service type. The airport-transfer, chauffeur, and 4x4/SUV article CTAs now point to the matching form tabs using Casons' configured codes. All three pages return 200, each CTA URL was checked, and each target tab showed active in the live homepage response. No staging URL appeared in the 69-page link crawl. A real booking or payment was not submitted. |
| Tracking | A clean isolated browser load sent exactly one `page_view` to GA4 through one GTM container and one Google tag; no direct GA4 loader or duplicate page view was found. Booking/enquiry events still need Tag Manager Preview or GA4 DebugView and an approved test flow. A reload in the already-used browser showed form-start events across hidden forms; a fresh isolated page showed none, consistent with browser-restored form state rather than a clean visit. |
| Microsoft Clarity | Shared code no longer contains one fixed Clarity project ID for every client. Backend commit `3b2dbda8` and portal commit `ff4e7963` add an optional per-site `microsoft_clarity_id` in SEO settings with input validation; blank disables Clarity. They are in GitHub `main`, but not confirmed on the live server. Each client must confirm and save its own project ID before release if it wants Clarity. |
| Legacy URL settings | Shared source supports up to 500 approved same-site redirects (100,000 JSON characters). Casons has nine database rules; the `WEBSITE_LEGACY_REDIRECTS` entry was removed from `.env` after a dated backup. All nine tested routes return one 301 to working pages. |
| Security headers | The live homepage now sends `Strict-Transport-Security: max-age=31536000`. Backend commit `c1cf356e` enables headers when the setting is absent and limits HSTS to the current host instead of all subdomains. CSP remains report-only until scripts, maps, payments, and booking are checked. |
| Old images | The report found 5 missing files and incorrect file types for many files on `cdnv3`. Check them before changing or closing that media host. |
| Image size metadata follow-up | Shared CMS rendering now reads image sizes from bounded inline PNG, JPEG, GIF, WebP, and SVG data when available. The change is live in `ce0a1e45`; PHP syntax passed, Laravel caches rebuilt, and a fresh crawl confirmed 69/69 sitemap pages return `200` with zero image tags missing dimensions. |

These are spot checks, not a new full-site crawl. The report counted 38 broken URLs before the recent fixes. Re-crawl before treating that old number as current.

## Work plan

### Step 0 — Release through manual Git pulls

- Keep source edits and commits in the local repositories. Backend commit `e4f5e992` and portal commit `5a944c49` are on their respective `main` branches and remotes. The backend was pulled with `--ff-only`; the portal was built locally, backed up, and manually extracted. The current uncommitted backend change is only this plan.
- Before any production pull, check the server checkout's branch, commit, and `git status`. Stop if it has local changes; do not reset, clean, or overwrite them. Back up the server environment file and database using the existing operations process.
- After the reviewed changes are integrated into the approved release branch, run `git pull --ff-only origin main` in the backend checkout, then install the locked PHP dependencies and rebuild Laravel's caches with the server's PHP 8.5. Do not pull a feature branch directly into production.
- Build the Casons Angular portal on the local release machine with `production-casons`, then publish/extract its static output using the existing portal deployment instructions. Keep the backend `.env` on the server; never pull secrets from Git. For the latest build, font inlining was disabled temporarily in the local workspace because Google Fonts requests failed; committed `angular.json` remains unchanged.
- Record before/after commit IDs and run the page, redirect, sitemap, booking, analytics, cache, and security checks below. Keep a rollback point for both applications.

**Done for this redirect release:** both release commits are recorded, backend and portal were updated through their manual paths, and the redirect, page and portal-asset checks pass. Other SEO, analytics and performance work remains listed below.

### Step 1 — Finish urgent website fixes

**Shared code, changed locally:**

- Keep page links, canonical tags, and sitemap addresses based on each site’s configured address. The shared change is in the server checkout; check it against Casons, TheTaxi, and a test customer.
- Make the sitemap list only published pages that should appear in search.
- Make shared templates avoid broken links and repeated page headings where possible.
- Keep client-specific redirects out of shared code. The redirect editor saves approved same-site targets in each client's `website_legacy_redirects` database setting. Casons' nine approved rules are saved there; the old `.env` fallback was removed after a backup. `/ride_now` goes to the booking form, and `/tours` goes to Things to Do.
- Before release, check Casons' `APP_URL` and `PORTAL_URL` match its real website and portal hosts. The app adds both to its CORS and Sanctum lists. Put any extra front-end hosts in `CORS_ALLOWED_ORIGINS` and `SANCTUM_STATEFUL_DOMAINS`, and remove old staging hosts from the live environment.

**Casons settings and content:**

- Confirm the nine saved Casons redirects after any settings save; do not add Casons paths or targets to shared source code.
- Check the missing social images and the 5 missing `cdnv3` files. Replace only with approved files.
- Check the old outside images and replace the 8 failed links with Casons-approved images.
- Keep `/cdn-cgi/l/email-protection` separate from normal broken pages; it is a Cloudflare-generated email link and needs a specific check.

**Casons Cloudflare/server settings, after review:**

- Make every address version reach the main HTTPS address in one step.
- Keep `dev.casons.lk` closed to public visitors and search engines.
- Keep existing valid certificates and renewal settings in place.

**Done when:** one redirect at most; no production links to `dev`; old links reach the agreed pages; sitemap URLs are all the main HTTPS address and return 200.

### Step 2 — Fix tracking and measure results

**Shared code, changed locally:**

- Let each site choose direct GA4 or GA4 through Tag Manager. The setting defaults off to keep current customer behavior. Turn it on only after that site's GA4 ID is configured in its Tag Manager account.
- Keep booking, phone, WhatsApp, and enquiry events using a shared event format. Do not put a client’s tracking ID in code.

**Casons account settings:**

- Choose whether Google Analytics runs directly or through Tag Manager. Set up the same ID only once.
- Use Tag Manager Preview and the browser network list to check for one page view and one booking event.
- Give the SEO team read access to Google Search Console and Bing Webmaster Tools.

**Done when:** the code is released through Git, each customer's tracking choice is checked in its own account, reports show one page view per page load, and booking/enquiry events work. Save the starting search and booking numbers before judging improvement.

### Step 3 — Improve speed and safety

**Shared code, changed locally:**

- Reduce large images, request the Maps script only after a customer focuses a location field, remove repeated page requests, and set image sizes in page templates.
- Use the existing security header setting on each site. Start its Content Security Policy in warning-only mode and check maps, payments, and booking tools before enforcing it. The browser warns without blocking the page; this option does not send reports to our server by itself.
- Make page caching opt-in for public pages only. Never cache signed-in pages, booking sessions, private forms, or payment pages.

**Casons Cloudflare/server settings, after review:**

- The Apache rules in the server checkout cache versioned CSS and JavaScript files for one year. Confirm Apache `mod_rewrite` and `mod_headers` are enabled; this cache rule is skipped if `mod_headers` is missing.
- Enable security headers per Casons website after review. Content Security Policy report-only mode warns in the browser without blocking the page; it does not send reports to our server by itself.
- The latest mobile report shows high server response time, render-blocking CSS/JavaScript, oversized images, and short caching on unversioned static files. Check server response time, PHP worker health, database load, backups, and logs before changing shared server limits or adding page caching.
- Use shared code and existing per-site media settings to serve correctly sized mobile and desktop images. Do not replace a client's banner with new content without an approved image.
- Version static assets consistently so the existing one-year cache rule applies; verify the live response headers after release.
- The shared base layout now versions its first-party CSS/JavaScript references with the existing helper. This local change still needs normal review, release, and live response-header verification.

**Done when:** booking still works for guests and signed-in users; page speed improves in a new mobile check; no private page is served from a public cache.

### Step 4 — Improve page content

**Casons database/site content, not shared code:**

- Write clear titles and descriptions for Casons pages.
- Make `/self-drive`, `/with-driver`, `/transfers`, and `/fleet` useful pages with correct prices, vehicle details, booking links, and approved facts.
- Use approved privacy, terms, deposit, insurance, and mileage text.
- Add tourist guides and airport route pages only when Casons can keep the details and prices current.
- Use the correct business type and real locations in search information. Casons is a Sri Lankan rental service; do not claim service locations in countries where it does not operate.

**Done when:** each important page has one clear purpose, correct details, and a working booking or enquiry path.

## Rules for changes that affect every customer

- Make code changes in the local Git project only.
- Use settings for each customer’s domain, business type, currency, language, tracking IDs, and content.
- Before a shared release, check Casons, TheTaxi, and a test customer. Test normal pages, booking, checkout, and payment links.
- Keep customer data in that customer’s own database. Back up before any content change. Do not run broad search-and-replace updates on production data.
- Do not change database structure for SEO unless a real product need is found. If new fields are needed, add a reviewed, reversible migration in Git.
- Keep Cloudflare, Apache, PHP, and S3 changes separate from app code. Record the setting, owner, backup, check, and rollback step before applying it.

## Angular settings and fewer environment values

The shared Angular admin portal already has Website Settings and Business Settings screens, and the Casons production portal is served from `casons-portal/browser`. The Website Settings screen has GA4 and GTM ID fields and now includes the backend's `google_analytics_via_tag_manager` choice (portal commit `4fda619e`). Continue using these shared screens and existing settings APIs and permissions. Do not build Casons-only switches into shared Angular code.

The separate `casons-new/dashboard-casons` project has a System Settings page whose load and save methods are still placeholders and whose production API address is different from the current Casons site. Do not rely on that page to save anything. First confirm whether it is still used; if it is, point it to the supported Casons API and connect it to the same backend settings APIs, or retire it in favor of the shared portal. Avoid maintaining two settings systems.

The first environment-file review found booking, fee, tax/VAT, advance-payment, quotation, and base-currency values in `config/booking.php`. Several have matching website/business settings already. Before moving them, trace which checkout and payment code reads the environment value first; a wrong fee, tax, or payment option can change real customer charges. Keep WebXPay passwords, merchant secrets, callback secrets, and API credentials in server configuration.

The shared Angular portal now keeps only the client API address, app version, and build mode in each client environment file. Shared Laravel API/media paths and the public route-service URL are in one common defaults file. The admin portal always sends `noindex`; it is not a per-client choice. The Maps browser key is read from that installation's saved Website Settings, with the existing server config value as a temporary fallback. Reverb browser details are read from the shared Laravel runtime-config endpoint; Reverb values were removed from Angular environment files. The Reverb key and Maps key are public browser values, so restrict them at the provider. Never expose private credentials in the runtime response.

Release order for the new runtime configuration: update the shared Laravel source first, fast-forward pull it on each installation, clear Laravel's config/route cache using that installation's supported release steps, and confirm the runtime-config endpoint returns only the expected public Reverb fields. Then build and publish the Angular portal for that installation. Realtime remains unavailable if the endpoint does not return a valid enabled host, key, and port; the portal continues to work without realtime. The Angular source change and Casons production build are local only so far. They have not been pushed or published. Check Casons, TheTaxi, and a non-production customer before broad rollout.

**Angular work to manage settings for every client:**

1. Keep the existing shared Website Settings and Business Settings pages as the control panel. Add controls only where the backend already supports saving and using that setting; where no backend setting exists, implement and review the backend validation and migration before showing a control. Google Analytics, Tag Manager, and Microsoft Clarity IDs are per-site SEO settings; the Clarity ID no longer has a shared-code value.
2. Group controls by task so staff can find them: Website and brand, SEO and legal pages, Analytics, Booking and payments, and Business rules. Show save errors and permission limits using the existing portal patterns.
3. The Analytics group includes direct GA4 versus GTM mode, GA4 ID, GTM ID, and verification codes. Explain that the selected ID must be configured in the customer's Google account. The portal cannot prove what tags that account fires; confirm using Tag Manager Preview or DebugView.
4. Before rollout, verify each control against its backend setting key, input validation, permission, audit history, cache refresh, and the code path that reads it. Check that changing one client setting cannot change another client's database or site.
5. Release the Angular and backend changes through the normal shared Git release. Check Casons, TheTaxi, and a non-production customer installation before broad rollout. Do not switch on newly moved booking charges for a client without confirming its current prices and checkout totals.

**Put in the Angular settings screens and customer database:**

- Brand name, logos, colors, contact details, language, currency, and time zone.
- Search titles, descriptions, canonical/indexing choices, social images, and legal page text.
- Analytics mode, GA4 ID, Tag Manager ID, ad IDs, and verification codes. Show a warning when direct GA4 and GTM may both send page views; the screen cannot inspect a customer's GTM account.
- Booking choices, service visibility, booking notices, and approved legacy redirects.
- Other changeable business choices that already have a website/business setting definition in the backend.

Use the existing per-setting permissions, input checks, and audit history. Group settings by task, show which save failed, and avoid exposing settings to users who can only view the page. Check the Angular form and the backend setting definitions together so every displayed setting actually saves and takes effect.

**Reduce `.env` values in safe groups, not in one bulk move:**

| Keep in `.env` or server/deploy config | Candidate for Angular-managed client settings (after checking current readers) |
| --- | --- |
| Database, mail, storage, payment-provider, callback, encryption, signing, and API secrets; `APP_KEY`; private credentials | Brand and contact details, language, time zone, default currency, SEO text, analytics IDs/mode, social images, legal content, approved redirects, and business rules already supported by settings |
| Server ports, queue/cache/session drivers, worker limits, Redis/Reverb server credentials, environment name, debug mode, deployment paths, and values needed to boot before the database is available | Booking/payment choices, fee/tax/VAT labels and rates, deposit/advance rules, quotation rules, minimum-distance defaults, and similar customer choices only after tracing checkout, receipts, reports, and old records; several may already have matching settings |
| Provider endpoints and public keys where an environment-specific endpoint is required; keep private keys and credentials secret | Notification titles and customer-facing wording only when the client should control them and the backend already reads a tenant-scoped setting |

Public Angular deployment addresses (API/media/WebSocket hosts), route service URLs, Maps browser key, and indexing flag are build-time environment values today. They are not secrets just because they are in environment files. Consider a small per-installation runtime config to reduce separate Angular builds only after checking hosting paths, allowed-host/CORS rules, fallback behavior, and the release process. Restrict browser API keys at the provider; never expose private credentials in this config or Angular bundle.

Never move secrets into Angular settings or a browser-downloadable config file. Keep `.env` for secrets, server operation, and boot-time configuration. The goal is fewer client business choices in `.env`, not an empty `.env`.

**Move values in small steps:**

1. Make a value-by-value inventory: setting name, files/services that read it, secret or not, client-specific or server-wide, current value source, and safe fallback. Do not put actual secrets in the inventory. SEO settings now support optional Clarity IDs and approved legacy URL maps; legacy maps use the old environment value until a customer saves its own map.
2. First move only client choices with an existing validated database setting and a working Angular control. For values with no matching setting, agree on the behavior and add a shared backend setting, validation, migration, and Angular control in Git.
3. Keep the old environment/config value as a fallback while installations move. Read database settings at runtime through the existing settings service; do not call `env()` directly from request-time application code.
4. Try one non-production installation, then compare its public pages, booking quote, tax/fee breakdown, payment path, admin control, and rollback behavior with the old configuration.
5. Roll out client by client through Git. Copy the current value into each client's own database before enabling database-first behavior. Keep a backup and record the old value without exposing secrets.
6. Remove an environment variable only after all supported installations use the database setting, deployment files no longer need it, logs show no fallback reads, and rollback is still possible. Refresh Laravel's cached config only when an environment value actually changes.

**Done when:** the same shared Angular release lets each customer manage the agreed business settings; changes save to that customer's database and affect only that customer's site; secrets remain outside the UI; booking prices stay correct; and old customer installs keep working during upgrade. Track how many client/business values remain in `.env` after each safe migration.

## What is still unknown

- A crawl of all sitemap pages and their same-site anchor links was run: 69 pages and 163 unique same-site links were checked; no staging links were found. It does not inspect every image, script, CSS file, or external link, so media assets still need a separate crawl.
- Search Console, Bing, and analytics account results were not in the report pack.
- Tag Manager Preview and GA4 DebugView have not been run; confirm one page view and the expected booking/enquiry events there.
- A Cloudflare Single Redirect was added and verified in the dashboard. A fresh live test confirmed `www` redirects to apex in one host redirect and preserves a query string. The Page Rule for `cdnv3` is known and may be needed until those old S3 image links are replaced.
- Cloudflare's active Configuration Rule was opened: it applies `Full (strict)` for the main site, `www`, `dev`, `dash`, and `fleet` hosts. The zone default remains `Full` because the old media hosts need separate handling.
- Certbot's renewal dry run passed, but an actual scheduled certificate renewal has not yet been observed.
- It has not yet been confirmed whether the separate Casons dashboard project is still used; its System Settings page currently contains placeholder load/save code.
- No environment values have been removed from deployment config. The booking base-currency control is already saved per customer and `CurrencyService::getBookingBaseCurrency()` reads it first. This branch now uses that shared resolver for cart pricing inputs, extra-distance rates, and the pricing-calculation response. Keep the environment value as fallback. Historic booking-history and maintenance-report fallbacks still use it so old rows without a saved currency are not relabelled without checking their data meaning.
- PHP syntax checks passed for the four local Casons credential-log fixes. They are local Git changes only and have not been deployed; old server logs still require credential rotation and review.
- Every `cdnv3` image and every outside link has not been checked live.
- A real booking or payment has not been completed as part of these checks.
- A previous database migration may have filled corporate booking notification lists with `info@thetaxi.lk`. Review those existing rows separately for each customer before changing them; no database rows were changed here.
- Check whether an old bootstrap admin account exists on each live database and reset or remove it through the approved admin process. The seeder is now safe for new setup, but it does not change existing accounts. An attempted read-only check of the Casons admin account did not complete; its status is still unknown.
- Older seed migrations also contain TheTaxi message text and a Casons admin email. Do not edit those past migrations or rewrite live data blindly. Check each installation's migration history and saved settings first; if values are wrong, use a reviewed forward-only fix for the affected customer data.

Run a new full crawl and mobile speed check after each release. Compare search clicks, enquiries, calls, WhatsApp clicks, and completed bookings over the next 30, 60, and 90 days. These are measures to watch, not guaranteed growth figures.

## Latest local indexing setting work (2026-12-09)

- Shared Laravel code now supports a per-site `seo_indexable` setting in the existing Website Settings screen. A saved database choice takes effect through `X-Robots-Tag`; when the value is missing or unreadable, the existing `SEO_INDEXABLE` server value is used. This prevents a blank setting from accidentally hiding a site from search engines.
- The shared Angular SEO screen now has the matching toggle and explains the fallback. The change applies to all client installs using this shared product; it contains no Casons-only domain or tracking values.
- Backend change is committed locally as `88fd9b53`; portal change is committed locally as `d0f82b66`. No changes were pushed or deployed, and no live database setting was changed.
- Backend PHP syntax checks and both repositories' `git diff --check` passed. The production-Casons Angular build completed successfully with `ng build --configuration production-casons --output-path dist\verify-casons`.
- A shared-code scan found two new-corporate forms defaulting booking notices to `info@thetaxi.lk`. Both now start blank, so one customer's notices are not sent to TheTaxi by default. Portal commit `2e4aa2d5`; the production-Casons Angular build passed again after this fix.
- A follow-up scan found no Casons or TheTaxi host/email strings in `src/app`. The remaining host values are in per-client Angular build environment files, which select the correct API for each deployment.
- The `seo_indexable` setting now also returns an empty sitemap when a site is set to noindex, and saving the setting clears the previous sitemap cache. Backend commit `8b0c575c`; both touched PHP files passed syntax checks.
- The shared payment settings API now fills missing database values from that installation's existing Laravel config for payment choices, fees, taxes, VAT, advance payments, and non-secret gateway endpoints. Saved database values still win; gateway secrets are not added to these defaults. Backend commit `2c5b2aa7`; PHP syntax check passed. This lets admins see and save the effective values without changing current checkout calculations. No `.env` value or customer database row was changed.
- The existing per-customer booking base-currency setting was not used in three current price-display paths. Those now use the shared `CurrencyService` resolver: new cart price requests, extra-distance rate currency, and the pricing-definition response. The resolver validates the saved currency and falls back to the installation config. Existing booking and maintenance rows were not changed. PHP syntax checks passed for all three touched files; no tests were run.
- Commit `afba960e` versions the shared Theme 04 footer image only when no customer image is saved, and extends the one-year cache rule to existing versioned image and font assets. Blade compilation passed. The `.htaccess` parser and live response headers still need checking after release; no Apache executable is installed in this local environment.
- The new 12:38 PageSpeed report was run and reviewed in Chrome: [mobile report](https://pagespeed.web.dev/analysis/https-casons-lk/xhsk6xpbbgvtbsjxchqo8t?form_factor=mobile). It still finds the same hero as LCP, with a 2.02 s resource delay. Local commit `d8110429` preloads the first configured homepage hero image in the document head, selecting the mobile or desktop image by viewport and reusing the same slide data in the theme partial. `php artisan view:cache` completed with local database access disabled. That preload is not in the live release/report; rerun PageSpeed after Git release to measure it. Local commit `afba960e` versions the default footer image and extends long caching to versioned images/fonts; the new report still sees the old unversioned footer URL with four-hour caching, so this change also needs release before recheck.

## Follow-up settings check (2026-12-09)

- Traced the remaining booking environment values found in request-time code. Search result expiry and default minimum distance have no matching per-site database setting or Angular control. They affect booking search validity and quote pricing, so they stay in server config until a shared setting is designed, validated, and proven against every pricing path. No client-specific hard-coded values were added.
- The quotation enabled/validity/approval environment keys currently have no active request-time readers in the searched app/routes tree; do not build controls for unused keys until their intended behavior is confirmed.
- Checked the live Casons homepage HTML for the raw Blade/PHP analytics fragment shown in the screenshot. The current response does not contain that fragment. The local Blade layout also has a correctly closed `@php` block. This live check does not prove which older response or cache state produced the screenshot.
- No additional `.env` values were removed. Database and server values were not changed.

## Live customer-path check (2026-12-09)

Read-only requests to production confirmed:

- `/privacy-policy`, `/terms-and-conditions`, `/contact-us`, and `/self-drive-rental` each return one `301` to their live replacement. The four replacement pages return `200`.
- HTTP apex, HTTP www, and HTTPS www each return one `301` to `https://casons.lk/`.
- `dev.casons.lk` returns `410 Gone`.
- `sitemap.xml` returns `200`, contains no `www.casons.lk` entries, and contains no `/tours` entry.
- The three listed airport transfer, chauffeur, and 4x4/SUV service pages link to `https://casons.lk/checkout`; no staging hostname was found among their booking-related links.

These checks confirm the sampled live paths only. They do not replace a full recrawl, browser-based booking completion, analytics event check, or certificate-renewal observation.

## Full sitemap and internal-link crawl (2026-12-09)

- Refetched all 69 URLs listed in the live sitemap; all returned `200`.
- Checked 121 unique same-site anchor destinations found on those pages. No staging-host links or `cdnv3`/`cndv3` media links were found in the scanned HTML links and assets.
- The only apparent `404` was Cloudflare's generated `/cdn-cgi/l/email-protection` email-obfuscation link, which is decoded by Cloudflare's browser script; it is not a normal customer page link. Four same-site destinations redirected: the privacy and terms legacy paths, `/about`, and `/checkout`. The checkout redirect returns an empty-cart visitor to the homepage.
- Confirmed the homepage contains the booking form and submits search to `/booking/search`. The commercial service article buttons point to the homepage booking form, not to the old staging host. No booking search was submitted, to avoid creating production search data.
- This is an HTML sitemap-page crawl, not a full asset/CSS/JavaScript crawler. It does not cover every URL ever indexed by search engines or prove all booking outcomes.
- Re-encoded the generic Theme 04 fallback footer photo as WebP quality 70 at the same 2172x724 dimensions. Local size fell from 266,666 bytes to 205,396 bytes (about 23% smaller); CMS-uploaded client footer images are unchanged. Its asset URL is already versioned by the shared asset helper, so a release changes the cache key.
- Security headers were disabled when `security_headers_enabled` had no saved value, while the shared Angular form defaults the same setting to enabled. The production settings row is currently null. The middleware now defaults to enabled only when unset; an explicit saved `false` still opts out. HTTPS responses receive HSTS through the existing middleware, with no `includeSubDomains` flag that could affect legacy subdomains.

## Git handoff (2026-12-09)

- Pushed the local shared-code branches to their project remotes: backend `codex/casons-speed-and-settings` and portal `codex/casons-speed-and-settings`. Both branches were current with their fetched `main` branches at push time.
- At the time of this handoff, nothing was merged or deployed, and no live server source was edited. The later backend merge and live pull are recorded under Live release verification below.
- Remaining release work: review and integrate the backend and portal branches, then release them manually as described in Step 0. Repeat PageSpeed, cache-header, sitemap/link, and security-header checks on production. Also verify GA4/Tag Manager events in their owner accounts, observe a real certificate renewal cycle, and measure search/enquiry/booking results over time. No booking or payment was submitted during this work.

## Dependency updates (2026-12-09)

- Updated the packages that had published security advisories, plus their minimum required dependencies, while keeping other package versions unchanged. `composer audit --locked` reported no remaining advisories and `composer validate --strict` passed.
- Added the missing platform-specific optional package entries to `package-lock.json` without changing dependency versions or `package.json`. `npm ci` passed in an isolated local folder on Windows. Production uses the manual local build and pull process above.

## Latest PageSpeed and manual release direction (2026-12-09)

- Opened the mobile report supplied in chat. Lighthouse performance score is 45. Field metrics remain LCP 3.6 s, INP 241 ms, CLS 0, FCP 3.0 s, and TTFB 2.1 s for Nov 10–Dec 7, 2026. The report confirms speed is still an open item; it does not prove the local hero/cache improvements are live.
- A fresh [PageSpeed run](https://pagespeed.web.dev/analysis/https-casons-lk/1uncahxjhc0ay9mozzgd21?form_factor=mobile) at 1:22 PM on Dec 9 reports a lab score of 50, LCP 9.5 s, TBT 470 ms, and a 3.72 MB page. Field Core Web Vitals still fail with LCP 3.6 s, INP 241 ms, CLS 0, and TTFB 2.1 s. The report identifies render-blocking requests (estimated 2,060 ms), image savings (about 1,109 KiB), and unused CSS. The live hero preload matches the LCP image, so keep it; the report is not enough to justify changing customer image selections or server limits.
- The shared layout now starts the existing Google Fonts request before the main CSS and preconnects to the font and CDN hosts already used by the page. This aims to remove a nested font request from the render path. It is local only; compare a new PageSpeed run after the manual Git release.
- Code review found that saving the legacy redirect field blank would stop the older server redirect list from working. Backend commit `55ed7d4e` now falls back to the existing server list when the database value is blank; PHP syntax check passed.
- Release direction is manual Git-based deployment: no Docker or CI jobs. The backend has since been merged and manually pulled to production as verified below. Angular is built locally and its static output is published using the existing deployment instructions.

## Live release verification (2026-12-09)

- Shared backend commit `75936ac6` now clears the per-installation homepage content cache after CMS item, content-type, and FAQ create/update/delete/bulk-update actions. PHP syntax and Blade compilation passed; the live homepage shows the resource hints. A CMS edit-and-refresh check and a post-release PageSpeed run are still outstanding.
- Read-only Git checks observed the Casons checkout at `bab60ee5`, then `75936ac6`, and now `1c610776`, matching GitHub `main`. The reflog records pulls for the latter two commits; I did not run either. No scheduled deploy task or Git hook was found. The shared `bitnami` account does not identify who ran the pulls. Four untracked backup files remain (three app/config backup files and one environment backup); no tracked application files are modified. Do not clean those backups.
- Live requests: homepage, sitemap, privacy, terms, contact, and self-drive returned `200`; HTTP apex, HTTP www, and HTTPS www each returned one `301` to `https://casons.lk/`; `dev.casons.lk` returned `410`.
- Live HTML has the hero preload, one Tag Manager loader, no direct Google Analytics loader, a working booking-search form, and no raw Blade fragment or staging hostname. The first CSS file checked returned `Cache-Control: public, max-age=31536000, immutable`; the homepage itself is `no-cache, private`.
- The sitemap has 69 apex HTTPS URLs and no exact `/tours` root. A valid article under `/tours/...` is listed. `/tours` and `/ride_now` still return `404`; approved destinations are still needed.
- Three live homepage requests through Cloudflare had TTFB 1.72–1.80 s; a direct-origin request had 2.19 s. The first CSS request was 0.21 s and sitemap 0.69 s. Server load was 0.25, memory available 897 MiB, and disk use 76%. A read-only `SELECT 1` from the server took 1–2 ms; Laravel reports the homepage cache entry warm in the database cache store. The slow page response therefore still needs application/request profiling; no server limits were changed.
- PHP-FPM is set to dynamic with five maximum workers, two started workers, and one to three spare workers. No active FPM status endpoint or slow-request log setting was found. This prevents confirming whether users are waiting for a worker; do not raise the worker limit without live queue and memory measurements.
- A fresh PageSpeed API request was rate-limited, so the report score 45 was the last available score at that point. The report's field data reflects Nov 10–Dec 7 and cannot measure newly released code. The Google Analytics events, completed booking, and new field-data result remain unverified.
- Portal `main` is now `2e361468`. Built the merged `production-casons` portal locally (590 files, 13.6 MB ZIP), uploaded it, staged and checked the bundle, backed up the existing live browser folder to `/home/bitnami/casons-portal-browser-pre-20261209.tar.gz`, then atomically replaced the static files with the page entry updated last. The live portal returned `200`, and its system-settings chunk returned `200` with both the indexing and redirect labels. The save flow still needs a signed-in admin check.

## Post-release PageSpeed check (2026-12-09)

- Reviewed the fresh mobile report from 2:05 PM: [PageSpeed report](https://pagespeed.web.dev/analysis/https-casons-lk/02zu5a5q422ipz0nnxbp5q?form_factor=mobile). Lab Performance is 58 (up from the prior 50 run); lab LCP is 10.4 s, FCP 2.6 s, TBT 240 ms, CLS 0.001, and total transfer is 3.72 MB. The latest 28-day field data still fails Core Web Vitals: LCP 3.6 s, INP 241 ms, CLS 0, and TTFB 2.1 s. Field results cannot show the effect of changes released today.
- Remaining lab findings include 1.6 s estimated savings from render-blocking requests, about 1,109 KiB image savings, 411 KiB cache-lifetime savings, 137 KiB unused CSS, 339 KiB unused JavaScript, and long main-thread work. These point to further optimization work; the current score does not mean performance is fixed.
- Current reported completion: sitemap/host consolidation and sampled legacy links are verified live; shared cache invalidation, CMS indexability/settings, generic booking defaults, font resource hints, and cache asset changes are implemented in shared code. The latest backend commit is present live, while the portal settings build was published manually. Booking completion, signed-in settings save, GA4 events, CMS edit-and-refresh, full-site recrawl, and improvements in real-user search/bookings remain unverified.
- Keep server source changes on the manual Git path. Confirm the operator pulls manually before future releases; the logs show a matching interactive SSH session but cannot identify its user.

## Shared font request reduction (2026-12-09)

- The common stylesheet uses Poppins at weights 400, 500, 600, 700, and 800; Roboto at 400, 500, 600, and 700; and regular Courgette. The old Google Fonts URL requested extra weights and italics not used by the shared CSS.
- Narrowed both the early HTML stylesheet link and the legacy CSS import to those used weights. This is shared code and contains no customer-specific values. The Google Fonts CSS response was HTTP 200 and measured 8,549 bytes before versus 2,253 bytes after (about 74% smaller; this compares stylesheet text, not full-page transfer or speed).
- `git diff --check` passed. No tests were run. Commit `1c610776` is present on GitHub `main` and in the live Casons checkout; the reduced font request appears in live HTML. I did not run the pull. The backend workflow query for this commit returned no runs. A new PageSpeed report is recorded below.

## Server certificate and Git pull log check (2026-12-09)

- Apache's active Casons virtual host points to `/etc/letsencrypt/live/casons.lk/fullchain.pem`. Certbot reports this origin certificate valid through 9 March 2027, and `sudo certbot renew --cert-name casons.lk --dry-run` completed successfully without replacing the live certificate. The Certbot renewal timer is enabled. The public Cloudflare edge certificate has a separate expiry date; it is managed by Cloudflare.
- The backend fast-forward at 08:33:55 UTC followed a Bitnami SSH login at 08:33:49 UTC. No matching scheduled deploy task, Git hook script, or active deploy process was found. This suggests a manual pull from that logged-in session, but the shared account cannot identify the person. Do not claim it was an automatic deploy or that I ran it.

## PageSpeed after the shared font change (2026-12-09)

- Ran a fresh mobile PageSpeed check at 2:14 PM after the reduced font URL was present on the live site: [report](https://pagespeed.web.dev/analysis/https-casons-lk/0qeuv2k5qt4xj4gcl6m6lb?form_factor=mobile). Lab Performance scored 52, lab LCP was 8.8 s, FCP 2.6 s, TBT 460 ms, CLS 0.001, and transfer size 3,719 KiB. Field data remains failed at LCP 3.6 s, INP 241 ms, CLS 0, and TTFB 2.1 s. The preceding run scored 58 with LCP 10.4 s; run-to-run variation means the font change is not proven to improve overall speed.
- Expanded the image audit. Its estimated 1,109 KiB savings mainly come from CMS-managed feature thumbnails (about 198–345 KiB each), hero photos (about 197–284 KiB each), and logos served at much larger dimensions than displayed. These are media selected by site settings/CMS, not fixed source paths. The shared upload path already converts supported images to WebP and limits dimensions, but these older assets remain large. Do not replace or re-compress a customer's images without checking quality and owner settings; a shared responsive-image pipeline is a separate code task.
- Main remaining PageSpeed findings are still 1.6 s render-blocking savings, 1.1 MiB image savings, 137 KiB unused CSS, 340 KiB unused JavaScript, and 4.3 s main-thread work. No claim that Core Web Vitals are fixed.

## Homepage CMS data cache change (2026-12-09)

- The public homepage CMS section builder queried content types and selected content on every request. It now caches the built sections for five minutes per installation. CMS item and content-type edits clear this cache. The common website-settings cache clearing also clears it when that setting is changed or all settings are cleared, so the API edit paths stay consistent.
- PHP syntax checks passed on all four touched files, and `git diff --check` passed. The change was committed as `73a7ee82`, merged to backend `main` as `61fb1ec0`, and is present in the Casons server checkout after a pull I did not run. A read-only check confirmed the homepage CMS cache key exists. The homepage returns `200`; three repeat requests had TTFB 1.68–1.78 s, similar to the earlier 1.72–1.80 s, so a speed gain is not proven. No live CMS content was changed; edit-and-refresh and PageSpeed checks remain outstanding.
- The backend release-readiness workflow started for `61fb1ec0`. I requested cancellation after finding it, but its compatibility test step had already failed and the Docker image build had started. The workflow is now cancelled; no deployment step was present. Do not start or push another workflow for this work.

- The unused-JavaScript audit identifies configured Tag Manager/Google tracking and Facebook tracking, plus shared jQuery UI, booking-form, and Swiper scripts. Source review confirms the first-party libraries support booking autocomplete/date controls and the homepage sliders. I left them in place; removing or delaying tracking could lose conversion events, and removing the UI libraries could break booking. Route-aware loading needs a broader page/caller check.

## Shared booking currency fallback (2026-12-09)

- Local changes in `VehicleService`, `BookingController`, and `BookingSubmissionTrait` now use the saved booking base/display currency when a price or cart result lacks one. If vehicle pricing fails, vehicle cards return a zero fare instead of a fixed `15,000` fare. When the settings store cannot be read, the configured currency remains the fallback.
- PHP syntax checks passed for all three changed PHP files, and `git diff --check` passed. The changes are local only; no tests or CI jobs should be started. Verify the portal's booking currency setting and affected home sections before release.

## Booking minimum distance setting and environment cleanup (2026-12-09)

- Added `booking_default_minimum_km` to shared booking settings. It is editable in the Angular application settings, accepts 0–5000 km, and is used only when a service has no minimum distance. Zero turns the fallback off. Existing installs keep their current `BOOKING_DEFAULT_MINIMUM_KM` value until an admin saves a database setting.
- Removed the three quotation environment options from `config/booking.php` after a source search found no code that reads them. This removes dead settings only; quotation behavior was not changed.
- The backend edits pass PHP syntax checks. The Casons Angular configuration built successfully locally to a temporary folder; nothing was published. These changes are local and uncommitted. No tests, Docker, or CI jobs were started for this update.

- Added `booking_search_expiry_hours` to the same shared admin setting path (0–8760; 0 leaves expiry disabled). Existing installs continue to use the current environment/config value until an admin saves a value. The booking results and pagination endpoints now read the setting through `WebsiteSettingsService`.
- The Angular field is wired into the booking settings form and save allowlist. PHP syntax checks and `git diff --check` passed. The final `production-casons` Angular build succeeded locally to a temporary folder (2.81 MB initial raw bundle); no tests, Docker, CI, Git pull/push, or live server changes were made.

## Shared image and client-string audit (2026-12-09)

- A fresh read-only scan fetched all 69 current sitemap pages successfully and found 205 unique image URLs, all hosted on `casons.lk`. It found no `cdnv3`, `cndv2`, or outside-host image references in those pages. This scan covers HTML image/source tags; CSS backgrounds and script-created images were not included.
- A source search across active `app`, `config`, `routes`, and `resources` code found no Casons or TheTaxi domain/email strings. Historical migrations and customer data were not searched or changed.
- Review found `PerformanceOptimizationService::getOptimizedImageUrl()` constructs resized filenames without generating those files. It remains unused; the separate responsive image generator documented below is now live.
- Live browser and read-only database checks found the airport-transfer and chauffeur article CTAs (two and one links) and the 4x4/SUV article CTA (one link) pointed to the homepage root. After backing up the three CMS rows to `D:\temp\casons-cms-booking-links-backup-20261209.json`, the database content was updated to `/?service_type=airport_transfers#home-booking`, `/?service_type=with_driver#home-booking`, and `/?service_type=self_drive#home-booking`. Public cache keys were cleared. Live checks confirmed the exact CTA URLs and that each matching form tab is active.

## Latest image and CSS asset check (2026-12-09)

- Rechecked all 38 URLs marked 404 in the 8 December crawl inventory. The legal/contact/self-drive paths now reach working pages; remaining old image and media paths are not used by the current sitemap page images. The later redirect review confirmed `/ride_now` goes to the booking form and `/tours` goes to Things to Do. The report's staging links are obsolete; the staging host returns 410.
- Checked 204 current `<img>`/`<source>` image URLs from all 69 sitemap pages; all returned 200. Checked 59 same-site CSS/inline background URLs after decoding HTML entities; only the four missing Slick font files returned 404. The apparent CMS image failures in the first pass were caused by checking escaped `&amp;` signed URLs without decoding them.
- Source search and the same 69 live pages found no Slick initializer or Slick carousel markup. Removed the unused Slick CSS/theme and 53.7 KB JavaScript file from the shared layout in local commit `eff05861` on `codex/remove-unused-slick-assets`. This is a shared-code change, not released. `git diff --check` passed; no tests were run.

## Server database and mail credential review (2026-12-09)

- Read-only Apache configuration confirms `fleet.casons.lk` serves `/opt/bitnami/apache/htdocs/casons-fleet-application`. The live fleet, travels, and taxi server checkouts still each have three database credential logging calls. Their checked-out commits are `1facbc7`, `28ba545`, and `1050333f`; their working trees have 348, 30, and 2 changed/untracked paths. Do not pull into these trees or clean them.
- Local one-commit branches remove the three logging calls: fleet `1d1742b`, travels `31f6356`, and taxi `65750a31`. A further local fleet branch, `codex/externalize-fleet-secrets` at `a08f9e4`, removes the tracked DB and SMTP secret values (including an old commented DB block), reads them from required per-installation server settings, and turns off on-page PHP error display. `php -l` and `git diff --check` passed. This code is not released.
- A mail app password was found in the tracked fleet config. A corrected read-only check also confirms the live fleet config has literal DB and SMTP credentials; an earlier check incorrectly reported otherwise. Treat those credentials as exposed and rotate them; do not copy them into source, this plan, or a ticket. The fleet root currently has no `.env`, and its active Apache vhost has no per-vhost `SetEnv` lines. Before pulling the local change, configure these values in protected server runtime settings: `CONFIG_DB_HOST`, `CONFIG_DB_USERNAME`, `CONFIG_DB_PASSWORD`, `CONFIG_DB_SCHEMA`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `SMTP_HOST`, and `SMTP_PORT`.
- Read-only comparison found that the current main Casons Laravel app uses PostgreSQL with a different password and database; the checked taxi and travels legacy apps use different database credentials. The inactive old Casons root contains the same fleet DB username/password but a different database, so update its protected settings too if it will be kept or reactivated. Do not rotate until every matching consumer and rollback plan is confirmed.

## Shared library hosting review (2026-12-09)

- The 69 current sitemap pages contain 108 AOS animation elements across 65 pages; booking-form code uses Litepicker and has a Flatpickr fallback. Keep both libraries.
- Moved AOS 2.3.1 and Litepicker 2.0.12 browser files into shared, versioned first-party asset paths in local commit `bb0526cf`. Their MIT license files are included. This removes the unpkg/jsDelivr requests without changing the existing library APIs or any customer setting.
- The shared layout passes PHP syntax check and `git diff --check`; the files remain local and have not been released. Recheck the date picker, scroll animations, cache headers, and mobile PageSpeed after the manual Git release.

## Angular settings build recheck (2026-12-09)

- Built `production-casons` directly with Angular to `.build-temp/casons-local-check`; the build completed successfully with a 2.81 MB initial raw bundle. The output includes the booking minimum-distance, booking search-expiry, Tag Manager mode, and legacy-redirect settings keys.
- This was a local build only. No upload, publish, Git push/pull, server edit, test, Docker, or CI job was run. The portal Git checkout remains clean. The live portal is still unchanged until a separately reviewed manual release.

## Current production comparison and local portal package (2026-12-09)

- A read-only request confirmed the Casons homepage still references AOS from unpkg and Litepicker from jsDelivr. The local shared-code change that self-hosts both libraries is not live.
- `dash.casons.lk` returned 200, but its current `main-CQUL6GVD.js` is not the local build. Its service-worker manifest does not list the local settings chunk `chunk-HMJY77IW.js`; requesting that filename returns the SPA HTML fallback, not the JavaScript file. The four settings keys are present in the local production chunk, so the new Angular settings are not deployed.
- Packaged the successful local Casons build at `portal-thetaxi/.build-temp/casons-manual-release.zip`. Archive check found 592 files, including `browser/index.html`, and confirmed all four settings keys in the bundled settings chunk. It has not been uploaded or extracted.

## Current public host and security-header check (2026-12-09)

- Read-only requests returned 301 for apex HTTP, www HTTP, and www HTTPS; apex HTTPS returned 200 with `Strict-Transport-Security: max-age=31536000`. The sitemap returned 200 with the same header, and `dev.casons.lk` returned 410. A separate redirect-chain check confirmed all three variants finish at `https://casons.lk/` in one redirect; apex HTTPS is direct.
- A read-only dashboard review showed the active universal certificate expires 2027-01-16 and the backup expires 2027-02-16. Always Use HTTPS is on, HSTS is off, minimum TLS is TLS 1.0 by default, and TLS 1.3 is on. No Cloudflare settings were changed; certificate renewal still needs a future check.
## Global admin-settings cleanup (2026-12-09)

- Replaced the two fixed five-currency lists in General and Booking settings with currencies already configured in the shared `currencies` table that have a positive exchange rate. Added all IANA time zones from the PHP runtime to the Site Timezone selector. No client values or currencies were inserted into source.
- Removed the NBT wording from the tax controls, made the empty tax label/description generic, and removed a checkout view's unused tax-rate database reads and hard-coded display fallbacks. Saved database values and legacy environment overrides remain intact.
- PHP syntax checks passed for the edited service/config files; `git diff --check` reported no whitespace errors in these edits. No tests were run. Changes remain local and unreleased.
- Environment cleanup is still incomplete: `.env.example` and legacy fallbacks contain LKR/tax/business-policy defaults. The shared code also retains LKR assumptions in some historical finance/report paths. Do not remove those fallbacks until each installation's database settings and currency records are migrated and the affected calculations are reviewed.

## Environment fallback inventory (2026-12-09)

- The local checkout's ignored `.env` contains values for booking currency, service fees, tax, VAT, and advance-payment settings; the new minimum-distance and search-expiry variables are absent. Values were not printed or changed.
- The production database setting-presence query could not be verified in this session. Keep the existing environment fallbacks until an authorized read confirms the matching database settings are populated for each client. Do not copy any `.env` values into source or documentation.
- Removed direct `env()` reads from application commands and the super-admin seeder. These now use Laravel config so they work with cached config. Admin role assignment requires an explicitly configured email; CMS branding replacements require legacy terms through `--terms`. The credentials remain protected server settings; no `.env` values were deleted.

## Client-neutral settings and library delivery (2026-12-09)

- Removed TheTaxi Android app ID and release build defaults from shared config and `.env.example`. Package ID, build limits, update links, and release metadata are editable in the shared Driver Mobile settings screen and stored per installation in the database. The version-check API and assignment acceptance use these settings; invalid URLs, package IDs, build ranges, or rollout percentages are rejected. A release confirmation is required before a minimum build or mandatory update can block drivers. Zero build limits are inactive. Set and verify these values in each client's admin settings before advertising or enforcing a mobile app release.
- Replaced client and country wording in shared API docs, the Theme 03 label, tax currency placeholder, and a legacy portal theme label. The stored `theme-casons` key remains unchanged for existing settings.
- CDN guidance: core booking libraries are first-party local assets. Google Fonts and the Theme 02 Tailwind runtime remain external; keep them until font coverage and the theme's generated classes are checked before moving them.
- These source edits are local only. No server, database, CDN account, Git remote, or release was changed. Production database setting presence remains unverified, so legacy business-setting fallbacks were retained.
- Removed the unused `libphonenumber-js` checkout download after checking the full source tree for API calls; checkout already reads its phone utilities from intl-tel-input. Removed the now-unused shared `unpkg.com` preconnect. The phone, select, and date controls have since been moved to local versioned assets with their licenses.
- Added the release fields to the Angular Driver Mobile settings screen and built it locally with the `production-casons` configuration. The bundle remains local under `portal-thetaxi/.build-temp/casons-release-settings`; it has not been uploaded. Production database values are not verified, so a client admin must set the existing release values before this version is manually pulled.
- Vendored intl-tel-input 17.0.21, Select2 4.1.0-rc.0, and Bootstrap Datepicker 1.9.0 as versioned first-party assets with their license files. Replaced the public phone-field, country-select, and point-to-point date-picker CDN requests and removed the unused jsDelivr preconnect. The external Google Fonts requests and Theme 02 Tailwind runtime remain; neither was changed because they are separate page-wide/theme rendering dependencies.
- Blade view compilation passed for the application after the asset path changes. The generated view cache was cleared afterward. No tests, server edits, database writes, Git pull/push, Docker, or CI jobs were run.
- Removed the redundant Google Fonts `@import` from the built shared stylesheet and its SCSS source. The shared layout remains the sole Google Fonts loader; the checkout's separate Inter family link remains page-specific.

- Removed Sri Lanka location defaults from the shared point-to-point booking form and made SEO service-area/locale fields blank by default; locale falls back to the app's configured language. The Angular settings labels now guide each client to enter their own values. Genericized the driver API documentation title. PHP lint and Blade view compilation passed; Angular production rebuild and its ZIP refresh are still in progress. These are local-only edits.
- Angular production-casons rebuilt successfully after removing the country/locale form defaults. Refreshed the local 599-file handoff ZIP at portal-thetaxi/.build-temp/casons-manual-release-settings.zip and confirmed it contains the release confirmation setting. Neither output has been published.
- Follow-up check: the latest Angular production build succeeded and includes the generic locale guidance. The local drive then ran out of space during Blade cache compilation; compiled views were cleared, and the plan's earlier ZIP refresh entry is now stale because the help text changed afterward. Do not use the ZIP until it is rebuilt after freeing local disk space. No cleanup outside generated build files was attempted.
- Continued after the D: drive filled: the latest Angular output was packaged and verified as a 599-entry ZIP at C:/Users/DELL/AppData/Local/Temp/casons-manual-release-settings-2026-12-10.zip. The older ZIP under portal-thetaxi/.build-temp remains stale. The changed SEO Blade partial compiled to a temporary C: file and passed PHP lint. The full view:cache command could not complete on D: due to low disk space; no production changes were made.
- Updated the shared booking-location search to use the installation's existing default_country_code database setting, with no country restriction when it is blank. Removed Sri Lanka defaults from the Angular autocomplete/map-picker country fields and removed LK from the public booking and tours search requests. The API PHP lint, Blade compilation/PHP lint, Angular production-casons build, and git diff --check passed. Rebuilt the 599-entry portal ZIP on C: and verified the current release-confirmation and locale-help text are present. No tests, Git release, server edit, or database change was made.
- Removed the Sri Lanka fallback from contact and checkout phone-country defaults. The saved default_country_code now controls preselection; when it is blank or invalid, checkout asks the customer to choose a country rather than assigning an incorrect dial code. PHP syntax and contact/checkout Blade compilation passed. Production settings were not read or changed.
- Recovered the Angular settings template from Git after the local drive ran out of space, then restored the shared per-installation driver release controls and generic SEO/country labels. The production-casons build passed, and the refreshed 599-file portal ZIP on C: contains the release confirmation, locale help, and per-client country setting. PHP lint and full Blade view cache/clear passed after D: space was restored. No tests, deploy, server edit, or database change was made.
- Clarified the driver-release settings UI: update links must use HTTPS, and published versions are comma-separated with the latest version included. The Angular production build passed; the refreshed 599-file ZIP was checked for these hints and the release-confirmation control. This remains local and unpublished.
- To keep a new vehicle-pricing change in the shared portal checkout out of this delivery, built the portal from an isolated worktree containing only the six reviewed Casons/global settings and location files. The production-casons build passed with symlink preservation. Refreshed and verified the 599-file local ZIP: it includes the release controls and input-format hints and excludes the vehicle-unavailability page. No unrelated source edits were changed, and nothing was deployed.
- Added one-tag analytics guidance to the shared settings screen: use either the direct GA4 ID or the GA4 tag in Tag Manager, and keep other Tag Manager tags if needed. Rebuilt the task-only portal worktree and refreshed the local ZIP. No release or account configuration was changed.

## Fresh production spot check (2026-12-10)

- Checked the live host forms: HTTPS apex returns 200; HTTP apex, HTTP www, and HTTPS www each return one 301 to `https://casons.lk/`.
- The legacy privacy, terms, contact, and self-drive paths each return one 301 to the current page. `dev.casons.lk` returns 410.
- Refetched the sitemap and checked all 69 listed URLs. Every URL uses `https://casons.lk/`, none is the `/tours` root, and all 69 finish with HTTP 200.
- Checked the homepage HTML for duplicate analytics loaders: it contains one GTM container ID, one `gtm.js` loader, and one matching no-script frame. It contains no direct GA4 config call, no direct `gtag.js` library load, and no broken Blade fragment. The repeated GTM ID is expected between the loader and no-script frame; this does not show whether the GTM account itself has duplicate GA4 tags.
- Still needs an authorized Tag Manager Preview or GA4 DebugView check for one page view and one booking/enquiry event. No booking was submitted. This check does not cover every internal link, media file, browser, or search result.

## Country setting and manual portal handoff (2026-12-10)

- The point-to-point booking form now passes each installation's saved `default_country_code` to both Google Maps autocomplete paths. A valid two-letter setting restricts search to that country; blank or invalid values leave search worldwide. The portal help text points admins to **System → Website Settings → General → Company details**.
- Added the country code to the shared Laravel General Settings definition and validation, and exposed it through the existing public branding response. Angular phone inputs and the customer map picker now use that setting; if it is blank, phone inputs use the browser's country region. Removed the fixed Sri Lankan defaults, preferred-country lists, and country-name list from the shared portal; country names now use the browser's locale data.
- Public Laravel phone forms now use the same configured country with browser-region fallback; CMS form-specific country choices still take priority. Removed the remaining fixed Sri Lankan phone defaults and preference lists from the shared Blade views.
- The current `production-casons` Angular build passed with these changes. The output is local at `C:/Users/DELL/AppData/Local/Temp/casons-country-settings-final`; it has not been published. No tests were run.
- The shared booking API airport search and airport-pricing check use the installation's configured airport records. When no saved airport matches a typed search, it now falls back to Google airport-only suggestions under that client's country setting. Missing country values in booking API output are returned as empty instead of being mislabeled Sri Lanka.
- Airport records no longer get Sri Lanka as a schema default. A migration makes the country field optional for existing installs without rewriting saved rows; review existing airport country values per client after release.
- PHP lint, JavaScript syntax check, Blade view cache/clear, and `git diff --check` passed. No tests were run. A focused source scan found no fixed Sri Lankan country or city default in the booking form, Google Places endpoint, or airport fallback service.
- Built the current `production-casons` Angular portal locally with Angular CLI only. The latest 590-file handoff package is `C:/Users/DELL/AppData/Local/Temp/casons-portal-manual-release-2026-12-10-latest.zip`; the updated country-setting hint is present. Earlier ZIPs are stale and must not be published.
- No server, production database, Cloudflare, Git remote, or CI job was changed. No portal ZIP was uploaded. The package still needs a human review and the normal manual publishing process.

## Production release safety check (2026-12-10)

- Read-only SSH check found the live backend at `/opt/bitnami/apache/htdocs/casons-public` on `main`, commit `45df8d2a`, with four untracked backup files and no tracked source edits. The supplied `/htdocs/casons-public` path is not an absolute path on this host; the actual checkout is under `/opt/bitnami/apache/htdocs/`.
- The server's tracked `origin/main` was stale at `45df8d2a`; remote `main` is `578df0eb`. The default CLI is PHP 8.3, but `/usr/bin/php8.5` is available and successfully read migration status. No code pull or migration was run.
- Production database inspection found the vehicle-unavailability table has one row with a saved `name`. The release migration was changed locally to make that legacy column nullable instead of dropping it. Preserve this value; do not pull or migrate until the corrected migration is reviewed and is available on the release branch.
- Read-only settings check found Casons has `default_country_code=LK`, and its `airports` table currently has zero rows. The typed airport fallback is needed for this existing setup; the blank-focus list remains empty until airport records are added.
- Read-only server certificate check: Apache uses the `casons.lk` Let's Encrypt certificate, valid through 9 March 2027; `/usr/bin/php8.5` Certbot reports it valid, and `certbot renew --dry-run --cert-name casons.lk` succeeded for all five host names. The public certificate returned by `casons.lk` expires 16 January 2027. Confirm its Cloudflare edge-certificate status in the Cloudflare dashboard; the origin dry run does not verify edge renewal.
- The current browser session opens Cloudflare's sign-in page, so edge settings were not inspected or changed. The certificate dry run wrote only Certbot's normal server log entries; it did not replace the live certificate.
- A public `cdn-cgi/trace` request confirms Cloudflare serves the site and negotiates TLS 1.3. This does not show edge certificate renewal settings or cache rules.

## Shared payment settings safety (2026-12-10)

- Redacted credential-shaped fields (passwords, secrets, tokens, API/private keys, and usernames) from generic setting records and shared settings responses, including SMS and WebXPay values. The portal has write-only WebXPay credential fields: blank values preserve saved credentials, and entered values are cleared from the form after a successful save. Server-side payment code still reads the saved values directly; existing database values were not changed.
- Removed country-specific tax and advance-payment fallbacks from the shared settings defaults. The portal blocks saving any settings category until that category loaded successfully, to prevent saving defaults after a failed settings request.
- Removed the request-body validation call from the booking settings GET endpoint; it used an undefined request variable and did not belong in a read operation.
- Removed the Sri Lanka timezone and location examples from the shared settings form. Timezone choices now come from browser-supported IANA zones, while a saved installation timezone is kept available. Removed fixed LKR labels and Sri Lanka SEO examples; amount fields explain that they use the installation's booking currency.
- Made public homepage/theme fallback copy location-neutral and changed missing vehicle-price currency fallbacks to the installation's configured booking currency. The Theme 04 footer already serves its 200 KB WebP asset in place of the 2.58 MB PNG for the normal template path; the PNG remains as a compatibility fallback.
- PHP syntax checks, a regex self-check against SMS/WebXPay credential names, and `git diff --check` passed. Angular `production-casons` compiled locally to `C:/Users/DELL/AppData/Local/Temp/thetaxi-payment-settings-check`. No tests, DB write, server change, Git release, or deployment was done.

## Latest local source and build check (2026-12-10)

- Backend `main` is at `41f157c3` and matches its local `origin/main` ref; the plan is the only uncommitted backend file. Portal `main` is clean at `490a32fc` and matches its local `origin/main` ref.
- PHP syntax checks, the credential-redaction self-check, and `git diff --check` passed. The new homepage Blade block compiled locally and on the server.
- A fresh optimized Angular build could not resolve `fonts.googleapis.com`. The offline build compiled the app but exited at the existing initial-bundle size limit (5.64 MB versus the 5.24 MB cap) because optimization was disabled. Do not publish that output; repeat a full build with working font access before portal release.
- The Website Settings country field is under **General → Company details → Default Country Code**. Its help text says it controls the default country for public search and phone entry; blank allows worldwide search.
- Casons production is at `41f157c3`, has no tracked edits, and reports zero pending migrations. Four untracked backup files were left untouched. No production database, Cloudflare, or portal files were changed; no CI job ran.
- The homepage returned `500` after the earlier backend update. The compiled view retained a literal `@php` because the same template used inline `@php(...)` before a later block. Replacing the inline directive with a normal block fixed compilation. The correction was pushed with CI skipped and applied through a fast-forward pull; the homepage now returns `200`.

## Fresh public URL check (2026-12-10)

- HTTP apex, HTTP `www`, and HTTPS `www` each end at `https://casons.lk/` after one redirect. HTTPS apex returns `200` directly.
- Privacy, terms, contact, and self-drive paths return `200`; the old privacy, terms, and contact paths each redirect once to their current pages. `dev.casons.lk` returns `410`, and `sitemap.xml` returns `200` with 69 URLs.
- At the time of this initial check, `/ride_now` and `/tours` returned `404`; `/things-to-do` returned `200`. Their final approved redirects are recorded in the completion note below.
- After the Git-only homepage correction and server view-cache refresh, the homepage returned `200` with no raw Blade directive or PHP error text. The checked service, legal, self-drive, and sitemap pages also returned `200`.
- This check used read-only HTTP requests only. The sitemap count was checked; its full URL list was not re-fetched individually during this check.

## Approved legacy redirect completion (2026-12-10)

- The owner approved `/ride_now` → `/?service_type=ride_now#home-booking` and `/tours` → `/things-to-do`.
- Added shared same-site redirect target validation for query strings and section anchors, with loop and external-target rejection. The redirect middleware preserves incoming query values and lets configured target values win. Updated settings descriptions in the shared backend and Angular portal; no Casons URLs were added to shared source.
- Backend commit `e4f5e992` was pushed and applied to Casons using a fast-forward Git pull. Portal commit `5a944c49` was pushed. No CI job or database migration ran.
- Saved the two approved routes alongside the four existing legacy redirects in Casons' `website_legacy_redirects` database setting using the existing settings service. After saving the six rules, the Casons `.env` fallback was removed following a dated backup; the database setting is now authoritative.
- Public checks returned one `301` for each of the six old routes. `/ride_now?source=legacy` points to the booking form with `service_type=ride_now`, keeps the incoming `source`, and includes `#home-booking`; `/tours` points to `/things-to-do`. All six final destination URLs return `200`.
- PHP syntax and whitespace checks passed. The focused redirect self-check command had a local shell-quoting error, so that local self-check did not run; public production redirect checks above did pass. No test suite was run.
- The production-casons build initially failed while fetching Google Fonts. A local build with font inlining disabled succeeded, and portal commit `5a944c49` was published through the manual upload workflow.

### Update after live 404 check

- Four tested legacy `/vehicle/{slug}` paths returned 404. A read-only production lookup found no matching vehicle-group SEO slugs, so no safe shared-code redirect can be made for them. Do not send unknown vehicle links to a generic page.
- `/travel/rent-a-car-to-colombo` still returns 404; its correct replacement page is not confirmed.
- Added `/services/self-drive-rental` → `/self-drive` and `/services/limousine-services` → `/services/casons-your-premier-limousine-service-provider` to Casons’ database redirect setting, preserving the existing rules. Both old paths now return one 301. Both destination pages were checked and return 200.
- These are Casons database settings, not client-specific source changes. Review the remaining Search Console 404 URLs and add redirects only where the new page is clearly equivalent.

## Full Search Console 404 review and shared vehicle fix (2026-12-10)

- Read the complete 264-row Google Search Console example list (report last updated 7 Dec 2026). Host counts: 221 `www.casons.lk`, 27 apex, and 16 `dev.casons.lk`. Main path groups include 120 vehicle URL occurrences, 37 `/travel` URLs, 35 `/news` URLs, 11 service URLs (including the two now fixed), plus old fleet, article, image, cart, demo, and malformed URLs. Several rows are duplicate paths on different hosts.
- Read-only production lookup found all 65 current vehicle groups have a blank `seo_slug`. The shared route already looked up a non-UUID legacy `/vehicle/{slug}` only by `seo_slug`, so legacy URLs failed even when a current group's name generated that slug.
- Updated `VehicleController` locally: when a legacy slug has no configured `seo_slug`, it compares the normalized path slug to the saved vehicle-group names. It redirects only when exactly one group matches; zero matches and ambiguous matches remain 404. UUID-based current routes and custom `seo_slug` behavior are unchanged. No Casons name, URL, or slug list is hard-coded.
- PHP syntax check and `git diff --check` passed. No test suite was run. The code change is local and not yet committed or released; confirm matching old vehicle URLs after the reviewed commit is pulled to production.
- The Search Console list is a historical sample report, not a fresh crawl. Current per-URL status and clicks are not available for every listed row yet. Review remaining `/travel`, `/news`, retired vehicle, internal-link, demo, and image URLs against current content before configuring any more redirects. Keep 410/404 outcomes where the content is gone and no close replacement exists.

## Follow-up code completed (2026-12-10)

- Backend commit `573af6e7` is on GitHub `main` and live on Casons. Three old vehicle URLs that match exactly one current vehicle name now redirect once to working detail pages; two tested old vehicle names with no current match correctly stay 404.
- Shared CMS fallback is live: when an old content type is missing or inactive, a same-slug page under one active type gets a 301; missing slugs under active types and ambiguous matches remain 404. Production has no active `news` or `travel` type. Sample old news/travel slugs did not match current published content; `/travel/colombo-city-tour-by-car` was used to verify a real unique match.
- Backend validation and the Angular settings field now allow up to 500 paths and 100,000 JSON characters. No client URL or mapping was added to shared code.
- Backend commit `1ce40868` and portal commit `0aecfaca` are released. PHP syntax checks passed; the optimized Angular build succeeded; no test suite was run. The portal archive was uploaded and extracted only after a dated backup and rollback copy were made.

## Live checks after shared SEO update (2026-12-10)

- Old vehicle links `/vehicle/honda-vezel-2025`, `/vehicle/honda-fit`, and `/vehicle/toyota-raize` each return one 301 to a current detail URL and then 200. `/vehicle/mercedes-benz-c-class` and `/vehicle/mitsubishi-outlander-phev` remain 404 because there is no matching current record.
- `/travel/colombo-city-tour-by-car?source=legacy` returns one 301 to `/things-to-do/colombo-city-tour-by-car?source=legacy`, which returns 200. Unknown `/travel/no-current-page-should-exist` and the old `/news/avoid-driving-in-floods` stay 404 when no active published same-slug page exists.
- The published portal HTML references `main-AIP4SR5Z.js`; that file and the settings chunk return 200. The settings chunk contains the 500-redirect hint. The deployed files are backed up at `/opt/bitnami/apache/htdocs/casons-portal/browser.backup-20261210T065943Z.tar.gz`, with a rollback directory alongside them.
- Search Console still shows 264 404 URLs in a report last updated 7 Dec 2026. No validation request for the 404 group was sent. Existing examples are historical and must be rechecked after Google crawls the fixes.

## Other Search Console groups reviewed (2026-12-10)

- The 5xx group showed two old vehicle paths, last crawled 18–20 Nov. `/vehicle/alphard-ex-lounge` clearly matched the current Toyota Alphard Executive Lounge record, so Casons’ database now redirects it directly to its current UUID URL; the source returns one 301 and the target returns 200. `/vehicle/land-cruiser-v8` is now 404, not 5xx; no current V8 record was found, so it was not sent to a different Land Cruiser.
- The 403 examples were stale or malformed paths (old dev vehicle route containing spaces and a travel URL with a script fragment); the tested live apex paths now return 404. The staging host returns 410. Do not redirect malformed URLs to unrelated pages.
- The four “other 4xx” examples are incomplete `/api/places/search?query=` or `/api/places/details?place_id=` requests. The live production API returns 422 for missing required values; these are not public pages. The single soft-404 example is `/eng/change-currency` on the retired dev host, which returns 410.
- The noindex samples are query-filtered content listings and the PDF preview demo. These are meant to stay out of search. Search Console showed a noindex validation already pending for 67 pages, started 10 Dec. I did not start or change it.
- Duplicate-without-canonical examples included old dev URLs and signed PDF URLs with changing signature query values. This report is historical (last updated 7 Dec); current live behavior and canonical tags should be rechecked after Google recrawls. No new validation was sent.
- Search Console sitemap submissions were cleaned up: the duplicate `www` sitemap submissions, the invalid root URL, and both stale `www` image-sitemap submissions were removed. Only `https://casons.lk/sitemap.xml` remains; it reports Success, last read 10 Dec, with 69 discovered pages. This removes stale submissions from the property; it does not itself remove old URLs from Google's index.

## Live internal-link follow-up (2026-12-10)

- Crawled all 69 current sitemap pages: each returned HTTP 200. Their links and media tags contained no references to `www.casons.lk`, `dev.casons.lk`, `cdnv3.casons.lk`, or `cndv2.casons.lk`.
- Checked 119 unique internal anchor paths. There were no 404 responses: 115 paths returned 200, two old legal paths returned 301, `/about` returned 302 to the configured About page, and `/checkout` returned 302 to the homepage because an empty cart cannot be checked out.
- Set Casons' saved `footer_privacy_url` and `footer_terms_url` to its live legal pages. Updated shared Theme 04 footer code to link directly to the site's saved About page slug instead of the redirecting `/about` index; the slug is loaded from the existing website setting. Backend commit `dd282192` was manually fast-forwarded to Casons and compiled Blade views were cleared.
- A fresh homepage check after the release found the About, Privacy Policy, and Terms links each point to their current pages and return HTTP 200. This checks current sitemap pages and homepage footer links; it does not clear Google's historical 404 report or verify external/hotlinked media outside those pages.

## Reusable responsive image delivery (2026-12-10)

- Shared code generates WebP widths of 480, 768, 1024, 1440, and 1920 pixels for exact banner, hero, CMS thumbnail, and logo paths. Original uploads remain unchanged. The upload flow makes variants for future image uploads; if conversion fails, the original upload still succeeds. A manual Artisan command requires exact paths and refuses an unscoped run.
- Responsive `srcset` and `sizes` are now used by the shared hero, CMS card, and header/footer logo templates. Public images use public asset URLs with one-year cache headers. CMS thumbnails remain private: their responsive URLs are signed, return 200, and keep `private, no-store` headers.
- Releases were pushed and manually fast-forwarded to Casons through commit `966ca4fe`. The homepage returns 200. Chrome mobile selected a 1024px hero variant, 768px CMS image variants, and 480px header/footer logo variants. All 21 public banner variant URLs returned 200; the two private CMS image variants also returned 200.
- Generated 37 variants for nine existing media records: five hero/banner images, two CMS thumbnails, and two logos. Read-only source/child-row snapshots were saved with mode 600 before generation at `/home/bitnami/casons-responsive-media-before-20261210.json`, `/home/bitnami/casons-cms-thumbnails-before-20261210.json`, and `/home/bitnami/casons-logos-before-responsive-20261210.json`. No originals or unrelated media records were changed.
- PHP syntax checks, Blade view caching, command registration, and `git diff --check` passed. No test suite was run. Theme 04's three thick accent borders were reduced or removed. The detector's 14 Inter font findings remain standing; none were suppressed and no font change was made without an approved type choice.
- Latest Fast 3G/4x mobile trace: lab LCP 9.9 s, with TTFB 3.8 s and element render delay 3.4 s. Earlier runs ranged from 8.6–9.9 s as TTFB changed. CrUX stayed at LCP 3.615 s, INP 241 ms, CLS 0, so field improvement is not proven. Remaining image-delivery estimate is about 332 kB, mostly further compression of large hero variants; 18 first-party stylesheets still block rendering. The homepage HTML is `no-cache, private`, so Cloudflare must not cache it as public without a safe anonymous-page design.
- Fresh Cloudflare requests after the last mobile trace still varied from 1.81–2.95 s TTFB; direct origin was 1.67 s. The remaining first action for speed is PHP/database timing work, then review CSS only where Chrome shows measurable savings. No Cloudflare cache rule or server limit was changed.
- Remaining checks for the larger Casons SEO task: confirm the booking/enquiry event in Tag Manager Preview or GA4 DebugView; recheck Search Console after Google recrawls the fixed pages and reviewed redirects; confirm the old `cndv2` media host files before retiring its route. Do not use a live paid booking to test tracking.

## Responsive hero first paint follow-up (2026-12-10)

- Changed the shared homepage image preload to use the same responsive `srcset` and `sizes` as the hero image. Before this, a mobile page fetched both the full original hero and its selected WebP size. After the release, Chrome on a 412px mobile viewport fetched only the 1024px WebP; the homepage returned 200.
- Moved the shared hero stylesheet into the document head so the browser discovers it before the page content. Added a shared CSS fallback that displays the first hero slide before Swiper starts and hides later slides until the slider is ready.
- Backend commit `5e50786d` was pushed and fast-forwarded to Casons. The Blade cache clear initially used the server's default PHP 8.3 and failed the app's PHP 8.5 platform check; reran the cache clear successfully with `/usr/bin/php8.5`. No server source files were edited, and all five existing backup files remain untouched.
- The first post-release mobile trace measured LCP 8.689 s (TTFB 1.860 s, image load delay 82 ms, load duration 2.140 s, render delay 4.606 s). The earlier single trace measured LCP 9.246 s. These are individual lab runs, not proof of a sustained improvement; CrUX still reports LCP 3.615 s, INP 241 ms, CLS 0.
- After the first-slide CSS fallback was released, another mobile trace measured LCP 11.548 s (TTFB 2.711 s, image load delay 78 ms, load duration 2.122 s, render delay 6.637 s). The versioned stylesheet and fallback rules load successfully, but this run did not show a faster LCP. TTFB and render delay vary between runs; the fallback needs further controlled review, and no field improvement is proven.
- Three fresh homepage requests returned 200 with `Cache-Control: no-cache, private` and Cloudflare `DYNAMIC`. Cloudflare edge time was 15–22 ms while `cfOrigin` was 1.7–2.55 s. This points to origin response work, not Cloudflare edge delay; do not make the private HTML public just to improve cache status.
- The current remaining speed work is the server response and hero render delay, both still high in the latest trace. Keep Cloudflare HTML caching off while responses are `private`.
- A read-only server snapshot showed load average 0.43, about 888 MiB memory available, and 14 GiB disk free. This single sample does not show overall CPU, memory, or disk pressure. Shared code now caches header navigation per app URL for five minutes and clears it after create, edit, delete, duplicate, and bulk sort changes, avoiding a database read for every warm page view. PHP syntax checks, Blade view compilation, and `git diff --check` passed locally; commit `e57fef1e` is now on Casons through a fast-forward pull.
- The cache review found that public settings, header services, currency lists/rates, and featured vehicle results used cache keys without an installation identity. Added a shared helper that scopes these keys and their invalidation paths using a hash of the configured app URL. This keeps one client from reusing another client's cached site data when installations share a generic cache prefix. PHP syntax checks, Blade view compilation, and `git diff --check` passed. Backend commit `6d0fe69a` is on Casons through a fast-forward pull; the homepage returned 200 with its site name and navigation present.
- Extended explicit per-install cache keys to financial/customer/driver/vehicle analytics, airport and service-type lists and their update counters, country/state reference lists, checkout phone calling codes, popular destinations, and active promotions. Matching invalidations use the same installation key.
- Changed the shared default Laravel cache prefix to add a hash of app name, app URL, and database connection settings. This scopes all Laravel Cache facade entries without a new `.env` value. Local config caching passed. Casons uses the database cache and database sessions; after commit `c235bad3`, I pulled the code and rebuilt the cached Laravel config with PHP 8.5. The homepage returned 200 with its site name and services menu. Existing cache rows remain under the old prefix and will expire; new entries fill under the installation prefix.
- The direct Redis scan found in vehicle-pricing updates used a global wildcard; its fallback flushed the whole cache. Replaced it with a per-install version token, so pricing updates invalidate only that installation's pricing results. PHP syntax and `git diff --check` pass locally. Commit `df2c8efb` was pushed and fast-forwarded to Casons; the homepage returned `200` after release. A fresh search found no other direct Redis calls under `app/`.

## Final source and report check (2026-12-10)

- The backend checkout is clean at `df2c8efb`, matching `origin/main`. The vehicle-pricing cache isolation fix is live on Casons; it uses installation-scoped invalidation and does not clear other clients' cache.
- Rechecked the supplied 8 December URL inventory (1,748 rows). It has 99 `cdnv3.casons.lk` rows: 94 returned `200`, and five thumbnail files returned `404` (`/about/17`, `/about/29`, `/about/34`, `/about/40`, and `/about/41`). The file has no `cndv2.casons.lk` URLs. These are historical crawl results; check each current media URL and its database record before redirecting or retiring a host.
- The old www and dev URL counts in this file are historical crawl rows, not current live status. The current canonical host redirects, retired dev host response, sitemap, and internal links are covered by the live checks above.
- Remaining external-account work: confirm booking/enquiry events in GTM Preview or GA4 DebugView, and review Search Console after Google recrawls the resolved URLs. Search Console's 264-entry 404 sample was last updated 7 December; no bulk validation was sent. Cloudflare HTML caching remains off for private/no-cache pages. No paid booking was submitted and no production database writes were made for these checks.

## Cloudflare review (2026-12-10)

- Cloudflare's managed edge certificate for `casons.lk` and `*.casons.lk` is Active and expires 16 January 2027; a managed backup expires 16 February 2027. Renewal is handled by Cloudflare. Always Use HTTPS is enabled. The origin also returned a trusted HTTPS response when checked directly at the server IP, and its response included HSTS for one year.
- The zone currently uses SSL mode `Full`, not `Full (Strict)`. The minimum visitor TLS setting is TLS 1.0 (default). Before changing the zone-wide SSL mode, confirm the two S3 website media hosts are retired or safely handled: `cdnv3` has an active Page Rule forcing Flexible SSL, while `cndv2` points to an S3 website endpoint and has no matching Page Rule. A blanket SSL-mode change can affect these legacy hosts. No Cloudflare setting was changed during this review.
- Cloudflare's cache settings show Browser Cache TTL of four hours, Always Online enabled, four active cache bypass rules for app paths, and no Cache Response Rules. Keep HTML caching off for private responses. Review whether Always Online is suitable for booking and account pages before relying on it; do not cache those pages as public.
- The DNS list shows the apex, `www`, `dev`, `dash`, and `fleet` routed through Cloudflare; `dev` and both S3 media host records still exist. Cloudflare recommends SPF and DMARC records for email protection. Confirm the actual email sender before adding or changing mail DNS records.
- Remaining Cloudflare work is a staged change: validate legacy media usage and all origin certificates, then move the main production hosts to Full (Strict), set minimum TLS 1.2, review HSTS without `includeSubDomains`, and add SPF/DMARC only after checking the mail provider. Recheck every public hostname after each change.

## Tracking load setting (2026-12-10)

- Added a shared, optional `defer_tracking_scripts` website setting. When enabled, GA/GTM, Meta Pixel, and Microsoft Clarity start after the page load and browser idle time; when unset or off, existing timing remains. Tracking calls are queued while deferred. The setting warns that a very quick exit may not be recorded.
- Added the control to the shared Angular SEO settings page. It is saved through each installation's existing Website Settings API and defaults off; no client ID, domain, or client name is hard-coded. Casons' saved value is off.
- PHP syntax checks, Blade compilation, `git diff --check`, and the Angular `production-casons` build passed locally. Backend commit `4f0b7d6c` was pushed and fast-forwarded to Casons; PHP 8.5 cleared and rebuilt Blade views, and the live homepage returned `200`. Portal commit `07d75f24` was built and published manually. Its 591-file archive is kept at `C:/Users/DELL/AppData/Local/Temp/casons-portal-deferred-tracking-release-a17f.zip`; the previous portal browser bundle is backed up at `/home/bitnami/casons-portal-browser-pre-deferred-tracking-a17f.tar.gz` on the server.
- The live dashboard at `dash.casons.lk` and its settings bundle returned `200`; the bundle contains the new switch and warning. A fresh mobile browser load showed no raw Blade code, one GTM container request, and one GA tag request. Casons' new delay switch remains off; do not enable it until one page view and booking/enquiry events are checked for that site. Mobile lab traces before this change vary and still show slow LCP, much of it from rendering and third-party main-thread work; no speed gain is claimed. No paid booking was submitted and no production database value was changed for this release.

## Tracking option and origin diagnostics (2026-12-10)

- Read Casons' `defer_tracking_scripts` value before the trial: no saved value (off). Turned it on briefly through `WebsiteSettingsService`, then back off through the same service after checking it. The final saved value is `false`. One fresh browser visit while it was on sent one GA4 `page_view` through one GTM container and one GA tag. No booking or enquiry was submitted, so conversion-event tracking is still unverified.
- Repeated Fast 3G/4x traces while the setting was on showed LCP 9.814 s (TTFB 3.404 s, render delay 4.104 s) and 8.692 s (TTFB 1.652 s, render delay 4.442 s). The immediately previous off trace was 8.602 s (TTFB 1.671 s, render delay 4.710 s). This does not prove a useful LCP gain; leave Casons off. CrUX remains LCP 3.615 s, INP 241 ms, CLS 0.
- Read-only host checks: load average 0.31; about 862 MiB memory available; 14 GiB disk free. The Laravel database driver is PostgreSQL on a separate managed RDS service, not on the web host. PostgreSQL has `pg_stat_statements` disabled and `log_min_duration_statement=-1`, so this check cannot identify the SQL queries behind the 1.5–3.4 s origin response time. Shared buffer counters are cumulative and do not identify a slow page query. Do not change database parameters without an approved RDS parameter-group plan and review of restart impact.
- That earlier browser check was signed out. A later signed-in Cloudflare dashboard check is recorded in the final review section below; it supersedes this access note. No Cloudflare setting was changed.

## Fresh sitemap crawl and CMS host text (2026-12-10)

- A fresh crawl of all 69 sitemap pages returned `200` for every page. It found no `www.casons.lk`, `dev.casons.lk`, `cdnv3.casons.lk`, or `cndv2.casons.lk` mentions after the CMS display fix.
- Before the fix, two CMS articles displayed `https://www.casons.lk` as visible link text while their actual anchor targets already used the apex host. The shared `CmsContent::normalizeBodyHtml` now normalizes visible first-party URL text using the configured `APP_URL` host. It contains no client domain. The model passed PHP lint and a generic example check. Backend commit `07e52153` was pushed and fast-forwarded to Casons; both articles returned `200` and no longer showed the www text.
- A separate anchor crawl found 152 unique same-site anchor URLs. The only `404` was Cloudflare's generated `/cdn-cgi/l/email-protection` link; no normal customer page link returned `404`. The four old legal/service paths and both owner-approved redirects were rechecked: each sends one `301` to a live `200` page, `/ride_now` keeps the booking target, and `/tours` goes to Things to Do. The four host variants still converge to `https://casons.lk/`, and `dev.casons.lk` returns `410`.

## Signed-in Cloudflare recheck (2026-12-10)

- The active Cloudflare account session was available. The `casons.lk` SSL/TLS overview shows zone mode `Full`. The active configuration rule named `Full strict for Casons web hosts` applies strict origin TLS to `casons.lk`, `www`, `dev`, `dash`, and `fleet`; this rule is still active even though the zone-wide default is `Full`.
- The active Universal edge certificate for `casons.lk` and `*.casons.lk` expires 16 January 2027. Its managed backup expires 16 February 2027. Always Use HTTPS and TLS 1.3 are on. Minimum visitor TLS remains TLS 1.0. The dashboard's aggregate traffic panel showed both TLS 1.2 and TLS 1.3 traffic.
- No Cloudflare setting was changed. Keep the current scoped strict rule. Before changing the zone default or minimum TLS, confirm how the legacy S3 media hosts `cdnv3` and `cndv2` are used; the zone includes old host records and `cdnv3` has its own Flexible SSL rule. Review HSTS and email DNS with their owners before changing either. Do not enable public HTML caching for responses marked `private`.
- The approved old-route split remains `/ride_now` → `/?service_type=ride_now#home-booking` and `/tours` → `/things-to-do`. Both were rechecked as one 301 followed by a live 200 destination.

## Search Console and booking recheck (2026-12-10)

- The signed-in Search Console property is `casons.lk`. Its Page indexing report was last updated 7 December: 233 indexed pages and 525 not indexed. It is too old to measure the releases from 9–10 December. The 3-month Search results report shows 8,660 clicks, 269,000 impressions, 3.2% click-through rate, and average position 7.3; the chart currently ends 7 December, before these releases.
- The report's two old server-error examples were checked live. `/vehicle/alphard-ex-lounge` now redirects to a live vehicle page; `/vehicle/land-cruiser-v8` returns 404. The active fleet lists a Land Cruiser 300, but this is a different generation from the old V8 URL, so no redirect was added without a clearly matching replacement. Keep the 404 unless the client confirms an equivalent replacement or wants a gone-page response.
- Four old API URL examples in Search Console contain empty query values. The live production endpoints return the expected validation response (422); equivalent requests on retired `dev.casons.lk` return 410. These are API endpoints, not customer pages, and no redirect was added.
- Three reported 403 examples are malformed or obsolete URLs (including a URL containing script text). The two www examples now redirect to apex and return 404; the dev example returns 410 with the retired host. The reported `dev.casons.lk/eng/change-currency` soft-404 also belongs to the retired host, which returns 410. Search Console's report is historical (last updated 7 December); do not mark the whole report fixed until Google recrawls it.
- The homepage booking search was followed using its default self-drive dates and pickup. It reached the same-site `/search/<id>` results page, returned available vehicles with prices, and did not submit a booking or add a vehicle to a cart. The page loads one GTM container (`GTM-5BFGXTKV`) and one Google tag (`G-YWKH0ZTT2T`). This confirms the visible search path and tag scripts, but does not prove the booking conversion event fires.
- The Google account available for Analytics has no Casons property; it opened a separate Bro Code property with no Casons data. Casons GA4 booking/enquiry event verification therefore still needs the correct GA4 or Tag Manager account access. Do not test by submitting a real booking or enquiry.

## Fresh mobile performance trace (2026-12-10)

- Chrome DevTools recorded a cold mobile load on Fast 3G with 4× CPU slowdown. Lab LCP was 7.51 s, CLS 0.00, and TTFB 1.34 s; current CrUX field values remain LCP 3.615 s, INP 241 ms, CLS 0.00. This is one lab run, not proof of a lasting field change.
- The responsive 1024 px WebP hero was requested at high priority, returned 200, and finished downloading at 3.55 s. It then took another 3.97 s to be counted as LCP. In this trace, load delay was only 60 ms and image download took 2.15 s total. The largest measured part is the wait to render after the image is ready; changing the preload alone is not supported by this trace.
- The browser identified Facebook and Google Tag Manager as the largest third-party main-thread costs (about 2.50 s and 2.21 s respectively; the timings may overlap). The shared `defer_tracking_scripts` control remains off for Casons until GA4 booking/enquiry events can be checked. Do not turn it on based on this single performance run.
- Chrome estimated 459 ms FCP savings from render-blocking files but no LCP savings. The page had 1,661 DOM elements; forced reflow totaled 76 ms, mainly from Swiper and booking-form code. Image delivery had about 332 kB estimated savings. The highest next speed work is to inspect safe tracking deferral after access is granted, then profile the hero render delay; avoid unrelated CSS changes without measured impact.

## Service booking links and public Tag Manager check (2026-12-10)

- Checked the three affected live service pages. The airport-transfer CTA goes to `/?service_type=airport_transfers#home-booking`, chauffeur booking goes to `/?service_type=with_driver#home-booking`, and the 4x4/SUV page goes to `/?service_type=self_drive#home-booking`. Each is on the production apex host and reaches the correct booking form tab. No staging host appears in these CTA links.
- Read the public Tag Manager container loaded by Casons. It contains a Google tag for the saved Casons measurement ID and GA4 event tags named `direct_inquiry` and `website_call_click`. Its custom HTML measures an inquiry attempt by watching the submit button hide and reappear; the shared app separately emits `inquiry_success_new` after a successful save. The public container's configured GA4 event tags do not show a booking/purchase event.
- This points to a tracking gap and a possible inquiry measurement mismatch, but the container source does not prove which tags fire for real customers. The container must be reviewed by an authorized Tag Manager user. Recommended: trigger the inquiry event from the app's successful-save event and configure a booking/payment event using the account's agreed value rules. Do not edit the GTM container or count bookings until the correct GA4/Tag Manager access is available.
- Source review confirms the shared checkout success page sends a configured Google Ads `conversion` event for full or advance payments, but it does not send the GA4 `purchase` event. The shared inquiry success hook pushes only `inquiry_success_new`; it does not directly send the standard GA4 `generate_lead` event. This explains why the public container's button-based inquiry tag is not enough to prove successful inquiries or bookings.
- The shared tour interaction helper sends each event both as a custom `dataLayer` event and through `gtag`. A Tag Manager container with matching GA4 event tags could count the same interaction twice. Casons' public container does not show such tour event tags, so a Casons duplicate was not proven. Review the common event transport contract against the clients' containers before changing it; do not add Casons event names or IDs to shared source.

## Shared booking event option (2026-12-10)

- Added a generic `google_analytics_booking_events` website setting to the backend and Angular admin settings. It defaults off for every installation and contains no client name, domain, or measurement ID.
- When enabled, the shared booking confirmation page sends one `booking_confirmed` Google event for successful full or advance payments, with booking ID, amount actually paid, and booking currency. It sends no customer name, email, phone, or other personal data. It does not submit a live test booking.
- Local PHP syntax checks pass. Portal form loading/saving uses the existing boolean setting handling; Angular build and end-to-end browser save are still to be checked. Do not enable this for Casons until an authorized GA4/Tag Manager owner confirms the event will not duplicate an existing tag. No server deploy or production setting change has been made.
- The owner-approved legacy redirect split remains `/ride_now` → `/?service_type=ride_now#home-booking` and `/tours` → `/things-to-do`.

## Shared booking event release and current live checks (2026-12-10)

- Backend commit `55b04cc9` was fast-forward pulled from Git on the Casons server. Blade templates were rebuilt with PHP 8.5. The tracked server checkout is clean; existing untracked backup files were left untouched.
- Portal commit `24d813ab` was built locally for Casons, uploaded as a 591-file bundle with a matching local/server SHA-256, and activated at the dashboard web root. The prior live bundle remains at `/opt/bitnami/apache/htdocs/casons-portal/browser.backup-20261210T154305`. The public dashboard returns `200` and its settings bundle contains the new booking-events switch.
- The portal commit also included a pre-existing generic calculation-tester change in the working tree: when exactly one package is available, the tester uses it by default. It contains no client-specific value.
- Read-only database check returned no saved `google_analytics_booking_events` value (`null`), so the shared default remains off. No production setting was saved and no booking or inquiry was submitted.
- Fresh public checks: HTTP apex, HTTP www, and HTTPS www each return one `301` to `https://casons.lk/`; HTTPS apex returns `200`; `dev.casons.lk` returns `410`. `/privacy-policy`, `/terms-and-conditions`, `/contact-us`, `/self-drive-rental`, `/ride_now`, and `/tours` each return one `301` to the approved live destination. The sitemap returns `200` with 69 apex-only URLs and no old www, dev, `cdnv3`, `cndv2`, or `/tours` entry.
- Still pending: authorized GA4/Tag Manager review and preview to confirm no duplicate booking tag, then decide whether to enable the setting. Search Console must be rechecked after its next data refresh; current field Core Web Vitals and origin response time still need longer-term measurement. Do not send a paid booking or enable the event without the account review.

## Legacy media host source scan (2026-12-10)

- Read-only queries on the Casons production database found zero rows containing `cdnv3.casons.lk` or `cndv2.casons.lk` in CMS body/featured-image/gallery/URL fields, user-media paths/metadata, or saved website-setting values.
- This supports the earlier crawl of current sitemap pages, whose 205 image URLs all used the apex host. These checks cover common public content and media sources, not every table or external cache. Keep the S3 DNS records and `cdnv3` Flexible SSL rule until the remaining public routes, CSS/script-created media, and source-bucket contents are reviewed. No DNS, Cloudflare, or database values were changed.
- A read-only Cloudflare check on 10 December found 382 requests to `cdnv3.casons.lk` in the prior 24 hours: 360 2xx, 10 3xx, and 12 4xx. The 4xx requests were 10 `404 Not Found` and 2 `499 Client Closed Request`; top failing paths were `/about/17/thumbnail.jpg` (3), `/about/29/thumbnail.jpg` (3), `/` (2), and four other single-request paths (`/favicon.ico`, `/about/40/thumbnail.jpg`, `/about/41/thumbnail.jpg`, `/about/34/thumbnail.jpg`). Most requests overall were for `/` (328), while the 12 errors were split across Sri Lanka (5), Brazil (4), and the United States (3). Therefore the old host is still receiving traffic; identify and replace remaining source references, and keep DNS and its Cloudflare rule until the images and external callers are accounted for. These analytics are a 24-hour snapshot, not proof of all historical use.
- A fresh public GET check confirmed all five old thumbnail URLs still return `404`; the `cdnv3` root returns `200`, while `cndv2` timed out. A local search of `public-thetaxi`, `portal-thetaxi`, and `driver-mobile-app` found no legacy-host references outside this plan. Do not add client-specific hostnames to shared source. The remaining safe action is to identify the matching media records and S3 objects or obtain the approved originals, then restore/replace those files through the normal media workflow; only after checking historic callers should the media DNS/rules be retired.
- The crawl's inlink report shows these five images were linked only from old `dev.casons.lk/travel/rent-a-car-to-*` pages. The matching apex travel paths for Weligama, Arugam Bay, Haputale, Negombo, and Hambantota now return `404` and are not in the current sitemap. A read-only check of the configured S3 bucket found `about/1/thumbnail.jpg` as a working control, but no files in the five missing image folders. The old originals are not in the current bucket; no equivalent live destination was found, so do not copy another location's image or add a generic redirect without the client's approval.

## Shared portal configuration update (2026-12-10)

- Added a per-site Website Settings field for the browser Google Maps key. The map API reads that saved value first and falls back to the server's existing key when the field is blank. The key is intended for browser use and should be restricted to the site's approved web addresses in Google Cloud.
- Added a public runtime-config API response for the Reverb host, port, scheme, and public key. It does not return the Reverb secret or app ID. The Angular source now uses the backend response only and no longer has build-time Reverb host, port, scheme, or key fallbacks. Reverb server credentials remain in server configuration; moving private credentials into the website settings screen would be unsafe.
- Client environment files now contain only the client's API address, app version, and production flag. Shared API/media paths and the public route-service URL are in one defaults file. The portal always sets `noindex`, since this is an admin app. The API address remains per build so the portal can reach the right client's Laravel service before runtime settings load.
- Backend commit `e48d4bb0` was fast-forward pulled from `codex/casons-settings-runtime-release` on the Casons server, then Laravel's production caches were rebuilt with PHP 8.5. TheTaxi received the matching backend fix at commit `474cb4e8` through `codex/thetaxi-runtime-settings-release`. Both release branches preserve each server's existing booking-pricing code. The settings fix adds the Maps key to the SEO settings read/write list, validates it, and allows the public browser key through the admin settings response. No database migration was needed.
- The public runtime-config endpoint returns `200` on Casons and TheTaxi, with realtime enabled and only the expected public Reverb fields. The Maps config endpoint returns `200` on both. CORS allows `https://dash.casons.lk` for Casons and `https://portal.thetaxi.lk` for TheTaxi. A Maps key is present on each, using the saved website value when set or the existing server key as fallback.
- Portal commit `618ce312` is on `codex/shared-runtime-settings`. Local production builds passed for both `production-casons` and `production`. The bundles were manually uploaded and activated at `/opt/bitnami/apache/htdocs/casons-portal/browser` and `/var/www/frontend/browser`. Each server's `index.html` SHA-256 matched its local build. Rollback copies remain at each path's `browser.backup-618ce312`; uploaded ZIPs were removed. Both live portal pages and the settings JavaScript chunks return `200`, and the chunks contain the Maps key field.
- The Maps browser-key form is wired to the existing Website Settings load/save path and permissions. The new field is in both live bundles; an authenticated admin save still needs to be checked. The key is public to browsers and should be restricted to each client's approved website address in Google Cloud. No production database value or schema was changed, and no app `.env` value was changed. The pre-existing staged calculator-page change in the local portal checkout was kept out of the release commits.
- These updates are live on the two primary Sri Lankan installations. Other client installations still need their own checked Git pull and Angular build/publish; this is not an automatic global rollout. Do not run the current `npm run build` wrapper for a single-client release: it builds/uploads both portals and pulls the TheTaxi backend.
- Still pending for Casons: an authorized GA4/Tag Manager Preview or DebugView review of successful inquiry and booking events. No real booking or inquiry has been submitted, and the booking-events setting remains off. The account available earlier had no Casons property; use the owner's signed-in account for this check. Search Console and longer-term Core Web Vitals must also be rechecked after their next data refresh.

## Fresh SEO and mobile PageSpeed check (2026-12-10)

- Ran a new Google PageSpeed Insights mobile report for `https://casons.lk/` (captured 10 December 2026, 7:59 PM Sri Lanka time). Lighthouse mobile performance is 79/100, SEO 100/100, accessibility 94/100, and best practices 100/100. Lab LCP is 3.9 s, FCP 2.0 s, TBT 170 ms, and CLS 0.001. This is one simulated run, so it does not prove a lasting speed improvement.
- Real-user data still fails Core Web Vitals: LCP 3.7 s, INP 263 ms, CLS 0, with field TTFB 2.3 s. This 28-day field result is more important for users than the single lab score; wait for the next CrUX period before deciding whether users improved.
- The current report estimates 1,070 ms from render-blocking requests, 366 KiB from image delivery, and 269 KiB from cache lifetime. It also flags unused CSS (137 KiB), unused JavaScript (340 KiB), and seven long main-thread tasks. Shared code already uses responsive hero/CMS/logo image variants and responsive hero preload. Do not repeat that implementation or make CSS asynchronous without a page-specific dependency review; the current layout uses many stylesheets across different shared pages and themes.
- Fresh live HTTP checks returned 200 for the homepage, robots.txt, sitemap, legal pages, contact, self-drive, and Things to Do. The sitemap has 69 URLs and no non-apex, www, dev, or `/tours` entries. HTTP apex, HTTP www, and HTTPS www each redirect to `https://casons.lk/`; `dev.casons.lk` returns 410; homepage canonical is `https://casons.lk/`.
- No product source, production server, or database change was made during this check. Next SEO work: inspect the specific PSI render-blocking and cache entries and profile origin rendering before changing shared assets; recheck Search Console after Google recrawls; obtain authorized GA4/GTM access to confirm booking and inquiry event behavior; and locate/restore approved originals for the five missing legacy media thumbnails before changing the old media host.

## Search Console review and remaining speed work (2026-12-10)

- Signed-in Search Console access is available for the `casons.lk` domain property. The sitemap report shows `https://casons.lk/sitemap.xml` was submitted and read on 10 December, status Success, with 69 discovered pages.
- Search performance was last updated about three hours before review. The 3-month report shows 8.58k clicks, 267k impressions, 3.2% average click rate, and average position 7.3. This is a starting point; it does not prove that the recent fixes improved rankings or bookings.
- The page indexing report is still dated 7 December, before the newest redirect fixes. It shows 233 indexed and 525 not indexed URLs, including 63 duplicates without a user-selected canonical, 24 alternate canonical pages, 7 redirects, 4 other 4xx, 3 forbidden, 2 server errors, 1 soft 404, 40 discovered-not-indexed, 39 crawled-not-indexed, and 11 where Google chose another canonical. Recheck after the report refresh; do not label all 525 as errors.
- The Core Web Vitals report last updated 9 December: mobile has 1 poor and 12 needing improvement; desktop has 4 poor and 9 needing improvement. Mobile issue groups include 9 LCP, 8 INP, 4 moderate CLS, and 1 poor CLS URLs. These grouped counts overlap. The mobile report is not fully fixed.
- A new shared mobile trace (412 px viewport, Fast 3G, 4x CPU) measured LCP 7.14 s for this lab run: TTFB 1.28 s, hero image load 2.12 s, and reported render delay 3.44 s. A separate 1x run measured LCP 2.15 s and TTFB 1.33 s. These runs vary; real-user data and repeat runs remain the success measure. Render-blocking CSS estimated zero LCP savings in the trace, so no broad asynchronous CSS change was made.
- Five TTFB samples to public Cloudflare and direct origin were about 1.24–1.87 s, with similar public and origin times. This points to application/origin work as the main response delay; a Cloudflare page-cache rule is not an appropriate fix while the page is `private, no-cache`.
- Google Search Console's Product snippets report (last updated 9 December) has 3 invalid vehicle items: DFSK Glory 580, Toyota Camry, and Perodua Axia. Live HTML for all three currently uses `Vehicle` schema without an offer. Schema.org defines `Vehicle` as a subtype of `Product`, and Google requires Product snippets to include an offer, review, or aggregate rating. The shared vehicle template now uses `Service` for quote-only/unpriced pages and preserves `Product` plus an `Offer` only when the displayed price is valid. This source change is local and not released. A Google validation attempt before this source change was rejected; request validation again after the Git release.
- The homepage had one CMS image without responsive variants. The existing exact-path Artisan command generated four WebP sizes for that image in the production media store and database; live HTML now supplies `srcset` and Chrome selects the 768 px variant. This adds image data only; no server source file was edited. Other PSI image opportunities remain, mostly compression of hero images and image aspect-ratio savings that need visual review.
- The latest mobile trace attributes substantial script work to Google Tag Manager, Facebook Pixel, and Clarity. The shared Website Settings option to defer tracking already exists. Leave it off until the account owner confirms the tracking and conversion behavior; the Search Console login alone does not prove GA4/GTM ownership or event correctness.
- No booking was submitted, no GA4 event was enabled, and no Cloudflare cache rule was changed. Next: review the poor CLS and LCP URL groups, deploy the shared schema change through the manual Git pull process, then rerun the Product validation and confirm the next Search Console/CrUX refresh. Still needed: GA4/GTM owner review and recovery of the five missing legacy thumbnail originals.

## Poor CLS URL redirect (2026-12-10)

- Search Console's single poor mobile CLS example was the old URL `/vehicle/audi-a6`, which returned the site's branded 404 page. The current Audi A6 Grade 1 page is `/vehicle/audi-a6-grade-1/019ab9ce-4eac-7266-847e-8b63c492545f`.
- Added an exact per-site redirect in Casons' existing `website_legacy_redirects` setting. The existing redirect map was read first, preserved, and saved with only this additional entry. No client URL was added to shared source code.
- Live verification returned `301` from the old path to the current page, `200` from the target, and `200` from the sitemap. Search Console still needs to recrawl and refresh the Core Web Vitals report; this removes the obsolete 404 example but does not by itself prove the overall CLS issue is resolved.
- Started Search Console's CLS validation on 10 December. Its status is `Started`; Google says it may take up to 28 days. The report still shows the old URL until the report refreshes.
- Requested a Google recrawl for the old `https://www.casons.lk/vehicle/audi-a6` URL. Search Console confirmed it was added to the priority crawl queue. Its current live redirect is correct; Google has not yet refreshed the indexed URL or CrUX group.
- The 9 December mobile LCP report groups 9 URLs into two examples: the homepage group has 8 URLs at 2.6 s, and the old Audi URL has 1 at 2.8 s. The 8 homepage URLs remain the main LCP work item; the current field CWV report still has 12 mobile URLs needing improvement overall. Do not validate the LCP issue until repeat field data shows improvement.
- A shared-backend source scan found no `www.casons.lk`, `dev.casons.lk`, `cdnv3.casons.lk`, or `cndv2.casons.lk` references in application code. Matches were limited to this client plan and a generic deployment-doc example. Current sitemap pages also had no old-host links in the earlier crawl. The remaining old-media traffic is therefore not explained by these shared application files; keep the legacy media host configuration until Cloudflare/S3 traffic and the five missing historical images are resolved.

## Live homepage asset recheck (2026-12-11)

- The current homepage already preloads its first hero, uses responsive image sizes, and lazy-loads later slides. The selected Casons footer image is a 205 KB WebP, and the old generic `home1/footer-bg.png` asset is 97 KB. The earlier 2.64 MB footer PNG finding does not match these current live assets; recheck the PageSpeed report's exact resource URL before spending time on that item.
- The homepage remains the main mobile LCP target. Its current report group has 8 URLs; the source already has generic hero preload and responsive images. Keep the trace evidence and investigate the actual current LCP element and server response time before changing shared loading behavior.

## Live PHP response-time checks (2026-12-11)

- Apache sends the main Casons host (`casons.lk` and `www.casons.lk`) to the PHP 8.5 FPM socket. A comment in the live Apache config incorrectly says PHP 8.5 is only for `dev.casons.lk`; the actual host match is for the main apex/www host. I made no server config change.
- The active PHP 8.5 FPM configuration test passes. OPcache is on, with 128 MB allocated, 10,000 cached-file slots, timestamp validation on, and a 2-second recheck. The pool allows 5 child workers; 3 workers existed in this snapshot. The server had about 873 MB available RAM and low system load.
- FPM status and slow-request logging are not enabled in the active pool config. This snapshot does not show whether requests are queuing or which PHP/database work is slow, so do not raise worker limits or change cache rules yet. Before tuning, capture local-only FPM queue/worker metrics and slow request traces, then optimize the measured slow application queries or rendering path.

## Certificate renewal check (2026-12-11)

- Certbot's scheduled renewal timer is active and ran recently. The current ECDSA certificate is valid through 9 March 2027 and includes `casons.lk`, `www`, `dev`, `dash`, and `fleet` hosts.
- `sudo certbot renew --dry-run --cert-name casons.lk --non-interactive` succeeded for all certificate names using the configured webroot challenge paths. The live certificate was not changed by this dry run.

## Crawl error recheck and missing image fallbacks (2026-12-11)

- Rechecked all 38 URLs marked `404` in the 8 December audit inventory. The approved legal/service redirects, `/ride_now`, and `/tours` now reach live `200` pages. The www versions take an extra host redirect before their page redirect.
- The inventory's old social/trademark/breakdown image links mostly came from retired `dev` pages. Five old `cdnv3` thumbnail files still return `404`; their original files were not found in the active S3 bucket, and they were linked only from old `/travel/` pages. Keep them documented as historical misses and do not substitute unrelated pictures.
- Found one current broken image: `/point-to-point` returned `200` but referenced `/assets/img/home4/package-img.jpg`, which returns `404`. The shared source also referenced a missing `/assets/img/default-vehicle.jpg` as a fallback in vehicle cards, fleet/detail pages, shares, and email views.
- Added a neutral, shared `vehicle-placeholder.svg` and changed public templates to use it instead of the missing fallback assets. Vehicle schema omits the image property when the vehicle has no real image, and email templates omit the thumbnail when no real image exists. These are generic source changes with no client name, host, or image URL; they are local and not deployed.
- Remaining audit 404s are the five missing old media thumbnails and crawler-only paths such as Cloudflare's generated email-protection URL and an encoded-slash URL on the retired host. No generic redirect was added for these.

## Post-release checks and airport data repair (2026-12-11)

- Backend commit `fcd47f14` was pulled to Casons with a fast-forward Git pull. The server checkout is on `codex/casons-settings-runtime-release`, has no tracked edits, and retains its existing untracked dated backup files. Blade views rebuilt successfully with PHP 8.5. The live `/point-to-point` page and sitemap return `200`; the new shared vehicle placeholder returns `200` as `image/svg+xml`, and the page no longer refers to `package-img.jpg`.
- Live checks reconfirmed the canonical redirects, legal/contact/self-drive redirects, `/ride_now` and `/tours` destinations, and all 69 sitemap URLs as HTTPS apex URLs. The deployed Audi quote-only vehicle page now has `Service` structured data, with no invalid Product offer requirement.
- A fresh sitemap fetch and GET of all 69 pages returned `200`. The crawl found 462 first-party links and assets. The only confirmed `404`s were Cloudflare's generated `/cdn-cgi/l/email-protection` path and two POST-only form actions checked with GET (`/newsletter/subscribe` and `/quotation/request`). Sequential retries returned `200` for eight page URLs (with `/checkout` redirecting home) and three regular image assets. A slower signed-media scan returned `200` for all 133 signed image URLs found on the latest page fetch; the earlier 12 concurrent `404` responses did not repeat and are treated as fetch-throttling noise, not broken files.
- The PageSpeed Insights API returned HTTP `429` during the fresh mobile run, so there is no new performance score. Keep the prior Core Web Vitals and origin timing findings open until a fresh report and stable field-data refresh are available.
- Read-only production database check found `default_country_code=LK` and zero active airport records. Added `SriLankaAirportsSeeder`, which runs from `DatabaseSeeder` only when an installation's country setting is `LK`; it upserts and activates CMB, HRI, JAF, BTC, and RML, restores matching soft-deleted rows, and bumps the installation-scoped airport cache version. This keeps the country-specific reference data out of shared page logic.
- Commit `5601b9d1` (`Seed country-scoped Sri Lanka airports [skip ci]`) was pushed and manually fast-forwarded on Casons. At that check, the guarded airport seeder ran successfully, the database returned five active records, and the live homepage contained each airport name and code. A later read-only connection found three active records; a seeder retry stopped on an existing unique `BTC` code and rolled back its transaction. Airport work is paused at the user's request; do not treat the earlier five-record check as the current state.
- The follow-up booking-panel CSS commits `1b8d5c4c` and `addcca44` are now also present on Casons. The live Theme 04 stylesheet returns `200` and includes the updated dropdown line height. The current Casons server checkout is at `addcca44`; the five active airport rows remain present.
- PHP syntax checks and `git diff --check` passed for the seeder change. No test suite was run.

## Shared currency lookup reduction (2026-12-11)

- A sanitized homepage request trace measured 701 database queries and about 748 ms of combined database time. The PHP-FPM slow trace repeatedly sampled currency formatting and validation paths.
- Shared `CurrencyService` and currency-symbol helpers now load currency reference rows once per request and reuse them for symbols, decimal places, validity checks, and exchange-rate reads. Currency admin updates clear this request lookup. No client name, host, or country-specific behavior was added.
- PHP syntax checks and `git diff --check` passed. No test suite was run. This source change is local and still needs a manual fast-forward release followed by fresh timing/query-count checks.
- Temporary PHP-FPM slow-request tracing has been removed. The restored PHP-FPM configuration passed `php-fpm8.5 -t` and the service reloaded successfully.
- Commit `d9dea6d9` was pushed to `origin/main` with CI skipped. After the manual server pull, compare homepage database query count and TTFB against the earlier 701-query / 748 ms database-time baseline.
- The server fast-forwarded to `bfcd6431`; PHP 8.5 syntax checks passed for all three changed files. Five direct-origin homepage requests returned `200` with TTFB from 0.77 to 0.99 seconds, versus the earlier 1.17 to 1.50 second sample. This is a positive short sample, not a fresh PageSpeed or CrUX result. The query-count comparison remains open.

## CMS image dimensions follow-up (2026-12-11)

- A new public crawl found image tags without `width` and `height` on CMS listing, featured, search, article, related-content, and gallery templates. The existing shared media metadata helper already returns real stored dimensions for the CMS placeholder image, so these templates now use that metadata rather than fixed values.
- The CMS template change (`d209b1fa`) and fleet image change (`4835c294`) were deployed with manual Git pulls. A crawl after those releases returned `200` for all 69 sitemap URLs; 75 of 600 image tags still lack size attributes.
- A later attempt to add sizes inside all saved CMS HTML caused 500 responses on the homepage and contact page. It was reverted in `37eb9988`; both pages and all 69 sitemap URLs now return `200`. Do not reintroduce that HTML rewrite without a safer implementation and full live verification.
- `php artisan view:cache`, PHP syntax checks, and `git diff --check` passed for the deployed image changes. Remaining work includes the image tags without dimensions, fresh PageSpeed/query-count checks, Analytics owner verification, and Search Console follow-up.
- Canonical redirects, sitemap, and staging were also rechecked on 11 December: `www`/HTTP hosts redirect to apex HTTPS, and `dev.casons.lk` returns `410`.
- The article-body metadata change is deployed at `a76bd408`; it added saved database dimensions for five inline images. A fresh crawl returned `200` for all 69 sitemap URLs and found 15 of 545 image tags without dimensions: two older GIF references, nine static SVGs, and four inline data images. A broader HTML-source scan found no `dev.casons.lk`, `www.casons.lk`, `cdnv3.casons.lk`, `cndv2.casons.lk`, Blacklane, or `ibb.co` references in those pages. This covers the sitemap pages, not every URL from the supplied crawl exports.
- Adding SVG dimensions in the contact template reproduced a PHP-FPM `500`; that template change was reverted at `fe3df74b`. The contact page and homepage returned `200` after the revert. Do not call the static-image dimension helper from templates until its PHP-FPM failure is fixed.
- A separate production database-backed CLI request returned `200` with 483 queries and 601.5 ms database time, compared with an earlier instrumented trace of 701 queries and 748 ms; the two measurements use different request paths and are not a direct before/after benchmark. The PageSpeed API still returns `429`, so a fresh mobile score and field-data comparison remain open.
- A fresh redirect check confirmed old privacy, terms, contact, self-drive, `/ride_now`, and `/tours` paths redirect to destinations that return `200`.
- The current sitemap-page scan found no references to the reported legacy hosts (`dev`, `www`, `cdnv3`, `cndv2`) or the reported Blacklane/ibb.co hotlink hosts. The supplied export covered more URLs than the live sitemap, so a complete all-URL comparison still needs the full crawl export.
- A fresh HTML metadata crawl found no missing titles, descriptions, or canonicals; no duplicate title or description values; no non-apex canonicals; and no `noindex` directives across the 69 sitemap pages.
- The live homepage markup loads one GTM container and no direct `gtag.js` loader or GA4 measurement ID. The published GTM container references the Casons measurement ID. This makes duplicate direct-plus-GTM loading unlikely in the current markup, but only GTM Preview and GA4 DebugView can confirm actual page-view and booking event counts.
- Git `main` later advanced beyond `8b6920e3`. The user confirmed on 11 December that revision `331bf922` should remain live. A read-only SSH check this turn found the Laravel production checkout at `761658fe`, clean apart from five preserved backup files. No production code or database was changed this turn; the `331bf922` confirmation may refer to the separately published portal.
## Search Console and mobile trace recheck (2026-12-11)

- Signed-in Google Search Console is available for `sc-domain:casons.lk`. Its sitemap report says `https://casons.lk/sitemap.xml` was last read 10 December, Success, 69 discovered pages.
- The current 3-month search report covers 9 September–8 December and reports 8.58k clicks, 267k impressions, 3.2% CTR, and average position 7.3. This period mostly predates the latest fixes, so it does not prove improvement from them.
- The latest Core Web Vitals report is dated 9 December: mobile has 1 poor URL, 12 needing improvement, 0 good; desktop has 4 poor, 9 needing improvement, 0 good. It has not yet refreshed after the newest image fixes.
- Product snippets were last updated 9 December and still list three vehicle pages for a missing Product offer/review/rating. The three live pages now output `Service` structured data; this is accurate for quote-only/fallback pricing and removes them from Product rich-result eligibility. Started Search Console validation on 11 December; validation is still running and Google has not updated the report yet.
- Fresh Chrome DevTools mobile trace (412 px, Fast 3G, 4x CPU) measured LCP 8.9 s (TTFB 1.91 s, element render delay 7.01 s), CLS 0.00. Field data shown in the trace remains LCP 3.615 s, INP 241 ms, CLS 0.00. The LCP element is the hero heading text. Document latency estimated 1.8 s savings, while the render-blocking CSS and network-dependency insights estimated 0 ms LCP savings. The critical request chain runs through icon CSS/fonts and many page scripts, but this alone does not prove which one caused the heading's render delay. No stylesheet or script changes were made from this trace.
- A read-only Tag Manager check in the signed-in Google account showed no accessible GTM containers. The public site loads one GTM container and no direct GA `gtag.js` loader; actual booking events still need access to the correct Tag Manager account and GA4 DebugView.
- Remaining proof: wait for Search Console's product validation and next Core Web Vitals refresh; inspect the exact slow heading paint before changing shared loading behavior; use a Google account with Casons Tag Manager access to verify booking/enquiry events; and find approved replacements for the five missing old media thumbnails. Do not treat old, retired `/travel/` thumbnail misses as live-site errors without confirming they still matter.

## Shared settings defaults correction (2026-12-11)

- The shared homepage settings added taxi/location copy, booking paths, Tripadvisor as the default provider, and a `4.5` rating. Those values are not safe defaults for all sites sold on this platform and can show unsupported claims.
- Local backend and Angular changes now leave these new fields blank until each site's admin enters its own copy, links, provider, and current rating. Review stars are hidden unless both a supported provider and numeric rating are saved. CTA buttons require both their text and destination. Casons-specific fallback text was replaced with the app's configured name.
- A read-only Casons database check found the primary and secondary CTA text/links and help message already saved. The banner badge/headline and review provider are absent, while the legacy rating field has a value. The new code therefore keeps booking links, leaves the banner copy unset, and hides the rating until the review provider is selected. No database value was changed.
- The backend commit `2a661737` and portal commit `5eafb285` are published to their respective `main` branches. Local PHP syntax, Blade compilation, Angular production build, and Git whitespace checks passed. Production source and server settings are unchanged. For a safe Casons release, set the banner copy and confirm the actual review provider in website settings, then deploy the Angular settings UI and backend together using the manual release process. No change was made to the booking flow, tracking container, Cloudflare, or server settings.
- Follow-up shared settings work adds editable homepage text, section media fallbacks, and optional offer copy. Region-specific default descriptions and unsupported marketing claims now start blank; the frontend omits empty description text. Casons-specific content is not added to shared code.
- The Casons-specific Angular production build passed against the current worktree. The server's portal virtual host serves `/opt/bitnami/apache/htdocs/casons-portal/browser`; its upload folder is separate, and the documented manual process requires extracting the uploaded `browser.zip` to that document root. No portal files have been uploaded or extracted in this turn.

## Release and Tag Manager check (2026-12-11)

- A read-only check of the live Laravel checkout confirms production is on `274c3649`; five untracked dated backup files remain and were preserved. Backend `main` has since advanced to `d4febcd4`, and the homepage section-order work is still local and uncommitted. Neither update has been released to production.
- The live portal responds `200`, and its deployed JavaScript includes the shared GA4/GTM settings fields. Portal `main` is now `18459ef4`. The homepage section-order screen changes are still local and uncommitted; the vehicle sort and service-feature controls are committed in `18459ef4`. Do not upload a build that omits the matching backend code.
- Signed-in Tag Manager account access now works. Container `GTM-5BFGXTKV` has live version 4, published 16 November 2026. That version has five tags: the Google tag, telephone-click GA4 event, inquiry-attempt GA4 event and detector, and Microsoft Clarity. It has no booking/purchase event. The GTM workspace also has five unpublished additions. One is a GA4 tag for `inquiry_success_new` using the Casons measurement ID; another is a new WhatsApp-click event. The new telephone-click tag is paused and shares the active telephone trigger, so it is not a second active call-click tag. These draft changes were inspected only; nothing was edited or published.
- The website's live PHP setting sends analytics through GTM, and prior clean-load verification found one GTM loader and no direct GA4 loader. This makes duplicate page-view loading unlikely. The confirmed gap is conversion tracking: the live inquiry tag listens to an inquiry-attempt event, while the newer success event exists only in the unpublished workspace. No genuine inquiry or booking was submitted. Do not count inquiries/bookings from these tags until a successful test flow is checked in GTM Preview/GA4 DebugView and the account owner approves publishing the corrected configuration.
- Still open: the GA4 Preview/DebugView event check and approved publish decision; refresh Search Console after its data updates; repeat Core Web Vitals measurements; inspect the homepage heading render delay before changing shared loading; and locate approved replacements for five old media thumbnails. No live code, database, Cloudflare, or Tag Manager setting was changed during this check.

## Homepage settings implementation review (2026-12-11)

- The local homepage section-order setting is wired from Angular Website Settings through the validated Laravel setting to stable CMS/vehicle section keys in the page markup. The page script applies the saved order. No schema or Casons-only values are needed.
- Review found vehicle price sorting previously ranked only the first alphabetically selected vehicles. It now uses all featured vehicles when an admin explicitly chooses a price sort, then selects the configured display count. Name sorting stays bounded and is the default, keeping existing page cost and order. Casons has nine active featured groups in the production database; this was a read-only count.
- PHP syntax checks passed for the changed PHP files, `php artisan view:cache` completed successfully, `git diff --check` reported no whitespace errors, and the Angular `production-casons` build completed. The build output is local at `portal-thetaxi/dist/casons-review`; it has not been published. No tests were run.
- These homepage-order changes still need a reviewed Git commit and manual release. After release, save the desired layout through Website Settings and verify the public homepage order. No production database value has been changed.

## Latest completion check (2026-12-11)

- Current local Git checkouts are clean and match `origin/main`: backend `dbfa9b54`, portal `219364b9`. The backend and portal updates from this release are live. No production database values were changed.
- Live route and sitemap checks previously confirmed the requested legacy redirects, the single apex HTTPS host, public staging returning `410`, and a 69-URL canonical sitemap. Keep checking these after future releases.
- Signed-in Tag Manager access is now confirmed for `ashique.arr@gmail.com`; the Casons container workspace displays both Preview and Submit. The existing draft success tag sends `inquiry_success_new` to `G-YWKH0ZTT2T` on the matching custom event. Laravel dispatches that event only when the inquiry flow sets `inquiry_saved` after saving an inquiry.
- A fresh Preview retry still reports `Not connected` and `0 Google tags found`; browser policy blocked reading the newly opened site tab, so inspection stopped there. No test inquiry was submitted because that would create a real Casons production lead. The workspace also contains unrelated WhatsApp additions and a paused duplicate phone tag; submitting all five workspace changes as-is could publish changes beyond inquiry-success tracking. Nothing was changed or published in GTM.
- Current mobile field data still fails Core Web Vitals (latest captured: LCP 3.9 s, INP 269 ms, CLS 0); the Lighthouse lab score was 84. This needs follow-up after performance fixes and another field-data window. Search Console baseline was 8.58k clicks, 267k impressions, 3.2% CTR, average position 7.3 for 9 Sep–8 Dec; it mostly predates recent fixes and cannot yet show their impact.
- Remaining: reconnect Tag Assistant, verify the success event using a safe non-production test or approved real inquiry, prepare a clean GTM change that contains only reviewed tracking, and get approval immediately before publishing it. Then compare GA4 conversions and Search Console/CWV after enough new data. Also review the five old media thumbnails and CSS warnings listed above.

## Shared logo layout fix (2026-12-11)

- The built-in Tripadvisor SVG already declares a 135 by 28 intrinsic size, but the shared review-provider image tag did not expose it to the browser. The template now includes those dimensions only when the built-in asset is used; client-uploaded logos are unchanged.
- `php artisan view:cache` completed successfully and Git whitespace checks passed. No tests were run. This change is in the local Git checkout only and still needs the normal commit/review and manual release process.

## Shared logo fix release check (2026-12-11)

- Backend commit `edb9b077` was fast-forwarded to production. The server rebuilt Laravel caches with `php8.5 artisan optimize:clear --except=cache` followed by `php8.5 artisan optimize`; production reports PHP 8.5.12, debug off, and maintenance mode off. Only the five previously noted backup files remain untracked; they were preserved.
- Public homepage and sitemap return `200` after the release. Casons' current homepage does not render the Tripadvisor provider image, so this confirms site health but does not visually prove the conditional logo dimensions. The shared template change applies when a site selects the built-in Tripadvisor provider.

## Current production recheck (2026-12-11)

- The live homepage HTML contains no raw Blade directives or analytics PHP variable names. Public host checks return `301` from HTTP to `https://casons.lk/`, and `https://www.casons.lk/` also resolves to the apex HTTPS host.
- The origin certificate covers `casons.lk`, `www`, `dev`, `dash`, and `fleet`, and expires 9 March 2027. The Certbot renewal timer is active; `sudo certbot renew --dry-run` completed successfully for all simulated renewals.
- A fresh read-only Laravel database check returned `NULL` for `google_analytics_booking_events`; the setting therefore remains at its shared default (off). The booking confirmation event is present in the success view and is only sent for a paid or advance-paid booking when that setting is enabled. No database setting was changed.

## Search Console and legacy URL review (2026-12-11)

- Search Console snapshot: Search performance shows 8.48k clicks, 265k impressions, 3.2% CTR, and average position 7.3 for the three-month range. The sitemap report is Success, last read 10 Dec, with 69 discovered pages. The Page indexing report was last updated 7 Dec: 233 indexed and 525 not indexed; do not treat every excluded page as an error.
- Search Console still lists 264 not-found URLs; validation started 10 Dec. Its examples are mostly old `www` and `dev` URLs. Current `dev` URLs return `410`; old route aliases redirect where a matching destination is already saved. The `404` list includes retired travel pages and vehicle models; do not point these to unrelated generic pages.
- The report's 4xx API samples are requests with empty required values; live responses are `422` on Casons and `410` on the retired `dev` host. They are not missing customer pages.
- The two 5xx examples are historical: the Alphard path now redirects to its current vehicle URL and returns `200`; the old Land Cruiser V8 path now returns `404`, with no matching V8 page in the current sitemap. No unrelated Land Cruiser model redirect was added.
- The old `/self-drive-rental` and `/services/self-drive-rental` paths both redirect to `/self-drive`; `/services/limousine-services` already redirects to the current limousine page. `/about/who-we-are` and `/company/recommendations` now return canonical pages.
- One clear legacy route still needs an approved mapping: `/services/4x4-suv-rentals` returns `404`, while the sitemap contains the matching current service `/services/discover-sri-lanka-with-casons-4x4-suv-rentals` and it returns `200`. The per-site redirect setting supports this mapping, but its admin prompt says redirect destinations must be approved. No setting was changed pending approval.
- The latest Core Web Vitals and Product snippets reports still show the 9 Dec data (1 poor and 12 needing improvement mobile URLs; 3 invalid Product items). The Search Console windows have not yet moved enough to prove SEO or speed improvement from the recent releases.

## Theme 04 footer image loading update (2026-12-11)

- Current live Casons pages use Theme 04. The footer CTA image was set as a CSS background, so the browser could fetch this below-the-fold image during the initial page load. The current live asset is about 205 KB WebP; this does not match the older 2.64 MB PNG finding.
- Changed the shared Theme 04 footer to render its configured or default image as a lazy-loaded, async-decoded decorative image. It uses known dimensions and responsive WebP variants when available, while keeping each site's image setting and existing overlay.
- `php artisan view:cache`, the design detector, and `git diff --check` ran. The Blade compile and whitespace check passed. The detector reported 14 existing `Inter` font warnings; no finding was suppressed. No tests were run.
- Commit `423ba022` was pushed to `origin/main`. At the time of this note, it had not been pulled to production. After the manual fast-forward release, confirm the footer image is lazy and compare page requests and mobile PSI when fresh data is available; no improvement is claimed yet.
- The pre-release read-only SSH check found the Casons backend at `ead5700a`; the five existing untracked backup files were unchanged and preserved. The later release check is recorded below.

## Theme 04 footer fix release check (2026-12-11)

- Fast-forwarded the Casons backend from `ead5700a` to `b5e18997` with Git. The five pre-existing untracked backup files remain untouched. No server source was edited outside Git.
- Ran the established `php8.5 artisan optimize:clear --except=cache` and `php8.5 artisan optimize` commands successfully.
- The live homepage returns `200`, and its footer CTA image now has `loading="lazy"`, `decoding="async"`, and width/height dimensions. The current default WebP asset has no responsive `srcset`; configured uploads use generated variants when available.
- Privacy, terms, contact, and self-drive legacy paths still redirect to their live pages. `/services/4x4-suv-rentals` remains `404` pending approval for its exact live-page target. A new PageSpeed or field-data result is not available yet, so no Core Web Vitals improvement is claimed.

## Footer image lookup follow-up (2026-12-11)

- Follow-up review found the default local footer artwork did not need a responsive-media lookup. Shared Theme 04 now calls the media-variant service only for non-local configured sources; local defaults use their dimensions and lazy loading without that lookup. The change is commit `6f2c577b` and was released by a manual fast-forward pull.
- Laravel optimization caches rebuilt successfully. The live homepage still returns `200`; the footer image renders with `loading="lazy"`, `decoding="async"`, and intrinsic dimensions. The default local asset has no `srcset`; uploaded images get responsive variants when the media library has them.
- Five direct-origin requests after release returned `200`, TTFB 0.93–1.10 s and total time 1.17–1.29 s. The preceding five-request sample was 1.01–1.29 s TTFB and 1.25–1.50 s total. These small samples are noisy and do not prove the template change caused a gain. No fresh PageSpeed or CrUX measurement is available.

## Tag Manager access recheck (2026-12-11)

- The signed-in `ashique.arr@gmail.com` account can read Casons container `GTM-5BFGXTKV`. Published Version 4 is live (16 Nov 2026) with five tags, including one Google tag, one active telephone-click event, the existing inquiry-attempt event/detector, and Microsoft Clarity. No booking or purchase event is live.
- Workspace 5 has five additions and no edits/deletions: the inquiry-success GA4 tag, a second telephone-click tag, a WhatsApp-click tag, and their two triggers. The second phone tag is paused. Do not submit this mixed draft as-is.
- Read-only inspection confirms the inquiry-success tag uses measurement ID `G-YWKH0ZTT2T` and event `inquiry_success_new`; its Custom Event trigger also listens for `inquiry_success_new`, matching the successful inquiry event in the Laravel source. This validates configuration consistency, not actual delivery to GA4.
- The live HTML still loads one GTM container and no direct GA4 script. No GTM changes were made or published. Tag Assistant preview and GA4 DebugView still need a safe event-flow check; no real production inquiry was submitted.

## Updated Tag Manager access and mobile PageSpeed check (2026-12-11)

- The user confirmed Tag Manager access was changed. The signed-in account can read the Casons container and the existing workspace; no access error is present.
- Tag Assistant still cannot connect to the live site. It reports that the container was loaded by an event sent to a destination and asks for that destination to be linked in container settings. Until that setting is reviewed and configured, Preview shows zero debuggable tags, so the inquiry-success event has not been proven to reach GA4.
- Current PageSpeed report for `https://casons.lk/` (11 Dec 2026): field Core Web Vitals still fail on mobile (LCP 3.9 s, INP 269 ms, CLS 0, TTFB 2.4 s). Lab score is 84; lab LCP is 3.5 s, TBT 150 ms, CLS 0.001. The report flags about 1.05 s of render-blocking requests, 139 KiB unused CSS, 341 KiB unused JavaScript, 252 KiB estimated image savings, and 258 KiB of cache-lifetime opportunities. These are leads for review, not permission to apply broad CSS or cache changes; the current report shows no large layout shift.
- No Tag Manager setting or tag was changed. No production lead was created. Keep publication blocked until the account owner approves the final tag set and a safe test path exists. Next: link the GA4 destination in GTM after review; then preview using a non-production flow or an explicitly approved test inquiry, publish only the reviewed changes, and confirm the event in GA4 DebugView. For performance, inspect the specific assets and server timing first, make shared-code changes locally, release through manual Git pulls, then compare a fresh PageSpeed report and field data.

## Tag Manager destination settings recheck (2026-12-11)

- The new Chrome session is signed in as `ashique.arr@gmail.com` and the Casons workspace is readable. Its Settings page says “Add a destination to use these settings”; no connected destination is listed.
- The existing `Casons - Google Tag` uses `G-YWKH0ZTT2T` and fires on `Initialization - All Pages`. The workspace also contains the five earlier additions, including a paused duplicate phone tag. No container settings, tags, or triggers were changed.
- Read-only review of the current Google Tag found no configuration parameters or shared event-settings variable. Google documents `send_page_view` as true by default and says a destination tag can automatically send a `page_view`. The existing tag is therefore configured to send a page view on all pages by default. Adding a destination could duplicate page views; keep it and any Submit/publish action on hold until a no-duplicate configuration and safe preview are prepared.
- Tag Manager access itself is no longer the blocker. Preview-to-GA4 event delivery remains unverified, and a real successful inquiry was not submitted. The production inquiry test still needs an approved test path.

## Follow-up: destination access and image performance (2026-12-11)

- Correction to the earlier destination note: after the selector finished loading, the signed-in account showed the Casons GA4 destination (`G-YWKH0ZTT2T`, property `Casons LK`) as available. It is not connected to this GTM container yet. Other clients' destinations also appear in the selector, so only the exact Casons destination should ever be selected. No destination was added.
- The 11 Dec, 1:29 PM mobile PageSpeed run (report `62tnegoi95onbv781xbgtg`) scored 70 in Lighthouse. Lab LCP was 6.4 s, FCP 2.1 s, TBT 150 ms, CLS 0.001, and Speed Index 5.2 s. Field CWV still failed: LCP 3.9 s, INP 269 ms, CLS 0, TTFB 2.4 s. Treat the 70 score as one variable lab run, not a direct before/after comparison.
- The render-blocking insight estimates 1,060 ms savings and lists 19 CSS files. The Fancybox stylesheet is no longer in the list after the shared async-load change. The largest remaining listed file is `style.css` at 86.5 KiB, followed by Bootstrap at 31.2 KiB; many smaller stylesheets also block first render. Do not defer the whole stylesheet set without checking which rules the header, booking form, and hero need.
- Image delivery estimates 397 KiB savings on the tested homepage. Four 800 by 800 vehicle thumbnails are each displayed at about 216 by 216 pixels and are called oversized. Existing shared responsive WebP support did not generate or request vehicle variants.
- Shared-code changes on `main` allow the responsive media service to generate variants for vehicle media and use `srcset`/`sizes` in both vehicle-card templates. The production checkout is now confirmed at `f3e30f89`, which includes commit `6acceaf2`; the current live homepage contains `srcset` attributes. This confirms responsive sources are present on the homepage, not that every existing vehicle image has a generated variant. Existing files may need the exact-path `media:generate-responsive-variants` command; that command adds derivative media rows and files, so do not run it against production without approval.
- The production admin settings page showed an existing “A server error occurred” message while opened read-only. The analytics setting values could not be confirmed from that page. Live page markup and the published GTM version still show a single GTM container and one active Google tag; actual page-view count and inquiry delivery still need a safe Preview/GA4 DebugView check.
- The responsive-image change is in production code because `6acceaf2` is an ancestor of the confirmed production checkout `f3e30f89`. The homepage still exposes responsive image sources. No new PageSpeed result isolates the change, so no speed gain is claimed.
- Next steps: leave the extra GTM destination unconnected because the current Google tag already sends one page view; use a safe non-production inquiry or obtain action-time approval before creating a real test lead; generate variants for exact existing vehicle image paths only after approval; then verify rendered `srcset` and repeat PageSpeed. Continue tracking Search Console and field CWV after their reporting windows update.

## Homepage CSS loading follow-up (2026-12-11)

- The fresh PageSpeed report listed three homepage-only stylesheets for vehicle and CMS sections as render-blocking. These sections are output after the hero and booking form, so their styles are now passed through the shared async stylesheet loader. A `<noscript>` fallback keeps the section styling available without JavaScript.
- The change is generic and affects homepages across the platform. It does not change theme or client settings. `php artisan view:cache`, PHP syntax checks where applicable, and `git diff --check` are the local checks; no tests were run. The change is not deployed and no PageSpeed gain is claimed until a new report is captured.
- Continue to defer other CSS only after checking whether it is needed for the header, hero, booking form, or first visible content.

## Tag Manager permission recheck (2026-12-11)

- After the user updated Tag Manager permissions, the signed-in `ashique.arr@gmail.com` account can open Casons container `GTM-5BFGXTKV`, inspect Workspace 5, and see the Preview and Submit controls. The container is the one loaded on `casons.lk`; the preview tab is set to the Live container version.
- In the current Tag Assistant page-load session, the Google Tag and Microsoft Clarity each fired once. The inquiry-attempt detector also fired once. The inquiry-success event was not exercised, so this does not prove a successful inquiry reaches GA4.
- Workspace 5 still contains five added items: the `inquiry_success_new` GA4 event tag and matching Custom Event trigger, WhatsApp click tag and trigger, and a paused second telephone-click tag. The success tag and trigger match the Laravel `inquiry_saved` hook. The other three items are outside the inquiry-success change. Do not submit this mixed workspace as a whole.
- The live container has no booking/purchase GA4 event. The configured GA4 destination remains `G-YWKH0ZTT2T`; do not add a second destination or change the page-view setup. No GTM tags, triggers, settings, or versions were changed.
- Remaining tracking work: verify the successful event in Preview and GA4 DebugView using a safe test flow; if only production is available, obtain action-time approval before submitting a real inquiry. Then prepare and publish only a reviewed success-event change, and confirm it in GA4. No Tag Manager permission issue remains.

## Casons GA4 reporting review (2026-12-11)

- Read-only access to the Casons GA4 property (`casons.lk`, property ID `351379435`) is available in the signed-in account. The Events report covers 13 Nov–10 Dec 2026 and has 18 event names.
- The report includes `form_start` (14,131), `form_submit` (3,104), `direct_inquiry` (3), and `website_call_click` (213). It does not list `inquiry_success_new`, `generate_lead`, `booking_confirmed`, or `purchase` during this period. The `purchase` event is marked as a key event in Admin but has no stream data. These figures do not prove that form submissions became saved inquiries or bookings.
- GA4 currently marks `first_visit`, `form_start`, and `direct_inquiry` as key events, alongside phone clicks and the configured Ads events. `first_visit` and `form_start` are visits/attempts rather than completed customer inquiries. The headline key-event total therefore should not be read as completed bookings. Review and correct the per-property key-event list after confirming how key events are used by any linked Google Ads account; no GA4 setting was changed.
- The report also contains one `website_call_click_new` and one `whatsapp_click_new`, although those are in the unpublished GTM workspace. Their source is not confirmed; check Preview/debug status before treating them as live tracking.
- GA4 DebugView showed zero debug devices and zero events over the last 30 minutes. This means the current preview session did not prove event delivery to DebugView; it does not by itself show that normal reporting is broken.
- The property has one linked Google Ads account (`627-572-1850`), linked 6 June 2023; personalised advertising is disabled. It was linked by `casonscarads@gmail.com`. Opening the link from GA4 under the current `ashique.arr@gmail.com` sign-in loads a different Ads account (`908-223-2694`) marked Closed. The linked account's conversion actions could not be inspected, so do not assume the GA4 key-event flags are or are not used for Ads bidding.
- Remaining: obtain read-only access to the exact linked Google Ads account before reviewing key-event flags; identify a non-production inquiry test path; and validate/publish only the reviewed inquiry-success GTM change. The booking-confirmation setting was later enabled with user approval, as recorded below. No key-event flags were changed and no real production inquiry was submitted.

## Paid booking GA4 setting enabled (2026-12-11)

- The user approved sending paid booking confirmation data to Casons GA4. Confirmed the production Laravel checkout code already supports the generic `google_analytics_booking_events` setting. It sends `booking_confirmed` with the booking record ID, amount paid, and currency only after a full or advance payment succeeds.
- The published GTM version has no booking/purchase event tag, so enabling the app event does not duplicate an existing published booking tag. The unrelated five-item GTM draft remains unpublished.
- Turned on “Send booking confirmations to Google Analytics” in Casons Website Settings. The page showed “SEO & Search Visibility updated successfully” and cleared the unsaved marker. A read-only production DB check then confirmed `google_analytics_booking_events=true` and `google_analytics_via_tag_manager=true`. No direct DB write or server source edit was made.
- Verification still needed: no real payment was created. GA4's 13 Nov–10 Dec event report had no `booking_confirmed` or `purchase` events, and DebugView had no active debug device. Confirm the next genuine paid booking in GA4, then decide whether `booking_confirmed` should be marked as a key event. The user should not create a test payment on production for this check.

## Legacy 4x4 service URL redirected (2026-12-11)

- Added `/services/4x4-suv-rentals` → `/services/discover-sri-lanka-with-casons-4x4-suv-rentals` in Casons' Website Settings, preserving all 10 existing redirect entries.
- Reopened the settings and confirmed the redirect is saved. A live request to the old path returns `301` to the current service article. The target had already been checked as a live `200` page.
- No production source files or database rows were edited directly. Remaining SEO checks are listed above; this does not close the broader SEO work.

## Fresh check of legacy crawl 404s (2026-12-11)

- Rechecked the crawl's 38 listed internal 4xx URLs against the live site. The saved legal, contact, self-drive, `/ride_now`, and `/tours` redirects work. In particular, `/tours` ends at `/things-to-do`, and `/ride_now` ends at the booking form. This confirms those crawl rows are stale.
- Several old image URLs and five old `cdnv3` thumbnails still return 404. To see if these were still affecting current pages, fetched all 69 current sitemap pages and checked image-related HTML attributes (`src`, `data-src`, `srcset`, `data-original`, `poster`) against the old image URLs: no matches. A source-code search also found no references in active Laravel views, app code, routes, or settings migrations. No replacement images were selected or written.
- This is not a full browser crawl: CSS background images and media loaded from API/CMS content need a separate check. The report's Cloudflare email-obfuscation URL is also not treated as a normal broken page; it returned 404 and needs Cloudflare-specific review if email links are affected.
- No source or production data was changed for this check. The crawl files are from 8 December, so rerun a full crawl after the next manual Git release and check live CMS media separately.

## Tag Manager access and safe preview recheck (2026-12-11)

- The signed-in account can open the Casons container `GTM-5BFGXTKV`. Live Version 4 still contains one Google Tag (`G-YWKH0ZTT2T`) firing on Initialization - All Pages. The connected preview showed that tag firing once, along with Clarity and the inquiry-attempt detector. The phone and direct-inquiry event tags did not fire on the homepage, as expected.
- A new Tag Assistant preview attempt says the container cannot be fully debugged because it was loaded by an event sent to a destination, and the GTM workspace Settings page has no linked destination. The older connected preview still sees the container and the GA4 ID. This does not prove that GA4 data delivery is broken; the GA4 Events report already showed site events. It does mean this preview cannot verify the new success events cleanly.
- Workspace 5 still has five unpublished additions created by `casonscarads@gmail.com`: inquiry success, a new phone-click tag, a WhatsApp-click tag, and related triggers. The live container remains Version 4. No tag, destination, event flag, or version was changed or published during this check.
- Keep the draft unpublished until its tags are compared with the live tag set and can be tested without creating a real production inquiry or payment. The linked Ads account matters only before changing GA4 key-event flags, because those flags may be used for Ads conversion reporting or bidding. Ads access is not needed to keep the approved booking-confirmation event enabled.

## Server certificate renewal recheck (2026-12-11)

- Read-only SSH check: the correct Snap Certbot timer `snap.certbot.renew.timer` is enabled and active. Its renewal service last ran on 11 Dec at 01:40 UTC and exited successfully; the next run is scheduled for 16:30 UTC. The separate legacy `certbot.timer` unit is inactive, so do not enable it alongside the Snap timer.
- The origin certificate for `casons.lk` is valid through 9 Mar 2027 (87 days remaining at this check). The prior dry run passed. No renewal has occurred yet because the certificate is not due; keep monitoring the scheduled Snap timer and Cloudflare edge certificate separately.
- No server settings or certificate files were changed.

## Cloudflare certificate and TLS recheck (2026-12-11)

- Read-only Cloudflare dashboard check: the universal edge certificate for `*.casons.lk` and `casons.lk` is Active and managed through 16 Jan 2027; its managed backup is issued through 16 Feb 2027. Both cover the site's first-level subdomains.
- The zone's default SSL mode is Full. The active first-order Configuration Rule named `Full strict for Casons web hosts` sets Strict for `casons.lk`, `www`, `dev`, `dash`, and `fleet`, so those customer-facing hosts validate the origin certificate. This matches the earlier observed per-host rule; no TLS mode was changed.
- Always Use HTTPS is enabled and TLS 1.3 is enabled. Minimum TLS remains 1.0. Do not raise it until old-browser compatibility is checked. HSTS is still not enabled at Cloudflare; the live site sends HSTS from Laravel, so keep this separate from the certificate renewal setting.

## Current implementation continuation (2026-12-11)

- Read-only PHP check of Casons Website Settings confirms `google_analytics_booking_events=true` and `google_analytics_via_tag_manager=true`. Google Ads access is not needed for this setting. A paid booking in production has not been used as a test, so actual GA4 delivery still needs confirmation from a genuine booking.
- The active fleet application is a separate Git repository. A local security branch removes database debug logging and replaces literal database/mail credentials with required environment variables. Both files pass PHP syntax checks and `git diff --check`; the branch is pushed for review as `codex/externalize-fleet-secrets`. It is not deployed.
- The production fleet checkout is still on `1facbc7` with 348 existing changed/untracked paths. The security files are clean there, but leave the checkout untouched until the existing changes are reviewed and preserved.
- The new fleet code needs `CONFIG_DB_HOST`, `CONFIG_DB_USERNAME`, `CONFIG_DB_PASSWORD`, `CONFIG_DB_SCHEMA`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `SMTP_HOST`, and `SMTP_PORT` configured in the server runtime before deployment. No fleet `.env` file or matching variables were found in the checked Apache/PHP-FPM config locations. Do not pull the branch yet: missing required variables would make the app return 500.
- Two exposures need owner-led credential rotation: database credentials appeared in server error output, and a mailbox app password was present in local fleet source. Do not put replacement secrets in Git or chat. Configure rotated values in protected server environment settings before deploying the branch.
- The server's plain `php` command is PHP 8.3, while Casons' Laravel dependencies require PHP 8.5. `/usr/bin/php8.5` is available and reports 8.5.12. Use the matching PHP 8.5 executable for manual Artisan commands; `php artisan` with the default CLI currently fails Composer's platform check. Web requests were healthy in the latest spot check, but this CLI mismatch remains an operations issue.
- Added the shared `scripts/artisan.sh` wrapper. It reads the required PHP major/minor from `composer.json`, selects the matching CLI, and refuses a mismatch. After this change is released, run commands as `bash scripts/artisan.sh optimize:clear` (or pass another Artisan command). It does not change the server-wide PHP setting; `PHP_BIN` is an optional override if the matching binary is outside `PATH`.
- Committed and pushed the generic wrapper and its runbook updates as `e7c7a525`, then manually fast-forwarded the Casons Laravel checkout to that commit. `bash scripts/artisan.sh optimize:clear` completed all six cache-clearing steps using `/usr/bin/php8.5` (8.5.12). The five pre-existing untracked server backup files remain untouched; no database or Laravel business settings were changed.
- Live URL recheck: HTTP apex, HTTP www, and HTTPS www all return 301 to `https://casons.lk/`. `dev.casons.lk` now returns 410. The current sitemap returns 69 URLs, all on the apex host, and does not list `/tours`.
- Old legal/contact URLs redirect to current pages: `/privacy-policy` → `/company/privacy-policy`, `/terms-and-conditions` → `/company/terms-and-conditions`, and `/contact-us` → `/contact`. `/self-drive-rental` redirects to `/self-drive`; `/ride_now` redirects to the booking form; `/tours` redirects to `/things-to-do`.
- The four current airport transfer, chauffeur, and 4x4 service pages tested return 200 and contain no `dev.casons.lk` links. This is a spot check, not a full-crawl proof that every booking CTA is correct.
- The first post-clear public check saw intermittent 522 responses for the homepage and `/inquiry`. Direct-origin HTTPS returned 200 for both (about 1.1 seconds for the homepage and 0.6 seconds for inquiry), while a later Cloudflare-facing inquiry request timed out with no response body. This points to an intermittent Cloudflare-to-origin path issue, but the cause is not proven. The latest 500 Apache log lines include 12 PHP fatals, 2 `ParallelError` entries, and 1 SQLSTATE; these entries mention the separate fleet app, not the Laravel public site, so do not assume they caused the 522. Investigate the fleet errors and keep monitoring public and origin timings.
- Current PageSpeed mobile report (11 Dec, 2:13 PM Colombo): field Core Web Vitals still fail (LCP 3.9 s, INP 269 ms, CLS 0, TTFB 2.4 s); Lighthouse score 65, lab LCP 5.3 s, TBT 400 ms, and page weight 2.8 MB. The LCP item is the hero slide image; its resource starts 1.22 s after navigation and takes 0.90 s to load. The network tree shows a 5.5 s popup API request and two `/cart/get` requests; Lighthouse estimates 1.05 s from render-blocking requests, 325 KiB from image delivery, 340 KiB unused JavaScript, and 139 KiB unused CSS. Desktop field CWV also fail (LCP 3.4 s, INP 130 ms, CLS 0); desktop Lighthouse score is 87.
- The low-priority popup request change is in production code because `b257bd7f` is an ancestor of the confirmed production checkout `f3e30f89`. A separate change shares and refreshes the cart-summary request between the header, homepage cart, floating cart, and checkout removal flow; the PSI report showed two identical `/cart/get` requests. It is committed and pushed as `c13a226f`, but is not deployed because production remains at `f3e30f89`. Do not claim a gain until the same mobile PageSpeed view is repeated after a manual release. The hero image discovery delay, render-blocking CSS, large unused JavaScript/CSS, and Cloudflare-facing timeouts remain open.

## Booking event delivery recheck (2026-12-11)

- Re-read the shared production checkout view in the local Git worktree: it sends one `booking_confirmed` Google event only when the generic `google_analytics_booking_events` switch is on and a full or advance payment is present. The event contains only booking record ID, amount actually paid, and currency. The layout provides a `gtag` queue when GTM is enabled, and the published Casons GTM Google Tag uses the same GA4 ID (`G-YWKH0ZTT2T`).
- Read-only GTM review found no separately published booking/purchase event tag. Do not add one without proof it is needed; a second route could count a booking twice. Google documents that Google tags process on-page `gtag()` commands and that the event command sends events to connected destinations.
- Current GA4 Realtime showed active Casons site users and current `page_view`, `form_start`, and `form_submit` events, but no `booking_confirmed` event during this check. DebugView had no debug device, and the old Tag Assistant session was disconnected. This confirms current site traffic reaches GA4, but no real paid booking occurred in the observed window, so paid booking delivery remains unproven.
- The Casons website setting was already confirmed true in a read-only production database check after the user's approval. No code, server, database, or GTM changes were made in this follow-up. Final proof must come from the next genuine paid/advance-paid booking; do not create a production test payment.
- Source: [Google tag management](https://support.google.com/tagmanager/answer/12329709?hl=en) and [Configure Google products and send event data](https://developers.google.com/tag-platform/gtagjs/configure).

## Manual release workflow alignment (2026-12-11)

- The shared repository had one GitHub Actions workflow that ran automatically on pushes and pull requests and built two Docker images. This conflicts with the user's instruction to use manual Git pulls and no CI/Docker jobs.
- Disabled the workflow in GitHub before sharing code; it reported `disabled_manually`, and there were no running jobs. Removed the workflow file in commit `8d63d952` and pushed it to `main`. GitHub now lists no active workflows and the push created no new workflow run. Production server files were not changed or pulled.

## Live response and release state recheck (2026-12-11)

- The live homepage returned `200`, canonical `https://casons.lk/`, ten `srcset` attributes, and no visible raw Blade/PHP snippet. This checks the homepage only.
- A fresh request set returned `200` for both `/` and `/inquiry` through Cloudflare and directly to the origin; no 522 occurred in these four checks. Compressed HTML timings were: homepage Cloudflare TTFB 2.83 s / total 3.69 s (49.5 KB); homepage origin TTFB 2.11 s / total 2.22 s (49.9 KB); inquiry Cloudflare TTFB 1.11 s / total 1.31 s; inquiry origin TTFB 0.70 s / total 0.92 s. One uncompressed homepage request was much slower (4.53 s TTFB / 13.08 s total), so repeat measurements are needed. This points to a slow homepage response; it does not identify the cause.
- Read-only SSH reports the production Laravel checkout at `f3e30f89`. It includes the earlier Artisan helper, popup-priority, and responsive-image commits. Main is at `f39d2bde`, including the shared cart-request and public-media cache fixes; neither has been pulled into production, consistent with keeping them for review. The repository's only GitHub Actions workflow is disabled and removed from main; no job is running.
- Next: investigate the homepage route's server timing without caching user-specific HTML, then repeat PageSpeed after any approved manual release. No source, database, or server change was made during this check.

## Public media cache bypass fix (2026-12-11)

- A live hero image response returned `Cache-Control: public, max-age=31536000` but also set session cookies, so Cloudflare reported `cf-cache-status: BYPASS`. The dynamic homepage itself is `no-cache, private` and sets session cookies; keep that HTML uncached because it can contain per-visitor state.
- The generic `/resources/{path}` route serves both public media and signed private files. The controller already checks public path/type and still requires a valid signature for private files. Updated only this route to skip browser cookie, session, CSRF, and session-error middleware; the remaining web security middleware and controller checks stay in place. This allows public media's existing cache policy to reach Cloudflare without changing its lifetime or making private files public.
- Local `php -l routes/web.php` and `git diff --check` pass. No tests were run. The shared change is pushed to `main` as `f39d2bde` but is not deployed; production remains at `f3e30f89`. After a manual pull, verify public media no longer sends `Set-Cookie`, Cloudflare changes from `BYPASS` to `MISS` then `HIT`, and signed private media remains `no-store` and rejects unsigned requests. Then repeat the same mobile PageSpeed check; no speed gain is claimed yet.

## Live SEO and cache spot check (2026-12-11)

- Read-only production-origin checks confirm the sitemap returns `200`, lists 69 URLs, uses only `https://casons.lk/`, and does not list `/tours`.
- HTTP apex, HTTP www, and HTTPS www each return a `301` to `https://casons.lk/`.
- The origin returns `200` for a public responsive hero image with a one-year public cache header, but it still sets browser session cookies. This confirms the shared middleware fix in `f39d2bde` has not reached production yet; the Cloudflare cache result remains unverified. No cookie values are recorded here.
- From this check, requests to the sitemap and a media URL through Cloudflare did not complete within the short timeout, and `dev.casons.lk` did not respond within eight seconds. The origin sitemap is healthy, so these timeouts alone do not prove an origin or DNS failure. Repeat checks from another network and inspect Cloudflare's edge/origin health before changing DNS or cache rules.
- A low-concurrency check of all 69 sitemap pages against the production origin returned `200` for every URL and found no absolute `www.casons.lk`, `dev.casons.lk`, or `cdnv3.casons.lk` URLs in the returned HTML. It did not crawl off-sitemap URLs or links created later by scripts, CSS, or CMS data.
- Read-only Cloudflare dashboard review: the zone is on Full encryption mode (not Full Strict); Always Use HTTPS and TLS 1.3 are on; minimum TLS is still 1.0. The active managed Universal certificate covers apex and wildcard hosts and expires 16 Jan 2027; a managed backup is issued through 16 Feb 2027. The zone has four active cache rules, all bypassing cache for Reverb paths; there are no Cache Response Rules. The apex, `www`, `dev`, `fleet`, `cdnv3`, and `cndv2` records point to the same origin IP and are proxied. Email MX records remain DNS-only. No Cloudflare settings or DNS records were changed.
- Raised Cloudflare's minimum TLS version from 1.0 to 1.2 and reloaded the settings page to confirm the saved value. Always Use HTTPS and TLS 1.3 remain on. This can block very old clients that only support TLS 1.0/1.1; watch customer access logs for compatibility reports.
- Suggested Cloudflare follow-up: validate the origin certificate for every proxied host before switching Full to Full Strict; raise minimum TLS from 1.0 to 1.2 after considering old-client support; review HSTS before enabling it; and confirm whether `dev`, `cdnv3`, and `cndv2` are still needed before changing their records. Keep dynamic HTML uncached. After the shared public-media cookie fix is manually released, check for no `Set-Cookie` and Cloudflare cache HITs on public media.
- No source, database, or server files were changed. Production remains on `f3e30f89`; local `main` remains ahead and is for review until the user requests a manual pull.

## Production 500 response recheck (2026-12-11)

- Read-only analysis of the Casons virtual-host access log for the latest 24 hours found 95 HTTP 500 responses across 28,589 requests. The largest route groups were `/` (41), `/contact` (5), and `/vehicle/proton-saga` (3); the remaining responses were spread across other paths. 80 requests did not have a common bot/crawler marker in their user-agent, so this cannot be dismissed as crawler-only traffic.
- The 500s came in short bursts: 71 between 13:00–13:59 UTC on 10 Dec and 21 between 04:00–04:59 UTC on 11 Dec. This is a server-side availability issue to investigate, not proof that current requests are failing continuously.
- The Casons Apache virtual-host error log has no PHP fatal in the latest 24-hour window. The shared Apache error log has three PHP fatal entries containing `Spatie\Async\Output\ParallelError`, but they are not tied to the Casons virtual host and do not establish a Casons public-site cause. The PHP-FPM log has no recent entries.
- The application is configured to send Laravel logs to Loki (`LOG_CHANNEL=stack`, `LOG_STACK=loki_backend`). The signed-in browser opened Grafana's Casons backend log stream and showed 102 current warnings over 15 minutes. Expanding to 24 hours or a 15-minute historical incident range caused `Failed to fetch` / `Plugin failed to load`; the standard Explore page also failed to load. A direct read query using the app's Loki credential returned HTTP 403, as that credential is configured for log delivery. So the missing item is working historical log query or an error-log export, not another browser sign-in.
- Do not change PHP-FPM limits, cache rules, or application code based only on these counts. Ask the Grafana/Loki administrator to restore historical log queries or export the Laravel error entries around 10 Dec 13:40–13:55 UTC and 11 Dec 04:00–04:45 UTC, with personal data and secrets removed. Use the exception type and route to choose the fix.
- No server source, application setting, database row, or Cloudflare configuration was changed during this check. Production remains at `f3e30f89`.

## Cloudflare TLS status confirmed (2026-12-12)

- Read-only dashboard check confirms the minimum visitor TLS version is **TLS 1.2**. The earlier notes showing TLS 1.0 predate the saved setting; references to still needing to raise it are outdated.
- The zone-wide SSL mode is **Full**, and one active Configuration Rule, `Full strict for Casons web hosts`, applies Strict validation to `casons.lk`, `www.casons.lk`, `dev.casons.lk`, `dash.casons.lk`, and `fleet.casons.lk`. Keep the zone-wide default unchanged until the legacy media hosts and their origin paths are reviewed.
- The universal edge certificate remains Active for `*.casons.lk` and `casons.lk` through 16 Jan 2027. Its managed backup is issued through 16 Feb 2027. Always Use HTTPS and TLS 1.3 are on.
- No Cloudflare settings or DNS records were changed during this recheck.

## Search Console trend recheck (2026-12-12)

- Read-only Search Console checks: the sitemap `https://casons.lk/sitemap.xml` was last read 10 Dec, has Success status, and reports 69 discovered pages. The Page indexing report is still dated 7 Dec, with 233 indexed and 525 not indexed URLs; its 12 reasons include redirects and canonical choices, so the 525 count is not a list of 525 faults.
- The mobile Core Web Vitals report was last updated 10 Dec: 2 poor URLs (1 group), 11 needing improvement, and 0 good. It lists 9 LCP URL groups over 2.5 seconds, 7 INP URL groups over 200 ms, 4 CLS URL groups over 0.1, and one poor CLS group over 0.25. Its example is `https://www.casons.lk/vehicle/lexus-rx-350` (group population 2, CLS 0.26). Validation started 10 Dec and is still within Google's stated 28-day window. Check the live apex page and its layout before changing code; field data is a rolling period and the example is the old `www` URL.
- Search performance data was updated about 2.5 hours before this check. Last 28 days versus the previous 28 days: clicks fell from 2.52k to 1.89k (about 25% down), impressions from 83.2k to 62.5k (about 25% down), CTR stayed around 3%, and average position changed from 7.3 to 7.9 (worse). This shows lower recent visibility, but does not prove a code or redirect change caused it.
- The apex homepage was nearly flat: 615 clicks versus 594 and 18,958 impressions versus 18,870. Search Console still records clicks to `https://www.casons.lk/` (481 versus 603) and `http://www.casons.lk/` (69 in the latest period); the live redirects were already verified, so these counts alone do not show that the duplicate hosts still serve a 200 response.
- The Tuk-Tuk page `https://www.casons.lk/vehicle/tuk-tuk-three-wheel-` fell from 212 to 64 clicks and from 6.72k to 2.31k impressions; average position improved slightly from 7.0 to 6.8. At the time of the check it returned 404. The `/services/self-drive-rental` page fell from 94 to 42 clicks and from 4,099 to 1,910 impressions; it redirects to `/self-drive` and returns 200. The Search Console CLS example for the Lexus RX page also returned 404 at the time of the check. The sitemap has no current Lexus or Tuk-Tuk vehicle-detail URL, but `/fleet` returns 200. The reported `/vehicle-fleet/cars` URL also returned 404 after host consolidation.
- At the time of this Search Console check, the old vehicle URLs had no exact replacement in the sitemap, so no redirect was applied without approval. A 404 for a removed vehicle with no replacement can be intentional; the old CLS sample is not proof of a current layout shift.
- No indexing validation request was started. See the approved redirect update below for the later live setting change.

## Search Console structured-data follow-up (2026-12-12)

- The supplied screenshots show two separate Search Console enhancement reports: **Review snippets** and **Unparsable structured data**. The Review snippets report says an item is missing all of `offers`, `review`, and `aggregateRating`. This is a Google rich-result eligibility error; it does not by itself mean that the page is missing customer-facing content.
- Treat the two reports separately. First export the affected page URLs and Google’s full error text from each report. Then inspect the page’s rendered JSON-LD and identify the exact markup block. The screenshots alone do not show which page or JSON-LD block caused either report.
- For a real rental price, add `offers` only when the displayed price is accurate, current, and matches the booking terms. Add review markup only for genuine vehicle-specific reviews that are visible on that page and have a real source and count. Do not invent ratings, review totals, or prices to clear the warning. If a vehicle page has no eligible offer or reviews, remove its `Product` markup or use suitable non-product `Service` markup; do not promise a Google star result.
- Check JSON-LD syntax and required fields on every affected URL, including markup created from customer settings and database content. Encode JSON safely so quotes or script-like text in saved content cannot break the JSON-LD block. Validate corrected URLs with Google’s Rich Results Test and URL Inspection, then request validation in Search Console and monitor the report after Google recrawls.
- Vehicle reviews hosted on the site can help customers compare vehicles if Casons collects and displays real, moderated feedback with clear review dates and consent. This is a separate product feature and is not a shortcut to Google review stars. Decide its moderation, consent, and storage rules before building it; no fake or imported review scores.

## Approved vehicle redirects saved (2026-12-12)

- With Casons' approval, added `/vehicle/tuk-tuk-three-wheel-`, `/vehicle/lexus-rx-350`, and `/vehicle-fleet/cars` to the existing website setting `Legacy URL Redirects (JSON)`, all pointing to the live `/fleet` page.
- Kept all previous redirect mappings unchanged. The shared setting and redirect middleware are already part of the production release; no client-specific source change, server file edit, database command, or new deployment was needed.
- Saved the setting in Casons' admin website settings and verified the public Tuk-Tuk, Lexus, and vehicle-category URLs each land on `https://casons.lk/fleet`.
- The redirect change affects visitor destinations. Check Search Console again after Google recrawls these URLs; this will not show as an immediate recovery in clicks or impressions.
- Follow-up live checks also confirm `/privacy-policy` → `/company/privacy-policy`, `/terms-and-conditions` → `/company/terms-and-conditions`, `/contact-us` → `/contact`, `/self-drive-rental` → `/self-drive`, `/ride_now` → the homepage booking section, and `/tours` → `/things-to-do` all finish at HTTP 200. Two first attempts hit transient network resets/DNS failure; retries returned 200.

## Booking event tracking follow-up (2026-12-12)

- The Casons website setting `google_analytics_booking_events` is on, GA4 is routed through GTM, and the GTM base Google tag uses the same GA4 measurement ID as the website.
- The checkout success page was changed in shared code so GTM mode pushes a standard `booking_confirmed` data-layer event with transaction ID, paid value, and currency. Direct GA4 mode continues using `gtag('event', ...)`. This remains setting-driven and does not add Casons-specific behavior.
- Production code remains unchanged until the user performs the agreed manual Git fast-forward. The isolated release branch is committed and pushed for review.
- To avoid pulling the unrelated changes on `main`, made and pushed branch `casons-booking-tracking` from the exact recorded production commit `f3e30f89`. The branch started with `e4d48f62` for checkout tracking, then received `f139e10c` for the confirmed Spatie class-name fault below. It now contains two commits and changes two shared-code files.
- GTM's isolated `Casons Booking Event` workspace was published as Version 5; see the follow-up section below. The five unrelated changes in the Casons Default Workspace were not included.
- Google guidance supports sending events from a GTM container using a GA4 Event tag and matching trigger. [GTM event setup guide](https://support.google.com/tagmanager/answer/13034206)

## Booking tracking published (2026-12-11)

- Created a separate GTM workspace named `Casons Booking Event`; it did not include the five pending changes in the Default Workspace.
- Added three data layer variables for `transaction_id`, `value`, and `currency`; added a Custom Event trigger for `booking_confirmed`; and added a GA4 Event tag using Casons' existing Google tag and measurement ID `G-YWKH0ZTT2T`.
- Reviewed the five workspace changes and published them as GTM Version 5, `Casons booking confirmation tracking`. The version detail shows the new event tag and trigger as live.
- The event will not fire until the shared code branch `casons-booking-tracking` is released to Casons. The branch contains checkout event commit `e4d48f62` and the later gate-pass fix `f139e10c`, both based on the recorded production commit `f3e30f89`. Do not pull unrelated `main` changes as part of this release.
- A current homepage HTML check found no visible raw Blade/PHP snippet, no direct GA4 measurement ID, and no direct `gtag.js` reference. It includes the GTM container bootstrap and its noscript reference. GTM Version 5 contains one base Google tag. This checks the static page and GTM setup; after the manual code release, use Tag Assistant/Network and GA4 to confirm one booking event end to end.
- After the manual code release, use Tag Assistant preview to confirm one event fires with the three expected fields. Then verify the event in GA4 Realtime/DebugView after a genuine paid booking; do not create a test payment.
- One server 500 cause was identified in the read-only check below and fixed in the isolated code branch. Historical Laravel logs or a sanitized Grafana/Loki export are still needed to explain the other 500 bursts.

## Read-only server and redirect recheck (2026-12-11)

- SSH read-only check confirms production `/opt/bitnami/apache/htdocs/casons-public` is on `main` at `f3e30f89`. The only working-tree entries are five pre-existing backup files; no server source file was changed. `APP_DEBUG` is not set to `true`.
- The retained Casons access log contains 495 HTTP 500 responses from 7–11 Dec (8, 88, 262, 115, and 22 per day). This is an Apache count, not proof that all 495 were customer failures. The latest Casons virtual-host error log contains one PHP fatal from 7 Dec; the shared Apache error log also contains other projects' errors and must not be treated as Casons evidence.
- The confirmed Casons fatal is a return-type mismatch in `VehicleGatePassEvent::getActivitylogOptions()`: the model refers to the removed `Spatie\\Activitylog\\LogOptions` class while the shared base model and locked package 5.0.0 use `Spatie\\Activitylog\\Support\\LogOptions`. Fixed this generically in `app/Models/Vehicle/VehicleGatePassEvent.php`, commit `f139e10c` on `casons-booking-tracking`. This addresses that specific gate-pass fatal; it does not explain the later 500s.
- Rechecked apex, HTTP/WWW host variants, legal/contact/self-drive links, booking/tours links, and the three approved fleet redirects. Each tested URL ends at HTTP 200 on the apex canonical host. The sitemap still begins with apex URLs.
- Checked common secret-file probes by status only: `/.env` and `/vendor/.env` return 404; `/app/.env` returns a short 500 response. The live Apache vhost sends `/app` and `/apps` to the Reverb service on port 8080, so this probe appears to reach the WebSocket service; no response body or secret was read. Recommend blocking the exact `/app/.env` request at Cloudflare or the Apache vhost to stop the probe from creating an origin 500. No Cloudflare rule was changed.
- The broader 500 bursts still need historical Laravel logs or the promised sanitized Grafana/Loki export with time, exception type, and route. Keep the changes local/in Git and do not edit production source directly.
- For the manual release, first confirm the server checkout is still at `f3e30f89` and preserve its five backup files. Then fetch `casons-booking-tracking` and use `git merge --ff-only origin/casons-booking-tracking`; stop if the current commit or tracked working tree differs. This advances only the two reviewed commits, not `main`.

## Cloudflare probe rule and approved fleet redirects (2026-12-11)

- The approved `/vehicle/tuk-tuk-three-wheel-`, `/vehicle/lexus-rx-350`, and `/vehicle-fleet/cars` redirects each finish at `https://casons.lk/fleet` with HTTP 200.
- Added an active Cloudflare custom rule named `Block exposed Reverb env probe`, matching only `http.request.uri.path eq "/app/.env"` and using the Block action. Cloudflare estimated 60 matching requests in the previous 30 days, under 0.1% of total traffic. A live request now receives Cloudflare's block page; the homepage still loads normally. The rule prevents this exact probe from reaching the Reverb proxy and does not expose or read a response body.
- This addresses only the `/app/.env` scanner hits. It does not identify the cause of the other 500 responses; continue to wait for the sanitized Grafana/Loki export.

## Manual source release verified (2026-12-11)

- After checking that production was still on `main` at `f3e30f89`, with a clean tracked tree and only the five known backup files untracked, fast-forwarded the server checkout to `f139e10c` from the reviewed `casons-booking-tracking` Git branch. No production source was edited by hand and no database migration was needed.
- Ran `bash scripts/artisan.sh optimize:clear`; all Laravel config, cache, compiled, event, route, and view caches cleared successfully. The wrapper selected the app's PHP version; it does not need the executable bit because it is called through Bash.
- Verified the production checkout is at `f139e10c`, tracked files remain clean, and the homepage, legal/contact/self-drive pages, approved vehicle redirects, booking shortcut, and Things to Do redirect all finish at HTTP 200.
- The production checkout used the local branch name `main` while the release branch was fast-forwarded into it. GitHub `main` remains a separate line of work; do not pull `origin/main` into production until the current release is integrated and reviewed. For the next hotfix in this release line, precheck the checkout and pull only `origin/casons-booking-tracking` with fast-forward-only.
- After this code release, verify the paid booking event with Tag Manager Preview and GA4 from a genuine paid booking. Do not create a test charge. The remaining 500 bursts still need the sanitized Grafana/Loki export.
- The generic Spatie v5 type fix is also on pushed shared-code review branch `fix/shared-spatie-v5-options` at `02f6fd79`, based on current GitHub `main`. It changes only the shared model and has not been merged into `main` yet.
