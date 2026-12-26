<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

const CRON_HOOK = 'ai_spamfilter_cleanup';
const QUEUE_HOOK = 'ai_spamfilter_comment_queue';

/** Haak alles in WordPress. */
function start(): void
{
    add_action('init', __NAMESPACE__ . '\\load_translations');
    add_action('init', __NAMESPACE__ . '\\upgrade');
    add_action(CRON_HOOK, [Log::class, 'cleanup']);
    Integrations::register();
    Report::register();
    if (is_admin()) {
        Admin::register();
    }
}

function load_translations(): void
{
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- De plugin levert zijn eigen Nederlandse vertaling mee.
    load_plugin_textdomain('ai-spamfilter', false, plugin_basename(dirname(__DIR__)) . '/languages');
}

/** Bijwerken draait de activering niet opnieuw. */
function upgrade(): void
{
    if (get_option('ai_spamfilter_version') !== VERSION) {
        activate();
        update_option('ai_spamfilter_version', VERSION);
    }
}

/** Maak de tabel en plan de vaste taken; de wachtende reacties meteen, daarna elk uur. */
function activate(): void
{
    Log::install();
    if (!wp_next_scheduled(CRON_HOOK)) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', CRON_HOOK);
    }
    if (!wp_next_scheduled(QUEUE_HOOK)) {
        wp_schedule_event(time(), 'hourly', QUEUE_HOOK);
    }
}

function deactivate(): void
{
    wp_clear_scheduled_hook(CRON_HOOK);
    wp_clear_scheduled_hook(QUEUE_HOOK);
}
