# Casons SEO Fix Plan

**Updated:** 9 December 2026
**Rule:** Do not edit or upload application code directly on a live server. Make code changes in the local Git project, review them, and release them through the normal Git deployment process.

## Why this plan exists

The SEO report is a snapshot from 8 December 2026. Some items have already changed. Check the live site again before making a change.

The product is used by Casons, TheTaxi, and customers in other countries. Shared code must work from each customer's settings. Do not put a Casons domain, tracking ID, page text, legal text, or business details into shared code.

## Current check

| Item | Current result |
| --- | --- |
| Main website address | All four main address versions reach `https://casons.lk`. `http://www.casons.lk` takes two redirects and should be reduced to one. |
| Staging site | `dev.casons.lk` returns 410. Three key service pages checked no longer link to it. |
| Old legal/contact/self-drive links | Privacy, terms, contact, and self-drive links reach working pages. |
| Sitemap | 68 links use the main HTTPS address. The broken `/tours` page is no longer listed. |
| Shared SEO and tracking changes | The shared SEO template uses each site's configured address. Optional GA4-through-Tag-Manager support defaults off. These changes are in the server checkout at the reported commit; verify the live page and each customer's settings. |
| Shared security and speed changes | Per-site CSP report-only support, a smaller default Theme 04 footer image, delayed Maps loading on location-field focus, and one-year caching for versioned CSS/JavaScript are in the server checkout at the reported commit. Browser and booking checks are still needed. |
| Shared customer-isolation changes | CORS and Sanctum use each installation's `APP_URL` and `PORTAL_URL`, with optional per-site extra hosts. Shared source no longer lists TheTaxi, Casons, or Casons staging domains. New corporate accounts no longer inherit a TheTaxi notification address. |
| Shared admin-seeder safety | The optional admin seeder has no Casons email or fixed password. It only creates an account when that installation supplies a valid email and a password of at least 16 characters. Existing admin accounts are not changed. |
| Shared code release | Local Git, GitHub `origin`, and the Casons server all report commit `1dca9738` (`feat: update environment configuration and enhance admin seeder safety`). This commit is live on the Casons server. Do not describe these code changes as local-only anymore. |
| Casons portal setting | `PORTAL_URL=https://dash.casons.lk` is set on the server, and Laravel reports that effective value. A dated `.env` backup was made before the change. No application source was edited directly on the server. |
| Live CORS check | The API preflight allows `https://dash.casons.lk`; it does not return an allow-origin header for `https://dev.casons.lk` or `https://thetaxi.lk`. Laravel's live CORS and Sanctum settings contain Casons hosts and localhost only. |
| Server PHP | Casons runs PHP 8.5 through its web service. The default command-line `php` is PHP 8.3 and fails the app's PHP requirement; use `php8.5 artisan` for server checks. |
| Old pages | `/ride_now` and `/tours` still return 404. The owner must choose where they should go. |
| Speed | The homepage still says `no-cache, private`; Cloudflare reports `DYNAMIC`. Do not cache all pages until booking and form sessions are safe. |
| Tracking | The page loads a direct Google tag and Google Tag Manager. Check the Tag Manager account to confirm whether both send the same page view. |
| Security headers | The homepage check did not show the expected security headers. |
| Old images | The report found 5 missing files and incorrect file types for many files on `cdnv3`. Check them before changing or closing that media host. |

These are spot checks, not a new full-site crawl. The report counted 38 broken URLs before the recent fixes. Re-crawl before treating that old number as current.

## Work plan

### Step 0 — Keep Git and production in sync

- The CMS link cleanup was uploaded directly to the server in the previous work session, before this Git-only rule was given. A read-only SHA-256 check on 9 December confirmed the live file exactly matches the local Git file. Do not make another direct code upload. On 9 December the local Git, GitHub `origin`, and server checkout reached the same commit; do not treat matching commit IDs alone as proof that every page works.
- Keep the report files unchanged. This plan is the new working copy in the project.

**Done when:** the local Git version and the live version are known and the release record is clear.

### Step 1 — Finish urgent website fixes

**Shared code, changed locally:**

- Keep page links, canonical tags, and sitemap addresses based on each site’s configured address. The shared change is in the server checkout; check it against Casons, TheTaxi, and a test customer.
- Make the sitemap list only published pages that should appear in search.
- Make shared templates avoid broken links and repeated page headings where possible.
- Keep client-specific redirects out of shared code. The app already reads each site's `WEBSITE_LEGACY_REDIRECTS` value from its environment file and redirects only old page requests to approved internal paths. Set the value for Casons only after the owner chooses destinations; refresh Laravel's cached config if enabled, then check the final 301 links. No database change is needed for these redirects.
- Before release, check Casons' `APP_URL` and `PORTAL_URL` match its real website and portal hosts. The app adds both to its CORS and Sanctum lists. Put any extra front-end hosts in `CORS_ALLOWED_ORIGINS` and `SANCTUM_STATEFUL_DOMAINS`, and remove old staging hosts from the live environment.

**Casons settings and content:**

- Decide whether `/ride_now` and `/tours` should be restored or sent to a useful page. Add approved targets in Casons' `WEBSITE_LEGACY_REDIRECTS`; keep these values in that site's environment settings, not shared source code.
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
- Check server response time, PHP worker health, database load, backups, and logs before changing shared server limits.
- Fix image file types in the separate S3/CDN storage. Keep working image links until replacements are ready.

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

## What is still unknown

- A new full crawl has not been run since the fixes.
- Search Console, Bing, and analytics account results were not in the report pack.
- Every `cdnv3` image and every outside link has not been checked live.
- A real booking or payment has not been completed as part of these checks.
- A previous database migration may have filled corporate booking notification lists with `info@thetaxi.lk`. Review those existing rows separately for each customer before changing them; no database rows were changed here.
- Check whether an old bootstrap admin account exists on each live database and reset or remove it through the approved admin process. The seeder is now safe for new setup, but it does not change existing accounts. An attempted read-only check of the Casons admin account did not complete; its status is still unknown.
- Older seed migrations also contain TheTaxi message text and a Casons admin email. Do not edit those past migrations or rewrite live data blindly. Check each installation's migration history and saved settings first; if values are wrong, use a reviewed forward-only fix for the affected customer data.

Run a new full crawl and mobile speed check after each release. Compare search clicks, enquiries, calls, WhatsApp clicks, and completed bookings over the next 30, 60, and 90 days. These are measures to watch, not guaranteed growth figures.
