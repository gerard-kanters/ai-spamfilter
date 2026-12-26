<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Vraagt Stop Forum Spam of een IP-adres of e-mailadres als spammer bekendstaat. Alleen bij het versturen van iets en
 * nooit bij gewone bezoeken: dat verbiedt die dienst. Het e-mailadres gaat als hash mee, en de vraag naar een server in de EU.
 */
class Reputation
{
    private const ENDPOINT = 'https://europe.stopforumspam.org/api';
    /** Hieronder beslist de AI: een adres kan van eigenaar wisselen of door meer mensen worden gedeeld. */
    private const MINIMUM = 90;
    private const PAUSE = 'ai_spamfilter_sfs_pause';

    /** Het adres van de bezoeker, of leeg als dat niet met zekerheid bekend is. */
    public static function visitor_ip(): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        // Achter een proxy is dit het adres van de proxy, en de doorgegeven kop kan iedereen verzinnen.
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_FORWARDED'] as $header) {
            if (!empty($_SERVER[$header])) {
                $ip = '';
            }
        }
        /** Voor sites achter een proxy of CDN: geef hier het echte adres van de bezoeker terug. */
        return (string) apply_filters('ai_spamfilter_visitor_ip', $ip);
    }

    /** @return array|null Oordeel 'refused', of null als er niets bekend is. */
    public static function check(string $ip, string $email = ''): ?array
    {
        if (!is_configured() || !settings()['reputation'] || self::is_trusted($ip)) {
            return null;
        }
        $confidence = self::confidence('ip', self::is_public($ip) ? $ip : '');
        if ($confidence >= self::MINIMUM) {
            return Rules::verdict('refused', 'sfs', $confidence, 'IP address known for spam');
        }
        $confidence = self::confidence('emailhash', $email !== '' ? md5(strtolower(trim($email))) : '');
        if ($confidence >= self::MINIMUM) {
            return Rules::verdict('refused', 'sfs', $confidence, 'Email address known for spam');
        }
        return null;
    }

    private static function is_public(string $ip): bool
    {
        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    /** Eigen adressen uit de instellingen, los of als reeks (192.0.2.0/24). */
    public static function is_trusted(string $ip): bool
    {
        return self::in_list($ip, settings()['trusted_ips']);
    }

    /** Of een adres in een lijst staat, gescheiden door witruimte. */
    public static function in_list(string $ip, string $list): bool
    {
        $address = filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : false;
        if ($address === false) {
            return false;
        }
        foreach (preg_split('/\s+/', $list, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
            [$network, $bits] = explode('/', $entry, 2) + [1 => null];
            $network = filter_var($network, FILTER_VALIDATE_IP) ? inet_pton($network) : false;
            if ($network === false || strlen($network) !== strlen($address)) {
                continue;
            }
            $size = strlen($address) * 8;
            $bits = $bits === null ? $size : (ctype_digit($bits) ? min($size, (int) $bits) : -1);
            if ($bits < 1) {
                continue; // Een tikfout mag niet alles vertrouwen.
            }
            $mask = str_pad(str_repeat("\xff", intdiv($bits, 8)) . ($bits % 8 ? chr(256 - 2 ** (8 - $bits % 8)) : ''), strlen($address), "\0");
            if (($address & $mask) === ($network & $mask)) {
                return true;
            }
        }
        return false;
    }

    /** Zekerheid in procenten; 0 bij onbekend, en ook als de dienst niet antwoordt. */
    private static function confidence(string $field, string $value): int
    {
        if ($value === '') {
            return 0;
        }
        $key = 'ai_spamfilter_sfs_' . md5($field . $value);
        $known = get_transient($key);
        if ($known !== false) {
            return (int) $known;
        }
        if (get_transient(self::PAUSE)) {
            return 0;
        }
        $response = wp_remote_post(self::ENDPOINT, [
            'timeout'             => 3,
            'limit_response_size' => 65536,
            'body'                => [$field => $value, 'json' => '1'],
        ]);
        $answer = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($answer) || empty($answer['success'])) {
            set_transient(self::PAUSE, 1, 10 * MINUTE_IN_SECONDS); // Anders wacht elke bezoeker op een dienst die plat ligt.
            return 0;
        }
        $entry = $answer[$field] ?? [];
        // Een Tor-adres zegt niets over deze bezoeker, want velen delen het.
        $confidence = !empty($entry['appears']) && empty($entry['torexit']) ? (int) round((float) ($entry['confidence'] ?? 0)) : 0;
        set_transient($key, $confidence, $confidence ? DAY_IN_SECONDS : 6 * HOUR_IN_SECONDS);
        return $confidence;
    }
}
