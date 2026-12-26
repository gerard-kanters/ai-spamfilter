<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Reacties van WordPress zelf, ook productbeoordelingen. Spam komt in de gewone spammap van Reacties. */
class Comments
{
    /** Staat bij reacties met een oordeel, zodat de wachtrij een reactie nooit tegen de beheerder in opnieuw keurt. */
    private const CHECKED = '_ai_spamfilter_checked';

    /** @var array<string,array> WordPress kan dezelfde reactie in één verzoek vaker controleren. */
    private static array $results = [];
    private static int $log = 0;
    private static bool $checked = false;

    public static function register(): void
    {
        add_filter('pre_comment_approved', [self::class, 'check'], 99, 2);
        add_action('wp_insert_comment', [self::class, 'remember_comment']);
        add_action('unspammed_comment', [self::class, 'mark_checked']);
        add_action('spammed_comment', [self::class, 'learn_spam']);
        add_action('unspammed_comment', [self::class, 'learn_good']);
        add_action('untrashed_comment', [self::class, 'mark_checked']);
        add_action(QUEUE_HOOK, [self::class, 'check_queue']);
    }

    public static function check($approved, $comment)
    {
        self::$log = 0;
        self::$checked = false;
        if (
            !settings()['comments'] || is_wp_error($approved) || in_array($approved, ['spam', 'trash'], true)
            || !in_array($comment['comment_type'] ?? '', ['', 'comment', 'review'], true)
            || (!empty($comment['user_id']) && user_can((int) $comment['user_id'], 'edit_posts'))
        ) {
            return $approved;
        }
        $text = trim(wp_unslash((string) ($comment['comment_content'] ?? '')));
        $postId = (int) ($comment['comment_post_ID'] ?? 0);
        $key = md5($postId . $text . ($comment['comment_author_email'] ?? ''));
        if (!isset(self::$results[$key])) {
            $verdict = Rules::check_sender((string) ($comment['comment_author_email'] ?? ''))
                ?? (self::from_form() ? Guard::check() : null)
                ?? self::classify($text, (string) ($comment['comment_author_email'] ?? ''), (string) ($comment['comment_author_url'] ?? ''), $postId, Reputation::visitor_ip());
            $verdict['log'] = Log::add('comment', $verdict, $postId);
            self::$results[$key] = $verdict;
        }
        self::$checked = self::$results[$key]['verdict'] !== 'error';
        if (self::$results[$key]['verdict'] === 'refused') {
            return new \WP_Error('ai_spamfilter', Login::refusal(), 403);
        }
        self::$log = self::$results[$key]['log'];
        return self::$results[$key]['verdict'] === 'spam' ? 'spam' : $approved;
    }

    /** Of de reactie via het gewone formulier komt. Dat van Jetpack staat in een frame, buiten bereik van het script. */
    private static function from_form(): bool
    {
        return settings()['bot_check'] && did_action('pre_comment_on_post')
            && !(class_exists('\Jetpack') && \Jetpack::is_module_active('comments'));
    }

    public static function classify(string $text, string $email, string $url, int $postId, string $ip = ''): array
    {
        $verdict = Rules::check_sender($email) ?? Rules::check_form([$text], $email) ?? Reputation::check($ip);
        if ($verdict) {
            return $verdict;
        }
        return settings()['ai_comments'] && $text !== ''
            ? Ai::check_comment($text, $url, $postId ? get_the_title($postId) : '')
            : Rules::verdict('ham', 'regel', 0, '');
    }

    public static function remember_comment($id): void
    {
        if (self::$log) {
            Log::set(self::$log, ['object_id' => (int) $id]);
            self::$log = 0;
        }
        if (self::$checked) {
            self::mark_checked($id);
            self::$checked = false;
        }
    }

    /** De beheerder corrigeert vaak gewoon bij Reacties; ook daar leert de AI van. */
    public static function learn_spam($id): void
    {
        self::learn((int) $id, true, ['ham', 'error', 'released']);
    }

    public static function learn_good($id): void
    {
        self::learn((int) $id, false, ['spam', 'missed']);
    }

    /** @param string[] $from Oordelen die deze correctie verandert. */
    private static function learn(int $id, bool $spam, array $from): void
    {
        $row = current_user_can('moderate_comments') ? Log::find('comment', $id) : null;
        if ($row && in_array($row->verdict, $from, true)) {
            Corrections::learn($row, $spam);
        }
    }

    public static function set_spam(object $row, bool $spam): void
    {
        $id = (int) $row->object_id;
        if ($spam && in_array(wp_get_comment_status($id), ['approved', 'unapproved'], true)) {
            wp_spam_comment($id);
        } elseif (!$spam && wp_get_comment_status($id) === 'spam') {
            wp_unspam_comment($id);
        }
    }

    public static function mark_checked($id): void
    {
        update_comment_meta((int) $id, self::CHECKED, 1);
    }

    /**
     * Reacties die nog op goedkeuring wachten zonder oordeel: van vóór de installatie, of binnengekomen toen de AI niet
     * bereikbaar was. Spam gaat alsnog naar de spammap; de rest blijft staan voor de beheerder.
     */
    public static function check_queue(): void
    {
        if (!settings()['comments']) {
            return;
        }
        $comments = get_comments([
            'status'     => 'hold',
            'type__in'   => ['comment', 'review'],
            'number'     => 50,
            'orderby'    => 'comment_ID',
            'order'      => 'ASC',
            'meta_query' => [['key' => self::CHECKED, 'compare' => 'NOT EXISTS']], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Eén keer per uur, alleen over wachtende reacties.
        ]);
        $aiFailed = false;
        foreach ($comments as $comment) {
            $id = (int) $comment->comment_ID;
            if ($comment->user_id && user_can((int) $comment->user_id, 'edit_posts')) {
                self::mark_checked($id);
                continue;
            }
            $text = trim($comment->comment_content);
            $postId = (int) $comment->comment_post_ID;
            // Hapert de AI, dan krijgt de rest nu alleen de vaste regels en komt een volgende keer weer aan de beurt.
            $verdict = $aiFailed
                ? Rules::check_form([$text], $comment->comment_author_email)
                : self::classify($text, $comment->comment_author_email, $comment->comment_author_url, $postId, $comment->comment_author_IP);
            if (!$verdict || $verdict['verdict'] === 'error') {
                $aiFailed = true;
                continue;
            }
            $verdict = Rules::set_aside($verdict);
            self::mark_checked($id);
            // Het model doet er even over; de beheerder kan de reactie intussen zelf hebben afgehandeld.
            clean_comment_cache($id);
            if (wp_get_comment_status($id) !== 'unapproved') {
                continue;
            }
            Log::add('comment', $verdict, $postId, $id);
            if ($verdict['verdict'] === 'spam') {
                wp_spam_comment($id);
            }
        }
    }

    /** Terug naar de moderatielijst; de beheerder keurt de reactie daar zelf goed. */
    public static function release(object $row): bool
    {
        $id = (int) $row->object_id;
        if (wp_get_comment_status($id) !== 'spam') {
            return false;
        }
        return wp_unspam_comment($id);
    }

    public static function entry_url(object $row): string
    {
        return admin_url('comment.php?action=editcomment&c=' . (int) $row->object_id);
    }

    public static function delete_spam(object $row): void
    {
        if (wp_get_comment_status((int) $row->object_id) === 'spam') {
            wp_delete_comment((int) $row->object_id, true);
        }
    }
}
