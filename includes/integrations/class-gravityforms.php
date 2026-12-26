<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Gravity Forms. Spam komt in de eigen spammap; Gravity Forms slaat meldingen en koppelingen dan zelf over. */
class GravityForms extends Integration
{
    public const ID = 'gravity';
    public const NAME = 'Gravity Forms';

    private static int $spamLog = 0;

    public static function register(): void
    {
        add_filter('gform_entry_is_spam', [self::class, 'check'], 99, 3);
        add_action('gform_after_submission', [self::class, 'remember_entry']);
    }

    public static function active(): bool
    {
        return class_exists('\GFAPI');
    }

    public static function forms(): array
    {
        return wp_list_pluck(\GFAPI::get_forms(), 'title', 'id');
    }

    public static function check($spam, $form, $entry)
    {
        if ($spam || !is_array($form) || !is_array($entry)) {
            return $spam;
        }
        $types = ['textarea' => 'message', 'email' => 'email', 'text' => 'text', 'website' => 'text', 'select' => 'text', 'radio' => 'text'];
        $fields = [];
        foreach ($form['fields'] ?? [] as $field) {
            $type = $field->get_input_type();
            if (isset($types[$type])) {
                $fields[] = self::field($types[$type], (string) $field->label, $entry[(string) $field->id] ?? '');
            }
        }
        $verdict = self::judge((int) $form['id'], $fields);
        if (self::is_spam($verdict)) {
            self::$spamLog = $verdict['log'];
            return true;
        }
        return $spam;
    }

    public static function remember_entry($entry): void
    {
        if (self::$spamLog && !empty($entry['id'])) {
            Log::set(self::$spamLog, ['object_id' => (int) $entry['id']]);
            self::$spamLog = 0;
        }
    }

    public static function release(object $row): bool
    {
        if (!self::active()) {
            return false;
        }
        $entry = \GFAPI::get_entry((int) $row->object_id);
        $form = is_wp_error($entry) ? null : \GFAPI::get_form((int) $entry['form_id']);
        if (!$form || ($entry['status'] ?? '') !== 'spam') {
            return false;
        }
        \GFAPI::update_entry_property((int) $entry['id'], 'status', 'active');
        $entry['status'] = 'active';
        \GFAPI::send_notifications($form, $entry);
        return true;
    }

    public static function entry_url(object $row): string
    {
        return admin_url('admin.php?page=gf_entries&view=entry&id=' . (int) $row->form_id . '&lid=' . (int) $row->object_id);
    }

    public static function delete_spam(object $row): void
    {
        $entry = self::active() ? \GFAPI::get_entry((int) $row->object_id) : null;
        if (is_array($entry) && ($entry['status'] ?? '') === 'spam') {
            \GFAPI::delete_entry((int) $row->object_id);
        }
    }
}
