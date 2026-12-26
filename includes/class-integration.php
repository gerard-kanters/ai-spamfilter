<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Basis voor de koppelingen met formulierplugins: haak in de plugin, vertaal de velden en vraag een oordeel. */
abstract class Integration
{
    public const ID = '';
    public const NAME = '';

    /** Of check() een bekende spammer kan weigeren; anders wordt de inzending apart gezet, net als andere spam. */
    protected const REFUSES = false;

    /** Soort veld bij de plugin => soort voor field(). De meeste plugins gebruiken deze namen. */
    protected const FIELD_TYPES = [
        'textarea' => 'message', 'email' => 'email', 'text' => 'text', 'url' => 'text',
        'select' => 'text', 'radio' => 'text', 'checkbox' => 'text',
    ];

    private const NAME_FIELD = '/(^|[^\p{L}])(name|naam|voornaam|achternaam|firstname|lastname|vorname|nachname|nom|pr[eé]nom|nombre|apellidos?|nome|cognome)([^\p{L}]|$)/iu';

    /** @var array<string,array> Plugins roepen hun controle soms vaker aan; beoordeel dezelfde inzending één keer. */
    private static array $results = [];

    abstract public static function register(): void;

    abstract public static function active(): bool;

    /** @return array<int,string> Nummer => titel; leeg als de plugin geen lijst van formulieren kent. */
    public static function forms(): array
    {
        return [];
    }

    /** Zet een vrijgegeven inzending terug; de vastgehouden mails verstuurt Mail zelf. */
    public static function release(object $row): bool
    {
        return true;
    }

    /** Zet een inzending alsnog bij de spam, of weer terug. Alleen waar de plugin daar een map voor heeft. */
    public static function set_spam(object $row, bool $spam): void
    {
    }

    /** Verwijder de inzending bij de plugin zelf, maar alleen als die daar nog als spam staat. */
    public static function delete_spam(object $row): void
    {
    }

    protected static function delete_post(object $row, string $type, string $status): void
    {
        if (get_post_type((int) $row->object_id) === $type && get_post_status((int) $row->object_id) === $status) {
            wp_delete_post((int) $row->object_id, true);
        }
    }

    public static function entry_url(object $row): string
    {
        return '';
    }

    /** Eén veld voor judge(). Soorten: message (groot tekstvak), text, email. */
    protected static function field(string $type, string $label, $value): array
    {
        $value = is_array($value) ? implode(', ', array_filter($value, 'is_scalar')) : (is_scalar($value) ? (string) $value : '');
        return ['type' => $type, 'label' => trim(wp_strip_all_tags($label)), 'value' => trim($value)];
    }

    /**
     * Beoordeel een inzending en zet die in het logboek. Alleen formulieren met een berichtveld; een kaal
     * aanmeldformulier valt niet op inhoud te beoordelen.
     *
     * @param array[] $fields Velden uit field().
     * @return array|null Oordeel met het logboeknummer in 'log', of null als dit formulier niet wordt gecontroleerd.
     */
    protected static function judge(int $formId, array $fields, int $objectId = 0): ?array
    {
        if (!self::applies($formId, $fields)) {
            return null;
        }
        $key = md5(serialize([static::ID, $formId, $objectId, $fields]));
        if (!isset(self::$results[$key])) {
            $verdict = self::classify($fields, Reputation::visitor_ip());
            $verdict = static::REFUSES ? $verdict : Rules::set_aside($verdict);
            $verdict['log'] = Log::add(static::ID, $verdict, $formId, $objectId);
            self::$results[$key] = $verdict;
        }
        return self::$results[$key];
    }

    private static function applies(int $formId, array $fields): bool
    {
        $settings = settings();
        return $settings['forms'] && !in_array(static::ID . ':' . $formId, $settings['skip_forms'], true)
            && in_array('message', array_column($fields, 'type'), true);
    }

    /** Voor plugins die een inzending al opslaan voordat judge() aan de beurt is. */
    protected static function refuse_early(int $formId, array $fields): bool
    {
        $verdict = self::applies($formId, $fields) && !Rules::check_sender(self::sender($fields)) ? Reputation::check(Reputation::visitor_ip()) : null;
        if ($verdict) {
            Log::add(static::ID, $verdict, $formId);
        }
        return $verdict !== null;
    }

    private static function sender(array $fields): string
    {
        foreach ($fields as $field) {
            if ($field['type'] === 'email' && $field['value'] !== '') {
                return $field['value'];
            }
        }
        return '';
    }

    protected static function is_refused(?array $verdict): bool
    {
        return $verdict !== null && $verdict['verdict'] === 'refused';
    }

    /**
     * @param array[] $fields Velden uit field().
     * @param string  $ip     Adres van de bezoeker; leeg slaat de controle daarop over.
     */
    public static function classify(array $fields, string $ip = ''): array
    {
        $texts = [];
        $free = [];
        $email = self::sender($fields);
        foreach ($fields as $field) {
            if ($field['value'] === '' || $field['type'] === 'email') {
                continue;
            }
            if ($field['type'] === 'message') {
                $free[] = $field['value'];
            } elseif (preg_match(self::NAME_FIELD, $field['label'])) {
                continue; // Veel plugins kennen geen apart naamveld; de naam hoeft niet naar het model.
            }
            $label = $field['label'];
            while (isset($texts[$label])) {
                $label .= ' +';
            }
            $texts[$label] = $field['value'];
        }
        $verdict = Rules::check_sender($email) ?? Rules::check_form($free, $email) ?? Reputation::check($ip);
        if ($verdict) {
            return $verdict;
        }
        return $free && settings()['ai_forms'] ? Ai::check_form($texts) : Rules::verdict('ham', 'regel', 0, '');
    }

    protected static function is_spam(?array $verdict): bool
    {
        return $verdict !== null && $verdict['verdict'] === 'spam';
    }

    /** Houd de mails van spam vast. Geeft het logboeknummer, of 0 als het geen spam is. */
    protected static function hold_spam(?array $verdict): int
    {
        if (!self::is_spam($verdict)) {
            return 0;
        }
        Mail::hold($verdict['log']);
        return $verdict['log'];
    }
}
