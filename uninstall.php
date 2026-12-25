<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Eigen tabel van deze plugin.
$wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'netcare_spamfilter_log'));
delete_option('netcare_spamfilter');
delete_option('netcare_spamfilter_ai_count');
delete_option('netcare_spamfilter_version');
