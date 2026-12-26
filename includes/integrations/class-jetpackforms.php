<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Formulieren van Jetpack. Spam komt in de eigen spammap van Jetpack Forms, zonder mail. */
class JetpackForms extends Integration
{
    public const ID = 'jetpack';
    public const NAME = 'Jetpack Forms';

    private const ENDPOINT = '\Automattic\Jetpack\Forms\ContactForm\Contact_Form_Endpoint';

    private static int $spamLog = 0;

    public static function register(): void
    {
        add_filter('jetpack_contact_form_is_spam', [self::class, 'check'], 99, 2);
        add_action('grunion_after_feedback_post_inserted', [self::class, 'remember_entry']);
    }

    public static function active(): bool
    {
        return class_exists('\Jetpack') && \Jetpack::is_module_active('contact-form');
    }

    public static function check($spam, $values = [])
    {
        self::$spamLog = 0;
        if ($spam || !is_array($values) || empty($values['comment_content'])) {
            return $spam;
        }
        $fields = [
            self::field('email', '', $values['comment_author_email'] ?? ''),
            self::field('message', 'message', $values['comment_content']),
            self::field('text', 'url', $values['comment_author_url'] ?? ''),
        ];
        foreach ($values as $key => $value) {
            if (str_starts_with((string) $key, 'contact_form_field_')) {
                $fields[] = self::field('text', substr($key, 19), $value);
            }
        }
        $verdict = self::judge(0, $fields);
        if (self::is_spam($verdict)) {
            self::$spamLog = $verdict['log'];
            return true;
        }
        return $spam;
    }

    public static function remember_entry($postId): void
    {
        if (self::$spamLog) {
            Log::set(self::$spamLog, ['object_id' => (int) $postId]);
        }
    }

    public static function release(object $row): bool
    {
        $postId = (int) $row->object_id;
        if (get_post_type($postId) !== 'feedback' || get_post_status($postId) !== 'spam') {
            return false;
        }
        wp_update_post(['ID' => $postId, 'post_status' => 'publish']);
        $class = self::ENDPOINT;
        if (class_exists($class) && method_exists($class, 'resend_email')) {
            (new $class('feedback'))->resend_email($postId);
        }
        return true;
    }

    public static function entry_url(object $row): string
    {
        return admin_url('admin.php?page=jetpack-forms-admin');
    }

    public static function delete_spam(object $row): void
    {
        self::delete_post($row, 'feedback', 'spam');
    }
}
