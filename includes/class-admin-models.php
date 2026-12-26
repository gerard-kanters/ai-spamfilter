<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** De knoppen 'Modellen ophalen' en 'Model testen' op de instellingenpagina. */
class AdminModels
{
    private const NONCE = 'ai_spamfilter_api';
    private const HANDLE = 'ai-spamfilter-settings';

    public static function enqueue(): void
    {
        wp_enqueue_script(self::HANDLE, plugins_url('assets/admin.js', __DIR__), [], VERSION, true);
        wp_add_inline_script(self::HANDLE, 'window.aiSpamfilter = ' . wp_json_encode([
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce(self::NONCE),
            'i18n'    => [
                /* translators: %s: HTTP status code */
                'failed'    => __('Request failed (HTTP %s).', 'ai-spamfilter'),
                /* translators: %s: model name */
                'automatic' => __('Automatic: %s', 'ai-spamfilter'),
                'choose'    => __('— Select a model —', 'ai-spamfilter'),
                'own'       => __('Enter manually…', 'ai-spamfilter'),
                'fetching'  => __('Fetching models…', 'ai-spamfilter'),
                /* translators: %s: number of models */
                'fetched'   => __('%s models fetched.', 'ai-spamfilter'),
                'testing'   => __('Testing model…', 'ai-spamfilter'),
            ],
        ]) . ';', 'before');
    }

    public static function fetch(): void
    {
        $config = self::posted_config();
        $slot = Providers::slot($config['provider'], $config['url']);
        $models = Providers::models($config);
        wp_send_json_success([
            'models'    => is_wp_error($models) ? [] : $models,
            'error'     => is_wp_error($models) ? $models->get_error_message() : '',
            'selected'  => (string) (settings()['models'][$slot] ?? ''),
            'automatic' => Providers::shared_model($config['provider'], $slot),
        ]);
    }

    public static function test(): void
    {
        $config = self::posted_config();
        if (!Providers::ready($config)) {
            wp_send_json_error(['message' => __('Provider, key or model is missing.', 'ai-spamfilter')]);
        }
        $start = microtime(true);
        $verdict = Ai::test($config);
        if ($verdict['verdict'] === 'error') {
            wp_send_json_error(['message' => __('Test failed.', 'ai-spamfilter') . ' ' . Log::reason_label($verdict['reason'])]);
        }
        if ($verdict['verdict'] !== 'spam') {
            wp_send_json_error(['message' => __('The model responds, but does not recognize an obvious spam message. Choose another model.', 'ai-spamfilter')]);
        }
        wp_send_json_success(['message' => sprintf(
            /* translators: 1: model name, 2: number of seconds */
            __('%1$s works: spam message recognized in %2$s seconds.', 'ai-spamfilter'),
            $config['model'],
            number_format_i18n(microtime(true) - $start, 1)
        )]);
    }

    /** Provider, adres, sleutel en model uit het formulier; een lege sleutel of model wordt aangevuld uit de instellingen. */
    private static function posted_config(): array
    {
        if (!current_user_can('manage_options') || !check_ajax_referer(self::NONCE, false, false)) {
            wp_send_json_error(['message' => __('Access denied. Reload the page.', 'ai-spamfilter')], 403);
        }
        $in = array_map(fn($v) => is_string($v) ? trim($v) : '', wp_unslash($_POST)); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        return Providers::resolve(
            sanitize_key($in['provider'] ?? ''),
            $in['custom_url'] ?? '',
            sanitize_text_field($in['api_key'] ?? ''),
            sanitize_text_field($in['model'] ?? '')
        );
    }
}
