<?php

declare(strict_types=1);

namespace App\Sales\Domain\ValueObject;

use DomainException;

final readonly class PurchaseReference
{
    public string $value;

    public function __construct(string $value)
    {
        $value = mb_trim($value);
        if (!preg_match('/\A[^\p{Cc}]{1,128}\z/u', $value)) {
            throw new DomainException('Invalid purchase reference.');
        }

        $this->value = $value;
    }
}
