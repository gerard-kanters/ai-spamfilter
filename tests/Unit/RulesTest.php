<?php

namespace AiSpamfilter\Tests\Unit;

use AiSpamfilter\Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RulesTest extends TestCase
{
    public static function tokens(): array
    {
        return [
            ['DGLdiQGkQBPXpEdqCVtx', true],
            ['ABCDEFG1234567HIJKLMN', true],
            ['Klantenservice', false],
            ['JanDeVries', false],
            ['Hallo, kan ik langskomen?', false],
            ['', false],
        ];
    }

    #[DataProvider('tokens')]
    public function test_random_token(string $text, bool $expected): void
    {
        $this->assertSame($expected, Rules::is_random_token($text));
    }

    public static function disposable(): array
    {
        return [
            ['a@mailinator.com', true],
            ['A@Sub.Mailinator.com ', true],
            ['a@gmail.com', false],
            ['a@ziggo.nl', false],
            ['a@mijnmailinator.nl', false],
            ['geen adres', false],
        ];
    }

    #[DataProvider('disposable')]
    public function test_disposable_address(string $email, bool $expected): void
    {
        $this->assertSame($expected, Rules::is_disposable($email));
    }

    public function test_dotted_gmail_needs_four_dots(): void
    {
        $this->assertTrue(Rules::is_dotted_gmail('a.b.c.d.e@gmail.com'));
        $this->assertFalse(Rules::is_dotted_gmail('a.b.c.d@gmail.com'));
        $this->assertFalse(Rules::is_dotted_gmail('a.b.c.d.e@example.com'));
    }

    public function test_registration(): void
    {
        $this->assertNull(Rules::check_registration('jan', 'jan@example.com'));
        $this->assertSame('Disposable email address', Rules::check_registration('jan', 'jan@mailinator.com')['reason']);
        $this->assertSame('Random characters', Rules::check_registration('xKqZrTvbNwPl', 'jan@example.com')['reason']);
    }

    public function test_form_accepts_disposable_address(): void
    {
        $this->assertNull(Rules::check_form(['bericht' => 'Hallo daar'], 'jan@mailinator.com'));
        $this->assertSame('Random characters', Rules::check_form(['bericht' => 'DGLdiQGkQBPXpEdqCVtx'], '')['reason']);
        $this->assertSame('Gmail address full of dots', Rules::check_form([], 'a.b.c.d.e@gmail.com')['reason']);
    }

    public function test_set_aside_only_changes_refused(): void
    {
        $refused = Rules::verdict('refused', 'sfs', 95, 'IP address known for spam');
        $this->assertEquals(['verdict' => 'spam'] + $refused, Rules::set_aside($refused));
        $good = Rules::verdict('ham', 'ai', 80, '');
        $this->assertSame($good, Rules::set_aside($good));
    }

    public static function senders(): array
    {
        return [
            ['jan@example.com', "piet@example.com\njan@example.com", true],
            ['Jan@Example.com', ' JAN@example.com ', true],
            ['jan@example.com', "voorbeeld.nl\r\nexample.com", true],
            ['jan@example.com', '@example.com', true],
            ['jan@sub.example.com', 'example.com', false],
            ['jan@notexample.com', 'example.com', false],
            ['jan@example.com', 'piet@example.com', false],
            ['jan@example.com', '', false],
            ['jan@example.com', '@', false],
            ['', "example.com\n@", false],
            ['geenadres', 'geenadres', false],
        ];
    }

    #[DataProvider('senders')]
    public function test_in_senders(string $email, string $list, bool $expected): void
    {
        $this->assertSame($expected, Rules::in_senders($email, $list));
    }
}
