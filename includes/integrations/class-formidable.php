<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Formidable Forms. Vanaf versie 7 in de eigen spammap; bij oudere versies worden de mails vastgehouden. */
class Formidable extends Integration
{
    public const ID = 'formidable';
    public const NAME = 'Formidable Forms';
    protected const REFUSES = true;

    private const SOURCE = 'ai_spamfilter';

    private static int $spamLog = 0;

    public static function register(): void
    {
        add_filter('frm_validate_entry', [self::class, 'check'], 99, 2);
        add_filter('frm_spam_entry_sources', [self::class, 'add_source']);
        add_filter('frm_save_spam_entry', fn($save, $source) => $source === self::SOURCE ? true : $save, 99, 2);
        add_action('frm_after_create_entry', [self::class, 'remember_entry'], 1, 2);
    }

    public static function active(): bool
    {
        return class_exists('\FrmAppHelper');
    }

    public static function forms(): array
    {
        $forms = [];
        foreach (\FrmForm::get_published_forms() as $form) {
            $forms[(int) $form->id] = (string) $form->name;
        }
        return $forms;
    }

    public static function add_source($sources)
    {
        $sources[self::SOURCE] = ['label' => __('Spam filter', 'ai-spamfilter'), 'default' => 'save'];
        return $sources;
    }

    public static function check($errors, $values)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- alleen om tussenpagina's over te slaan.
        $busy = !empty($_POST['frm_next_page']) || !empty($_POST['frm_saving_draft']);
        if ($errors || $busy || !empty($values['id']) || ($values['frm_action'] ?? '') === 'update' || empty($values['form_id'])) {
            return $errors;
        }
        $formId = (int) $values['form_id'];
        $fields = [];
        foreach (\FrmField::get_all_for_form($formId) as $field) {
            if (isset(self::FIELD_TYPES[$field->type])) {
                $fields[] = self::field(self::FIELD_TYPES[$field->type], (string) $field->name, $values['item_meta'][$field->id] ?? '');
            }
        }
        $verdict = self::judge($formId, $fields);
        if (self::is_refused($verdict)) {
            return ['spam' => Login::refusal()];
        }
        if (self::is_spam($verdict)) {
            self::$spamLog = $verdict['log'];
            $flagged = class_exists('\FrmSpamEntriesHelper')
                && \FrmSpamEntriesHelper::maybe_flag_submission($formId, self::SOURCE, Log::reason_label($verdict['reason']));
            if (!$flagged) {
                Mail::hold($verdict['log']);
            }
        }
        return $errors;
    }

    public static function remember_entry($entryId, $formId): void
    {
        if (self::$spamLog && (int) (Log::get(self::$spamLog)->form_id ?? 0) === (int) $formId) {
            Log::set(self::$spamLog, ['object_id' => (int) $entryId]);
            self::$spamLog = 0;
        }
    }

    public static function release(object $row): bool
    {
        if (!class_exists('\FrmSpamEntriesHelper')) {
            return true;
        }
        $entry = \FrmEntry::getOne((int) $row->object_id);
        if (!\FrmSpamEntriesHelper::is_spam($entry)) {
            return (string) $row->payload !== '' || (bool) $entry; // Al teruggezet in Formidable, of alleen de mail vastgehouden.
        }
        if (!\FrmSpamEntriesHelper::restore_from_spam((int) $entry->id)) {
            return false;
        }
        $form = \FrmForm::getOne((int) $entry->form_id);
        $allowed = $form ? array_keys(\FrmSpamEntriesController::get_pending_actions($form)) : [];
        $skip = fn($skip, $args) => $skip || !in_array((int) $args['action']->ID, $allowed, true);
        add_filter('frm_skip_form_action', $skip, 99, 2);
        \FrmFormActionsController::trigger_actions('create', (int) $entry->form_id, \FrmEntry::getOne((int) $entry->id, true));
        remove_filter('frm_skip_form_action', $skip, 99);
        return true;
    }

    public static function entry_url(object $row): string
    {
        return admin_url('admin.php?page=formidable-entries&frm_action=show&id=' . (int) $row->object_id);
    }

    public static function delete_spam(object $row): void
    {
        if (class_exists('\FrmSpamEntriesHelper') && \FrmSpamEntriesHelper::is_spam(\FrmEntry::getOne((int) $row->object_id))) {
            \FrmEntry::destroy((int) $row->object_id);
        }
    }
}
