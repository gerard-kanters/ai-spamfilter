<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Onzichtbare controle op bots, voor de formulieren van WordPress zelf: een script vult een veld in en een lokveld moet
 * leeg blijven. Formulierplugins hebben zelf al JavaScript en een lokveld.
 */
class Guard
{
    private const TOKEN = 'ais_token';
    private const TRAP = 'ais_note';
    private const HANDLE = 'ai-spamfilter-guard';

    public static function register(): void
    {
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_for_comments']);
        add_action('comment_form', [self::class, 'trap']);
        add_action('login_enqueue_scripts', [self::class, 'enqueue']);
        add_action('login_form', [self::class, 'trap']);
        add_action('register_form', [self::class, 'trap']);
        add_action('woocommerce_register_form', [self::class, 'enqueue']);
        add_action('woocommerce_register_form', [self::class, 'trap']);
        // Inlogformulieren die een thema met wp_login_form() op een gewone pagina zet.
        add_filter('login_form_middle', function ($html) {
            self::enqueue();
            return $html;
        });
    }

    public static function enqueue_for_comments(): void
    {
        if (is_singular() && comments_open()) {
            self::enqueue();
        }
    }

    public static function enqueue(): void
    {
        wp_enqueue_script(self::HANDLE, plugins_url('assets/guard.js', __DIR__), [], VERSION, true);
        wp_add_inline_script(self::HANDLE, 'window.aiSpamfilterGuard = ' . wp_json_encode([self::TOKEN, self::token()]) . ';', 'before');
    }

    /** Vast per site, zodat het ook in een pagina uit de cache klopt. */
    private static function token(): string
    {
        return substr(wp_hash('ai_spamfilter_guard'), 0, 20);
    }

    public static function trap(): void
    {
        printf(
            '<p style="position:absolute;left:-9999px" aria-hidden="true"><label>%s <input type="text" name="%s" value="" tabindex="-1" autocomplete="off"></label></p>',
            esc_html__('Leave this field empty', 'ai-spamfilter'),
            esc_attr(self::TRAP)
        );
    }

    /** @return array|null Oordeel 'spam', of null als het formulier door een browser is verstuurd. */
    public static function check(): ?array
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Alleen lezen; de formulieren van WordPress hebben hier geen nonce.
        $trap = isset($_POST[self::TRAP]) ? sanitize_text_field(wp_unslash($_POST[self::TRAP])) : '';
        $token = isset($_POST[self::TOKEN]) ? sanitize_text_field(wp_unslash($_POST[self::TOKEN])) : '';
        // phpcs:enable
        if ($trap !== '') {
            return Rules::verdict('spam', 'bot', 100, 'Hidden field filled in');
        }
        return hash_equals(self::token(), $token) ? null : Rules::verdict('spam', 'bot', 100, 'Sent without JavaScript');
    }
}
