<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Ninja Forms. Van een spambericht wordt alleen de inzending bewaard, in de prullenbak; de mails worden vastgehouden. */
class NinjaForms extends Integration
{
    public const ID = 'ninja';
    public const NAME = 'Ninja Forms';

    private const KEEP = ['save', 'email', 'successmessage', 'redirect'];

    private static int $spamLog = 0;

    public static function register(): void
    {
        add_filter('ninja_forms_submission_actions', [self::class, 'check'], 99, 3);
        add_action('ninja_forms_after_submission', [self::class, 'trash_entry']);
    }

    public static function active(): bool
    {
        return class_exists('\Ninja_Forms');
    }

    public static function forms(): array
    {
        $forms = [];
        foreach (Ninja_Forms()->form()->get_forms() as $form) {
            $forms[(int) $form->get_id()] = (string) $form->get_setting('title');
        }
        return $forms;
    }

    public static function check($actions, $form, $data)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Ninja Forms heeft de nonce al gecontroleerd.
        $submitting = wp_doing_ajax() && sanitize_key(wp_unslash($_POST['action'] ?? '')) === 'nf_ajax_submit' && empty($_POST['nf_resume']);
        if (!$submitting || !is_array($actions) || !is_numeric($data['id'] ?? null)) {
            return $actions; // Een voorbeeldweergave, of een actie die in het beheer opnieuw wordt uitgevoerd.
        }
        $types = ['textarea' => 'message', 'email' => 'email', 'textbox' => 'text', 'listselect' => 'text', 'listradio' => 'text', 'listcheckbox' => 'text'];
        $fields = [];
        // De waarden in $form horen niet altijd bij het juiste veld; $data heeft de verzonden waarden per veldnummer.
        foreach (Ninja_Forms()->form((int) $data['id'])->get_fields() as $field) {
            $type = $types[(string) $field->get_setting('type')] ?? '';
            if ($type !== '') {
                $fields[] = self::field($type, (string) $field->get_setting('label'), $data['fields'][$field->get_id()]['value'] ?? '');
            }
        }
        $verdict = self::judge((int) $data['id'], $fields);
        self::$spamLog = self::hold_spam($verdict);
        if (!self::$spamLog) {
            return $actions;
        }
        return array_values(array_filter($actions, fn($action) => in_array($action['settings']['type'] ?? '', self::KEEP, true)));
    }

    public static function trash_entry($data): void
    {
        $entryId = (int) ($data['actions']['save']['sub_id'] ?? 0);
        if (self::$spamLog && $entryId) {
            wp_trash_post($entryId);
            Log::set(self::$spamLog, ['object_id' => $entryId]);
        }
    }

    public static function release(object $row): bool
    {
        if ($row->object_id && get_post_status((int) $row->object_id) === 'trash') {
            wp_untrash_post((int) $row->object_id);
            wp_update_post(['ID' => (int) $row->object_id, 'post_status' => 'publish']);
        }
        return true;
    }

    public static function entry_url(object $row): string
    {
        return admin_url('admin.php?page=nf-submissions');
    }

    public static function delete_spam(object $row): void
    {
        self::delete_post($row, 'nf_sub', 'trash');
    }
}
