<?php

declare(strict_types=1);

namespace App\Sales\Application\Command\ProcessPurchase;

use App\Sales\Domain\ValueObject\PurchaseReference;
use DateTimeImmutable;

/**
 * @phpstan-type CustomerData array{name: string, email: string, cpf: string}
 * @phpstan-type ItemData array{name: string, quantity: int, unit_price: string}
 */
final readonly class ProcessPurchaseCommand
{
    /**
     * @param CustomerData $customer
     * @param list<ItemData> $items
     */
    public function __construct(
        public PurchaseReference $reference,
        public array $customer,
        public array $items,
        public string $discountAmount,
        public string $totalAmount,
        public DateTimeImmutable $purchasedAt,
        public ?string $notes = null,
        public string $source = 'manual',
    ) {
    }
}
