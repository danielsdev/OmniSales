<?php

declare(strict_types=1);

namespace App\Sales\Application\Query;

interface PurchaseReader
{
    /** @return array{data: list<array<string, mixed>>, meta: array{page: int, per_page: int, total: int, total_pages: int}} */
    public function list(PurchaseListQuery $query): array;

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array;
}
