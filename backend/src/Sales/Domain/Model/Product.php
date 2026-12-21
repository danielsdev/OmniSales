<?php

declare(strict_types=1);

namespace App\Sales\Domain\Model;

use DomainException;

final readonly class Product
{
    public string $name;
    public string $normalizedName;

    public function __construct(string $name)
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '', ' ');
        if (!preg_match('/\A[^\p{Cc}]{1,255}\z/u', $name)) {
            throw new DomainException('Invalid product name.');
        }

        $this->name = $name;
        $this->normalizedName = mb_strtolower($name, 'UTF-8');
    }
}
