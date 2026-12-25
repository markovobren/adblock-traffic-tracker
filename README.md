# AdBlock Traffic Tracker

A lightweight, high-performance WordPress plugin that detects AdBlock usage, tracks unique sessions and pageviews, and generates automated daily traffic reports. It independently tracks human visitors, traditional bots, and AI crawlers without relying on external third-party services.

## Features

- **Reliable IP Detection:** Supports Cloudflare and standard proxy headers.
- **Separate Traffic Tracking:** Tracks unique sessions and pageviews for human visitors, traditional bots, and AI crawlers independently.
- **AI Crawler Detection:** Recognizes popular AI crawlers such as GPTBot, OAI-SearchBot, ClaudeBot, and PerplexityBot.
- **Accurate Human Statistics:** Excludes recognized bots and logged-in administrators from human visitor and AdBlock statistics.
- **AdBlock Detection:** Detects AdBlock usage among human visitors and calculates blocking percentages for sessions and pageviews.
- **AJAX-Based Human Tracking:** Asynchronously tracks human sessions and pageviews using lightweight JavaScript.
- **Server-Side Bot Tracking:** Records bot sessions and pageviews without requiring JavaScript.
- **Admin Dashboard Widget:** Displays traffic breakdowns, AdBlock percentages, and combined statistics directly in the WordPress dashboard.
- **IP Exclusion Management:** Easily add and remove excluded IP addresses to keep internal traffic out of statistics.
- **Automated Daily Reports:** Uses built-in WP-Cron to send detailed traffic reports to the site administrator via email.
- **Statistics Management:** Reset all traffic counters while preserving the excluded IP list.
- **Privacy-Friendly:** Stores statistics locally in WordPress without external analytics services.

## Installation

1. Download the ZIP file of this repository or clone it into your `/wp-content/plugins/` directory.
2. Ensure the main plugin file is placed in a folder named `adblock-traffic-tracker`.
3. Activate the plugin through the **Plugins** menu in your WordPress administration panel.
4. Check your WordPress Dashboard to view real-time AdBlock statistics.

## License

This project is licensed under the GPL v2 or later - see the [LICENSE](LICENSE) file for details.
