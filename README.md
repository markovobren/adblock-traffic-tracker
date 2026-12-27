# AdBlock Traffic Tracker

A lightweight WordPress plugin that tracks human visitors, traditional bots, and AI crawlers separately. It detects AdBlock usage, records sessions and pageviews, and provides configurable daily email reports directly from the WordPress dashboard.

All statistics are stored locally in WordPress without relying on external analytics services.

## Features

- **IP Address Detection:** Supports Cloudflare and standard proxy headers.
- **Separate Traffic Tracking:** Maintains independent session and pageview counters for human visitors, traditional bots, and AI crawlers.
- **AI Crawler Detection:** Recognizes common AI crawlers, including GPTBot, OAI-SearchBot, ClaudeBot, and PerplexityBot.
- **Human Traffic Filtering:** Keeps recognized bots, logged-in administrators, and excluded IP addresses out of human visitor statistics.
- **AdBlock Detection:** Detects likely AdBlock usage among human visitors and calculates blocking percentages for sessions and pageviews.
- **AJAX-Based Human Tracking:** Uses lightweight JavaScript (`XMLHttpRequest`) and asynchronous requests to record human visitor activity.
- **Server-Side Bot Tracking:** Records traditional bot and AI crawler activity without requiring JavaScript.
- **Tab-Based Human Sessions & 30-Minute Bot Timeout:** Tracks human sessions per browser tab using `sessionStorage` (restored from v2.1.0), while bot sessions are estimated using a 30-minute inactivity window.
- **Admin Dashboard Widget:** Displays traffic breakdowns, AdBlock statistics, and session and pageview totals.
- **IP Exclusion Management:** Allows administrators to add and remove excluded IP addresses directly from the dashboard.
- **Configurable Daily Email Reports:** Enable or disable automated reports from the dashboard using the built-in WP-Cron system.
- **Manual Email Reports:** Send a report at any time, even when automatic emails are disabled.
- **Statistics Reset:** Reset all traffic counters while preserving the excluded IP list.
- **Local Data Storage:** Stores statistics in the WordPress database without external analytics services.

## Installation

1. Download the plugin ZIP or clone this repository into your `wp-content/plugins/` directory.
2. Ensure the main plugin file is located at `wp-content/plugins/adblock-traffic-tracker/adblock-traffic-tracker.php`.
3. Activate **AdBlock Traffic Tracker** from the **Plugins** menu in WordPress.
4. Open the WordPress Dashboard and locate the **Traffic & AdBlock Statistics** widget.
5. Configure automatic email reports and excluded IP addresses as needed.

## Dashboard

The dashboard widget provides access to:

- Human visitor sessions and pageviews.
- Traditional bot sessions and pageviews.
- AI crawler sessions and pageviews.
- AdBlock session and pageview counts and percentages.
- Automatic daily email settings.
- Manual report sending.
- Excluded IP address management.
- Statistics reset.

## Email Reports

Automatic daily reports are enabled by default and are sent to the WordPress administrator email address.

To disable automatic reports:

1. Open the **Traffic & AdBlock Statistics** dashboard widget.
2. Uncheck **Send automatic daily emails**.
3. Click **Save email setting**.

You can still use **Send report now** to receive a report manually.

Reports contain cumulative statistics since tracking began or the counters were last reset.

## How Tracking Works

### Human Visitors

Human traffic is tracked through JavaScript (`XMLHttpRequest`) and AJAX requests. Sessions are tracked per browser tab using `sessionStorage` (`adblock_session_checked`), matching the v2.1.0 behavior to avoid inflated counts from unrecognized automated traffic.

### Traditional Bots and AI Crawlers

Recognized crawlers are tracked server-side. Bot sessions are estimated using the IP address and User-Agent combination, with a 30-minute inactivity window via WordPress transients.

### AdBlock Detection

AdBlock detection applies only to human visitor statistics using a DOM bait element check after a 300ms delay. Traditional bots and AI crawlers have independent counters and are excluded from AdBlock percentages.

## Important Notes

- Traffic classification depends on User-Agent identification. Some automated visitors may remain unrecognized.
- Human tracking requires JavaScript and may be affected by browser restrictions or content blockers.
- Full-page caching and CDN caching may prevent server-side bot requests from reaching WordPress.
- Session counts may differ from Google Analytics because the two systems use different tracking methods and session definitions.
- WP-Cron scheduling depends on site activity, and email delivery depends on the site's mail configuration.
- Existing statistics and excluded IP addresses are preserved when upgrading from earlier versions that use the same option names.

## Updating from a PHP Snippet

If you previously used AdBlock Traffic Tracker through Code Snippets:

1. Deactivate the old PHP snippet.
2. Activate the WordPress plugin.
3. Check the dashboard to confirm that your existing statistics and excluded IP addresses are available.

Avoid running the plugin and the previous snippet simultaneously.

## Changelog

### 3.1.1

- Restored v2.1.0 `sessionStorage` and `XMLHttpRequest`-based human visitor tracking logic to prevent unrecognized bots from inflating human visit counts.
- Added additional traditional bot signatures (`twitterbot`, `telegrambot`, `yandexbot`, `duckduckbot`, `baiduspider`).
- Preserved separate traditional bot and AI crawler tracking, 30-minute bot session timeouts, dashboard widget, and email report controls.

### 3.1.0

- Added a dashboard setting to enable or disable automatic daily email reports.
- Added support for manual reports independently of automatic email settings.
- Extended recognition of common automated clients.
- Updated human session tracking to use a 30-minute inactivity window.
- Preserved separate traditional bot and AI crawler statistics.
- Added WP-Cron cleanup on plugin deactivation.
- Preserved existing counters and excluded IP addresses.

## License

This project is licensed under the **GNU General Public License v2.0 or later**.

See the [LICENSE](LICENSE) file for details.

## Author

[Obren Markov](https://sitedevelopment4you.com/)
