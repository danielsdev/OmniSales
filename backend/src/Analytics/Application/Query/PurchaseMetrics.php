<?php

declare(strict_types=1);

namespace App\Analytics\Application\Query;

use App\Sales\Application\Query\PurchaseFilters;

interface PurchaseMetrics
{
    /** @return array<string, int|string> */
    public function summary(PurchaseFilters $filters): array;

    /** @return list<array<string, int|string>> */
    public function customers(PurchaseFilters $filters): array;

    /** @return list<array<string, int|string>> */
    public function products(PurchaseFilters $filters): array;
}
