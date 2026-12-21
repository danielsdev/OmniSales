<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales;

use App\Sales\Domain\Model\PurchaseItem;
use App\Sales\Domain\Model\PurchaseItems;
use App\Sales\Domain\ValueObject\Money;
use App\Sales\Domain\ValueObject\Quantity;
use DomainException;
use PHPUnit\Framework\TestCase;

final class PurchaseItemsTest extends TestCase
{
    public function testPreservesSeparateLinesAndTheirHistoricalPrices(): void
    {
        $first = new PurchaseItem(1, new Quantity(2), Money::fromDecimal('10.25'));
        $second = new PurchaseItem(1, new Quantity(1), Money::fromDecimal('9.50'));

        $items = new PurchaseItems($first, $second);

        self::assertCount(2, $items);
        self::assertSame([$first, $second], iterator_to_array($items));
        self::assertSame('20.50', $first->lineTotal()->toDecimal());
        self::assertSame('30.00', $items->subtotal()->toDecimal());
        self::assertSame('28.99', $items->totalAfterDiscount(Money::fromDecimal('1.01'))->toDecimal());
    }

    public function testRequiresAtLeastOneItem(): void
    {
        $this->expectException(DomainException::class);
        new PurchaseItems();
    }

    public function testRejectsMissingProductIdentity(): void
    {
        $this->expectException(DomainException::class);
        new PurchaseItem(0, new Quantity(1), Money::fromDecimal('0'));
    }

    public function testRejectsAnOverflowingLine(): void
    {
        $this->expectException(DomainException::class);
        new PurchaseItem(1, new Quantity(2), Money::fromDecimal('50000000000000000'));
    }

    public function testRejectsAnOverflowingSubtotal(): void
    {
        $item = new PurchaseItem(1, new Quantity(1), Money::fromDecimal('50000000000000000'));

        $this->expectException(DomainException::class);
        new PurchaseItems($item, $item);
    }
}
