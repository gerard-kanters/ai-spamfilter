<?php

namespace NetCare\Spamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Houdt de mails van een als spam beoordeelde inzending vast. Nodig bij plugins zonder eigen spammap; de bezoeker ziet
 * de gewone bevestiging en bij vrijgeven gaan de mails alsnog weg. Bijlagen worden niet bewaard.
 */
class Mail
{
    private static int $logId = 0;

    /** Vanaf nu gaat in dit verzoek geen mail meer weg. */
    public static function hold(int $logId): void
    {
        if (!self::$logId) {
            add_filter('pre_wp_mail', [self::class, 'capture'], PHP_INT_MAX, 2);
        }
        self::$logId = $logId;
    }

    public static function capture($result, $atts)
    {
        $headers = $atts['headers'] ?? '';
        $headers = is_array($headers) ? $headers : explode("\n", str_replace("\r\n", "\n", (string) $headers));
        // Dit filter staat bij het vrijgeven niet meer; leg het soort bericht daarom vast.
        if (!preg_grep('/^\s*content-type\s*:/i', array_filter($headers, 'is_string'))) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter van WordPress zelf.
            $headers[] = 'Content-Type: ' . apply_filters('wp_mail_content_type', 'text/plain');
        }
        $row = Log::get(self::$logId);
        $mails = $row ? self::mails($row) : [];
        $mails[] = [
            'to'      => $atts['to'] ?? '',
            'subject' => (string) ($atts['subject'] ?? ''),
            'message' => (string) ($atts['message'] ?? ''),
            'headers' => array_filter($headers),
        ];
        Log::set(self::$logId, ['payload' => wp_json_encode($mails)]);
        return true;
    }

    /** Verstuur de vastgehouden mails; true als er niets (meer) te versturen is. */
    public static function release(object $row): bool
    {
        $mails = self::mails($row);
        while ($mails) {
            $mail = $mails[0];
            if (!wp_mail($mail['to'], $mail['subject'], $mail['message'], $mail['headers'])) {
                return false;
            }
            array_shift($mails);
            // Direct bijwerken: na een fout halverwege wordt niets dubbel verstuurd.
            Log::set((int) $row->id, ['payload' => $mails ? wp_json_encode($mails) : '']);
        }
        return true;
    }

    private static function mails(object $row): array
    {
        $mails = json_decode((string) ($row->payload ?? ''), true);
        return is_array($mails) ? $mails : [];
    }
}
