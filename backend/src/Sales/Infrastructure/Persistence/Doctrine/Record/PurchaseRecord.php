<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Record;

use App\Sales\Domain\Model\Purchase;
use DateTimeImmutable;

final class PurchaseRecord
{
    public private(set) ?int $id = null;
    public readonly string $reference;
    public readonly int $customerId;
    public readonly string $totalAmount;
    public readonly string $discountAmount;
    public readonly DateTimeImmutable $purchasedAt;
    public readonly ?string $notes;
    public readonly string $source;

    public function __construct(Purchase $purchase)
    {
        $this->reference = $purchase->reference->value;
        $this->customerId = $purchase->customerId;
        $this->totalAmount = $purchase->total->toDecimal();
        $this->discountAmount = $purchase->discount->toDecimal();
        $this->purchasedAt = $purchase->purchasedAt;
        $this->notes = $purchase->notes;
        $this->source = $purchase->source;
    }
}
