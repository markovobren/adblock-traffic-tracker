<?php
/**
 * Plugin Name:       AdBlock Traffic Tracker
 * Plugin URI:        https://github.com/markovobren/adblock-traffic-tracker
 * Description:       A lightweight WordPress plugin that tracks unique sessions and pageviews for human visitors, traditional bots, and AI crawlers separately, detects AdBlock usage, and sends automated daily traffic reports.
 * Version:           3.1.0
 * Author:            Obren Markov
 * Author URI:        https://github.com/markovobren
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       adblock-traffic-tracker
 * Domain Path:       /languages
 */

if (!defined('ABSPATH')) {
    return;
}

final class Traffic_Adblock_Statistics {

    const CRON = 'my_adblock_daily_email_event';

    const OPTIONS = array(
        'adblock_session_total',
        'adblock_session_blocked',
        'adblock_pv_total',
        'adblock_pv_blocked',
        'adblock_normal_bot_sessions',
        'adblock_normal_bot_pv',
        'adblock_ai_bot_sessions',
        'adblock_ai_bot_pv'
    );

    // ==========================================
    // 1. INITIALIZATION
    // ==========================================

    public static function init() {

        add_action('init', array(__CLASS__, 'schedule'));

        add_action(
            self::CRON,
            array(__CLASS__, 'automatic_report')
        );

        add_action(
            'template_redirect',
            array(__CLASS__, 'bot_pageview'),
            1
        );

        add_action(
            'wp_footer',
            array(__CLASS__, 'visitor_script')
        );

        add_action(
            'wp_ajax_log_adblock_stats',
            array(__CLASS__, 'visitor_log')
        );

        add_action(
            'wp_ajax_nopriv_log_adblock_stats',
            array(__CLASS__, 'visitor_log')
        );

        add_action(
            'wp_dashboard_setup',
            array(__CLASS__, 'dashboard')
        );

        add_action(
            'admin_post_traffic_adblock_settings',
            array(__CLASS__, 'settings')
        );
    }

    // ==========================================
    // 2. AUTOMATIC EMAIL SCHEDULING
    // ==========================================

    public static function schedule() {

        if (!get_option('adblock_auto_email_enabled', 1)) {

            if (wp_next_scheduled(self::CRON)) {
                wp_clear_scheduled_hook(self::CRON);
            }

            return;
        }

        if (!wp_next_scheduled(self::CRON)) {

            wp_schedule_event(
                time() + DAY_IN_SECONDS,
                'daily',
                self::CRON
            );
        }
    }

    // ==========================================
    // 3. IP ADDRESS DETECTION
    // ==========================================

    private static function ip() {

        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            return $_SERVER['HTTP_CF_CONNECTING_IP'];
        }

        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {

            $parts = explode(
                ',',
                $_SERVER['HTTP_X_FORWARDED_FOR']
            );

            return trim($parts[0]);
        }

        return isset($_SERVER['REMOTE_ADDR'])
            ? $_SERVER['REMOTE_ADDR']
            : '';
    }

    // ==========================================
    // 4. EXCLUDED IP ADDRESSES
    // ==========================================

    private static function excluded() {

        $ips = get_option(
            'adblock_excluded_ips',
            array()
        );

        return current_user_can('manage_options')
            || (
                is_array($ips)
                && in_array(self::ip(), $ips, true)
            );
    }

    // ==========================================
    // 5. TRAFFIC CLASSIFICATION
    // ==========================================

    private static function traffic_type() {

        $ua = strtolower(
            isset($_SERVER['HTTP_USER_AGENT'])
                ? $_SERVER['HTTP_USER_AGENT']
                : ''
        );

        // AI crawlers

        $ai = array(
            'gptbot',
            'chatgpt-user',
            'oai-searchbot',
            'claudebot',
            'claude-user',
            'claude-searchbot',
            'anthropic-ai',
            'perplexitybot',
            'perplexity-user',
            'google-extended',
            'googleother',
            'google-cloudvertexbot',
            'bytespider',
            'amazonbot',
            'applebot-extended',
            'meta-externalagent',
            'meta-externalfetcher',
            'facebookbot',
            'cohere-ai',
            'cohere-training-data-crawler',
            'ai2bot',
            'allenai',
            'diffbot',
            'timpibot',
            'omgili',
            'img2dataset',
            'ccbot',
            'duckassistbot',
            'youbot',
            'petalbot',
            'kagibot',
            'mistralai-user',
            'cursor',
            'genspark',
            'manus'
        );

        foreach ($ai as $token) {

            if (strpos($ua, $token) !== false) {
                return 'ai';
            }
        }

        // Traditional bots and automated clients

        $bots = array(
            'bot',
            'crawl',
            'spider',
            'slurp',
            'mediapartners',
            'lighthouse',
            'facebookexternalhit',
            'whatsapp',
            'bingpreview',
            'headlesschrome',
            'puppeteer',
            'selenium',
            'python-requests',
            'python-urllib',
            'curl/',
            'wget/',
            'go-http-client',
            'axios/',
            'node-fetch',
            'httpclient'
        );

        if ($ua === '') {
            return 'bot';
        }

        foreach ($bots as $token) {

            if (strpos($ua, $token) !== false) {
                return 'bot';
            }
        }

        return 'human';
    }

    // ==========================================
    // 6. COUNTER MANAGEMENT
    // ==========================================

    private static function increment($key) {

        update_option(
            $key,
            (int) get_option($key, 0) + 1,
            false
        );

        if (!get_option('adblock_stat_start_date')) {

            update_option(
                'adblock_stat_start_date',
                current_time('mysql'),
                false
            );
        }
    }

    // ==========================================
    // 7. SERVER-SIDE BOT STATISTICS
    // ==========================================

    public static function bot_pageview() {

        if (
            is_admin()
            || wp_doing_ajax()
            || wp_doing_cron()
            || is_feed()
            || is_robots()
            || is_trackback()
            || !isset($_SERVER['REQUEST_METHOD'])
            || $_SERVER['REQUEST_METHOD'] !== 'GET'
            || self::excluded()
        ) {
            return;
        }

        $type = self::traffic_type();

        if ($type === 'human') {
            return;
        }

        $prefix = $type === 'ai'
            ? 'adblock_ai_bot'
            : 'adblock_normal_bot';

        // Bot pageview

        self::increment($prefix . '_pv');

        // Estimated bot session

        $ua = isset($_SERVER['HTTP_USER_AGENT'])
            ? $_SERVER['HTTP_USER_AGENT']
            : '';

        $key = 'tab_bot_' . hash(
            'sha256',
            $type . '|' . self::ip() . '|' . $ua
        );

        if (get_transient($key) === false) {

            self::increment(
                $prefix . '_sessions'
            );
        }

        // Refresh 30-minute inactivity window

        set_transient(
            $key,
            1,
            30 * MINUTE_IN_SECONDS
        );
    }

    // ==========================================
    // 8. HUMAN VISITOR TRACKING
    // ==========================================

    public static function visitor_script() {

        if (
            self::excluded()
            || self::traffic_type() !== 'human'
        ) {
            return;
        }

        ?>

        <script>
        (function () {

            function start() {

                // Ignore tracking during test sessions

                try {

                    if (
                        new URLSearchParams(
                            location.search
                        ).get('no_stats') === '1'
                    ) {

                        sessionStorage.setItem(
                            'ignore_adblock_tracking',
                            '1'
                        );
                    }

                    if (
                        sessionStorage.getItem(
                            'ignore_adblock_tracking'
                        ) === '1'
                    ) {
                        return;
                    }

                } catch (e) {
                    return;
                }

                // AdBlock detection

                var bait = document.createElement('div');

                bait.className =
                    'pub_300x250 pub_300x250m media-ad ad-zone ad-space ad_unit';

                bait.style.cssText =
                    'width:1px;height:1px;position:absolute;left:-9999px;';

                document.body.appendChild(bait);

                setTimeout(function () {

                    var blocked =
                        !bait.offsetParent
                        || !bait.clientWidth
                        || !bait.clientHeight
                        || getComputedStyle(bait).display === 'none'
                        || getComputedStyle(bait).visibility === 'hidden';

                    bait.remove();

                    // Human session inactivity window

                    var now = Date.now();
                    var last = 0;

                    try {

                        last = Number(
                            localStorage.getItem(
                                'tab_last_activity'
                            ) || 0
                        );

                    } catch (e) {

                        try {

                            last = Number(
                                sessionStorage.getItem(
                                    'tab_last_activity'
                                ) || 0
                            );

                        } catch (ignored) {}
                    }

                    var fresh =
                        !last
                        || now - last >= 30 * 60 * 1000
                        || now < last;

                    var store = function () {

                        try {

                            localStorage.setItem(
                                'tab_last_activity',
                                String(now)
                            );

                        } catch (e) {

                            try {

                                sessionStorage.setItem(
                                    'tab_last_activity',
                                    String(now)
                                );

                            } catch (ignored) {}
                        }
                    };

                    var data = new URLSearchParams({

                        action: 'log_adblock_stats',

                        blocked: blocked ? '1' : '0',

                        is_session: fresh ? '1' : '0'
                    });

                    fetch(

                        <?php
                        echo wp_json_encode(
                            admin_url('admin-ajax.php')
                        );
                        ?>,

                        {
                            method: 'POST',
                            credentials: 'same-origin',
                            body: data,
                            keepalive: true
                        }

                    ).then(function (r) {

                        return r.json();

                    }).then(function (r) {

                        if (
                            r.success
                            && r.data
                            && r.data.counted
                        ) {
                            store();
                        }

                    }).catch(function () {});

                }, 300);
            }

            if (document.readyState === 'loading') {

                document.addEventListener(
                    'DOMContentLoaded',
                    start
                );

            } else {

                start();
            }

        })();
        </script>

        <?php
    }

    // ==========================================
    // 9. HUMAN AJAX STATISTICS
    // ==========================================

    public static function visitor_log() {

        if (
            self::excluded()
            || self::traffic_type() !== 'human'
        ) {

            wp_send_json_success(
                array('counted' => false)
            );
        }

        // Human pageviews

        self::increment('adblock_pv_total');

        if (
            isset($_POST['blocked'])
            && $_POST['blocked'] === '1'
        ) {

            self::increment(
                'adblock_pv_blocked'
            );
        }

        // Human sessions

        if (
            isset($_POST['is_session'])
            && $_POST['is_session'] === '1'
        ) {

            self::increment(
                'adblock_session_total'
            );

            if (
                isset($_POST['blocked'])
                && $_POST['blocked'] === '1'
            ) {

                self::increment(
                    'adblock_session_blocked'
                );
            }
        }

        wp_send_json_success(
            array('counted' => true)
        );
    }

    // ==========================================
    // 10. GET ALL STATISTICS
    // ==========================================

    private static function stats() {

        $s = array();

        foreach (self::OPTIONS as $key) {

            $s[$key] = (int) get_option(
                $key,
                0
            );
        }

        return $s;
    }

    // ==========================================
    // 11. AUTOMATIC EMAIL REPORT
    // ==========================================

    public static function automatic_report() {

        if (
            get_option(
                'adblock_auto_email_enabled',
                1
            )
        ) {

            self::report();
        }
    }

    // ==========================================
    // 12. EMAIL REPORT GENERATOR
    // ==========================================

    private static function report() {

        $s = self::stats();

        $pct = function ($a, $b) {

            return $b
                ? round(100 * $a / $b, 1)
                : 0;
        };

        $message = "Traffic report for "
            . get_bloginfo('name')
            . "\n";

        $message .= 'Cumulative since: '
            . (
                get_option('adblock_stat_start_date')
                ?: 'Not recorded'
            )
            . "\n\n";

        // Human visitors

        $message .= "HUMAN VISITORS\n";

        $message .= "Sessions: "
            . $s['adblock_session_total']
            . "\n";

        $message .= "Pageviews: "
            . $s['adblock_pv_total']
            . "\n";

        $message .= "AdBlock sessions: "
            . $s['adblock_session_blocked']
            . " ("
            . $pct(
                $s['adblock_session_blocked'],
                $s['adblock_session_total']
            )
            . "%)\n";

        $message .= "AdBlock pageviews: "
            . $s['adblock_pv_blocked']
            . " ("
            . $pct(
                $s['adblock_pv_blocked'],
                $s['adblock_pv_total']
            )
            . "%)\n\n";

        // Traditional bots

        $message .= "TRADITIONAL BOTS\n";

        $message .= "Sessions: "
            . $s['adblock_normal_bot_sessions']
            . "\n";

        $message .= "Pageviews: "
            . $s['adblock_normal_bot_pv']
            . "\n\n";

        // AI crawlers

        $message .= "AI CRAWLERS\n";

        $message .= "Sessions: "
            . $s['adblock_ai_bot_sessions']
            . "\n";

        $message .= "Pageviews: "
            . $s['adblock_ai_bot_pv']
            . "\n";

        return wp_mail(

            get_option('admin_email'),

            'Traffic Report - '
                . get_bloginfo('name'),

            $message
        );
    }

    // ==========================================
    // 13. DASHBOARD WIDGET
    // ==========================================

    public static function dashboard() {

        if (!current_user_can('manage_options')) {
            return;
        }
		
		// Dashboard button spacing
		echo '<style>
			#my_adblock_stats_widget .button {
				margin-bottom: 10px;
			}
		</style>';

        wp_add_dashboard_widget(

            'my_adblock_stats_widget',

            'Traffic & AdBlock Statistics',

            array(__CLASS__, 'widget')
        );
    }

    public static function widget() {

        if (!current_user_can('manage_options')) {
            return;
        }

        $s = self::stats();

        $ips = get_option(
            'adblock_excluded_ips',
            array()
        );

        if (!is_array($ips)) {
            $ips = array();
        }

        // Report status message

        if (isset($_GET['traffic_report'])) {

            $result = sanitize_key(
                wp_unslash($_GET['traffic_report'])
            );

            if ($result === 'sent') {

                echo '<div class="notice notice-success inline"><p>Report submitted to WordPress mail.</p></div>';
            }

            if ($result === 'failed') {

                echo '<div class="notice notice-error inline"><p>WordPress could not send the report.</p></div>';
            }
        }

        // Tracking start date

        echo '<p><strong>Tracking since:</strong> '
            . esc_html(
                get_option('adblock_stat_start_date')
                ?: 'Not recorded'
            )
            . '</p>';

        // Traffic statistics table

        echo '<table class="widefat striped">';

        echo '<thead><tr>';
        echo '<th>Traffic</th>';
        echo '<th>Sessions</th>';
        echo '<th>Pageviews</th>';
        echo '</tr></thead><tbody>';

        $rows = array(

            array(
                'Human',
                $s['adblock_session_total'],
                $s['adblock_pv_total']
            ),

            array(
                'Traditional bots',
                $s['adblock_normal_bot_sessions'],
                $s['adblock_normal_bot_pv']
            ),

            array(
                'AI crawlers',
                $s['adblock_ai_bot_sessions'],
                $s['adblock_ai_bot_pv']
            )
        );

        foreach ($rows as $row) {

            echo '<tr>';

            echo '<td>'
                . esc_html($row[0])
                . '</td>';

            echo '<td>'
                . esc_html(
                    number_format_i18n($row[1])
                )
                . '</td>';

            echo '<td>'
                . esc_html(
                    number_format_i18n($row[2])
                )
                . '</td>';

            echo '</tr>';
        }

        echo '</tbody></table>';

        // AdBlock percentages

        $sp = $s['adblock_session_total']
            ? round(
                100 * $s['adblock_session_blocked']
                / $s['adblock_session_total'],
                1
            )
            : 0;

        $pp = $s['adblock_pv_total']
            ? round(
                100 * $s['adblock_pv_blocked']
                / $s['adblock_pv_total'],
                1
            )
            : 0;

        echo '<p><strong>Human AdBlock sessions:</strong> '
            . esc_html(
                $s['adblock_session_blocked']
                . " ($sp%)"
            )
            . '</p>';

        echo '<p><strong>Human AdBlock pageviews:</strong> '
            . esc_html(
                $s['adblock_pv_blocked']
                . " ($pp%)"
            )
            . '</p>';

        // Email settings and actions

        echo '<hr><h3>Email Reports</h3>';

        echo '<form method="post" action="'
            . esc_url(admin_url('admin-post.php'))
            . '">';

        wp_nonce_field(
            'traffic_adblock_settings'
        );

        echo '<input type="hidden" name="action" value="traffic_adblock_settings">';

        echo '<p><label>';

        echo '<input type="checkbox" name="auto_email" value="1" '
            . checked(
                (bool) get_option(
                    'adblock_auto_email_enabled',
                    1
                ),
                true,
                false
            )
            . '> Send automatic daily emails';

        echo '</label></p>';

        echo '<button class="button" name="task" value="save">Save email setting</button> ';

        echo '<button class="button" name="task" value="report">Send report now</button> ';

        echo '<button class="button" name="task" value="reset" onclick="return confirm(\'Reset all counters?\')">Reset counters</button>';

        echo '</form>';

        // Excluded IP addresses

        echo '<hr><h3>Excluded IPs</h3>';

        echo '<p>Current IP: '
            . esc_html(self::ip())
            . '</p>';

        self::ip_form(
            'add',
            '',
            'Exclude current IP'
        );

        foreach ($ips as $ip) {

            self::ip_form(
                'remove',
                $ip,
                'Remove ' . $ip
            );
        }
    }

    // ==========================================
    // 14. IP MANAGEMENT FORMS
    // ==========================================

    private static function ip_form(
        $task,
        $ip,
        $label
    ) {

        echo '<form method="post" action="'
            . esc_url(admin_url('admin-post.php'))
            . '">';

        wp_nonce_field(
            'traffic_adblock_settings'
        );

        echo '<input type="hidden" name="action" value="traffic_adblock_settings">';

        echo '<input type="hidden" name="ip" value="'
            . esc_attr($ip)
            . '">';

        echo '<button class="button" name="task" value="'
            . esc_attr($task)
            . '">'
            . esc_html($label)
            . '</button>';

        echo '</form>';
    }

    // ==========================================
    // 15. DASHBOARD SETTINGS PROCESSING
    // ==========================================

    public static function settings() {

        if (!current_user_can('manage_options')) {
            wp_die('Access denied.');
        }

        check_admin_referer(
            'traffic_adblock_settings'
        );

        $task = isset($_POST['task'])
            ? sanitize_key(
                wp_unslash($_POST['task'])
            )
            : '';

        $redirect = admin_url('index.php');

        // Save automatic email setting

        if ($task === 'save') {

            update_option(

                'adblock_auto_email_enabled',

                isset($_POST['auto_email'])
                    ? 1
                    : 0
            );

            self::schedule();

        }

        // Send manual report

        elseif ($task === 'report') {

            $redirect = add_query_arg(

                'traffic_report',

                self::report()
                    ? 'sent'
                    : 'failed',

                $redirect
            );

        }

        // Reset all counters

        elseif ($task === 'reset') {

            foreach (self::OPTIONS as $key) {

                update_option(
                    $key,
                    0,
                    false
                );
            }

            update_option(

                'adblock_stat_start_date',

                current_time('mysql')
            );

        }

        // Manage excluded IP addresses

        elseif (
            $task === 'add'
            || $task === 'remove'
        ) {

            $ips = get_option(
                'adblock_excluded_ips',
                array()
            );

            if (!is_array($ips)) {
                $ips = array();
            }

            if (
                $task === 'add'
                && self::ip() !== ''
                && !in_array(
                    self::ip(),
                    $ips,
                    true
                )
            ) {

                $ips[] = self::ip();
            }

            if (
                $task === 'remove'
                && isset($_POST['ip'])
            ) {

                $ips = array_values(

                    array_diff(

                        $ips,

                        array(

                            sanitize_text_field(
                                wp_unslash($_POST['ip'])
                            )
                        )
                    )
                );
            }

            update_option(
                'adblock_excluded_ips',
                $ips
            );
        }

        wp_safe_redirect($redirect);

        exit;
    }

    // ==========================================
    // 16. PLUGIN DEACTIVATION
    // ==========================================

    public static function deactivate() {

        wp_clear_scheduled_hook(
            self::CRON
        );

        // Preserve statistics and excluded IP addresses.
    }
}

// ==========================================
// 17. START TRACKING
// ==========================================

Traffic_Adblock_Statistics::init();

register_deactivation_hook(
    __FILE__,
    array('Traffic_Adblock_Statistics', 'deactivate')
);
