<?php
/**
 * Plugin Name: AI Spamfilter
 * Description: Checks contact forms (Contact Form 7, WPForms, Fluent Forms and others), comments, registrations and newsletter sign-ups with fixed rules, known spam addresses and AI. Keeps bots off the login page. Spam from forms is set aside instead of refused.
 * Version: 1.6.0
 * Plugin URI: https://github.com/gerard-kanters/ai-spamfilter
 * Author: NetCare
 * Author URI: https://netcare.nl/
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ai-spamfilter
 * Domain Path: /languages
 */

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

const VERSION = '1.6.0';
const OPTION = 'ai_spamfilter';
const CRON_HOOK = 'ai_spamfilter_cleanup';
const QUEUE_HOOK = 'ai_spamfilter_comment_queue';

require_once __DIR__ . '/includes/class-log.php';
require_once __DIR__ . '/includes/class-rules.php';
require_once __DIR__ . '/includes/class-providers.php';
require_once __DIR__ . '/includes/class-ai.php';
require_once __DIR__ . '/includes/class-mail.php';
require_once __DIR__ . '/includes/class-reputation.php';
require_once __DIR__ . '/includes/class-guard.php';
require_once __DIR__ . '/includes/class-login.php';
require_once __DIR__ . '/includes/class-integration.php';
foreach (['fluentforms', 'contactform7', 'wpforms', 'gravityforms', 'ninjaforms', 'formidable', 'forminator', 'elementorforms', 'jetpackforms', 'comments', 'subscribe2', 'registrations'] as $ai_spamfilter_file) {
    require_once __DIR__ . '/includes/integrations/class-' . $ai_spamfilter_file . '.php';
}
unset($ai_spamfilter_file);
require_once __DIR__ . '/includes/class-integrations.php';

/** Instellingen, aangevuld met de standaardwaarden. */
function settings(): array
{
    $saved = get_option(OPTION, []);
    $settings = array_merge([
        'forms'           => true,
        'comments'        => true,
        'newsletter'      => true,
        'registrations'   => true,
        'bot_check'       => true,
        // Wat iets naar buiten stuurt of je kan buitensluiten, zet de beheerder zelf aan.
        'reputation'      => false,
        'trusted_ips'     => '',
        'login'           => false,
        'xmlrpc'          => false,
        'ai_registrations' => false,
        'skip_forms'      => [],
        'ai_forms'        => true,
        'ai_comments'     => true,
        'ai_newsletter'   => true,
        'provider'        => Providers::default_provider(),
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

/** Plan de vaste taken; de wachtende reacties meteen, daarna elk uur. */
function schedule(): void
{
    if (!wp_next_scheduled(CRON_HOOK)) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', CRON_HOOK);
    }
    if (!wp_next_scheduled(QUEUE_HOOK)) {
        wp_schedule_event(time(), 'hourly', QUEUE_HOOK);
    }
}

add_action('init', function () {
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- De plugin levert zijn eigen Nederlandse vertaling mee.
    load_plugin_textdomain('ai-spamfilter', false, dirname(plugin_basename(__FILE__)) . '/languages');
    if (get_option('ai_spamfilter_version') !== VERSION) {
        Log::install(); // Bijwerken draait de activering niet opnieuw.
        schedule();
        update_option('ai_spamfilter_version', VERSION);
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
    schedule();
});

register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook(CRON_HOOK);
    wp_clear_scheduled_hook(QUEUE_HOOK);
});
