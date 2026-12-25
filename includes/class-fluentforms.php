<?php

namespace NetCare\Spamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Contactformulieren. De controle draait na die van Fluent Forms zelf (reCAPTCHA, trefwoorden, lokveld). Spam krijgt
 * de status 'spam' en geen meldingsmail; de bezoeker ziet de gewone bevestiging.
 */
class FluentForms
{
    private const TEXT_ELEMENTS = ['input_text', 'textarea', 'select', 'input_radio', 'input_checkbox', 'input_url'];

    private static bool $quarantined = false;

    public static function register(): void
    {
        // Dit moment ligt na alle eigen controles van Fluent Forms, ook het lokveld, en vóór de meldingen.
        add_action('fluentform/before_form_actions_processing', [self::class, 'check_entry'], 1, 3);
        add_filter('fluentform/global_notification_active_types', [self::class, 'mute_notifications'], 9999);
        add_filter('fluentform/skip_submission_success_event', [self::class, 'skip_success_event']);
    }

    public static function check_entry($insertId, $values, $form): void
    {
        global $wpdb;
        self::$quarantined = false;
        $formId = (int) $form->id;
        $settings = settings();
        if (!$insertId || !$settings['forms'] || in_array($formId, array_map('intval', $settings['skip_forms']), true)) {
            return;
        }
        $elements = self::elements($formId);
        // Alleen formulieren met een berichtveld; een kaal aanmeldformulier valt niet op inhoud te beoordelen.
        if (!is_array($values) || !in_array('textarea', array_column($elements, 'element'), true)) {
            return;
        }
        $verdict = self::classify($values, $elements);
        Log::add('form', $verdict, $formId, (int) $insertId);
        if ($verdict['verdict'] === 'spam') {
            self::$quarantined = true;
            $wpdb->update($wpdb->prefix . 'fluentform_submissions', ['status' => 'spam'], ['id' => (int) $insertId]);
        }
    }

    /**
     * @param array $values   Ingevulde waarden.
     * @param array $elements Velden uit elements().
     */
    public static function classify(array $values, array $elements): array
    {
        $texts = [];
        $free = [];
        $email = '';
        foreach ($elements as $name => $field) {
            $value = $values[$name] ?? '';
            $value = trim(is_array($value) ? implode(', ', array_filter($value, 'is_scalar')) : (string) $value);
            if ($value === '') {
                continue;
            }
            if ($field['element'] === 'input_email') {
                $email = $email ?: $value;
            } elseif (in_array($field['element'], self::TEXT_ELEMENTS, true)) {
                $texts[$field['label']] = $value;
                if ($field['element'] === 'textarea') {
                    $free[] = $value;
                }
            }
        }
        $verdict = Rules::check_form($free, $email);
        if ($verdict) {
            return $verdict;
        }
        if (!$free || !settings()['ai_forms']) {
            return Rules::verdict('ham', 'regel', 0, '');
        }
        return Ai::check_form($texts);
    }

    /** @return array<string,array{element:string,label:string}> Velden van het formulier, ook die in kolommen. */
    public static function elements(int $formId): array
    {
        global $wpdb;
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
        $entry = $wpdb->get_row($wpdb->prepare("SELECT id, form_id, response FROM $table WHERE id = %d AND status = 'spam'", $row->object_id));
        $form = $entry ? \FluentForm\App\Models\Form::find((int) $entry->form_id) : null;
        if (!$form) {
            return false;
        }
        $wpdb->update($table, ['status' => 'unread'], ['id' => $entry->id]);
        self::$quarantined = false;
        do_action('fluentform/submission_inserted', (int) $entry->id, json_decode($entry->response, true), $form);
        return true;
    }
}
