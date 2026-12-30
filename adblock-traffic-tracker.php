<?php
/**
 * Plugin Name:       AdBlock Traffic Tracker
 * Plugin URI:        https://github.com/markovobren/adblock-traffic-tracker
 * Description:       Tracks human visitors and AdBlock usage in WordPress with daily (midnight-to-midnight), previous-day, and cumulative reports.
 * Version:           3.0.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Obren Markov
 * Author URI:        https://sitedevelopment4you.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       adblock-traffic-tracker
 * Domain Path:       /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AdBlock_Traffic_Tracker {

    const VERSION = '3.0.2';

    const CRON_HOOK   = 'att_daily_email_report_event';
    const AJAX_ACTION = 'att_log_human_stats';

    const OPTION_DB_VERSION     = 'att_db_version';
    const OPTION_START_DATE     = 'att_stat_start_date';
    const OPTION_AUTO_EMAIL     = 'att_auto_email_enabled';
    const OPTION_EMAIL_TIME     = 'att_auto_email_time';
    const OPTION_REPORT_EMAIL   = 'att_report_email';
    const OPTION_TOTAL_STATS    = 'att_stats_total';
    const OPTION_CURRENT_DAY    = 'att_stats_current_day';
    const OPTION_LAST_DAY_STATS = 'att_stats_last_day';
    const OPTION_LAST_SENT_DAY  = 'att_last_sent_day';
    const OPTION_EXCLUDED_IPS   = 'adblock_excluded_ips';

    public static function init() {
        register_activation_hook(__FILE__, array(__CLASS__, 'activate'));
        register_deactivation_hook(__FILE__, array(__CLASS__, 'deactivate'));

        add_action('init', array(__CLASS__, 'maybe_upgrade'), 1);
        add_action('init', array(__CLASS__, 'maybe_rollover_day'), 5);
        add_action('init', array(__CLASS__, 'ensure_schedule'), 20);

        add_action(self::CRON_HOOK, array(__CLASS__, 'automatic_report'));
        add_action('wp_head', array(__CLASS__, 'inject_detector_script'), 20);

        add_action('wp_ajax_' . self::AJAX_ACTION, array(__CLASS__, 'handle_ajax_log'));
        add_action('wp_ajax_nopriv_' . self::AJAX_ACTION, array(__CLASS__, 'handle_ajax_log'));

        add_action('wp_dashboard_setup', array(__CLASS__, 'register_dashboard_widget'));
        add_action('admin_post_att_settings', array(__CLASS__, 'handle_settings'));
    }

    public static function activate() {
        self::maybe_upgrade();

        if (!get_option(self::OPTION_START_DATE)) {
            update_option(self::OPTION_START_DATE, current_time('mysql'), false);
        }

        if (get_option(self::OPTION_AUTO_EMAIL, null) === null) {
            update_option(self::OPTION_AUTO_EMAIL, 1, false);
        }

        if (!get_option(self::OPTION_EMAIL_TIME)) {
            update_option(self::OPTION_EMAIL_TIME, '00:00', false);
        }

        if (!is_array(get_option(self::OPTION_EXCLUDED_IPS, null))) {
            update_option(self::OPTION_EXCLUDED_IPS, array(), false);
        }

        if (!is_array(get_option(self::OPTION_TOTAL_STATS, null))) {
            update_option(self::OPTION_TOTAL_STATS, self::empty_counts(), false);
        }

        $today   = self::server_date_key();
        $current = get_option(self::OPTION_CURRENT_DAY, null);
        if (!is_array($current) || empty($current['date'])) {
            update_option(self::OPTION_CURRENT_DAY, array(
                'date'   => $today,
                'counts' => self::empty_counts(),
            ), false);
        }

        self::reschedule_cron();
    }

    public static function deactivate() {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    public static function maybe_upgrade() {
        $installed = (string) get_option(self::OPTION_DB_VERSION, '');
        if ($installed === self::VERSION) {
            return;
        }

        if (get_option(self::OPTION_TOTAL_STATS, null) === null) {
            $legacy_pv_total     = (int) get_option('adblock_pv_total', 0);
            $legacy_pv_blocked   = (int) get_option('adblock_pv_blocked', 0);
            $legacy_sess_total   = (int) get_option('adblock_session_total', 0);
            $legacy_sess_blocked = (int) get_option('adblock_session_blocked', 0);
            $legacy_start        = get_option('adblock_stat_start_date', '');

            if ($legacy_pv_total > 0 || $legacy_sess_total > 0) {
                $migrated = array(
                    'sessions_total'   => max($legacy_sess_total, $legacy_sess_blocked),
                    'sessions_blocked' => min($legacy_sess_blocked, max($legacy_sess_total, $legacy_sess_blocked)),
                    'pv_total'         => max($legacy_pv_total, $legacy_pv_blocked),
                    'pv_blocked'       => min($legacy_pv_blocked, max($legacy_pv_total, $legacy_pv_blocked)),
                );
                update_option(self::OPTION_TOTAL_STATS, $migrated, false);
            }

            if ($legacy_start && !get_option(self::OPTION_START_DATE)) {
                update_option(self::OPTION_START_DATE, $legacy_start, false);
            }
        }

        update_option(self::OPTION_DB_VERSION, self::VERSION, false);
    }

    private static function empty_counts() {
        return array(
            'sessions_total'   => 0,
            'sessions_blocked' => 0,
            'pv_total'         => 0,
            'pv_blocked'       => 0,
        );
    }

    private static function normalize_counts($counts) {
        $base = self::empty_counts();
        if (!is_array($counts)) {
            return $base;
        }
        foreach ($base as $k => $v) {
            $base[$k] = max(0, (int) ($counts[$k] ?? 0));
        }
        if ($base['sessions_blocked'] > $base['sessions_total']) {
            $base['sessions_total'] = $base['sessions_blocked'];
        }
        if ($base['pv_blocked'] > $base['pv_total']) {
            $base['pv_total'] = $base['pv_blocked'];
        }
        return $base;
    }

    private static function server_timezone() {
        if (function_exists('wp_timezone')) {
            return wp_timezone();
        }
        $tz_string = get_option('timezone_string');
        if ($tz_string) {
            return new DateTimeZone($tz_string);
        }
        $offset = (float) get_option('gmt_offset', 0);
        $hours  = (int) $offset;
        $mins   = (int) round(($offset - $hours) * 60);
        $sign   = $offset >= 0 ? '+' : '-';
        return new DateTimeZone(sprintf('%s%02d:%02d', $sign, abs($hours), abs($mins)));
    }

    private static function server_date_key($timestamp = null) {
        $tz = self::server_timezone();
        $dt = new DateTimeImmutable('@' . ($timestamp ?? time()));
        return $dt->setTimezone($tz)->format('Y-m-d');
    }

    private static function next_timestamp_for_time($hhmm) {
        $tz  = self::server_timezone();
        $now = new DateTimeImmutable('now', $tz);

        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', (string) $hhmm, $m)) {
            $hhmm = '00:00';
            preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $m);
        }

        $target = $now->setTime((int) $m[1], (int) $m[2], 0);
        if ($target <= $now) {
            $target = $target->modify('+1 day');
        }

        return $target->getTimestamp();
    }

    public static function ensure_schedule() {
        $enabled = (bool) get_option(self::OPTION_AUTO_EMAIL, 1);
        if (!$enabled) {
            if (wp_next_scheduled(self::CRON_HOOK)) {
                wp_clear_scheduled_hook(self::CRON_HOOK);
            }
            return;
        }

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            $time = get_option(self::OPTION_EMAIL_TIME, '00:00');
            wp_schedule_event(self::next_timestamp_for_time($time), 'daily', self::CRON_HOOK);
        }
    }

    private static function reschedule_cron() {
        wp_clear_scheduled_hook(self::CRON_HOOK);

        if (!(bool) get_option(self::OPTION_AUTO_EMAIL, 1)) {
            return;
        }

        $time = get_option(self::OPTION_EMAIL_TIME, '00:00');
        wp_schedule_event(self::next_timestamp_for_time($time), 'daily', self::CRON_HOOK);
    }

    public static function maybe_rollover_day() {
        $today   = self::server_date_key();
        $current = get_option(self::OPTION_CURRENT_DAY, null);

        if (!is_array($current) || empty($current['date'])) {
            update_option(self::OPTION_CURRENT_DAY, array(
                'date'   => $today,
                'counts' => self::empty_counts(),
            ), false);
            return;
        }

        if ($current['date'] !== $today) {
            update_option(self::OPTION_LAST_DAY_STATS, array(
                'date'   => $current['date'],
                'counts' => self::normalize_counts($current['counts'] ?? array()),
            ), false);

            update_option(self::OPTION_CURRENT_DAY, array(
                'date'   => $today,
                'counts' => self::empty_counts(),
            ), false);
        }
    }

    private static function normalize_ip($ip) {
        $ip = trim((string) $ip);
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return '';
        }
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return strtolower($ip);
        }
        $normalized = @inet_ntop($packed);
        return $normalized ? strtolower($normalized) : strtolower($ip);
    }

    private static function get_user_ip() {
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $ip = self::normalize_ip(wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP']));
            if ($ip !== '') {
                return $ip;
            }
        }

        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
            foreach ($parts as $part) {
                $ip = self::normalize_ip($part);
                if ($ip !== '') {
                    return $ip;
                }
            }
        }

        $remote = isset($_SERVER['REMOTE_ADDR']) ? wp_unslash($_SERVER['REMOTE_ADDR']) : '';
        return self::normalize_ip($remote);
    }

    private static function get_excluded_ips() {
        $ips = get_option(self::OPTION_EXCLUDED_IPS, array());
        if (!is_array($ips)) {
            return array();
        }
        $clean = array();
        $seen  = array();
        foreach ($ips as $ip) {
            $norm = self::normalize_ip($ip);
            if ($norm !== '' && !isset($seen[$norm])) {
                $seen[$norm] = true;
                $clean[]     = $norm;
            }
        }
        return $clean;
    }

    private static function passes_server_human_checks() {
        if (
            is_admin()
            || wp_doing_ajax()
            || wp_doing_cron()
            || is_feed()
            || is_robots()
            || is_trackback()
            || current_user_can('manage_options')
        ) {
            return false;
        }

        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        if ($method !== 'GET') {
            return false;
        }

        $purpose = strtolower((string) (wp_unslash($_SERVER['HTTP_PURPOSE'] ?? $_SERVER['HTTP_X_PURPOSE'] ?? $_SERVER['HTTP_SEC_PURPOSE'] ?? '')));
        if ($purpose !== '' && (strpos($purpose, 'prefetch') !== false || strpos($purpose, 'preview') !== false)) {
            return false;
        }

        $ip = self::get_user_ip();
        if ($ip !== '' && in_array($ip, self::get_excluded_ips(), true)) {
            return false;
        }

        $ua = strtolower(trim((string) (wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? ''))));
        if ($ua === '' || strlen($ua) < 12) {
            return false;
        }

        $bot_tokens = array(
            // AI / LLM crawlers & agents
            'gptbot', 'chatgpt-user', 'oai-searchbot', 'claudebot', 'claude-user',
            'claude-searchbot', 'anthropic-ai', 'perplexitybot', 'perplexity-user',
            'google-extended', 'googleother', 'google-cloudvertexbot', 'bytespider',
            'amazonbot', 'applebot-extended', 'meta-externalagent', 'meta-externalfetcher',
            'cohere-ai', 'ccbot', 'duckassistbot', 'youbot', 'petalbot', 'diffbot',
            // Search & SEO bots
            'googlebot', 'storebot-google', 'google-inspectiontool', 'bingbot',
            'bingpreview', 'yandexbot', 'duckduckbot', 'baiduspider', 'slurp',
            'applebot', 'ahrefsbot', 'semrushbot', 'mj12bot', 'dotbot',
            // Social / preview / monitoring
            'mediapartners', 'lighthouse', 'facebookexternalhit', 'facebookbot',
            'whatsapp', 'twitterbot', 'telegrambot', 'linkedinbot', 'discordbot',
            'slackbot', 'uptimerobot', 'pingdom', 'statuscake',
            // Headless & CLI clients
            'headlesschrome', 'puppeteer', 'playwright', 'selenium', 'phantomjs',
            'python-requests', 'python-urllib', 'curl/', 'wget/', 'go-http-client',
            'axios/', 'node-fetch', 'httpclient', 'scrapy', 'bot', 'crawl', 'spider',
        );

        foreach ($bot_tokens as $token) {
            if (strpos($ua, $token) !== false) {
                return false;
            }
        }

        return true;
    }

    public static function inject_detector_script() {
        if (!self::passes_server_human_checks()) {
            return;
        }

        $ajax_url = admin_url('admin-ajax.php');
        $nonce    = wp_create_nonce('att_human_nonce');
        $action   = self::AJAX_ACTION;
        ?>
        <script>
        (function() {
            if (window.location.search.indexOf('no_stats=1') !== -1) {
                try { sessionStorage.setItem('att_ignore_tracking', '1'); } catch (e) {}
            }
            try {
                if (sessionStorage.getItem('att_ignore_tracking') === '1') {
                    return;
                }
            } catch (e) {}

            if (navigator.webdriver === true) {
                return;
            }

            var endpoint = '<?php echo esc_url_raw($ajax_url); ?>';
            var actionName = '<?php echo esc_js($action); ?>';
            var nonceVal = '<?php echo esc_js($nonce); ?>';

            function detectAdBlock() {
                var bait = document.createElement('div');
                bait.className = 'pub_300x250 pub_300x250m media-ad ad-zone ad-space ad_unit textads';
                bait.style.width = '1px';
                bait.style.height = '1px';
                bait.style.position = 'absolute';
                bait.style.left = '-9999px';
                (document.body || document.documentElement).appendChild(bait);

                var blocked = false;
                if (
                    bait.offsetParent === null ||
                    bait.offsetHeight === 0 ||
                    bait.offsetLeft === 0 ||
                    bait.clientWidth === 0 ||
                    bait.clientHeight === 0
                ) {
                    blocked = true;
                }
                if (!blocked && window.getComputedStyle) {
                    var cs = window.getComputedStyle(bait, null);
                    if (cs && (cs.getPropertyValue('display') === 'none' || cs.getPropertyValue('visibility') === 'hidden')) {
                        blocked = true;
                    }
                }
                if (bait.parentNode) {
                    bait.parentNode.removeChild(bait);
                }
                return blocked;
            }

            function sendStats(forcePvOnly) {
                var isBlocked = detectAdBlock();
                var isNewSession = false;

                if (!forcePvOnly) {
                    try {
                        isNewSession = !sessionStorage.getItem('att_session_checked');
                        if (isNewSession) {
                            sessionStorage.setItem('att_session_checked', '1');
                        }
                    } catch (e) {
                        isNewSession = true;
                    }
                }

                var body = 'action=' + encodeURIComponent(actionName)
                    + '&nonce=' + encodeURIComponent(nonceVal)
                    + '&blocked=' + (isBlocked ? '1' : '0')
                    + '&is_session=' + (isNewSession ? '1' : '0');

                if (navigator.sendBeacon) {
                    var blob = new Blob([body], { type: 'application/x-www-form-urlencoded; charset=UTF-8' });
                    if (navigator.sendBeacon(endpoint, blob)) {
                        return;
                    }
                }

                var xhr = new XMLHttpRequest();
                xhr.open('POST', endpoint, true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
                xhr.send(body);
            }

            // Initial pageview + session check after brief delay for AdBlock CSS rules.
            window.setTimeout(function() {
                sendStats(false);
            }, 250);

            // Count BFcache (Back/Forward) page restorations as a new pageview of the existing session.
            window.addEventListener('pageshow', function(event) {
                if (event.persisted) {
                    window.setTimeout(function() {
                        sendStats(true);
                    }, 150);
                }
            });
        })();
        </script>
        <?php
    }

    private static function is_same_site_ajax_request() {
        $home_host = wp_parse_url(home_url(), PHP_URL_HOST);
        if (!$home_host) {
            return true;
        }
        $home_host = strtolower($home_host);

        foreach (array('HTTP_ORIGIN', 'HTTP_REFERER') as $header) {
            if (!empty($_SERVER[$header])) {
                $host = strtolower((string) wp_parse_url(wp_unslash($_SERVER[$header]), PHP_URL_HOST));
                if ($host !== '' && $host !== $home_host) {
                    return false;
                }
            }
        }
        return true;
    }

    public static function handle_ajax_log() {
        if (!self::is_same_site_ajax_request()) {
            wp_send_json_error('invalid_origin', 403);
        }

        // Do not hard-block when full-page cache serves an expired nonce; still reject forged non-empty bad tokens without Referer.
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if ($nonce !== '' && wp_verify_nonce($nonce, 'att_human_nonce') === false) {
            $referer = isset($_SERVER['HTTP_REFERER']) ? (string) wp_unslash($_SERVER['HTTP_REFERER']) : '';
            if ($referer === '') {
                wp_send_json_error('invalid_nonce', 403);
            }
        }

        if (
            wp_doing_cron()
            || current_user_can('manage_options')
        ) {
            wp_send_json_success();
        }

        $ip = self::get_user_ip();
        if ($ip !== '' && in_array($ip, self::get_excluded_ips(), true)) {
            wp_send_json_success();
        }

        $ua = strtolower(trim((string) (wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? ''))));
        if ($ua === '' || strlen($ua) < 12) {
            wp_send_json_success();
        }

        if ($ip !== '') {
            $rate_key = 'att_rl_' . md5($ip);
            $hits     = (int) get_transient($rate_key);
            if ($hits > 120) {
                wp_send_json_success();
            }
            set_transient($rate_key, $hits + 1, MINUTE_IN_SECONDS);
        }

        $is_blocked = isset($_POST['blocked']) && $_POST['blocked'] === '1';
        $is_session = isset($_POST['is_session']) && $_POST['is_session'] === '1';

        // Short transient lock to reduce lost increments on concurrent pageviews.
        $lock_key = 'att_stats_lock';
        $tries    = 0;
        while (get_transient($lock_key) && $tries < 5) {
            usleep(50000);
            $tries++;
        }
        set_transient($lock_key, 1, 2);

        try {
            self::maybe_rollover_day();

            if (!get_option(self::OPTION_START_DATE)) {
                update_option(self::OPTION_START_DATE, current_time('mysql'), false);
            }

            $total   = self::normalize_counts(get_option(self::OPTION_TOTAL_STATS, self::empty_counts()));
            $current = get_option(self::OPTION_CURRENT_DAY, array(
                'date'   => self::server_date_key(),
                'counts' => self::empty_counts(),
            ));
            $cur_counts = self::normalize_counts($current['counts'] ?? array());

            $total['pv_total']      += 1;
            $cur_counts['pv_total'] += 1;
            if ($is_blocked) {
                $total['pv_blocked']      += 1;
                $cur_counts['pv_blocked'] += 1;
            }

            if ($is_session) {
                $total['sessions_total']      += 1;
                $cur_counts['sessions_total'] += 1;
                if ($is_blocked) {
                    $total['sessions_blocked']      += 1;
                    $cur_counts['sessions_blocked'] += 1;
                }
            }

            update_option(self::OPTION_TOTAL_STATS, $total, false);
            update_option(self::OPTION_CURRENT_DAY, array(
                'date'   => $current['date'] ?? self::server_date_key(),
                'counts' => $cur_counts,
            ), false);
        } finally {
            delete_transient($lock_key);
        }

        wp_send_json_success();
    }

    private static function report_recipient() {
        $custom = (string) get_option(self::OPTION_REPORT_EMAIL, '');
        if ($custom !== '' && is_email($custom)) {
            return $custom;
        }
        return (string) get_option('admin_email');
    }

    private static function get_last_completed_day_payload() {
        self::maybe_rollover_day();
        $today = self::server_date_key();
        $last  = get_option(self::OPTION_LAST_DAY_STATS, null);

        if (is_array($last) && !empty($last['date']) && $last['date'] !== $today) {
            return array(
                'date'   => $last['date'],
                'counts' => self::normalize_counts($last['counts'] ?? array()),
            );
        }

        $current = get_option(self::OPTION_CURRENT_DAY, array(
            'date'   => $today,
            'counts' => self::empty_counts(),
        ));

        return array(
            'date'   => ($current['date'] ?? $today) . ' (in progress)',
            'counts' => self::normalize_counts($current['counts'] ?? array()),
        );
    }

    private static function format_counts_lines($counts) {
        $c      = self::normalize_counts($counts);
        $s_pct  = $c['sessions_total'] > 0 ? round(($c['sessions_blocked'] / $c['sessions_total']) * 100, 1) : 0;
        $pv_pct = $c['pv_total'] > 0 ? round(($c['pv_blocked'] / $c['pv_total']) * 100, 1) : 0;

        $lines = array(
            sprintf('  - Sessions: %d total, %d AdBlock (%.1f%%), %d No AdBlock',
                $c['sessions_total'],
                $c['sessions_blocked'],
                $s_pct,
                max(0, $c['sessions_total'] - $c['sessions_blocked'])
            ),
            sprintf('  - Pageviews: %d total, %d AdBlock (%.1f%%), %d No AdBlock',
                $c['pv_total'],
                $c['pv_blocked'],
                $pv_pct,
                max(0, $c['pv_total'] - $c['pv_blocked'])
            ),
        );

        return implode("\n", $lines);
    }

    private static function send_report_email($mode = 'manual') {
        if ($mode === 'auto' && !(bool) get_option(self::OPTION_AUTO_EMAIL, 1)) {
            return false;
        }

        $start_date = get_option(self::OPTION_START_DATE) ?: 'Not recorded';
        $sent_at    = wp_date('Y-m-d H:i:s T', time(), self::server_timezone());
        $recipient  = self::report_recipient();
        $total      = self::normalize_counts(get_option(self::OPTION_TOTAL_STATS, self::empty_counts()));
        $current    = get_option(self::OPTION_CURRENT_DAY, array(
            'date'   => self::server_date_key(),
            'counts' => self::empty_counts(),
        ));
        $last_day   = self::get_last_completed_day_payload();

        $body  = "AdBlock Traffic Report - " . get_bloginfo('name') . "\n";
        $body .= "Report type: " . ($mode === 'auto' ? 'Automatic daily report' : 'Manual report') . "\n";
        $body .= "Tracking started: " . $start_date . "\n";
        $body .= "Sent at: " . $sent_at . "\n\n";

        $body .= "FROM MIDNIGHT TO NOW (" . ($current['date'] ?? self::server_date_key()) . ", server time)\n";
        $body .= self::format_counts_lines($current['counts'] ?? self::empty_counts()) . "\n\n";

        $body .= "PREVIOUS DAY (" . $last_day['date'] . ", server midnight-to-midnight)\n";
        $body .= self::format_counts_lines($last_day['counts']) . "\n\n";

        $body .= "CUMULATIVE RECORDS (from start to now)\n";
        $body .= self::format_counts_lines($total) . "\n";

        $sent = wp_mail(
            $recipient,
            'AdBlock Traffic Report - ' . get_bloginfo('name'),
            $body
        );

        if ($sent) {
            update_option(self::OPTION_LAST_SENT_DAY, self::server_date_key(), false);
        }

        return $sent;
    }

    public static function automatic_report() {
        if (!(bool) get_option(self::OPTION_AUTO_EMAIL, 1)) {
            wp_clear_scheduled_hook(self::CRON_HOOK);
            return;
        }
        self::send_report_email('auto');
    }

    public static function register_dashboard_widget() {
        if (!current_user_can('manage_options')) {
            return;
        }

        wp_add_dashboard_widget(
            'att_dashboard_widget',
            'AdBlock Traffic Statistics',
            array(__CLASS__, 'render_dashboard_widget')
        );
    }

    public static function render_dashboard_widget() {
        if (!current_user_can('manage_options')) {
            return;
        }

        self::maybe_rollover_day();

        $start_date   = get_option(self::OPTION_START_DATE) ?: 'Not recorded';
        $auto_email   = (bool) get_option(self::OPTION_AUTO_EMAIL, 1);
        $email_time   = (string) get_option(self::OPTION_EMAIL_TIME, '00:00');
        $admin_email  = (string) get_option('admin_email');
        $report_email = (string) get_option(self::OPTION_REPORT_EMAIL, '');
        $active_email = self::report_recipient();

        $current_ip             = self::get_user_ip();
        $excluded_ips           = self::get_excluded_ips();
        $is_current_ip_excluded = ($current_ip !== '' && in_array($current_ip, $excluded_ips, true));

        $total    = self::normalize_counts(get_option(self::OPTION_TOTAL_STATS, self::empty_counts()));
        $current  = get_option(self::OPTION_CURRENT_DAY, array(
            'date'   => self::server_date_key(),
            'counts' => self::empty_counts(),
        ));
        $last_day = self::get_last_completed_day_payload();

        if (isset($_GET['att_notice'])) {
            $notice = sanitize_key(wp_unslash($_GET['att_notice']));
            $map = array(
                'refreshed'       => array('notice-info', 'Statistics refreshed.'),
                'sent'            => array('notice-success', 'Report email sent.'),
                'failed'          => array('notice-error', 'Could not send report email.'),
                'saved'           => array('notice-success', 'Email settings saved.'),
                'invalid_email'   => array('notice-error', 'Invalid report email address; previous setting kept.'),
                'ip_added'        => array('notice-success', 'IP address added to excluded list.'),
                'ip_removed'      => array('notice-info', 'IP address removed from excluded list.'),
                'invalid_ip'      => array('notice-error', 'Invalid IP address.'),
                'reset_done'      => array('notice-success', 'All AdBlock counters have been reset.'),
                'reset_cancelled' => array('notice-warning', 'Reset cancelled: type RESET to confirm.'),
            );
            if (isset($map[$notice])) {
                printf(
                    '<div id="att-admin-notice" class="notice %s inline is-dismissible"><p>%s</p><button type="button" class="notice-dismiss" aria-label="Dismiss this notice"><span class="screen-reader-text">Dismiss this notice.</span></button></div>',
                    esc_attr($map[$notice][0]),
                    esc_html($map[$notice][1])
                );
                echo '<script>(function(){if(window.history&&window.history.replaceState){var u=new URL(window.location.href);u.searchParams.delete("att_notice");window.history.replaceState({},document.title,u.toString());}var el=document.getElementById("att-admin-notice");if(el){var btn=el.querySelector(".notice-dismiss");if(btn){btn.addEventListener("click",function(){el.remove();});}}})();</script>';
            }
        }

        echo '<p><strong>Tracking started:</strong> ' . esc_html($start_date) . '</p>';
        echo '<p><strong>Server timezone:</strong> ' . esc_html(self::server_timezone()->getName()) . '</p>';

        self::render_stats_table(
            'Midnight to now (' . esc_html($current['date'] ?? self::server_date_key()) . ', server time)',
            $current['counts'] ?? self::empty_counts()
        );

        self::render_stats_table(
            'Previous day (' . esc_html($last_day['date']) . ', midnight to midnight)',
            $last_day['counts']
        );

        self::render_stats_table(
            'Cumulative records (since start)',
            $total
        );

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('att_settings_action');
        echo '<input type="hidden" name="action" value="att_settings">';

        echo '<p><button type="submit" class="button" name="task" value="refresh">Refresh stats</button></p>';

        echo '<hr><h4>Email Reports</h4>';

        echo '<p><label>';
        echo '<input type="checkbox" name="auto_email" value="1" ' . checked($auto_email, true, false) . '> ';
        echo 'Enable automatic daily email reports';
        echo '</label></p>';

        echo '<p><label for="att_email_time">Daily send time (server time): </label>';
        echo '<input type="time" id="att_email_time" name="email_time" value="' . esc_attr($email_time) . '">';
        echo '</p>';

        echo '<p><label for="att_report_email">Report email address: </label><br>';
        echo '<input type="email" id="att_report_email" name="report_email" value="' . esc_attr($report_email) . '" placeholder="' . esc_attr($admin_email) . '" class="regular-text"><br>';
        echo '<span class="description">Leave empty to use admin email (' . esc_html($admin_email) . '). Active recipient: ' . esc_html($active_email) . '</span>';
        echo '</p>';

        echo '<p>';
        echo '<button type="submit" class="button button-primary" name="task" value="save">Save settings</button> ';
        echo '<button type="submit" class="button" name="task" value="send_now">Send report now</button>';
        echo '</p>';

        echo '<hr><h4>Reset Counters</h4>';
        echo '<p><label for="att_confirm_reset">Type <strong>RESET</strong> to confirm wiping all counters:</label><br>';
        echo '<input type="text" id="att_confirm_reset" name="confirm_reset" placeholder="RESET" autocomplete="off"> ';
        echo '<button type="submit" class="button" name="task" value="reset" onclick="return confirm(\'Reset ALL daily and cumulative AdBlock counters?\');">Reset counters</button>';
        echo '</p>';

        echo '</form>';

        echo '<hr><h4>Excluded IP Addresses</h4>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-bottom:8px;">';
        wp_nonce_field('att_settings_action');
        echo '<input type="hidden" name="action" value="att_settings">';
        echo '<p>Your current IP: <code>' . esc_html($current_ip ?: 'N/A') . '</code> ';
        if ($is_current_ip_excluded) {
            echo '<span style="color:#008a20;font-weight:600;">&#10003; Excluded</span>';
        } elseif ($current_ip !== '') {
            echo '<button type="submit" class="button button-small" name="task" value="exclude_current_ip">Exclude my IP</button>';
        }
        echo '</p>';
        echo '<p>';
        echo '<input type="text" name="custom_ip" placeholder="e.g. 203.0.113.10" class="regular-text" style="max-width:200px;"> ';
        echo '<button type="submit" class="button button-small" name="task" value="add_ip">Add IP</button>';
        echo '</p>';
        echo '</form>';

        if (!empty($excluded_ips)) {
            echo '<ul style="margin:0;padding:0;list-style:none;">';
            foreach ($excluded_ips as $ip) {
                echo '<li style="display:flex;justify-content:space-between;align-items:center;padding:3px 6px;border:1px solid #dcdcde;margin-bottom:4px;background:#fff;">';
                echo '<code>' . esc_html($ip) . '</code>';
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:0;">';
                wp_nonce_field('att_settings_action');
                echo '<input type="hidden" name="action" value="att_settings">';
                echo '<input type="hidden" name="task" value="remove_ip">';
                echo '<input type="hidden" name="remove_ip" value="' . esc_attr($ip) . '">';
                echo '<button type="submit" class="button-link" style="color:#d63638;text-decoration:none;" onclick="return confirm(\'Remove this IP address?\');">Remove</button>';
                echo '</form>';
                echo '</li>';
            }
            echo '</ul>';
        }
    }

    private static function render_stats_table($title, $counts) {
        $c      = self::normalize_counts($counts);
        $s_no   = max(0, $c['sessions_total'] - $c['sessions_blocked']);
        $pv_no  = max(0, $c['pv_total'] - $c['pv_blocked']);
        $s_pct  = $c['sessions_total'] > 0 ? round(($c['sessions_blocked'] / $c['sessions_total']) * 100, 1) : 0;
        $pv_pct = $c['pv_total'] > 0 ? round(($c['pv_blocked'] / $c['pv_total']) * 100, 1) : 0;

        echo '<h4>' . $title . '</h4>';
        echo '<table class="widefat striped" style="margin-bottom:12px;">';
        echo '<thead><tr><th>Metric</th><th>Total</th><th>AdBlock</th><th>No Block</th><th>Blocked %</th></tr></thead><tbody>';

        echo '<tr>';
        echo '<td>Sessions</td>';
        echo '<td>' . esc_html(number_format_i18n($c['sessions_total'])) . '</td>';
        echo '<td>' . esc_html(number_format_i18n($c['sessions_blocked'])) . '</td>';
        echo '<td>' . esc_html(number_format_i18n($s_no)) . '</td>';
        echo '<td>' . esc_html(number_format_i18n($s_pct, 1)) . '%</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<td>Pageviews</td>';
        echo '<td>' . esc_html(number_format_i18n($c['pv_total'])) . '</td>';
        echo '<td>' . esc_html(number_format_i18n($c['pv_blocked'])) . '</td>';
        echo '<td>' . esc_html(number_format_i18n($pv_no)) . '</td>';
        echo '<td>' . esc_html(number_format_i18n($pv_pct, 1)) . '%</td>';
        echo '</tr>';

        echo '</tbody></table>';
    }

    public static function handle_settings() {
        if (!current_user_can('manage_options')) {
            wp_die('Access denied.');
        }

        check_admin_referer('att_settings_action');

        $task     = isset($_POST['task']) ? sanitize_key(wp_unslash($_POST['task'])) : '';
        $redirect = admin_url('index.php');
        $notice   = 'saved';

        if ($task === 'refresh') {
            self::maybe_rollover_day();
            self::ensure_schedule();
            $notice = 'refreshed';
        } elseif ($task === 'save') {
            $enabled  = isset($_POST['auto_email']) ? 1 : 0;
            $raw_time = isset($_POST['email_time']) ? sanitize_text_field(wp_unslash($_POST['email_time'])) : '00:00';
            if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $raw_time)) {
                $raw_time = '00:00';
            }

            $raw_email = isset($_POST['report_email']) ? sanitize_email(wp_unslash($_POST['report_email'])) : '';
            $email_ok  = true;

            if ($raw_email === '') {
                delete_option(self::OPTION_REPORT_EMAIL);
            } elseif (is_email($raw_email)) {
                update_option(self::OPTION_REPORT_EMAIL, $raw_email, false);
            } else {
                $email_ok = false;
            }

            update_option(self::OPTION_AUTO_EMAIL, $enabled, false);
            update_option(self::OPTION_EMAIL_TIME, $raw_time, false);
            self::reschedule_cron();

            $notice = $email_ok ? 'saved' : 'invalid_email';
        } elseif ($task === 'send_now') {
            $notice = self::send_report_email('manual') ? 'sent' : 'failed';
        } elseif ($task === 'exclude_current_ip') {
            $ip = self::get_user_ip();
            if ($ip !== '') {
                $ips   = self::get_excluded_ips();
                $ips[] = $ip;
                update_option(self::OPTION_EXCLUDED_IPS, array_values(array_unique($ips)), false);
                $notice = 'ip_added';
            } else {
                $notice = 'invalid_ip';
            }
        } elseif ($task === 'add_ip') {
            $raw_ip = self::normalize_ip($_POST['custom_ip'] ?? '');
            if ($raw_ip !== '') {
                $ips   = self::get_excluded_ips();
                $ips[] = $raw_ip;
                update_option(self::OPTION_EXCLUDED_IPS, array_values(array_unique($ips)), false);
                $notice = 'ip_added';
            } else {
                $notice = 'invalid_ip';
            }
        } elseif ($task === 'remove_ip') {
            $target = self::normalize_ip($_POST['remove_ip'] ?? '');
            $ips    = array();
            foreach (self::get_excluded_ips() as $existing_ip) {
                if (self::normalize_ip($existing_ip) !== $target) {
                    $ips[] = $existing_ip;
                }
            }
            update_option(self::OPTION_EXCLUDED_IPS, array_values(array_unique($ips)), false);
            $notice = 'ip_removed';
        } elseif ($task === 'reset') {
            $confirm = isset($_POST['confirm_reset']) ? trim(wp_unslash($_POST['confirm_reset'])) : '';
            if ($confirm !== 'RESET') {
                $notice = 'reset_cancelled';
            } else {
                $today = self::server_date_key();
                update_option(self::OPTION_TOTAL_STATS, self::empty_counts(), false);
                update_option(self::OPTION_CURRENT_DAY, array(
                    'date'   => $today,
                    'counts' => self::empty_counts(),
                ), false);
                delete_option(self::OPTION_LAST_DAY_STATS);
                update_option(self::OPTION_START_DATE, current_time('mysql'), false);
                $notice = 'reset_done';
            }
        }

        wp_safe_redirect(add_query_arg('att_notice', $notice, $redirect));
        exit;
    }
}

AdBlock_Traffic_Tracker::init();
