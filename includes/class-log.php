<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Logboek van beoordelingen. De tekst van een formulier staat hier niet in, alleen een verwijzing naar de
 * inzending. Uitzonderingen, omdat een vergissing anders niet te herstellen is: het adres bij de nieuwsbrief, en de
 * vastgehouden mails (payload) bij formulierplugins zonder eigen spammap.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Eigen tabel van deze plugin; WordPress heeft hier geen functies voor.
class Log
{
    public static function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'ai_spamfilter_log';
    }

    public static function install(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta('CREATE TABLE ' . self::table() . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            created_at datetime NOT NULL,
            source varchar(20) NOT NULL,
            form_id bigint(20) unsigned NOT NULL DEFAULT 0,
            object_id bigint(20) unsigned NOT NULL DEFAULT 0,
            email varchar(190) NOT NULL DEFAULT '',
            verdict varchar(10) NOT NULL,
            method varchar(10) NOT NULL,
            confidence tinyint(3) unsigned NOT NULL DEFAULT 0,
            reason varchar(255) NOT NULL DEFAULT '',
            payload longtext,
            PRIMARY KEY  (id),
            KEY verdict_created (verdict, created_at),
            KEY email (email)
        ) " . $wpdb->get_charset_collate() . ';');
        // Tot versie 1.3 was Fluent Forms de enige formulierplugin.
        $wpdb->update(self::table(), ['source' => 'fluentform'], ['source' => 'form']);
    }

    /** @param array $verdict Resultaat met verdict, method, confidence en reason. */
    public static function add(string $source, array $verdict, int $formId = 0, int $objectId = 0, string $email = ''): int
    {
        global $wpdb;
        $wpdb->insert(self::table(), [
            'created_at' => current_time('mysql'),
            'source'     => $source,
            'form_id'    => $formId,
            'object_id'  => $objectId,
            'email'      => mb_substr($email, 0, 190),
            'verdict'    => $verdict['verdict'],
            'method'     => $verdict['method'],
            'confidence' => $verdict['confidence'],
            'reason'     => mb_substr($verdict['reason'], 0, 255),
        ]);
        return (int) $wpdb->insert_id;
    }

    /** Vaste redenen staan in het Engels in het logboek en worden bij het tonen vertaald; die van de AI blijven zoals ze zijn. */
    public static function reason_label(string $reason): string
    {
        $labels = [
            'Gmail address full of dots' => __('Gmail address full of dots', 'ai-spamfilter'),
            'Disposable email address' => __('Disposable email address', 'ai-spamfilter'),
            'IP address known for spam' => __('IP address known for spam', 'ai-spamfilter'),
            'Email address known for spam' => __('Email address known for spam', 'ai-spamfilter'),
            'Hidden field filled in' => __('Hidden field filled in', 'ai-spamfilter'),
            'Sent without JavaScript' => __('Sent without JavaScript', 'ai-spamfilter'),
            'Random characters' => __('Random characters', 'ai-spamfilter'),
            'Provider, key or model is missing' => __('Provider, key or model is missing', 'ai-spamfilter'),
            'AI is off until the settings have been saved' => __('AI is off until the settings have been saved', 'ai-spamfilter'),
            'Daily limit for AI checks reached' => __('Daily limit for AI checks reached', 'ai-spamfilter'),
            'Unreadable answer from the model' => __('Unreadable answer from the model', 'ai-spamfilter'),
            'Several unconfirmed sign-ups from the same domain' => __('Several unconfirmed sign-ups from the same domain', 'ai-spamfilter'),
        ];
        return $labels[$reason] ?? $reason;
    }

    public static function set(int $id, array $values): void
    {
        global $wpdb;
        $wpdb->update(self::table(), $values, ['id' => $id]);
    }

    public static function get(int $id): ?object
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', self::table(), $id)) ?: null;
    }

    public static function delete(int $id): void
    {
        global $wpdb;
        $wpdb->delete(self::table(), ['id' => $id]);
    }

    public static function count(string $verdict): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE verdict = %s', self::table(), $verdict));
    }

    /** @return object[] */
    public static function latest(string $verdict, int $limit = 100): array
    {
        global $wpdb;
        if ($verdict === '') {
            return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT %d', self::table(), $limit));
        }
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE verdict = %s ORDER BY id DESC LIMIT %d',
            self::table(),
            $verdict,
            $limit
        ));
    }

    /** Of de beheerder dit adres eerder heeft vrijgegeven. */
    public static function is_released(string $email): bool
    {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE email = %s AND verdict = 'released' LIMIT 1",
            self::table(),
            $email
        ));
    }

    /** Aantal verschillende geweigerde adressen van een domein. */
    public static function blocked_from_domain(string $domain): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT email) FROM %i WHERE source = 'newsletter' AND verdict = 'spam' AND email LIKE %s",
            self::table(),
            '%@' . $wpdb->esc_like($domain)
        ));
    }

    public static function cleanup(): void
    {
        global $wpdb;
        $days = max(1, (int) settings()['retention_days']);
        $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE created_at < DATE_SUB(%s, INTERVAL %d DAY)',
            self::table(),
            current_time('mysql'),
            $days
        ));
    }
}
