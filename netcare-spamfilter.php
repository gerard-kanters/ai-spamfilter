<?php
/**
 * Plugin Name: NetCare Spamfilter
 * Description: Checks contact form entries (Fluent Forms) and newsletter sign-ups (Subscribe2) with fixed rules and AI. Spam from forms is set aside instead of refused.
 * Version: 1.2.0
 * Author: NetCare
 * Author URI: https://netcare.nl/
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * License: GPLv2 or later
 * Text Domain: netcare-spamfilter
 * Domain Path: /languages
 */

namespace NetCare\Spamfilter;

if (!defined('ABSPATH')) {
    exit;
}

const VERSION = '1.2.0';
const OPTION = 'netcare_spamfilter';
const CRON_HOOK = 'netcare_spamfilter_cleanup';

require_once __DIR__ . '/includes/class-log.php';
require_once __DIR__ . '/includes/class-rules.php';
require_once __DIR__ . '/includes/class-providers.php';
require_once __DIR__ . '/includes/class-ai.php';
require_once __DIR__ . '/includes/class-fluentforms.php';
require_once __DIR__ . '/includes/class-subscribe2.php';

/** Instellingen, aangevuld met de standaardwaarden. */
function settings(): array
{
    $saved = get_option(OPTION, []);
    return array_merge([
        'forms'           => true,
        'newsletter'      => true,
        'skip_forms'      => [],
        'ai_forms'        => true,
        'ai_newsletter'   => true,
        'provider'        => 'openrouter',
        'custom_url'      => '',
        'api_keys'        => [],
        'models'          => [],
        'context'         => '',
        'threshold'       => 80,
        'daily_limit'     => 200,
        'retention_days'  => 90,
    ], is_array($saved) ? $saved : []);
}

add_action('init', function () {
    load_plugin_textdomain('netcare-spamfilter', false, dirname(plugin_basename(__FILE__)) . '/languages');
});

FluentForms::register();
Subscribe2::register();

if (is_admin()) {
    require_once __DIR__ . '/includes/class-admin.php';
    Admin::register();
}

add_action(CRON_HOOK, [Log::class, 'cleanup']);

register_activation_hook(__FILE__, function () {
    Log::install();
    if (!wp_next_scheduled(CRON_HOOK)) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', CRON_HOOK);
    }
});

register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook(CRON_HOOK);
});
