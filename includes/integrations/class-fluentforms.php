<?php

namespace AiSpamfilter;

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
    private static bool $listing = false;

    public static function register(): void
    {
        add_filter('fluentform/validation_errors', [self::class, 'refuse_known_spammer'], 99, 3);
        // Dit moment ligt na alle eigen controles van Fluent Forms, ook het lokveld, en vóór de meldingen.
        add_action('fluentform/before_form_actions_processing', [self::class, 'check_entry'], 1, 3);
        add_filter('fluentform/global_notification_active_types', [self::class, 'mute_notifications'], 9999);
        add_filter('fluentform/skip_submission_success_event', [self::class, 'skip_success_event']);
        add_filter('rest_pre_dispatch', [self::class, 'watch_listing'], 10, 3);
        add_filter('fluentform/submission_resources', [self::class, 'count_without_spam']);
    }

    /**
     * Fluent Forms laat onder 'Alles' alleen de prullenbak weg. Bij het lezen van de inzendingenlijst blijft hier ook
     * spam weg; die staat onder 'Spam'. Andere verzoeken, zoals limieten op een formulier, tellen gewoon door.
     */
    public static function watch_listing($result, $server, $request)
    {
        // De tellers boven de lijst komen van het rapport, dat Fluent Forms met POST opvraagt.
        self::$listing = settings()['forms']
            && preg_match('#^(GET /fluentform/v\d+/submissions(/resources|/all)?|(GET|POST) /fluentform/v\d+/report/submissions)/?$#', $request->get_method() . ' ' . $request->get_route());
        $model = '\FluentForm\App\Models\Submission';
        if (self::$listing && method_exists($model, 'addGlobalScope')) {
            $model::addGlobalScope('ai_spamfilter', function ($query) {
                if (self::$listing && self::leaves_out_trash($query->getQuery()->wheres)) {
                    $query->where('fluentform_submissions.status', '!=', 'spam');
                }
            });
        }
        return $result;
    }

    private static function leaves_out_trash($wheres): bool
    {
        foreach ((array) $wheres as $where) {
            if (isset($where['query']->wheres) && self::leaves_out_trash($where['query']->wheres)) {
                return true;
            }
            if (
                ($where['operator'] ?? '') === '!=' && ($where['value'] ?? '') === 'trashed'
                && preg_match('/(^|\.)status$/', (string) ($where['column'] ?? ''))
            ) {
                return true;
            }
        }
        return false;
    }

    /** Het aantal bij 'Alles' telt Fluent Forms op uit alle soorten. */
    public static function count_without_spam($resources)
    {
        if (self::$listing && isset($resources['counts']['all'], $resources['counts']['spam'])) {
            $resources['counts']['all'] = max(0, $resources['counts']['all'] - $resources['counts']['spam']);
        }
        return $resources;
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

    /** Vóór het opslaan, zodat een bekende spammer geen inzending achterlaat. */
    public static function refuse_known_spammer($errors, $values, $form)
    {
        if (!$errors && is_array($values) && self::refuse_early((int) $form->id, self::fields((int) $form->id, $values))) {
            return ['restricted' => [Login::refusal()]];
        }
        return $errors;
    }

    private static function fields(int $formId, array $values): array
    {
        $fields = [];
        foreach (self::elements($formId) as $name => $field) {
            if (isset(self::TYPES[$field['element']])) {
                $fields[] = self::field(self::TYPES[$field['element']], $field['label'], $values[$name] ?? '');
            }
        }
        return $fields;
    }

    public static function check_entry($insertId, $values, $form): void
    {
        global $wpdb;
        self::$quarantined = false;
        if (!$insertId || !is_array($values)) {
            return;
        }
        if (self::is_spam(self::judge((int) $form->id, self::fields((int) $form->id, $values), (int) $insertId))) {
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

    public static function delete_spam(object $row): void
    {
        global $wpdb;
        $service = '\FluentForm\App\Services\Submission\SubmissionService';
        if (!class_exists($service)) {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Tabel van Fluent Forms.
        $formId = (int) $wpdb->get_var($wpdb->prepare("SELECT form_id FROM %i WHERE id = %d AND status = 'spam'", $wpdb->prefix . 'fluentform_submissions', $row->object_id));
        if ($formId) {
            (new $service())->deleteEntries([(int) $row->object_id], $formId);
        }
    }

    public static function set_spam(object $row, bool $spam): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'fluentform_submissions';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Tabel van Fluent Forms.
        if ($spam) {
            $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'spam' WHERE id = %d AND status IN ('read', 'unread')", $table, $row->object_id));
        } else {
            $wpdb->update($table, ['status' => 'read'], ['id' => (int) $row->object_id, 'status' => 'spam']);
        }
        // phpcs:enable
    }
}
