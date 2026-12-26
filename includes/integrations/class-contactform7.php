<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Contact Form 7. De mail wordt vastgehouden; met Flamingo staat het bericht daar in de spammap. */
class ContactForm7 extends Integration
{
    public const ID = 'cf7';
    public const NAME = 'Contact Form 7';
    protected const REFUSES = true;

    private static int $spamLog = 0;

    public static function register(): void
    {
        // Na reCAPTCHA, Akismet en de lijst met verboden woorden.
        add_filter('wpcf7_spam', [self::class, 'check'], 99, 2);
        add_filter('wpcf7_flamingo_inbound_message_parameters', [self::class, 'mark_in_flamingo']);
        add_action('wpcf7_after_flamingo', [self::class, 'remember_entry']);
    }

    public static function active(): bool
    {
        return defined('WPCF7_VERSION');
    }

    public static function forms(): array
    {
        $forms = [];
        foreach (\WPCF7_ContactForm::find() as $form) {
            $forms[$form->id()] = $form->title();
        }
        return $forms;
    }

    /** Geeft het oordeel niet door aan Contact Form 7: dat zou de bezoeker een foutmelding tonen. */
    public static function check($spam, $submission = null)
    {
        self::$spamLog = 0;
        if ($spam || !$submission) {
            return $spam;
        }
        $form = $submission->get_contact_form();
        $values = $submission->get_posted_data();
        $types = ['textarea' => 'message', 'email' => 'email', 'text' => 'text', 'url' => 'text', 'select' => 'text', 'radio' => 'text', 'checkbox' => 'text'];
        $fields = [];
        foreach ($form->scan_form_tags() as $tag) {
            if ($tag->name !== '' && isset($types[$tag->basetype])) {
                $fields[$tag->name] = self::field($types[$tag->basetype], $tag->name, $values[$tag->name] ?? '');
            }
        }
        $verdict = self::judge((int) $form->id(), array_values($fields));
        if (self::is_refused($verdict)) {
            return true; // Hier mag de foutmelding wel.
        }
        if (self::is_spam($verdict)) {
            self::$spamLog = $verdict['log'];
            Mail::hold($verdict['log']);
        }
        return $spam;
    }

    public static function mark_in_flamingo($args)
    {
        if (self::$spamLog) {
            $args['spam'] = true;
            $args['spam_log'] = [['agent' => 'ai-spamfilter', 'reason' => Log::reason_label(Log::get(self::$spamLog)->reason ?? '')]];
        }
        return $args;
    }

    public static function remember_entry($result): void
    {
        if (self::$spamLog && !empty($result['flamingo_inbound_id'])) {
            Log::set(self::$spamLog, ['object_id' => (int) $result['flamingo_inbound_id']]);
        }
    }

    public static function release(object $row): bool
    {
        if ($row->object_id && class_exists('\Flamingo_Inbound_Message') && get_post((int) $row->object_id)) {
            (new \Flamingo_Inbound_Message((int) $row->object_id))->unspam();
        }
        return true;
    }

    public static function entry_url(object $row): string
    {
        return admin_url('admin.php?page=flamingo_inbound&action=edit&post=' . (int) $row->object_id);
    }
}
