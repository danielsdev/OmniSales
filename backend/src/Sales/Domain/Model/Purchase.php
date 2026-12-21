<?php

declare(strict_types=1);

namespace App\Sales\Domain\Model;

use App\Sales\Domain\ValueObject\Money;
use App\Sales\Domain\ValueObject\PurchaseReference;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final readonly class Purchase
{
    public DateTimeImmutable $purchasedAt;

    public function __construct(
        public PurchaseReference $reference,
        public int $customerId,
        public PurchaseItems $items,
        public Money $discount,
        public Money $total,
        DateTimeImmutable $purchasedAt,
        public ?string $notes = null,
        public string $source = 'manual',
    ) {
        if ($customerId < 1) {
            throw new DomainException('Customer ID must be positive.');
        }

        if (!$items->totalAfterDiscount($discount)->equals($total)) {
            throw new DomainException('Purchase total must equal the subtotal minus the discount.');
        }

        if ($notes !== null && !preg_match('/\A[^\x00]{0,2000}\z/u', $notes)) {
            throw new DomainException('Notes must contain at most 2000 valid characters.');
        }

        if (!preg_match('/\A[a-z][a-z0-9_-]{0,31}\z/', $source)) {
            throw new DomainException('Invalid purchase source.');
        }

        $this->purchasedAt = $purchasedAt->setTimezone(new DateTimeZone('UTC'));
    }
}
