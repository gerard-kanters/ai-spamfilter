<?php

use PHPUnit\Framework\TestCase;

use function AiSpamfilter\with_defaults;

final class SettingsTest extends TestCase
{
    private const DEFAULTS = ['forms' => true, 'reputation' => true, 'login' => true, 'xmlrpc' => true, 'ai_registrations' => true];

    public function test_new_site_has_everything_on(): void
    {
        $this->assertSame(self::DEFAULTS, with_defaults(false, self::DEFAULTS));
    }

    public function test_existing_site_gets_nothing_extra_after_an_update(): void
    {
        $settings = with_defaults(['threshold' => 70], self::DEFAULTS);
        $this->assertTrue($settings['forms']);
        $this->assertSame(70, $settings['threshold']);
        foreach (['reputation', 'login', 'xmlrpc', 'ai_registrations'] as $name) {
            $this->assertFalse($settings[$name], $name);
        }
    }

    public function test_saved_choice_wins(): void
    {
        $settings = with_defaults(['forms' => false, 'login' => true], self::DEFAULTS);
        $this->assertFalse($settings['forms']);
        $this->assertTrue($settings['login']);
    }
}
