<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Eigen tabel van deze plugin.
$wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ai_spamfilter_log'));
delete_option('ai_spamfilter');
delete_option('ai_spamfilter_ai_count');
delete_option('ai_spamfilter_version');
delete_option('ai_spamfilter_examples');
delete_option('ai_spamfilter_report');
delete_metadata('comment', 0, '_ai_spamfilter_checked', '', true);
