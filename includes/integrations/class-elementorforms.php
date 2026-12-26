<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Formulieren van Elementor Pro. De mails worden vastgehouden. */
class ElementorForms extends Integration
{
    public const ID = 'elementor';
    public const NAME = 'Elementor Pro';

    public static function register(): void
    {
        add_action('elementor_pro/forms/validation', [self::class, 'check'], 99, 2);
    }

    public static function active(): bool
    {
        return defined('ELEMENTOR_PRO_VERSION');
    }

    public static function check($record, $handler): void
    {
        if (!empty($handler->errors)) {
            return;
        }
        $fields = [];
        foreach ((array) $record->get('fields') as $id => $field) {
            if (isset(self::FIELD_TYPES[$field['type'] ?? ''])) {
                $fields[] = self::field(self::FIELD_TYPES[$field['type']], (string) (($field['title'] ?? '') ?: $id), $field['value'] ?? '');
            }
        }
        self::hold_spam(self::judge(0, $fields));
    }
}
