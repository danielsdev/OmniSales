<?php

declare(strict_types=1);

namespace App\Sales\Domain\Repository;

use App\Sales\Domain\Model\Product;

interface ProductRepository
{
    /** Register once per normalized name and return the same ID under concurrent submissions. */
    public function resolveId(Product $product): int;
}
