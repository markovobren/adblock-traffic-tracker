# AdBlock Traffic Tracker

A WordPress plugin that tracks human visitors and AdBlock usage locally, with midnight-to-midnight daily rollovers, previous-day summaries, cumulative counters, IP exclusions, and configurable daily email reports.

## Features
- **IP Address Detection:** Supports Cloudflare (`HTTP_CF_CONNECTING_IP`), `X-Forwarded-For`, and `REMOTE_ADDR` with validation.
- **Human Traffic Filtering:** Filters out admin users, AJAX/cron/feed/robots/trackback requests, prefetch/preview requests, excluded IP addresses, and known bots/crawlers/headless clients.
- **AdBlock Detection:** Detects likely AdBlock usage among human visitors via a short `350ms` AJAX check after page load.
- **Daily Rollover & Cumulative Tracking:** Tracks **Midnight to now**, **Previous day**, and **Cumulative records** for both sessions and pageviews (total, AdBlock, No Block, and blocked %).
- **Configurable Email Reports:** Toggle automatic daily reports ON/OFF, set the daily send time (server time), override the recipient address, and trigger **Send report now**.
- **Dashboard Controls:** Includes **Refresh stats**, dismissible dashboard notices with URL cleanup (`history.replaceState`), `RESET`-confirmed counter resets, and IP exclusion management (preserved across resets).
- **Clean Uninstall:** Removes plugin options and scheduled cron hooks via `uninstall.php`.
- **Upgrade Compatibility:** Preserves `adblock_excluded_ips` and performs a one-time migration of legacy v2.1.0 cumulative counters.

## Installation
1. Download `adblock-traffic-tracker-3.0.1.zip` from the [Releases](https://github.com/markovobren/adblock-traffic-tracker/releases) page and upload it in **WordPress Admin -> Plugins -> Add New -> Upload Plugin**.
2. Activate **AdBlock Traffic Tracker** in **WordPress Admin -> Plugins**.
3. Open **Dashboard** (`wp-admin/index.php`) and locate the **AdBlock Traffic Statistics** widget.

## Notes
- Append `?no_stats=1` to the URL to ignore tracking for the current browser tab session during testing.
- WP-Cron scheduling depends on site traffic unless triggered by a real system cron job.
- Full-page caching and CDN caching may affect server-side filtering, while `admin-ajax.php` handles client-side reporting.

## Changelog

### 3.0.2
- Switched pageview reporting to `navigator.sendBeacon` (with `XMLHttpRequest` fallback) and lowered the initial delay to `250ms` so fast navigations do not drop pageviews.
- Added `pageshow` (`event.persisted`) handling to count BFcache (Back/Forward) page restorations as pageviews.
- Added a short transient lock in `handle_ajax_log()` to reduce lost increments during concurrent requests.

### 3.0.1
- Added dismissible `notice-dismiss` close button to dashboard notices with `att_notice` URL cleanup via `history.replaceState` after render.
- Hardened the automatic daily email guard so reports are skipped and the cron hook is cleared when automatic daily reports are disabled.
- Relaxed human-visitor eligibility checks (removed strict `Accept`/`Accept-Language` blocking and the interaction-gate delay) and shifted AdBlock detection to a short `350ms` AJAX check so real visits are recorded reliably.

### 3.0.0
- Added stricter human traffic verification, midnight-to-now/previous-day/cumulative tracking, configurable daily email reports, refresh/reset actions, and `uninstall.php`.
- Preserved IP exclusions (`adblock_excluded_ips`) and added one-time migration of legacy v2.1.0 cumulative counters.

### 2.1.0
- Previous baseline with `sessionStorage` tab sessions, IP exclusions, dashboard widget, and daily email reports.

## License
GPL v2 or later. See `LICENSE`.

## Author
[Obren Markov](https://sitedevelopment4you.com/)
