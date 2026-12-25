<?php
/**
 * Plugin Name:       AdBlock Traffic Tracker
 * Plugin URI:        https://github.com/markovobren/adblock-traffic-tracker
 * Description:       A lightweight WordPress plugin that tracks unique sessions and pageviews for human visitors, traditional bots, and AI crawlers separately, detects AdBlock usage, and sends automated daily traffic reports.
 * Version:           3.0.0
 * Author:            Obren Markov
 * Author URI:        https://github.com/markovobren
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       adblock-traffic-tracker
 * Domain Path:       /languages
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ==========================================
// 0. HELPERS
// ==========================================

function my_get_user_ip() {
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        return $_SERVER['HTTP_CF_CONNECTING_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip_list = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($ip_list[0]);
    }

    return isset($_SERVER['REMOTE_ADDR'])
        ? $_SERVER['REMOTE_ADDR']
        : '';
}


// Check excluded IP addresses
function my_adblock_ip_excluded() {
    $blocked_ips = get_option('adblock_excluded_ips', array());

    return is_array($blocked_ips)
        && in_array(my_get_user_ip(), $blocked_ips);
}


// Classify traffic:
// human   = regular visitor
// bot     = traditional crawler / automated client
// ai_bot  = AI crawler / AI assistant
function my_get_traffic_type() {

    $ua = isset($_SERVER['HTTP_USER_AGENT'])
        ? strtolower($_SERVER['HTTP_USER_AGENT'])
        : '';

    // AI bots must be checked FIRST
    $ai_bots = array(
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

    foreach ($ai_bots as $bot) {
        if (strpos($ua, $bot) !== false) {
            return 'ai_bot';
        }
    }

    // Traditional bots and automated clients
    $normal_bots = array(
        'bot',
        'crawl',
        'slurp',
        'spider',
        'mediapartners',
        'lighthouse',
        'facebookexternalhit',
        'whatsapp',
        'twitterbot',
        'telegrambot',
        'bingpreview',
        'headlesschrome',
        'puppeteer',
        'selenium',
        'yandexbot',
        'duckduckbot',
        'baiduspider'
    );

    // Preserve original behavior for missing User-Agent
    if ($ua === '') {
        return 'bot';
    }

    foreach ($normal_bots as $bot) {
        if (strpos($ua, $bot) !== false) {
            return 'bot';
        }
    }

    return 'human';
}


// Compatibility with existing function
function my_is_bot() {
    return my_get_traffic_type() !== 'human';
}


// Initialize measurement date
function my_adblock_init_date() {
    if (!get_option('adblock_stat_start_date')) {
        update_option('adblock_stat_start_date', current_time('mysql'));
    }
}


// Increment a stored counter
function my_adblock_increment($option, $amount = 1) {
    $value = (int) get_option($option, 0);
    update_option($option, $value + $amount);
}


// ==========================================
// 1. SERVER-SIDE BOT TRACKING
// ==========================================

// Track bots on front-end page requests
add_action('template_redirect', 'my_log_bot_traffic', 1);

function my_log_bot_traffic() {

    // Exclude administrative and non-page requests
    if (
        is_admin() ||
        wp_doing_ajax() ||
        wp_doing_cron() ||
        is_feed() ||
        is_robots() ||
        is_trackback() ||
        (defined('REST_REQUEST') && REST_REQUEST)
    ) {
        return;
    }

    // Count only GET requests
    if (
        !isset($_SERVER['REQUEST_METHOD']) ||
        $_SERVER['REQUEST_METHOD'] !== 'GET'
    ) {
        return;
    }

    // Preserve admin exclusion
    if (current_user_can('manage_options')) {
        return;
    }

    // Preserve excluded IP functionality
    if (my_adblock_ip_excluded()) {
        return;
    }

    $type = my_get_traffic_type();

    // Only bots are processed here
    if ($type === 'human') {
        return;
    }

    my_adblock_init_date();

    // Separate counters for traditional and AI bots
    $prefix = ($type === 'ai_bot')
        ? 'adblock_ai_bot'
        : 'adblock_normal_bot';

    // Every qualifying request = one pageview
    my_adblock_increment($prefix . '_pv');

    // Session identifier based on IP and User-Agent
    // Only a hashed identifier is stored in the transient
    $ip = my_get_user_ip();

    $ua = isset($_SERVER['HTTP_USER_AGENT'])
        ? $_SERVER['HTTP_USER_AGENT']
        : '';

    $session_key = 'my_bot_sess_' . md5(
        $type . '|' . $ip . '|' . $ua
    );

    // A new session starts after 30 minutes of inactivity
    if (get_transient($session_key) === false) {
        my_adblock_increment($prefix . '_sessions');
    }

    // Refresh inactivity timer on every request
    set_transient(
        $session_key,
        1,
        30 * MINUTE_IN_SECONDS
    );
}


// ==========================================
// 2. HUMAN ADBLOCK DETECTOR
// ==========================================

add_action('wp_head', 'my_adblock_detector_script');

function my_adblock_detector_script() {

    // Bots never receive the tracking script
    if (my_is_bot()) {
        return;
    }

    // Exclude logged-in administrators
    if (current_user_can('manage_options')) {
        return;
    }

    // Exclude listed IP addresses
    if (my_adblock_ip_excluded()) {
        return;
    }

    ?>

    <script>
    (function() {

        // Preserve the existing no_stats test parameter
        if (window.location.search.indexOf('no_stats=1') !== -1) {
            sessionStorage.setItem('ignore_adblock_tracking', '1');
        }

        if (sessionStorage.getItem('ignore_adblock_tracking') === '1') {
            return;
        }

        function detectAdBlock() {

            var bait = document.createElement('div');

            bait.className =
                'pub_300x250 pub_300x250m media-ad ad-zone ad-space ad_unit';

            bait.style.width = '1px';
            bait.style.height = '1px';
            bait.style.position = 'absolute';
            bait.style.left = '-9999px';

            document.body.appendChild(bait);

            window.setTimeout(function() {

                var isBlocked = false;

                if (
                    bait.offsetParent === null ||
                    bait.offsetHeight === 0 ||
                    bait.offsetLeft === 0 ||
                    bait.clientWidth === 0 ||
                    bait.clientHeight === 0
                ) {
                    isBlocked = true;
                }

                if (window.getComputedStyle !== undefined) {

                    var baitStyle = window.getComputedStyle(bait, null);

                    if (
                        baitStyle &&
                        (
                            baitStyle.getPropertyValue('display') === 'none' ||
                            baitStyle.getPropertyValue('visibility') === 'hidden'
                        )
                    ) {
                        isBlocked = true;
                    }
                }

                if (bait.parentNode) {
                    bait.parentNode.removeChild(bait);
                }

                var isNewSession = !sessionStorage.getItem(
                    'adblock_session_checked'
                );

                if (isNewSession) {
                    sessionStorage.setItem('adblock_session_checked', '1');
                }

                var xhr = new XMLHttpRequest();

                xhr.open(
                    'POST',
                    <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,
                    true
                );

                xhr.setRequestHeader(
                    'Content-Type',
                    'application/x-www-form-urlencoded'
                );

                xhr.send(
                    'action=log_adblock_stats' +
                    '&blocked=' + (isBlocked ? '1' : '0') +
                    '&is_session=' + (isNewSession ? '1' : '0')
                );

            }, 300);
        }

        // wp_head may run before document.body exists
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', detectAdBlock);
        } else {
            detectAdBlock();
        }

    })();
    </script>

    <?php
}


// ==========================================
// 3. HUMAN AJAX STATISTICS
// ==========================================

add_action(
    'wp_ajax_log_adblock_stats',
    'my_log_adblock_stats'
);

add_action(
    'wp_ajax_nopriv_log_adblock_stats',
    'my_log_adblock_stats'
);

function my_log_adblock_stats() {

    // Never count bots as human visitors
    if (my_is_bot()) {
        wp_send_json_success();
    }

    // Exclude administrators
    if (current_user_can('manage_options')) {
        wp_send_json_success();
    }

    // Exclude listed IPs
    if (my_adblock_ip_excluded()) {
        wp_send_json_success();
    }

    $is_blocked = isset($_POST['blocked'])
        && $_POST['blocked'] === '1';

    $is_session = isset($_POST['is_session'])
        && $_POST['is_session'] === '1';

    my_adblock_init_date();

    // Human pageviews
    my_adblock_increment('adblock_pv_total');

    if ($is_blocked) {
        my_adblock_increment('adblock_pv_blocked');
    }

    // Human sessions
    if ($is_session) {

        my_adblock_increment('adblock_session_total');

        if ($is_blocked) {
            my_adblock_increment('adblock_session_blocked');
        }
    }

    wp_send_json_success();
}


// ==========================================
// 4. SHARED STATISTICS
// ==========================================

function my_adblock_get_stats() {

    return array(

        // Human visitors
        'human_sessions' => (int) get_option(
            'adblock_session_total', 0
        ),

        'human_sessions_blocked' => (int) get_option(
            'adblock_session_blocked', 0
        ),

        'human_pv' => (int) get_option(
            'adblock_pv_total', 0
        ),

        'human_pv_blocked' => (int) get_option(
            'adblock_pv_blocked', 0
        ),

        // Traditional bots
        'bot_sessions' => (int) get_option(
            'adblock_normal_bot_sessions', 0
        ),

        'bot_pv' => (int) get_option(
            'adblock_normal_bot_pv', 0
        ),

        // AI bots
        'ai_sessions' => (int) get_option(
            'adblock_ai_bot_sessions', 0
        ),

        'ai_pv' => (int) get_option(
            'adblock_ai_bot_pv', 0
        ),

        'start_date' => get_option(
            'adblock_stat_start_date'
        )
    );
}


function my_adblock_percent($part, $total) {

    return $total > 0
        ? round(($part / $total) * 100, 1)
        : 0;
}


// ==========================================
// 5. DAILY EMAIL CRON
// ==========================================

add_action('wp', 'my_adblock_schedule_cron');

function my_adblock_schedule_cron() {

    if (!wp_next_scheduled('my_adblock_daily_email_event')) {

        wp_schedule_event(
            time(),
            'daily',
            'my_adblock_daily_email_event'
        );
    }
}


add_action(
    'my_adblock_daily_email_event',
    'my_adblock_send_daily_email'
);

function my_adblock_send_daily_email() {

    $s = my_adblock_get_stats();

    $to = get_option('admin_email');

    $subject = '📊 Daily Traffic Report - '
        . get_bloginfo('name');

    // Human AdBlock percentages
    $sess_pct = my_adblock_percent(
        $s['human_sessions_blocked'],
        $s['human_sessions']
    );

    $pv_pct = my_adblock_percent(
        $s['human_pv_blocked'],
        $s['human_pv']
    );

    $sess_passed = $s['human_sessions']
        - $s['human_sessions_blocked'];

    $pv_passed = $s['human_pv']
        - $s['human_pv_blocked'];

    // Combined traffic totals
    $all_sessions = $s['human_sessions']
        + $s['bot_sessions']
        + $s['ai_sessions'];

    $all_pv = $s['human_pv']
        + $s['bot_pv']
        + $s['ai_pv'];

    $formatted_date = $s['start_date']
        ? date_i18n(
            'j F Y, H:i',
            strtotime($s['start_date'])
        )
        : 'N/A';

    $message = "Hello,\n\n";

    $message .= "Traffic report for "
        . get_bloginfo('name') . "\n\n";

    $message .= "Measurement period\n";
    $message .= "From: " . $formatted_date . "\n";
    $message .= "To: "
        . current_time('j F Y, H:i') . "\n";

    $message .= "----------------------------------------\n\n";

    // 1. Human visitors
    $message .= "1. HUMAN VISITORS\n\n";

    $message .= "Unique sessions\n";

    $message .= "- Total: "
        . number_format($s['human_sessions']) . "\n";

    $message .= "- With AdBlock: "
        . number_format($s['human_sessions_blocked'])
        . " (" . $sess_pct . "%)\n";

    $message .= "- Without AdBlock: "
        . number_format($sess_passed) . "\n\n";

    $message .= "Pageviews\n";

    $message .= "- Total: "
        . number_format($s['human_pv']) . "\n";

    $message .= "- With AdBlock: "
        . number_format($s['human_pv_blocked'])
        . " (" . $pv_pct . "%)\n";

    $message .= "- Without AdBlock: "
        . number_format($pv_passed) . "\n\n";

    $message .= "----------------------------------------\n\n";

    // 2. Traditional bots
    $message .= "2. TRADITIONAL BOTS\n\n";

    $message .= "- Unique sessions: "
        . number_format($s['bot_sessions']) . "\n";

    $message .= "- Pageviews: "
        . number_format($s['bot_pv']) . "\n\n";

    $message .= "----------------------------------------\n\n";

    // 3. AI bots
    $message .= "3. AI BOTS\n\n";

    $message .= "- Unique sessions: "
        . number_format($s['ai_sessions']) . "\n";

    $message .= "- Pageviews: "
        . number_format($s['ai_pv']) . "\n\n";

    $message .= "----------------------------------------\n\n";

    // 4. Combined summary
    $message .= "4. ALL TRAFFIC SUMMARY\n\n";

    $message .= "- Human sessions: "
        . number_format($s['human_sessions']) . "\n";

    $message .= "- Traditional bot sessions: "
        . number_format($s['bot_sessions']) . "\n";

    $message .= "- AI bot sessions: "
        . number_format($s['ai_sessions']) . "\n";

    $message .= "- All sessions: "
        . number_format($all_sessions) . "\n\n";

    $message .= "- Human pageviews: "
        . number_format($s['human_pv']) . "\n";

    $message .= "- Traditional bot pageviews: "
        . number_format($s['bot_pv']) . "\n";

    $message .= "- AI bot pageviews: "
        . number_format($s['ai_pv']) . "\n";

    $message .= "- All pageviews: "
        . number_format($all_pv) . "\n\n";

    $message .= "----------------------------------------\n";

    $message .= "This report was automatically generated "
        . "by your WordPress site.\n";

    return wp_mail($to, $subject, $message);
}


// ==========================================
// 6. RESET ALL STATISTICS
// ==========================================

function my_adblock_reset_all_stats() {

    $options = array(

        // Human visitors
        'adblock_pv_total',
        'adblock_pv_blocked',
        'adblock_session_total',
        'adblock_session_blocked',

        // Traditional bots
        'adblock_normal_bot_pv',
        'adblock_normal_bot_sessions',

        // AI bots
        'adblock_ai_bot_pv',
        'adblock_ai_bot_sessions'
    );

    foreach ($options as $option) {
        update_option($option, 0);
    }

    update_option(
        'adblock_stat_start_date',
        current_time('mysql')
    );

    // Excluded IP addresses are intentionally preserved
}


// ==========================================
// 7. DASHBOARD WIDGET
// ==========================================

add_action(
    'wp_dashboard_setup',
    'my_add_adblock_dashboard_widget'
);

function my_add_adblock_dashboard_widget() {

    if (!current_user_can('manage_options')) {
        return;
    }

    wp_add_dashboard_widget(
        'my_adblock_stats_widget',
        '📊 Traffic & AdBlock Statistics',
        'my_adblock_stats_widget_content'
    );
}


// Small reusable dashboard card
function my_adblock_stat_card($label, $value, $background) {

    ?>

    <div style="
        flex:1;
        min-width:90px;
        background:<?php echo esc_attr($background); ?>;
        padding:10px 6px;
        border:1px solid #dcdcde;
        border-radius:4px;
        text-align:center;
    ">

        <span style="
            display:block;
            font-size:10px;
            text-transform:uppercase;
            color:#50575e;
        ">
            <?php echo esc_html($label); ?>
        </span>

        <strong style="
            display:block;
            font-size:17px;
            color:#1d2327;
        ">
            <?php echo esc_html(number_format($value)); ?>
        </strong>

    </div>

    <?php
}


function my_adblock_stats_widget_content() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $current_ip = my_get_user_ip();

    $blocked_ips = get_option(
        'adblock_excluded_ips',
        array()
    );

    if (!is_array($blocked_ips)) {
        $blocked_ips = array();
    }

    $notice = '';

    // Process dashboard actions
    if (
        isset($_SERVER['REQUEST_METHOD']) &&
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['my_adblock_nonce']) &&
        wp_verify_nonce(
            sanitize_text_field(
                wp_unslash($_POST['my_adblock_nonce'])
            ),
            'my_adblock_dashboard'
        )
    ) {

        // Add current IP
        if (isset($_POST['add_current_ip'])) {

            if (
                !empty($current_ip) &&
                !in_array($current_ip, $blocked_ips)
            ) {

                $blocked_ips[] = $current_ip;

                update_option(
                    'adblock_excluded_ips',
                    $blocked_ips
                );

                $notice = 'Current IP added to excluded list.';
            }
        }

        // Remove individual IP
        if (isset($_POST['remove_ip'])) {

            $ip_to_remove = sanitize_text_field(
                wp_unslash($_POST['remove_ip'])
            );

            $blocked_ips = array_values(
                array_diff(
                    $blocked_ips,
                    array($ip_to_remove)
                )
            );

            update_option(
                'adblock_excluded_ips',
                $blocked_ips
            );

            $notice = 'IP address removed.';
        }

        // Reset all counters
        if (isset($_POST['reset_adblock_stats'])) {

            my_adblock_reset_all_stats();

            $notice = 'All statistics have been reset.';
        }

        // Send test report
        if (isset($_POST['send_test_adblock_email'])) {

            $sent = my_adblock_send_daily_email();

            $notice = $sent
                ? 'Report submitted to WordPress mail.'
                : 'WordPress could not send the report.';
        }
    }

    $s = my_adblock_get_stats();

    $sess_passed = $s['human_sessions']
        - $s['human_sessions_blocked'];

    $pv_passed = $s['human_pv']
        - $s['human_pv_blocked'];

    $sess_pct = my_adblock_percent(
        $s['human_sessions_blocked'],
        $s['human_sessions']
    );

    $pv_pct = my_adblock_percent(
        $s['human_pv_blocked'],
        $s['human_pv']
    );

    $all_sessions = $s['human_sessions']
        + $s['bot_sessions']
        + $s['ai_sessions'];

    $all_pv = $s['human_pv']
        + $s['bot_pv']
        + $s['ai_pv'];

    $formatted_date = $s['start_date']
        ? date_i18n(
            'j F Y, H:i',
            strtotime($s['start_date'])
        )
        : 'Not recorded';

    $is_current_ip_blocked = in_array(
        $current_ip,
        $blocked_ips
    );

    ?>

    <div style="font-size:13px;line-height:1.5;">

        <?php if ($notice): ?>

            <div class="notice notice-success inline">
                <p><?php echo esc_html($notice); ?></p>
            </div>

        <?php endif; ?>

        <div style="
            background:#f0f6fc;
            border-left:4px solid #72aee6;
            padding:8px 12px;
            margin-bottom:15px;
        ">

            <strong>Tracking active since:</strong>

            <?php echo esc_html($formatted_date); ?>

        </div>


        <!-- HUMAN VISITORS -->

        <h3 style="margin:12px 0;">
            1. Human Visitors
        </h3>

        <h4>Unique Sessions</h4>

        <div style="display:flex;gap:8px;">

            <?php
            my_adblock_stat_card(
                'Total',
                $s['human_sessions'],
                '#f6f7f7'
            );

            my_adblock_stat_card(
                'AdBlock',
                $s['human_sessions_blocked'],
                '#fcf0f1'
            );

            my_adblock_stat_card(
                'No Block',
                $sess_passed,
                '#f0f8f1'
            );
            ?>

        </div>

        <p style="text-align:right;">
            AdBlock sessions:
            <strong><?php echo esc_html($sess_pct); ?>%</strong>
        </p>


        <h4>Pageviews</h4>

        <div style="display:flex;gap:8px;">

            <?php
            my_adblock_stat_card(
                'Total',
                $s['human_pv'],
                '#f6f7f7'
            );

            my_adblock_stat_card(
                'AdBlock',
                $s['human_pv_blocked'],
                '#fcf0f1'
            );

            my_adblock_stat_card(
                'No Block',
                $pv_passed,
                '#f0f8f1'
            );
            ?>

        </div>

        <p style="text-align:right;">
            AdBlock pageviews:
            <strong><?php echo esc_html($pv_pct); ?>%</strong>
        </p>


        <hr>


        <!-- TRADITIONAL BOTS -->

        <h3>2. Traditional Bots</h3>

        <div style="display:flex;gap:8px;">

            <?php
            my_adblock_stat_card(
                'Unique Sessions',
                $s['bot_sessions'],
                '#fff8e5'
            );

            my_adblock_stat_card(
                'Pageviews',
                $s['bot_pv'],
                '#fff8e5'
            );
            ?>

        </div>


        <hr>


        <!-- AI BOTS -->

        <h3>3. AI Bots</h3>

        <div style="display:flex;gap:8px;">

            <?php
            my_adblock_stat_card(
                'Unique Sessions',
                $s['ai_sessions'],
                '#f0f0ff'
            );

            my_adblock_stat_card(
                'Pageviews',
                $s['ai_pv'],
                '#f0f0ff'
            );
            ?>

        </div>


        <hr>


        <!-- ALL TRAFFIC -->

        <h3>4. All Traffic Summary</h3>

        <div style="display:flex;gap:8px;">

            <?php
            my_adblock_stat_card(
                'All Sessions',
                $all_sessions,
                '#f6f7f7'
            );

            my_adblock_stat_card(
                'All Pageviews',
                $all_pv,
                '#f6f7f7'
            );
            ?>

        </div>


        <hr>


        <!-- EXCLUDED IP ADDRESSES -->

        <h3>5. Excluded IP Addresses</h3>

        <div style="
            background:#f6f7f7;
            border:1px solid #dcdcde;
            padding:12px;
            border-radius:4px;
        ">

            <p>

                Current IP:

                <strong>
                    <?php echo esc_html($current_ip); ?>
                </strong>

            </p>

            <?php if ($is_current_ip_blocked): ?>

                <p style="color:#008a20;">
                    ✓ Already excluded
                </p>

            <?php else: ?>

                <form method="post">

                    <?php
                    wp_nonce_field(
                        'my_adblock_dashboard',
                        'my_adblock_nonce'
                    );
                    ?>

                    <button
                        type="submit"
                        name="add_current_ip"
                        value="1"
                        class="button button-primary button-small"
                    >
                        Exclude my current IP
                    </button>

                </form>

            <?php endif; ?>


            <?php if (!empty($blocked_ips)): ?>

                <h4>Excluded IPs</h4>

                <ul>

                    <?php foreach ($blocked_ips as $ip): ?>

                        <li style="margin-bottom:8px;">

                            <code>
                                <?php echo esc_html($ip); ?>
                            </code>

                            <form
                                method="post"
                                style="display:inline;"
                            >

                                <?php
                                wp_nonce_field(
                                    'my_adblock_dashboard',
                                    'my_adblock_nonce'
                                );
                                ?>

                                <input
                                    type="hidden"
                                    name="remove_ip"
                                    value="<?php echo esc_attr($ip); ?>"
                                >

                                <button
                                    type="submit"
                                    class="button button-small"
                                    onclick="return confirm('Remove this IP address?');"
                                >
                                    Remove
                                </button>

                            </form>

                        </li>

                    <?php endforeach; ?>

                </ul>

            <?php endif; ?>

        </div>


        <!-- ACTION BUTTONS -->

        <form method="post" style="
            margin-top:15px;
            display:flex;
            gap:8px;
            flex-wrap:wrap;
        ">

            <?php
            wp_nonce_field(
                'my_adblock_dashboard',
                'my_adblock_nonce'
            );
            ?>

            <button
                type="submit"
                name="send_test_adblock_email"
                value="1"
                class="button button-small"
            >
                Send report now
            </button>

            <button
                type="submit"
                name="reset_adblock_stats"
                value="1"
                class="button button-small"
                onclick="return confirm('Reset ALL traffic statistics? Excluded IPs will be preserved.');"
            >
                Reset all statistics
            </button>

        </form>

    </div>

    <?php
}
