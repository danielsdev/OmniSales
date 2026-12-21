<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales;

use App\Sales\Domain\Model\Product;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProductTest extends TestCase
{
    public function testNormalizesWhitespaceAndCaseButPreservesAccents(): void
    {
        $product = new Product("  CAFÉ\t  em\u{00A0}Grãos  ");

        self::assertSame('CAFÉ em Grãos', $product->name);
        self::assertSame('café em grãos', $product->normalizedName);
        self::assertSame((new Product('Café em grãos'))->normalizedName, $product->normalizedName);
        self::assertNotSame((new Product('Cafe em Graos'))->normalizedName, $product->normalizedName);
    }

    #[DataProvider('invalidNames')]
    public function testRejectsInvalidProductNames(string $name): void
    {
        $this->expectException(DomainException::class);
        new Product($name);
    }

    /** @return iterable<array{string}> */
    public static function invalidNames(): iterable
    {
        yield [" \n "];
        yield ["Test\0product"];
        yield [str_repeat('á', 256)];
    }
}
