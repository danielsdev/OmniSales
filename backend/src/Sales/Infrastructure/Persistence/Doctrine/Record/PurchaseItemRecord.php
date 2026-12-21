<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Record;

use App\Sales\Domain\Model\PurchaseItem;

final class PurchaseItemRecord
{
    public private(set) ?int $id = null;
    public readonly int $productId;
    public readonly int $quantity;
    public readonly string $unitPrice;

    public function __construct(public readonly PurchaseRecord $purchase, PurchaseItem $item)
    {
        $this->productId = $item->productId;
        $this->quantity = $item->quantity->value;
        $this->unitPrice = $item->unitPrice->toDecimal();
    }
}
