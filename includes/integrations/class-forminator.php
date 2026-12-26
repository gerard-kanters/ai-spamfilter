<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Forminator. De inzending krijgt de status 'spam' en de mails worden vastgehouden. */
class Forminator extends Integration
{
    public const ID = 'forminator';
    public const NAME = 'Forminator';
    protected const REFUSES = true;

    private static int $spamLog = 0;

    public static function register(): void
    {
        add_filter('forminator_spam_protection', [self::class, 'check'], 99, 4);
        add_action('forminator_after_handle_form', [self::class, 'mark_entry']);
    }

    public static function active(): bool
    {
        return class_exists('\Forminator_API');
    }

    public static function forms(): array
    {
        $forms = [];
        $list = \Forminator_API::get_forms(null, 1, 999);
        foreach (is_array($list) ? $list : [] as $form) {
            $forms[(int) $form->id] = (string) ($form->settings['formName'] ?? $form->name);
        }
        return $forms;
    }

    /** Geeft het oordeel niet door aan Forminator: dat toont de bezoeker standaard een foutmelding. */
    public static function check($spam, $values, $formId, $type)
    {
        self::$spamLog = 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- alleen om concepten over te slaan.
        if ($spam || $type !== 'form' || !is_array($values) || !empty($_POST['save_draft']) || !empty($_POST['abandoned_form'])) {
            return $spam;
        }
        $labels = [];
        $formFields = \Forminator_API::get_form_fields((int) $formId);
        foreach (is_array($formFields) ? $formFields : [] as $field) {
            $labels[$field->slug] = (string) ($field->raw['field_label'] ?? '');
        }
        $fields = [];
        foreach ($values as $value) {
            $name = (string) ($value['name'] ?? '');
            $fieldType = strtok($name, '-');
            if (isset(self::FIELD_TYPES[$fieldType])) {
                $fields[] = self::field(self::FIELD_TYPES[$fieldType], ($labels[$name] ?? '') ?: $name, $value['value'] ?? '');
            }
        }
        $verdict = self::judge((int) $formId, $fields);
        if (self::is_refused($verdict)) {
            return true; // Hier mag de foutmelding wel.
        }
        self::$spamLog = self::hold_spam($verdict);
        return $spam;
    }

    public static function mark_entry($entry): void
    {
        if (self::$spamLog && is_numeric($entry->entry_id ?? null) && $entry->entry_id) {
            $entry->update_status('spam');
            Log::set(self::$spamLog, ['object_id' => (int) $entry->entry_id]);
        }
    }

    public static function release(object $row): bool
    {
        if ($row->object_id && class_exists('\Forminator_Form_Entry_Model')) {
            (new \Forminator_Form_Entry_Model((int) $row->object_id))->update_status('active', 'spam');
        }
        return true;
    }

    public static function entry_url(object $row): string
    {
        return admin_url('admin.php?page=forminator-entries&form_type=forminator_forms&form_id=' . (int) $row->form_id);
    }

    public static function delete_spam(object $row): void
    {
        if (class_exists('\Forminator_Form_Entry_Model') && (new \Forminator_Form_Entry_Model((int) $row->object_id))->status === 'spam') {
            \Forminator_API::delete_entry((int) $row->form_id, (int) $row->object_id);
        }
    }
}
