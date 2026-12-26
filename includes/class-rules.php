<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Vaste regels: gratis, direct, en er gaat niets naar buiten. */
class Rules
{
    private const FREEMAIL = [
        'gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'hotmail.nl', 'live.com', 'live.nl', 'msn.com',
        'yahoo.com', 'icloud.com', 'me.com', 'proton.me', 'protonmail.com', 'gmx.com', 'gmx.net', 'gmx.de', 'web.de',
        'ziggo.nl', 'kpnmail.nl', 'planet.nl', 'xs4all.nl', 'home.nl', 'hetnet.nl', 'telenet.be', 'skynet.be',
    ];

    public static function verdict(string $verdict, string $method, int $confidence, string $reason): array
    {
        return compact('verdict', 'method', 'confidence', 'reason');
    }

    /** Een vaste afzender van de beheerder gaat altijd door, langs alle andere controles. */
    public static function check_sender(string $email): ?array
    {
        return self::in_senders($email, settings()['trusted_senders']) ? self::verdict('ham', 'regel', 100, 'Trusted sender') : null;
    }

    /** Of een adres in een lijst staat van adressen en domeinen (example.com of @example.com), gescheiden door witruimte. */
    public static function in_senders(string $email, string $list): bool
    {
        $email = strtolower(trim($email));
        $domain = substr((string) strrchr($email, '@'), 1);
        foreach (preg_split('/[\s,;]+/', strtolower($list), -1, PREG_SPLIT_NO_EMPTY) as $entry) {
            if ($domain !== '' && ($entry === $email || ltrim($entry, '@') === $domain)) {
                return true;
            }
        }
        return false;
    }

    /** Waar weigeren niet kan of niet te herstellen is, telt een bekende spammer als gewone spam. */
    public static function set_aside(array $verdict): array
    {
        return $verdict['verdict'] === 'refused' ? ['verdict' => 'spam'] + $verdict : $verdict;
    }

    /** Eén lange reeks willekeurige letters, zoals DGLdiQGkQBPXpEdqCVtx of ABCDEFG1234567HIJKLMN. */
    public static function is_random_token(string $text): bool
    {
        $text = trim($text);
        if (preg_match('/^[A-Z]{5,}[0-9]{5,}[A-Z]{5,}$/', $text)) {
            return true;
        }
        return preg_match('/^[A-Za-z]{10,}$/', $text) && preg_match_all('/[A-Z]/', substr($text, 1)) >= 3;
    }

    /** Gmail negeert puntjes; bots strooien ze rond. Vier of meer is geen echt adres. */
    public static function is_dotted_gmail(string $email): bool
    {
        return preg_match('/^([^@]+)@(gmail|googlemail)\.com$/', strtolower(trim($email)), $m)
            && substr_count($m[1], '.') >= 4;
    }

    /** Adressen die maar even bestaan. De lijst is van github.com/disposable-email-domains (CC0). */
    public static function is_disposable(string $email): bool
    {
        static $domains = null;
        $domains ??= array_flip(file(dirname(__DIR__) . '/data/disposable-domains.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
        $domain = substr((string) strrchr(strtolower(trim($email)), '@'), 1);
        while (str_contains($domain, '.')) {
            if (isset($domains[$domain])) {
                return true;
            }
            $domain = substr((string) strstr($domain, '.'), 1); // Ook subdomeinen.
        }
        return false;
    }

    private static function check_dots(string $email): ?array
    {
        return self::is_dotted_gmail($email) ? self::verdict('spam', 'regel', 100, 'Gmail address full of dots') : null;
    }

    private static function check_tokens(string ...$texts): ?array
    {
        return array_filter($texts, [self::class, 'is_random_token']) ? self::verdict('spam', 'regel', 100, 'Random characters') : null;
    }

    private static function check_address(string $email): ?array
    {
        return self::check_dots($email)
            ?? (self::is_disposable($email) ? self::verdict('spam', 'regel', 100, 'Disposable email address') : null);
    }

    public static function check_registration(string $login, string $email): ?array
    {
        return self::check_address($email) ?? self::check_tokens($login);
    }

    /** @param string[] $texts Ingevulde teksten. */
    public static function check_form(array $texts, string $email): ?array
    {
        return self::check_dots($email) ?? self::check_tokens(...array_values($texts));
    }

    public static function check_newsletter(string $email): ?array
    {
        $verdict = self::check_address($email);
        if ($verdict) {
            return $verdict;
        }
        $domain = substr((string) strrchr($email, '@'), 1);
        if ($domain !== '' && !in_array($domain, self::FREEMAIL, true) && self::is_burst($domain, $email)) {
            return self::verdict('spam', 'regel', 95, 'Several unconfirmed sign-ups from the same domain');
        }
        return null;
    }

    /** Twee of meer andere adressen van een domein die nooit bevestigd zijn, en geen enkele bevestigde. */
    private static function is_burst(string $domain, string $email): bool
    {
        global $wpdb;
        $like = '%@' . $wpdb->esc_like($domain);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Tabel van Subscribe2; het aantal moet actueel zijn.
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT SUM(active = '1') AS confirmed, SUM(active = '0') AS pending FROM %i WHERE email LIKE %s AND email <> %s",
            $wpdb->prefix . 'subscribe2',
            $like,
            $email
        ));
        if ($row && (int) $row->confirmed > 0) {
            return false;
        }
        return ($row ? (int) $row->pending : 0) + Log::blocked_from_domain($domain) >= 2;
    }
}
