<?php
/**
 * Uninstall AdBlock Traffic Tracker.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

wp_clear_scheduled_hook('att_daily_email_report_event');

$options = array(
    'att_db_version',
    'att_stat_start_date',
    'att_auto_email_enabled',
    'att_auto_email_time',
    'att_report_email',
    'att_stats_total',
    'att_stats_current_day',
    'att_stats_last_day',
    'att_last_sent_day',
    // Legacy v2.1.0 options + shared IP exclusion list
    'adblock_excluded_ips',
    'adblock_stat_start_date',
    'adblock_pv_total',
    'adblock_pv_blocked',
    'adblock_session_total',
    'adblock_session_blocked',
);

foreach ($options as $option) {
    delete_option($option);
}