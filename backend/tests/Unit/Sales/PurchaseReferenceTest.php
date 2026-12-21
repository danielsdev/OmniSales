<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales;

use App\Sales\Domain\ValueObject\PurchaseReference;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PurchaseReferenceTest extends TestCase
{
    public function testTrimsOnlySurroundingWhitespaceAndPreservesCaseAndNamespace(): void
    {
        $reference = new PurchaseReference('  woocommerce:local:Ab-001  ');

        self::assertSame('woocommerce:local:Ab-001', $reference->value);
        self::assertNotEquals(new PurchaseReference('woocommerce:local:ab-001'), $reference);
        self::assertSame('0', (new PurchaseReference('0'))->value);
    }

    #[DataProvider('invalidReferences')]
    public function testRejectsInvalidReferences(string $reference): void
    {
        $this->expectException(DomainException::class);
        new PurchaseReference($reference);
    }

    /** @return iterable<array{string}> */
    public static function invalidReferences(): iterable
    {
        yield [" \t "];
        yield ["A\nB"];
        yield [str_repeat('a', 129)];
    }
}
