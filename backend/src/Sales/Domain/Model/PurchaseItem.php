<?php

declare(strict_types=1);

namespace App\Sales\Domain\Model;

use App\Sales\Domain\ValueObject\Money;
use App\Sales\Domain\ValueObject\Quantity;
use DomainException;

final readonly class PurchaseItem
{
    private Money $lineTotal;

    public function __construct(
        public int $productId,
        public Quantity $quantity,
        public Money $unitPrice,
    ) {
        if ($productId < 1) {
            throw new DomainException('Product ID must be positive.');
        }

        $this->lineTotal = $unitPrice->multiply($quantity);
    }

    public function lineTotal(): Money
    {
        return $this->lineTotal;
    }
}
