<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Registraties via WordPress en WooCommerce. Geweigerde adressen staan in het logboek en zijn daar vrij te geven. */
class Registrations
{
    public static function register(): void
    {
        add_filter('registration_errors', [self::class, 'check_wordpress'], 99, 3);
        // Alleen het registratieformulier van Mijn account; een account bij het afrekenen blijft buiten schot.
        add_filter('woocommerce_process_registration_errors', [self::class, 'check_woocommerce'], 99, 4);
    }

    public static function check_wordpress($errors, $login = '', $email = '')
    {
        return self::check($errors, (string) $login, (string) $email, (bool) did_action('login_init'));
    }

    public static function check_woocommerce($errors, $login = '', $password = '', $email = '')
    {
        return self::check($errors, (string) $login, (string) $email, true);
    }

    private static function check($errors, string $login, string $email, bool $ownForm)
    {
        $email = strtolower(trim($email));
        if (
            !settings()['registrations'] || !is_wp_error($errors) || $errors->has_errors() || !is_email($email)
            || current_user_can('create_users') || Log::is_released($email)
        ) {
            return $errors;
        }
        $verdict = $ownForm && settings()['bot_check'] ? Guard::check() : null;
        $verdict ??= self::classify($login, $email, Reputation::visitor_ip());
        if ($verdict['verdict'] === 'refused') {
            $verdict['verdict'] = 'spam'; // Vrij te geven: het adres staat in het logboek.
        }
        Log::add('account', $verdict, 0, 0, $email);
        if ($verdict['verdict'] === 'spam') {
            $errors->add('ai_spamfilter', $verdict['reason'] === 'Sent without JavaScript'
                ? __('Registration refused. Turn on JavaScript, reload this page and try again.', 'ai-spamfilter')
                : __('Registration refused: this looks like spam. If that is wrong, contact the owner of this site.', 'ai-spamfilter'));
        }
        return $errors;
    }

    public static function classify(string $login, string $email, string $ip = ''): array
    {
        return Rules::check_registration($login, $email)
            ?? Reputation::check($ip, $email)
            ?? (settings()['ai_registrations'] ? Ai::check_registration($login, $email) : Rules::verdict('ham', 'regel', 0, ''));
    }
}
