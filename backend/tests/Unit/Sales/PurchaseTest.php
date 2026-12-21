<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales;

use App\Sales\Domain\Model\Purchase;
use App\Sales\Domain\Model\PurchaseItem;
use App\Sales\Domain\Model\PurchaseItems;
use App\Sales\Domain\ValueObject\Money;
use App\Sales\Domain\ValueObject\PurchaseReference;
use App\Sales\Domain\ValueObject\Quantity;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;

final class PurchaseTest extends TestCase
{
    public function testRecordsTheNetAmountAndTheSameInstantInUtc(): void
    {
        $purchase = $this->purchase(notes: "One\nTwo");

        self::assertSame('0.29', $purchase->total->toDecimal());
        self::assertSame('0.01', $purchase->discount->toDecimal());
        self::assertSame('2026-01-02T02:15:00+00:00', $purchase->purchasedAt->format(DATE_ATOM));
        self::assertSame("One\nTwo", $purchase->notes);
        self::assertSame('manual', $purchase->source);
    }

    public function testAllowsAFullDiscountAndZeroPricedItems(): void
    {
        $purchase = $this->purchase(discount: '0.30', total: '0');

        self::assertSame('0.00', $purchase->total->toDecimal());
        self::assertNull($purchase->notes);
    }

    public function testRejectsEvenASingleCentOfDiscrepancy(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Purchase total');
        $this->purchase(total: '0.30');
    }

    public function testRejectsAnExcessiveDiscount(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Discount');
        $this->purchase(discount: '0.31', total: '0');
    }

    public function testRejectsMissingCustomerIdentity(): void
    {
        $this->expectException(DomainException::class);
        $this->purchase(customerId: -1);
    }

    public function testNotesAreLimitedByCharacterCount(): void
    {
        $notes = str_repeat('ã', 2000);
        self::assertSame($notes, $this->purchase(notes: $notes)->notes);

        $this->expectException(DomainException::class);
        $this->purchase(notes: $notes.'a');
    }

    public function testRejectsUnknownSourceFormat(): void
    {
        $this->expectException(DomainException::class);
        $this->purchase(source: ' ');
    }

    private function purchase(
        int $customerId = 1,
        string $discount = '0.01',
        string $total = '0.29',
        ?string $notes = null,
        string $source = 'manual',
    ): Purchase {
        return new Purchase(
            new PurchaseReference('test-01'),
            $customerId,
            new PurchaseItems(
                new PurchaseItem(1, new Quantity(3), Money::fromDecimal('0.10')),
                new PurchaseItem(2, new Quantity(1), Money::fromDecimal('0')),
            ),
            Money::fromDecimal($discount),
            Money::fromDecimal($total),
            new DateTimeImmutable('2026-01-01T23:15:00-03:00'),
            $notes,
            $source,
        );
    }
}
