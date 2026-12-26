<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Houdt bots weg van de inlogpagina en XML-RPC. Buitengesloten? Zet in wp-config.php:
 * define('AI_SPAMFILTER_NO_LOGIN_CHECK', true);
 */
class Login
{
    private static ?\WP_Error $error = null;

    public static function register(): void
    {
        add_filter('authenticate', [self::class, 'check'], 1, 3);
        add_filter('authenticate', [self::class, 'enforce'], PHP_INT_MAX);
        add_action('init', [self::class, 'block_xmlrpc'], 0);
    }

    /** Alleen het formulier van wp-login.php; andere manieren van inloggen hebben een eigen formulier of geen. */
    public static function check($user, $username = '', $password = '')
    {
        self::$error = null;
        if (
            !settings()['login'] || (defined('AI_SPAMFILTER_NO_LOGIN_CHECK') && AI_SPAMFILTER_NO_LOGIN_CHECK)
            || !did_action('login_init') || !isset($_POST['log']) || $username === '' || $password === '' // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Het inlogformulier van WordPress heeft geen nonce.
        ) {
            return $user;
        }
        $ip = Reputation::visitor_ip();
        $verdict = Guard::check() ?? Reputation::check($ip);
        if (!$verdict) {
            return $user;
        }
        // Bots proberen het duizenden keren; één regel per adres per uur is genoeg.
        $seen = 'ai_spamfilter_login_' . md5($ip);
        if (!get_transient($seen)) {
            set_transient($seen, 1, HOUR_IN_SECONDS);
            Log::add('login', ['verdict' => 'refused'] + $verdict);
        }
        self::$error = new \WP_Error('ai_spamfilter', $verdict['method'] === 'bot'
            ? __('Login refused. Turn on JavaScript, reload this page and try again.', 'ai-spamfilter')
            : self::refusal());
        // Het wachtwoord hoeft niet meer gecontroleerd te worden.
        remove_filter('authenticate', 'wp_authenticate_username_password', 20);
        remove_filter('authenticate', 'wp_authenticate_email_password', 20);
        return self::$error;
    }

    public static function enforce($user)
    {
        return self::$error ?? $user;
    }

    public static function refusal(): string
    {
        return __('Refused: your internet address is known for spam. Try another network or contact the owner of this site.', 'ai-spamfilter');
    }

    /** Jetpack gebruikt xmlrpc.php?for=jetpack en laat daar alleen eigen, ondertekende opdrachten toe. */
    public static function block_xmlrpc(): void
    {
        if (!settings()['xmlrpc']) {
            return;
        }
        add_filter('wp_headers', function ($headers) {
            unset($headers['X-Pingback']);
            return $headers;
        });
        remove_action('wp_head', 'rsd_link');
        if (!defined('XMLRPC_REQUEST') || !XMLRPC_REQUEST) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alleen herkennen om welke dienst het gaat.
        if (class_exists('\Jetpack') && isset($_GET['for']) && $_GET['for'] === 'jetpack') {
            return;
        }
        status_header(403);
        exit;
    }
}
