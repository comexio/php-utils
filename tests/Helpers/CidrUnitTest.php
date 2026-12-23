<?php

namespace Tests\Helpers;

use Logcomex\PhpUtils\Helpers\Cidr;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Class CidrUnitTest
 */
class CidrUnitTest extends TestCase
{
    /**
     * @return array
     */
    public static function validItemsProvider(): array
    {
        return [
            'ipv4' => ['10.0.0.1', 4, null],
            'ipv4 cidr' => ['10.0.0.0/8', 4, 8],
            'ipv4 /32' => ['10.0.0.1/32', 4, 32],
            'ipv6' => ['2400:cb00::1', 6, null],
            'ipv6 cidr' => ['2400:cb00::/32', 6, 32],
            'ipv6 /128' => ['::1/128', 6, 128],
        ];
    }

    /**
     * @param string $item
     * @param int $family
     * @param int|null $prefix
     * @return void
     */
    #[DataProvider('validItemsProvider')]
    public function testParseValidItems(string $item, int $family, ?int $prefix): void
    {
        $this->assertSame(['family' => $family, 'prefix' => $prefix], Cidr::parse($item));
    }

    /**
     * @return array
     */
    public static function invalidItemsProvider(): array
    {
        return [
            'empty' => [''],
            'null' => [null],
            'array' => [['10.0.0.1']],
            'wildcard' => ['*'],
            'double wildcard' => ['**'],
            'ipv4 /0' => ['0.0.0.0/0'],
            'ipv6 /0' => ['::/0'],
            'ipv4 prefix above max' => ['10.0.0.0/33'],
            'ipv6 prefix above max' => ['::1/129'],
            'non numeric prefix' => ['10.0.0.0/abc'],
            'negative prefix' => ['10.0.0.0/-1'],
            'empty prefix' => ['10.0.0.0/'],
            'hostname' => ['localhost'],
            'invalid ip' => ['300.0.0.1'],
        ];
    }

    /**
     * @param mixed $item
     * @return void
     */
    #[DataProvider('invalidItemsProvider')]
    public function testParseInvalidItems($item): void
    {
        $this->assertNull(Cidr::parse($item));
    }

    /**
     * @return void
     */
    public function testIsTooBroad(): void
    {
        $this->assertTrue(Cidr::isTooBroad(Cidr::parse('1.0.0.0/8')));
        $this->assertTrue(Cidr::isTooBroad(Cidr::parse('1.0.0.0/11')));
        $this->assertFalse(Cidr::isTooBroad(Cidr::parse('1.0.0.0/12')));
        $this->assertFalse(Cidr::isTooBroad(Cidr::parse('1.0.0.1')));
        $this->assertTrue(Cidr::isTooBroad(Cidr::parse('2a06::/27')));
        $this->assertFalse(Cidr::isTooBroad(Cidr::parse('2a06::/28')));
        $this->assertFalse(Cidr::isTooBroad(Cidr::parse('2a06::1')));
    }

    /**
     * @return void
     */
    public function testMinPrefix(): void
    {
        $this->assertSame(Cidr::MIN_PREFIX_V4, Cidr::minPrefix(4));
        $this->assertSame(Cidr::MIN_PREFIX_V6, Cidr::minPrefix(6));
    }
}
