<?php

namespace NetCare\Spamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Fluent Forms. De controle draait na die van Fluent Forms zelf (reCAPTCHA, trefwoorden, lokveld). Spam krijgt
 * de status 'spam' en geen meldingsmail; de bezoeker ziet de gewone bevestiging.
 */
class FluentForms extends Integration
{
    public const ID = 'fluentform';
    public const NAME = 'Fluent Forms';

    private const TYPES = [
        'textarea'       => 'message',
        'input_email'    => 'email',
        'input_text'     => 'text',
        'input_url'      => 'text',
        'select'         => 'text',
        'input_radio'    => 'text',
        'input_checkbox' => 'text',
    ];

    private static bool $quarantined = false;

    public static function register(): void
    {
        // Dit moment ligt na alle eigen controles van Fluent Forms, ook het lokveld, en vóór de meldingen.
        add_action('fluentform/before_form_actions_processing', [self::class, 'check_entry'], 1, 3);
        add_filter('fluentform/global_notification_active_types', [self::class, 'mute_notifications'], 9999);
        add_filter('fluentform/skip_submission_success_event', [self::class, 'skip_success_event']);
    }

    public static function active(): bool
    {
        return defined('FLUENTFORM');
    }

    public static function forms(): array
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Tabel van Fluent Forms.
        return wp_list_pluck($wpdb->get_results("SELECT id, title FROM {$wpdb->prefix}fluentform_forms ORDER BY id"), 'title', 'id');
    }

    public static function entry_url(object $row): string
    {
        return admin_url('admin.php?page=fluent_forms&route=entries&form_id=' . (int) $row->form_id . '#/entries/' . (int) $row->object_id);
    }

    public static function check_entry($insertId, $values, $form): void
    {
        global $wpdb;
        self::$quarantined = false;
        if (!$insertId || !is_array($values)) {
            return;
        }
        $fields = [];
        foreach (self::elements((int) $form->id) as $name => $field) {
            if (isset(self::TYPES[$field['element']])) {
                $fields[] = self::field(self::TYPES[$field['element']], $field['label'], $values[$name] ?? '');
            }
        }
        if (self::is_spam(self::judge((int) $form->id, $fields, (int) $insertId))) {
            self::$quarantined = true;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Tabel van Fluent Forms.
            $wpdb->update($wpdb->prefix . 'fluentform_submissions', ['status' => 'spam'], ['id' => (int) $insertId]);
        }
    }

    /** @return array<string,array{element:string,label:string}> Velden van het formulier, ook die in kolommen. */
    public static function elements(int $formId): array
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Tabel van Fluent Forms.
        $json = $wpdb->get_var($wpdb->prepare("SELECT form_fields FROM {$wpdb->prefix}fluentform_forms WHERE id = %d", $formId));
        $fields = json_decode((string) $json, true);
        $found = [];
        $walk = function (array $list) use (&$walk, &$found) {
            foreach ($list as $field) {
                foreach ($field['columns'] ?? [] as $column) {
                    $walk($column['fields'] ?? []);
                }
                $name = $field['attributes']['name'] ?? '';
                if ($name !== '') {
                    $label = trim(wp_strip_all_tags((string) ($field['settings']['label'] ?? '')));
                    $found[$name] = ['element' => (string) ($field['element'] ?? ''), 'label' => $label !== '' ? $label : $name];
                }
            }
        };
        $walk($fields['fields'] ?? []);
        return $found;
    }

    /** Geen mails en koppelingen voor een inzending die apart is gezet. */
    public static function mute_notifications($types)
    {
        return self::$quarantined ? [] : $types;
    }

    /** Spam telt niet mee als lead in de conversiemeting. */
    public static function skip_success_event($skip)
    {
        return $skip || self::$quarantined;
    }

    /** Toch geen spam: zet de inzending terug en verstuur de meldingen alsnog. */
    public static function release(object $row): bool
    {
        global $wpdb;
        if (!class_exists('\FluentForm\App\Models\Form')) {
            return false;
        }
        $table = $wpdb->prefix . 'fluentform_submissions';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Tabel van Fluent Forms.
        $entry = $wpdb->get_row($wpdb->prepare("SELECT id, form_id, response FROM %i WHERE id = %d AND status = 'spam'", $table, $row->object_id));
        $form = $entry ? \FluentForm\App\Models\Form::find((int) $entry->form_id) : null;
        if (!$form) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Tabel van Fluent Forms.
        $wpdb->update($table, ['status' => 'unread'], ['id' => $entry->id]);
        self::$quarantined = false;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook van Fluent Forms, die de meldingen verstuurt.
        do_action('fluentform/submission_inserted', (int) $entry->id, json_decode($entry->response, true), $form);
        return true;
    }
}
