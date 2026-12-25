<?php

namespace NetCare\Spamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Reacties van WordPress zelf, ook productbeoordelingen. Spam komt in de gewone spammap van Reacties. */
class Comments
{
    /** @var array<string,array> WordPress kan dezelfde reactie in één verzoek vaker controleren. */
    private static array $results = [];
    private static int $spamLog = 0;

    public static function register(): void
    {
        add_filter('pre_comment_approved', [self::class, 'check'], 99, 2);
        add_action('wp_insert_comment', [self::class, 'remember_comment']);
    }

    public static function check($approved, $comment)
    {
        self::$spamLog = 0;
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
            $verdict = self::classify($text, (string) ($comment['comment_author_email'] ?? ''), (string) ($comment['comment_author_url'] ?? ''), $postId);
            $verdict['log'] = Log::add('comment', $verdict, $postId);
            self::$results[$key] = $verdict;
        }
        if (self::$results[$key]['verdict'] === 'spam') {
            self::$spamLog = self::$results[$key]['log'];
            return 'spam';
        }
        return $approved;
    }

    public static function classify(string $text, string $email, string $url, int $postId): array
    {
        $verdict = Rules::check_form([$text], $email);
        if ($verdict) {
            return $verdict;
        }
        return settings()['ai_comments'] && $text !== ''
            ? Ai::check_comment($text, $url, $postId ? get_the_title($postId) : '')
            : Rules::verdict('ham', 'regel', 0, '');
    }

    public static function remember_comment($id): void
    {
        if (self::$spamLog) {
            Log::set(self::$spamLog, ['object_id' => (int) $id]);
            self::$spamLog = 0;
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
}
