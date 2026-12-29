# AdBlock Traffic Tracker

A WordPress plugin that tracks verified human visitors and AdBlock usage locally, with midnight-to-midnight daily rollovers, previous-day summaries, cumulative counters, IP exclusions, and configurable daily email reports.

## Features

- **Stricter Human Verification:** Combines server-side checks (`GET`, no feeds/robots/AJAX/cron, `Accept` & `Accept-Language`, expanded AI/SEO/headless bot blocklist, IP exclusions) with client-side checks (`navigator.webdriver`, viewport/screen sanity, and real user interaction before logging).
- **Daily Rollover & Cumulative Tracking:** Tracks **Midnight to now**, **Previous day**, and **Cumulative records** for both sessions and pageviews (total, AdBlock, No Block, and blocked %).
- **Configurable Email Reports:** Toggle automatic daily reports ON/OFF, set the daily send time (server time), override the recipient address, and trigger **Send report now**.
- **Dashboard Controls:** Includes **Refresh stats**, **Reset counters** (requires typing `RESET` + confirmation), and **Excluded IP addresses** (preserved across resets).
- **Upgrade Compatibility:** Preserves `adblock_excluded_ips` and performs a one-time migration of legacy v2.1.0 cumulative counters when upgrading.

## Installation

1. Upload or clone the repository into `wp-content/plugins/adblock-traffic-tracker/`.
2. Activate **AdBlock Traffic Tracker** in WordPress **Plugins**.
3. Open **Dashboard** and locate the **AdBlock Traffic Statistics** widget.

## Notes

- Use `?no_stats=1` in the URL to ignore tracking for the current browser tab session during testing.
- WP-Cron relies on site traffic unless triggered by a real system cron job.

## Changelog

### 3.0.0
- Added stricter human traffic verification (server-side `GET`/header/bot checks + client-side `navigator.webdriver`, viewport checks, and user interaction gate before logging).
- Added midnight-to-now, previous-day rollover, and cumulative tracking for sessions and pageviews.
- Added configurable daily email reports (ON/OFF, send time, recipient override, and manual **Send report now**).
- Added **Refresh stats**, `RESET`-confirmed counter reset, and `uninstall.php` cleanup.
- Preserved IP exclusions (`adblock_excluded_ips`) and added one-time migration of legacy v2.1.0 cumulative counters.

### 2.1.0
- Previous baseline with `sessionStorage` tab sessions, IP exclusions, dashboard widget, and daily email reports.

## License

GPL v2 or later — see [LICENSE](LICENSE).

## Author

[Obren Markov](https://sitedevelopment4you.com/)
