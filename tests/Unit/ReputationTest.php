<?php

namespace AiSpamfilter\Tests\Unit;

use AiSpamfilter\Reputation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReputationTest extends TestCase
{
    public static function addresses(): array
    {
        return [
            'los adres'               => ['192.0.2.10', '192.0.2.10', true],
            'ander adres'             => ['192.0.2.11', '192.0.2.10', false],
            'in reeks'                => ['10.9.9.9', "192.0.2.10\n10.0.0.0/8", true],
            'buiten reeks'            => ['11.0.0.1', '10.0.0.0/8', false],
            'reeks op halve byte'     => ['192.0.2.127', '192.0.2.0/25', true],
            'net buiten halve byte'   => ['192.0.2.128', '192.0.2.0/25', false],
            'IPv6-reeks'              => ['2001:db8:1::1', '2001:db8::/33', true],
            'buiten IPv6-reeks'       => ['2001:db9::1', '2001:db8::/33', false],
            'IPv4 tegen IPv6'         => ['192.0.2.10', '2001:db8::/33', false],
            'nul bits is een tikfout' => ['192.0.2.10', '192.0.2.10/0', false],
            'onzin in de lijst'       => ['192.0.2.10', 'abc/9 192.0.2.10/x', false],
            'ongeldig adres'          => ['', '10.0.0.0/8', false],
        ];
    }

    #[DataProvider('addresses')]
    public function test_in_list(string $ip, string $list, bool $expected): void
    {
        $this->assertSame($expected, Reputation::in_list($ip, $list));
    }
}
