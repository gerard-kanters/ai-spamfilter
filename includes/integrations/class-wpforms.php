<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** WPForms. De meldingen worden vastgehouden en de koppelingen met andere diensten overgeslagen. */
class WPForms extends Integration
{
    public const ID = 'wpforms';
    public const NAME = 'WPForms';
    protected const REFUSES = true;

    public static function register(): void
    {
        add_action('wpforms_process', [self::class, 'check'], 99, 3);
    }

    public static function active(): bool
    {
        return defined('WPFORMS_VERSION');
    }

    public static function forms(): array
    {
        $handler = wpforms()->obj('form');
        $forms = $handler ? $handler->get() : [];
        return is_array($forms) ? wp_list_pluck($forms, 'post_title', 'ID') : [];
    }

    public static function check($values, $entry, $form): void
    {
        $formId = (int) ($form['id'] ?? 0);
        $process = wpforms()->obj('process');
        if (!is_array($values) || !empty($process->errors[$formId]) || !empty($process->spam_reason)) {
            return;
        }
        $types = ['textarea' => 'message', 'email' => 'email', 'text' => 'text', 'url' => 'text', 'select' => 'text', 'radio' => 'text', 'checkbox' => 'text'];
        $fields = [];
        foreach ($values as $value) {
            if (isset($types[$value['type'] ?? ''])) {
                $fields[] = self::field($types[$value['type']], (string) ($value['name'] ?? ''), $value['value'] ?? '');
            }
        }
        $verdict = self::judge($formId, $fields);
        if (self::is_refused($verdict)) {
            $process->errors[$formId]['header'] = Login::refusal();
            return;
        }
        if (self::is_spam($verdict)) {
            Mail::hold($verdict['log']);
            // Anders gaat de mail later weg, in een ander verzoek.
            add_filter('wpforms_tasks_entry_emails_trigger_send_same_process', '__return_true', 99);
            remove_all_actions('wpforms_process_complete');
            remove_all_actions('wpforms_process_complete_' . $formId);
        }
    }
}
