# AdBlock Traffic Tracker

A lightweight WordPress plugin that tracks human visitors. It detects AdBlock usage, records sessions and pageviews, and provides configurable daily email reports.

All statistics are stored locally in WordPress without relying on external analytics services.

## Features

- **IP Address Detection:** Supports Cloudflare and standard proxy headers.
- **Human Traffic Filtering:** Keeps recognized bots, logged-in administrators, and excluded IP addresses out of human visitor statistics.
- **AdBlock Detection:** Detects likely AdBlock usage among human visitors and calculates blocking percentages for sessions and pageviews.
- **AJAX-Based Human Tracking:** Uses lightweight JavaScript (`XMLHttpRequest`) and asynchronous requests to record human visitor activity.
- **IP Exclusion Management:** Allows administrators to add and remove excluded IP addresses directly from the dashboard.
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
- AdBlock session and pageview counts and percentages.
- Automatic daily email settings.
- Excluded IP address management.
- Statistics reset.

## Email Reports

Automatic daily reports are enabled by default and are sent to the WordPress administrator email address.

Reports contain cumulative statistics since tracking began or the counters were last reset.

## How Tracking Works

### Human Visitors

Human traffic is tracked through JavaScript (`XMLHttpRequest`) and AJAX requests. Sessions are tracked per browser tab using `sessionStorage` (`adblock_session_checked`), matching the v2.1.0 behavior to avoid inflated counts from unrecognized automated traffic.

## Important Notes

- Traffic classification depends on User-Agent identification. Some automated visitors may remain unrecognized.
- Human tracking requires JavaScript and may be affected by browser restrictions or content blockers.
- Full-page caching and CDN caching may prevent server-side bot requests from reaching WordPress.
- Session counts may differ from Google Analytics because the two systems use different tracking methods and session definitions.
- WP-Cron scheduling depends on site activity, and email delivery depends on the site's mail configuration.
- Existing statistics and excluded IP addresses are preserved when upgrading from earlier versions that use the same option names.

## License

This project is licensed under the **GNU General Public License v2.0 or later**.

See the [LICENSE](LICENSE) file for details.

## Author

[Obren Markov](https://sitedevelopment4you.com/)
