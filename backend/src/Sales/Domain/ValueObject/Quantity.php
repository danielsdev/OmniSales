<?php

declare(strict_types=1);

namespace App\Sales\Domain\ValueObject;

use DomainException;

final readonly class Quantity
{
    public function __construct(public int $value)
    {
        if ($value < 1 || $value > 2_147_483_647) {
            throw new DomainException('Quantity must be between 1 and 2147483647.');
        }
    }
}
