<?php

declare(strict_types=1);

namespace App\Sales\Domain\Repository;

use App\Sales\Domain\Exception\DuplicatePurchaseReference;
use App\Sales\Domain\Model\Purchase;
use App\Sales\Domain\ValueObject\PurchaseReference;

interface PurchaseRepository
{
    /** A lookup cannot reserve the reference for a subsequent insert. */
    public function contains(PurchaseReference $reference): bool;

    /**
     * Insert the complete purchase in the caller's transaction. Never replace an existing purchase.
     *
     * @throws DuplicatePurchaseReference Only when the global reference conflicts.
     */
    public function add(Purchase $purchase): void;
}
