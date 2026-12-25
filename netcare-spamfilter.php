<?php
/**
 * Plugin Name: NetCare Spamfilter
 * Description: Checks contact forms (Contact Form 7, WPForms, Fluent Forms and others), comments and newsletter sign-ups with fixed rules and AI. Spam from forms is set aside instead of refused.
 * Version: 1.3.1
 * Plugin URI: https://github.com/gerard-kanters/netcare-spamfilter
 * Author: NetCare
 * Author URI: https://netcare.nl/
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: netcare-spamfilter
 * Domain Path: /languages
 */

namespace NetCare\Spamfilter;

if (!defined('ABSPATH')) {
    exit;
}

const VERSION = '1.3.1';
const OPTION = 'netcare_spamfilter';
const CRON_HOOK = 'netcare_spamfilter_cleanup';

require_once __DIR__ . '/includes/class-log.php';
require_once __DIR__ . '/includes/class-rules.php';
require_once __DIR__ . '/includes/class-providers.php';
require_once __DIR__ . '/includes/class-ai.php';
require_once __DIR__ . '/includes/class-mail.php';
require_once __DIR__ . '/includes/class-integration.php';
foreach (['fluentforms', 'contactform7', 'wpforms', 'gravityforms', 'ninjaforms', 'formidable', 'forminator', 'elementorforms', 'jetpackforms', 'comments', 'subscribe2'] as $netcare_spamfilter_file) {
    require_once __DIR__ . '/includes/integrations/class-' . $netcare_spamfilter_file . '.php';
}
unset($netcare_spamfilter_file);
require_once __DIR__ . '/includes/class-integrations.php';

/** Instellingen, aangevuld met de standaardwaarden. */
function settings(): array
{
    $saved = get_option(OPTION, []);
    $settings = array_merge([
        'forms'           => true,
        'comments'        => true,
        'newsletter'      => true,
        'skip_forms'      => [],
        'ai_forms'        => true,
        'ai_comments'     => true,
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
    // Tot versie 1.3 stonden hier alleen nummers van Fluent Forms.
    $settings['skip_forms'] = array_map(fn($id) => is_numeric($id) ? 'fluentform:' . $id : (string) $id, $settings['skip_forms']);
    return $settings;
}

add_action('init', function () {
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- De plugin staat niet op WordPress.org en levert zijn eigen vertaling mee.
    load_plugin_textdomain('netcare-spamfilter', false, dirname(plugin_basename(__FILE__)) . '/languages');
    if (get_option('netcare_spamfilter_version') !== VERSION) {
        Log::install(); // Bijwerken draait de activering niet opnieuw.
        update_option('netcare_spamfilter_version', VERSION);
    }
});

Integrations::register();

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
