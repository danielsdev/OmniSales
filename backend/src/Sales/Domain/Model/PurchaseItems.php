<?php

declare(strict_types=1);

namespace App\Sales\Domain\Model;

use App\Sales\Domain\ValueObject\Money;
use Countable;
use DomainException;
use IteratorAggregate;
use Traversable;

/** @implements IteratorAggregate<int, PurchaseItem> */
final readonly class PurchaseItems implements Countable, IteratorAggregate
{
    /** @var non-empty-list<PurchaseItem> */
    private array $items;
    private Money $subtotal;

    public function __construct(PurchaseItem ...$items)
    {
        if ($items === []) {
            throw new DomainException('A purchase requires at least one item.');
        }

        $subtotal = Money::fromDecimal('0');
        foreach ($items as $item) {
            $subtotal = $subtotal->add($item->lineTotal());
        }

        $this->items = array_values($items);
        $this->subtotal = $subtotal;
    }

    public function subtotal(): Money
    {
        return $this->subtotal;
    }

    public function totalAfterDiscount(Money $discount): Money
    {
        if ($discount->isGreaterThan($this->subtotal)) {
            throw new DomainException('Discount cannot exceed the subtotal.');
        }

        return $this->subtotal->subtract($discount);
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function getIterator(): Traversable
    {
        yield from $this->items;
    }
}
