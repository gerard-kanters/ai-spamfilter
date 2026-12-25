<?php

namespace NetCare\Spamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** De koppelingen die er zijn. */
class Integrations
{
    /** @var array<string,class-string<Integration>> */
    public const FORMS = [
        'fluentform' => FluentForms::class,
        'cf7'        => ContactForm7::class,
        'wpforms'    => WPForms::class,
        'gravity'    => GravityForms::class,
        'ninja'      => NinjaForms::class,
        'formidable' => Formidable::class,
        'forminator' => Forminator::class,
        'elementor'  => ElementorForms::class,
        'jetpack'    => JetpackForms::class,
    ];

    public static function register(): void
    {
        foreach (self::FORMS as $class) {
            $class::register();
        }
        Comments::register();
        Subscribe2::register();
    }

    /** @return array<string,class-string<Integration>> Formulierplugins die op deze site actief zijn. */
    public static function active_forms(): array
    {
        return array_filter(self::FORMS, fn($class) => $class::active());
    }

    /** Zet een vrijgegeven inzending terug en verstuur de vastgehouden mails. */
    public static function release(object $row): bool
    {
        if ($row->source === 'newsletter') {
            return Subscribe2::release($row);
        }
        $class = $row->source === 'comment' ? Comments::class : (self::FORMS[$row->source] ?? '');
        return $class !== '' && Mail::release($row) && $class::release($row);
    }

    public static function entry_url(object $row): string
    {
        $class = $row->source === 'comment' ? Comments::class : (self::FORMS[$row->source] ?? '');
        return $class !== '' && $row->object_id ? $class::entry_url($row) : '';
    }
}
