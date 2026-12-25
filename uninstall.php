<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}netcare_spamfilter_log");
delete_option('netcare_spamfilter');
delete_option('netcare_spamfilter_ai_count');
delete_option('netcare_spamfilter_version');
