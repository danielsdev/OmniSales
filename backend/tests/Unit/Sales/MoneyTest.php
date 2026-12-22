<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales;

use App\Sales\Domain\ValueObject\Money;
use App\Sales\Domain\ValueObject\Quantity;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    private const string MAXIMUM = '99999999999999999.99';

    public function testCanonicalDecimalsAndExactArithmetic(): void
    {
        $amount = Money::fromDecimal('000.1');

        self::assertSame('0.30', $amount->add(Money::fromDecimal('0.20'))->toDecimal());
        self::assertSame('0.30', $amount->multiply(new Quantity(3))->toDecimal());
        self::assertSame('0.10', $amount->toDecimal());
        self::assertTrue($amount->equals(Money::fromDecimal('0.10')));
        self::assertSame('0.00', Money::fromDecimal('0')->toDecimal());
    }

    public function testTheFullDatabaseRangeRetainsEveryCent(): void
    {
        $cent = Money::fromDecimal('0.01');
        $maximum = Money::fromDecimal(self::MAXIMUM);

        self::assertSame('99999999999999999.98', $maximum->subtract($cent)->toDecimal());
        self::assertFalse($maximum->equals($maximum->subtract($cent)));
        self::assertSame('92233720368547758.08', Money::fromDecimal('92233720368547758.07')->add($cent)->toDecimal());
        self::assertSame(self::MAXIMUM, Money::fromDecimal('33333333333333333.33')->multiply(new Quantity(3))->toDecimal());
        self::assertSame('21474836.47', $cent->multiply(new Quantity(2147483647))->toDecimal());
    }

    public function testUnitPriceMustReproduceTheSubtotalExactly(): void
    {
        $three = new Quantity(3);
        self::assertSame('0.00', Money::fromDecimal('0')->exactUnitPrice($three)->toDecimal());
        self::assertSame('33333333333333333.33', Money::fromDecimal(self::MAXIMUM)->exactUnitPrice($three)->toDecimal());

        $this->expectException(DomainException::class);
        Money::fromDecimal('10.00')->exactUnitPrice($three);
    }

    #[DataProvider('invalidAmounts')]
    public function testRejectsInvalidAmountsWithoutRounding(string $amount): void
    {
        $this->expectException(DomainException::class);
        Money::fromDecimal($amount);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidAmounts(): iterable
    {
        yield 'negative' => ['-0.01'];
        yield 'fraction of cent' => ['0.001'];
        yield 'too many decimal places' => ['12.000'];
        yield 'exponent' => ['1e2'];
        yield 'comma' => ['1,50'];
        yield 'newline' => ["1.00\n"];
        yield 'empty' => [''];
        yield 'not a number' => ['NaN'];
        yield 'above maximum' => ['100000000000000000.00'];
    }

    public function testAdditionCannotOverflow(): void
    {
        $this->expectException(DomainException::class);
        Money::fromDecimal(self::MAXIMUM)->add(Money::fromDecimal('0.01'));
    }

    public function testMultiplicationCannotOverflow(): void
    {
        $this->expectException(DomainException::class);
        Money::fromDecimal(self::MAXIMUM)->multiply(new Quantity(2));
    }

    public function testSubtractionCannotProduceNegativeMoney(): void
    {
        $this->expectException(DomainException::class);
        Money::fromDecimal('0')->subtract(Money::fromDecimal('0.01'));
    }
}
