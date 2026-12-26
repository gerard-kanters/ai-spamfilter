<?php

namespace AiSpamfilter;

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
        Registrations::register();
        Guard::register();
        Login::register();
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
        if ($row->source === 'account') {
            return true; // Het adres mag zich nu registreren.
        }
        $class = self::owner($row);
        return $class !== '' && Mail::release($row) && $class::release($row);
    }

    public static function set_spam(object $row, bool $spam): void
    {
        $class = self::owner($row);
        if ($class !== '' && $row->object_id) {
            $class::set_spam($row, $spam);
        }
    }

    /** Verwijder een oordeel uit het logboek, en bij spam ook de inzending of reactie zelf. */
    public static function delete(object $row): void
    {
        $class = self::owner($row);
        if (in_array($row->verdict, ['spam', 'missed'], true) && $class !== '' && $row->object_id) {
            $class::delete_spam($row);
        }
        Log::delete((int) $row->id);
    }

    /** @return string De klasse die de inzending of reactie beheert, of leeg als er alleen een logboekregel is. */
    private static function owner(object $row): string
    {
        return $row->source === 'comment' ? Comments::class : (self::FORMS[$row->source] ?? '');
    }

    public static function entry_url(object $row): string
    {
        $class = self::owner($row);
        return $class !== '' && $row->object_id ? $class::entry_url($row) : '';
    }

    /** Waar een oordeel over gaat, in woorden. */
    public static function label(object $row): string
    {
        return match ($row->source) {
            /* translators: %s: email address */
            'newsletter' => sprintf(__('Newsletter: %s', 'ai-spamfilter'), $row->email),
            /* translators: %s: email address */
            'account'    => sprintf(__('Registration: %s', 'ai-spamfilter'), $row->email),
            'login'      => __('Login page', 'ai-spamfilter'),
            /* translators: %d: comment number */
            'comment'    => $row->object_id ? sprintf(__('Comment %d', 'ai-spamfilter'), $row->object_id) : __('Comment', 'ai-spamfilter'),
            default      => self::form_label($row),
        };
    }

    private static function form_label(object $row): string
    {
        $class = self::FORMS[$row->source] ?? null;
        $name = $class ? $class::NAME : $row->source;
        if ($row->object_id) {
            /* translators: %d: entry number */
            return $name . ': ' . sprintf(__('Entry %d', 'ai-spamfilter'), $row->object_id);
        }
        /* translators: %d: form number */
        return $row->form_id ? $name . ': ' . sprintf(__('Form %d', 'ai-spamfilter'), $row->form_id) : $name;
    }
}
