<?php

namespace NetCare\Spamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Basis voor de koppelingen met formulierplugins: haak in de plugin, vertaal de velden en vraag een oordeel. */
abstract class Integration
{
    public const ID = '';
    public const NAME = '';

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
        $settings = settings();
        if (
            !$settings['forms'] || in_array(static::ID . ':' . $formId, $settings['skip_forms'], true)
            || !in_array('message', array_column($fields, 'type'), true)
        ) {
            return null;
        }
        $key = md5(serialize([static::ID, $formId, $objectId, $fields]));
        if (!isset(self::$results[$key])) {
            $verdict = self::classify($fields);
            $verdict['log'] = Log::add(static::ID, $verdict, $formId, $objectId);
            self::$results[$key] = $verdict;
        }
        return self::$results[$key];
    }

    /** @param array[] $fields Velden uit field(). */
    public static function classify(array $fields): array
    {
        $texts = [];
        $free = [];
        $email = '';
        foreach ($fields as $field) {
            if ($field['value'] === '') {
                continue;
            }
            if ($field['type'] === 'email') {
                $email = $email ?: $field['value'];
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
        $verdict = Rules::check_form($free, $email);
        if ($verdict) {
            return $verdict;
        }
        return $free && settings()['ai_forms'] ? Ai::check_form($texts) : Rules::verdict('ham', 'regel', 0, '');
    }

    protected static function is_spam(?array $verdict): bool
    {
        return $verdict !== null && $verdict['verdict'] === 'spam';
    }
}
