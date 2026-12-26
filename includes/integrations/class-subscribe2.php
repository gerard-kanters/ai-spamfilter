<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Nieuwsbriefaanmeldingen via Subscribe2. Geweigerde adressen staan in het logboek en zijn daar vrij te geven. */
class Subscribe2
{
    /** @var array<string,bool> Het formulier kan vaker op een pagina staan; beoordeel een adres één keer per verzoek. */
    private static array $results = [];

    public static function register(): void
    {
        // Na de controles van het thema, zodat alleen aanmeldingen die daar doorheen komen een AI-controle kosten.
        add_filter('s2_form_submission', [self::class, 'filter_submission'], 50);
    }

    public static function filter_submission($ok)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Subscribe2 gebruikt geen nonce in dit openbare formulier.
        if (!$ok || !isset($_POST['subscribe']) || !settings()['newsletter']) {
            return $ok; // Afmelden mag altijd.
        }
        $email = isset($_POST['email']) && is_string($_POST['email']) ? strtolower(sanitize_email(wp_unslash($_POST['email']))) : '';
        // phpcs:enable
        if (!is_email($email)) {
            return $ok; // Subscribe2 geeft hier zelf een melding over.
        }
        if (!isset(self::$results[$email])) {
            self::$results[$email] = self::allow($email);
        }
        return self::$results[$email];
    }

    private static function allow(string $email): bool
    {
        if (Log::is_released($email)) {
            return true;
        }
        $verdict = self::classify($email, Reputation::visitor_ip());
        if ($verdict['verdict'] === 'refused') {
            $verdict['verdict'] = 'spam'; // Vrij te geven: het adres staat in het logboek.
        }
        Log::add('newsletter', $verdict, 0, 0, $email);
        return $verdict['verdict'] !== 'spam';
    }

    public static function classify(string $email, string $ip = ''): array
    {
        $verdict = Rules::check_newsletter($email) ?? Reputation::check($ip);
        if ($verdict) {
            return $verdict;
        }
        return settings()['ai_newsletter'] ? Ai::check_newsletter($email) : Rules::verdict('ham', 'regel', 0, '');
    }

    /** Toch geen spam: schrijf het adres in en stuur de gewone bevestigingsmail van Subscribe2. */
    public static function release(object $row): bool
    {
        global $mysubscribe2;
        if (!is_object($mysubscribe2) || !method_exists($mysubscribe2, 'send_confirm') || !is_email($row->email)) {
            return false;
        }
        if (method_exists($mysubscribe2, 'load_strings')) {
            $mysubscribe2->load_strings(); // Subscribe2 doet dit in het beheer niet; anders mist {ACTION} in de mail.
        }
        $mysubscribe2->email = $row->email;
        $mysubscribe2->ip = '';
        $mysubscribe2->add($row->email);
        return (bool) $mysubscribe2->send_confirm('add');
    }
}
